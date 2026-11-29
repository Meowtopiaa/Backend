<?php

namespace Tests\Feature\CatAdoption;

use App\Models\User;
use App\Modules\Cat\Models\Cat;
use App\Modules\CatAdoption\Models\Adoption;
use App\Modules\CatAdoption\Models\AdoptionApplication;
use App\Modules\CatAdoption\Models\AdoptionPickupLock;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * EN-18 (ADP-06, ADP-07): POST /api/v1/adoption/pickups/confirm dan /pickups/{id}/cancel
 */
class PickupConfirmApiTest extends TestCase
{
    use RefreshDatabase;

    private function approvedUser(): User
    {
        $user = User::factory()->create();
        AdoptionApplication::create([
            'applicant_id' => $user->id,
            'status' => AdoptionApplication::STATUS_APPROVED,
            'reviewed_at' => now()->subDay(),
        ]);

        return $user;
    }

    private function cat(array $attributes = []): Cat
    {
        $cat = Cat::create(['unique_code' => 'TST-' . Str::upper(Str::random(6)), 'name' => 'Oyen']);
        $cat->forceFill($attributes + ['adoption_status' => 'READY'])->save();

        return $cat->fresh();
    }

    private function lock(User $user, Cat $cat, array $attributes = []): AdoptionPickupLock
    {
        return AdoptionPickupLock::create($attributes + [
            'cat_id' => $cat->id,
            'adopter_id' => $user->id,
            'expires_at' => now()->addHours(48),
        ]);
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

    private function confirm(AdoptionPickupLock $lock, User $user, array $overrides = [])
    {
        return $this->postJson('/api/v1/adoption/pickups/confirm', $overrides + [
            'pickup_lock_id' => $lock->id,
            'pickup_media_id' => $this->media($user),
            'responsibility_confirmed' => true,
            'location' => ['lat' => -6.9733, 'lng' => 107.6304, 'accuracy_m' => 12],
        ], ['Idempotency-Key' => (string) Str::uuid()]);
    }

    public function test_confirm_creates_active_adoption_atomically(): void
    {
        $user = $this->approvedUser();
        $cat = $this->cat();
        $lock = $this->lock($user, $cat);
        Sanctum::actingAs($user);

        $response = $this->confirm($lock, $user)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.cat_id', $cat->id)
            ->assertJsonPath('data.status', 'ACTIVE')
            ->assertJsonCount(6, 'data.followup_schedule')
            ->assertJsonPath('data.followup_schedule.0.period_no', 1)
            ->assertJsonPath('data.followup_schedule.0.status', 'PENDING');

        $adoption = Adoption::sole();
        $this->assertSame($response->json('data.id'), $adoption->id);
        $this->assertSame($user->id, $adoption->adopter_id);
        $this->assertSame(AdoptionApplication::sole()->id, $adoption->application_id);
        $this->assertNotNull($adoption->picked_up_at);
        $this->assertSame(-6.9733, json_decode($adoption->pickup_location, true)['lat']);
        $this->assertStringNotContainsString('107.6304', $response->getContent());

        $this->assertSame(AdoptionPickupLock::STATUS_USED, $lock->fresh()->status);
        $cat->refresh();
        $this->assertSame('ADOPTED', $cat->adoption_status);
        $this->assertSame('ADOPTED', $cat->presence_status);
        $this->assertSame(2, DB::table('cat_status_logs')
            ->where('cat_id', $cat->id)->where('source_module', 'CatAdoption')->where('ref_id', $adoption->id)->count());

        $this->getJson('/api/v1/adoption/mine')->assertOk();
    }

    public function test_invalid_input_is_rejected(): void
    {
        $user = $this->approvedUser();
        $lock = $this->lock($user, $this->cat());
        Sanctum::actingAs($user);

        $this->confirm($lock, $user, ['responsibility_confirmed' => false, 'location' => ['lat' => 120]])
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonValidationErrors(['responsibility_confirmed', 'location.lat', 'location.lng'], 'errors');

        // Foto milik orang lain atau dengan purpose lain ditolak.
        $other = User::factory()->create();
        $this->confirm($lock, $user, ['pickup_media_id' => $this->media($other)])
            ->assertStatus(422)->assertJsonValidationErrors(['pickup_media_id'], 'errors');
        $this->confirm($lock, $user, ['pickup_media_id' => $this->media($user, 'avatar')])
            ->assertStatus(422)->assertJsonValidationErrors(['pickup_media_id'], 'errors');

        $this->assertSame(0, Adoption::count());
        $this->assertSame(AdoptionPickupLock::STATUS_HELD, $lock->fresh()->status);
    }

    public function test_other_users_lock_and_unknown_lock_are_denied(): void
    {
        $owner = $this->approvedUser();
        $lock = $this->lock($owner, $this->cat());
        $intruder = $this->approvedUser();
        Sanctum::actingAs($intruder);

        $this->confirm($lock, $intruder)->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');
        $this->postJson("/api/v1/adoption/pickups/{$lock->id}/cancel")->assertForbidden();

        $this->confirm($lock, $intruder, ['pickup_lock_id' => (string) Str::ulid()])
            ->assertNotFound()->assertJsonPath('code', 'NOT_FOUND');

        $this->assertSame(0, Adoption::count());
        $this->assertSame(AdoptionPickupLock::STATUS_HELD, $lock->fresh()->status);
    }

    public function test_unverified_user_and_expired_eligibility_are_denied(): void
    {
        $user = $this->approvedUser();
        $lock = $this->lock($user, $this->cat());
        AdoptionApplication::query()->update(['reviewed_at' => now()->subDays(31)]);
        Sanctum::actingAs($user);

        $this->confirm($lock, $user)->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');

        $user->forceFill(['email_verified_at' => null])->save();
        $this->confirm($lock, $user)->assertForbidden()->assertJsonPath('code', 'EMAIL_NOT_VERIFIED');

        $this->assertSame(0, Adoption::count());
    }

    public function test_expired_lock_is_released_and_rejected(): void
    {
        $user = $this->approvedUser();
        $cat = $this->cat();
        $lock = $this->lock($user, $cat, ['expires_at' => now()->subMinute()]);
        Sanctum::actingAs($user);

        $this->confirm($lock, $user)->assertStatus(409)->assertJsonPath('code', 'CONFLICT');

        $this->assertSame(AdoptionPickupLock::STATUS_RELEASED, $lock->fresh()->status);
        $this->assertSame('READY', $cat->fresh()->adoption_status);
        $this->assertSame(0, Adoption::count());
    }

    public function test_cat_no_longer_ready_is_rejected_without_side_effects(): void
    {
        $user = $this->approvedUser();
        $cat = $this->cat();
        $lock = $this->lock($user, $cat);
        $cat->forceFill(['presence_status' => 'MISSING'])->save();
        Sanctum::actingAs($user);

        $this->confirm($lock, $user)->assertStatus(409)->assertJsonPath('code', 'CAT_NOT_AVAILABLE');

        $this->assertSame(AdoptionPickupLock::STATUS_HELD, $lock->fresh()->status);
        $this->assertSame(0, Adoption::count());
    }

    public function test_used_lock_cannot_be_confirmed_twice(): void
    {
        $user = $this->approvedUser();
        $lock = $this->lock($user, $this->cat());
        Sanctum::actingAs($user);

        $this->confirm($lock, $user)->assertOk();
        $this->confirm($lock, $user)->assertStatus(409)->assertJsonPath('code', 'CONFLICT');
        $this->postJson("/api/v1/adoption/pickups/{$lock->id}/cancel")->assertStatus(409);

        $this->assertSame(1, Adoption::count());
    }

    public function test_database_allows_one_open_adoption_per_cat_and_per_adopter(): void
    {
        $first = $this->approvedUser();
        $cat = $this->cat();
        $application = AdoptionApplication::sole();
        Adoption::create(['application_id' => $application->id, 'cat_id' => $cat->id, 'adopter_id' => $first->id]);

        // Pemeriksaan aplikasi bisa terlewati dua permintaan bersamaan; indeks unik parsial menjadi penjaga akhir.
        $second = $this->approvedUser();
        try {
            DB::transaction(fn () => Adoption::create(['application_id' => $application->id, 'cat_id' => $cat->id, 'adopter_id' => $second->id]));
            $this->fail('Adopsi kedua untuk kucing yang sama seharusnya ditolak.');
        } catch (UniqueConstraintViolationException) {
        }
        try {
            DB::transaction(fn () => Adoption::create(['application_id' => $application->id, 'cat_id' => $this->cat()->id, 'adopter_id' => $first->id]));
            $this->fail('Adopsi kedua untuk adopter yang sama seharusnya ditolak.');
        } catch (UniqueConstraintViolationException) {
        }

        $this->assertSame(1, Adoption::count());
    }

    public function test_second_adopter_cannot_confirm_already_adopted_cat(): void
    {
        $first = $this->approvedUser();
        $second = $this->approvedUser();
        $cat = $this->cat();
        $firstLock = $this->lock($first, $cat);

        Sanctum::actingAs($first);
        $this->confirm($firstLock, $first)->assertOk();

        // Lock basi adopter kedua (lolos sebelum confirm pertama selesai): server tetap memeriksa ulang kucing.
        $secondLock = $this->lock($second, $cat);
        Sanctum::actingAs($second);
        $this->confirm($secondLock, $second)->assertStatus(409)->assertJsonPath('code', 'CAT_NOT_AVAILABLE');

        $this->assertSame(1, Adoption::count());
    }

    public function test_owner_can_cancel_held_lock_and_cat_becomes_available(): void
    {
        $user = $this->approvedUser();
        $cat = $this->cat();
        $lock = $this->lock($user, $cat);
        Sanctum::actingAs($user);

        $this->postJson("/api/v1/adoption/pickups/{$lock->id}/cancel")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', AdoptionPickupLock::STATUS_RELEASED);
        // Idempoten: batal ulang tetap sukses.
        $this->postJson("/api/v1/adoption/pickups/{$lock->id}/cancel")->assertOk();

        $this->assertSame(AdoptionPickupLock::STATUS_RELEASED, $lock->fresh()->status);
        $this->getJson('/api/v1/adoption/cats')->assertOk()->assertJsonPath('data.0.id', $cat->id);

        $this->confirm($lock, $user)->assertStatus(409)->assertJsonPath('code', 'CONFLICT');
    }
}
