<?php

namespace App\Modules\IncidentReport\Tests\Feature;

use App\Models\User;
use App\Modules\IncidentReport\Models\CaretakerProfile;
use App\Modules\IncidentReport\Models\IncidentAssignment;
use App\Modules\IncidentReport\Models\IncidentReport;
use App\Modules\IncidentReport\Models\VetContact;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Panel admin web master menu CatCare (/admin/incidents): akses, antrean, detail, dan semua aksi.
 */
class IncidentAdminWebTest extends TestCase
{
    use RefreshDatabase;
    use IncidentTestHelpers;

    private function asWeb(User $user): void
    {
        app('auth')->forgetGuards();
        $this->actingAs($user, 'web');
    }

    private function ticket(array $overrides = []): IncidentReport
    {
        $data = $this->createIncident($this->reporter(['name' => 'Pelapor Uji']), $overrides);

        return IncidentReport::findOrFail($data['id']);
    }

    public function test_guest_is_redirected_and_non_admins_are_forbidden(): void
    {
        $this->get('/admin/incidents')->assertRedirect('/admin/login');

        $this->asWeb($this->reporter());
        $this->get('/admin/incidents')->assertForbidden();

        // Relawan hanya punya incident.view dan tidak boleh membuka antrean.
        $this->asWeb($this->caretaker());
        $this->get('/admin/incidents')->assertForbidden();

        $this->asWeb($this->incidentAdmin(['incident.dispatch']));
        $this->get('/admin/incidents')->assertForbidden();
    }

    public function test_admin_sees_queue_in_catcare_menu_and_admin_home_redirects_there(): void
    {
        $high = $this->ticket(['urgency' => 'HIGH']);
        $low = $this->ticket(['urgency' => 'LOW', 'category' => 'OTHER']);
        $this->asWeb($this->incidentAdmin());

        $this->get('/admin')->assertRedirect('/admin/incidents');

        $page = $this->get('/admin/incidents')
            ->assertOk()
            ->assertSee('CatCare')
            ->assertSee('Antrean Insiden')
            ->assertSee($high->ticket_code)
            ->assertSee($low->ticket_code)
            ->assertSee('Menunggu Verifikasi');
        $this->assertLessThan(strpos($page->getContent(), $low->ticket_code), strpos($page->getContent(), $high->ticket_code));
        $this->assertStringNotContainsString('081234567890', $page->getContent());

        $this->get('/admin/incidents?tab=queue&urgency=LOW')->assertOk()->assertSee($low->ticket_code)->assertDontSee($high->ticket_code);
        $this->get('/admin/incidents?tab=queue&q=' . $high->ticket_code)->assertOk()->assertSee($high->ticket_code)->assertDontSee($low->ticket_code);
    }

    public function test_detail_shows_report_contact_and_verify_awards_points(): void
    {
        $this->seedIncidentPointRule();
        $cat = $this->cat();
        $ticket = $this->ticket(['cat_id' => $cat->id, 'category' => 'SICK']);
        $this->asWeb($this->incidentAdmin());

        $this->get("/admin/incidents/{$ticket->id}")
            ->assertOk()
            ->assertSee($ticket->ticket_code)
            ->assertSee('081234567890')
            ->assertSee('Verifikasi laporan')
            ->assertSee('Oyen');

        $this->post("/admin/incidents/{$ticket->id}/verify", ['urgency' => 'HIGH', 'note' => 'Valid.'])
            ->assertRedirect()
            ->assertRedirectContains("/admin/incidents/{$ticket->id}?notice=");

        $ticket->refresh();
        $this->assertSame('WAITING_ASSIGNMENT', $ticket->status);
        $this->assertSame('HIGH', $ticket->urgency);
        $this->assertSame('SICK', $cat->fresh()->health_status);
        $this->assertSame(1, DB::table('point_transactions')->where('rule_key', 'incident.report')->count());
    }

    public function test_assign_from_panel_respects_single_assignee_and_override_reason(): void
    {
        $ticket = $this->ticket();
        $first = $this->caretaker();
        $second = $this->caretaker();
        $this->asWeb($this->incidentAdmin());

        $this->get("/admin/incidents/{$ticket->id}")->assertOk()->assertSee('Tugaskan Relawan')->assertSee($first->name);

        $this->post("/admin/incidents/{$ticket->id}/assign", ['caretaker_id' => $first->id])
            ->assertRedirectContains('notice=');
        $this->assertSame(IncidentAssignment::STATUS_OFFERED, IncidentAssignment::where('caretaker_id', $first->id)->sole()->status);

        // Tanpa alasan override: ditolak dengan pesan, tidak ada penugasan baru.
        $this->post("/admin/incidents/{$ticket->id}/assign", ['caretaker_id' => $second->id, 'override' => 1])
            ->assertRedirectContains('error=');
        $this->post("/admin/incidents/{$ticket->id}/assign", ['caretaker_id' => $second->id])
            ->assertRedirectContains('error=');
        $this->assertSame(1, IncidentAssignment::count());

        $this->post("/admin/incidents/{$ticket->id}/assign", ['caretaker_id' => $second->id, 'override' => 1, 'reason' => 'Relawan pertama tidak membalas.'])
            ->assertRedirectContains('notice=');
        $this->assertSame(1, IncidentAssignment::whereIn('status', IncidentAssignment::ACTIVE_STATUSES)->count());
        $this->assertSame($second->id, IncidentAssignment::whereIn('status', IncidentAssignment::ACTIVE_STATUSES)->sole()->caretaker_id);
    }

