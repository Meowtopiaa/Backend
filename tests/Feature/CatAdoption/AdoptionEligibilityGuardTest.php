<?php

namespace Tests\Feature\CatAdoption;

use App\Models\User;
use App\Modules\CatAdoption\Models\AdoptionApplication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * EN-13: endpoint pengguna adopsi terbuka untuk semua user_type (keputusan tim 29 Nov, menggantikan ADP-01/IT-23),
 * email wajib terverifikasi.
 */
class AdoptionEligibilityGuardTest extends TestCase
{
    use RefreshDatabase;

    private function userOfType(string $type, bool $verified = true): User
    {
        $user = User::factory()->create(['email_verified_at' => $verified ? now() : null]);
        $user->user_type = $type; // tidak fillable
        $user->save();

        return $user;
    }

    public function test_every_verified_user_type_passes_guard(): void
    {
        foreach (['UMUM', 'MAHASISWA', 'DOSEN', 'STAF'] as $type) {
            Sanctum::actingAs($this->userOfType($type));

            $this->getJson('/api/v1/adoption/applications/mine')
                ->assertOk()
                ->assertJsonPath('success', true);
        }
    }

    public function test_lecturer_can_create_application_draft(): void
    {
        Sanctum::actingAs($this->userOfType('DOSEN'));

        $this->postJson('/api/v1/adoption/applications', [], ['Idempotency-Key' => 'dosen-1'])
            ->assertCreated()
            ->assertJsonPath('success', true);

        $this->assertSame(1, AdoptionApplication::count());
    }

    public function test_unverified_user_cannot_apply(): void
    {
        foreach (['UMUM', 'MAHASISWA', 'DOSEN', 'STAF'] as $i => $type) {
            Sanctum::actingAs($this->userOfType($type, verified: false));

            $this->postJson('/api/v1/adoption/applications', [], ['Idempotency-Key' => "unverified-$i"])
                ->assertForbidden()
                ->assertJsonPath('success', false)
                ->assertJsonPath('code', 'EMAIL_NOT_VERIFIED');
        }

        $this->assertSame(0, AdoptionApplication::count());
    }

    public function test_unverified_user_cannot_open_catalog(): void
    {
        Sanctum::actingAs($this->userOfType('STAF', verified: false));

        $this->getJson('/api/v1/adoption/cats')->assertForbidden()->assertJsonPath('code', 'EMAIL_NOT_VERIFIED');
    }
}
