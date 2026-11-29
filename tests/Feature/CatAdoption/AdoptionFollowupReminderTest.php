<?php

namespace Tests\Feature\CatAdoption;

use App\Models\User;
use App\Modules\Cat\Models\Cat;
use App\Modules\CatAdoption\Mail\FollowupReminderMail;
use App\Modules\CatAdoption\Models\Adoption;
use App\Modules\CatAdoption\Models\AdoptionApplication;
use App\Modules\CatAdoption\Models\AdoptionFollowup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * EN-24 (ADP-14): email pengingat follow-up dan daftar kontak manual admin.
 */
class AdoptionFollowupReminderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-01-20 08:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Follow-up PENDING yang jatuh tempo $daysAgo hari lalu (0 = hari ini). */
    private function followup(int $daysAgo, array $attributes = [], string $adoptionStatus = Adoption::STATUS_ACTIVE, ?string $phone = null): AdoptionFollowup
    {
        $adopter = User::factory()->create(['phone' => $phone]);
        $app = AdoptionApplication::create(['applicant_id' => $adopter->id, 'status' => AdoptionApplication::STATUS_APPROVED]);
        $cat = Cat::create(['unique_code' => 'TST-' . Str::upper(Str::random(6)), 'name' => 'Oyen']);
        $adoption = Adoption::create(['application_id' => $app->id, 'cat_id' => $cat->id, 'adopter_id' => $adopter->id, 'status' => $adoptionStatus]);

        return AdoptionFollowup::create($attributes + [
            'adoption_id' => $adoption->id,
            'period_no' => 1,
            'due_at' => now()->subDays($daysAgo)->setTime(10, 0),
        ]);
    }

    private function remind()
    {
        return $this->artisan('adoption:send-followup-reminders');
    }

    public function test_due_day_reminder_is_sent_once(): void
    {
        Mail::fake();
        $followup = $this->followup(0);

        $this->remind()->expectsOutputToContain('1 terkirim, 0 gagal')->assertSuccessful();
        $this->remind()->expectsOutputToContain('0 terkirim')->assertSuccessful();

        Mail::assertSent(FollowupReminderMail::class, 1);
        Mail::assertSent(FollowupReminderMail::class, fn ($mail) => $mail->hasTo($followup->adoption->adopter->email) && ! $mail->overdue);
        $this->assertNotNull($followup->fresh()->reminder_due_sent_at);
        $this->assertNull($followup->fresh()->reminder_day3_sent_at);
    }

    public function test_day_three_reminder_follows_due_day_reminder(): void
    {
        Mail::fake();
        $followup = $this->followup(3, ['reminder_due_sent_at' => now()->subDays(3)]);

        $this->remind()->assertSuccessful();

        Mail::assertSent(FollowupReminderMail::class, fn ($mail) => $mail->overdue);
        $this->assertNotNull($followup->fresh()->reminder_day3_sent_at);
    }

    public function test_missed_runs_send_only_the_latest_reminder(): void
    {
        Mail::fake();
        $followup = $this->followup(5);

        $this->remind()->assertSuccessful();
        $this->remind()->assertSuccessful();

        Mail::assertSent(FollowupReminderMail::class, 1);
        $this->assertNotNull($followup->fresh()->reminder_day3_sent_at);
    }

    public function test_not_due_submitted_or_inactive_followups_are_skipped(): void
    {
        Mail::fake();
        $this->followup(-1);
        $this->followup(0, ['status' => AdoptionFollowup::STATUS_SUBMITTED, 'submitted_at' => now()]);
        $this->followup(0, [], Adoption::STATUS_RETURN_REQUESTED);

        $this->remind()->expectsOutputToContain('0 terkirim, 0 gagal')->assertSuccessful();

        Mail::assertNothingSent();
    }

    public function test_failed_send_is_not_recorded_as_sent(): void
    {
        Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP mati'));
        $followup = $this->followup(0);

        $this->remind()->expectsOutputToContain('0 terkirim, 1 gagal')->assertSuccessful();

        $this->assertNull($followup->fresh()->reminder_due_sent_at);
    }

    public function test_reminder_mail_names_cat_and_period(): void
    {
        $followup = $this->followup(3);

        $mail = new FollowupReminderMail($followup, true);
        $mail->assertHasSubject('Follow-up adopsi kucingmu sudah terlambat');
        $mail->assertSeeInText('Follow-up periode 1 untuk Oyen');
    }

    public function test_admin_sees_followups_seven_days_overdue_with_contact(): void
    {
        $late = $this->followup(7, [], Adoption::STATUS_ACTIVE, '0812-3456-7890');
        $this->followup(6);
        $this->followup(10, ['status' => AdoptionFollowup::STATUS_LATE, 'submitted_at' => now()]);
        $this->followup(10, [], Adoption::STATUS_CLOSED_RETURNED);

        $admin = User::factory()->create();
        $admin->givePermissionTo(Permission::findOrCreate('adoption.review', 'web'));
        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/admin/adoption/followups/overdue')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.followup_id', $late->id)
            ->assertJsonPath('data.0.days_overdue', 7)
            ->assertJsonPath('data.0.adopter.phone', '0812-3456-7890')
            ->assertJsonPath('data.0.whatsapp_url', 'https://wa.me/6281234567890')
            ->assertJsonPath('data.0.cat.name', 'Oyen');
    }

    public function test_contact_list_requires_permission_and_valid_query(): void
    {
        $this->followup(7);

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/admin/adoption/followups/overdue')->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');

        $admin = User::factory()->create();
        $admin->givePermissionTo(Permission::findOrCreate('adoption.review', 'web'));
        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/admin/adoption/followups/overdue?per_page=500')
            ->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');

        $this->getJson('/api/v1/admin/adoption/followups/overdue')->assertOk()->assertJsonPath('data.0.whatsapp_url', null);
    }
}
