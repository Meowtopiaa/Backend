<?php

namespace App\Modules\CatSocial\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cat\Models\Cat;
use App\Modules\CatSocial\Models\SocialPost;
use App\Modules\CatSocial\Services\SocialPresenter;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class AdminSocialController extends Controller
{
    public function __construct(
        private readonly SocialPresenter $presenter
    ) {}

    /**
     * POST /api/v1/admin/social/posts
     * Membuat postingan pengumuman komunitas (diselipkan ke feed, tidak di-pin paling atas).
     */
    public function storePromotedPost(Request $request)
    {
        $user = $request->user();
        if (!$user->can('cat.curate')) {
            return ApiResponse::error('Anda tidak memiliki izin mengelola postingan komunitas.', 403, 'FORBIDDEN');
        }

        $validator = Validator::make($request->all(), [
            'content' => ['required', 'string', 'min:1', 'max:2000'],
            'media_id' => ['nullable', 'string', 'size:26'],
            'cat_id' => ['nullable', 'string', 'size:26'],
            'is_unregistered_cat' => ['nullable', 'boolean'],
            'spot_text' => ['nullable', 'string', 'max:120'],
            'is_promoted' => ['nullable', 'boolean'],
        ]);
        if ($validator->fails()) {
            return ApiResponse::error('Data postingan admin tidak valid.', 422, 'VALIDATION_ERROR', $validator->errors());
        }

        $catId = $request->input('cat_id');
        if ($catId && !Cat::query()->where('id', $catId)->exists()) {
            return ApiResponse::error('Kucing yang di-tag tidak ditemukan.', 404, 'NOT_FOUND');
        }

        $mediaId = $request->input('media_id');
        if ($mediaId && !DB::table('media_files')->where('id', $mediaId)->whereNull('deleted_at')->exists()) {
            return ApiResponse::error('File media tidak ditemukan.', 404, 'NOT_FOUND');
        }

        $post = SocialPost::create([
            'user_id' => $user->id,
            'cat_id' => $catId ?: null,
            'is_unregistered_cat' => !$catId && (bool) $request->boolean('is_unregistered_cat', false),
            'media_id' => $mediaId ?: null,
            'spot_text' => $request->filled('spot_text') ? trim((string) $request->input('spot_text')) : 'Telkom University',
            'content' => trim((string) $request->input('content')),
            'is_promoted' => (bool) $request->boolean('is_promoted', true),
            'shares_count' => 0,
        ]);

        $post->load(['author', 'cat']);

        return ApiResponse::created(
            $this->presenter->formatPost($post, $user, true),
            'Postingan admin komunitas berhasil dibuat.'
        );
    }

    /**
     * POST /api/v1/admin/social/posts/{postId}/toggle-promote
     */
    public function togglePromote(Request $request, string $postId)
    {
        $user = $request->user();
        if (!$user->can('cat.curate')) {
            return ApiResponse::error('Anda tidak memiliki izin mengubah status promosi postingan.', 403, 'FORBIDDEN');
        }

        $post = SocialPost::query()->find($postId);
        if (!$post) {
            return ApiResponse::error('Postingan tidak ditemukan.', 404, 'NOT_FOUND');
        }

        $post->is_promoted = !$post->is_promoted;
        $post->save();

        return ApiResponse::success([
            'post_id' => $post->id,
            'is_promoted' => (bool) $post->is_promoted,
        ], 'Status promosi postingan diperbarui.');
    }
}
