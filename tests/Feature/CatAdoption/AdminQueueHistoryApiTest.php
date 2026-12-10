<?php

namespace Tests\Feature\CatAdoption;

use App\Models\User;
use App\Modules\Cat\Models\Cat;
use App\Modules\CatAdoption\Models\Adoption;
use App\Modules\CatAdoption\Models\AdoptionApplication;
use App\Modules\CatAdoption\Models\AdoptionDecisionLog;
use App\Modules\CatAdoption\Models\AdoptionFollowup;
use App\Modules\CatAdoption\Models\AdoptionIssue;
use App\Modules\CatAdoption\Models\AdoptionReturn;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * EN-25 (ADP-15, KF-19): antrean pengembalian dan laporan kondisi untuk admin, serta riwayat keputusan.
 */
class AdminQueueHistoryApiTest extends TestCase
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

    private function history(string $type, string $id)
    {
        return $this->getJson("/api/v1/admin/adoption/decisions?subject_type={$type}&subject_id={$id}");
    }

    public function test_application_history_keeps_every_decision_in_order(): void
    {
        $applicant = User::factory()->create();
        $application = AdoptionApplication::create(['applicant_id' => $applicant->id, 'status' => AdoptionApplication::STATUS_SUBMITTED, 'submitted_at' => now()]);
        $admin = $this->admin('adoption.review', 'adoption.approve');
        Sanctum::actingAs($admin);

        $this->postJson("/api/v1/admin/adoption/applications/{$application->id}/decision", ['decision' => 'REQUEST_CHANGES', 'reason' => 'Foto tempat tinggal buram.'])->assertOk();
        // Pemohon memperbaiki lalu mengirim ulang.
        $application->refresh()->update(['status' => AdoptionApplication::STATUS_SUBMITTED]);
        $this->postJson("/api/v1/admin/adoption/applications/{$application->id}/decision", ['decision' => 'APPROVE', 'reason' => 'Sudah lengkap.'])->assertOk();

        $this->history(AdoptionDecisionLog::SUBJECT_APPLICATION, $application->id)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.action', 'REQUEST_CHANGES')
            ->assertJsonPath('data.0.to_status', AdoptionApplication::STATUS_REVISION_REQUESTED)
            ->assertJsonPath('data.0.note', 'Foto tempat tinggal buram.')
            ->assertJsonPath('data.0.actor.id', $admin->id)
            ->assertJsonPath('data.1.action', 'APPROVE')
            ->assertJsonPath('data.1.from_status', AdoptionApplication::STATUS_SUBMITTED)
            ->assertJsonPath('data.1.to_status', AdoptionApplication::STATUS_APPROVED);
    }

    public function test_failed_decision_is_not_logged(): void
    {
        $application = AdoptionApplication::create(['applicant_id' => User::factory()->create()->id, 'status' => AdoptionApplication::STATUS_APPROVED]);
        Sanctum::actingAs($this->admin('adoption.review', 'adoption.approve'));

        $this->postJson("/api/v1/admin/adoption/applications/{$application->id}/decision", ['decision' => 'REJECT', 'reason' => 'Coba.'])->assertStatus(409);
        $this->assertSame(0, AdoptionDecisionLog::count());
    }

    public function test_return_queue_lists_open_returns_without_location(): void
    {
        config(['adoption.return_enabled' => true]);
        $adoption = $this->adoption(Adoption::STATUS_RETURN_REQUESTED);
        $open = AdoptionReturn::create(['adoption_id' => $adoption->id, 'reason' => 'Pindah kota.', 'return_location' => 'rahasia']);
        $done = AdoptionReturn::create(['adoption_id' => $this->adoption(Adoption::STATUS_CLOSED_RETURNED)->id, 'reason' => 'Lulus.', 'status' => AdoptionReturn::STATUS_VERIFIED]);
        Sanctum::actingAs($this->admin('adoption.verify_return'));

        $response = $this->getJson('/api/v1/admin/adoption/returns')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $open->id)
            ->assertJsonPath('data.0.adopter.id', $adoption->adopter_id)
            ->assertJsonPath('data.0.cat.id', $adoption->cat_id);
        $this->assertArrayNotHasKey('return_location', $response->json('data.0'));

        $this->getJson('/api/v1/admin/adoption/returns?status=VERIFIED')->assertOk()->assertJsonPath('data.0.id', $done->id);
        $this->getJson('/api/v1/admin/adoption/returns?status=SALAH')->assertStatus(422);
    }

    public function test_return_decision_is_logged(): void
    {
        config(['adoption.return_enabled' => true]);
        $adoption = $this->adoption(Adoption::STATUS_RETURN_REQUESTED);
        $return = AdoptionReturn::create(['adoption_id' => $adoption->id, 'reason' => 'Pindah kota.']);
        Sanctum::actingAs($this->admin('adoption.verify_return'));

        $this->postJson("/api/v1/admin/adoption/returns/{$return->id}/decision", ['decision' => 'REJECT', 'reason' => 'Alasan kurang jelas.'])->assertOk();

        $this->history(AdoptionDecisionLog::SUBJECT_RETURN, $return->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.action', 'REJECT')
            ->assertJsonPath('data.0.from_status', AdoptionReturn::STATUS_PENDING)
            ->assertJsonPath('data.0.to_status', AdoptionReturn::STATUS_REJECTED);
    }

    public function test_issue_handling_is_logged(): void
    {
        $issue = AdoptionIssue::create(['adoption_id' => $this->adoption()->id, 'type' => 'SICK', 'description' => 'Tidak mau makan.']);
        Sanctum::actingAs($this->admin('adoption.review'));

        $this->postJson("/api/v1/admin/adoption/issues/{$issue->id}/handle", ['action' => 'ACKNOWLEDGE', 'notes' => 'Sudah dihubungi.'])->assertOk();
        $this->postJson("/api/v1/admin/adoption/issues/{$issue->id}/handle", ['action' => 'RESOLVE', 'notes' => 'Sudah ke dokter.'])->assertOk();

        $this->history(AdoptionDecisionLog::SUBJECT_ISSUE, $issue->id)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.from_status', AdoptionIssue::STATUS_OPEN)
            ->assertJsonPath('data.1.to_status', AdoptionIssue::STATUS_RESOLVED);
    }

    public function test_followup_queue_lists_submitted_reports(): void
    {
        $adoption = $this->adoption();
        AdoptionFollowup::where('adoption_id', $adoption->id)->delete();
        $submitted = AdoptionFollowup::create(['adoption_id' => $adoption->id, 'period_no' => 1, 'due_at' => now()->subDay(), 'status' => AdoptionFollowup::STATUS_SUBMITTED]);
        AdoptionFollowup::create(['adoption_id' => $adoption->id, 'period_no' => 2, 'due_at' => now()->addDays(13)]);
        Sanctum::actingAs($this->admin('adoption.review'));

        $this->getJson('/api/v1/admin/adoption/followups')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.followup_id', $submitted->id)
            ->assertJsonPath('data.0.status', AdoptionFollowup::STATUS_SUBMITTED);
    }

    public function test_queues_and_history_need_permission_and_valid_query(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/admin/adoption/returns')->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');
        $this->getJson('/api/v1/admin/adoption/followups')->assertForbidden();
        $this->history('APPLICATION', (string) Str::ulid())->assertForbidden();

        Sanctum::actingAs($this->admin('adoption.review'));
        $this->getJson('/api/v1/admin/adoption/returns')->assertForbidden();
        $this->getJson('/api/v1/admin/adoption/decisions')->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');
        $this->history('CAT', (string) Str::ulid())->assertStatus(422);
    }
}
