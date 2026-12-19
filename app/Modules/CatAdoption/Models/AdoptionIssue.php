<?php

namespace App\Modules\CatAdoption\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Laporan kendala adopter (ADP-13). Foto tidak wajib, tidak menutup adopsi.
 */
class AdoptionIssue extends Model
{
    use HasUlids;

    public const STATUS_OPEN = 'OPEN';
    public const STATUS_IN_PROGRESS = 'IN_PROGRESS';
    public const STATUS_RESOLVED = 'RESOLVED';

    public const STATUSES = [self::STATUS_OPEN, self::STATUS_IN_PROGRESS, self::STATUS_RESOLVED];

    /** ADP-13: sakit, hilang, meninggal, QR rusak, perawatan, lainnya. */
    public const TYPES = ['SICK', 'MISSING', 'DECEASED', 'DAMAGED_QR', 'CARE', 'OTHER'];

    protected $keyType = 'string';
    public $incrementing = false;

    protected $attributes = [
        'status' => self::STATUS_OPEN,
    ];

    protected $fillable = [
        'adoption_id',
        'type',
        'description',
        'media_id',
        'status',
        'handled_by',
        'incident_report_id',
        'incident_requested',
        'handle_note',
        'handled_at',
    ];

    protected $casts = [
        'incident_requested' => 'boolean',
        'handled_at' => 'datetime',
    ];

    public function toSummary(): array
    {
        return [
            'id' => $this->id,
            'adoption_id' => $this->adoption_id,
            'category' => $this->type,
            'description' => $this->description,
            'media_id' => $this->media_id,
            'status' => $this->status,
            'incident_requested' => $this->incident_requested,
            'incident_report_id' => $this->incident_report_id,
            'handle_note' => $this->handle_note,
            'handled_at' => $this->handled_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    public function adoption(): BelongsTo
    {
        return $this->belongsTo(Adoption::class, 'adoption_id');
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
