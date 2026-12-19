<?php

namespace App\Modules\CatSocial\Models;

use App\Modules\Cat\Models\Cat;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SocialCatAiOverview extends Model
{
    use HasUlids;

    protected $table = 'social_cat_ai_overviews';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'cat_id',
        'summary_text',
        'extracted_traits',
        'extracted_habits',
        'extracted_active_hours',
        'topics',
        'source_comments_count',
    ];

    protected $casts = [
        'topics' => 'array',
        'source_comments_count' => 'integer',
    ];

    public function cat(): BelongsTo
    {
        return $this->belongsTo(Cat::class, 'cat_id');
    }
}