    public function test_admin_handles_directly_then_resolves_and_closes(): void
    {
        $cat = $this->cat();
        $ticket = $this->ticket(['cat_id' => $cat->id, 'category' => 'INJURED']);
        $this->asWeb($this->incidentAdmin());

        $this->post("/admin/incidents/{$ticket->id}/status", ['status' => 'IN_PROGRESS', 'note' => 'Ditangani admin.'])->assertRedirectContains('notice=');
        $this->post("/admin/incidents/{$ticket->id}/status", ['status' => 'RESOLVED', 'note' => 'Dibawa ke klinik.'])->assertRedirectContains('notice=');
        $this->assertSame('UNDER_CARE', $cat->fresh()->health_status);

        $this->get("/admin/incidents/{$ticket->id}")->assertOk()->assertSee('Tutup tiket');
        $this->post("/admin/incidents/{$ticket->id}/close", ['note' => 'Ditinjau.', 'cat_health_status' => 'HEALTHY'])->assertRedirectContains('notice=');

        $this->assertSame('CLOSED', $ticket->fresh()->status);
        $this->assertSame('HEALTHY', $cat->fresh()->health_status);
    }

    public function test_reject_and_duplicate_need_close_permission_and_reason(): void
    {
        $original = $this->ticket();
        $copy = $this->ticket();
        $spam = $this->ticket(['category' => 'OTHER']);

        $this->asWeb($this->incidentAdmin(['incident.view', 'incident.dispatch']));
        $this->get("/admin/incidents/{$spam->id}")->assertOk()->assertDontSee('Tolak laporan');
        $this->post("/admin/incidents/{$spam->id}/status", ['status' => 'REJECTED', 'note' => 'Bukan insiden.'])->assertRedirectContains('error=');
        $this->assertSame('RECEIVED', $spam->fresh()->status);

        $this->asWeb($this->incidentAdmin());
        $this->post("/admin/incidents/{$spam->id}/status", ['status' => 'REJECTED'])->assertRedirectContains('error=');
        $this->post("/admin/incidents/{$spam->id}/status", ['status' => 'REJECTED', 'note' => 'Bukan insiden.'])->assertRedirectContains('notice=');
        $this->post("/admin/incidents/{$copy->id}/status", ['status' => 'DUPLICATE', 'note' => 'Sama.', 'duplicate_of' => $original->id])->assertRedirectContains('notice=');

        $this->assertSame('REJECTED', $spam->fresh()->status);
        $this->assertSame($original->id, $copy->fresh()->duplicate_of);
    }

    public function test_urgency_correction_requires_reason_and_is_audited(): void
    {
        $ticket = $this->ticket(['urgency' => 'LOW']);
        $this->asWeb($this->incidentAdmin());
        $this->post("/admin/incidents/{$ticket->id}/verify")->assertRedirectContains('notice=');

        $this->post("/admin/incidents/{$ticket->id}/urgency", ['urgency' => 'HIGH'])->assertRedirectContains('error=');
        $this->post("/admin/incidents/{$ticket->id}/urgency", ['urgency' => 'HIGH', 'reason' => 'Luka terlihat parah.'])->assertRedirectContains('notice=');

        $this->assertSame('HIGH', $ticket->fresh()->urgency);
        $this->assertDatabaseHas('audit_logs', ['action' => 'incident.urgency_changed', 'subject_id' => $ticket->id]);
    }

    public function test_manage_caretakers_and_vets_from_panel(): void
    {
        $volunteer = $this->reporter(['email' => 'relawan.baru@student.telkomuniversity.ac.id', 'name' => 'Relawan Baru']);
        $this->asWeb($this->incidentAdmin());

        $this->post('/admin/incidents/caretakers', ['email' => 'tidak.ada@student.telkomuniversity.ac.id'])->assertRedirectContains('error=');
        $this->post('/admin/incidents/caretakers', ['email' => $volunteer->email, 'phone' => '0811111111', 'lat' => -6.9745, 'lng' => 107.6318])
            ->assertRedirectContains('notice=');
        $this->post('/admin/incidents/caretakers', ['email' => $volunteer->email])->assertRedirectContains('error=');
        $this->get('/admin/incidents?tab=caretakers')->assertOk()->assertSee('Relawan Baru');

        $this->post("/admin/incidents/caretakers/{$volunteer->id}/update", ['is_available' => 0, 'phone' => '0822222222'])->assertRedirectContains('notice=');
        $this->assertFalse(CaretakerProfile::find($volunteer->id)->is_available);
        $this->post("/admin/incidents/caretakers/{$volunteer->id}/delete")->assertRedirectContains('notice=');
        $this->assertNull(CaretakerProfile::find($volunteer->id));

        $this->post('/admin/incidents/vets', ['phone' => '0221234567'])->assertRedirectContains('error=');
        $this->post('/admin/incidents/vets', ['name' => 'Klinik Mitra Uji', 'whatsapp' => '+628123456789', 'lat' => -6.97, 'lng' => 107.63])
            ->assertRedirectContains('notice=');
        $vet = VetContact::sole();
        $this->get('/admin/incidents?tab=vets')->assertOk()->assertSee('Klinik Mitra Uji');
        $this->post("/admin/incidents/vets/{$vet->id}/update", ['is_active' => 0])->assertRedirectContains('notice=');
        $this->assertFalse($vet->fresh()->is_active);
        $this->post("/admin/incidents/vets/{$vet->id}/delete")->assertRedirectContains('notice=');
        $this->assertSame(0, VetContact::count());
    }

    public function test_hotspot_tab_and_unknown_ticket(): void
    {
        $this->ticket();
        $this->asWeb($this->incidentAdmin());

        $this->get('/admin/incidents?tab=hotspots&days=7')->assertOk()->assertSee('Hotspot Insiden')->assertSee('hotspotMap');
        $this->get('/admin/incidents/01JXXXXXXXXXXXXXXXXXXXXXXX')->assertRedirectContains('error=');
    }
}
