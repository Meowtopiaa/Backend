<?php

namespace Tests\Feature\CatAdoption;

use App\Models\User;
use App\Modules\Cat\Models\Cat;
use App\Modules\CatAdoption\Models\Adoption;
use App\Modules\CatAdoption\Models\AdoptionApplication;
use App\Modules\CatAdoption\Models\AdoptionFollowup;
use App\Modules\CatAdoption\Models\AdoptionIssue;
use App\Modules\CatAdoption\Models\AdoptionPickupLock;
use App\Modules\CatAdoption\Models\AdoptionReturn;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Test rehoming: pickup confirm, follow-up, return, issues (ADP-06 to ADP-13).
 */
class RehomingTest extends TestCase
{
    use RefreshDatabase;

    private User $student;
    private User $admin;
    private Cat $cat;
    private AdoptionApplication $application;

    protected function setUp(): void
    {
        parent::setUp();

        // Create permissions first
        \Spatie\Permission\Models\Permission::create(['name' => 'adoption.review', 'guard_name' => 'web']);
        \Spatie\Permission\Models\Permission::create(['name' => 'adoption.verify_return', 'guard_name' => 'web']);
        \Spatie\Permission\Models\Permission::create(['name' => 'adoption.set_ready', 'guard_name' => 'web']);

        $this->student = User::factory()->create(['user_type' => 'MAHASISWA', 'email_verified_at' => now()]);
        $this->admin = User::factory()->create();
        $this->admin->givePermissionTo(['adoption.review', 'adoption.verify_return']);

        $this->cat = Cat::create([
            'name' => 'Test Cat',
            'unique_code' => 'TEST001',
            'adoption_status' => 'READY',
            'presence_status' => 'ON_CAMPUS',
            'health_status' => 'HEALTHY',
        ]);

        $this->application = AdoptionApplication::create([
            'applicant_id' => $this->student->id,
            'housing_type' => 'kos',
            'owner_permission' => true,
            'can_afford' => true,
            'long_term_plan' => 'Merawat dengan baik',
            'status' => AdoptionApplication::STATUS_APPROVED,
            'reviewed_at' => now(),
        ]);
    }

