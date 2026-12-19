<?php

namespace App\Modules\CatAdoption\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Riwayat keputusan admin (ADP-15). Hanya ditambah, tidak pernah diubah atau dihapus.
 */
class AdoptionDecisionLog extends Model
{
    use HasUlids;

    public const SUBJECT_APPLICATION = 'APPLICATION';
    public const SUBJECT_RETURN = 'RETURN';
    public const SUBJECT_ISSUE = 'ISSUE';

    public const SUBJECTS = [self::SUBJECT_APPLICATION, self::SUBJECT_RETURN, self::SUBJECT_ISSUE];

    public const UPDATED_AT = null;

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = ['subject_type', 'subject_id', 'action', 'from_status', 'to_status', 'note', 'actor_id'];

    protected $casts = ['created_at' => 'datetime'];

    /** Dipanggil di dalam transaksi keputusan agar log dan perubahan status tersimpan bersama. */
    public static function record(string $subjectType, string $subjectId, string $action, ?string $from, ?string $to, string $note, ?User $actor): self
    {
        return self::create([
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'action' => $action,
            'from_status' => $from,
            'to_status' => $to,
            'note' => $note,
            'actor_id' => $actor?->id,
        ]);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function toSummary(): array
    {
        return [
            'id' => $this->id,
            'subject_type' => $this->subject_type,
            'subject_id' => $this->subject_id,
            'action' => $this->action,
            'from_status' => $this->from_status,
            'to_status' => $this->to_status,
            'note' => $this->note,
            'actor' => $this->actor?->only(['id', 'name']),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
