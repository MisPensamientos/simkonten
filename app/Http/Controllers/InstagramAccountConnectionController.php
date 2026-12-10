<?php

namespace App\Http\Controllers;

use App\Exceptions\Publishing\ComposioConnectionException;
use App\Models\InstagramAccount;
use App\Services\Instagram\InstagramAccountLifecycleService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

/**
 * ACC-03: Endpoint backend untuk lifecycle koneksi akun Instagram.
 * ACC-04: Halaman Account List & Detail (UI) di controller yang sama.
 *
 * Controller ini adalah satu-satunya boundary HTTP untuk akun Instagram.
 * ACC-04 hanya MENAMBAHKAN dua action baca (`index`, `show`); seluruh action
 * lifecycle (`connect`, `callback`, `verify`, `reconnect`, `disconnect`) tidak
 * diubah, sehingga UI memakai ulang endpoint yang sudah ada dan tidak ada
 * endpoint lifecycle kedua.
 *
 * Batas tanggung jawab: controller hanya memvalidasi input, memeriksa
 * otorisasi, memanggil lifecycle service, dan menerjemahkan hasil/exception
 * menjadi respons HTTP. Seluruh logika domain ada di service.
 */
class InstagramAccountConnectionController extends Controller
{
    /**
     * Kunci session untuk sesi link yang sedang menunggu callback.
     */
    private const SESSION_PENDING_KEY = 'instagram_account.pending_link';

    /**
     * Jumlah akun per halaman pada Account List.
     */
    private const PER_PAGE = 10;

    /**
     * Batas umur sesi link yang menunggu penyelesaian, dalam menit.
     *
     * Sesi link Composio punya `expires_at` sendiri; batas ini hanya pengaman
     * lokal agar sesi yang jelas kedaluwarsa tidak dipertahankan selamanya di
     * session pengguna.
     */
    private const PENDING_LINK_TTL_MINUTES = 60;

    /**
     * Nilai route segmen yang TIDAK boleh diperlakukan sebagai route-model
     * binding akun.
     *
     * Kompatibilitas mundur: pada ACC-03 `/callback` didaftarkan SETELAH
     * `POST /` dan tidak pernah bertabrakan karena method-nya berbeda. Sejak
     * ACC-04 ada `GET /{instagramAccount}`, sehingga `GET /callback` dapat
     * ditafsirkan sebagai binding akun bernama "callback". Null binding sudah
     * mencegah 404 pada data nyata, tetapi route tetap dapat cocok lebih dulu
     * dan menghasilkan 404 yang menyesatkan. Menolak literal ini secara
     * eksplisit membuat `/callback` selalu jatuh ke action `callback`.
     *
     * @var list<string>
     */
    private const RESERVED_ACCOUNT_SEGMENTS = ['callback'];

    public function __construct(
        private readonly InstagramAccountLifecycleService $lifecycle
    ) {}

    /**
     * ACCOUNT LIST (ACC-04) — daftar akun Instagram milik user yang sedang masuk.
     *
     * Hanya menampilkan akun milik user sendiri, sesuai policy ACC-02 §6
     * (connected account tidak boleh dipakai silang tanpa authorization).
     */
    public function index(Request $request)
    {
        Gate::authorize('viewAny', InstagramAccount::class);

        // Seluruh query dibatasi pada kepemilikan user yang sedang masuk — ini
        // juga yang membuat test "hanya menampilkan akun yang authorized" lulus.
        //
        // ACC-05 §9/§10: "akun" berarti baris aktif yang identitasnya sudah
        // terverifikasi. Baris tanpa identitas (sisa percobaan OAuth) dan baris
        // yang sudah digantikan TIDAK dihitung dan TIDAK ditampilkan — itulah
        // yang menghapus baris "Akun belum terverifikasi" dari daftar.
        $owned = InstagramAccount::query()
            ->where('user_id', $request->user()->id)
            ->active();

        $accounts = (clone $owned)
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // Ringkasan dihitung atas SELURUH akun milik user, bukan hanya halaman
        // yang sedang tampil.
        $statusCounts = (clone $owned)
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $connectedCount = (int) $statusCounts->get(InstagramAccount::STATUS_CONNECTED, 0);
        $disconnectedCount = (int) $statusCounts->get(InstagramAccount::STATUS_DISCONNECTED, 0);
        $errorCount = (int) $statusCounts->get(InstagramAccount::STATUS_ERROR, 0);

        return view('admin.instagram-accounts.index', [
            'accounts' => $accounts,
            'connectedCount' => $connectedCount,
            'disconnectedCount' => $disconnectedCount,
            'errorCount' => $errorCount,
            // ACC-05: sesi koneksi yang belum selesai ditampilkan sebagai
            // ajakan menyelesaikan verifikasi, bukan sebagai baris akun.
            'hasPendingLink' => $this->pendingLink($request) !== null,
        ]);
    }

