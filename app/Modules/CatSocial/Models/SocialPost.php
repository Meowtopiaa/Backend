<?php

namespace App\Modules\CatSocial\Models;

use App\Models\User;
use App\Modules\Cat\Models\Cat;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SocialPost extends Model
{
    use HasUlids, SoftDeletes;

    protected $table = 'social_posts';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'user_id',
        'cat_id',
        'is_unregistered_cat',
        'media_id',
        'spot_text',
        'content',
        'is_promoted',
        'shares_count',
    ];

    protected $casts = [
        'is_unregistered_cat' => 'boolean',
        'is_promoted' => 'boolean',
        'shares_count' => 'integer',
    ];

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function cat(): BelongsTo
    {
        return $this->belongsTo(Cat::class, 'cat_id');
    }

    public function likes(): HasMany
    {
        return $this->hasMany(SocialPostLike::class, 'post_id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(SocialPostComment::class, 'post_id');
    }

    public function topLevelComments(): HasMany
    {
        return $this->hasMany(SocialPostComment::class, 'post_id')
            ->whereNull('parent_id')
            ->orderBy('created_at');
    }
}
