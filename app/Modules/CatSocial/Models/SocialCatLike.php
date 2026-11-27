<?php

namespace App\Modules\CatSocial\Models;

use App\Models\User;
use App\Modules\Cat\Models\Cat;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SocialCatLike extends Model
{
    use HasUlids;

    protected $table = 'social_cat_likes';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'cat_id',
        'user_id',
    ];

    public function cat(): BelongsTo
    {
        return $this->belongsTo(Cat::class, 'cat_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
