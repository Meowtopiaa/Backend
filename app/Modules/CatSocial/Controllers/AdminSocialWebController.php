<?php

namespace App\Modules\CatSocial\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Cat\Models\Cat;
use App\Modules\Cat\Models\Territory;
use App\Modules\CatSocial\Models\SocialCatComment;
use App\Modules\CatSocial\Models\SocialPost;
use App\Modules\CatSocial\Models\SocialPostComment;
use App\Modules\CatSocial\Models\SocialPostLike;
use App\Modules\CatSocial\Services\CatAiOverviewService;
use App\Modules\Core\Services\MediaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AdminSocialWebController extends Controller
{
    public function __construct(
        private readonly MediaService $mediaService,
        private readonly CatAiOverviewService $aiOverviewService
    ) {}

    public function index(Request $request)
    {
        $this->authorizeSocialAdmin();

        $tab = (string) $request->query('tab', 'posts');
        if (!in_array($tab, ['posts', 'post-comments', 'cat-comments', 'users'], true)) {
            $tab = 'posts';
        }

        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'promoted' => trim((string) $request->query('promoted', '')),
            'status' => trim((string) $request->query('status', 'active')),
        ];

        $stats = [
            'total_posts' => SocialPost::count(),
            'promoted_posts' => SocialPost::where('is_promoted', true)->count(),
            'total_post_comments' => SocialPostComment::count(),
            'total_cat_comments' => SocialCatComment::count(),
            'total_users' => User::count(),
        ];

        $cats = Cat::query()->orderBy('name')->get(['id', 'name', 'unique_code']);
        $territories = Territory::query()->orderBy('code')->get(['id', 'code', 'name']);

        $posts = null;
        $postComments = null;
        $catComments = null;
        $users = null;

        if ($tab === 'posts') {
            $posts = $this->queryPosts($filters);
        } elseif ($tab === 'post-comments') {
            $postComments = $this->queryPostComments($filters);
        } elseif ($tab === 'cat-comments') {
            $catComments = $this->queryCatComments($filters);
        } elseif ($tab === 'users') {
            $users = $this->queryUsers($filters);
        }

        return view('catsocial::admin.index', [
            'tab' => $tab,
            'stats' => $stats,
            'filters' => $filters,
            'cats' => $cats,
            'territories' => $territories,
            'posts' => $posts,
            'postComments' => $postComments,
            'catComments' => $catComments,
            'users' => $users,
            'mediaService' => $this->mediaService,
        ]);
    }

    public function storePromotedPost(Request $request): RedirectResponse
    {
        $user = $this->authorizeSocialAdmin();

        $validated = $request->validate([
            'content' => ['required', 'string', 'min:1', 'max:2000'],
            'spot_text' => ['nullable', 'string', 'max:120'],
            'cat_tag' => ['nullable', 'string', 'max:36'],
            'cat_id' => ['nullable', 'string', 'size:26'],
            'is_unregistered_cat' => ['nullable', 'boolean'],
            'is_promoted' => ['nullable', 'boolean'],
            'media_file' => ['nullable', 'image', 'max:5120'],
        ]);

        $catTag = trim((string) ($validated['cat_tag'] ?? ''));
        $catId = $validated['cat_id'] ?? null;
        $isUnregisteredCat = (bool) $request->boolean('is_unregistered_cat', false);

        if ($catTag === 'unregistered') {
            $catId = null;
            $isUnregisteredCat = true;
        } elseif ($catTag !== '') {
            $catId = $catTag;
            $isUnregisteredCat = false;
        }

        if ($catId && !Cat::query()->where('id', $catId)->exists()) {
            return redirect('/admin/social?tab=posts')
                ->withErrors(['cat_tag' => 'Kucing yang dipilih tidak ditemukan.'])
                ->withInput();
        }

        $mediaId = null;
        if ($request->hasFile('media_file')) {
            try {
                $stored = $this->mediaService->store($request->file('media_file'), 'cat_photo', $user);
                $mediaId = $stored['id'];
            } catch (\Throwable $e) {
                return redirect('/admin/social?tab=posts')
                    ->withErrors(['media_file' => $e->getMessage()])
                    ->withInput();
            }
        }

        SocialPost::create([
            'user_id' => $user->id,
            'cat_id' => $catId ?: null,
            'is_unregistered_cat' => !$catId && $isUnregisteredCat,
            'media_id' => $mediaId,
            'spot_text' => !empty($validated['spot_text']) ? trim($validated['spot_text']) : 'Telkom University',
            'content' => trim($validated['content']),
            'is_promoted' => $request->boolean('is_promoted', true),
            'shares_count' => 0,
        ]);

        return redirect('/admin/social?tab=posts')->with('notice', 'Postingan admin komunitas berhasil dibuat.');
    }

    public function togglePromote(string $postId): RedirectResponse
    {
        $this->authorizeSocialAdmin();

        $post = SocialPost::query()->findOrFail($postId);
        $post->is_promoted = !$post->is_promoted;
        $post->save();

        $message = $post->is_promoted
            ? 'Postingan berhasil dipromosikan ke feed komunitas.'
            : 'Status promosi postingan dinonaktifkan.';

        return redirect('/admin/social?tab=posts')->with('notice', $message);
    }

    public function deletePost(string $postId): RedirectResponse
    {
        $this->authorizeSocialAdmin();

        $post = SocialPost::query()->findOrFail($postId);
        $post->delete();

        return redirect('/admin/social?tab=posts')->with('notice', 'Postingan berhasil dihapus dari feed.');
    }

    public function restorePost(string $postId): RedirectResponse
    {
        $this->authorizeSocialAdmin();

        $post = SocialPost::withTrashed()->findOrFail($postId);
        $post->restore();

        return redirect('/admin/social?tab=posts&status=trashed')->with('notice', 'Postingan berhasil dipulihkan.');
    }

    public function deletePostComment(string $commentId): RedirectResponse
    {
        $this->authorizeSocialAdmin();

        $comment = SocialPostComment::query()->findOrFail($commentId);
        $comment->delete();

        return redirect('/admin/social?tab=post-comments')->with('notice', 'Komentar/balasan timeline berhasil dihapus.');
    }

    public function restorePostComment(string $commentId): RedirectResponse
    {
        $this->authorizeSocialAdmin();

        $comment = SocialPostComment::withTrashed()->findOrFail($commentId);
        $comment->restore();

        return redirect('/admin/social?tab=post-comments&status=trashed')->with('notice', 'Komentar/balasan timeline berhasil dipulihkan.');
    }

    public function deleteCatComment(string $commentId): RedirectResponse
    {
        $this->authorizeSocialAdmin();

        $comment = SocialCatComment::query()->findOrFail($commentId);
        $cat = $comment->cat;
        $isTopLevel = $comment->parent_id === null;
        $comment->delete();

        if ($isTopLevel && $cat) {
            $this->aiOverviewService->refreshForCat($cat);
        }

        return redirect('/admin/social?tab=cat-comments')->with('notice', 'Ulasan/balasan katalog berhasil dihapus.');
    }

    public function restoreCatComment(string $commentId): RedirectResponse
    {
        $this->authorizeSocialAdmin();

        $comment = SocialCatComment::withTrashed()->findOrFail($commentId);
        $comment->restore();

        if ($comment->parent_id === null && $comment->cat) {
            $this->aiOverviewService->refreshForCat($comment->cat);
        }

        return redirect('/admin/social?tab=cat-comments&status=trashed')->with('notice', 'Ulasan/balasan katalog berhasil dipulihkan.');
    }

    public function toggleUserStatus(string $userId): RedirectResponse
    {
        $admin = $this->authorizeSocialAdmin();

        $target = User::query()->findOrFail($userId);

        if ($target->id === $admin->id) {
            return redirect('/admin/social?tab=users')
                ->withErrors(['user' => 'Anda tidak dapat menonaktifkan akun sendiri.']);
        }

        if ($target->hasRole('super_admin')) {
            return redirect('/admin/social?tab=users')
                ->withErrors(['user' => 'Akun Super Admin tidak dapat dinonaktifkan dari modul CatSocial.']);
        }

        $target->is_active = !$target->is_active;
        $target->save();

        if (!$target->is_active) {
            $target->tokens()->delete();
        }

        $message = $target->is_active
            ? "Akun {$target->name} berhasil diaktifkan kembali."
            : "Akun {$target->name} berhasil dinonaktifkan dan sesi login dicabut.";

        return redirect('/admin/social?tab=users')->with('notice', $message);
    }

    private function queryPosts(array $filters)
    {
        $query = SocialPost::query()
            ->with(['author:id,name,email,is_active', 'cat:id,name,unique_code'])
            ->withCount(['likes', 'comments'])
            ->orderByDesc('created_at');

        if ($filters['status'] === 'trashed') {
            $query->onlyTrashed();
        } elseif ($filters['status'] === 'all') {
            $query->withTrashed();
        }

        if ($filters['promoted'] === '1') {
            $query->where('is_promoted', true);
        } elseif ($filters['promoted'] === '0') {
            $query->where('is_promoted', false);
        }

        if ($filters['search'] !== '') {
            $like = '%' . mb_strtolower($filters['search'], 'UTF-8') . '%';
            $query->where(function ($sub) use ($like) {
                $sub->whereRaw('LOWER(content) LIKE ?', [$like])
                    ->orWhereRaw("LOWER(COALESCE(spot_text, '')) LIKE ?", [$like])
                    ->orWhereHas('author', function ($authorQ) use ($like) {
                        $authorQ->whereRaw('LOWER(name) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(email) LIKE ?', [$like]);
                    });
            });
        }

        return $query->paginate(15)->withQueryString();
    }

    private function queryPostComments(array $filters)
    {
        $query = SocialPostComment::query()
            ->with(['author:id,name,email', 'post:id,content', 'parent:id,content'])
            ->orderByDesc('created_at');

        if ($filters['status'] === 'trashed') {
            $query->onlyTrashed();
        } elseif ($filters['status'] === 'all') {
            $query->withTrashed();
        }

        if ($filters['search'] !== '') {
            $like = '%' . mb_strtolower($filters['search'], 'UTF-8') . '%';
            $query->where(function ($sub) use ($like) {
                $sub->whereRaw('LOWER(content) LIKE ?', [$like])
                    ->orWhereHas('author', function ($authorQ) use ($like) {
                        $authorQ->whereRaw('LOWER(name) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(email) LIKE ?', [$like]);
                    });
            });
        }

        return $query->paginate(15)->withQueryString();
    }

    private function queryCatComments(array $filters)
    {
        $query = SocialCatComment::query()
            ->with(['author:id,name,email', 'cat:id,name,unique_code', 'parent:id,content'])
            ->orderByDesc('created_at');

        if ($filters['status'] === 'trashed') {
            $query->onlyTrashed();
        } elseif ($filters['status'] === 'all') {
            $query->withTrashed();
        }

        if ($filters['search'] !== '') {
            $like = '%' . mb_strtolower($filters['search'], 'UTF-8') . '%';
            $query->where(function ($sub) use ($like) {
                $sub->whereRaw('LOWER(content) LIKE ?', [$like])
                    ->orWhereHas('cat', function ($catQ) use ($like) {
                        $catQ->whereRaw('LOWER(name) LIKE ?', [$like]);
                    })
                    ->orWhereHas('author', function ($authorQ) use ($like) {
                        $authorQ->whereRaw('LOWER(name) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(email) LIKE ?', [$like]);
                    });
            });
        }

        return $query->paginate(15)->withQueryString();
    }

    private function queryUsers(array $filters)
    {
        $query = User::query()
            ->with('roles')
            ->select('users.*')
            ->selectSub(
                SocialPost::query()
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('social_posts.user_id', 'users.id'),
                'social_posts_count'
            )
            ->selectSub(
                SocialPostComment::query()
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('social_post_comments.user_id', 'users.id'),
                'social_post_comments_count'
            )
            ->selectSub(
                SocialCatComment::query()
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('social_cat_comments.user_id', 'users.id'),
                'social_cat_comments_count'
            )
            ->orderByDesc('created_at');

        if ($filters['status'] === 'inactive') {
            $query->where('is_active', false);
        } elseif ($filters['status'] === 'active_only') {
            $query->where('is_active', true);
        }

        if ($filters['search'] !== '') {
            $like = '%' . mb_strtolower($filters['search'], 'UTF-8') . '%';
            $query->where(function ($sub) use ($like) {
                $sub->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$like]);
            });
        }

        return $query->paginate(15)->withQueryString();
    }

    private function authorizeSocialAdmin()
    {
        Auth::shouldUse('web');
        $user = Auth::guard('web')->user();

        if (!$user || !$user->can('cat.curate')) {
            abort(403, 'Anda tidak memiliki izin mengelola modul CatSocial.');
        }

        return $user;
    }
}
