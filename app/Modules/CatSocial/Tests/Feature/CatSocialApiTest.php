<?php

namespace App\Modules\CatSocial\Tests\Feature;

use App\Models\User;
use App\Modules\Cat\Models\Cat;
use App\Modules\CatSocial\Models\SocialPost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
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
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => 'Oyen terkenal manja dan sering santai di dekat kantin kampus.'],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $this->postJson('/api/v1/ai-overview', ['data' => 'Oyen sering nongkrong di kantin'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.ai_overview', 'Oyen terkenal manja dan sering santai di dekat kantin kampus.');

        // Upstream Gemini failure returns 502 with standard error format
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response(['error' => 'upstream down'], 500),
        ]);

        $this->postJson('/api/v1/ai-overview', ['data' => 'Oyen sering nongkrong di kantin'])
            ->assertStatus(502)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'AI_UPSTREAM_ERROR');
    }
}
