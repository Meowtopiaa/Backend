<?php

namespace App\Modules\CatAdoption\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pengajuan pengembalian (ADP-11, ADP-12).
 */
class AdoptionReturn extends Model
{
    use HasUlids;

    public const TYPE_REGULAR = 'REGULAR';
    public const TYPE_EMERGENCY = 'EMERGENCY';

    public const STATUS_PENDING = 'PENDING';
    public const STATUS_APPROVED = 'APPROVED';
    public const STATUS_CHANGES_REQUESTED = 'CHANGES_REQUESTED';
    public const STATUS_REJECTED = 'REJECTED';
    public const STATUS_VERIFIED = 'VERIFIED';

    protected $keyType = 'string';
    public $incrementing = false;

    protected $attributes = [
        'type' => self::TYPE_REGULAR,
        'status' => self::STATUS_PENDING,
    ];

    protected $fillable = [
        'adoption_id',
        'type',
        'reason',
        'status',
        'proof_media_id',
        'return_location',
        'verified_by',
        'verified_at',
        'decision_note',
        'decided_by',
        'decided_at',
        'evidence_submitted_at',
    ];

    protected $casts = [
        'verified_at' => 'datetime',
        'decided_at' => 'datetime',
        'evidence_submitted_at' => 'datetime',
    ];

    /** Lokasi pengembalian tidak dikirim (aturan 9). */
    public function toSummary(): array
    {
        return [
            'id' => $this->id,
            'adoption_id' => $this->adoption_id,
            'type' => $this->type,
            'status' => $this->status,
            'reason' => $this->reason,
            'decision_note' => $this->decision_note,
            'decided_at' => $this->decided_at?->toIso8601String(),
            'proof_media_id' => $this->proof_media_id,
            'evidence_submitted_at' => $this->evidence_submitted_at?->toIso8601String(),
            'verified_at' => $this->verified_at?->toIso8601String(),
        ];
    }

    /**
     * Ringkasan untuk adopter di Kucing Saya. Tanpa media bukti, lokasi, dan aktor admin;
     * decision_note ditampilkan agar adopter tahu alasan keputusan atau perbaikan yang diminta.
     */
    public function toAdopterSummary(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'status' => $this->status,
            'reason' => $this->reason,
            'decision_note' => $this->decision_note,
            'decided_at' => $this->decided_at?->toIso8601String(),
            'evidence_submitted_at' => $this->evidence_submitted_at?->toIso8601String(),
        ];
    }

    public function adoption(): BelongsTo
    {
        return $this->belongsTo(Adoption::class, 'adoption_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