    /**
     * ACCOUNT DETAIL (ACC-04) — detail satu akun Instagram.
     *
     * Otorisasi tetap milik policy: memeriksa admin aktif DAN kepemilikan akun.
     * Akun milik user lain menghasilkan 403, bukan tampilan yang disamarkan.
     */
    public function show(Request $request, string $instagramAccount)
    {
        $account = $this->resolveAccountOrFail($instagramAccount);

        Gate::authorize('view', $account);

        return view('admin.instagram-accounts.show', ['account' => $account]);
    }

    /**
     * Resolusi akun dari segmen route.
     *
     * Route sengaja TIDAK memakai route-model binding implisit: binding Laravel
     * melempar 404 lebih dulu untuk nilai yang tidak ada, sehingga request
     * terhadap akun milik user lain akan menghasilkan 404 — bukan 403. Policy
     * adalah source of truth otorisasi (ACC-04 §5), jadi akun yang ada tetapi
     * bukan milik pemanggil HARUS menghasilkan penolakan otorisasi yang jujur.
     *
     * Segmen yang direservasi (mis. `callback`) diperlakukan sebagai tidak
     * ditemukan, sehingga route literal lain tetap dapat menangani dirinya
     * sendiri.
     */
    private function resolveAccountOrFail(string $instagramAccount): InstagramAccount
    {
        if (in_array($instagramAccount, self::RESERVED_ACCOUNT_SEGMENTS, true) || ! ctype_digit($instagramAccount)) {
            abort(404);
        }

        return InstagramAccount::findOrFail((int) $instagramAccount);
    }

    /**
     * CONNECT — mulai sesi koneksi akun Instagram baru.
     *
     * ACC-05 §2: TIDAK ada baris InstagramAccount yang dibuat di sini. Hanya
     * sesi OAuth yang dimulai; akun lahir saat `complete()` berhasil
     * memverifikasi identitasnya. Sesi yang menunggu disimpan pada mekanisme
     * pending state yang sudah ada (session), bukan sistem OAuth baru.
     */
    public function connect(Request $request)
    {
        // Membuat akun Instagram baru adalah aksi tingkat "create"; mengikuti
        // policy ACC-02 (admin aktif), bukan sistem role baru.
        Gate::authorize('create', InstagramAccount::class);

        try {
            $result = $this->lifecycle->connect(
                $request->user(),
                $this->callbackUrl()
            );
        } catch (ComposioConnectionException $e) {
            return back()->withErrors(['instagram_connection' => $e->getMessage()]);
        }

        // Simpan konteks sesi link agar callback/penyelesaian dapat dicocokkan.
        // Parameter yang datang pada callback saja BUKAN bukti kepemilikan
        // (ACC-01), jadi pencocokan ini bersifat tambahan — verifikasi tetap
        // server-side.
        $this->rememberPendingLink($request, $result['connected_account_id']);

        if (empty($result['redirect_url'])) {
            return back()->withErrors([
                'instagram_connection' => 'Composio tidak mengembalikan URL otorisasi untuk sesi ini.',
            ]);
        }

        return redirect()->away($result['redirect_url']);
    }

    /**
     * Simpan sesi link yang menunggu penyelesaian.
     *
     * ACC-05 §2: yang disimpan adalah reference koneksinya, BUKAN id baris
     * InstagramAccount — karena pada titik ini baris tersebut memang belum ada.
     */
    private function rememberPendingLink(Request $request, string $connectedAccountId): void
    {
        $request->session()->put(self::SESSION_PENDING_KEY, [
            'connected_account_id' => $connectedAccountId,
            'started_at' => now()->toIso8601String(),
        ]);
    }

