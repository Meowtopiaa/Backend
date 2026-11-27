<?php

namespace App\Modules\CatSocial\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cat\Models\Cat;
use App\Modules\CatSocial\Models\SocialPost;
use App\Modules\CatSocial\Models\SocialPostComment;
use App\Modules\CatSocial\Models\SocialPostCommentLike;
use App\Modules\CatSocial\Models\SocialPostLike;
use App\Modules\CatSocial\Services\SocialNotificationService;
use App\Modules\CatSocial\Services\SocialPresenter;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class TimelinePostController extends Controller
{
    public function __construct(
        private readonly SocialPresenter $presenter,
        private readonly SocialNotificationService $notificationService
    ) {}

    /**
     * GET /api/v1/social/posts
     * filter: 'recent' (kronologis + post admin promoted diselipkan di sela feed) | 'cat_of_the_day' (24h top score + fallback).
     */
    public function index(Request $request)
    {
        $validator = Validator::make($request->query(), [
            'filter' => ['nullable', 'string', 'in:recent,cat_of_the_day'],
        ]);
        if ($validator->fails()) {
            return ApiResponse::error('Parameter filter timeline tidak valid.', 422, 'VALIDATION_ERROR', $validator->errors());
        }

        $filter = $request->query('filter', 'recent');
        $viewer = $request->user();

        if ($filter === 'cat_of_the_day') {
            $normalPosts = SocialPost::query()
                ->where('is_promoted', false)
                ->with(['author', 'cat'])
                ->get();

            $cutoff = now()->subHours(24);
            $last24h = $normalPosts->filter(fn (SocialPost $p) => $p->created_at && $p->created_at->greaterThanOrEqualTo($cutoff));
            $pool = $last24h->isNotEmpty() ? $last24h : $normalPosts;

            $formatted = $pool
                ->map(fn (SocialPost $p) => $this->presenter->formatPost($p, $viewer, true))
                ->sortByDesc(fn (array $p) => $p['likes_count'] + ($p['comments_count'] * 2) + $p['shares_count'])
                ->values()
                ->all();

            return ApiResponse::success($formatted, 'Timeline Cat of the Day berhasil dimuat.');
        }

        $normals = SocialPost::query()
            ->where('is_promoted', false)
            ->with(['author', 'cat'])
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (SocialPost $p) => $this->presenter->formatPost($p, $viewer, true))
            ->values();

        $promoted = SocialPost::query()
            ->where('is_promoted', true)
            ->with(['author', 'cat'])
            ->orderByDesc('created_at')
            ->first();

        if ($promoted) {
            $promotedFormatted = $this->presenter->formatPost($promoted, $viewer, true);
            if ($normals->count() >= 2) {
                $normals->splice(2, 0, [$promotedFormatted]);
            } else {
                $normals->push($promotedFormatted);
            }
        }

        return ApiResponse::success($normals->values()->all(), 'Timeline Terbaru berhasil dimuat.');
    }

    /**
     * GET /api/v1/social/posts/{postId}
     */
    public function show(Request $request, string $postId)
    {
        $post = SocialPost::query()->with(['author', 'cat'])->find($postId);
        if (!$post) {
            return ApiResponse::error('Postingan tidak ditemukan.', 404, 'NOT_FOUND');
        }

        return ApiResponse::success(
            $this->presenter->formatPost($post, $request->user(), true),
            'Detail postingan berhasil dimuat.'
        );
    }

    /**
     * POST /api/v1/social/posts
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'content' => ['required', 'string', 'min:1', 'max:2000'],
            'media_id' => ['nullable', 'string', 'size:26'],
            'cat_id' => ['nullable', 'string', 'size:26'],
            'is_unregistered_cat' => ['nullable', 'boolean'],
            'spot_text' => ['nullable', 'string', 'max:120'],
        ]);
        if ($validator->fails()) {
            return ApiResponse::error('Data postingan tidak valid.', 422, 'VALIDATION_ERROR', $validator->errors());
        }

        $catId = $request->input('cat_id');
        if ($catId && !Cat::query()->where('id', $catId)->exists()) {
            return ApiResponse::error('Kucing yang di-tag tidak ditemukan di Katalog Official.', 404, 'NOT_FOUND');
        }

        $mediaId = $request->input('media_id');
        if ($mediaId && !DB::table('media_files')->where('id', $mediaId)->whereNull('deleted_at')->exists()) {
            return ApiResponse::error('File media tidak ditemukan.', 404, 'NOT_FOUND');
        }

        $user = $request->user();
        $post = SocialPost::create([
            'user_id' => $user->id,
            'cat_id' => $catId ?: null,
            'is_unregistered_cat' => !$catId && (bool) $request->boolean('is_unregistered_cat', false),
            'media_id' => $mediaId ?: null,
            'spot_text' => $request->filled('spot_text') ? trim((string) $request->input('spot_text')) : null,
            'content' => trim((string) $request->input('content')),
            'is_promoted' => false,
            'shares_count' => 0,
        ]);

        $post->load(['author', 'cat']);

        return ApiResponse::created(
            $this->presenter->formatPost($post, $user, true),
            'Postingan berhasil dipublikasikan ke Timeline.'
        );
    }

    /**
     * POST /api/v1/social/posts/{postId}/like
     */
    public function toggleLike(Request $request, string $postId)
    {
        $post = SocialPost::query()->find($postId);
        if (!$post) {
            return ApiResponse::error('Postingan tidak ditemukan.', 404, 'NOT_FOUND');
        }

        $user = $request->user();
        $existing = SocialPostLike::query()
            ->where('post_id', $post->id)
            ->where('user_id', $user->id)
            ->first();

        if ($existing) {
            $existing->delete();
            $isLiked = false;
        } else {
            SocialPostLike::create([
                'post_id' => $post->id,
                'user_id' => $user->id,
            ]);
            $isLiked = true;

            $this->notificationService->notify(
                $post->user_id,
                $user,
                'post_like',
                'like',
                'post',
                $post->id,
                'menyukai postingan Timeline kamu.'
            );
        }

        $likesCount = SocialPostLike::query()->where('post_id', $post->id)->count();

        return ApiResponse::success([
            'post_id' => $post->id,
            'is_liked' => $isLiked,
            'likes_count' => $likesCount,
        ], 'Status suka postingan diperbarui.');
    }

    /**
     * POST /api/v1/social/posts/{postId}/share
     */
    public function share(Request $request, string $postId)
    {
        $post = SocialPost::query()->find($postId);
        if (!$post) {
            return ApiResponse::error('Postingan tidak ditemukan.', 404, 'NOT_FOUND');
        }

        $post->increment('shares_count');
        $post->refresh();

        return ApiResponse::success([
            'post_id' => $post->id,
            'shares_count' => (int) $post->shares_count,
        ], 'Jumlah bagikan postingan diperbarui.');
    }

    /**
     * POST /api/v1/social/posts/{postId}/comments
     */
    public function storeComment(Request $request, string $postId)
    {
        $post = SocialPost::query()->find($postId);
        if (!$post) {
            return ApiResponse::error('Postingan tidak ditemukan.', 404, 'NOT_FOUND');
        }

        $validator = Validator::make($request->all(), [
            'content' => ['required', 'string', 'min:1', 'max:1000'],
            'parent_id' => ['nullable', 'string', 'size:26'],
        ]);
        if ($validator->fails()) {
            return ApiResponse::error('Isi komentar tidak valid.', 422, 'VALIDATION_ERROR', $validator->errors());
        }

        $parentId = $request->input('parent_id');
        $parentComment = null;
        if ($parentId) {
            $parentComment = SocialPostComment::query()
                ->where('id', $parentId)
                ->where('post_id', $post->id)
                ->first();
            if (!$parentComment) {
                return ApiResponse::error('Komentar induk tidak ditemukan pada postingan ini.', 404, 'NOT_FOUND');
            }
        }

        $user = $request->user();
        $comment = SocialPostComment::create([
            'post_id' => $post->id,
            'user_id' => $user->id,
            'parent_id' => $parentId,
            'content' => trim((string) $request->input('content')),
        ]);

        $snippet = Str::limit($comment->content, 80);
        if ($parentComment) {
            $this->notificationService->notify(
                $parentComment->user_id,
                $user,
                'post_comment_reply',
                'reply',
                'post',
                $post->id,
                sprintf('membalas komentar kamu: "%s"', $snippet)
            );
        } else {
            $this->notificationService->notify(
                $post->user_id,
                $user,
                'post_comment',
                'comment',
                'post',
                $post->id,
                sprintf('mengomentari postingan Timeline kamu: "%s"', $snippet)
            );
        }

        return ApiResponse::created(
            $this->presenter->formatSingleComment($comment, SocialPostCommentLike::class, $user),
            'Komentar berhasil ditambahkan.'
        );
    }

    /**
     * POST /api/v1/social/posts/comments/{commentId}/like
     */
    public function toggleCommentLike(Request $request, string $commentId)
    {
        $comment = SocialPostComment::query()->find($commentId);
        if (!$comment) {
            return ApiResponse::error('Komentar tidak ditemukan.', 404, 'NOT_FOUND');
        }

        $user = $request->user();
        $existing = SocialPostCommentLike::query()
            ->where('comment_id', $comment->id)
            ->where('user_id', $user->id)
            ->first();

        if ($existing) {
            $existing->delete();
            $isLiked = false;
        } else {
            SocialPostCommentLike::create([
                'comment_id' => $comment->id,
                'user_id' => $user->id,
            ]);
            $isLiked = true;

            $this->notificationService->notify(
                $comment->user_id,
                $user,
                'post_comment_like',
                'like',
                'post',
                $comment->post_id,
                'menyukai komentar kamu di Timeline.'
            );
        }

        $likesCount = SocialPostCommentLike::query()->where('comment_id', $comment->id)->count();

        return ApiResponse::success([
            'comment_id' => $comment->id,
            'is_liked' => $isLiked,
            'likes_count' => $likesCount,
        ], 'Status suka komentar diperbarui.');
    }
}
