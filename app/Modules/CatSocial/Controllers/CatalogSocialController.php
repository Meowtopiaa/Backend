<?php

namespace App\Modules\CatSocial\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cat\Models\Cat;
use App\Modules\CatSocial\Models\SocialCatComment;
use App\Modules\CatSocial\Models\SocialCatCommentLike;
use App\Modules\CatSocial\Models\SocialCatLike;
use App\Modules\CatSocial\Services\CatAiOverviewService;
use App\Modules\CatSocial\Services\SocialNotificationService;
use App\Modules\CatSocial\Services\SocialPresenter;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CatalogSocialController extends Controller
{
    public function __construct(
        private readonly SocialPresenter $presenter,
        private readonly CatAiOverviewService $aiOverviewService,
        private readonly SocialNotificationService $notificationService
    ) {}

    /**
     * GET /api/v1/social/catalog
     */
    public function index(Request $request)
    {
        $validator = Validator::make($request->query(), [
            'search' => ['nullable', 'string', 'max:100'],
            'zone' => ['nullable', 'string', 'max:60'],
            'sort' => ['nullable', 'string', 'in:popular,name,recent'],
        ]);
        if ($validator->fails()) {
            return ApiResponse::error('Parameter pencarian katalog tidak valid.', 422, 'VALIDATION_ERROR', $validator->errors());
        }

        $query = Cat::query()
            ->where('presence_status', 'ON_CAMPUS')
            ->where('verification_status', 'VERIFIED');

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $like = '%' . mb_strtolower($search) . '%';
            $query->where(function ($sub) use ($like) {
                $sub->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(color_pattern, \'\')) LIKE ?', [$like])
                    ->orWhereIn('territory_id', function ($tSub) use ($like) {
                        $tSub->select('id')
                            ->from('territories')
                            ->whereRaw('LOWER(name) LIKE ? OR LOWER(code) LIKE ?', [$like, $like]);
                    });
            });
        }

        $zone = trim((string) $request->query('zone', ''));
        $sort = $request->query('sort', 'name');
        if ($zone !== '' && strcasecmp($zone, 'Semua') !== 0) {
            if (strcasecmp($zone, 'Terpopuler') === 0) {
                $sort = 'popular';
            } else {
                $zLike = '%' . mb_strtolower($zone) . '%';
                $query->whereIn('territory_id', function ($tSub) use ($zLike) {
                    $tSub->select('id')
                        ->from('territories')
                        ->whereRaw('LOWER(name) LIKE ? OR LOWER(code) LIKE ?', [$zLike, $zLike]);
                });
            }
        }

        $cats = $query->orderBy('name')->get();
        $viewer = $request->user();

        $formatted = $cats
            ->map(fn (Cat $cat) => $this->presenter->formatCatalogCat($cat, $viewer, false))
            ->values();

        if ($sort === 'popular') {
            $formatted = $formatted->sortByDesc('likes_count')->values();
        }

        return ApiResponse::success($formatted->all(), 'Daftar Katalog Official berhasil dimuat.');
    }

    /**
     * GET /api/v1/social/catalog/{catId}
     */
    public function show(Request $request, string $catId)
    {
        $cat = Cat::query()->find($catId);
        if (!$cat) {
            return ApiResponse::error('Kucing tidak ditemukan di Katalog Official.', 404, 'NOT_FOUND');
        }

        return ApiResponse::success(
            $this->presenter->formatCatalogCat($cat, $request->user(), true),
            'Detail profil kucing berhasil dimuat.'
        );
    }

    /**
     * POST /api/v1/social/catalog/{catId}/like
     */
    public function toggleLike(Request $request, string $catId)
    {
        $cat = Cat::query()->find($catId);
        if (!$cat) {
            return ApiResponse::error('Kucing tidak ditemukan di Katalog Official.', 404, 'NOT_FOUND');
        }

        $user = $request->user();
        $existing = SocialCatLike::query()
            ->where('cat_id', $cat->id)
            ->where('user_id', $user->id)
            ->first();

        if ($existing) {
            $existing->delete();
            $isLiked = false;
        } else {
            SocialCatLike::create([
                'cat_id' => $cat->id,
                'user_id' => $user->id,
            ]);
            $isLiked = true;
        }

        $likesCount = SocialCatLike::query()->where('cat_id', $cat->id)->count();

        return ApiResponse::success([
            'cat_id' => $cat->id,
            'is_liked' => $isLiked,
            'likes_count' => $likesCount,
        ], $isLiked ? 'Kucing ditambahkan ke Favorit.' : 'Kucing dihapus dari Favorit.');
    }

    /**
     * POST /api/v1/social/catalog/{catId}/comments
     */
    public function storeComment(Request $request, string $catId)
    {
        $cat = Cat::query()->find($catId);
        if (!$cat) {
            return ApiResponse::error('Kucing tidak ditemukan di Katalog Official.', 404, 'NOT_FOUND');
        }

        $validator = Validator::make($request->all(), [
            'content' => ['required', 'string', 'min:1', 'max:1000'],
            'parent_id' => ['nullable', 'string', 'size:26'],
        ]);
        if ($validator->fails()) {
            return ApiResponse::error('Isi ulasan atau parent_id tidak valid.', 422, 'VALIDATION_ERROR', $validator->errors());
        }

        $parentId = $request->input('parent_id');
        $parentComment = null;
        if ($parentId) {
            $parentComment = SocialCatComment::query()
                ->where('id', $parentId)
                ->where('cat_id', $cat->id)
                ->first();
            if (!$parentComment) {
                return ApiResponse::error('Ulasan induk tidak ditemukan untuk kucing ini.', 404, 'NOT_FOUND');
            }
        }

        $user = $request->user();
        $comment = SocialCatComment::create([
            'cat_id' => $cat->id,
            'user_id' => $user->id,
            'parent_id' => $parentId,
            'content' => trim((string) $request->input('content')),
        ]);

        if ($parentComment === null) {
            $this->aiOverviewService->refreshForCat($cat);
        } else {
            $snippet = Str::limit($comment->content, 80);
            $this->notificationService->notify(
                $parentComment->user_id,
                $user,
                'cat_review_reply',
                'reply',
                'cat',
                $cat->id,
                sprintf('membalas ulasan kamu di Katalog %s: "%s"', $cat->name, $snippet)
            );
        }

        return ApiResponse::created([
            'comment' => $this->presenter->formatSingleComment($comment, SocialCatCommentLike::class, $user),
            'cat' => $this->presenter->formatCatalogCat($cat, $user, true),
        ], $parentComment ? 'Balasan ulasan terkirim.' : 'Ulasan tersimpan dan AI Overview diperbarui.');
    }

    /**
     * POST /api/v1/social/catalog/comments/{commentId}/like
     */
    public function toggleCommentLike(Request $request, string $commentId)
    {
        $comment = SocialCatComment::query()->with('cat')->find($commentId);
        if (!$comment) {
            return ApiResponse::error('Ulasan tidak ditemukan.', 404, 'NOT_FOUND');
        }

        $user = $request->user();
        $existing = SocialCatCommentLike::query()
            ->where('comment_id', $comment->id)
            ->where('user_id', $user->id)
            ->first();

        if ($existing) {
            $existing->delete();
            $isLiked = false;
        } else {
            SocialCatCommentLike::create([
                'comment_id' => $comment->id,
                'user_id' => $user->id,
            ]);
            $isLiked = true;

            $catName = $comment->cat?->name ?? 'kucing kampus';
            $this->notificationService->notify(
                $comment->user_id,
                $user,
                'cat_review_like',
                'like',
                'cat',
                $comment->cat_id,
                sprintf('menyukai ulasan kamu pada profil %s.', $catName)
            );
        }

        $likesCount = SocialCatCommentLike::query()->where('comment_id', $comment->id)->count();

        return ApiResponse::success([
            'comment_id' => $comment->id,
            'is_liked' => $isLiked,
            'likes_count' => $likesCount,
        ], 'Status suka ulasan diperbarui.');
    }
}
