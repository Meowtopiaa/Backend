<?php

namespace Tests\Feature\CatAdoption;

use App\Models\User;
use App\Modules\Cat\Models\Cat;
use App\Modules\CatAdoption\Models\Adoption;
use App\Modules\CatAdoption\Models\AdoptionApplication;
use App\Modules\CatAdoption\Models\AdoptionFollowup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * EN-21 (ADP-09, ADP-10): jadwal follow-up dan POST /api/v1/adoption/{id}/followups
 */
class AdoptionFollowupApiTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function adoption(User $adopter, string $pickedUpAt = '2026-12-01 10:00:00'): Adoption
    {
        $app = AdoptionApplication::create(['applicant_id' => $adopter->id, 'status' => AdoptionApplication::STATUS_APPROVED]);
        $cat = Cat::create(['unique_code' => 'TST-' . Str::upper(Str::random(6)), 'name' => 'Oyen']);
        $adoption = Adoption::create([
            'application_id' => $app->id,
            'cat_id' => $cat->id,
            'adopter_id' => $adopter->id,
            'picked_up_at' => Carbon::parse($pickedUpAt),
        ]);
        $adoption->scheduleFollowups();

        return $adoption;
    }

    private function media(User $owner, string $purpose = 'adoption_evidence'): string
    {
        $id = (string) Str::ulid();
        DB::table('media_files')->insert([
            'id' => $id,
            'owner_id' => $owner->id,
            'path' => "media/{$purpose}/{$id}.jpg",
            'mime' => 'image/jpeg',
            'size_bytes' => 1000,
            'sha256' => hash('sha256', $id),
            'purpose' => $purpose,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    private function submit(Adoption $adoption, User $user, array $overrides = [])
    {
        return $this->postJson("/api/v1/adoption/{$adoption->id}/followups", $overrides + [
            'media_id' => $this->media($user),
            'condition' => 'Sehat, makan lahap.',
            'notes' => 'Belum ada kendala.',
        ], ['Idempotency-Key' => (string) Str::uuid()]);
    }

    public function test_schedule_is_every_14_days_within_three_calendar_months(): void
    {
        $adoption = $this->adoption(User::factory()->create());

        $this->assertSame('2027-03-01 10:00:00', $adoption->trial_ends_at->format('Y-m-d H:i:s'));
        $this->assertSame(
            ['2026-12-15', '2026-12-29', '2027-01-12', '2027-01-26', '2027-02-09', '2027-02-23'],
            $adoption->followups()->pluck('due_at')->map->format('Y-m-d')->all(),
        );
        $this->assertSame([1, 2, 3, 4, 5, 6], $adoption->followups()->pluck('period_no')->all());
    }

    public function test_trial_end_uses_last_day_of_month_when_date_missing(): void
    {
        $adoption = $this->adoption(User::factory()->create(), '2026-11-30 08:00:00');

        $this->assertSame('2027-02-28', $adoption->trial_ends_at->format('Y-m-d'));
        $this->assertSame(6, $adoption->followups()->count());
    }

    public function test_adopter_submits_current_period(): void
    {
        $user = User::factory()->create();
        $adoption = $this->adoption($user);
        Carbon::setTestNow('2026-12-10 09:00:00');
        Sanctum::actingAs($user);

        $this->submit($adoption, $user)
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.period_no', 1)
            ->assertJsonPath('data.status', AdoptionFollowup::STATUS_SUBMITTED)
            ->assertJsonMissingPath('data.condition_note');

        $followup = $adoption->followups()->where('period_no', 1)->sole();
        $this->assertSame('Sehat, makan lahap.', $followup->condition_note);
        $this->assertSame('Belum ada kendala.', $followup->issue_note);
        $this->assertNotNull($followup->media_id);

        // Periode 2 belum dibuka (jendela mulai 15 Des).
        $this->submit($adoption, $user)->assertStatus(409)->assertJsonPath('code', 'CONFLICT');
    }

    public function test_late_submission_is_accepted_and_fills_oldest_period_first(): void
    {
        $user = User::factory()->create();
        $adoption = $this->adoption($user);
        Carbon::setTestNow('2027-01-05 09:00:00'); // periode 1 (15 Des) dan 2 (29 Des) terlewat
        Sanctum::actingAs($user);

        $this->submit($adoption, $user)->assertCreated()
            ->assertJsonPath('data.period_no', 1)
            ->assertJsonPath('data.status', AdoptionFollowup::STATUS_LATE);
        $this->submit($adoption, $user)->assertCreated()
            ->assertJsonPath('data.period_no', 2)
            ->assertJsonPath('data.status', AdoptionFollowup::STATUS_LATE);
        $this->submit($adoption, $user)->assertCreated()
            ->assertJsonPath('data.period_no', 3)
            ->assertJsonPath('data.status', AdoptionFollowup::STATUS_SUBMITTED);

        // Periode tidak diduplikasi.
        $this->assertSame(6, $adoption->followups()->count());
        $this->assertSame(3, $adoption->followups()->whereNotNull('submitted_at')->count());
    }

    public function test_all_periods_done_returns_conflict(): void
    {
        $user = User::factory()->create();
        $adoption = $this->adoption($user);
        $adoption->followups()->update(['status' => AdoptionFollowup::STATUS_SUBMITTED, 'submitted_at' => now()]);
        Carbon::setTestNow('2027-04-01 09:00:00');
        Sanctum::actingAs($user);

        $this->submit($adoption, $user)->assertStatus(409)->assertJsonPath('code', 'CONFLICT');
    }

    public function test_invalid_input_is_rejected(): void
    {
        $user = User::factory()->create();
        $adoption = $this->adoption($user);
        Carbon::setTestNow('2026-12-10 09:00:00');
        Sanctum::actingAs($user);

        $this->submit($adoption, $user, ['condition' => '', 'media_id' => null])
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonValidationErrors(['condition', 'media_id'], 'errors');

        $this->submit($adoption, $user, ['media_id' => $this->media(User::factory()->create())])
            ->assertStatus(422)->assertJsonValidationErrors(['media_id'], 'errors');
        $this->submit($adoption, $user, ['media_id' => $this->media($user, 'avatar')])
            ->assertStatus(422)->assertJsonValidationErrors(['media_id'], 'errors');

        $this->assertSame(0, $adoption->followups()->whereNotNull('submitted_at')->count());
    }

    public function test_access_is_denied_for_non_owner_unknown_or_inactive_adoption(): void
    {
        $owner = User::factory()->create();
        $adoption = $this->adoption($owner);
        Carbon::setTestNow('2026-12-10 09:00:00');

        $intruder = User::factory()->create();
        Sanctum::actingAs($intruder);
        $this->submit($adoption, $intruder)->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');
        $this->postJson('/api/v1/adoption/' . Str::ulid() . '/followups', [
            'media_id' => $this->media($intruder), 'condition' => 'Sehat',
        ], ['Idempotency-Key' => 'x'])->assertNotFound()->assertJsonPath('code', 'NOT_FOUND');

        Sanctum::actingAs($owner);
        $adoption->update(['status' => Adoption::STATUS_RETURN_REQUESTED]);
        $this->submit($adoption, $owner)->assertStatus(409)->assertJsonPath('code', 'CONFLICT');

        $this->assertSame(0, $adoption->followups()->whereNotNull('submitted_at')->count());
    }

    public function test_unverified_user_is_denied(): void
    {
        $user = User::factory()->create(['email_verified_at' => null]);
        $adoption = $this->adoption($user);
        Sanctum::actingAs($user);

        $this->submit($adoption, $user)->assertForbidden()->assertJsonPath('code', 'EMAIL_NOT_VERIFIED');
    }
}
