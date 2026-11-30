<?php

namespace App\Modules\CatSocial\Services;

use App\Models\User;
use App\Modules\Cat\Models\Cat;
use App\Modules\CatSocial\Models\SocialCatAiOverview;
use App\Modules\CatSocial\Models\SocialCatComment;
use App\Modules\CatSocial\Models\SocialCatCommentLike;
use App\Modules\CatSocial\Models\SocialCatLike;
use App\Modules\CatSocial\Models\SocialPost;
use App\Modules\CatSocial\Models\SocialPostComment;
use App\Modules\CatSocial\Models\SocialPostCommentLike;
use App\Modules\CatSocial\Models\SocialPostLike;
use App\Modules\Core\Services\MediaService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SocialPresenter
{
    public function __construct(
        private readonly MediaService $mediaService
    ) {}

    /**
     * Format profil kucing Katalog Official untuk UI Flutter.
     * Menjaga privasi: TIDAK pernah menyertakan unique_code, QR token, traits mentah, atau data sensitif.
     */
    public function formatCatalogCat(Cat $cat, User $viewer, bool $includeComments = false): array
    {
        $territory = $cat->territory_id
            ? DB::table('territories')->where('id', $cat->territory_id)->first(['name', 'code'])
            : null;

        $likesCount = SocialCatLike::query()->where('cat_id', $cat->id)->count();
        $isLiked = SocialCatLike::query()
            ->where('cat_id', $cat->id)
            ->where('user_id', $viewer->id)
            ->exists();

        $commentsCount = SocialCatComment::query()
            ->where('cat_id', $cat->id)
            ->whereNull('parent_id')
            ->count();

        $overview = SocialCatAiOverview::query()->where('cat_id', $cat->id)->first();

        $colorPattern = $cat->color_pattern ?: 'Domestik';
        $payload = [
            'id' => $cat->id,
            'name' => $cat->name,
            'fur_color' => $colorPattern,
            'fur_pattern' => $colorPattern,
            'color_pattern' => $colorPattern,
            'gender' => $cat->gender,
            'age_group' => $cat->age_group,
            'is_sterilized' => $cat->is_sterilized,
            'health_status' => $cat->health_status,
            'presence_status' => $cat->presence_status,
            'adoption_status' => $cat->adoption_status,
            'zone_name' => $territory?->code ?? $territory?->name ?? 'Kampus Tel-U',
            'photo_url' => $cat->primary_photo_media_id
                ? $this->mediaService->getUrl($cat->primary_photo_media_id)
                : null,
            'likes_count' => $likesCount,
            'comments_count' => $commentsCount,
            'is_liked' => $isLiked,
            'ai_overview' => $overview ? [
                'summary_text' => $overview->summary_text,
                'extracted_traits' => $overview->extracted_traits,
                'extracted_habits' => $overview->extracted_habits,
                'extracted_active_hours' => $overview->extracted_active_hours,
                'topics' => $overview->topics ?? [],
                'source_comments_count' => $overview->source_comments_count,
                'updated_at' => $overview->updated_at?->toIso8601String(),
            ] : null,
        ];

        if ($includeComments) {
            $topComments = SocialCatComment::query()
                ->where('cat_id', $cat->id)
                ->whereNull('parent_id')
                ->with(['author', 'replies.author'])
                ->orderByDesc('created_at')
                ->get();

            $payload['comments'] = $this->formatCommentCollection(
                $topComments,
                SocialCatCommentLike::class,
                $viewer
            );
        }

        return $payload;
    }

    /**
     * Format postingan Timeline Feed.
     * Menjaga privasi: TIDAK menyertakan unique_code kucing maupun email/no HP penulis.
     */
    public function formatPost(SocialPost $post, User $viewer, bool $includeComments = false): array
    {
        $author = $post->author;
        $cat = $post->cat;

        $likesCount = SocialPostLike::query()->where('post_id', $post->id)->count();
        $isLiked = SocialPostLike::query()
            ->where('post_id', $post->id)
            ->where('user_id', $viewer->id)
            ->exists();

        $commentsCount = SocialPostComment::query()->where('post_id', $post->id)->count();

        $catName = $cat?->name;
        if (!$catName && $post->is_unregistered_cat) {
            $catName = 'Tanpa Kalung · Belum Terdaftar';
        }

        $payload = [
            'id' => $post->id,
            'user_id' => $post->user_id,
            'author_name' => $author?->name ?? 'Pengguna Meowtopia',
            'author_handle' => $this->makeHandle($author?->name),
            'author_role' => $this->resolveRoleBadge($post, $author),
            'author_avatar_url' => $author?->avatar_media_id
                ? $this->mediaService->getUrl($author->avatar_media_id)
                : null,
            'cat_id' => $post->cat_id,
            'cat_name' => $catName,
            'spot_text' => $post->spot_text,
            'image_url' => $post->media_id
                ? $this->mediaService->getUrl($post->media_id)
                : null,
            'content' => $post->content,
            'is_promoted' => (bool) $post->is_promoted,
            'likes_count' => $likesCount,
            'comments_count' => $commentsCount,
            'shares_count' => (int) $post->shares_count,
            'is_liked' => $isLiked,
            'created_at' => $post->created_at?->toIso8601String(),
        ];

        if ($includeComments) {
            $topComments = SocialPostComment::query()
                ->where('post_id', $post->id)
                ->whereNull('parent_id')
                ->with(['author', 'replies.author'])
                ->orderBy('created_at')
                ->get();

            $payload['comments'] = $this->formatCommentCollection(
                $topComments,
                SocialPostCommentLike::class,
                $viewer
            );
        }

        return $payload;
    }

    /**
     * Format satu komentar beserta balasan bersarangnya.
     */
    public function formatSingleComment(
        SocialCatComment|SocialPostComment $comment,
        string $likeModelClass,
        User $viewer
    ): array {
        $comment->loadMissing(['author', 'replies.author']);

        $likesCount = $likeModelClass::query()->where('comment_id', $comment->id)->count();
        $isLiked = $likeModelClass::query()
            ->where('comment_id', $comment->id)
            ->where('user_id', $viewer->id)
            ->exists();

        return [
            'id' => $comment->id,
            'parent_id' => $comment->parent_id,
            'user_id' => $comment->user_id,
            'author_name' => $comment->author?->name ?? 'Teman Kucing',
            'author_role' => $this->userTypeLabel($comment->author?->user_type),
            'author_avatar_url' => $comment->author?->avatar_media_id
                ? $this->mediaService->getUrl($comment->author->avatar_media_id)
                : null,
            'content' => $comment->content,
            'likes_count' => $likesCount,
            'is_liked' => $isLiked,
            'created_at' => $comment->created_at?->toIso8601String(),
            'replies' => $comment->replies
                ->map(fn ($reply) => $this->formatSingleComment($reply, $likeModelClass, $viewer))
                ->values()
                ->all(),
        ];
    }

    private function formatCommentCollection(
        Collection $comments,
        string $likeModelClass,
        User $viewer
    ): array {
        return $comments
            ->map(fn ($comment) => $this->formatSingleComment($comment, $likeModelClass, $viewer))
            ->values()
            ->all();
    }

    private function resolveRoleBadge(SocialPost $post, ?User $author): string
    {
        if ($post->is_promoted || ($author && $author->can('cat.curate'))) {
            return 'Admin';
        }

        return $this->userTypeLabel($author?->user_type);
    }

    private function userTypeLabel(?string $userType): string
    {
        return match (strtoupper((string) $userType)) {
            'DOSEN' => 'Dosen',
            'STAF' => 'Staf Kampus',
            default => 'Mahasiswa',
        };
    }

    private function makeHandle(?string $name): string
    {
        $slug = preg_replace('/[^a-z0-9]+/', '', mb_strtolower($name ?? 'user'));
        return '@' . ($slug !== '' ? $slug : 'user');
    }
}
