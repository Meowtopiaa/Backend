<?php

namespace Tests\Feature\CatAdoption;

use App\Models\User;
use App\Modules\Cat\Models\Cat;
use App\Modules\Cat\Models\CatQrToken;
use App\Modules\CatAdoption\Models\Adoption;
use App\Modules\CatAdoption\Models\AdoptionApplication;
use App\Modules\CatAdoption\Models\AdoptionFollowup;
use App\Modules\CatAdoption\Models\AdoptionIssue;
use App\Modules\CatAdoption\Models\AdoptionPickupLock;
use App\Modules\CatAdoption\Models\AdoptionReturn;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * EN-27 (PRD 14): uji integrasi lintas modul untuk adopsi, lewat HTTP seperti klien.
 * IT-07/08 ada di PickupConcurrencyTest, IT-12/13 di AdoptionReturnApiTest; di sini alur utuhnya.
 */
class AdoptionIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private const PERMISSIONS = ['adoption.review', 'adoption.approve', 'adoption.set_ready', 'adoption.verify_return'];

    private const PRIVATE_KEYS = ['pickup_location', 'return_location', 'phone', 'housing_media_id', 'lat', 'lng'];

    private function idem(): array
    {
        return ['Idempotency-Key' => (string) Str::uuid()];
    }

    private function user(string $type = 'MAHASISWA'): User
    {
        $user = User::factory()->create(['phone' => '081234567890']);
        $user->user_type = $type; // tidak fillable
        $user->save();

        return $user;
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        foreach (self::PERMISSIONS as $permission) {
            $admin->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }

        return $admin;
    }

    private function media(User $owner): string
    {
        $id = (string) Str::ulid();
        DB::table('media_files')->insert([
            'id' => $id,
            'owner_id' => $owner->id,
            'path' => "media/adoption_evidence/{$id}.jpg",
            'mime' => 'image/jpeg',
            'size_bytes' => 1000,
            'sha256' => hash('sha256', $id),
            'purpose' => 'adoption_evidence',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    /** @return array{0: Cat, 1: string} kucing baru (UNREVIEWED, ON_CAMPUS) dan isi QR kalungnya */
    private function catWithCollar(): array
    {
        $cat = Cat::create(['unique_code' => 'TST-' . Str::upper(Str::random(6)), 'name' => 'Oyen']);
        $token = Str::random(32);
        CatQrToken::create(['cat_id' => $cat->id, 'token' => $token]);

        return [$cat->fresh(), "MTP1.C.{$token}"];
    }

    private function assertNoPrivateKeys(array $json): void
    {
        $keys = [];
        $collect = function ($value) use (&$collect, &$keys) {
            if (is_array($value)) {
                foreach ($value as $key => $item) {
                    $keys[] = $key;
                    $collect($item);
                }
            }
        };
        $collect($json);
        $this->assertEmpty(array_intersect(self::PRIVATE_KEYS, $keys), 'Respons memuat data privat: ' . json_encode($json));
    }

    /** Pengguna sampai kelayakan APPROVED lewat API (ADP-02, ADP-03, ADP-04). */
    private function approve(User $user, User $admin): string
    {
        Sanctum::actingAs($user);
        $id = $this->postJson('/api/v1/adoption/applications', [], $this->idem())->assertCreated()->json('data.id');
        $this->putJson("/api/v1/adoption/applications/{$id}", [
            'housing_type' => 'KOS',
            'owner_permission' => true,
            'can_afford' => true,
            'long_term_plan' => 'Dirawat sampai lulus lalu dibawa pulang.',
            'housing_media_id' => $this->media($user),
            'commitment_accepted' => true,
            'commitment_version' => AdoptionApplication::COMMITMENT_VERSION,
        ])->assertOk();
        $this->postJson("/api/v1/adoption/applications/{$id}/submit", [], $this->idem())->assertOk();

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/adoption/applications/{$id}/decision", ['decision' => 'APPROVE', 'reason' => 'Lengkap.'])->assertOk();

        return $id;
    }

    /** Admin set READY, pengguna pindai QR dan konfirmasi pickup. Mengembalikan id adopsi. */
    private function pickUp(User $user, User $admin, Cat $cat, string $qr): string
    {
        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/adoption/cats/{$cat->id}/set-ready", ['reason' => 'Steril dan jinak.'])->assertOk();

        Sanctum::actingAs($user);
        $lockId = $this->postJson('/api/v1/adoption/pickups/start', ['cat_code' => $qr], $this->idem())->assertOk()->json('data.pickup_lock_id');

        return $this->postJson('/api/v1/adoption/pickups/confirm', [
            'pickup_lock_id' => $lockId,
            'pickup_media_id' => $this->media($user),
            'responsibility_confirmed' => true,
            'location' => ['lat' => -6.9733, 'lng' => 107.6304],
        ], $this->idem())->assertOk()->json('data.id');
    }

    public function test_full_adoption_lifecycle_for_lecturer(): void
    {
        config(['adoption.return_enabled' => true]);
        // IT-23 diperbarui (keputusan tim): dosen boleh adopsi.
        $user = $this->user('DOSEN');
        $admin = $this->admin();
        [$cat, $qr] = $this->catWithCollar();

        $this->approve($user, $admin);

        // FIX-06: APPROVED bukan adopsi; kucing UNREVIEWED belum di katalog.
        Sanctum::actingAs($user);
        $this->getJson('/api/v1/adoption/mine')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/adoption/cats')->assertOk()->assertJsonCount(0, 'data');

        $adoptionId = $this->pickUp($user, $admin, $cat, $qr);

        $mine = $this->getJson('/api/v1/adoption/mine')
            ->assertOk()
            ->assertJsonPath('data.0.id', $adoptionId)
            ->assertJsonPath('data.0.status', Adoption::STATUS_ACTIVE)
            ->assertJsonCount(6, 'data.0.followup_schedule');
        $this->assertNoPrivateKeys($mine->json());
        $this->assertSame(['ADOPTED', 'ADOPTED'], [$cat->fresh()->adoption_status, $cat->fresh()->presence_status]);

        $this->travelTo(now()->addDays(10));
        $this->postJson("/api/v1/adoption/{$adoptionId}/followups", [
            'media_id' => $this->media($user), 'condition' => 'Sehat.',
        ], $this->idem())->assertCreated()->assertJsonPath('data.status', AdoptionFollowup::STATUS_SUBMITTED);

        $this->postJson("/api/v1/adoption/{$adoptionId}/issues", ['category' => 'CARE', 'description' => 'Tanya jadwal vaksin.'], $this->idem())
            ->assertCreated();

        // Pengembalian darurat sebelum tiga bulan.
        $returnId = $this->postJson("/api/v1/adoption/{$adoptionId}/returns", ['reason' => 'Pindah kota.'], $this->idem())
            ->assertCreated()->assertJsonPath('data.type', AdoptionReturn::TYPE_EMERGENCY)->json('data.id');

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/adoption/returns/{$returnId}/decision", ['decision' => 'APPROVE', 'reason' => 'Darurat valid.'])->assertOk();
        $this->assertSame('RETURN_PENDING', $cat->fresh()->adoption_status);

        Sanctum::actingAs($user);
        $this->postJson("/api/v1/adoption/{$adoptionId}/returns/evidence", [
            'cat_code' => $qr, 'proof_media_id' => $this->media($user),
        ], $this->idem())->assertOk();
        // IT-12: bukti bukan penutupan.
        $this->assertTrue(Adoption::open()->whereKey($adoptionId)->exists());

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/adoption/returns/{$returnId}/verify", ['decision' => 'VERIFY', 'reason' => 'Bukti cocok.'])->assertOk();

        // IT-13: ditutup, masa tunggu berjalan, kucing di kampus tetapi belum READY.
        $cat->refresh();
        $this->assertSame(['RETURNED_REVIEW', 'ON_CAMPUS'], [$cat->adoption_status, $cat->presence_status]);
        Sanctum::actingAs($user);
        $this->getJson('/api/v1/adoption/mine')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/adoption/cats')->assertOk()->assertJsonCount(0, 'data');

        // Masa tunggu: kelayakan lama masih berlaku (30 hari), tetapi tidak bisa langsung mengambil kucing lagi.
        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/adoption/cats/{$cat->id}/set-ready", ['reason' => 'Siap lagi.'])->assertOk();
        Sanctum::actingAs($user);
        $this->getJson('/api/v1/adoption/cats')->assertOk()->assertJsonPath('data.0.id', $cat->id);
        $this->postJson('/api/v1/adoption/pickups/start', ['cat_code' => $qr], $this->idem())
            ->assertStatus(409)->assertJsonPath('code', 'COOLDOWN_ACTIVE');

        // Riwayat tetap tersimpan.
        $this->assertSame(1, AdoptionFollowup::where('adoption_id', $adoptionId)->whereNotNull('submitted_at')->count());
        $this->assertSame(1, AdoptionIssue::where('adoption_id', $adoptionId)->count());
        $this->assertGreaterThanOrEqual(6, DB::table('cat_status_logs')->where('cat_id', $cat->id)->count());
    }

    public function test_it01_same_collar_qr_resolves_same_cat_and_only_pickup_has_side_effects(): void
    {
        $user = $this->user();
        $admin = $this->admin();
        [$cat, $qr] = $this->catWithCollar();
        $this->approve($user, $admin);
        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/adoption/cats/{$cat->id}/set-ready", ['reason' => 'Siap.'])->assertOk();
        $logsBefore = DB::table('cat_status_logs')->count();

        Sanctum::actingAs($user);
        $this->getJson('/api/v1/scan/resolve?code=' . urlencode($qr))
            ->assertOk()->assertJsonPath('data.type', 'cat')->assertJsonPath('data.id', $cat->id);
        $this->getJson("/api/v1/cats/{$cat->id}")->assertOk()->assertJsonPath('data.id', $cat->id);
        $this->getJson("/api/v1/cats/{$cat->id}/actions")->assertOk();

        // Pindai dan lihat profil tidak membuat data apa pun.
        $this->assertSame(0, AdoptionPickupLock::count());
        $this->assertSame(0, Adoption::count());
        $this->assertSame($logsBefore, DB::table('cat_status_logs')->count());

        $this->postJson('/api/v1/adoption/pickups/start', ['cat_code' => $qr], $this->idem())
            ->assertOk()->assertJsonPath('data.cat_id', $cat->id);
        $this->assertSame(1, AdoptionPickupLock::where('cat_id', $cat->id)->count());
    }

    public function test_it09_adopted_cat_leaves_campus_features_without_publishing_location(): void
    {
        $user = $this->user();
        $admin = $this->admin();
        [$cat, $qr] = $this->catWithCollar();
        $this->approve($user, $admin);
        $this->pickUp($user, $admin, $cat, $qr);

        $viewer = $this->user();
        Sanctum::actingAs($viewer);
        $this->getJson('/api/v1/adoption/cats')->assertOk()->assertJsonCount(0, 'data');

        $profile = $this->getJson("/api/v1/cats/{$cat->id}")->assertOk()->assertJsonPath('data.presence_status', 'ADOPTED');
        $this->assertNoPrivateKeys($profile->json());

        $actions = collect($this->getJson("/api/v1/cats/{$cat->id}/actions")->assertOk()->json('data'))->keyBy('id');
        $this->assertFalse($actions['game.encounter']['enabled']);
        $this->assertFalse($actions['feeding.start']['enabled']);
        $this->assertFalse($actions['adoption.apply']['enabled']);
    }

    public function test_it11_other_users_and_non_admins_are_denied_everywhere_without_leaks(): void
    {
        config(['adoption.return_enabled' => true]);
        $owner = $this->user();
        $admin = $this->admin();
        [$cat, $qr] = $this->catWithCollar();
        $applicationId = $this->approve($owner, $admin);
        $adoptionId = $this->pickUp($owner, $admin, $cat, $qr);
        $lockId = AdoptionPickupLock::sole()->id;

        Sanctum::actingAs($owner);
        $returnId = $this->postJson("/api/v1/adoption/{$adoptionId}/returns", ['reason' => 'Alergi.'], $this->idem())->json('data.id');
        $issueId = $this->postJson("/api/v1/adoption/{$adoptionId}/issues", ['category' => 'SICK', 'description' => 'Bersin.'], $this->idem())->json('data.id');

        $intruder = $this->user();
        Sanctum::actingAs($intruder);
        $media = $this->media($intruder);
        $ownerData = [
            ['PUT', "/api/v1/adoption/applications/{$applicationId}", ['housing_type' => 'RUMAH']],
            ['POST', "/api/v1/adoption/applications/{$applicationId}/submit", []],
            ['POST', "/api/v1/adoption/pickups/{$lockId}/cancel", []],
            ['POST', "/api/v1/adoption/{$adoptionId}/followups", ['media_id' => $media, 'condition' => 'x']],
            ['POST', "/api/v1/adoption/{$adoptionId}/returns", ['reason' => 'x']],
            ['POST', "/api/v1/adoption/{$adoptionId}/returns/evidence", ['cat_code' => $qr, 'proof_media_id' => $media]],
            ['POST', "/api/v1/adoption/{$adoptionId}/issues", ['category' => 'SICK', 'description' => 'x']],
        ];
        foreach ($ownerData as [$method, $uri, $body]) {
            $response = $this->json($method, $uri, $body, $this->idem());
            $this->assertSame(403, $response->status(), "{$method} {$uri}");
            $this->assertSame('FORBIDDEN', $response->json('code'), "{$method} {$uri}");
            $this->assertNoPrivateKeys($response->json());
        }
        // Daftar milik sendiri tidak memuat data orang lain.
        $this->getJson('/api/v1/adoption/applications/mine')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/adoption/mine')->assertOk()->assertJsonCount(0, 'data');

        $adminOnly = [
            ['GET', '/api/v1/admin/adoption/applications', []],
            ['POST', "/api/v1/admin/adoption/applications/{$applicationId}/decision", ['decision' => 'REJECT', 'reason' => 'x']],
            ['POST', "/api/v1/admin/adoption/cats/{$cat->id}/set-ready", ['reason' => 'x']],
            ['POST', "/api/v1/admin/adoption/returns/{$returnId}/decision", ['decision' => 'APPROVE', 'reason' => 'x']],
            ['POST', "/api/v1/admin/adoption/returns/{$returnId}/verify", ['decision' => 'VERIFY', 'reason' => 'x']],
            ['GET', '/api/v1/admin/adoption/followups/overdue', []],
            ['GET', '/api/v1/admin/adoption/issues', []],
            ['POST', "/api/v1/admin/adoption/issues/{$issueId}/handle", ['action' => 'RESOLVE', 'notes' => 'x']],
        ];
        foreach ($adminOnly as [$method, $uri, $body]) {
            $response = $this->json($method, $uri, $body);
            $this->assertSame(403, $response->status(), "{$method} {$uri}");
            $this->assertSame('FORBIDDEN', $response->json('code'), "{$method} {$uri}");
        }

        // Tidak ada yang berubah akibat percobaan di atas.
        $this->assertSame(AdoptionApplication::STATUS_APPROVED, AdoptionApplication::find($applicationId)->status);
        $this->assertSame(Adoption::STATUS_RETURN_REQUESTED, Adoption::find($adoptionId)->status);
        $this->assertSame(AdoptionReturn::STATUS_PENDING, AdoptionReturn::find($returnId)->status);
        $this->assertSame(AdoptionIssue::STATUS_OPEN, AdoptionIssue::find($issueId)->status);
        $this->assertSame(1, AdoptionIssue::count());
    }
}