    /**
     * Sesi link yang sedang menunggu, bila masih berlaku.
     *
     * Mengembalikan null bila tidak ada sesi, isinya tidak lengkap, atau sesi
     * sudah lebih tua dari TTL. Sesi kedaluwarsa diperlakukan sebagai tidak ada
     * sehingga user diarahkan memulai Connect ulang, bukan menyelesaikan sesi
     * yang sudah tidak valid di sisi Composio.
     *
     * @return array{connected_account_id: string}|null
     */
    private function pendingLink(Request $request): ?array
    {
        $pending = $request->session()->get(self::SESSION_PENDING_KEY);

        if (! is_array($pending) || ! isset($pending['connected_account_id'])) {
            return null;
        }

        $connectedAccountId = $pending['connected_account_id'];

        if (! is_string($connectedAccountId) || $connectedAccountId === '') {
            return null;
        }

        $startedAt = $pending['started_at'] ?? null;

        if (is_string($startedAt)) {
            try {
                // diffInMinutes() bersifat BERTANDA di Carbon 3: memanggilnya
                // sebagai now()->diffInMinutes($masa_lalu) menghasilkan nilai
                // negatif dan pemeriksaan TTL tidak akan pernah menyala. Karena
                // itu umurnya dihitung sebagai selisih absolut dari waktu mulai.
                $ageInMinutes = abs(Carbon::parse($startedAt)->diffInMinutes(now()));

                if ($ageInMinutes > self::PENDING_LINK_TTL_MINUTES) {
                    $request->session()->forget(self::SESSION_PENDING_KEY);

                    return null;
                }
            } catch (\Throwable) {
                // Waktu sesi tidak terbaca → perlakukan sebagai kedaluwarsa.
                $request->session()->forget(self::SESSION_PENDING_KEY);

                return null;
            }
        }

        return ['connected_account_id' => $connectedAccountId];
    }

    /**
     * COMPLETE — selesaikan sesi koneksi yang menunggu.
     *
     * ACC-05 §2: identitas diverifikasi lebih dulu, baru akun dibuat/digabungkan.
     * Endpoint ini ada karena callback Composio bersifat `conditional` (ACC-01) —
     * pada konfigurasi default user kembali ke halaman sukses milik Composio dan
     * callback SIMKONTEN tidak pernah dipanggil. Tanpa jalur ini, Connect tidak
     * akan pernah menghasilkan akun.
     *
     * Yang dipakai tetap mekanisme pending state yang sudah ada: reference
     * koneksi yang tersimpan di session, bukan sistem OAuth baru.
     */
    public function complete(Request $request)
    {
        Gate::authorize('create', InstagramAccount::class);

        $pending = $this->pendingLink($request);

        if ($pending === null) {
            return back()->withErrors([
                'instagram_connection' => 'Tidak ada sesi koneksi Instagram yang sedang menunggu penyelesaian. Silakan mulai ulang proses Connect.',
            ]);
        }

        try {
            $result = $this->lifecycle->completeConnection(
                $request->user(),
                $pending['connected_account_id']
            );
        } catch (ComposioConnectionException $e) {
            // Sesi dibiarkan menunggu: user dapat mencoba menyelesaikan lagi
            // (mis. setelah menyelesaikan otorisasi di sisi Instagram).
            return back()->withErrors(['instagram_connection' => $e->getMessage()]);
        }

        // Sesi selesai — tidak ada lagi yang menunggu.
        $request->session()->forget(self::SESSION_PENDING_KEY);

        $account = $result['account'];

        return redirect()
            ->route('admin.instagram-accounts.index')
            ->with('success', $this->completionMessage($account, $result));
    }

    /**
     * Pesan hasil penyelesaian koneksi.
     *
     * Dibedakan agar perilaku penggabungan ACC-05 terlihat oleh pengguna:
     * identitas yang sudah punya akun tidak menghasilkan akun kedua.
     *
     * @param  array{created: bool, reused: bool, adopted_reference: bool, revoked_reference: ?string}  $result
     */
    private function completionMessage(InstagramAccount $account, array $result): string
    {
        $handle = $account->username !== null ? '@'.$account->username : 'akun Instagram';

        if ($result['created']) {
            return "Akun Instagram {$handle} berhasil terhubung.";
        }

        return "Akun Instagram {$handle} sudah terhubung sebelumnya. Data akun yang ada diperbarui, bukan diduplikasi.";
    }

