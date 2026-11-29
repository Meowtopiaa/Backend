<?php

namespace Tests\Feature\CatAdoption;

use App\Models\User;
use App\Modules\Cat\Models\Cat;
use App\Modules\CatAdoption\Models\Adoption;
use App\Modules\CatAdoption\Models\AdoptionApplication;
use App\Modules\CatAdoption\Models\AdoptionReturn;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * EN-22 (ADP-11, ADP-12, IT-12, IT-13): pengembalian adopsi oleh adopter dan verifikasi admin.
 */
class AdoptionReturnApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['adoption.return_enabled' => true]);
    }

    private function adoption(?User $adopter = null, string $trialEnds = '+1 month'): Adoption
    {
        $adopter ??= User::factory()->create();
        $app = AdoptionApplication::create(['applicant_id' => $adopter->id, 'status' => AdoptionApplication::STATUS_APPROVED]);
        $cat = Cat::create(['unique_code' => 'TST-' . Str::upper(Str::random(6)), 'name' => 'Oyen']);
        $cat->forceFill(['adoption_status' => 'ADOPTED', 'presence_status' => 'ADOPTED'])->save();

        return Adoption::create([
            'application_id' => $app->id,
            'cat_id' => $cat->id,
            'adopter_id' => $adopter->id,
            'picked_up_at' => now()->subMonth(),
            'trial_ends_at' => now()->modify($trialEnds),
        ]);
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->givePermissionTo(Permission::findOrCreate('adoption.verify_return', 'web'));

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

    private function request(Adoption $adoption, array $body = ['reason' => 'Pindah ke luar kota.'])
    {
        return $this->postJson("/api/v1/adoption/{$adoption->id}/returns", $body, ['Idempotency-Key' => (string) Str::uuid()]);
    }

    private function evidence(Adoption $adoption, array $overrides = [])
    {
        return $this->postJson("/api/v1/adoption/{$adoption->id}/returns/evidence", $overrides + [
            'cat_code' => $adoption->cat->unique_code,
            'proof_media_id' => $this->media($adoption->adopter),
            'location' => ['lat' => -6.9733, 'lng' => 107.6304],
        ], ['Idempotency-Key' => (string) Str::uuid()]);
    }

    private function decide(AdoptionReturn $return, string $decision, string $step = 'decision')
    {
        return $this->postJson("/api/v1/admin/adoption/returns/{$return->id}/{$step}", ['decision' => $decision, 'reason' => 'Dicek admin.']);
    }

    /** Bawa adopsi sampai bukti terkirim (RETURN_EVIDENCE_PENDING). */
    private function withEvidence(Adoption $adoption, User $admin): AdoptionReturn
    {
        Sanctum::actingAs($adoption->adopter);
        $this->request($adoption)->assertCreated();
        $return = AdoptionReturn::where('adoption_id', $adoption->id)->sole();
        Sanctum::actingAs($admin);
        $this->decide($return, 'APPROVE')->assertOk();
        Sanctum::actingAs($adoption->adopter);
        $this->evidence($adoption)->assertOk();
        Sanctum::actingAs($admin);

        return $return;
    }

    public function test_flag_off_closes_user_return_flow(): void
    {
        config(['adoption.return_enabled' => false]);
        $adoption = $this->adoption();
        Sanctum::actingAs($adoption->adopter);

        $this->request($adoption)->assertStatus(409)->assertJsonPath('code', 'CONFLICT');
        $this->evidence($adoption)->assertStatus(409)->assertJsonPath('code', 'CONFLICT');
        $this->assertSame(0, AdoptionReturn::count());
    }

    public function test_early_request_is_emergency_and_keeps_adoption_open(): void
    {
        $adoption = $this->adoption();
        Sanctum::actingAs($adoption->adopter);

        $this->request($adoption)
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.type', AdoptionReturn::TYPE_EMERGENCY)
            ->assertJsonPath('data.status', AdoptionReturn::STATUS_PENDING);

        // IT-12: belum ditutup, kuota tetap terikat, kucing belum tersedia.
        $adoption->refresh();
        $this->assertSame(Adoption::STATUS_RETURN_REQUESTED, $adoption->status);
        $this->assertTrue(Adoption::open()->whereKey($adoption->id)->exists());
        $this->assertNull($adoption->rehome_cooldown_until);
        $this->assertSame('ADOPTED', $adoption->cat->fresh()->adoption_status);

        // Satu pengajuan terbuka per adopsi.
        $this->request($adoption)->assertStatus(409);
    }

    public function test_request_after_three_months_is_regular(): void
    {
        $adoption = $this->adoption(trialEnds: '-1 day');
        Sanctum::actingAs($adoption->adopter);

        $this->request($adoption)->assertCreated()->assertJsonPath('data.type', AdoptionReturn::TYPE_REGULAR);
    }

    public function test_request_validation_and_access(): void
    {
        $adoption = $this->adoption();
        Sanctum::actingAs($adoption->adopter);
        $this->request($adoption, [])->assertStatus(422)->assertJsonValidationErrors(['reason'], 'errors');

        Sanctum::actingAs(User::factory()->create());
        $this->request($adoption)->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');
        $this->postJson('/api/v1/adoption/' . Str::ulid() . '/returns', ['reason' => 'x'], ['Idempotency-Key' => 'k'])
            ->assertNotFound();

        Sanctum::actingAs(User::factory()->create(['email_verified_at' => null]));
        $this->request($adoption)->assertForbidden()->assertJsonPath('code', 'EMAIL_NOT_VERIFIED');

        $this->assertSame(0, AdoptionReturn::count());
    }

    public function test_admin_approves_request_and_cat_becomes_return_pending(): void
    {
        $adoption = $this->adoption();
        Sanctum::actingAs($adoption->adopter);
        $this->request($adoption);
        $return = AdoptionReturn::sole();
        $admin = $this->admin();
        Sanctum::actingAs($admin);

        $this->decide($return, 'APPROVE')
            ->assertOk()
            ->assertJsonPath('data.status', AdoptionReturn::STATUS_APPROVED)
            ->assertJsonPath('data.decision_note', 'Dicek admin.');

        $this->assertSame(Adoption::STATUS_RETURN_APPROVED, $adoption->fresh()->status);
        $this->assertSame('RETURN_PENDING', $adoption->cat->fresh()->adoption_status);
        $this->assertSame($admin->id, $return->fresh()->decided_by);

        // Sudah diputuskan: tidak bisa diputuskan lagi.
        $this->decide($return, 'REJECT')->assertStatus(409)->assertJsonPath('code', 'CONFLICT');
    }

    public function test_request_changes_and_reject_reopen_adoption_for_new_request(): void
    {
        $adoption = $this->adoption();
        $admin = $this->admin();

        foreach (['REQUEST_CHANGES' => AdoptionReturn::STATUS_CHANGES_REQUESTED, 'REJECT' => AdoptionReturn::STATUS_REJECTED] as $decision => $status) {
            Sanctum::actingAs($adoption->adopter);
            $id = $this->request($adoption)->assertCreated()->json('data.id');
            Sanctum::actingAs($admin);
            $this->decide(AdoptionReturn::find($id), $decision)->assertOk()->assertJsonPath('data.status', $status);

            $this->assertSame(Adoption::STATUS_ACTIVE, $adoption->fresh()->status);
            $this->assertSame('ADOPTED', $adoption->cat->fresh()->adoption_status);
        }

        // Riwayat tetap: dua pengajuan lama tersimpan.
        $this->assertSame(2, AdoptionReturn::where('adoption_id', $adoption->id)->count());
    }

    public function test_admin_decision_requires_permission_and_valid_input(): void
    {
        $adoption = $this->adoption();
        Sanctum::actingAs($adoption->adopter);
        $this->request($adoption);
        $return = AdoptionReturn::sole();

        Sanctum::actingAs(User::factory()->create());
        $this->decide($return, 'APPROVE')->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');
        $this->decide($return, 'VERIFY', 'verify')->assertForbidden();

        Sanctum::actingAs($this->admin());
        $this->postJson("/api/v1/admin/adoption/returns/{$return->id}/decision", ['decision' => 'VERIFY'])
            ->assertStatus(422)->assertJsonValidationErrors(['decision', 'reason'], 'errors');
        $this->postJson('/api/v1/admin/adoption/returns/' . Str::ulid() . '/decision', ['decision' => 'APPROVE', 'reason' => 'x'])
            ->assertNotFound();

        $this->assertSame(AdoptionReturn::STATUS_PENDING, $return->fresh()->status);
    }

    public function test_evidence_requires_approval_and_this_cats_qr(): void
    {
        $adoption = $this->adoption();
        Sanctum::actingAs($adoption->adopter);
        $this->request($adoption);
        $this->evidence($adoption)->assertStatus(409)->assertJsonPath('code', 'CONFLICT');

        Sanctum::actingAs($this->admin());
        $this->decide(AdoptionReturn::sole(), 'APPROVE');
        Sanctum::actingAs($adoption->adopter);

        $otherCat = Cat::create(['unique_code' => 'TST-LAIN01', 'name' => 'Belang']);
        $this->evidence($adoption, ['cat_code' => $otherCat->unique_code])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');
        $this->evidence($adoption, ['proof_media_id' => $this->media(User::factory()->create())])
            ->assertStatus(422)->assertJsonValidationErrors(['proof_media_id'], 'errors');

        $response = $this->evidence($adoption)->assertOk();
        $this->assertStringNotContainsString('107.6304', $response->getContent());

        $return = AdoptionReturn::sole();
        $this->assertNotNull($return->evidence_submitted_at);
        $this->assertSame(-6.9733, json_decode($return->return_location, true)['lat']);
        // Bukti bukan penutupan (ADP-12).
        $this->assertSame(Adoption::STATUS_RETURN_EVIDENCE_PENDING, $adoption->fresh()->status);
        $this->assertNull($adoption->fresh()->closed_at);
    }

    public function test_verify_closes_adoption_once_and_starts_cooldown(): void
    {
        $adoption = $this->adoption();
        $admin = $this->admin();
        $return = $this->withEvidence($adoption, $admin);

        $this->decide($return, 'VERIFY', 'verify')
            ->assertOk()
            ->assertJsonPath('data.status', AdoptionReturn::STATUS_VERIFIED);

        // IT-13: ditutup, masa tunggu 30 hari dari verifikasi, kucing di kampus tetapi belum READY.
        $adoption->refresh();
        $this->assertSame(Adoption::STATUS_CLOSED_RETURNED, $adoption->status);
        $this->assertEqualsWithDelta(now()->addDays(30)->timestamp, $adoption->rehome_cooldown_until->timestamp, 5);
        $cat = $adoption->cat->fresh();
        $this->assertSame('RETURNED_REVIEW', $cat->adoption_status);
        $this->assertSame('ON_CAMPUS', $cat->presence_status);
        $this->assertSame($admin->id, $return->fresh()->verified_by);
        $this->assertFalse(Adoption::open()->whereKey($adoption->id)->exists());

        $this->decide($return, 'VERIFY', 'verify')->assertStatus(409);
    }

    public function test_verify_can_request_new_evidence_or_reject_return(): void
    {
        $admin = $this->admin();

        $adoption = $this->adoption();
        $return = $this->withEvidence($adoption, $admin);
        $this->decide($return, 'REQUEST_NEW_EVIDENCE', 'verify')->assertOk();
        $this->assertSame(Adoption::STATUS_RETURN_APPROVED, $adoption->fresh()->status);
        Sanctum::actingAs($adoption->adopter);
        $this->evidence($adoption)->assertOk();

        $other = $this->adoption();
        $otherReturn = $this->withEvidence($other, $admin);
        $this->decide($otherReturn, 'REJECT', 'verify')->assertOk()->assertJsonPath('data.status', AdoptionReturn::STATUS_REJECTED);
        $this->assertSame(Adoption::STATUS_ACTIVE, $other->fresh()->status);
        $this->assertSame('ADOPTED', $other->cat->fresh()->adoption_status);
        $this->assertSame('ADOPTED', $other->cat->fresh()->presence_status);
    }

    public function test_verify_before_evidence_is_rejected(): void
    {
        $adoption = $this->adoption();
        Sanctum::actingAs($adoption->adopter);
        $this->request($adoption);
        $return = AdoptionReturn::sole();
        Sanctum::actingAs($this->admin());

        $this->decide($return, 'VERIFY', 'verify')->assertStatus(409);
        $this->decide($return, 'APPROVE');
        $this->decide($return, 'VERIFY', 'verify')->assertStatus(409)->assertJsonPath('code', 'CONFLICT');

        $this->assertSame(Adoption::STATUS_RETURN_APPROVED, $adoption->fresh()->status);
        $this->assertNull($return->fresh()->verified_at);
    }
}
