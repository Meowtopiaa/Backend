<?php

namespace App\Modules\CatSocial\Tests\Feature;

use App\Models\User;
use App\Modules\Cat\Models\Cat;
use App\Modules\CatSocial\Models\SocialCatComment;
use App\Modules\CatSocial\Models\SocialPost;
use App\Modules\CatSocial\Models\SocialPostComment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class CatSocialApiTest extends TestCase
{
    use RefreshDatabase;

    private function makeCat(array $overrides = []): Cat
    {
        return Cat::create($overrides + [
            'unique_code' => 'CAT-' . Str::upper(Str::random(5)),
            'name' => 'Oyen',
            'color_pattern' => 'Oranye Tabby',
            'presence_status' => 'ON_CAMPUS',
            'verification_status' => 'VERIFIED',
        ]);
    }

    public function test_unauthenticated_requests_are_rejected(): void
    {
        $this->getJson('/api/v1/social/catalog')->assertUnauthorized();
        $this->getJson('/api/v1/social/posts')->assertUnauthorized();
        $this->getJson('/api/v1/social/notifications')->assertUnauthorized();
        $this->postJson('/api/v1/ai-overview', ['data' => 'Oyen suka tidur di TULT'])->assertUnauthorized();
    }

    public function test_catalog_index_and_detail_protect_private_fields(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $tultId = (string) Str::ulid();
        DB::table('territories')->insert([
            'id' => $tultId,
            'code' => 'TULT',
            'name' => 'Telkom University Landmark Tower',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $oyen = $this->makeCat([
            'unique_code' => 'CAT-SECRET-001',
            'name' => 'Oyen',
            'territory_id' => $tultId,
        ]);
        $mochi = $this->makeCat([
            'unique_code' => 'CAT-SECRET-002',
            'name' => 'Mochi',
        ]);

        $listRes = $this->getJson('/api/v1/social/catalog?zone=TULT')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Oyen')
            ->assertJsonMissingPath('data.0.unique_code');

        $this->assertStringNotContainsString('CAT-SECRET-001', $listRes->getContent());

        // Favoriting Mochi should put Mochi first in Terpopuler
        $this->postJson('/api/v1/social/catalog/' . $mochi->id . '/like')
            ->assertOk()
            ->assertJsonPath('data.is_liked', true)
            ->assertJsonPath('data.likes_count', 1);

        $this->getJson('/api/v1/social/catalog?zone=Terpopuler')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Mochi');

        $this->getJson('/api/v1/social/catalog/' . $oyen->id)
            ->assertOk()
            ->assertJsonPath('data.name', 'Oyen')
            ->assertJsonMissingPath('data.unique_code');
    }

    public function test_catalog_review_requires_idempotency_updates_ai_overview_and_notifies_reply(): void
    {
        $reviewer = User::factory()->create(['name' => 'Nadia Putri']);
        $replier = User::factory()->create(['name' => 'Raka Pratama']);
        $cat = $this->makeCat(['name' => 'Oyen']);

        Sanctum::actingAs($reviewer);

        // Missing Idempotency-Key returns 400
        $this->postJson('/api/v1/social/catalog/' . $cat->id . '/comments', [
            'content' => 'Kucing manja di TULT.',
        ])->assertStatus(400);

        // Validation error (empty content) returns 422
        $this->postJson('/api/v1/social/catalog/' . $cat->id . '/comments', [
            'content' => '',
        ], ['Idempotency-Key' => (string) Str::uuid()])->assertStatus(422);

        $reviewRes = $this->postJson('/api/v1/social/catalog/' . $cat->id . '/comments', [
            'content' => 'Jam 08.00 pagi tidur di jok motor kantin TULT, manja banget dan gemoy.',
        ], ['Idempotency-Key' => (string) Str::uuid()]);

        $reviewRes->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.cat.ai_overview.source_comments_count', 1);

        $summary = $reviewRes->json('data.cat.ai_overview.summary_text');
        $this->assertStringNotContainsString('—', $summary);
        $this->assertStringNotContainsString('–', $summary);
        $this->assertStringNotContainsString(';', $summary);

        $commentId = $reviewRes->json('data.comment.id');

        // Another user replies and likes the review -> Reviewer receives notifications
        Sanctum::actingAs($replier);
        $this->postJson('/api/v1/social/catalog/' . $cat->id . '/comments', [
            'parent_id' => $commentId,
            'content' => 'Setuju, sering di parkiran timur TULT.',
        ], ['Idempotency-Key' => (string) Str::uuid()])->assertStatus(201);

        $this->postJson('/api/v1/social/catalog/comments/' . $commentId . '/like')
            ->assertOk()
            ->assertJsonPath('data.is_liked', true)
            ->assertJsonPath('data.likes_count', 1);

        Sanctum::actingAs($reviewer);
        $notifRes = $this->getJson('/api/v1/social/notifications')->assertOk();
        $this->assertCount(2, $notifRes->json('data'));

        $notifId = $notifRes->json('data.0.id');

        // Another user cannot mark reviewer's notification as read -> 403
        Sanctum::actingAs($replier);
        $this->postJson('/api/v1/social/notifications/' . $notifId . '/read')
            ->assertStatus(403)
            ->assertJsonPath('code', 'FORBIDDEN');

        // Reviewer marks all notifications read
        Sanctum::actingAs($reviewer);
        $this->postJson('/api/v1/social/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('data.marked_count', 2);
    }

    public function test_timeline_posts_blending_cat_of_the_day_and_admin_rbac(): void
    {
        $student = User::factory()->create(['name' => 'Budi Mahasiswa', 'email' => 'budi.secret@student.telkomuniversity.ac.id']);
        $curator = User::factory()->create(['name' => 'Admin Komunitas']);
        Permission::firstOrCreate(['name' => 'cat.curate', 'guard_name' => 'sanctum']);
        Permission::firstOrCreate(['name' => 'cat.curate', 'guard_name' => 'web']);
        $curator->givePermissionTo('cat.curate');

        $oyen = $this->makeCat(['unique_code' => 'CAT-PRIV-99', 'name' => 'Oyen']);

        // Student cannot access admin endpoint
        Sanctum::actingAs($student);
        $this->postJson('/api/v1/admin/social/posts', [
            'content' => 'Pengumuman resmi',
        ], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertStatus(403)
            ->assertJsonPath('code', 'FORBIDDEN');

        // Curator creates promoted admin post
        Sanctum::actingAs($curator);
        $adminPostRes = $this->postJson('/api/v1/admin/social/posts', [
            'content' => 'OPEN COMMUNITY. Gabung relawan kucing Tel-U.',
            'spot_text' => 'Gedung Bangkit (Rektorat)',
        ], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertStatus(201)
            ->assertJsonPath('data.author_role', 'Admin')
            ->assertJsonPath('data.is_promoted', true);

        $adminPostId = $adminPostRes->json('data.id');

        // Student creates 3 normal posts (1 tagged cat, 1 unregistered cat, 1 text-only)
        Sanctum::actingAs($student);
        $p1 = $this->postJson('/api/v1/social/posts', [
            'content' => 'Oyen di parkiran TULT.',
            'cat_id' => $oyen->id,
            'spot_text' => 'TULT (Landmark Tower)',
        ], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertStatus(201)
            ->assertJsonPath('data.cat_name', 'Oyen')
            ->assertJsonMissingPath('data.cat_unique_code');

        $p1Id = $p1->json('data.id');

        $this->postJson('/api/v1/social/posts', [
            'content' => 'Ada kucing baru belum pakai kalung di Kantin TULT.',
            'is_unregistered_cat' => true,
            'spot_text' => 'Kantin TULT',
        ], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertStatus(201)
            ->assertJsonPath('data.cat_name', 'Tanpa Kalung · Belum Terdaftar');

        $this->postJson('/api/v1/social/posts', [
            'content' => 'Cuaca adem di GKU sore ini.',
        ], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertStatus(201)
            ->assertJsonPath('data.cat_name', null);

        // Recent feed blends promoted admin post at index 2 (NOT pinned at index 0)
        $recentRes = $this->getJson('/api/v1/social/posts?filter=recent')->assertOk();
        $recentPosts = $recentRes->json('data');
        $this->assertFalse($recentPosts[0]['is_promoted']);
        $this->assertSame($adminPostId, $recentPosts[2]['id']);
        $this->assertStringNotContainsString('budi.secret@student.telkomuniversity.ac.id', $recentRes->getContent());
        $this->assertStringNotContainsString('CAT-PRIV-99', $recentRes->getContent());

        // Boost p1 via curator like + student comment + share, then check Cat of the Day
        Sanctum::actingAs($curator);
        $this->postJson('/api/v1/social/posts/' . $p1Id . '/like')->assertOk();
        $this->postJson('/api/v1/social/posts/' . $p1Id . '/share')
            ->assertOk()
            ->assertJsonPath('data.shares_count', 1);
        $this->postJson('/api/v1/social/posts/' . $p1Id . '/comments', [
            'content' => 'Lucu banget!',
        ], ['Idempotency-Key' => (string) Str::uuid()])->assertStatus(201);

        $cotdRes = $this->getJson('/api/v1/social/posts?filter=cat_of_the_day')->assertOk();
        $this->assertSame($p1Id, $cotdRes->json('data.0.id'));
        $this->assertFalse($cotdRes->json('data.0.is_promoted'));

        // Older posts (>24h fallback) still return non-empty Cat of the Day
        SocialPost::query()->update(['created_at' => now()->subDays(3)]);
        $fallbackRes = $this->getJson('/api/v1/social/posts?filter=cat_of_the_day')->assertOk();
        $this->assertNotEmpty($fallbackRes->json('data'));
    }

    public function test_ai_overview_endpoint_validates_uses_config_and_returns_api_response(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        // Validation failure (missing data)
        $this->postJson('/api/v1/ai-overview', [])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'VALIDATION_ERROR');

        // Missing API key in config returns 503
        config(['services.gemini.api_key' => '']);
        $this->postJson('/api/v1/ai-overview', ['data' => 'Oyen sering nongkrong di kantin'])
            ->assertStatus(503)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'AI_SERVICE_UNAVAILABLE');

        // Success response from Gemini API
        config([
            'services.gemini.api_key' => 'test-gemini-key',
            'services.gemini.model' => 'gemini-1.5-flash',
        ]);
       Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                ->push([
                    'candidates' => [
                        [
                            'content' => [
                                'parts' => [
                                    ['text' => 'Oyen terkenal manja dan sering santai di dekat kantin kampus.'],
                                ],
                            ],
                        ],
                    ],
                ], 200)
                ->push(['error' => 'upstream down'], 500),
        ]);

        $this->postJson('/api/v1/ai-overview', ['data' => 'Oyen sering nongkrong di kantin'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.ai_overview', 'Oyen terkenal manja dan sering santai di dekat kantin kampus.');

        // Upstream Gemini failure returns 502 with standard error format
        $this->postJson('/api/v1/ai-overview', ['data' => 'Oyen sering nongkrong di kantin'])
            ->assertStatus(502)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'AI_UPSTREAM_ERROR');
    }

    public function test_admin_social_web_panel_rbac_store_and_toggle_promote(): void
    {
        $regularUser = User::factory()->create();
        $curator = User::factory()->create();
        $perm = Permission::firstOrCreate(['name' => 'cat.curate', 'guard_name' => 'web']);
        $curator->givePermissionTo($perm);

        // Unauthenticated redirects to login
        $this->get('/admin/social')->assertRedirect('/admin/login');

        // User without cat.curate gets 403
        $this->actingAs($regularUser, 'web')
            ->get('/admin/social')
            ->assertForbidden();

        // Curator can view admin social page
        $this->actingAs($curator, 'web')
            ->get('/admin/social')
            ->assertOk()
            ->assertSee('CatSocial')
            ->assertSee('Buat Postingan / Pengumuman Komunitas');

        // Validation error on empty content
        $this->actingAs($curator, 'web')
            ->from('/admin/social')
            ->post('/admin/social/posts', ['content' => ''])
            ->assertRedirect('/admin/social')
            ->assertSessionHasErrors('content');

        // Success creating promoted announcement
        $this->actingAs($curator, 'web')
            ->post('/admin/social/posts', [
                'content' => 'Pengumuman jadwal vaksinasi kucing kampus.',
                'spot_text' => 'TULT',
                'is_promoted' => '1',
            ])
            ->assertRedirect('/admin/social?tab=posts')
            ->assertSessionHas('notice');

        $post = SocialPost::query()->where('content', 'Pengumuman jadwal vaksinasi kucing kampus.')->first();
        $this->assertNotNull($post);
        $this->assertTrue((bool) $post->is_promoted);

        // Toggle promote off
        $this->actingAs($curator, 'web')
            ->post('/admin/social/posts/' . $post->id . '/toggle-promote')
            ->assertRedirect('/admin/social?tab=posts');

        $this->assertFalse((bool) $post->fresh()->is_promoted);

        // Admin creates a full post with photo, location tag, and registered cat tag
        Storage::fake(config('filesystems.default', 'local'));
        $cat = $this->makeCat(['name' => 'Kuro']);
        $this->actingAs($curator, 'web')
            ->post('/admin/social/posts', [
                'content' => 'Kuro lagi santai di depan TULT.',
                'spot_text' => 'TULT Lobby',
                'cat_tag' => $cat->id,
                'is_promoted' => '0',
                'media_file' => UploadedFile::fake()->createWithContent(
                    'kuro.png',
                    base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=')
                ),
            ])
            ->assertRedirect('/admin/social?tab=posts')
            ->assertSessionHas('notice');

        $fullPost = SocialPost::query()->where('content', 'Kuro lagi santai di depan TULT.')->first();
        $this->assertNotNull($fullPost);
        $this->assertSame($cat->id, $fullPost->cat_id);
        $this->assertSame('TULT Lobby', $fullPost->spot_text);
        $this->assertNotNull($fullPost->media_id);
        $this->assertFalse((bool) $fullPost->is_promoted);

        // Admin moderates post (delete & restore)
        $this->actingAs($curator, 'web')
            ->post('/admin/social/posts/' . $fullPost->id . '/delete')
            ->assertRedirect('/admin/social?tab=posts');
        $this->assertSoftDeleted('social_posts', ['id' => $fullPost->id]);

        $this->actingAs($curator, 'web')
            ->post('/admin/social/posts/' . $fullPost->id . '/restore')
            ->assertRedirect('/admin/social?tab=posts&status=trashed');
        $this->assertNotSoftDeleted('social_posts', ['id' => $fullPost->id]);

        // Admin moderates timeline comment/reply (delete & restore)
        $postComment = SocialPostComment::create([
            'post_id' => $fullPost->id,
            'user_id' => $regularUser->id,
            'content' => 'Komentar tidak pantas',
        ]);
        $this->actingAs($curator, 'web')
            ->get('/admin/social?tab=post-comments')
            ->assertOk()
            ->assertSee('Komentar tidak pantas');

        $this->actingAs($curator, 'web')
            ->post('/admin/social/post-comments/' . $postComment->id . '/delete')
            ->assertRedirect('/admin/social?tab=post-comments');
        $this->assertSoftDeleted('social_post_comments', ['id' => $postComment->id]);

        $this->actingAs($curator, 'web')
            ->post('/admin/social/post-comments/' . $postComment->id . '/restore')
            ->assertRedirect('/admin/social?tab=post-comments&status=trashed');
        $this->assertNotSoftDeleted('social_post_comments', ['id' => $postComment->id]);

        // Admin moderates catalog review/reply (delete & restore)
        $catComment = SocialCatComment::create([
            'cat_id' => $cat->id,
            'user_id' => $regularUser->id,
            'content' => 'Ulasan spam di katalog',
        ]);
        $this->actingAs($curator, 'web')
            ->get('/admin/social?tab=cat-comments')
            ->assertOk()
            ->assertSee('Ulasan spam di katalog');

        $this->actingAs($curator, 'web')
            ->post('/admin/social/cat-comments/' . $catComment->id . '/delete')
            ->assertRedirect('/admin/social?tab=cat-comments');
        $this->assertSoftDeleted('social_cat_comments', ['id' => $catComment->id]);

        $this->actingAs($curator, 'web')
            ->post('/admin/social/cat-comments/' . $catComment->id . '/restore')
            ->assertRedirect('/admin/social?tab=cat-comments&status=trashed');
        $this->assertNotSoftDeleted('social_cat_comments', ['id' => $catComment->id]);

        // Admin moderates user (deactivate & reactivate)
        $regularUser->createToken('mobile');
        $this->assertGreaterThan(0, $regularUser->tokens()->count());

        $this->actingAs($curator, 'web')
            ->get('/admin/social?tab=users')
            ->assertOk()
            ->assertSee($regularUser->email);

        $this->actingAs($curator, 'web')
            ->post('/admin/social/users/' . $regularUser->id . '/toggle-status')
            ->assertRedirect('/admin/social?tab=users');
        $this->assertFalse((bool) $regularUser->fresh()->is_active);
        $this->assertSame(0, $regularUser->tokens()->count());

        $this->actingAs($curator, 'web')
            ->post('/admin/social/users/' . $regularUser->id . '/toggle-status')
            ->assertRedirect('/admin/social?tab=users');
        $this->assertTrue((bool) $regularUser->fresh()->is_active);
    }

    public function test_notifications_are_isolated_per_user_and_accurate(): void
    {
        $owner = User::factory()->create(['name' => 'Pemilik Post']);
        $commenter = User::factory()->create(['name' => 'Pengomentar']);
        $outsider = User::factory()->create(['name' => 'Orang Lain']);

        Sanctum::actingAs($owner);
        $postRes = $this->postJson('/api/v1/social/posts', [
            'content' => 'Postingan pertama pemilik.',
        ], ['Idempotency-Key' => (string) Str::uuid()])->assertStatus(201);
        $postId = $postRes->json('data.id');

        // Self-like should NOT create a notification
        $this->postJson("/api/v1/social/posts/{$postId}/like")->assertOk();
        $this->getJson('/api/v1/social/notifications')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Commenter comments on owner's post -> only owner gets notification
        Sanctum::actingAs($commenter);
        $commentRes = $this->postJson("/api/v1/social/posts/{$postId}/comments", [
            'content' => 'Wah lucu banget!',
        ], ['Idempotency-Key' => (string) Str::uuid()])->assertStatus(201);
        $commentId = $commentRes->json('data.id');

        // Outsider & commenter must NOT see owner's notification
        Sanctum::actingAs($outsider);
        $this->getJson('/api/v1/social/notifications')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        Sanctum::actingAs($commenter);
        $this->getJson('/api/v1/social/notifications')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Owner sees the notification from commenter
        Sanctum::actingAs($owner);
        $ownerNotifs = $this->getJson('/api/v1/social/notifications')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'social.post_comment')
            ->assertJsonPath('data.0.data.actor_name', 'Pengomentar')
            ->assertJsonPath('data.0.data.target_id', $postId)
            ->assertJsonPath('data.0.is_read', false);

        $notifId = $ownerNotifs->json('data.0.id');

        // Outsider cannot mark owner's notification as read
        Sanctum::actingAs($outsider);
        $this->postJson("/api/v1/social/notifications/{$notifId}/read")
            ->assertStatus(403);

        // Owner replies to commenter's comment -> commenter gets reply notification
        Sanctum::actingAs($owner);
        $this->postJson("/api/v1/social/posts/{$postId}/comments", [
            'content' => 'Makasih ya!',
            'parent_id' => $commentId,
        ], ['Idempotency-Key' => (string) Str::uuid()])->assertStatus(201);

        Sanctum::actingAs($commenter);
        $this->getJson('/api/v1/social/notifications')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'social.post_comment_reply')
            ->assertJsonPath('data.0.data.actor_name', 'Pemilik Post');
    }
}
