<?php

namespace Tests\Feature\CatAdoption;

use App\Models\User;
use App\Modules\Cat\Models\Cat;
use App\Modules\CatAdoption\Models\Adoption;
use App\Modules\CatAdoption\Models\AdoptionApplication;
use App\Modules\CatAdoption\Models\AdoptionPickupLock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * EN-19 (ADP-07): uji bersamaan sungguhan. Beberapa proses PHP mengirim request pada saat yang sama
 * ke data yang sudah di-commit; hanya satu boleh menang per kucing dan per adopter.
 */
class PickupConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    private const WORKERS = 5;

    // Tanpa transaksi pembungkus: proses anak harus melihat data uji. Data dibersihkan di tearDown.
    protected array $connectionsToTransact = [];

    private array $userIds = [];
    private array $catIds = [];

    protected function tearDown(): void
    {
        DB::table('idempotency_keys')->whereIn('user_id', $this->userIds)->delete();
        DB::table('adoptions')->whereIn('cat_id', $this->catIds)->delete();
        DB::table('adoption_pickup_locks')->whereIn('cat_id', $this->catIds)->delete();
        DB::table('cat_status_logs')->whereIn('cat_id', $this->catIds)->delete();
        DB::table('adoption_applications')->whereIn('applicant_id', $this->userIds)->delete();
        DB::table('media_files')->whereIn('owner_id', $this->userIds)->delete();
        DB::table('personal_access_tokens')->whereIn('tokenable_id', $this->userIds)->delete();
        DB::table('cats')->whereIn('id', $this->catIds)->delete();
        DB::table('users')->whereIn('id', $this->userIds)->delete();

        parent::tearDown();
    }

    /** @return array{0: User, 1: string} user APPROVED dan token Sanctum asli */
    private function approvedUser(): array
    {
        $user = User::factory()->create();
        $this->userIds[] = $user->id;
        AdoptionApplication::create([
            'applicant_id' => $user->id,
            'status' => AdoptionApplication::STATUS_APPROVED,
            'reviewed_at' => now()->subDay(),
        ]);

        return [$user, $user->createToken('race')->plainTextToken];
    }

    private function cat(): Cat
    {
        $cat = Cat::create(['unique_code' => 'RACE-' . Str::upper(Str::random(6)), 'name' => 'Oyen']);
        $cat->forceFill(['adoption_status' => 'READY'])->save();
        $this->catIds[] = $cat->id;

        return $cat->fresh();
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

    /**
     * Jalankan request bersamaan; tiap item [uri, token, body]. Mengembalikan daftar status HTTP dan kode error.
     *
     * @return list<array{status: int, code: ?string}>
     */
    private function race(array $requests): array
    {
        $db = config('database.connections.' . config('database.default'));
        $env = [
            'APP_ENV' => 'testing',
            'CACHE_STORE' => 'array',
            'DB_CONNECTION' => config('database.default'),
            'DB_HOST' => $db['host'] ?? '',
            'DB_PORT' => (string) ($db['port'] ?? ''),
            'DB_DATABASE' => $db['database'],
            'DB_USERNAME' => $db['username'] ?? '',
            'DB_PASSWORD' => $db['password'] ?? '',
        ] + getenv();

        $workers = [];
        foreach ($requests as [$uri, $token, $body]) {
            $process = proc_open(
                [PHP_BINARY, '-d', 'error_reporting=' . (E_ALL & ~E_DEPRECATED), '-d', 'display_errors=stderr',
                    __DIR__ . '/pickup_race_worker.php', 'POST', $uri, $token, base64_encode(json_encode($body))],
                [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
                $pipes,
                base_path(),
                $env,
            );
            $this->assertIsResource($process);
            $workers[] = [$process, $pipes];
        }

        foreach ($workers as [, $pipes]) {
            // stderr hanya dibaca saat gagal: membacanya lebih awal menunggu EOF dan membuat worker terkunci menunggu "go".
            if (trim((string) fgets($pipes[1])) !== 'ready') {
                $this->fail('Worker gagal boot: ' . stream_get_contents($pipes[2]));
            }
        }
        foreach ($workers as [, $pipes]) {
            fwrite($pipes[0], "go\n");
            fclose($pipes[0]);
        }

        $results = [];
        foreach ($workers as [$process, $pipes]) {
            $out = stream_get_contents($pipes[1]);
            $err = stream_get_contents($pipes[2]);
            proc_close($process);
            $result = json_decode($out, true);
            $this->assertIsArray($result, "Worker gagal: {$out} {$err}");
            $results[] = $result;
        }

        return $results;
    }

    private function assertOneWinner(array $results, string $loserCode): void
    {
        $statuses = array_column($results, 'status');
        sort($statuses);
        $this->assertSame([200, ...array_fill(0, self::WORKERS - 1, 409)], $statuses, json_encode($results));

        $losers = array_filter($results, fn ($r) => $r['status'] === 409);
        $this->assertSame([$loserCode], array_values(array_unique(array_column($losers, 'code'))), json_encode($results));
    }

    public function test_many_adopters_racing_for_one_cat_only_one_holds_it(): void
    {
        $cat = $this->cat();
        $requests = [];
        for ($i = 0; $i < self::WORKERS; $i++) {
            [, $token] = $this->approvedUser();
            $requests[] = ['/api/v1/adoption/pickups/start', $token, ['cat_code' => $cat->unique_code]];
        }

        $this->assertOneWinner($this->race($requests), 'CAT_NOT_AVAILABLE');
        $this->assertSame(1, AdoptionPickupLock::where('cat_id', $cat->id)->where('status', 'HELD')->count());
    }

    public function test_one_adopter_racing_for_many_cats_only_holds_one(): void
    {
        [$user, $token] = $this->approvedUser();
        $requests = [];
        for ($i = 0; $i < self::WORKERS; $i++) {
            $requests[] = ['/api/v1/adoption/pickups/start', $token, ['cat_code' => $this->cat()->unique_code]];
        }

        $this->assertOneWinner($this->race($requests), 'CONFLICT');
        $this->assertSame(1, AdoptionPickupLock::where('adopter_id', $user->id)->where('status', 'HELD')->count());
    }

    public function test_parallel_confirms_of_one_lock_create_one_adoption(): void
    {
        [$user, $token] = $this->approvedUser();
        $cat = $this->cat();
        $lock = AdoptionPickupLock::create([
            'cat_id' => $cat->id,
            'adopter_id' => $user->id,
            'expires_at' => now()->addHours(48),
        ]);
        $requests = [];
        for ($i = 0; $i < self::WORKERS; $i++) {
            $requests[] = ['/api/v1/adoption/pickups/confirm', $token, [
                'pickup_lock_id' => $lock->id,
                'pickup_media_id' => $this->media($user),
                'responsibility_confirmed' => true,
            ]];
        }

        $this->assertOneWinner($this->race($requests), 'CONFLICT');
        $this->assertSame(1, Adoption::where('cat_id', $cat->id)->count());
        $this->assertSame('USED', $lock->fresh()->status);
        $this->assertSame('ADOPTED', $cat->fresh()->adoption_status);
        $this->assertSame(2, DB::table('cat_status_logs')->where('cat_id', $cat->id)->count());
    }
}
