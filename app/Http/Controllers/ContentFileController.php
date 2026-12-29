<?php

namespace App\Http\Controllers;

use App\Http\Requests\UploadContentFileRequest;
use App\Models\ActivityLog;
use App\Models\Content;
use App\Models\ContentFile;
use App\Models\Publication;
use App\Services\ContentMediaCompatibility;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ContentFileController extends Controller
{
    /**
     * MIME yang aman disajikan inline. Selain ini dikirim sebagai attachment
     * agar file_type lama yang berasal dari klien tidak menjadi HTML/SVG aktif.
     *
     * @var list<string>
     */
    private const INLINE_MIME_TYPES = [
        'image/jpeg',
        'image/jpg',
        'image/png',
        'image/webp',
        'image/gif',
        'video/mp4',
        'video/quicktime',
        'application/pdf',
    ];

    /**
     * Menampilkan daftar file materi dan histori versi konten (shared admin workspace).
     */
    public function index(Request $request, Content $content)
    {
        Gate::authorize('viewFiles', $content);

        $canUpload = $request->user()->can('uploadFile', $content);

        $files = $content->files()
            ->with('uploader')
            ->orderByDesc('version')
            ->get();

        $latestFile = $files->first();

        return view('admin.contents.files.index', compact('content', 'files', 'latestFile', 'canUpload'));
    }

    /**
     * Mengunggah file materi baru atau versi revisi berikutnya.
     */
    public function store(UploadContentFileRequest $request, Content $content)
    {
        Gate::authorize('uploadFile', $content);

        $uploadedFile = $request->file('file');

        // Guard kedua (defense in depth): validasi utama ada di UploadContentFileRequest,
        // namun kompatibilitas media tetap dipastikan sebelum file disimpan sehingga
        // tidak pernah ada file tersimpan/orphan yang tidak kompatibel.
        $compatibilityError = app(ContentMediaCompatibility::class)
            ->compatibilityError($content->contentType?->slug, $uploadedFile);

        if ($compatibilityError !== null) {
            throw ValidationException::withMessages(['file' => $compatibilityError]);
        }

        $disk = Storage::disk('local');
        $storedPath = null;

        try {
            $extension = $uploadedFile->getClientOriginalExtension();
            $hashName = Str::random(40).($extension ? '.'.$extension : '');
            $directory = 'content_files/'.$content->id;

            $storedPath = $disk->putFileAs($directory, $uploadedFile, $hashName);

            $fileRecord = DB::transaction(function () use ($request, $content, $uploadedFile, $storedPath) {
                $latestVersion = ContentFile::where('content_id', $content->id)
                    ->lockForUpdate()
                    ->max('version') ?? 0;

                $nextVersion = $latestVersion + 1;

                $record = ContentFile::create([
                    'content_id' => $content->id,
                    'uploaded_by' => $request->user()->id,
                    'file_name' => $uploadedFile->getClientOriginalName(),
                    'file_path' => $storedPath,
                    'file_type' => $uploadedFile->getMimeType() ?: 'application/octet-stream',
                    'file_size' => $uploadedFile->getSize(),
                    'version' => $nextVersion,
                    'uploaded_at' => now(),
                ]);

                $activityType = ($nextVersion === 1) ? 'UPLOAD_FILE' : 'UPLOAD_NEW_VERSION';
                $description = ($nextVersion === 1)
                    ? "Mengunggah materi pertama (Versi 1) untuk konten '{$content->title}': {$record->file_name}"
                    : "Mengunggah revisi materi (Versi {$nextVersion}) untuk konten '{$content->title}': {$record->file_name}";

                ActivityLog::create([
                    'user_id' => $request->user()->id,
                    'activity' => $activityType,
                    'description' => $description,
                    'created_at' => now(),
                ]);

                return $record;
            });
        } catch (\Throwable $e) {
            if ($storedPath && $disk->exists($storedPath)) {
                $disk->delete($storedPath);
            }

            throw $e;
        }

        return back()->with('success', "File materi berhasil diunggah sebagai Versi {$fileRecord->version}.");
    }

    /**
     * Menyajikan preview file materi secara inline bagi pengguna yang berwenang.
     */
    public function preview(Request $request, Content $content, ContentFile $file)
    {
        Gate::authorize('viewFiles', $content);

        if ((int) $file->content_id !== (int) $content->id) {
            abort(404, 'File tidak ditemukan pada konten ini.');
        }

        if ($file->isExternalUrl()) {
            return redirect()->away((string) $file->file_path);
        }

        $disk = Storage::disk('local');

        if (! $disk->exists($file->file_path)) {
            abort(404, 'File fisik tidak ditemukan pada server.');
        }

        $mimeType = strtolower((string) $file->file_type);
        $inline = in_array($mimeType, self::INLINE_MIME_TYPES, true);

        $fileName = preg_replace('/[\x00-\x1F\x7F]/', '', basename((string) $file->file_name)) ?: 'file';
        $fileName = addcslashes($fileName, '"\\');

        return response()->file($disk->path($file->file_path), [
            'Content-Type' => $inline ? $mimeType : 'application/octet-stream',
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.$fileName.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    /**
     * Menyajikan gambar cover video secara inline bagi pengguna yang berwenang.
     */
    public function cover(Request $request, Content $content, ContentFile $file)
    {
        Gate::authorize('viewFiles', $content);

        if ((int) $file->content_id !== (int) $content->id || empty($file->cover_path)) {
            abort(404, 'Cover video tidak ditemukan.');
        }

        $disk = Storage::disk('local');
        if (! $disk->exists($file->cover_path)) {
            abort(404, 'File cover fisik tidak ditemukan pada server.');
        }

        return response()->file($disk->path($file->cover_path), [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    /**
     * Menyajikan gambar cover video secara publik via temporary signed URL (Reels cover_url).
     */
    public function serveSignedCover(Request $request, ContentFile $contentFile)
    {
        if (empty($contentFile->cover_path)) {
            abort(404, 'Cover video tidak ditemukan.');
        }

        $disk = Storage::disk('local');
        if (! $disk->exists($contentFile->cover_path)) {
            abort(404, 'File cover fisik tidak ditemukan pada server.');
        }

        return response()->file($disk->path($contentFile->cover_path), [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Mengunduh file materi secara aman melalui otorisasi server-side.
     */
    public function download(Request $request, Content $content, ContentFile $file)
    {
        Gate::authorize('viewFiles', $content);

        if ((int) $file->content_id !== (int) $content->id) {
            abort(404, 'File tidak ditemukan pada konten ini.');
        }

        if ($file->isExternalUrl()) {
            return redirect()->away((string) $file->file_path);
        }

        $disk = Storage::disk('local');

        if (! $disk->exists($file->file_path)) {
            abort(404, 'File fisik tidak ditemukan pada server.');
        }

        return $disk->download($file->file_path, $file->file_name);
    }

    /**
     * Menyajikan file materi secara publik via temporary signed URL untuk platform publishing (Composio/Meta).
     * Meta Instagram Graph API hanya menerima gambar JPEG, sehingga PNG/WEBP/GIF dikonversi otomatis ke JPEG.
     */
    public function serveSigned(Request $request, ContentFile $contentFile)
    {
        $disk = Storage::disk('local');

        if (! $disk->exists($contentFile->file_path)) {
            abort(404, 'File fisik tidak ditemukan pada server.');
        }

        $absolutePath = $disk->path($contentFile->file_path);
        $mimeType = strtolower((string) $contentFile->file_type);
        $inline = in_array($mimeType, self::INLINE_MIME_TYPES, true);

        $fileName = preg_replace('/[\x00-\x1F\x7F]/', '', basename((string) $contentFile->file_name)) ?: 'file';
        $fileName = addcslashes($fileName, '"\\');

        if (in_array($mimeType, ['image/png', 'image/webp', 'image/gif'], true)) {
            $jpegBinary = $this->convertImageToJpeg($absolutePath, $mimeType);
            if ($jpegBinary !== null) {
                $jpegName = preg_replace('/\.[^.]+$/', '', $fileName).'.jpg';

                return response($jpegBinary, 200, [
                    'Content-Type' => 'image/jpeg',
                    'Content-Length' => (string) strlen($jpegBinary),
                    'Content-Disposition' => 'inline; filename="'.$jpegName.'"',
                    'X-Content-Type-Options' => 'nosniff',
                ]);
            }
        }

        return response()->file($absolutePath, [
            'Content-Type' => $inline ? $mimeType : 'application/octet-stream',
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.$fileName.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Konversi gambar PNG/WEBP/GIF menjadi JPEG (latar putih untuk alpha) agar diterima Instagram Graph API.
     */
    private function convertImageToJpeg(string $absolutePath, string $mimeType): ?string
    {
        if (! function_exists('imagejpeg')) {
            return null;
        }

        $source = match ($mimeType) {
            'image/png' => function_exists('imagecreatefrompng') ? @imagecreatefrompng($absolutePath) : false,
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($absolutePath) : false,
            'image/gif' => function_exists('imagecreatefromgif') ? @imagecreatefromgif($absolutePath) : false,
            default => false,
        };

        if ($source === false) {
            return null;
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $canvas = imagecreatetruecolor($width, $height);

        if ($canvas === false) {
            imagedestroy($source);

            return null;
        }

        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefilledrectangle($canvas, 0, 0, $width, $height, $white);
        imagecopy($canvas, $source, 0, 0, 0, 0, $width, $height);

        ob_start();
        imagejpeg($canvas, null, 92);
        $jpegBinary = ob_get_clean();

        imagedestroy($source);
        imagedestroy($canvas);

        return is_string($jpegBinary) && $jpegBinary !== '' ? $jpegBinary : null;
    }

    /**
     * Menghapus file materi tertentu.
     */
    public function destroy(Request $request, Content $content, ContentFile $file)
    {
        Gate::authorize('deleteFile', $content);

        if ((int) $file->content_id !== (int) $content->id) {
            abort(404, 'File tidak ditemukan pada konten ini.');
        }

        // Guard proteksi publikasi:
        // Jika konten sedang dalam antrean atau sudah dipublikasikan, file materi tidak boleh dihapus.
        $hasActivePublication = $content->publications()
            ->whereIn('status', [
                Publication::STATUS_PENDING,
                Publication::STATUS_PROCESSING,
                Publication::STATUS_PUBLISHED,
            ])
            ->exists();

        if ($hasActivePublication) {
            return back()->with('error', 'File materi tidak dapat dihapus karena konten sedang dalam antrean atau sudah dipublikasikan.');
        }

        $filePath = $file->file_path;
        $coverPath = $file->cover_path;
        $fileName = $file->file_name;
        $fileVersion = $file->version;

        DB::transaction(function () use ($request, $content, $file, $fileName, $fileVersion) {
            $file->delete();

            ActivityLog::create([
                'user_id' => $request->user()->id,
                'activity' => 'DELETE_FILE',
                'description' => "Menghapus materi Versi {$fileVersion} ('{$fileName}') dari konten '{$content->title}'.",
                'created_at' => now(),
            ]);
        });

        $disk = Storage::disk('local');
        if ($filePath && ! $file->isExternalUrl() && $disk->exists($filePath)) {
            $disk->delete($filePath);
        }
        if ($coverPath && $disk->exists($coverPath)) {
            $disk->delete($coverPath);
        }

        return back()->with('success', "File materi Versi {$fileVersion} berhasil dihapus.");
    }
}
