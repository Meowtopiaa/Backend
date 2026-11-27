<?php

namespace App\Modules\CatSocial\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SocialNotificationController extends Controller
{
    /**
     * GET /api/v1/social/notifications
     */
    public function index(Request $request)
    {
        $user = $request->user();

        $rows = DB::table('notifications')
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $user->id)
            ->where('type', 'like', 'social.%')
            ->orderByDesc('created_at')
            ->limit(50)
            ->get()
            ->map(function ($row) {
                $data = is_string($row->data) ? json_decode($row->data, true) : (array) $row->data;
                return [
                    'id' => $row->id,
                    'type' => $row->type,
                    'data' => $data ?: [],
                    'read_at' => $row->read_at,
                    'is_read' => $row->read_at !== null,
                    'created_at' => $row->created_at,
                ];
            })
            ->values()
            ->all();

        return ApiResponse::success($rows, 'Daftar notifikasi interaksi berhasil dimuat.');
    }

    /**
     * POST /api/v1/social/notifications/{id}/read
     */
    public function markRead(Request $request, string $id)
    {
        $row = DB::table('notifications')
            ->where('id', $id)
            ->where('type', 'like', 'social.%')
            ->first();

        if (!$row) {
            return ApiResponse::error('Notifikasi tidak ditemukan.', 404, 'NOT_FOUND');
        }

        if ($row->notifiable_id !== $request->user()->id) {
            return ApiResponse::error('Tidak memiliki izin mengakses notifikasi ini.', 403, 'FORBIDDEN');
        }

        if ($row->read_at === null) {
            DB::table('notifications')->where('id', $id)->update([
                'read_at' => now(),
                'status' => 'READ',
                'updated_at' => now(),
            ]);
        }

        return ApiResponse::success(['id' => $id, 'is_read' => true], 'Notifikasi ditandai sudah dibaca.');
    }

    /**
     * POST /api/v1/social/notifications/read-all
     */
    public function markAllRead(Request $request)
    {
        $updated = DB::table('notifications')
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $request->user()->id)
            ->where('type', 'like', 'social.%')
            ->whereNull('read_at')
            ->update([
                'read_at' => now(),
                'status' => 'READ',
                'updated_at' => now(),
            ]);

        return ApiResponse::success(['marked_count' => $updated], 'Semua notifikasi ditandai sudah dibaca.');
    }
}
