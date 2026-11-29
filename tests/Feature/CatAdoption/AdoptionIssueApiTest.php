<?php

namespace Tests\Feature\CatAdoption;

use App\Models\User;
use App\Modules\Cat\Models\Cat;
use App\Modules\CatAdoption\Models\Adoption;
use App\Modules\CatAdoption\Models\AdoptionApplication;
use App\Modules\CatAdoption\Models\AdoptionIssue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * EN-23 (ADP-13, OQ-12): laporan kendala adopter dan penanganan admin.
 */
class AdoptionIssueApiTest extends TestCase
{
    use RefreshDatabase;

    private function adoption(string $status = Adoption::STATUS_ACTIVE): Adoption
    {
        $adopter = User::factory()->create(['phone' => '081234567890']);
        $app = AdoptionApplication::create(['applicant_id' => $adopter->id, 'status' => AdoptionApplication::STATUS_APPROVED]);
        $cat = Cat::create(['unique_code' => 'TST-' . Str::upper(Str::random(6)), 'name' => 'Oyen']);
        $cat->forceFill(['adoption_status' => 'ADOPTED', 'presence_status' => 'ADOPTED'])->save();

        return Adoption::create(['application_id' => $app->id, 'cat_id' => $cat->id, 'adopter_id' => $adopter->id, 'status' => $status]);
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->givePermissionTo(Permission::findOrCreate('adoption.review', 'web'));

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

    private function report(Adoption $adoption, array $body = [])
    {
        return $this->postJson("/api/v1/adoption/{$adoption->id}/issues", $body + [
            'category' => 'SICK',
            'description' => 'Muntah sejak semalam.',
        ], ['Idempotency-Key' => (string) Str::uuid()]);
    }

    private function handle(AdoptionIssue $issue, array $body)
    {
        return $this->postJson("/api/v1/admin/adoption/issues/{$issue->id}/handle", $body + ['notes' => 'Sudah dicek admin.']);
    }

    public function test_adopter_reports_issue_without_photo_and_adoption_stays_open(): void
    {
        $adoption = $this->adoption();
        Sanctum::actingAs($adoption->adopter);

        $this->report($adoption, ['category' => 'MISSING', 'description' => 'Kabur dari rumah.'])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.category', 'MISSING')
            ->assertJsonPath('data.status', AdoptionIssue::STATUS_OPEN)
            ->assertJsonPath('data.media_id', null)
            ->assertJsonPath('data.incident_requested', false);

        // OQ-12: tidak menutup adopsi dan tidak mengubah status kucing.
        $this->assertSame(Adoption::STATUS_ACTIVE, $adoption->fresh()->status);
        $cat = $adoption->cat->fresh();
        $this->assertSame(['ADOPTED', 'ADOPTED'], [$cat->adoption_status, $cat->presence_status]);
        $this->assertSame(0, DB::table('cat_status_logs')->count());
    }

    public function test_adopter_can_attach_photo_and_request_incident_during_return(): void
    {
        $adoption = $this->adoption(Adoption::STATUS_RETURN_REQUESTED);
        Sanctum::actingAs($adoption->adopter);

        $this->report($adoption, ['media_id' => $this->media($adoption->adopter), 'request_incident' => true])
            ->assertCreated()
            ->assertJsonPath('data.incident_requested', true);

        $this->assertNotNull(AdoptionIssue::sole()->media_id);
    }

    public function test_report_validation_and_access(): void
    {
        $adoption = $this->adoption();
        Sanctum::actingAs($adoption->adopter);
        $this->report($adoption, ['category' => 'BOSAN', 'description' => ''])
            ->assertStatus(422)->assertJsonValidationErrors(['category', 'description'], 'errors');
        $this->report($adoption, ['media_id' => $this->media(User::factory()->create())])
            ->assertStatus(422)->assertJsonValidationErrors(['media_id'], 'errors');

        Sanctum::actingAs(User::factory()->create());
        $this->report($adoption)->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');
        $this->postJson('/api/v1/adoption/' . Str::ulid() . '/issues', ['category' => 'SICK', 'description' => 'x'], ['Idempotency-Key' => 'k'])
            ->assertNotFound();

        Sanctum::actingAs(User::factory()->create(['email_verified_at' => null]));
        $this->report($adoption)->assertForbidden()->assertJsonPath('code', 'EMAIL_NOT_VERIFIED');

        $closed = $this->adoption(Adoption::STATUS_CLOSED_RETURNED);
        Sanctum::actingAs($closed->adopter);
        $this->report($closed)->assertStatus(409)->assertJsonPath('code', 'CONFLICT');

        $this->assertSame(0, AdoptionIssue::count());
    }

    public function test_admin_queue_lists_unresolved_with_emergency_first(): void
    {
        $first = $this->adoption();
        $normal = $first->issues()->create(['type' => 'CARE', 'description' => 'Tanya vaksin.']);
        $urgent = $this->adoption()->issues()->create(['type' => 'SICK', 'description' => 'Lemas.', 'incident_requested' => true]);
        $this->adoption()->issues()->create(['type' => 'OTHER', 'description' => 'Beres.', 'status' => AdoptionIssue::STATUS_RESOLVED]);
        Sanctum::actingAs($this->admin());

        $this->getJson('/api/v1/admin/adoption/issues')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $urgent->id)
            ->assertJsonPath('data.1.id', $normal->id)
            ->assertJsonPath('data.1.adopter.phone', '081234567890')
            ->assertJsonPath('data.1.cat.name', 'Oyen');

        $this->getJson('/api/v1/admin/adoption/issues?status=RESOLVED')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/adoption/issues?status=CLOSED')->assertStatus(422);
    }

