<?php

namespace App\Modules\CatSocial\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SocialNotificationService
{
    /**
     * Kirim notifikasi interaksi sosial ke tabel resmi `notifications`.
     * Tidak mengirim notifikasi ke diri sendiri.
     */
    public function notify(
        ?string $recipientId,
        User $actor,
        string $type,
        string $interactionType,
        string $targetType,
        string $targetId,
        string $message
    ): void {
        if (!$recipientId || $recipientId === $actor->id) {
            return;
        }

        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(),
            'type' => 'social.' . $type,
            'notifiable_type' => User::class,
            'notifiable_id' => $recipientId,
            'data' => json_encode([
                'actor_id' => $actor->id,
                'actor_name' => $actor->name,
                'interaction_type' => $interactionType,
                'target_type' => $targetType,
                'target_id' => $targetId,
                'message' => $message,
            ]),
            'status' => 'SENT',
            'read_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