    /**
     * CALLBACK — titik kembali setelah user menyelesaikan otorisasi.
     *
     * Callback ini NYATA, bukan dummy: ia memvalidasi sesi yang menunggu, lalu
     * melakukan verifikasi server-side (connected account + identity) sebelum
     * akun ditandai CONNECTED. Tidak ada penandaan sukses hanya karena user
     * kembali ke halaman ini.
     *
     * Catatan (ACC-01, `conditional`): secara default user kembali ke halaman
     * sukses milik Composio dan callback ini tidak dipanggil. Route ini hanya
     * terpakai bila verifier/callback URL diarahkan ke SIMKONTEN.
     */
    public function callback(Request $request)
    {
        $pending = $this->pendingLink($request);

        if ($pending === null) {
            return redirect()
                ->route('admin.instagram-accounts.index')
                ->withErrors([
                    'instagram_connection' => 'Tidak ada sesi koneksi Instagram yang sedang menunggu verifikasi.',
                ]);
        }

        try {
            $result = $this->lifecycle->completeConnection(
                $request->user(),
                $pending['connected_account_id']
            );
        } catch (ComposioConnectionException $e) {
            return redirect()
                ->route('admin.instagram-accounts.index')
                ->withErrors(['instagram_connection' => $e->getMessage()]);
        }

        $request->session()->forget(self::SESSION_PENDING_KEY);

        $account = $result['account'];

        return redirect()
            ->route('admin.instagram-accounts.index')
            ->with('success', $this->completionMessage($account, $result));
    }

    /**
     * VERIFY — verifikasi ulang koneksi dan identitas sebuah akun.
     */
    public function verify(Request $request, InstagramAccount $instagramAccount)
    {
        // Policy ACC-02 memeriksa admin aktif DAN kepemilikan akun.
        Gate::authorize('update', $instagramAccount);

        $account = $this->lifecycle->verify($instagramAccount);

        if ($account->isConnected()) {
            return back()->with('success', "Koneksi Instagram @{$account->username} terverifikasi.");
        }

        return back()->withErrors([
            'instagram_connection' => $account->last_error
                ?? 'Koneksi Instagram belum berstatus aktif di Composio.',
        ]);
    }

    /**
     * RECONNECT — jalankan ulang alur /link untuk akun yang sudah ada.
     */
    public function reconnect(Request $request, InstagramAccount $instagramAccount)
    {
        Gate::authorize('update', $instagramAccount);

        try {
            $result = $this->lifecycle->reconnect(
                $instagramAccount,
                $request->user(),
                $this->callbackUrl()
            );
        } catch (ComposioConnectionException $e) {
            return back()->withErrors(['instagram_connection' => $e->getMessage()]);
        }

        $this->rememberPendingLink($request, $result['account']->connected_account_id);

        if (empty($result['redirect_url'])) {
            return back()->withErrors([
                'instagram_connection' => 'Composio tidak mengembalikan URL otorisasi untuk sesi ini.',
            ]);
        }

        return redirect()->away($result['redirect_url']);
    }

    /**
     * DISCONNECT — putuskan akun dari sisi SIMKONTEN.
     *
     * Default: LOCAL ONLY dan reversible (baris akun tetap ada, koneksi
     * Composio tidak disentuh). Operasi eksternal harus diminta eksplisit
     * lewat input `external`, karena keputusan DELETE vs REVOKE belum final
     * (ACC-01 TBD #10).
     */
    public function disconnect(Request $request, InstagramAccount $instagramAccount)
    {
        Gate::authorize('update', $instagramAccount);

        $validated = $request->validate([
            'external' => ['nullable', 'in:none,revoke,delete'],
        ]);

        $external = $validated['external'] ?? 'none';

        try {
            $account = $this->lifecycle->disconnect(
                $instagramAccount,
                revoke: $external === 'revoke',
                delete: $external === 'delete'
            );
        } catch (ComposioConnectionException $e) {
            // Operasi eksternal gagal → status lokal sengaja TIDAK diubah.
            return back()->withErrors(['instagram_connection' => $e->getMessage()]);
        }

        return back()->with('success', 'Akun Instagram telah diputuskan dari SIMKONTEN.');
    }

    /**
     * URL callback yang diberikan ke Composio saat membuat sesi link.
     *
     * Diturunkan dari route aplikasi (route() menghasilkan URL absolut sesuai
     * APP_URL). Bila project tidak dikonfigurasi memakai callback URL,
     * Composio memakai halaman sukses miliknya sendiri.
     */
    private function callbackUrl(): ?string
    {
        try {
            return route('admin.instagram-accounts.callback');
        } catch (\Throwable) {
            return null;
        }
    }
}
