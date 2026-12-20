<?php

namespace Tests\Feature\CatAdoption;

use App\Models\User;
use App\Modules\Cat\Models\Cat;
use App\Modules\CatAdoption\Models\Adoption;
use App\Modules\CatAdoption\Models\AdoptionApplication;
use App\Modules\CatAdoption\Models\AdoptionFollowup;
use App\Modules\CatAdoption\Models\AdoptionReturn;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * EN-10 (FIX-06), EN-20 (ADP-08): GET /api/v1/adoption/mine
 */
class MyAdoptionApiTest extends TestCase
{
    use RefreshDatabase;

    private function makeCat(string $name): Cat
    {
        return Cat::create(['unique_code' => 'TST-' . Str::upper(Str::random(6)), 'name' => $name]);
    }

    public function test_approved_application_is_not_an_adoption(): void
    {
        $user = User::factory()->create();
        AdoptionApplication::create(['applicant_id' => $user->id, 'status' => AdoptionApplication::STATUS_APPROVED]);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/adoption/mine')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(0, 'data');
    }

    public function test_mine_lists_own_active_adoption_only(): void
    {
        [$me, $other] = User::factory()->count(2)->create();
        $myApp = AdoptionApplication::create(['applicant_id' => $me->id, 'status' => AdoptionApplication::STATUS_APPROVED]);
        $otherApp = AdoptionApplication::create(['applicant_id' => $other->id, 'status' => AdoptionApplication::STATUS_APPROVED]);

        $closed = Adoption::create(['application_id' => $myApp->id, 'cat_id' => $this->makeCat('Lama')->id, 'adopter_id' => $me->id]);
        $closed->update(['status' => Adoption::STATUS_CLOSED_RETURNED, 'closed_at' => now()]);
        $open = Adoption::create(['application_id' => $myApp->id, 'cat_id' => $this->makeCat('Oyen')->id, 'adopter_id' => $me->id]);
        Adoption::create(['application_id' => $otherApp->id, 'cat_id' => $this->makeCat('Belang')->id, 'adopter_id' => $other->id]);

        Sanctum::actingAs($me);

        $this->getJson('/api/v1/adoption/mine')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $open->id)
            ->assertJsonPath('data.0.cat_id', $open->cat_id)
            ->assertJsonPath('data.0.status', Adoption::STATUS_ACTIVE)
            ->assertJsonPath('data.0.cat.name', 'Oyen')
            ->assertJsonMissingPath('data.0.cat.unique_code');
    }

    public function test_adoption_in_return_process_stays_visible_until_verified(): void
    {
        $me = User::factory()->create();
        $app = AdoptionApplication::create(['applicant_id' => $me->id, 'status' => AdoptionApplication::STATUS_APPROVED]);
        $adoption = Adoption::create(['application_id' => $app->id, 'cat_id' => $this->makeCat('Oyen')->id, 'adopter_id' => $me->id]);
        Sanctum::actingAs($me);

        // ADP-12: adopsi tetap berjalan selama pengembalian diproses, agar adopter bisa mengirim bukti.
        foreach ([Adoption::STATUS_RETURN_REQUESTED, Adoption::STATUS_RETURN_APPROVED, Adoption::STATUS_RETURN_EVIDENCE_PENDING] as $status) {
            $adoption->update(['status' => $status]);
            $this->getJson('/api/v1/adoption/mine')
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.status', $status);
        }

        $adoption->update(['status' => Adoption::STATUS_CLOSED_RETURNED, 'closed_at' => now()]);
        $this->getJson('/api/v1/adoption/mine')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_mine_includes_latest_return_without_private_fields(): void
    {
        $me = User::factory()->create();
        $app = AdoptionApplication::create(['applicant_id' => $me->id, 'status' => AdoptionApplication::STATUS_APPROVED]);
        $adoption = Adoption::create(['application_id' => $app->id, 'cat_id' => $this->makeCat('Oyen')->id, 'adopter_id' => $me->id]);
        $adoption->returns()->create(['type' => AdoptionReturn::TYPE_EMERGENCY, 'reason' => 'Lama', 'status' => AdoptionReturn::STATUS_REJECTED]);
        $latest = $adoption->returns()->create([
            'type' => AdoptionReturn::TYPE_EMERGENCY,
            'reason' => 'Pindah kos.',
            'status' => AdoptionReturn::STATUS_CHANGES_REQUESTED,
            'decision_note' => 'Jelaskan kapan pindahnya.',
            'return_location' => json_encode(['lat' => -6.2, 'lng' => 106.8]),
        ]);
        Sanctum::actingAs($me);

        $this->getJson('/api/v1/adoption/mine')
            ->assertOk()
            ->assertJsonPath('data.0.latest_return.id', $latest->id)
            ->assertJsonPath('data.0.latest_return.status', AdoptionReturn::STATUS_CHANGES_REQUESTED)
            ->assertJsonPath('data.0.latest_return.decision_note', 'Jelaskan kapan pindahnya.')
            ->assertJsonMissingPath('data.0.latest_return.return_location')
            ->assertJsonMissingPath('data.0.latest_return.proof_media_id');
    }

    public function test_mine_without_return_has_null_latest_return_and_flag(): void
    {
        config(['adoption.return_enabled' => true]);
        $me = User::factory()->create();
        $app = AdoptionApplication::create(['applicant_id' => $me->id, 'status' => AdoptionApplication::STATUS_APPROVED]);
        Adoption::create(['application_id' => $app->id, 'cat_id' => $this->makeCat('Oyen')->id, 'adopter_id' => $me->id]);
        Sanctum::actingAs($me);

        $this->getJson('/api/v1/adoption/mine')
            ->assertOk()
            ->assertJsonPath('data.0.latest_return', null)
            ->assertJsonPath('meta.return_enabled', true)
            ->assertJsonPath('meta.rehome_cooldown_until', null);
    }

    public function test_mine_shows_rehome_cooldown_after_verified_return(): void
    {
        $me = User::factory()->create();
        $app = AdoptionApplication::create(['applicant_id' => $me->id, 'status' => AdoptionApplication::STATUS_APPROVED]);
        $until = now()->addDays(Adoption::REHOME_COOLDOWN_DAYS)->startOfSecond();
        Adoption::create([
            'application_id' => $app->id,
            'cat_id' => $this->makeCat('Oyen')->id,
            'adopter_id' => $me->id,
            'status' => Adoption::STATUS_CLOSED_RETURNED,
            'closed_at' => now(),
            'rehome_cooldown_until' => $until,
        ]);
        Sanctum::actingAs($me);

        $this->getJson('/api/v1/adoption/mine')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.rehome_cooldown_until', $until->toIso8601String());
    }

    public function test_mine_includes_followup_schedule_in_period_order(): void
    {
        $me = User::factory()->create();
        $app = AdoptionApplication::create(['applicant_id' => $me->id, 'status' => AdoptionApplication::STATUS_APPROVED]);
        $adoption = Adoption::create(['application_id' => $app->id, 'cat_id' => $this->makeCat('Oyen')->id, 'adopter_id' => $me->id, 'picked_up_at' => now()]);
        AdoptionFollowup::create(['adoption_id' => $adoption->id, 'period_no' => 2, 'due_at' => now()->addDays(28)]);
        AdoptionFollowup::create(['adoption_id' => $adoption->id, 'period_no' => 1, 'due_at' => now()->addDays(14), 'status' => AdoptionFollowup::STATUS_SUBMITTED, 'submitted_at' => now()]);
        Sanctum::actingAs($me);

        $this->getJson('/api/v1/adoption/mine')
            ->assertOk()
            ->assertJsonCount(2, 'data.0.followup_schedule')
            ->assertJsonPath('data.0.followup_schedule.0.period_no', 1)
            ->assertJsonPath('data.0.followup_schedule.0.status', AdoptionFollowup::STATUS_SUBMITTED)
            ->assertJsonPath('data.0.followup_schedule.1.period_no', 2)
            ->assertJsonPath('data.0.followup_schedule.1.status', AdoptionFollowup::STATUS_PENDING)
            ->assertJsonPath('data.0.followup_schedule.1.submitted_at', null)
            ->assertJsonMissingPath('data.0.followup_schedule.0.condition_note')
            ->assertJsonMissingPath('data.0.pickup_location');
    }

    public function test_unverified_user_is_denied(): void
    {
        Sanctum::actingAs(User::factory()->create(['email_verified_at' => null]));

        $this->getJson('/api/v1/adoption/mine')->assertForbidden()->assertJsonPath('code', 'EMAIL_NOT_VERIFIED');
    }

    public function test_mine_requires_login(): void
    {
        $this->getJson('/api/v1/adoption/mine')->assertUnauthorized();
    }
}