    public function test_admin_acknowledges_links_incident_and_resolves(): void
    {
        $adoption = $this->adoption();
        $issue = $adoption->issues()->create(['type' => 'SICK', 'description' => 'Lemas.', 'incident_requested' => true]);
        $admin = $this->admin();
        Sanctum::actingAs($admin);

        $this->handle($issue, ['action' => 'ACKNOWLEDGE'])->assertOk()->assertJsonPath('data.status', AdoptionIssue::STATUS_IN_PROGRESS);
        $this->handle($issue, ['action' => 'ACKNOWLEDGE'])->assertStatus(409);

        $incidentId = (string) Str::ulid();
        DB::table('incident_reports')->insert([
            'id' => $incidentId, 'ticket_code' => 'INC-1', 'reporter_id' => $admin->id, 'category' => 'SICK',
            'description' => 'Dari kendala adopsi.', 'location_lat' => 0, 'location_lng' => 0, 'source' => 'ADOPTION',
            'source_ref' => $issue->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->handle($issue, ['action' => 'LINK_INCIDENT'])->assertStatus(422)->assertJsonValidationErrors(['incident_report_id'], 'errors');
        $this->handle($issue, ['action' => 'LINK_INCIDENT', 'incident_report_id' => (string) Str::ulid()])->assertStatus(422);
        $this->handle($issue, ['action' => 'LINK_INCIDENT', 'incident_report_id' => $incidentId])
            ->assertOk()->assertJsonPath('data.incident_report_id', $incidentId);

        $this->handle($issue, ['action' => 'RESOLVE', 'notes' => 'Sudah ke dokter, sehat.'])
            ->assertOk()
            ->assertJsonPath('data.status', AdoptionIssue::STATUS_RESOLVED)
            ->assertJsonPath('data.handle_note', 'Sudah ke dokter, sehat.');
        $this->handle($issue, ['action' => 'RESOLVE'])->assertStatus(409);

        $issue->refresh();
        $this->assertSame($admin->id, $issue->handled_by);
        $this->assertNotNull($issue->handled_at);
        $this->assertSame(Adoption::STATUS_ACTIVE, $adoption->fresh()->status);
    }

    public function test_admin_endpoints_require_permission_and_valid_input(): void
    {
        $issue = $this->adoption()->issues()->create(['type' => 'SICK', 'description' => 'Lemas.']);

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/admin/adoption/issues')->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');
        $this->handle($issue, ['action' => 'RESOLVE'])->assertForbidden();

        Sanctum::actingAs($this->admin());
        $this->postJson("/api/v1/admin/adoption/issues/{$issue->id}/handle", ['action' => 'CLOSE'])
            ->assertStatus(422)->assertJsonValidationErrors(['action', 'notes'], 'errors');
        $this->postJson('/api/v1/admin/adoption/issues/' . Str::ulid() . '/handle', ['action' => 'RESOLVE', 'notes' => 'x'])
            ->assertNotFound()->assertJsonPath('code', 'NOT_FOUND');

        $this->assertSame(AdoptionIssue::STATUS_OPEN, $issue->fresh()->status);
    }
}
