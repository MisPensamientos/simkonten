<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class NotificationController extends Controller
{
    /**
     * Menampilkan daftar notifikasi milik pengguna terautentikasi (admin workspace).
     */
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Notification::class);

        $user = $request->user();
        $filter = $request->query('filter', 'all');

        $query = $user->notifications()
            ->with('content')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($filter === 'unread') {
            $query->whereNull('read_at');
        }

        $notifications = $query->paginate(15)->withQueryString();
        $unreadCount = $user->notifications()->whereNull('read_at')->count();

        return view('admin.notifications.index', compact('notifications', 'unreadCount', 'filter'));
    }

    /**
     * Menandai satu notifikasi spesifik sebagai sudah dibaca (read).
     */
    public function markAsRead(Request $request, Notification $notification)
    {
        Gate::authorize('markAsRead', $notification);

        if ($notification->read_at === null) {
            $notification->update(['read_at' => now()]);
        }

        return back()->with('success', 'Notifikasi telah ditandai sebagai sudah dibaca.');
    }

    /**
     * Endpoint JSON ringan untuk auto-refresh indikator notifikasi belum dibaca di header.
     */
    public function unreadSummary(Request $request)
    {
        Gate::authorize('viewAny', Notification::class);

        $unreadCount = $request->user()
            ->notifications()
            ->whereNull('read_at')
            ->count();

        return response()->json([
            'unread_count' => $unreadCount,
        ]);
    }
}
