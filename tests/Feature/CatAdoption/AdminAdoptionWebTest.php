<?php

namespace Tests\Feature\CatAdoption;

use App\Models\User;
use App\Modules\Cat\Models\Cat;
use App\Modules\CatAdoption\Models\Adoption;
use App\Modules\CatAdoption\Models\AdoptionApplication;
use App\Modules\CatAdoption\Models\AdoptionDecisionLog;
use App\Modules\CatAdoption\Models\AdoptionIssue;
use App\Modules\CatAdoption\Models\AdoptionReturn;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Panel admin adopsi (/admin/adoption). Keputusan lewat panel memakai aturan
 * yang sama dengan API admin: status awal, alasan wajib, izin, dan riwayat.
 */
class AdminAdoptionWebTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string ...$permissions): User
    {
        $admin = User::factory()->create();
        foreach ($permissions as $permission) {
            $admin->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }

        return $admin;
    }

    private function adoption(string $status = Adoption::STATUS_ACTIVE): Adoption
    {
        $adopter = User::factory()->create(['phone' => '081234567890']);
        $app = AdoptionApplication::create(['applicant_id' => $adopter->id, 'status' => AdoptionApplication::STATUS_APPROVED]);
        $cat = Cat::create(['unique_code' => 'TST-' . Str::upper(Str::random(6)), 'name' => 'Oyen']);
        $cat->forceFill(['adoption_status' => 'ADOPTED', 'presence_status' => 'ADOPTED'])->save();

        return Adoption::create([
            'application_id' => $app->id,
            'cat_id' => $cat->id,
            'adopter_id' => $adopter->id,
            'status' => $status,
            'picked_up_at' => now()->subMonth(),
            'trial_ends_at' => now()->addMonths(2),
        ]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin/adoption')->assertRedirect('/admin/login');
    }

    public function test_user_without_adoption_permission_is_forbidden(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'web')->get('/admin/adoption')->assertForbidden();
        $this->actingAs($user, 'web')->get('/admin/adoption/media/' . Str::ulid())->assertForbidden();
    }

    public function test_reviewer_cannot_open_return_queue(): void
    {
        $return = AdoptionReturn::create([
            'adoption_id' => $this->adoption(Adoption::STATUS_RETURN_REQUESTED)->id,
            'type' => 'EMERGENCY',
            'reason' => 'Pindah kota.',
            'status' => AdoptionReturn::STATUS_PENDING,
        ]);

        $this->actingAs($this->admin('adoption.review'), 'web')
            ->get("/admin/adoption/returns/{$return->id}")
            ->assertForbidden();
    }

    public function test_application_queue_lists_submitted_applications(): void
    {
        $applicant = User::factory()->create(['name' => 'Rina Pemohon']);
        AdoptionApplication::create(['applicant_id' => $applicant->id, 'status' => AdoptionApplication::STATUS_SUBMITTED, 'submitted_at' => now()]);

        $this->actingAs($this->admin('adoption.review', 'adoption.approve'), 'web')
            ->get('/admin/adoption?tab=applications')
            ->assertOk()
            ->assertSee('Rina Pemohon');
    }

    public function test_application_decision_from_panel_is_saved_and_logged(): void
    {
        $application = AdoptionApplication::create(['applicant_id' => User::factory()->create()->id, 'status' => AdoptionApplication::STATUS_SUBMITTED, 'submitted_at' => now()]);

        $this->actingAs($this->admin('adoption.review', 'adoption.approve'), 'web')
            ->post("/admin/adoption/applications/{$application->id}/decision", ['decision' => 'APPROVE', 'reason' => 'Lengkap.'])
            ->assertRedirect("/admin/adoption/applications/{$application->id}")
            ->assertSessionHas('notice');

        $this->assertSame(AdoptionApplication::STATUS_APPROVED, $application->refresh()->status);
        $this->assertSame(1, AdoptionDecisionLog::where('subject_id', $application->id)->count());
    }

    public function test_decision_without_reason_is_rejected_with_message(): void
    {
        $application = AdoptionApplication::create(['applicant_id' => User::factory()->create()->id, 'status' => AdoptionApplication::STATUS_SUBMITTED, 'submitted_at' => now()]);

        $this->actingAs($this->admin('adoption.review', 'adoption.approve'), 'web')
            ->post("/admin/adoption/applications/{$application->id}/decision", ['decision' => 'APPROVE', 'reason' => ''])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(AdoptionApplication::STATUS_SUBMITTED, $application->refresh()->status);
    }

    public function test_reviewer_without_approve_permission_cannot_approve(): void
    {
        $application = AdoptionApplication::create(['applicant_id' => User::factory()->create()->id, 'status' => AdoptionApplication::STATUS_SUBMITTED, 'submitted_at' => now()]);

        $this->actingAs($this->admin('adoption.review'), 'web')
            ->post("/admin/adoption/applications/{$application->id}/decision", ['decision' => 'APPROVE', 'reason' => 'Lengkap.'])
            ->assertSessionHas('error');

        $this->assertSame(AdoptionApplication::STATUS_SUBMITTED, $application->refresh()->status);
    }

    public function test_return_approve_then_verify_closes_adoption(): void
    {
        $adoption = $this->adoption(Adoption::STATUS_RETURN_REQUESTED);
        $return = AdoptionReturn::create([
            'adoption_id' => $adoption->id,
            'type' => 'EMERGENCY',
            'reason' => 'Pindah kota.',
            'status' => AdoptionReturn::STATUS_PENDING,
        ]);
        $admin = $this->admin('adoption.verify_return');

        $this->actingAs($admin, 'web')
            ->post("/admin/adoption/returns/{$return->id}/decision", ['decision' => 'APPROVE', 'reason' => 'Bawa ke pos adopsi.'])
            ->assertSessionHas('notice');
        $this->assertSame(Adoption::STATUS_RETURN_APPROVED, $adoption->refresh()->status);

        // Bukti belum dikirim: verifikasi ditolak dan adopsi tidak berubah.
        $this->actingAs($admin, 'web')
            ->post("/admin/adoption/returns/{$return->id}/verify", ['decision' => 'VERIFY', 'reason' => 'Diterima.'])
            ->assertSessionHas('error');
        $this->assertSame(Adoption::STATUS_RETURN_APPROVED, $adoption->refresh()->status);

        $return->update(['evidence_submitted_at' => now()]);
        $adoption->update(['status' => Adoption::STATUS_RETURN_EVIDENCE_PENDING]);

        $this->actingAs($admin, 'web')
            ->get("/admin/adoption/returns/{$return->id}")
            ->assertOk()
            ->assertSee('Verifikasi bukti');

        $this->actingAs($admin, 'web')
            ->post("/admin/adoption/returns/{$return->id}/verify", ['decision' => 'VERIFY', 'reason' => 'Kucing diterima sehat.'])
            ->assertSessionHas('notice');

        $adoption->refresh();
        $this->assertSame(Adoption::STATUS_CLOSED_RETURNED, $adoption->status);
        $this->assertNotNull($adoption->rehome_cooldown_until);
        $this->assertSame(AdoptionReturn::STATUS_VERIFIED, $return->refresh()->status);
    }

    public function test_issue_can_be_resolved_from_panel(): void
    {
        $issue = AdoptionIssue::create([
            'adoption_id' => $this->adoption()->id,
            'type' => 'SICK',
            'description' => 'Tidak mau makan.',
            'status' => AdoptionIssue::STATUS_OPEN,
        ]);

        $this->actingAs($this->admin('adoption.review'), 'web')
            ->post("/admin/adoption/issues/{$issue->id}/handle", ['action' => 'RESOLVE', 'notes' => 'Sudah dibawa ke klinik.'])
            ->assertSessionHas('notice');

        $this->assertSame(AdoptionIssue::STATUS_RESOLVED, $issue->refresh()->status);
    }

    public function test_media_route_only_serves_adoption_media(): void
    {
        $this->actingAs($this->admin('adoption.review'), 'web')
            ->get('/admin/adoption/media/' . Str::ulid())
            ->assertNotFound();
    }
}
