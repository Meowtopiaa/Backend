<?php

namespace App\Modules\CatHunter\Tests\Feature;

use App\Models\User;
use App\Modules\Cat\Models\Cat;
use App\Modules\Cat\Models\Territory;
use App\Modules\CatHunter\Models\CatEncounter;
use App\Modules\CatHunter\Models\UserCatDex;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AdminCatHunterWebTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::firstOrCreate(['name' => 'game.config', 'guard_name' => 'web']);
    }

    private function makeUser(string $prefix = 'user', bool $withGameConfig = false): User
    {
        $user = User::create([
            'id' => (string) Str::ulid(),
            'name' => ucfirst($prefix) . ' Tester',
            'email' => $prefix . '-' . Str::lower(Str::random(5)) . '@meowtopia.test',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
        ]);

        if ($withGameConfig) {
            $user->givePermissionTo('game.config');
        }

        return $user;
    }

    private function makeCat(string $name = 'Oren TULT', bool $locked = false): Cat
    {
        $territory = Territory::firstOrCreate(
            ['code' => 'TULT'],
            ['id' => (string) Str::ulid(), 'name' => 'TULT']
        );

        return Cat::create([
            'id' => (string) Str::ulid(),
            'unique_code' => 'MEOW-' . strtoupper(Str::random(4)),
            'name' => $name,
            'is_name_locked' => $locked,
            'territory_id' => $territory->id,
            'health_status' => 'HEALTHY',
            'presence_status' => 'ON_CAMPUS',
            'adoption_status' => 'NOT_FOR_ADOPTION',
        ]);
    }

    public function test_guest_is_redirected_to_admin_login(): void
    {
        $this->get('/admin/cat-hunter')->assertRedirect('/admin/login');
    }

    public function test_user_without_game_config_permission_receives_403(): void
    {
        $user = $this->makeUser('regular', false);
        $cat = $this->makeCat('Mochi', true);

        $this->actingAs($user, 'web')
            ->get('/admin/cat-hunter')
            ->assertStatus(403);

        $this->actingAs($user, 'web')
            ->post('/admin/cat-hunter/cats/' . $cat->id . '/reset-name')
            ->assertStatus(403);
    }

    public function test_game_admin_can_view_all_tabs_with_data(): void
    {
        $admin = $this->makeUser('admin', true);
        $player = $this->makeUser('player', false);
        $cat = $this->makeCat('Si Belang', true);

        UserCatDex::create([
            'id' => (string) Str::ulid(),
            'user_id' => $player->id,
            'cat_id' => $cat->id,
            'encounter_count' => 6,
            'last_scanned_at' => now(),
            'is_favorite_avatar' => true,
        ]);

        CatEncounter::create([
            'id' => (string) Str::ulid(),
            'user_id' => $player->id,
            'cat_id' => $cat->id,
            'scanned_at' => now(),
        ]);

        $this->actingAs($admin, 'web')
            ->get('/admin/cat-hunter?tab=overview')
            ->assertStatus(200)
            ->assertSee('CatHunter — Meowtopia Game')
            ->assertSee('TULT & Asrama');

        $this->actingAs($admin, 'web')
            ->get('/admin/cat-hunter?tab=encounters')
            ->assertStatus(200)
            ->assertSee($player->name)
            ->assertSee($cat->unique_code);

        $this->actingAs($admin, 'web')
            ->get('/admin/cat-hunter?tab=dex')
            ->assertStatus(200)
            ->assertSee('Si Belang')
            ->assertSee('Sahabat Kucing Kampus');
    }

    public function test_game_admin_can_reset_permanent_cat_name(): void
    {
        $admin = $this->makeUser('admin', true);
        $cat = $this->makeCat('NamaSpam123', true);

        $this->actingAs($admin, 'web')
            ->post('/admin/cat-hunter/cats/' . $cat->id . '/reset-name')
            ->assertRedirect();

        $cat->refresh();
        $this->assertFalse((bool) $cat->is_name_locked);
        $this->assertSame($cat->unique_code, $cat->name);
    }
}