    /** ADP-06: Pickup confirm berhasil membuat adopsi ACTIVE dan follow-up periods. */
    public function test_pickup_confirm_creates_active_adoption()
    {
        $lock = AdoptionPickupLock::create([
            'cat_id' => $this->cat->id,
            'adopter_id' => $this->student->id,
            'expires_at' => now()->addHours(48),
            'status' => AdoptionPickupLock::STATUS_HELD,
        ]);

        $response = $this->actingAs($this->student)->postJson('/api/v1/adoption/pickups/confirm', [
            'pickup_lock_id' => $lock->id,
            'pickup_media_id' => null,
            'pickup_location' => 'Gedung A kampus',
            'confirmed_responsibility' => true,
        ], ['Idempotency-Key' => 'pickup-' . $lock->id]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', Adoption::STATUS_ACTIVE);

        $this->assertDatabaseHas('adoptions', [
            'adopter_id' => $this->student->id,
            'cat_id' => $this->cat->id,
            'status' => Adoption::STATUS_ACTIVE,
        ]);

        // Check cat status changed
        $this->cat->refresh();
        $this->assertEquals('ADOPTED', $this->cat->adoption_status);
        $this->assertEquals('ADOPTED', $this->cat->presence_status);

        // Check follow-up periods generated
        $adoption = Adoption::where('adopter_id', $this->student->id)->first();
        $this->assertGreaterThan(0, $adoption->followups()->count());
        $this->assertEquals(1, $adoption->followups()->first()->period_no);
    }

    /** ADP-06: Pickup gagal jika lock kedaluwarsa. */
    public function test_pickup_confirm_fails_if_lock_expired()
    {
        $lock = AdoptionPickupLock::create([
            'cat_id' => $this->cat->id,
            'adopter_id' => $this->student->id,
            'expires_at' => now()->subHour(),
            'status' => AdoptionPickupLock::STATUS_HELD,
        ]);

        $response = $this->actingAs($this->student)->postJson('/api/v1/adoption/pickups/confirm', [
            'pickup_lock_id' => $lock->id,
            'pickup_media_id' => '01JEXAMPLE0000000000000000',
            'confirmed_responsibility' => true,
        ], ['Idempotency-Key' => 'pickup-expired']);

        $response->assertStatus(409)
            ->assertJsonPath('code', 'LOCK_INVALID');
    }

    /** ADP-09, ADP-10: Submit follow-up berhasil. */
    public function test_submit_followup_success()
    {
        $adoption = Adoption::create([
            'application_id' => $this->application->id,
            'cat_id' => $this->cat->id,
            'adopter_id' => $this->student->id,
            'status' => Adoption::STATUS_ACTIVE,
            'picked_up_at' => now(),
        ]);

        $followup = AdoptionFollowup::create([
            'adoption_id' => $adoption->id,
            'period_no' => 1,
            'due_at' => now()->addDays(14),
            'status' => AdoptionFollowup::STATUS_PENDING,
        ]);

        $response = $this->actingAs($this->student)->postJson("/api/v1/adoption/{$adoption->id}/followups", [
            'period_no' => 1,
            'media_id' => null,
            'condition_note' => 'Kucing sangat sehat dan aktif bermain.',
            'issue_note' => null,
        ], ['Idempotency-Key' => 'followup-1']);

        $response->assertStatus(200)
            ->assertJsonPath('success', true);

        $followup->refresh();
        $this->assertEquals(AdoptionFollowup::STATUS_SUBMITTED, $followup->status);
        $this->assertNotNull($followup->submitted_at);
    }

    /** ADP-09: Follow-up terlambat ditandai LATE. */
    public function test_submit_followup_late()
    {
        $adoption = Adoption::create([
            'application_id' => $this->application->id,
            'cat_id' => $this->cat->id,
            'adopter_id' => $this->student->id,
            'status' => Adoption::STATUS_ACTIVE,
            'picked_up_at' => now(),
        ]);

        $followup = AdoptionFollowup::create([
            'adoption_id' => $adoption->id,
            'period_no' => 1,
            'due_at' => now()->subDays(5), // Late
            'status' => AdoptionFollowup::STATUS_PENDING,
        ]);

        $response = $this->actingAs($this->student)->postJson("/api/v1/adoption/{$adoption->id}/followups", [
            'period_no' => 1,
            'media_id' => null,
            'condition_note' => 'Kucing baik-baik saja.',
        ], ['Idempotency-Key' => 'followup-late']);

        $response->assertStatus(200);
        $followup->refresh();
        $this->assertEquals(AdoptionFollowup::STATUS_LATE, $followup->status);
    }

    /** ADP-11: Request return berhasil. */
    public function test_request_return_success()
    {
        $adoption = Adoption::create([
            'application_id' => $this->application->id,
            'cat_id' => $this->cat->id,
            'adopter_id' => $this->student->id,
            'status' => Adoption::STATUS_ACTIVE,
            'picked_up_at' => now()->subMonths(4), // After 3 months
            'trial_ends_at' => now()->subMonth(),
        ]);

        $response = $this->actingAs($this->student)->postJson("/api/v1/adoption/{$adoption->id}/returns", [
            'reason' => 'Harus pindah kota karena pekerjaan baru dan tidak ada yang bisa merawat.',
        ], ['Idempotency-Key' => 'return-req-1']);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.type', AdoptionReturn::TYPE_REGULAR);

        $adoption->refresh();
        $this->assertEquals(Adoption::STATUS_RETURN_REQUESTED, $adoption->status);
    }

    /** ADP-11: Return sebelum 3 bulan ditandai EMERGENCY. */
    public function test_request_return_before_three_months_is_emergency()
    {
        $adoption = Adoption::create([
            'application_id' => $this->application->id,
            'cat_id' => $this->cat->id,
            'adopter_id' => $this->student->id,
            'status' => Adoption::STATUS_ACTIVE,
            'picked_up_at' => now()->subDays(30), // 1 month
            'trial_ends_at' => now()->addDays(60),
        ]);

        $response = $this->actingAs($this->student)->postJson("/api/v1/adoption/{$adoption->id}/returns", [
            'reason' => 'Kondisi darurat keluarga, tidak bisa lanjut merawat.',
        ], ['Idempotency-Key' => 'return-emergency']);

        $response->assertStatus(201)
            ->assertJsonPath('data.type', AdoptionReturn::TYPE_EMERGENCY);
    }

    /** ADP-12: Upload proof setelah approved. */
    public function test_upload_return_proof_success()
    {
        $adoption = Adoption::create([
            'application_id' => $this->application->id,
            'cat_id' => $this->cat->id,
            'adopter_id' => $this->student->id,
            'status' => Adoption::STATUS_RETURN_APPROVED,
            'picked_up_at' => now()->subMonths(4),
        ]);

        $return = AdoptionReturn::create([
            'adoption_id' => $adoption->id,
            'type' => AdoptionReturn::TYPE_REGULAR,
            'reason' => 'Pindah kota',
            'status' => AdoptionReturn::STATUS_APPROVED,
        ]);

        $response = $this->actingAs($this->student)->postJson("/api/v1/adoption/{$adoption->id}/returns/proof", [
            'proof_media_id' => null,
            'return_location' => 'Gedung B kampus',
        ], ['Idempotency-Key' => 'return-proof-1']);

        $response->assertStatus(200)
            ->assertJsonPath('success', true);

        $return->refresh();
        $this->assertEquals(AdoptionReturn::STATUS_VERIFIED, $return->status);
        $adoption->refresh();
        $this->assertEquals(Adoption::STATUS_RETURN_EVIDENCE_PENDING, $adoption->status);
    }

    /** ADP-13: Report issue tanpa foto tetap berhasil. */
    public function test_report_issue_without_photo()
    {
        $adoption = Adoption::create([
            'application_id' => $this->application->id,
            'cat_id' => $this->cat->id,
            'adopter_id' => $this->student->id,
            'status' => Adoption::STATUS_ACTIVE,
            'picked_up_at' => now(),
        ]);

        $response = $this->actingAs($this->student)->postJson("/api/v1/adoption/{$adoption->id}/issues", [
            'type' => 'SICK',
            'description' => 'Kucing batuk dan bersin sejak kemarin malam.',
            'media_id' => null,
        ], ['Idempotency-Key' => 'issue-sick-1']);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.type', 'SICK');

        $this->assertDatabaseHas('adoption_issues', [
            'adoption_id' => $adoption->id,
            'type' => 'SICK',
            'status' => AdoptionIssue::STATUS_OPEN,
        ]);

        // Adopsi tetap ACTIVE
        $adoption->refresh();
        $this->assertEquals(Adoption::STATUS_ACTIVE, $adoption->status);
    }

    /** Admin: approve return. */
    public function test_admin_approve_return()
    {
        $adoption = Adoption::create([
            'application_id' => $this->application->id,
            'cat_id' => $this->cat->id,
            'adopter_id' => $this->student->id,
            'status' => Adoption::STATUS_RETURN_REQUESTED,
            'picked_up_at' => now()->subMonths(4),
        ]);

        $return = AdoptionReturn::create([
            'adoption_id' => $adoption->id,
            'type' => AdoptionReturn::TYPE_REGULAR,
            'reason' => 'Pindah kota',
            'status' => AdoptionReturn::STATUS_PENDING,
        ]);

        $response = $this->actingAs($this->admin)->postJson("/api/v1/admin/adoption/returns/{$return->id}/decision", [
            'decision' => 'APPROVE',
        ]);

        $response->assertStatus(200);
        $return->refresh();
        $this->assertEquals(AdoptionReturn::STATUS_APPROVED, $return->status);
        $adoption->refresh();
        $this->assertEquals(Adoption::STATUS_RETURN_APPROVED, $adoption->status);
    }

    /** Admin: verify return changes cat status. */
    public function test_admin_verify_return_changes_cat_status()
    {
        $cat = Cat::create([
            'name' => 'Adopted Cat',
            'unique_code' => 'ADOPT01',
            'adoption_status' => 'ADOPTED',
            'presence_status' => 'ADOPTED',
            'health_status' => 'HEALTHY',
        ]);

        $adoption = Adoption::create([
            'application_id' => $this->application->id,
            'cat_id' => $cat->id,
            'adopter_id' => $this->student->id,
            'status' => Adoption::STATUS_RETURN_EVIDENCE_PENDING,
            'picked_up_at' => now()->subMonths(4),
        ]);

        $return = AdoptionReturn::create([
            'adoption_id' => $adoption->id,
            'type' => AdoptionReturn::TYPE_REGULAR,
            'reason' => 'Pindah kota',
            'status' => AdoptionReturn::STATUS_VERIFIED,
            'proof_media_id' => null,
        ]);

        $response = $this->actingAs($this->admin)->postJson("/api/v1/admin/adoption/returns/{$return->id}/verify");

        $response->assertStatus(200);

        $adoption->refresh();
        $this->assertEquals(Adoption::STATUS_CLOSED_RETURNED, $adoption->status);
        $this->assertNotNull($adoption->closed_at);
        $this->assertNotNull($adoption->rehome_cooldown_until);

        $cat->refresh();
        $this->assertEquals('ON_CAMPUS', $cat->presence_status);
        $this->assertEquals('RETURNED_REVIEW', $cat->adoption_status);
    }

    /** Admin: handle issue. */
    public function test_admin_handle_issue()
    {
        $adoption = Adoption::create([
            'application_id' => $this->application->id,
            'cat_id' => $this->cat->id,
            'adopter_id' => $this->student->id,
            'status' => Adoption::STATUS_ACTIVE,
            'picked_up_at' => now(),
        ]);

        $issue = AdoptionIssue::create([
            'adoption_id' => $adoption->id,
            'type' => 'SICK',
            'description' => 'Kucing sakit',
            'status' => AdoptionIssue::STATUS_OPEN,
        ]);

        $response = $this->actingAs($this->admin)->postJson("/api/v1/admin/adoption/issues/{$issue->id}/handle", [
            'incident_report_id' => null,
        ]);

        $response->assertStatus(200);
        $issue->refresh();
        $this->assertEquals('HANDLED', $issue->status);
        $this->assertEquals($this->admin->id, $issue->handled_by);
    }
}
