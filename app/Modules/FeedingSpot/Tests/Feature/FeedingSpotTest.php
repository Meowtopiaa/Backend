<?php

namespace App\Modules\FeedingSpot\Tests\Feature;

use App\Models\User;
use App\Modules\FeedingSpot\Database\Seeders\FeedingSettingSeeder;
use App\Modules\FeedingSpot\Models\FeedingActivity;
use App\Modules\FeedingSpot\Models\FeedingEvidence;
use App\Modules\FeedingSpot\Models\FeedingRuleResult;
use App\Modules\FeedingSpot\Models\FeedingSetting;
use App\Modules\FeedingSpot\Models\FeedingSpot;
use App\Modules\FeedingSpot\Services\FeedingRuleEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FeedingSpotTest extends TestCase
{
    use RefreshDatabase;

    private User $student;
    private User $spotAdmin;
    private FeedingSpot $activeSpot;
    private FeedingSpot $inactiveSpot;

    protected function setUpTraits(): array
    {
        config([
            'permission.column_names.role_pivot_key' => 'role_id',
            'permission.column_names.permission_pivot_key' => 'permission_id',
        ]);

        return parent::setUpTraits();
    }

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['spot.manage', 'feeding.review'] as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'sanctum']);
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        $userRole = Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'user', 'guard_name' => 'sanctum']);

        $adminRoleWeb = Role::firstOrCreate(['name' => 'spot_admin', 'guard_name' => 'web']);
        $adminRoleSanctum = Role::firstOrCreate(['name' => 'spot_admin', 'guard_name' => 'sanctum']);
        $adminRoleWeb->syncPermissions(['spot.manage', 'feeding.review']);
        $adminRoleSanctum->syncPermissions(['spot.manage', 'feeding.review']);

        $this->seed(FeedingSettingSeeder::class);

        DB::table('point_rules')->updateOrInsert(
            ['rule_key' => 'feeding.verified'],
            [
                'id' => (string) Str::ulid(),
                'rule_key' => 'feeding.verified',
                'module' => 'FeedingSpot',
                'points' => 10,
                'daily_cap_count' => 3,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        $this->student = User::create([
            'id' => (string) Str::ulid(),
            'name' => 'Mahasiswa Uji',
            'email' => 'student@student.telkomuniversity.ac.id',
            'password' => Hash::make('password'),
            'user_type' => 'MAHASISWA',
            'is_active' => true,
        ]);
        $this->student->assignRole($userRole);

        $this->spotAdmin = User::create([
            'id' => (string) Str::ulid(),
            'name' => 'Spot Admin Acumalaka',
            'email' => 'spotadmin@telkomuniversity.ac.id',
            'password' => Hash::make('password'),
            'user_type' => 'STAF',
            'is_active' => true,
        ]);
        $this->spotAdmin->assignRole($adminRoleWeb);

        $this->activeSpot = FeedingSpot::create([
            'id' => (string) Str::ulid(),
            'code' => 'SPOT-TULT-01',
            'name' => 'Spot Pakan TULT Lobby',
            'description' => 'Titik makan resmi dekat lobby barat TULT',
            'latitude' => -6.9740000,
            'longitude' => 107.6300000,
            'qr_token' => 'TOKEN_SPOT_TULT_01_ACTIVE_123456',
            'status' => 'ACTIVE',
        ]);

        $this->inactiveSpot = FeedingSpot::create([
            'id' => (string) Str::ulid(),
            'code' => 'SPOT-OLD-99',
            'name' => 'Spot Lama Nonaktif',
            'description' => 'Titik makan nonaktif',
            'latitude' => -6.9750000,
            'longitude' => 107.6290000,
            'qr_token' => 'TOKEN_SPOT_OLD_99_INACTIVE_12345',
            'status' => 'INACTIVE',
        ]);
    }

    public function test_meow_5_default_settings_are_seeded_and_models_work(): void
    {
        $this->assertEquals(10.0, FeedingSetting::getFloat('base_points'));
        $this->assertEquals(5.0, FeedingSetting::getFloat('min_points'));
        $this->assertEquals(20.0, FeedingSetting::getFloat('max_points'));
        $this->assertEquals(15.0, FeedingSetting::getFloat('exif_time_tolerance_minutes'));
        $this->assertEquals(3.0, FeedingSetting::getFloat('target_daily_feedings'));
        $this->assertCount(1, FeedingSpot::active()->get());
    }

    public function test_meow_6_public_spots_list_and_detail_expose_active_spots_with_last_fed_at(): void
    {
        $finalizedAt = now()->subHour();

        FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'user_id' => $this->student->id,
            'spot_id' => $this->activeSpot->id,
            'status' => 'VERIFIED',
            'reward_status' => 'CREDITED',
            'potential_points' => 10,
            'food_type' => 'dry_food',
            'food_amount' => '1 mangkuk',
            'scanned_at' => $finalizedAt->copy()->subMinutes(5),
            'finalized_at' => $finalizedAt,
        ]);

        $listResp = $this->getJson('/api/v1/feeding/spots');
        $listResp->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->activeSpot->id)
            ->assertJsonMissingPath('data.0.qr_token')
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'code', 'name', 'latitude', 'longitude', 'status', 'last_fed_at', 'aggregate'],
                ],
            ]);

        $this->assertNotNull($listResp->json('data.0.last_fed_at'));

        $detailResp = $this->getJson("/api/v1/feeding/spots/{$this->activeSpot->id}");
        $detailResp->assertStatus(200)
            ->assertJsonPath('data.id', $this->activeSpot->id)
            ->assertJsonCount(1, 'data.recent_activities')
            ->assertJsonStructure(['data' => ['id', 'code', 'name', 'last_fed_at', 'aggregate', 'recent_activities']]);

        // Spot INACTIVE tidak tampil di publik (AFS-01)
        $inactiveResp = $this->getJson("/api/v1/feeding/spots/{$this->inactiveSpot->id}");
        $inactiveResp->assertStatus(404)
            ->assertJsonPath('code', 'SPOT_NOT_FOUND');
    }

    public function test_meow_7_admin_spot_crud_and_qr_regeneration_permissions_and_validation(): void
    {
        // 1. Akses ditolak untuk mahasiswa biasa tanpa permission spot.manage (403)
        $forbiddenResp = $this->actingAs($this->student, 'sanctum')
            ->postJson('/api/v1/admin/feeding/spots', [
                'code' => 'SPOT-GKU-02',
                'name' => 'Spot GKU Baru',
                'latitude' => -6.973,
                'longitude' => 107.631,
            ]);
        $forbiddenResp->assertStatus(403);

        // 2. Validasi gagal ketika field wajib kosong (422)
        $invalidResp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->postJson('/api/v1/admin/feeding/spots', [
                'code' => '',
            ]);
        $invalidResp->assertStatus(422);

        // 3. Sukses membuat spot baru (201)
        $createResp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->postJson('/api/v1/admin/feeding/spots', [
                'code' => 'spot-gku-02',
                'name' => 'Spot GKU Baru',
                'latitude' => -6.973,
                'longitude' => 107.631,
            ]);
        $createResp->assertStatus(201)
            ->assertJsonPath('data.code', 'SPOT-GKU-02');

        $spotId = $createResp->json('data.id');
        $oldToken = $createResp->json('data.qr_token');

        // 4. Sukses update data & status spot; QR bersifat statis (tidak berubah dan endpoint regenerate dihapus)
        $patchResp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->patchJson("/api/v1/admin/feeding/spots/{$spotId}", [
                'name' => 'Spot GKU Baru Updated',
                'status' => 'MAINTENANCE',
            ]);
        $patchResp->assertStatus(200)
            ->assertJsonPath('data.name', 'Spot GKU Baru Updated')
            ->assertJsonPath('data.status', 'MAINTENANCE')
            ->assertJsonPath('data.qr_token', $oldToken);

        $qrResp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->postJson("/api/v1/admin/feeding/spots/{$spotId}/qr");
        $this->assertContains($qrResp->getStatusCode(), [404, 405]);
    }

    public function test_meow_8_start_session_validates_idempotency_qr_type_and_cooldown(): void
    {
        // 1. Akses tanpa autentikasi ditolak (401)
        $unauthResp = $this->postJson('/api/v1/feeding/activities', [
            'qr_token' => "MTP1.S.{$this->activeSpot->qr_token}",
        ]);
        $unauthResp->assertStatus(401);

        // 2. Tanpa Idempotency-Key ditolak (400 VALIDATION_ERROR)
        $noIdemResp = $this->actingAs($this->student, 'sanctum')
            ->postJson('/api/v1/feeding/activities', [
                'qr_token' => "MTP1.S.{$this->activeSpot->qr_token}",
            ]);
        $noIdemResp->assertStatus(400);

        // 3. IT-03: Scan QR kalung kucing di modul Feeding Spot ditolak dengan 422 QR_WRONG_TYPE
        $catQrResp = $this->actingAs($this->student, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-qr-cat-01')
            ->postJson('/api/v1/feeding/activities', [
                'qr_token' => 'MTP1.C.RANDOM_CAT_TOKEN_123',
            ]);
        $catQrResp->assertStatus(422)
            ->assertJsonPath('code', 'QR_WRONG_TYPE');

        // 4. Sukses membuka sesi DRAFT dengan QR Spot resmi (201)
        $openResp = $this->actingAs($this->student, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-open-01')
            ->postJson('/api/v1/feeding/activities', [
                'qr_token' => "MTP1.S.{$this->activeSpot->qr_token}",
            ]);
        $openResp->assertStatus(201)
            ->assertJsonPath('data.status', 'DRAFT')
            ->assertJsonPath('data.spot.id', $this->activeSpot->id)
            ->assertJsonStructure([
                'data' => ['activity_id', 'feeding_record_ref', 'status', 'spot', 'scanned_at', 'intent_deadline_at', 'finalize_deadline_at'],
            ]);

        // 5. Cooldown 6 jam ditiadakan: pengguna dapat langsung membuka sesi baru di spot yang sama
        FeedingActivity::where('id', $openResp->json('data.activity_id'))
            ->update(['status' => 'VERIFIED', 'finalized_at' => now()]);

        $secondOpenResp = $this->actingAs($this->student, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-open-second-02')
            ->postJson('/api/v1/feeding/activities', [
                'qr_token' => "MTP1.S.{$this->activeSpot->qr_token}",
            ]);
        $secondOpenResp->assertStatus(201)
            ->assertJsonPath('data.status', 'DRAFT');
    }

    public function test_meow_9_confirm_intent_checks_ownership_and_15_minute_window(): void
    {
        $otherStudent = User::create([
            'id' => (string) Str::ulid(),
            'name' => 'Mahasiswa Lain',
            'email' => 'other@student.telkomuniversity.ac.id',
            'password' => Hash::make('password'),
            'user_type' => 'MAHASISWA',
            'is_active' => true,
        ]);

        // 1. Sesi yang sudah lewat > 15 menit sejak scan ditolak dengan 422 SESSION_EXPIRED
        $expiredActivity = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'user_id' => $this->student->id,
            'spot_id' => $this->activeSpot->id,
            'status' => 'DRAFT',
            'reward_status' => 'PENDING',
            'potential_points' => 10,
            'scanned_at' => now()->subMinutes(16),
            'intent_deadline_at' => now()->subMinute(),
            'finalize_deadline_at' => now()->addMinutes(44),
        ]);

        $expiredResp = $this->actingAs($this->student, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-intent-expired-01')
            ->postJson("/api/v1/feeding/activities/{$expiredActivity->id}/intent");
        $expiredResp->assertStatus(422)
            ->assertJsonPath('code', 'SESSION_EXPIRED');

        $this->assertEquals('EXPIRED', $expiredActivity->fresh()->status);

        // 2. Sesi aktif: pengguna lain ditolak (403 FORBIDDEN), pemilik sesi berhasil (200 OK)
        $activeSession = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'user_id' => $this->student->id,
            'spot_id' => $this->activeSpot->id,
            'status' => 'DRAFT',
            'reward_status' => 'PENDING',
            'potential_points' => 10,
            'scanned_at' => now(),
            'intent_deadline_at' => now()->addMinutes(15),
            'finalize_deadline_at' => now()->addMinutes(60),
        ]);

        $forbiddenResp = $this->actingAs($otherStudent, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-intent-forbidden-01')
            ->postJson("/api/v1/feeding/activities/{$activeSession->id}/intent");
        $forbiddenResp->assertStatus(403)
            ->assertJsonPath('code', 'FORBIDDEN');

        $okResp = $this->actingAs($this->student, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-intent-ok-01')
            ->postJson("/api/v1/feeding/activities/{$activeSession->id}/intent");
        $okResp->assertStatus(200)
            ->assertJsonPath('data.activity_id', $activeSession->id)
            ->assertJsonStructure(['data' => ['activity_id', 'status', 'intent_confirmed_at', 'finalize_deadline_at']]);

        $this->assertNotNull($activeSession->fresh()->intent_at);
    }

    private function createMediaRecord(User $owner, string $sha256): string
    {
        $mediaId = (string) Str::ulid();
        DB::table('media_files')->insert([
            'id' => $mediaId,
            'owner_id' => $owner->id,
            'purpose' => 'feeding_proof',
            'disk' => 'local',
            'path' => "media/feeding_proof/{$mediaId}.jpg",
            'mime' => 'image/jpeg',
            'size_bytes' => 120000,
            'sha256' => $sha256,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $mediaId;
    }

    public function test_meow_10_feeding_rule_engine_evaluates_r1_r2_r4_r5_r6_r8_without_gps(): void
    {
        $engine = app(FeedingRuleEngine::class);

        // 1. Wajib validasi manusia (tanpa auto-ACC): pengajuan normal masuk UNDER_REVIEW tanpa flag merah
        $normalActivity = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'user_id' => $this->student->id,
            'spot_id' => $this->activeSpot->id,
            'status' => 'DRAFT',
            'scanned_at' => now()->subMinutes(5),
        ]);
        $media1 = $this->createMediaRecord($this->student, hash('sha256', 'photo-unique-1'));

        $eval1 = $engine->evaluateAndRecord($normalActivity, [$media1]);
        $this->assertEquals('UNDER_REVIEW', $eval1['status']);
        $this->assertEmpty($eval1['flags']);
        $this->assertFalse(FeedingRuleEngine::hasSuspiciousFlags($eval1['flags']));

        // Pastikan hanya aturan non-GPS yang dievaluasi (tanpa R3/R9 GPS dan tanpa R5 Cooldown)
        $rulesRecorded = FeedingRuleResult::where('activity_id', $normalActivity->id)->pluck('rule')->toArray();
        $this->assertEquals([
            'R1_QR_VALID',
            'R2_SESSION_TIMELY',
            'R4_PHOTO_UNIQUE',
            'R7_PHOTO_SIMILAR',
            'R8_EXIF_TIME_MATCH',
            'R8_RATE_LIMIT_OK',
        ], $rulesRecorded);

        // 2. Pengajuan ulang tanpa cooldown tetap masuk UNDER_REVIEW tanpa flag merah
        $secondActivity = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'user_id' => $this->student->id,
            'spot_id' => $this->activeSpot->id,
            'status' => 'DRAFT',
            'scanned_at' => now()->subMinutes(3),
        ]);
        $media2 = $this->createMediaRecord($this->student, hash('sha256', 'photo-unique-2'));
        FeedingEvidence::create([
            'activity_id' => $secondActivity->id,
            'media_id' => $media2,
            'captured_at' => now(),
            'sort_order' => 0,
        ]);

        $eval2 = $engine->evaluateAndRecord($secondActivity, [$media2]);
        $this->assertEquals('UNDER_REVIEW', $eval2['status']);
        $this->assertEmpty($eval2['flags']);

        // 3. Foto duplikat (SHA-256 sama dengan foto yang sudah dipakai) terkena flag merah PHOTO_REUSED -> UNDER_REVIEW
        $duplicatePhotoActivity = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'user_id' => $this->student->id,
            'spot_id' => $this->activeSpot->id,
            'status' => 'DRAFT',
            'scanned_at' => now()->subMinutes(2),
        ]);
        $reusedMedia = $this->createMediaRecord($this->student, hash('sha256', 'photo-unique-2'));

        $eval3 = $engine->evaluateAndRecord($duplicatePhotoActivity, [$reusedMedia]);
        $this->assertEquals('UNDER_REVIEW', $eval3['status']);
        $this->assertContains('PHOTO_REUSED', $eval3['flags']);
        $this->assertTrue(FeedingRuleEngine::hasSuspiciousFlags($eval3['flags']));
    }

    public function test_meow_11_finalize_session_point_service_integration_and_optional_sighting(): void
    {
        DB::table('point_rules')->updateOrInsert(
            ['rule_key' => 'feeding.verified'],
            [
                'id' => (string) Str::ulid(),
                'rule_key' => 'feeding.verified',
                'module' => 'FeedingSpot',
                'points' => 10,
                'daily_cap_count' => 3,
                'daily_cap_points' => 60,
                'description' => 'Aktivitas pemberian pakan terverifikasi',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        DB::table('point_balances')->insert([
            'user_id' => $this->student->id,
            'total_points' => 0,
            'updated_at' => now(),
        ]);

        $catId = (string) Str::ulid();
        DB::table('cats')->insert([
            'id' => $catId,
            'unique_code' => 'CAT001',
            'name' => 'Oyen TULT',
            'gender' => 'MALE',
            'presence_status' => 'ON_CAMPUS',
            'health_status' => 'HEALTHY',
            'adoption_status' => 'UNREVIEWED',
            'verification_status' => 'VERIFIED',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $otherStudent = User::create([
            'id' => (string) Str::ulid(),
            'name' => 'Mahasiswa Lain',
            'email' => 'other11@student.telkomuniversity.ac.id',
            'password' => Hash::make('password'),
            'user_type' => 'MAHASISWA',
            'is_active' => true,
        ]);

        // Buat 2 riwayat VERIFIED agar mahasiswa lolos aturan R6 (NEW_USER_SAMPLE)
        for ($i = 1; $i <= 2; $i++) {
            FeedingActivity::create([
                'id' => (string) Str::ulid(),
                'user_id' => $this->student->id,
                'spot_id' => $this->inactiveSpot->id,
                'status' => 'VERIFIED',
                'reward_status' => 'CREDITED',
                'potential_points' => 10,
                'scanned_at' => now()->subDays($i + 1),
                'finalized_at' => now()->subDays($i + 1),
            ]);
        }

        $activity = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'user_id' => $this->student->id,
            'spot_id' => $this->activeSpot->id,
            'status' => 'DRAFT',
            'reward_status' => 'PENDING',
            'potential_points' => 10,
            'scanned_at' => now()->subMinutes(4),
            'intent_at' => now()->subMinutes(3),
            'intent_deadline_at' => now()->addMinutes(11),
            'finalize_deadline_at' => now()->addMinutes(56),
        ]);

        $mediaId = $this->createMediaRecord($this->student, hash('sha256', 'finalize-photo-11'));

        // 1. Akses ditolak untuk pengguna lain (403 FORBIDDEN)
        $forbiddenResp = $this->actingAs($otherStudent, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-fin-forbidden-11')
            ->postJson("/api/v1/feeding/activities/{$activity->id}/finalize", [
                'media_ids' => [$mediaId],
            ]);
        $forbiddenResp->assertStatus(403);

        // 2. Validasi gagal ketika media_ids kosong (422)
        $invalidResp = $this->actingAs($this->student, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-fin-invalid-11')
            ->postJson("/api/v1/feeding/activities/{$activity->id}/finalize", [
                'media_ids' => [],
            ]);
        $invalidResp->assertStatus(422);

        // 3. Sukses finalisasi: masuk UNDER_REVIEW (wajib validasi manusia, tanpa auto-ACC), cat_sightings tercatat (AFS-10)
        $okResp = $this->actingAs($this->student, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-fin-ok-11')
            ->postJson("/api/v1/feeding/activities/{$activity->id}/finalize", [
                'media_ids' => [$mediaId],
                'food_type' => 'wet_food',
                'food_amount' => '1 mangkuk',
                'cat_code' => 'CAT001',
                'notes' => 'Oyen makan dengan lahap',
            ]);

        $okResp->assertStatus(200)
            ->assertJsonPath('data.status', 'UNDER_REVIEW')
            ->assertJsonPath('data.reward_status', 'PENDING')
            ->assertJsonPath('data.points_awarded', 0);

        // Reviewer menyetujui (VERIFIED) -> poin dinamis 5-20 dikreditkan via PointService
        $reviewResp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->postJson("/api/v1/admin/feeding/activities/{$activity->id}/review", [
                'decision' => 'VERIFIED',
                'reason' => 'Foto valid dan mangkuk pakan terisi',
            ]);
        $reviewResp->assertStatus(200)
            ->assertJsonPath('data.status', 'VERIFIED')
            ->assertJsonPath('data.reward_status', 'CREDITED');
        $creditedPoints = (int) $reviewResp->json('data.points_awarded');
        $this->assertGreaterThanOrEqual(5, $creditedPoints);
        $this->assertLessThanOrEqual(20, $creditedPoints);

        // 4. IT-05: Idempotent replay dengan Idempotency-Key yang sama tidak menduplikasi poin
        $replayResp = $this->actingAs($this->student, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-fin-ok-11')
            ->postJson("/api/v1/feeding/activities/{$activity->id}/finalize", [
                'media_ids' => [$mediaId],
                'food_type' => 'wet_food',
                'food_amount' => '1 mangkuk',
                'cat_code' => 'CAT001',
                'notes' => 'Oyen makan dengan lahap',
            ]);
        $replayResp->assertStatus(200)
            ->assertJsonPath('data.activity_id', $activity->id);

        $txCount = DB::table('point_transactions')
            ->where('user_id', $this->student->id)
            ->where('source_ref_id', $activity->id)
            ->count();
        $this->assertEquals(1, $txCount);

        $balance = (int) DB::table('point_balances')->where('user_id', $this->student->id)->value('total_points');
        $this->assertEquals($creditedPoints, $balance);

        $sightingCount = DB::table('cat_sightings')
            ->where('cat_id', $catId)
            ->where('user_id', $this->student->id)
            ->where('source', 'feeding')
            ->count();
        $this->assertEquals(1, $sightingCount);
    }

    public function test_meow_12_review_queue_and_reviewer_decision_prevent_self_review_and_award_points(): void
    {
        DB::table('point_rules')->updateOrInsert(
            ['rule_key' => 'feeding.verified'],
            [
                'id' => (string) Str::ulid(),
                'rule_key' => 'feeding.verified',
                'module' => 'FeedingSpot',
                'points' => 10,
                'daily_cap_count' => 3,
                'daily_cap_points' => 60,
                'description' => 'Aktivitas pemberian pakan terverifikasi',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        DB::table('point_balances')->insert([
            'user_id' => $this->student->id,
            'total_points' => 0,
            'updated_at' => now(),
        ]);

        $adminOwnSubmission = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'user_id' => $this->spotAdmin->id,
            'spot_id' => $this->activeSpot->id,
            'status' => 'UNDER_REVIEW',
            'reward_status' => 'PENDING',
            'potential_points' => 10,
            'scanned_at' => now()->subMinutes(10),
            'finalized_at' => now()->subMinutes(5),
        ]);

        $studentSubmission = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'user_id' => $this->student->id,
            'spot_id' => $this->activeSpot->id,
            'status' => 'UNDER_REVIEW',
            'reward_status' => 'PENDING',
            'potential_points' => 10,
            'scanned_at' => now()->subMinutes(8),
            'finalized_at' => now()->subMinutes(3),
        ]);

        // 1. Mahasiswa biasa tanpa permission feeding.review ditolak (403)
        $forbiddenQueue = $this->actingAs($this->student, 'sanctum')
            ->getJson('/api/v1/admin/feeding/review-queue');
        $forbiddenQueue->assertStatus(403);

        // 2. Spot Admin bisa melihat antrean review (200)
        $queueResp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->getJson('/api/v1/admin/feeding/review-queue');
        $queueResp->assertStatus(200)
            ->assertJsonCount(2, 'data');

        // 3. AFS-07: Reviewer tidak boleh me-review pengajuannya sendiri (403 SELF_REVIEW_FORBIDDEN)
        $selfReviewResp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->postJson("/api/v1/admin/feeding/activities/{$adminOwnSubmission->id}/review", [
                'decision' => 'VERIFIED',
                'notes' => 'Approve punya sendiri',
            ]);
        $selfReviewResp->assertStatus(403)
            ->assertJsonPath('code', 'SELF_REVIEW_FORBIDDEN');

        // 4. Validasi gagal ketika decision tidak valid (422)
        $invalidResp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->postJson("/api/v1/admin/feeding/activities/{$studentSubmission->id}/review", [
                'decision' => 'INVALID_DECISION',
            ]);
        $invalidResp->assertStatus(422);

        // 5. Sukses menyetujui pengajuan mahasiswa: status VERIFIED & poin dinamis 5-20 CREDITED
        $approveResp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->postJson("/api/v1/admin/feeding/activities/{$studentSubmission->id}/review", [
                'decision' => 'VERIFIED',
                'notes' => 'Bukti foto mangkuk jelas dan sesuai spot',
            ]);
        $approveResp->assertStatus(200)
            ->assertJsonPath('data.status', 'VERIFIED')
            ->assertJsonPath('data.reward_status', 'CREDITED');
        $awarded = (int) $approveResp->json('data.points_awarded');
        $this->assertGreaterThanOrEqual(5, $awarded);
        $this->assertLessThanOrEqual(20, $awarded);
        $this->assertEquals(
            $awarded,
            (int) DB::table('point_balances')->where('user_id', $this->student->id)->value('total_points')
        );
    }

    public function test_meow_13_user_activity_history_and_public_heatmap_14_days(): void
    {
        // 1. Tanpa autentikasi ke /api/v1/feeding/activities/mine ditolak (401)
        $unauthResp = $this->getJson('/api/v1/feeding/activities/mine');
        $unauthResp->assertStatus(401);

        // Buat 1 aktivitas VERIFIED dan 1 aktivitas UNDER_REVIEW dalam jendela harian 24 jam (hari ini WIB)
        $todayBase = now()->timezone('Asia/Jakarta')->startOfDay()->addMinutes(30)->utc();
        FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'user_id' => $this->student->id,
            'spot_id' => $this->activeSpot->id,
            'status' => 'VERIFIED',
            'reward_status' => 'CREDITED',
            'potential_points' => 10,
            'reward_snapshot' => ['points_awarded' => 10, 'reward_capped' => false],
            'scanned_at' => $todayBase,
            'finalized_at' => $todayBase,
        ]);

        FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'user_id' => $this->student->id,
            'spot_id' => $this->activeSpot->id,
            'status' => 'UNDER_REVIEW',
            'reward_status' => 'PENDING',
            'potential_points' => 10,
            'scanned_at' => now()->subMinutes(10),
            'finalized_at' => now()->subMinutes(5),
        ]);

        // 2. Mahasiswa melihat riwayat miliknya dengan pemisahan status & reward_status (AFS-08)
        $mineResp = $this->actingAs($this->student, 'sanctum')
            ->getJson('/api/v1/feeding/activities/mine');
        $mineResp->assertStatus(200)
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'feeding_record_ref', 'spot_id', 'status', 'reward_status', 'points_awarded', 'appeal_status'],
                ],
            ]);

        // 3. Publik melihat heatmap harian 24 jam (reset 00:00 WIB) dengan verified_count, pending_count, & meta.zones (AFS-09)
        $heatmapResp = $this->getJson('/api/v1/feeding/heatmap');
        $heatmapResp->assertStatus(200)
            ->assertJsonPath('data.0.spot_id', $this->activeSpot->id)
            ->assertJsonPath('data.0.window_hours', 24)
            ->assertJsonPath('data.0.window_days', 1)
            ->assertJsonPath('data.0.reset_schedule', '00:00 WIB')
            ->assertJsonPath('data.0.verified_count', 1)
            ->assertJsonPath('data.0.pending_count', 1)
            ->assertJsonPath('meta.window_hours', 24)
            ->assertJsonPath('meta.reset_schedule', '00:00 WIB')
            ->assertJsonCount(1, 'meta.zones');
    }

    public function test_meow_14_dynamic_reward_formula_appendix_a1_and_point_reversal_without_negative_balance(): void
    {
        $rewardService = app(\App\Modules\FeedingSpot\Services\FeedingRewardService::class);

        // 1. Uji formula Lampiran A.1 untuk spot jarang diberi makan (Sp=1.0, St=1.0, Sq=1.0, D(1)=1.0)
        // P0=10 * (1 + 0.60*1 + 0.25*1 + 0.15*1) * 1.0 = 10 * 2.0 = 20 poin
        $activity = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'user_id' => $this->student->id,
            'spot_id' => $this->activeSpot->id,
            'status' => 'VERIFIED',
            'reward_status' => 'CREDITED',
            'potential_points' => 10,
            'reward_snapshot' => ['points_awarded' => 10],
            'flags' => [],
            'scanned_at' => now()->subMinutes(10),
            'finalized_at' => now(),
        ]);

        $m1 = $this->createMediaRecord($this->student, hash('sha256', 'm14-1'));
        $m2 = $this->createMediaRecord($this->student, hash('sha256', 'm14-2'));
        FeedingEvidence::create(['activity_id' => $activity->id, 'media_id' => $m1, 'captured_at' => now(), 'sort_order' => 0]);
        FeedingEvidence::create(['activity_id' => $activity->id, 'media_id' => $m2, 'captured_at' => now(), 'sort_order' => 1]);

        $snapshot = $rewardService->calculateRewardSnapshot($activity, now());
        $this->assertEquals(20, $snapshot['dynamic_points']);
        $this->assertFalse($snapshot['reward_capped']);
        $this->assertEquals(1.0, $snapshot['sp']);
        $this->assertEquals(1.0, $snapshot['st']);
        $this->assertEquals(1.0, $snapshot['sq']);
        $this->assertEquals(1.0, $snapshot['dn']);

        // 2. Uji reversal poin (AFS-12): saldo mahasiswa hanya 4 poin (lebih kecil dari 10 poin yang di-reverse),
        // saldo diklem ke 0 (tidak boleh negatif) dan reward_status menjadi REVERSED
        DB::table('point_balances')->insert([
            'user_id' => $this->student->id,
            'total_points' => 4,
            'updated_at' => now(),
        ]);

        $revResp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->postJson("/api/v1/admin/feeding/activities/{$activity->id}/review", [
                'decision' => 'REJECTED',
                'reason' => 'Foto terbukti hasil rekayasa saat audit',
            ]);

        $revResp->assertStatus(200)
            ->assertJsonPath('data.status', 'REJECTED')
            ->assertJsonPath('data.reward_status', 'REVERSED')
            ->assertJsonPath('data.new_balance', 0);

        $balanceAfter = (int) DB::table('point_balances')->where('user_id', $this->student->id)->value('total_points');
        $this->assertEquals(0, $balanceAfter);
    }

    public function test_meow_23_spot_cats_and_hub_action_provider(): void
    {
        $cat = \App\Modules\Cat\Models\Cat::create([
            'id' => (string) Str::ulid(),
            'unique_code' => 'CAT-M23',
            'name' => 'Oyen MEOW-23',
            'presence_status' => 'ON_CAMPUS',
            'health_status' => 'HEALTHY',
            'adoption_status' => 'UNREVIEWED',
            'verification_status' => 'VERIFIED',
        ]);

        $actionProvider = new \App\Modules\FeedingSpot\Services\FeedingActionProvider();

        // 1. Cat not yet linked to spot -> feeding.start is disabled
        $actionsBefore = $actionProvider->actionsFor($cat, $this->student);
        $this->assertCount(1, $actionsBefore);
        $this->assertFalse($actionsBefore[0]['enabled']);
        $this->assertStringContainsString('belum diasosiasikan', $actionsBefore[0]['reason']);

        // 2. Admin attaches cat to active spot
        $attachResp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->postJson("/api/v1/admin/feeding/spots/{$this->activeSpot->id}/cats", [
                'cat_ids' => [$cat->id],
            ]);
        $attachResp->assertStatus(200)
            ->assertJsonPath('data.attached_count', 1);

        // 3. Admin lists spot cats
        $listResp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->getJson("/api/v1/admin/feeding/spots/{$this->activeSpot->id}/cats");
        $listResp->assertStatus(200)
            ->assertJsonCount(1, 'data.cats');

        // 4. Cat is now linked -> feeding.start is enabled
        $actionsAfter = $actionProvider->actionsFor($cat, $this->student);
        $this->assertTrue($actionsAfter[0]['enabled']);
        $this->assertNull($actionsAfter[0]['reason']);
        $this->assertCount(1, $actionsAfter[0]['spots']);

        // 5. Hub cat actions endpoint /api/v1/cats/{id}/actions includes enabled feeding.start
        $catActionsResp = $this->actingAs($this->student, 'sanctum')
            ->getJson("/api/v1/cats/{$cat->id}/actions");
        $catActionsResp->assertStatus(200);
        $feedingItem = collect($catActionsResp->json('data'))->firstWhere('id', 'feeding.start');
        $this->assertNotNull($feedingItem);
        $this->assertTrue($feedingItem['enabled']);

        // 6. Admin detaches cat
        $detachResp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->deleteJson("/api/v1/admin/feeding/spots/{$this->activeSpot->id}/cats/{$cat->id}");
        $detachResp->assertStatus(200);

        // Verify detached
        $actionsDetached = $actionProvider->actionsFor($cat, $this->student);
        $this->assertFalse($actionsDetached[0]['enabled']);
    }

    public function test_meow_24_scheduled_jobs_expire_sessions_refresh_aggregates_and_retention(): void
    {
        // 1. Uji expire-sessions
        $draftNoIntentExpired = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'feeding_record_ref' => 'REF-EXP-01',
            'user_id' => $this->student->id,
            'spot_id' => $this->activeSpot->id,
            'location_lat' => (float) $this->activeSpot->latitude,
            'location_lng' => (float) $this->activeSpot->longitude,
            'status' => 'DRAFT',
            'scanned_at' => now()->subMinutes(16),
            'reward_status' => 'PENDING',
        ]);

        $draftWithIntentExpired = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'feeding_record_ref' => 'REF-EXP-02',
            'user_id' => $this->student->id,
            'spot_id' => $this->activeSpot->id,
            'location_lat' => (float) $this->activeSpot->latitude,
            'location_lng' => (float) $this->activeSpot->longitude,
            'status' => 'DRAFT',
            'scanned_at' => now()->subMinutes(70),
            'intent_at' => now()->subMinutes(65),
            'finalize_deadline_at' => now()->subMinutes(5),
            'reward_status' => 'PENDING',
        ]);

        $draftFresh = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'feeding_record_ref' => 'REF-EXP-03',
            'user_id' => $this->student->id,
            'spot_id' => $this->activeSpot->id,
            'location_lat' => (float) $this->activeSpot->latitude,
            'location_lng' => (float) $this->activeSpot->longitude,
            'status' => 'DRAFT',
            'scanned_at' => now()->subMinutes(5),
            'reward_status' => 'PENDING',
        ]);

        $this->artisan('feeding:expire-sessions')->assertSuccessful();

        $this->assertEquals('EXPIRED', $draftNoIntentExpired->fresh()->status);
        $this->assertEquals('NOT_ELIGIBLE', $draftNoIntentExpired->fresh()->reward_status);
        $this->assertEquals('EXPIRED', $draftWithIntentExpired->fresh()->status);
        $this->assertEquals('NOT_ELIGIBLE', $draftWithIntentExpired->fresh()->reward_status);
        $this->assertEquals('DRAFT', $draftFresh->fresh()->status);

        // 2. Uji refresh-aggregates (harian 24 jam mulai 00:00 WIB)
        $todayActTime = now()->timezone('Asia/Jakarta')->startOfDay()->addMinutes(20)->utc();
        FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'feeding_record_ref' => 'REF-AGG-01',
            'user_id' => $this->student->id,
            'spot_id' => $this->activeSpot->id,
            'location_lat' => (float) $this->activeSpot->latitude,
            'location_lng' => (float) $this->activeSpot->longitude,
            'status' => 'VERIFIED',
            'scanned_at' => $todayActTime,
            'finalized_at' => $todayActTime,
            'reward_status' => 'CREDITED',
        ]);

        $this->artisan('feeding:refresh-aggregates', ['--spot' => $this->activeSpot->id])->assertSuccessful();

        $agg = \App\Modules\FeedingSpot\Models\FeedingAggregate::where('spot_id', $this->activeSpot->id)->first();
        $this->assertNotNull($agg);
        $this->assertEquals(1, $agg->verified_count);
        $this->assertNotNull($agg->computed_at);

        // Pastikan endpoint public spot merender is_stale: false dan computed_at
        $spotResp = $this->getJson("/api/v1/feeding/spots/{$this->activeSpot->id}");
        $spotResp->assertStatus(200)
            ->assertJsonPath('data.aggregate.is_stale', false);
        $this->assertNotNull($spotResp->json('data.aggregate.computed_at'));

        // 3. Uji cleanup-retention (180 hari VERIFIED, 30 hari REJECTED)
        $mOldVerified = $this->createMediaRecord($this->student, hash('sha256', 'old-ver'));
        $mOldRejected = $this->createMediaRecord($this->student, hash('sha256', 'old-rej'));
        $mRecent = $this->createMediaRecord($this->student, hash('sha256', 'recent'));

        $actOldVerified = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'feeding_record_ref' => 'REF-RET-01',
            'user_id' => $this->student->id,
            'spot_id' => $this->activeSpot->id,
            'location_lat' => (float) $this->activeSpot->latitude,
            'location_lng' => (float) $this->activeSpot->longitude,
            'status' => 'VERIFIED',
            'scanned_at' => now()->subDays(190),
            'finalized_at' => now()->subDays(185),
            'reward_status' => 'CREDITED',
        ]);
        FeedingEvidence::create(['activity_id' => $actOldVerified->id, 'media_id' => $mOldVerified, 'captured_at' => now()->subDays(185)]);

        $actOldRejected = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'feeding_record_ref' => 'REF-RET-02',
            'user_id' => $this->student->id,
            'spot_id' => $this->activeSpot->id,
            'location_lat' => (float) $this->activeSpot->latitude,
            'location_lng' => (float) $this->activeSpot->longitude,
            'status' => 'REJECTED',
            'scanned_at' => now()->subDays(40),
            'finalized_at' => now()->subDays(35),
            'reward_status' => 'NOT_ELIGIBLE',
        ]);
        DB::table('feeding_activities')->where('id', $actOldRejected->id)->update([
            'updated_at' => now()->subDays(35),
        ]);
        FeedingEvidence::create(['activity_id' => $actOldRejected->id, 'media_id' => $mOldRejected, 'captured_at' => now()->subDays(35)]);

        $actRecent = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'feeding_record_ref' => 'REF-RET-03',
            'user_id' => $this->student->id,
            'spot_id' => $this->activeSpot->id,
            'location_lat' => (float) $this->activeSpot->latitude,
            'location_lng' => (float) $this->activeSpot->longitude,
            'status' => 'VERIFIED',
            'scanned_at' => now()->subDays(5),
            'finalized_at' => now()->subDays(5),
            'reward_status' => 'CREDITED',
        ]);
        FeedingEvidence::create(['activity_id' => $actRecent->id, 'media_id' => $mRecent, 'captured_at' => now()->subDays(5)]);

        $this->artisan('feeding:cleanup-retention')->assertSuccessful();

        $this->assertDatabaseMissing('feeding_evidence', ['media_id' => $mOldVerified]);
        $this->assertDatabaseMissing('feeding_evidence', ['media_id' => $mOldRejected]);
        $this->assertDatabaseHas('feeding_evidence', ['media_id' => $mRecent]);
    }

    public function test_meow_25_pending_review_indicator(): void
    {
        $newSpot = FeedingSpot::create([
            'id' => (string) Str::ulid(),
            'code' => 'SPOT-M25',
            'name' => 'Spot MEOW-25',
            'description' => 'Spot untuk uji pending review',
            'latitude' => -6.9745,
            'longitude' => 107.6305,
            'qr_token' => 'TOKEN_SPOT_M25',
            'status' => 'ACTIVE',
        ]);

        // 1. Awalnya belum ada catatan dan has_pending_review false
        $initialResp = $this->getJson("/api/v1/feeding/spots/{$newSpot->id}");
        $initialResp->assertStatus(200)
            ->assertJsonPath('data.last_fed_at', null)
            ->assertJsonPath('data.has_pending_review', false);

        // 2. Ada pengajuan berstatus UNDER_REVIEW
        $pendingAct = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'feeding_record_ref' => 'REF-M25-01',
            'user_id' => $this->student->id,
            'spot_id' => $newSpot->id,
            'location_lat' => (float) $newSpot->latitude,
            'location_lng' => (float) $newSpot->longitude,
            'status' => 'UNDER_REVIEW',
            'scanned_at' => now(),
            'finalized_at' => now(),
            'reward_status' => 'PENDING',
        ]);

        $pendingDetailResp = $this->getJson("/api/v1/feeding/spots/{$newSpot->id}");
        $pendingDetailResp->assertStatus(200)
            ->assertJsonPath('data.has_pending_review', true);

        $pendingListResp = $this->getJson("/api/v1/feeding/spots");
        $pendingListResp->assertStatus(200);
        $spotItem = collect($pendingListResp->json('data'))->firstWhere('id', $newSpot->id);
        $this->assertNotNull($spotItem);
        $this->assertTrue($spotItem['has_pending_review']);

        // 3. Setelah disetujui (VERIFIED), has_pending_review kembali false dan last_fed_at terisi
        $pendingAct->update(['status' => 'VERIFIED']);

        $verifiedResp = $this->getJson("/api/v1/feeding/spots/{$newSpot->id}");
        $verifiedResp->assertStatus(200)
            ->assertJsonPath('data.has_pending_review', false);
        $this->assertNotNull($verifiedResp->json('data.last_fed_at'));
    }

    public function test_meow_21_filament_resource_and_qr_sheet_view(): void
    {
        // 1. Admin dengan permission spot.manage dapat membuka lembar cetak QR
        $qrSheetResp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->get("/api/v1/admin/feeding/spots/{$this->activeSpot->id}/qr-sheet");

        $qrSheetResp->assertStatus(200)
            ->assertSee('Spot Pakan Kucing TULT Lobby')
            ->assertSee($this->activeSpot->code)
            ->assertSee('TITIK PAKAN RESMI KAMPUS')
            ->assertSee('PINDAI DI SINI')
            ->assertSee('<svg', false);

        // 2. Mahasiswa biasa ditolak (403)
        $unauthResp = $this->actingAs($this->student, 'sanctum')
            ->get("/api/v1/admin/feeding/spots/{$this->activeSpot->id}/qr-sheet");
        $unauthResp->assertStatus(403);

        // 3. Verifikasi skema Resource
        $schema = \App\Modules\FeedingSpot\Filament\Resources\FeedingSpotResource::getFormSchema();
        $this->assertArrayHasKey('code', $schema);
        $this->assertArrayHasKey('name', $schema);
        $this->assertArrayHasKey('status', $schema);

        $columns = \App\Modules\FeedingSpot\Filament\Resources\FeedingSpotResource::getTableColumns();
        $this->assertArrayHasKey('code', $columns);
        $this->assertArrayHasKey('name', $columns);
    }

    public function test_meow_22_filament_review_queue_resource_and_evidence_view(): void
    {
        $this->student->update([
            'phone' => '081234567890',
            'identity_number' => '1301234567',
        ]);

        DB::table('point_balances')->updateOrInsert(
            ['user_id' => $this->student->id],
            ['total_points' => 0, 'updated_at' => now()]
        );

        $mediaId = $this->createMediaRecord($this->student, hash('sha256', 'm22-photo'));
        $activity = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'feeding_record_ref' => 'REF-M22-REVIEW',
            'user_id' => $this->student->id,
            'spot_id' => $this->activeSpot->id,
            'location_lat' => (float) $this->activeSpot->latitude,
            'location_lng' => (float) $this->activeSpot->longitude,
            'status' => 'UNDER_REVIEW',
            'flags' => ['PHOTO_REUSED', 'TIME_MISMATCH', 'FIRST_TWO_SUBMISSIONS', 'RANDOM_SAMPLE'],
            'scanned_at' => now(),
            'finalized_at' => now(),
            'food_type' => 'wet_food',
            'food_amount' => '1 sachet',
            'potential_points' => 10,
            'reward_status' => 'PENDING',
        ]);

        $adminOwnActivity = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'feeding_record_ref' => 'REF-M22-ADMIN-SELF',
            'user_id' => $this->spotAdmin->id,
            'spot_id' => $this->activeSpot->id,
            'location_lat' => (float) $this->activeSpot->latitude,
            'location_lng' => (float) $this->activeSpot->longitude,
            'status' => 'UNDER_REVIEW',
            'flags' => ['RANDOM_SAMPLE'],
            'scanned_at' => now(),
            'finalized_at' => now(),
            'food_type' => 'dry_food',
            'food_amount' => '1 mangkuk',
            'potential_points' => 10,
            'reward_status' => 'PENDING',
        ]);

        $evidence = FeedingEvidence::create([
            'activity_id' => $activity->id,
            'media_id' => $mediaId,
            'captured_at' => now(),
            'sort_order' => 0,
        ]);

        FeedingRuleResult::create([
            'activity_id' => $activity->id,
            'rule' => 'R2_NEW_USER',
            'result' => 'REVIEW',
            'detail' => 'Dua pengajuan pertama relawan baru diarahkan ke verifikasi manual',
        ]);

        // 1. Reviewer dengan feeding.review dapat mengakses halaman inspeksi bukti foto,
        //    lengkap dengan flags, feeding_rule_results, dan signed URL 10 menit,
        //    serta TIDAK menampilkan nomor telepon / email / data pribadi pengguna.
        $this->assertTrue(\App\Modules\FeedingSpot\Filament\Resources\FeedingReviewQueueResource::canViewAny($this->spotAdmin));
        $this->assertFalse(\App\Modules\FeedingSpot\Filament\Resources\FeedingReviewQueueResource::canViewAny($this->student));

        $reviewPageResp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->get("/api/v1/admin/feeding/reviews/{$activity->id}");

        $reviewPageResp->assertStatus(200)
            ->assertSee('REF-M22-REVIEW')
            ->assertSee($this->student->name)
            ->assertSee('Foto Duplikat')
            ->assertSee('Waktu Foto Tidak Cocok')
            ->assertSee('Pengajuan Awal Relawan')
            ->assertSee('Pemeriksaan Berkala')
            ->assertSee('Pemeriksaan Relawan Baru')
            ->assertSee('Foto Bukti Pemberian Makan')
            ->assertDontSee('PHOTO_REUSED')
            ->assertDontSee('TIME_MISMATCH')
            ->assertDontSee('SHA-256')
            ->assertDontSee('EXIF')
            ->assertDontSee('081234567890')
            ->assertDontSee('1301234567')
            ->assertDontSee($this->student->email);

        // 2. Reviewer tanpa permission feeding.review mendapat 403
        $forbiddenResp = $this->actingAs($this->student, 'sanctum')
            ->get("/api/v1/admin/feeding/reviews/{$activity->id}");
        $forbiddenResp->assertStatus(403);

        // 3. Pengajuan milik reviewer sendiri disembunyikan dari antrean Filament
        //    dan ditolak 403 bila dipaksa dibuka atau direview.
        $query = \App\Modules\FeedingSpot\Filament\Resources\FeedingReviewQueueResource::getEloquentQuery($this->spotAdmin);
        $this->assertTrue((clone $query)->where('id', $activity->id)->exists());
        $this->assertFalse((clone $query)->where('id', $adminOwnActivity->id)->exists());
        $this->assertFalse(\App\Modules\FeedingSpot\Filament\Resources\FeedingReviewQueueResource::canView($adminOwnActivity, $this->spotAdmin));

        $badge = \App\Modules\FeedingSpot\Filament\Resources\FeedingReviewQueueResource::getNavigationBadge($this->spotAdmin);
        $this->assertEquals('1', $badge);

        $selfInspectResp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->get("/api/v1/admin/feeding/reviews/{$adminOwnActivity->id}");
        $selfInspectResp->assertStatus(403)
            ->assertJsonPath('code', 'SELF_REVIEW_FORBIDDEN');

        // 4. Foto bukti hanya bisa dibuka lewat URL bertanda tangan (berlaku 10 menit);
        //    URL langsung tanpa tanda tangan ditolak 403, dan lewat 10 menit ditolak 403.
        $signedUrl = $evidence->signed_url;
        $this->assertStringContainsString('signature=', $signedUrl);
        $this->assertStringContainsString('expires=', $signedUrl);

        $directUrlResp = $this->getJson("/api/v1/admin/feeding/evidence/{$mediaId}/file");
        $directUrlResp->assertStatus(403)
            ->assertJsonPath('code', 'INVALID_SIGNATURE');

        $validSignedResp = $this->get($signedUrl);
        $validSignedResp->assertStatus(200);

        $this->travel(11)->minutes();
        $expiredSignedResp = $this->getJson($signedUrl);
        $expiredSignedResp->assertStatus(403)
            ->assertJsonPath('code', 'INVALID_SIGNATURE');
        $this->travelBack();

        // 5. Keputusan VERIFIED/REJECTED lewat Resource memakai FeedingReviewService yang sama dengan MEOW-12,
        //    wajib menyertakan alasan, dan bila dikirim dua kali tidak memberi poin dua kali.
        $missingReasonResp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->postJson("/api/v1/admin/feeding/activities/{$activity->id}/review", [
                'decision' => 'VERIFIED',
                'reason' => '',
            ]);
        $missingReasonResp->assertStatus(422);

        $firstDecision = \App\Modules\FeedingSpot\Filament\Resources\FeedingReviewQueueResource::submitDecision(
            $activity->fresh(),
            $this->spotAdmin,
            'VERIFIED',
            'Foto bukti pakan sesuai dan mangkuk terisi penuh'
        );
        $this->assertEquals('VERIFIED', $firstDecision['status']);
        $this->assertEquals('CREDITED', $firstDecision['reward_status']);
        $this->assertFalse($firstDecision['is_replay']);

        $balanceAfterFirst = (int) DB::table('point_balances')->where('user_id', $this->student->id)->value('total_points');
        $txCountAfterFirst = DB::table('point_transactions')
            ->where('user_id', $this->student->id)
            ->where('source_ref_id', $activity->id)
            ->count();
        $reviewCountAfterFirst = DB::table('feeding_reviews')->where('activity_id', $activity->id)->count();
        $this->assertGreaterThan(0, $balanceAfterFirst);
        $this->assertEquals(1, $txCountAfterFirst);
        $this->assertEquals(1, $reviewCountAfterFirst);

        // Kirim keputusan yang sama untuk kedua kalinya -> tidak memberi poin dua kali
        $secondDecision = \App\Modules\FeedingSpot\Filament\Resources\FeedingReviewQueueResource::submitDecision(
            $activity->fresh(),
            $this->spotAdmin,
            'VERIFIED',
            'Foto bukti pakan sesuai dan mangkuk terisi penuh'
        );
        $this->assertEquals('VERIFIED', $secondDecision['status']);
        $this->assertTrue($secondDecision['is_replay']);

        $balanceAfterSecond = (int) DB::table('point_balances')->where('user_id', $this->student->id)->value('total_points');
        $txCountAfterSecond = DB::table('point_transactions')
            ->where('user_id', $this->student->id)
            ->where('source_ref_id', $activity->id)
            ->count();
        $reviewCountAfterSecond = DB::table('feeding_reviews')->where('activity_id', $activity->id)->count();
        $this->assertEquals($balanceAfterFirst, $balanceAfterSecond);
        $this->assertEquals(1, $txCountAfterSecond);
        $this->assertEquals(1, $reviewCountAfterSecond);
    }

    public function test_meow_19_it_06_reward_status_separation_and_daily_cap_and_idempotency(): void
    {
        // 1. Reward status terpisah dari activity status (IT-06)
        // Buat 3 aktivitas terverifikasi sebelumnya pada hari yang sama (WIB) untuk mencapai daily_reward_cap (3 kali)
        $todayStartWib = now()->timezone('Asia/Jakarta')->startOfDay();
        for ($i = 1; $i <= 3; $i++) {
            $prevActId = (string) Str::ulid();
            $prevTimestamp = $todayStartWib->copy()->addSeconds($i * 10);
            FeedingActivity::create([
                'id' => $prevActId,
                'feeding_record_ref' => "REF-CAP-PREV-{$i}",
                'user_id' => $this->student->id,
                'spot_id' => $this->activeSpot->id,
                'location_lat' => (float) $this->activeSpot->latitude,
                'location_lng' => (float) $this->activeSpot->longitude,
                'status' => 'VERIFIED',
                'reward_status' => 'CREDITED',
                'scanned_at' => $prevTimestamp,
                'finalized_at' => $prevTimestamp,
            ]);

            DB::table('point_transactions')->insert([
                'id' => (string) Str::ulid(),
                'user_id' => $this->student->id,
                'rule_key' => 'feeding.verified',
                'points' => 10,
                'status' => 'CREDITED',
                'source_module' => 'FeedingSpot',
                'source_type' => 'feeding_activity',
                'source_ref_id' => $prevActId,
                'idempotency_key' => "seed-tx-{$i}-" . (string) Str::ulid(),
                'created_at' => $prevTimestamp,
                'updated_at' => $prevTimestamp,
            ]);
        }

        $spot4 = FeedingSpot::create([
            'id' => (string) Str::ulid(),
            'code' => 'SPOT-CAP-04',
            'name' => 'Spot Uji Daily Cap 4',
            'description' => 'Spot terpisah agar tidak kena cooldown 6 jam',
            'latitude' => -6.9748,
            'longitude' => 107.6308,
            'qr_token' => 'TOKEN_SPOT_CAP_04',
            'status' => 'ACTIVE',
        ]);

        // Jalankan pengajuan ke-4 hari ini (melebihi daily cap)
        $m1 = $this->createMediaRecord($this->student, hash('sha256', 'm-cap-1'));
        $m2 = $this->createMediaRecord($this->student, hash('sha256', 'm-cap-2'));

        $sessionResp = $this->actingAs($this->student, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-cap-session-01')
            ->postJson('/api/v1/feeding/activities', [
                'qr_token' => $spot4->qr_token,
            ]);
        $sessionResp->assertStatus(201);
        $actId = $sessionResp->json('data.activity_id');

        $this->actingAs($this->student, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-cap-intent-01')
            ->postJson("/api/v1/feeding/activities/{$actId}/intent");

        $finalizeResp = $this->actingAs($this->student, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-cap-finalize-01')
            ->postJson("/api/v1/feeding/activities/{$actId}/finalize", [
                'media_ids' => [$m1, $m2],
                'food_type' => 'dry_food',
                'food_amount' => '1 mangkuk',
            ]);

        // Wajib validasi manusia: finalize masuk UNDER_REVIEW dulu (reward_capped sudah terdeteksi)
        $finalizeResp->assertStatus(200)
            ->assertJsonPath('data.status', 'UNDER_REVIEW')
            ->assertJsonPath('data.reward_capped', true)
            ->assertJsonPath('data.credited_points', 0);

        // Reviewer menyetujui (VERIFIED) -> status tetap terverifikasi, namun reward capped (NOT_ELIGIBLE, 0 poin)
        $approveCapResp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->postJson("/api/v1/admin/feeding/activities/{$actId}/review", [
                'decision' => 'VERIFIED',
                'reason' => 'Foto valid meskipun kuota harian pengguna sudah habis',
            ]);
        $approveCapResp->assertStatus(200)
            ->assertJsonPath('data.status', 'VERIFIED')
            ->assertJsonPath('data.reward_capped', true)
            ->assertJsonPath('data.credited_points', 0);

        $activity = FeedingActivity::find($actId);
        $this->assertEquals('VERIFIED', $activity->status);
        $this->assertEquals('NOT_ELIGIBLE', $activity->reward_status);
        $this->assertTrue($activity->reward_snapshot['reward_capped']);

        // 2. Idempotensi (IT-05): request ulang dengan header yang sama tidak menambah reward ganda
        $retryResp = $this->actingAs($this->student, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-cap-finalize-01')
            ->postJson("/api/v1/feeding/activities/{$actId}/finalize", [
                'media_ids' => [$m1, $m2],
                'food_type' => 'dry_food',
                'food_amount' => '1 mangkuk',
            ]);
        $retryResp->assertStatus(200)
            ->assertJsonPath('data.activity_id', $actId)
            ->assertJsonPath('data.credited_points', 0);
    }

    public function test_meow_19_it_11_cross_user_access_control_and_media_ownership(): void
    {
        $otherStudent = User::create([
            'id' => (string) Str::ulid(),
            'name' => 'Other Student',
            'email' => 'other@student.telkomuniversity.ac.id',
            'password' => Hash::make('password123'),
            'user_type' => 'MAHASISWA',
            'is_active' => true,
        ]);
        $otherStudent->assignRole('user');

        // Sesi milik student A
        $sessionResp = $this->actingAs($this->student, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-cross-01')
            ->postJson('/api/v1/feeding/activities', [
                'qr_token' => $this->activeSpot->qr_token,
            ]);
        $sessionResp->assertStatus(201);
        $actId = $sessionResp->json('data.activity_id');

        // Student B mencoba konfirmasi intent sesi student A -> Ditolak (403 FORBIDDEN)
        $intentForbidden = $this->actingAs($otherStudent, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-cross-intent')
            ->postJson("/api/v1/feeding/activities/{$actId}/intent");
        $intentForbidden->assertStatus(403)
            ->assertJsonPath('code', 'FORBIDDEN');

        // Student B mencoba finalisasi sesi student A -> Ditolak (403 FORBIDDEN)
        $finalizeForbidden = $this->actingAs($otherStudent, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-cross-finalize')
            ->postJson("/api/v1/feeding/activities/{$actId}/finalize", [
                'media_ids' => ['01INVALIDMEDIA000000000000'],
            ]);
        $finalizeForbidden->assertStatus(403)
            ->assertJsonPath('code', 'FORBIDDEN');

        // Kepemilikan media: Student A membuat media, Student B membuka sesinya sendiri tapi melampirkan media milik Student A
        $mediaOfStudentA = $this->createMediaRecord($this->student, hash('sha256', 'media-of-a'));

        $otherSessionResp = $this->actingAs($otherStudent, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-other-sess-01')
            ->postJson('/api/v1/feeding/activities', [
                'qr_token' => $this->activeSpot->qr_token,
            ]);
        $otherActId = $otherSessionResp->json('data.activity_id');

        $this->actingAs($otherStudent, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-other-intent-01')
            ->postJson("/api/v1/feeding/activities/{$otherActId}/intent");

        $mediaTheftResp = $this->actingAs($otherStudent, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-other-theft-01')
            ->postJson("/api/v1/feeding/activities/{$otherActId}/finalize", [
                'media_ids' => [$mediaOfStudentA],
                'food_type' => 'dry_food',
            ]);

        $mediaTheftResp->assertStatus(403)
            ->assertJsonPath('code', 'FORBIDDEN')
            ->assertJsonPath('message', 'Bukti foto harus diunggah oleh Anda sendiri.');
    }

    public function test_meow_19_it_17_public_endpoints_privacy_and_no_user_gps(): void
    {
        // Buat aktivitas terverifikasi
        $act = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'feeding_record_ref' => 'REF-PRIVACY-01',
            'user_id' => $this->student->id,
            'spot_id' => $this->activeSpot->id,
            'location_lat' => (float) $this->activeSpot->latitude,
            'location_lng' => (float) $this->activeSpot->longitude,
            'status' => 'VERIFIED',
            'reward_status' => 'CREDITED',
            'food_type' => 'dry_food',
            'food_amount' => '1 mangkuk',
            'scanned_at' => now(),
            'finalized_at' => now(),
        ]);

        // 1. Endpoint publik spots
        $spotsResp = $this->getJson('/api/v1/feeding/spots');
        $spotsResp->assertStatus(200);

        $spotsContent = $spotsResp->getContent();
        $this->assertStringNotContainsString($this->student->email, $spotsContent);
        $this->assertStringNotContainsString('phone', $spotsContent);
        $this->assertStringNotContainsString('user_lat', $spotsContent);
        $this->assertStringNotContainsString('user_lng', $spotsContent);

        // 2. Endpoint detail spot
        $detailResp = $this->getJson("/api/v1/feeding/spots/{$this->activeSpot->id}");
        $detailResp->assertStatus(200);

        $detailContent = $detailResp->getContent();
        $this->assertStringNotContainsString($this->student->email, $detailContent);
        $this->assertStringNotContainsString('identity_number', $detailContent);
        $this->assertStringNotContainsString('phone', $detailContent);

        // 3. Endpoint heatmap: hanya memuat koordinat titik spot resmi, tidak ada data feeder
        $heatmapResp = $this->getJson('/api/v1/feeding/heatmap');
        $heatmapResp->assertStatus(200);
        $heatmapContent = $heatmapResp->getContent();
        $this->assertStringNotContainsString($this->student->name, $heatmapContent);
        $this->assertStringNotContainsString($this->student->email, $heatmapContent);
    }

    public function test_complete_admin_spot_crud_list_detail_validation_audit_log_and_deactivate_without_delete(): void
    {
        // 1. Pengguna tanpa permission spot.manage mendapat 403 pada semua endpoint admin spot
        $this->actingAs($this->student, 'sanctum')
            ->getJson('/api/v1/admin/feeding/spots')
            ->assertStatus(403);

        $this->actingAs($this->student, 'sanctum')
            ->getJson("/api/v1/admin/feeding/spots/{$this->activeSpot->id}")
            ->assertStatus(403);

        $this->actingAs($this->student, 'sanctum')
            ->postJson('/api/v1/admin/feeding/spots', [
                'code' => 'SPOT-FORBID-01',
                'name' => 'Spot Terlarang',
                'latitude' => -6.974,
                'longitude' => 107.630,
            ])
            ->assertStatus(403);

        $this->actingAs($this->student, 'sanctum')
            ->patchJson("/api/v1/admin/feeding/spots/{$this->activeSpot->id}", [
                'status' => 'INACTIVE',
            ])
            ->assertStatus(403);

        // 2. GET /api/v1/admin/feeding/spots memuat spot INACTIVE, sedangkan GET /api/v1/feeding/spots publik tidak
        $adminListResp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->getJson('/api/v1/admin/feeding/spots?per_page=10');

        $adminListResp->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    '*' => ['id', 'code', 'name', 'latitude', 'longitude', 'status', 'status_reason', 'qr_token', 'qr_payload'],
                ],
                'meta' => ['current_page', 'per_page', 'total', 'last_page', 'has_more'],
            ]);

        $adminSpotStatuses = collect($adminListResp->json('data'))->pluck('status')->all();
        $this->assertContains('INACTIVE', $adminSpotStatuses);
        $this->assertContains('ACTIVE', $adminSpotStatuses);

        // Filter status=INACTIVE dan pencarian nama pada daftar admin
        $filteredAdminList = $this->actingAs($this->spotAdmin, 'sanctum')
            ->getJson('/api/v1/admin/feeding/spots?status=INACTIVE&search=Nonaktif');
        $filteredAdminList->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->inactiveSpot->id);

        // Publik GET /api/v1/feeding/spots tidak memuat INACTIVE
        $publicListResp = $this->getJson('/api/v1/feeding/spots');
        $publicListResp->assertStatus(200);
        $publicIds = collect($publicListResp->json('data'))->pluck('id')->all();
        $this->assertContains($this->activeSpot->id, $publicIds);
        $this->assertNotContains($this->inactiveSpot->id, $publicIds);

        // 3. Validasi koordinat di luar rentang (-90..90, -180..180) menghasilkan 422
        $this->actingAs($this->spotAdmin, 'sanctum')
            ->postJson('/api/v1/admin/feeding/spots', [
                'code' => 'SPOT-INVALID-LAT',
                'name' => 'Spot Koordinat Salah',
                'latitude' => -95.5,
                'longitude' => 107.630,
            ])
            ->assertStatus(422);

        $this->actingAs($this->spotAdmin, 'sanctum')
            ->postJson('/api/v1/admin/feeding/spots', [
                'code' => 'SPOT-INVALID-LNG',
                'name' => 'Spot Koordinat Salah Lng',
                'latitude' => -6.974,
                'longitude' => 185.0,
            ])
            ->assertStatus(422);

        $this->actingAs($this->spotAdmin, 'sanctum')
            ->patchJson("/api/v1/admin/feeding/spots/{$this->activeSpot->id}", [
                'latitude' => 91.0,
                'longitude' => -181.0,
            ])
            ->assertStatus(422);

        // 4. Validasi status_reason wajib bila status TEMPORARILY_UNAVAILABLE (422 jika kosong)
        $this->actingAs($this->spotAdmin, 'sanctum')
            ->patchJson("/api/v1/admin/feeding/spots/{$this->activeSpot->id}", [
                'status' => 'TEMPORARILY_UNAVAILABLE',
                'status_reason' => '',
            ])
            ->assertStatus(422);

        // Sukses PATCH ke TEMPORARILY_UNAVAILABLE dengan status_reason dan tercatat di audit_logs
        $tempPatchResp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->patchJson("/api/v1/admin/feeding/spots/{$this->activeSpot->id}", [
                'latitude' => -6.9742000,
                'longitude' => 107.6302000,
                'status' => 'TEMPORARILY_UNAVAILABLE',
                'status_reason' => 'Wadah pakan sedang dibersihkan dan dicat ulang',
            ]);
        $tempPatchResp->assertStatus(200)
            ->assertJsonPath('data.status', 'TEMPORARILY_UNAVAILABLE')
            ->assertJsonPath('data.status_reason', 'Wadah pakan sedang dibersihkan dan dicat ulang');

        // 5. GET /api/v1/admin/feeding/spots/{id}: detail lengkap termasuk status_reason, qr_token aktif, dan audit_logs
        $detailAdminResp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->getJson("/api/v1/admin/feeding/spots/{$this->activeSpot->id}");

        $detailAdminResp->assertStatus(200)
            ->assertJsonPath('data.id', $this->activeSpot->id)
            ->assertJsonPath('data.status', 'TEMPORARILY_UNAVAILABLE')
            ->assertJsonPath('data.status_reason', 'Wadah pakan sedang dibersihkan dan dicat ulang')
            ->assertJsonPath('data.qr_token', $this->activeSpot->qr_token)
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'code',
                    'name',
                    'latitude',
                    'longitude',
                    'status',
                    'status_reason',
                    'qr_token',
                    'qr_payload',
                    'cats',
                    'recent_activities',
                    'audit_logs',
                ],
            ]);

        // Pastikan audit_logs mencatat perubahan dengan actor_id, nilai lama, dan nilai baru
        $auditRow = DB::table('audit_logs')
            ->where('subject_type', 'feeding_spot')
            ->where('subject_id', $this->activeSpot->id)
            ->latest('created_at')
            ->first();

        $this->assertNotNull($auditRow);
        $this->assertEquals($this->spotAdmin->id, $auditRow->actor_id);
        $auditReason = json_decode($auditRow->reason, true);
        $this->assertEquals('ACTIVE', $auditReason['old']['status']);
        $this->assertEquals('TEMPORARILY_UNAVAILABLE', $auditReason['new']['status']);
        $this->assertEquals('Wadah pakan sedang dibersihkan dan dicat ulang', $auditReason['new']['status_reason']);

        // 6. Tidak ada DELETE endpoint: menonaktifkan spot berarti PATCH status menjadi INACTIVE,
        //    spot INACTIVE tidak bisa membuka sesi baru, tetapi riwayat aktivitasnya tetap tersimpan.
        $historicalActivity = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'user_id' => $this->student->id,
            'spot_id' => $this->activeSpot->id,
            'status' => 'VERIFIED',
            'reward_status' => 'CREDITED',
            'potential_points' => 10,
            'scanned_at' => now()->subDays(2),
            'finalized_at' => now()->subDays(2),
        ]);

        $this->actingAs($this->spotAdmin, 'sanctum')
            ->patchJson("/api/v1/admin/feeding/spots/{$this->activeSpot->id}", [
                'status' => 'INACTIVE',
                'status_reason' => 'Spot dipindahkan ke gedung baru',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'INACTIVE');

        // Spot INACTIVE tidak bisa membuka sesi baru (422 SPOT_UNAVAILABLE)
        $this->actingAs($this->student, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-inactive-spot-open-01')
            ->postJson('/api/v1/feeding/activities', [
                'qr_token' => "MTP1.S.{$this->activeSpot->qr_token}",
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'SPOT_UNAVAILABLE');

        // Riwayat aktivitas pada spot yang sudah INACTIVE tetap ada
        $this->assertDatabaseHas('feeding_activities', [
            'id' => $historicalActivity->id,
            'spot_id' => $this->activeSpot->id,
            'status' => 'VERIFIED',
        ]);

        // Dashboard Admin Web (/admin/feeding) membutuhkan sesi admin.
        $this->app['auth']->forgetGuards();
        $this->get('/admin/feeding')->assertRedirect('/admin/login');
        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('Masuk sebagai admin')
            ->assertSee('loginLoadingOverlay')
            ->assertSee('adminLoginForm')
            ->assertSee('#F6F2EC');
        $this->post('/admin/login', [
            'email' => $this->spotAdmin->email,
            'password' => 'password',
        ])->assertRedirect('/admin/feeding');

        // Dashboard merender sidebar terpadu bertema hangat, logo Meowtopia, toggle panah "<"
        // yang menempel langsung pada sisi sidebar (sidebar-edge-toggle), statistic cards, tombol submit Tambah Feeding Spot,
        // tabel antrean review sederhana tanpa kolom Indikator Pemeriksaan, serta tab Riwayat Audit.
        $logoResp = $this->get('/api/v1/feeding/assets/logo.jpg');
        $logoResp->assertStatus(200);

        $webDashboardResp = $this->get('/admin/feeding');
        $webDashboardResp->assertStatus(200)
            ->assertSee('Meowtopia')
            ->assertSee('MEOWTOPIA')
            ->assertSee('/api/v1/feeding/assets/logo.jpg')
            ->assertSee('--bg-page: #F6F2EC')
            ->assertSee('--sidebar-active-bg: #EA580C')
            ->assertSee('--sidebar-collapsed-w: 76px')
            ->assertSee('border-radius: 50%')
            ->assertSee('data-tooltip="Lokasi Feeding Spot', false)
            ->assertSee('id="btnCenterMap"', false)
            ->assertDontSee('>Pusatkan Peta</button>')
            ->assertSee('Lokasi Feeding Spot')
            ->assertSee('sidebar-edge-toggle')
            ->assertSee('sidebarToggleBtn')
            ->assertSee('stats-grid')
            ->assertSee('spotSubmitBtn')
            ->assertSee('Tambah Feeding Spot')
            ->assertSee('spot-cats-readonly')
            ->assertDontSee('name="add_cat_id"', false)
            ->assertSee('inputCatId')
            ->assertSee('identifyCampusArea')
            ->assertSee('Area Gedung TULT')
            ->assertSee('Area Asrama Putri')
            ->assertDontSee('Referensi Endpoint')
            ->assertDontSee('API Spot Publik')
            ->assertDontSee('API Heatmap')
            ->assertDontSee('Geo-Fence Aktif')
            ->assertDontSee('Tampilkan Menu')
            ->assertDontSee('Sembunyikan Menu')
            ->assertSee('spotPickerMap')
            ->assertSee('btn-icon-close')
            ->assertDontSee('>Tutup</button>')
            ->assertSee($this->activeSpot->code)
            ->assertSee($this->inactiveSpot->code);

        // 7. Uji Geofence Poligon Kampus Telkom University pada Form Web Admin:
        //    a) Titik di luar wilayah kampus Telkom University ditolak
        $outsideResp = $this->post('/admin/feeding/spots', [
            'code' => 'SPOT-OUTSIDE-01',
            'name' => 'Spot Luar Kampus',
            'latitude' => -6.9600000,
            'longitude' => 107.6100000,
            'status' => 'ACTIVE',
        ]);
        $outsideResp->assertRedirect();
        $this->assertDatabaseMissing('feeding_spots', ['code' => 'SPOT-OUTSIDE-01']);

        //    b) Titik di dalam wilayah kampus Telkom University berhasil disimpan
        $insideResp = $this->post('/admin/feeding/spots', [
            'code' => 'SPOT-INSIDE-01',
            'name' => 'Spot Dalam Kampus Tel-U',
            'description' => 'Dekat Danau Galau',
            'latitude' => -6.9732000,
            'longitude' => 107.6304000,
            'status' => 'ACTIVE',
        ]);
        $insideResp->assertRedirect();
        $this->assertDatabaseHas('feeding_spots', [
            'code' => 'SPOT-INSIDE-01',
            'name' => 'Spot Dalam Kampus Tel-U',
            'status' => 'ACTIVE',
        ]);

        // 8. Uji Alur Detail Antrean, Penolakan (REJECTED), Hilang dari Antrean Aktif, & Masuk ke Riwayat Audit:
        $pendingReviewActivity = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'feeding_record_ref' => 'REF-TEST-REJECT-001',
            'user_id' => $this->student->id,
            'spot_id' => $this->activeSpot->id,
            'status' => 'UNDER_REVIEW',
            'reward_status' => 'PENDING',
            'potential_points' => 15,
            'food_type' => 'wet_food',
            'food_amount' => '1 sachet',
            'flags' => ['PHOTO_REUSED', 'FIRST_TWO_SUBMISSIONS'],
            'scanned_at' => now()->subMinutes(12),
            'finalized_at' => now()->subMinutes(8),
        ]);
        FeedingRuleResult::create([
            'activity_id' => $pendingReviewActivity->id,
            'rule' => 'R4_PHOTO_UNIQUE',
            'result' => 'REVIEW',
            'detail' => 'Hash foto identik dengan sesi sebelumnya.',
        ]);

        // Halaman detail antrean menampilkan indikator pemeriksaan lengkap (flags & feeding_rule_results)
        $detailPageResp = $this->get("/admin/feeding/reviews/{$pendingReviewActivity->id}");
        $detailPageResp->assertStatus(200)
            ->assertSee('--bg-page: #F6F2EC')
            ->assertSee('--sidebar-active-bg: #EA580C')
            ->assertSee('MEOWTOPIA')
            ->assertSee('--sidebar-collapsed-w: 76px')
            ->assertSee('data-tooltip="Antrean Review"', false)
            ->assertSee('Pengaturan')
            ->assertSee('REF-TEST-REJECT-001')
            ->assertSee('Foto Duplikat')
            ->assertSee('Pengajuan Awal Relawan')
            ->assertSee('Keaslian Foto')
            ->assertDontSee('PHOTO_REUSED')
            ->assertDontSee('R4_PHOTO_UNIQUE')
            ->assertSee('Panel Keputusan Reviewer');

        // Admin menolak (REJECTED) pengajuan dari halaman detail antrean
        $rejectReason = 'Ditolak karena foto bukti terindikasi duplikat dari sesi sebelumnya.';
        $rejectResp = $this->post("/admin/feeding/activities/{$pendingReviewActivity->id}/review", [
            'decision' => 'REJECTED',
            'reason' => $rejectReason,
        ]);
        $rejectResp->assertRedirect();

        // Status di database berubah menjadi REJECTED dan tercatat di feeding_reviews + audit_logs
        $this->assertDatabaseHas('feeding_activities', [
            'id' => $pendingReviewActivity->id,
            'status' => 'REJECTED',
            'reward_status' => 'NOT_ELIGIBLE',
        ]);
        $this->assertDatabaseHas('feeding_reviews', [
            'activity_id' => $pendingReviewActivity->id,
            'reviewer_id' => $this->spotAdmin->id,
            'decision' => 'REJECTED',
            'reason' => $rejectReason,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'subject_type' => 'feeding_activity',
            'subject_id' => $pendingReviewActivity->id,
            'action' => 'FEEDING_REVIEW_REJECTED',
            'actor_id' => $this->spotAdmin->id,
        ]);

        // Pastikan item yang ditolak tidak lagi ada di query antrean aktif (UNDER_REVIEW),
        // tetapi tetap tersimpan di tabel Riwayat Keputusan Review.
        $activeQueueIds = \App\Modules\FeedingSpot\Filament\Resources\FeedingReviewQueueResource::getEloquentQuery($this->spotAdmin)
            ->pluck('id')
            ->all();
        $this->assertNotContains($pendingReviewActivity->id, $activeQueueIds);

        $afterRejectQueue = $this->get('/admin/feeding?tab=reviews');
        $afterRejectQueue->assertStatus(200)->assertDontSee('REF-TEST-REJECT-001');

        $afterRejectDashboard = $this->get('/admin/feeding?tab=audit');
        $afterRejectDashboard->assertStatus(200)
            ->assertSee('SPOT-INSIDE-01')
            ->assertSee('REF-TEST-REJECT-001')
            ->assertSee('Riwayat Lokasi Spot')
            ->assertSee('Riwayat Keputusan Review')
            ->assertSee('Ditolak')
            ->assertSee($rejectReason);
    }

    public function test_meow_26_campus_location_mapping_matches_telkom_university_denah(): void
    {
        $locations = \App\Modules\FeedingSpot\Services\FeedingSpotManagementService::CAMPUS_LOCATIONS;
        $this->assertCount(38, $locations);

        $numbers = array_column($locations, 'number');
        $this->assertEquals(range(1, 38), $numbers);

        foreach ($locations as $loc) {
            $this->assertTrue(
                \App\Modules\FeedingSpot\Services\FeedingSpotManagementService::isPointInsideTelkomCampus(
                    (float) $loc['lat'],
                    (float) $loc['lng']
                ),
                "Lokasi #{$loc['number']} ({$loc['name']}) harus berada di dalam poligon kampus Telkom University."
            );
        }

        // Pastikan resolusi lokasi spot sesuai denah
        $tult = \App\Modules\FeedingSpot\Services\FeedingSpotManagementService::resolveCampusLocation(-6.9693000, 107.6281500, 'SPOT-TULT-01');
        $this->assertEquals(1, $tult['number']);
        $this->assertEquals('Telkom University Landmark Tower (TULT)', $tult['name']);

        $gku = \App\Modules\FeedingSpot\Services\FeedingSpotManagementService::resolveCampusLocation(-6.9719500, 107.6295500, 'SPOT-GKU-01');
        $this->assertEquals(7, $gku['number']);
        $this->assertEquals('Gedung Tokong Nanas (Gd. Kuliah Umum-GKU)', $gku['name']);

        $asrp = \App\Modules\FeedingSpot\Services\FeedingSpotManagementService::resolveCampusLocation(-6.9722000, 107.6286500, 'SPOT-ASRP-01');
        $this->assertEquals(6, $asrp['number']);
        $this->assertEquals('Asrama Putri', $asrp['name']);

        $msu = \App\Modules\FeedingSpot\Services\FeedingSpotManagementService::resolveCampusLocation(-6.9752500, 107.6316500);
        $this->assertEquals(37, $msu['number']);
        $this->assertEquals('Masjid Syamsul Ulum', $msu['name']);

        // Pastikan API publik menyertakan location_number & location_name yang akurat
        $publicResp = $this->getJson("/api/v1/feeding/spots/{$this->activeSpot->id}");
        $publicResp->assertStatus(200)
            ->assertJsonPath('data.location_number', 1)
            ->assertJsonPath('data.location_name', 'Telkom University Landmark Tower (TULT)');
    }

    public function test_meow_29_automatic_unique_spot_code_and_spot_histories(): void
    {
        // 1. Buat spot baru di area TULT tanpa mengirim field code -> otomatis menghasilkan SPOT-TULT-02 (karena SPOT-TULT-01 sudah ada)
        $tultResp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->postJson('/api/v1/admin/feeding/spots', [
                'name' => 'Spot Pakan TULT Timur',
                'description' => 'Dekat pintu timur TULT',
                'latitude' => -6.9693500,
                'longitude' => 107.6282000,
                'status' => 'ACTIVE',
            ]);

        $tultResp->assertStatus(201)
            ->assertJsonPath('data.code', 'SPOT-TULT-02');

        $spotId = $tultResp->json('data.id');

        // 2. Buat dua spot berurutan di area GKU tanpa code -> menghasilkan SPOT-GKU-01 dan SPOT-GKU-02 secara unik
        $gku1 = $this->actingAs($this->spotAdmin, 'sanctum')
            ->postJson('/api/v1/admin/feeding/spots', [
                'name' => 'Spot GKU Utara',
                'latitude' => -6.9719500,
                'longitude' => 107.6295500,
            ]);
        $gku1->assertStatus(201)
            ->assertJsonPath('data.code', 'SPOT-GKU-01');

        $gku2 = $this->actingAs($this->spotAdmin, 'sanctum')
            ->postJson('/api/v1/admin/feeding/spots', [
                'name' => 'Spot GKU Selatan',
                'latitude' => -6.9719800,
                'longitude' => 107.6295800,
            ]);
        $gku2->assertStatus(201)
            ->assertJsonPath('data.code', 'SPOT-GKU-02');

        // 3. Saat spot diedit (nama, deskripsi, koordinat, status), kode spot tetap sama (SPOT-TULT-02)
        $patchResp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->patchJson("/api/v1/admin/feeding/spots/{$spotId}", [
                'name' => 'Spot Pakan TULT Timur Baru',
                'status' => 'TEMPORARILY_UNAVAILABLE',
                'status_reason' => 'Pembersihan berkala',
            ]);
        $patchResp->assertStatus(200)
            ->assertJsonPath('data.code', 'SPOT-TULT-02')
            ->assertJsonPath('data.name', 'Spot Pakan TULT Timur Baru');

        // 4. Nonaktifkan dan aktifkan kembali -> semua tercatat di feeding_spot_histories tanpa membocorkan token QR;
        // endpoint regenerate QR spot telah dihapus (QR bersifat statis/permanen).
        $this->actingAs($this->spotAdmin, 'sanctum')
            ->patchJson("/api/v1/admin/feeding/spots/{$spotId}", [
                'status' => 'INACTIVE',
                'status_reason' => 'Relokasi sementara',
            ])->assertStatus(200);

        $this->actingAs($this->spotAdmin, 'sanctum')
            ->patchJson("/api/v1/admin/feeding/spots/{$spotId}", [
                'status' => 'ACTIVE',
            ])->assertStatus(200);

        $regenCheck = $this->actingAs($this->spotAdmin, 'sanctum')
            ->postJson("/api/v1/admin/feeding/spots/{$spotId}/qr/regenerate");
        $this->assertContains($regenCheck->getStatusCode(), [404, 405]);

        $histories = \App\Modules\FeedingSpot\Models\FeedingSpotHistory::query()
            ->where('spot_id', $spotId)
            ->orderBy('created_at')
            ->pluck('action')
            ->all();

        $this->assertEquals([
            'CREATED',
            'MARKED_UNAVAILABLE',
            'DEACTIVATED',
            'REACTIVATED',
        ], $histories);

        $allChangesJson = \App\Modules\FeedingSpot\Models\FeedingSpotHistory::query()
            ->where('spot_id', $spotId)
            ->pluck('changes')
            ->map(fn ($c) => json_encode($c))
            ->implode(' ');
        $this->assertStringNotContainsString($tultResp->json('data.qr_token'), $allChangesJson);

        // 5. Kode otomatis dapat dipakai di ScanResolver dan tampil di QR sheet
        $resolved = app(\App\Modules\Core\Services\ScanResolver::class)->resolve('SPOT-TULT-02');
        $this->assertEquals('spot', $resolved['type']);
        $this->assertEquals($spotId, $resolved['id']);
    }

    public function test_meow_21_spot_photo_upload_replace_remove_and_validation(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');

        // 1. Validasi gagal bila format file bukan gambar (mis. PDF) atau melebihi 5MB (422)
        $invalidDoc = \Illuminate\Http\UploadedFile::fake()->create('dokumen.pdf', 200, 'application/pdf');
        $this->actingAs($this->spotAdmin, 'sanctum')
            ->post('/api/v1/admin/feeding/spots', [
                'name' => 'Spot Gagal Format',
                'latitude' => -6.9719500,
                'longitude' => 107.6295500,
                'photo' => $invalidDoc,
            ], ['Accept' => 'application/json'])
            ->assertStatus(422);

        $oversizedPhoto = \Illuminate\Http\UploadedFile::fake()->create('besar.jpg', 5500, 'image/jpeg');
        $this->actingAs($this->spotAdmin, 'sanctum')
            ->post('/api/v1/admin/feeding/spots', [
                'name' => 'Spot Gagal Ukuran',
                'latitude' => -6.9719500,
                'longitude' => 107.6295500,
                'photo' => $oversizedPhoto,
            ], ['Accept' => 'application/json'])
            ->assertStatus(422);

        // 2. Sukses unggah foto saat membuat spot baru
        $photo1 = \Illuminate\Http\UploadedFile::fake()->createWithContent(
            'spot-gku.jpg',
            "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x01\x00H\x00H\x00\x00\xFF\xD9"
        );

        $createResp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->post('/api/v1/admin/feeding/spots', [
                'name' => 'Spot GKU Dengan Foto',
                'description' => 'Dokumentasi visual GKU',
                'latitude' => -6.9719500,
                'longitude' => 107.6295500,
                'photo' => $photo1,
            ], ['Accept' => 'application/json']);

        $createResp->assertStatus(201);
        $spotId = $createResp->json('data.id');
        $mediaId1 = $createResp->json('data.photo_media_id');
        $imageUrl = $createResp->json('data.image_url');

        $this->assertNotEmpty($mediaId1);
        $this->assertNotEmpty($imageUrl);
        $this->assertDatabaseHas('media_files', [
            'id' => $mediaId1,
            'purpose' => 'spot_photo',
            'visibility' => 'public',
        ]);

        // 3. Foto tampil di endpoint publik & dapat diambil kembali lewat GET /api/v1/feeding/spots/{id}/photo
        $publicDetail = $this->getJson("/api/v1/feeding/spots/{$spotId}");
        $publicDetail->assertStatus(200)
            ->assertJsonPath('data.photo_media_id', $mediaId1)
            ->assertJsonPath('data.image_url', $imageUrl);

        $photoStreamResp = $this->get("/api/v1/feeding/spots/{$spotId}/photo");
        $photoStreamResp->assertStatus(200);

        // 4. Mengganti foto pada saat edit spot
        $photo2 = \Illuminate\Http\UploadedFile::fake()->createWithContent(
            'spot-gku-baru.png',
            "\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR\x00\x00\x00\x01\x00\x00\x00\x01\x08\x02\x00\x00\x00\x90wS\xde"
        );

        $updateResp = $this->actingAs($this->spotAdmin, 'web')
            ->post("/admin/feeding/spots/{$spotId}/update", [
                'name' => 'Spot GKU Foto Diperbarui',
                'photo' => $photo2,
            ]);
        $updateResp->assertRedirect();

        $updatedSpot = FeedingSpot::find($spotId);
        $this->assertNotNull($updatedSpot->photo_media_id);
        $this->assertNotEquals($mediaId1, $updatedSpot->photo_media_id);
        $this->assertDatabaseMissing('media_files', ['id' => $mediaId1]);

        // 5. Menghapus foto spot
        $removeResp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->patchJson("/api/v1/admin/feeding/spots/{$spotId}", [
                'remove_photo' => true,
            ]);
        $removeResp->assertStatus(200)
            ->assertJsonPath('data.photo_media_id', null)
            ->assertJsonPath('data.image_url', null);
    }

    public function test_meow_28_qr_code_generation_download_print_regenerate_revocation_and_e2e_scan_scenarios(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $qrService = app(\App\Modules\FeedingSpot\Services\FeedingSpotQrCodeService::class);

        // SCENARIO A — Valid QR (Create Spot -> Auto Code -> Real QR Matrix -> Download SVG/PNG -> Scan E2E)
        $createResp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->postJson('/api/v1/admin/feeding/spots', [
                'name' => 'Spot Pakan Kantin TULT',
                'description' => 'Dekat area duduk Kantin TULT',
                'latitude' => -6.9698500,
                'longitude' => 107.6281000,
                'status' => 'ACTIVE',
            ]);

        $createResp->assertStatus(201);
        $spotId = $createResp->json('data.id');
        $spotCode = $createResp->json('data.code');
        $tokenA = $createResp->json('data.qr_token');
        $payloadA = "MTP1.S.{$tokenA}";

        $this->assertEquals('SPOT-KTULT-01', $spotCode);
        $this->assertEquals($payloadA, $createResp->json('data.qr_payload'));

        // Verifikasi matematis: matriks QR yang dirender benar-benar mendekode kembali menjadi MTP1.S.<token>
        $matrixA = $qrService->generateMatrix($payloadA);
        $decodedPayloadA = $qrService->decodeMatrix($matrixA);
        $this->assertEquals($payloadA, $decodedPayloadA);

        // Verifikasi QR Sheet (cetak) & Download QR (PNG & SVG)
        $sheetResp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->get("/api/v1/admin/feeding/spots/{$spotId}/qr-sheet");
        $sheetResp->assertStatus(200)
            ->assertSee($spotCode)
            ->assertSee('Spot Pakan Kucing Kantin TULT')
            ->assertSee('<svg', false)
            ->assertSee('<path d="M', false);

        $pngDownload = $this->actingAs($this->spotAdmin, 'sanctum')
            ->get("/api/v1/admin/feeding/spots/{$spotId}/qr-download?format=png");
        $pngDownload->assertStatus(200)
            ->assertHeader('Content-Type', 'image/png');
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $pngDownload->getContent());

        $svgDownload = $this->actingAs($this->spotAdmin, 'sanctum')
            ->get("/api/v1/admin/feeding/spots/{$spotId}/qr-download?format=svg");
        $svgDownload->assertStatus(200);
        $this->assertStringContainsString('<svg', $svgDownload->getContent());

        $pdfDownload = $this->actingAs($this->spotAdmin, 'sanctum')
            ->get("/api/v1/admin/feeding/spots/{$spotId}/qr-download?format=pdf");
        $pdfDownload->assertStatus(200)
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-1.4', $pdfDownload->getContent());
        $this->assertStringContainsString('/MediaBox [0 0 841.89 595.28]', $pdfDownload->getContent());

        // Scan QR A -> membuka sesi DRAFT untuk Spot yang tepat
        $scanValidResp = $this->actingAs($this->student, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-e2e-scen-a')
            ->postJson('/api/v1/feeding/activities', [
                'qr_token' => $payloadA,
            ]);
        $scanValidResp->assertStatus(201)
            ->assertJsonPath('data.spot_id', $spotId)
            ->assertJsonPath('data.spot.code', $spotCode)
            ->assertJsonPath('data.status', 'DRAFT');

        // SCENARIO B — Wrong QR Type (QR Kucing pada alur pakan -> ditolak QR_WRONG_TYPE)
        $scanCatResp = $this->actingAs($this->student, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-e2e-scen-b')
            ->postJson('/api/v1/feeding/activities', [
                'qr_token' => 'MTP1.C.TOKEN_KUCING_KALUNG_123456',
            ]);
        $scanCatResp->assertStatus(422)
            ->assertJsonPath('code', 'QR_WRONG_TYPE');

        // SCENARIO C — QR Spot bersifat statis (endpoint regenerate dihapus); edit data tidak mengubah QR/kode,
        // sedangkan data token historis yang REVOKED tetap ditolak dengan QR_REVOKED.
        $regenResp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->postJson("/api/v1/admin/feeding/spots/{$spotId}/qr/regenerate");
        $this->assertContains($regenResp->getStatusCode(), [404, 405]);

        $this->actingAs($this->spotAdmin, 'sanctum')
            ->patchJson("/api/v1/admin/feeding/spots/{$spotId}", [
                'name' => 'Spot Pakan Kantin TULT Utama',
            ])->assertStatus(200)
            ->assertJsonPath('data.code', $spotCode)
            ->assertJsonPath('data.qr_token', $tokenA);

        // Uji perilaku historis token REVOKED via service internal
        $rotatedSpot = app(\App\Modules\FeedingSpot\Services\FeedingSpotManagementService::class)
            ->regenerateQr(FeedingSpot::findOrFail($spotId), $this->spotAdmin);
        $tokenB = $rotatedSpot->qr_token;
        $payloadB = "MTP1.S.{$tokenB}";
        $this->assertNotEquals($tokenA, $tokenB);

        // Pastikan data spot & kode tidak berubah
        $spotAfterRegen = FeedingSpot::find($spotId);
        $this->assertEquals($spotCode, $spotAfterRegen->code);
        $this->assertEquals('Spot Pakan Kantin TULT Utama', $spotAfterRegen->name);
        $this->assertEquals(-6.9698500, (float) $spotAfterRegen->latitude);

        // Scan QR lama (Token A) -> WAJIB ditolak dengan QR_REVOKED
        $scanRevokedResp = $this->actingAs($this->student, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-e2e-scen-c-old')
            ->postJson('/api/v1/feeding/activities', [
                'qr_token' => $payloadA,
            ]);
        $scanRevokedResp->assertStatus(422)
            ->assertJsonPath('code', 'QR_REVOKED');

        // Scan QR baru (Token B) -> berhasil mengenali Spot ID yang sama
        $scanNewResp = $this->actingAs($this->student, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-e2e-scen-c-new')
            ->postJson('/api/v1/feeding/activities', [
                'qr_token' => $payloadB,
            ]);
        $scanNewResp->assertStatus(201)
            ->assertJsonPath('data.spot_id', $spotId)
            ->assertJsonPath('data.spot.code', $spotCode);

        // SCENARIO D — Unknown QR Format -> ditolak dengan QR_INVALID
        $scanUnknownResp = $this->actingAs($this->student, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-e2e-scen-d1')
            ->postJson('/api/v1/feeding/activities', [
                'qr_token' => 'MTP1.X.UNKNOWN_TYPE_999',
            ]);
        $scanUnknownResp->assertStatus(422)
            ->assertJsonPath('code', 'QR_INVALID');

        $scanExternalResp = $this->actingAs($this->student, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-e2e-scen-d2')
            ->postJson('/api/v1/feeding/activities', [
                'qr_token' => 'https://example.com/bukan-qr-meowtopia',
            ]);
        $scanExternalResp->assertStatus(422)
            ->assertJsonPath('code', 'QR_INVALID');

        // SCENARIO E — Manual Code Input (Saat stiker QR rusak/tidak terbaca)
        $manualCodeResp = $this->actingAs($this->student, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-e2e-scen-e')
            ->postJson('/api/v1/feeding/activities', [
                'qr_token' => $spotCode,
            ]);
        $manualCodeResp->assertStatus(201)
            ->assertJsonPath('data.spot_id', $spotId)
            ->assertJsonPath('data.spot.code', $spotCode);

        // SCENARIO F — Multiple Spots Printable Sheet & Artisan Sample QR Command
        $spot2Resp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->postJson('/api/v1/admin/feeding/spots', [
                'name' => 'Spot Pakan Masjid Syamsul Ulum',
                'latitude' => -6.9752500,
                'longitude' => 107.6316500,
                'status' => 'ACTIVE',
            ]);
        $spot2Resp->assertStatus(201)
            ->assertJsonPath('data.code', 'SPOT-MSU-01');

        $multiSheetResp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->get('/api/v1/admin/feeding/spots/qr-sheet');
        $multiSheetResp->assertStatus(200)
            ->assertSee('SPOT-KTULT-01')
            ->assertSee('SPOT-MSU-01')
            ->assertSee($payloadB)
            ->assertSee($spot2Resp->json('data.qr_payload'));

        $this->artisan('feeding:sample-qr')->assertSuccessful();
        $defaultDisk = config('filesystems.default', 'local');
        \Illuminate\Support\Facades\Storage::disk($defaultDisk)->assertExists('qr-spots/SPOT-KTULT-01.svg');
        \Illuminate\Support\Facades\Storage::disk($defaultDisk)->assertExists('qr-spots/SPOT-MSU-01.png');
    }

    public function test_meow_21_admin_feeding_settings_api_and_web_panel_with_permissions_and_audit(): void
    {
        // 1. Mahasiswa tanpa permission spot.manage ditolak 403
        $this->actingAs($this->student, 'sanctum')
            ->getJson('/api/v1/admin/feeding/settings')
            ->assertStatus(403);

        $this->actingAs($this->student, 'sanctum')
            ->putJson('/api/v1/admin/feeding/settings', ['exif_time_tolerance_minutes' => 20])
            ->assertStatus(403);

        // 2. Admin spot.manage dapat membaca pengaturan default (tanpa cooldown_hours & random_sample_rate)
        $getResp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->getJson('/api/v1/admin/feeding/settings');
        $getResp->assertStatus(200)
            ->assertJsonPath('data.intent_window_minutes.value', 15)
            ->assertJsonPath('data.finalize_window_minutes.value', 60)
            ->assertJsonPath('data.exif_time_tolerance_minutes.value', 15)
            ->assertJsonPath('data.target_daily_feedings.value', 3);

        // 3. Validasi gagal: min_points > max_points dan intent > finalize ditolak 422
        $this->actingAs($this->spotAdmin, 'sanctum')
            ->putJson('/api/v1/admin/feeding/settings', [
                'min_points' => 25,
                'max_points' => 15,
            ])
            ->assertStatus(422);

        $this->actingAs($this->spotAdmin, 'sanctum')
            ->putJson('/api/v1/admin/feeding/settings', [
                'intent_window_minutes' => 90,
                'finalize_window_minutes' => 60,
            ])
            ->assertStatus(422);

        // 4. Pembaruan valid tersimpan, mensinkronkan alias reward, dan tercatat di audit_logs
        $putResp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->putJson('/api/v1/admin/feeding/settings', [
                'intent_window_minutes' => 20,
                'finalize_window_minutes' => 75,
                'exif_time_tolerance_minutes' => 20,
                'base_points' => 12,
                'target_daily_feedings' => 5,
                'daily_reward_cap_count' => 4,
            ]);

        $putResp->assertStatus(200)
            ->assertJsonPath('data.intent_window_minutes.value', 20)
            ->assertJsonPath('data.exif_time_tolerance_minutes.value', 20)
            ->assertJsonPath('data.target_daily_feedings.value', 5)
            ->assertJsonPath('data.base_points.value', 12);

        $this->assertEquals(12.0, FeedingSetting::getFloat('reward_base_p0'));
        $this->assertEquals(5.0, FeedingSetting::getFloat('target_feedings_daily'));
        $this->assertEquals(4.0, FeedingSetting::getFloat('daily_reward_cap'));

        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $this->spotAdmin->id,
            'action' => 'FEEDING_SETTINGS_UPDATED',
            'subject_type' => 'feeding_settings',
        ]);

        // 5. Panel Admin web tab=settings dapat dibuka dan diperbarui
        $this->actingAs($this->spotAdmin, 'web')
            ->get('/admin/feeding?tab=settings')
            ->assertStatus(200)
            ->assertSee('Pengaturan Parameter Feeding Spot');

        $this->actingAs($this->spotAdmin, 'web')
            ->post('/admin/feeding/settings', [
                'intent_window_minutes' => 18,
                'finalize_window_minutes' => 70,
                'exif_time_tolerance_minutes' => 15,
                'daily_reward_cap_count' => 3,
                'target_daily_feedings' => 4,
                'base_points' => 10,
                'min_points' => 5,
                'max_points' => 20,
            ])
            ->assertRedirect('/admin/feeding?tab=settings&notice=' . urlencode('Pengaturan feeding_settings berhasil disimpan dan langsung berlaku.'));

        $this->assertEquals(18.0, FeedingSetting::getFloat('intent_window_minutes'));
    }

    public function test_meow_22_concurrent_reviewer_conflict_returns_409_and_panel_orders_oldest_first(): void
    {
        $secondReviewer = User::create([
            'id' => (string) Str::ulid(),
            'name' => 'Reviewer Kedua',
            'email' => 'reviewer2@telkomuniversity.ac.id',
            'password' => bcrypt('password'),
            'user_type' => 'STAF',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $secondReviewer->givePermissionTo('feeding.review');

        DB::table('point_balances')->updateOrInsert(
            ['user_id' => $this->student->id],
            ['total_points' => 0, 'updated_at' => now()]
        );

        $olderActivity = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'feeding_record_ref' => 'REF-M22-OLDEST',
            'user_id' => $this->student->id,
            'spot_id' => $this->activeSpot->id,
            'location_lat' => (float) $this->activeSpot->latitude,
            'location_lng' => (float) $this->activeSpot->longitude,
            'status' => 'UNDER_REVIEW',
            'reward_status' => 'PENDING',
            'potential_points' => 10,
            'flags' => ['RANDOM_SAMPLE'],
            'food_type' => 'dry_food',
            'food_amount' => '1 mangkuk',
            'scanned_at' => now()->subMinutes(40),
            'finalized_at' => now()->subMinutes(35),
        ]);

        $newerActivity = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'feeding_record_ref' => 'REF-M22-NEWEST',
            'user_id' => $this->student->id,
            'spot_id' => $this->activeSpot->id,
            'location_lat' => (float) $this->activeSpot->latitude,
            'location_lng' => (float) $this->activeSpot->longitude,
            'status' => 'UNDER_REVIEW',
            'reward_status' => 'PENDING',
            'potential_points' => 10,
            'flags' => ['FIRST_TWO_SUBMISSIONS'],
            'food_type' => 'wet_food',
            'food_amount' => '1 sachet',
            'scanned_at' => now()->subMinutes(10),
            'finalized_at' => now()->subMinutes(5),
        ]);

        // 1. Panel admin antrean review mengurutkan dari pengajuan terlama lebih dulu
        $panelResp = $this->actingAs($this->spotAdmin, 'web')
            ->get('/admin/feeding?tab=reviews');
        $panelResp->assertStatus(200)
            ->assertSeeInOrder(['REF-M22-OLDEST', 'REF-M22-NEWEST']);

        // 2. Reviewer pertama menyetujui pengajuan -> sukses 200
        $firstResp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->postJson("/api/v1/admin/feeding/activities/{$olderActivity->id}/review", [
                'decision' => 'VERIFIED',
                'reason' => 'Bukti jelas oleh reviewer pertama',
            ]);
        $firstResp->assertStatus(200)
            ->assertJsonPath('data.status', 'VERIFIED');

        $reviewCountBefore = DB::table('feeding_reviews')->where('activity_id', $olderActivity->id)->count();
        $balanceBefore = (int) DB::table('point_balances')->where('user_id', $this->student->id)->value('total_points');

        // 3. Reviewer kedua menekan tombol pada aktivitas yang sama -> ditolak 409 CONFLICT tanpa keputusan/poin ganda
        $conflictResp = $this->actingAs($secondReviewer, 'sanctum')
            ->postJson("/api/v1/admin/feeding/activities/{$olderActivity->id}/review", [
                'decision' => 'VERIFIED',
                'reason' => 'Mencoba memutuskan pengajuan yang sudah diputuskan',
            ]);
        $conflictResp->assertStatus(409)
            ->assertJsonPath('code', 'CONFLICT');

        $conflictRejectResp = $this->actingAs($secondReviewer, 'sanctum')
            ->postJson("/api/v1/admin/feeding/activities/{$olderActivity->id}/review", [
                'decision' => 'REJECTED',
                'reason' => 'Mencoba menolak setelah disetujui reviewer lain',
            ]);
        $conflictRejectResp->assertStatus(409)
            ->assertJsonPath('code', 'CONFLICT');

        $this->assertEquals($reviewCountBefore, DB::table('feeding_reviews')->where('activity_id', $olderActivity->id)->count());
        $this->assertEquals($balanceBefore, (int) DB::table('point_balances')->where('user_id', $this->student->id)->value('total_points'));

        // 4. Pengajuan yang sudah diputuskan hilang dari antrean aktif
        $this->actingAs($this->spotAdmin, 'web')
            ->get('/admin/feeding?tab=reviews')
            ->assertStatus(200)
            ->assertDontSee('REF-M22-OLDEST')
            ->assertSee('REF-M22-NEWEST');
    }

    public function test_meow_28_and_29_scan_resolver_revoked_spot_and_audit_log_hides_raw_qr_token(): void
    {
        $oldToken = $this->activeSpot->qr_token;

        // Endpoint HTTP regenerate QR spot sudah dihapus (404/405); uji perilaku token REVOKED historis via service
        $regenHttp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->postJson("/api/v1/admin/feeding/spots/{$this->activeSpot->id}/qr/regenerate");
        $this->assertContains($regenHttp->getStatusCode(), [404, 405]);

        $rotated = app(\App\Modules\FeedingSpot\Services\FeedingSpotManagementService::class)
            ->regenerateQr($this->activeSpot, $this->spotAdmin);
        $newToken = $rotated->qr_token;

        // 1. ScanResolver menolak token spot yang dicabut dengan QR_REVOKED (bukan QR_INVALID)
        $resolver = app(\App\Modules\Core\Services\ScanResolver::class);
        try {
            $resolver->resolve("MTP1.S.{$oldToken}");
            $this->fail('Seharusnya ScanResolver melempar QR_REVOKED untuk token spot yang dicabut.');
        } catch (\Symfony\Component\HttpKernel\Exception\BadRequestHttpException $e) {
            $this->assertStringStartsWith('QR_REVOKED:', $e->getMessage());
        }

        // Token baru tetap berhasil di-resolve
        $resolvedNew = $resolver->resolve("MTP1.S.{$newToken}");
        $this->assertEquals('spot', $resolvedNew['type']);
        $this->assertEquals($this->activeSpot->id, $resolvedNew['id']);

        // 2. MEOW-29: Token QR mentah tidak bocor di feeding_spot_histories maupun audit_logs
        $latestAudit = DB::table('audit_logs')
            ->where('action', 'SPOT_QR_REGENERATED')
            ->where('subject_id', $this->activeSpot->id)
            ->latest('created_at')
            ->first();
        $this->assertNotNull($latestAudit);
        $this->assertStringNotContainsString($oldToken, (string) $latestAudit->reason);
        $this->assertStringNotContainsString($newToken, (string) $latestAudit->reason);

        // 3. MEOW-29: Gagal menyimpan spot (rollback) tidak meninggalkan baris feeding_spot_histories
        $historyCountBefore = DB::table('feeding_spot_histories')->count();
        try {
            app(\App\Modules\FeedingSpot\Services\FeedingSpotManagementService::class)->createSpot([
                'code' => $this->activeSpot->code, // duplikat unique -> gagal
                'name' => 'Spot Duplikat Rollback',
                'latitude' => -6.9731,
                'longitude' => 107.6300,
                'status' => 'ACTIVE',
            ], $this->spotAdmin);
            $this->fail('Seharusnya melempar UniqueConstraintViolationException untuk kode spot duplikat.');
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            // diharapkan
        }
        $this->assertEquals($historyCountBefore, DB::table('feeding_spot_histories')->count());
    }

    public function test_meow_30_admin_read_only_spot_and_review_histories_with_filters_permissions_and_no_pii(): void
    {
        $this->student->update([
            'phone' => '089911223344',
            'identity_number' => '1301998877',
        ]);

        // Buat spot-only admin & review-only admin untuk menguji isolasi permission MEOW-30
        $spotOnlyAdmin = User::create([
            'id' => (string) Str::ulid(),
            'name' => 'Admin Spot Saja',
            'email' => 'spotonly@telkomuniversity.ac.id',
            'password' => bcrypt('password'),
            'user_type' => 'STAF',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $spotOnlyAdmin->givePermissionTo('spot.manage');

        $reviewOnlyAdmin = User::create([
            'id' => (string) Str::ulid(),
            'name' => 'Reviewer Saja',
            'email' => 'reviewonly@telkomuniversity.ac.id',
            'password' => bcrypt('password'),
            'user_type' => 'STAF',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $reviewOnlyAdmin->givePermissionTo('feeding.review');

        // Buat histori spot: CREATED + UPDATED + DEACTIVATED
        $spotSvc = app(\App\Modules\FeedingSpot\Services\FeedingSpotManagementService::class);
        $spot = $spotSvc->createSpot([
            'name' => 'Spot Audit MEOW-30',
            'latitude' => -6.9720,
            'longitude' => 107.6295,
            'status' => 'ACTIVE',
        ], $spotOnlyAdmin);
        $spotSvc->updateSpot($spot, ['status' => 'INACTIVE', 'status_reason' => 'Renovasi jalur pejalan'], $spotOnlyAdmin);

        // Buat aktivitas + bukti + rule result lalu putuskan via FeedingReviewService
        $mediaId = $this->createMediaRecord($this->student, hash('sha256', 'm30-photo'));
        $activity = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'feeding_record_ref' => 'REF-M30-HIST',
            'user_id' => $this->student->id,
            'spot_id' => $spot->id,
            'location_lat' => (float) $spot->latitude,
            'location_lng' => (float) $spot->longitude,
            'status' => 'UNDER_REVIEW',
            'reward_status' => 'PENDING',
            'potential_points' => 10,
            'flags' => ['PHOTO_REUSED'],
            'food_type' => 'wet_food',
            'food_amount' => '1 sachet',
            'scanned_at' => now()->subMinutes(15),
            'finalized_at' => now()->subMinutes(10),
        ]);
        FeedingEvidence::create([
            'activity_id' => $activity->id,
            'media_id' => $mediaId,
            'captured_at' => now()->subMinutes(11),
            'sort_order' => 0,
        ]);
        FeedingRuleResult::create([
            'activity_id' => $activity->id,
            'rule' => 'R4_PHOTO_UNIQUE',
            'result' => 'REVIEW',
            'detail' => 'Hash foto pernah dipakai sebelumnya.',
        ]);

        app(\App\Modules\FeedingSpot\Services\FeedingReviewService::class)->reviewActivity(
            $activity,
            $reviewOnlyAdmin,
            'REJECTED',
            'Foto tidak menunjukkan mangkuk pakan di lokasi'
        );

        // 1. Uji izin 403 per tabel
        $this->actingAs($reviewOnlyAdmin, 'sanctum')
            ->getJson('/api/v1/admin/feeding/spot-histories')
            ->assertStatus(403);
        $this->actingAs($spotOnlyAdmin, 'sanctum')
            ->getJson('/api/v1/admin/feeding/review-histories')
            ->assertStatus(403);

        // 2. Uji filter Riwayat Lokasi (spot_id & action)
        $spotHistResp = $this->actingAs($spotOnlyAdmin, 'sanctum')
            ->getJson("/api/v1/admin/feeding/spot-histories?spot_id={$spot->id}&action=DEACTIVATED");
        $spotHistResp->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.action', 'DEACTIVATED')
            ->assertJsonPath('data.0.actor_name', 'Admin Spot Saja');

        // 3. Uji filter Riwayat Review + signed URL + flags + reward_status + tanpa PII
        $revHistResp = $this->actingAs($reviewOnlyAdmin, 'sanctum')
            ->getJson("/api/v1/admin/feeding/review-histories?decision=REJECTED&spot_id={$spot->id}&reviewer_id={$reviewOnlyAdmin->id}");
        $revHistResp->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.decision', 'REJECTED')
            ->assertJsonPath('data.0.reward_status', 'NOT_ELIGIBLE')
            ->assertJsonPath('data.0.flags.0', 'PHOTO_REUSED')
            ->assertJsonPath('data.0.rule_results.0.rule', 'R4_PHOTO_UNIQUE');

        $signedUrl = $revHistResp->json('data.0.evidence.0.signed_url');
        $this->assertNotEmpty($signedUrl);
        $this->assertStringContainsString('signature=', $signedUrl);
        $this->assertStringNotContainsString('089911223344', $revHistResp->getContent());
        $this->assertStringNotContainsString('1301998877', $revHistResp->getContent());

        // 4. Uji halaman web Tab Riwayat & Detail Review bersifat read-only (tanpa tombol ubah/hapus)
        $auditWebResp = $this->actingAs($reviewOnlyAdmin, 'web')
            ->get("/admin/feeding?tab=audit&review_decision=REJECTED&review_spot_id={$spot->id}&review_volunteer=" . urlencode($this->student->name));
        $auditWebResp->assertStatus(200)
            ->assertSee('REF-M30-HIST')
            ->assertSee('Foto Duplikat')
            ->assertSee('Tidak Dapat Poin')
            ->assertSee('Lihat Detail')
            ->assertSee('name="review_volunteer"', false)
            ->assertDontSee('name="review_reviewer_id"', false)
            ->assertDontSee('PHOTO_REUSED')
            ->assertDontSee('Riwayat Lokasi Spot (Read-only)')
            ->assertDontSee('089911223344');

        $noMatchResp = $this->actingAs($reviewOnlyAdmin, 'web')
            ->get('/admin/feeding?tab=audit&review_volunteer=NamaYangTidakAdaXYZ');
        $noMatchResp->assertStatus(200)
            ->assertDontSee('REF-M30-HIST');

        $readOnlyDetailResp = $this->actingAs($reviewOnlyAdmin, 'web')
            ->get("/admin/feeding/reviews/{$activity->id}?from=audit");
        $readOnlyDetailResp->assertStatus(200)
            ->assertSee('Ringkasan Keputusan (Read-only)')
            ->assertSee('Kembali ke Riwayat')
            ->assertDontSee('Pengajuan ini sudah diputuskan dan bersifat read-only.')
            ->assertDontSee('id="reviewDecisionForm"', false);
    }

    public function test_flagged_red_review_rows_detail_reason_banner_dynamic_points_and_appeal_flow(): void
    {
        DB::table('point_rules')->updateOrInsert(
            ['rule_key' => 'feeding.verified'],
            [
                'id' => (string) Str::ulid(),
                'rule_key' => 'feeding.verified',
                'module' => 'FeedingSpot',
                'points' => 10,
                'daily_cap_count' => 3,
                'daily_cap_points' => 60,
                'description' => 'Aktivitas pemberian pakan terverifikasi',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
        DB::table('point_balances')->updateOrInsert(
            ['user_id' => $this->student->id],
            ['total_points' => 0, 'updated_at' => now()]
        );

        // 1. Buat aktivitas mencurigakan (PHOTO_SIMILAR + TIME_MISMATCH) dan aktivitas bersih (tanpa flag)
        $flaggedAct = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'feeding_record_ref' => 'REF-RED-FLAG-01',
            'user_id' => $this->student->id,
            'spot_id' => $this->activeSpot->id,
            'status' => 'UNDER_REVIEW',
            'reward_status' => 'PENDING',
            'potential_points' => 15,
            'flags' => ['PHOTO_SIMILAR', 'TIME_MISMATCH'],
            'scanned_at' => now()->subMinutes(15),
            'finalized_at' => now()->subMinutes(10),
        ]);
        FeedingRuleResult::create([
            'activity_id' => $flaggedAct->id,
            'rule' => 'R7_PHOTO_SIMILAR',
            'result' => 'REVIEW',
            'detail' => 'Foto terdeteksi sangat mirip secara visual (jarak pHash 2/64, ambang <= 8) dengan pengajuan REF-OLD-01.',
        ]);
        FeedingRuleResult::create([
            'activity_id' => $flaggedAct->id,
            'rule' => 'R8_EXIF_TIME_MATCH',
            'result' => 'REVIEW',
            'detail' => 'Jam pengambilan foto EXIF berselisih 45 menit dari waktu sesi (batas toleransi 15 menit).',
        ]);

        // 2. Antrean review web menandai baris merah (row-flagged) + badge peringatan, dan detail menampilkan alasan merah
        $queueWeb = $this->actingAs($this->spotAdmin, 'web')
            ->get('/admin/feeding?tab=reviews');
        $queueWeb->assertStatus(200)
            ->assertSee('REF-RED-FLAG-01')
            ->assertSee('class="row-flagged"', false)
            ->assertSee('Foto Mirip')
            ->assertSee('Waktu Foto Tidak Cocok');

        $detailWeb = $this->actingAs($this->spotAdmin, 'web')
            ->get("/admin/feeding/reviews/{$flaggedAct->id}");
        $detailWeb->assertStatus(200)
            ->assertSee('id="suspiciousReasonBanner"', false)
            ->assertSee('Perhatian: Ada Hal Mencurigakan')
            ->assertSee('Foto Mirip')
            ->assertSee('Waktu Foto Tidak Cocok')
            ->assertSee('berselisih 45 menit')
            ->assertDontSee('pHash')
            ->assertDontSee('EXIF')
            ->assertDontSee('PHOTO_SIMILAR')
            ->assertDontSee('TIME_MISMATCH');

        // 3. Reviewer menolak -> relawan mengajukan banding (AFS-12) -> reviewer menyetujui banding -> poin dinamis 5-20 masuk saldo
        $this->actingAs($this->spotAdmin, 'sanctum')
            ->postJson("/api/v1/admin/feeding/activities/{$flaggedAct->id}/review", [
                'decision' => 'REJECTED',
                'reason' => 'Foto dicurigai mirip dan jam EXIF tidak cocok',
            ])->assertStatus(200);

        // User lain ditolak 403 saat mencoba banding
        $otherUser = User::create([
            'id' => (string) Str::ulid(),
            'name' => 'Bukan Pemilik',
            'email' => 'notowner@student.telkomuniversity.ac.id',
            'password' => Hash::make('password'),
            'user_type' => 'MAHASISWA',
            'is_active' => true,
        ]);
        $this->actingAs($otherUser, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-appeal-403')
            ->postJson("/api/v1/feeding/activities/{$flaggedAct->id}/appeal", [
                'reason' => 'Mencoba banding milik orang lain',
            ])->assertStatus(403);

        // Validasi gagal alasan terlalu pendek (< 10 karakter) -> 422
        $this->actingAs($this->student, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-appeal-422')
            ->postJson("/api/v1/feeding/activities/{$flaggedAct->id}/appeal", [
                'reason' => 'Pendek',
            ])->assertStatus(422);

        // Sukses ajukan banding -> kembali ke UNDER_REVIEW dengan appeal_status PENDING
        $appealResp = $this->actingAs($this->student, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-appeal-ok-01')
            ->postJson("/api/v1/feeding/activities/{$flaggedAct->id}/appeal", [
                'reason' => 'Jam perangkat saya sebelumnya belum sinkron otomatis, foto ini diambil langsung di spot TULT.',
            ]);
        $appealResp->assertStatus(200)
            ->assertJsonPath('data.status', 'UNDER_REVIEW')
            ->assertJsonPath('data.appeal_status', 'PENDING');

        // Detail review kini menampilkan alasan banding relawan
        $this->actingAs($this->spotAdmin, 'web')
            ->get("/admin/feeding/reviews/{$flaggedAct->id}")
            ->assertStatus(200)
            ->assertSee('Pengajuan Banding Relawan')
            ->assertSee('Jam perangkat saya sebelumnya belum sinkron otomatis');

        // Reviewer menyetujui banding -> VERIFIED & poin dinamis 5-20 dikreditkan ke point_balances
        $approveAppeal = $this->actingAs($this->spotAdmin, 'sanctum')
            ->postJson("/api/v1/admin/feeding/activities/{$flaggedAct->id}/review", [
                'decision' => 'VERIFIED',
                'reason' => 'Banding diterima setelah verifikasi ulang bukti',
            ]);
        $approveAppeal->assertStatus(200)
            ->assertJsonPath('data.status', 'VERIFIED')
            ->assertJsonPath('data.reward_status', 'CREDITED');

        $awarded = (int) $approveAppeal->json('data.points_awarded');
        $this->assertGreaterThanOrEqual(5, $awarded);
        $this->assertLessThanOrEqual(20, $awarded);
        $this->assertEquals('APPROVED', $flaggedAct->fresh()->appeal_status);
        $this->assertEquals($awarded, (int) DB::table('point_balances')->where('user_id', $this->student->id)->value('total_points'));
    }

    public function test_multi_cat_per_spot_admin_and_full_e2e_qr_to_media_upload_review_flow(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');

        $cats = [];
        foreach (['Oyen Multi', 'Miko Multi', 'Luna Multi'] as $idx => $name) {
            $cats[] = \App\Modules\Cat\Models\Cat::create([
                'id' => (string) Str::ulid(),
                'unique_code' => 'CMULTI0' . ($idx + 1),
                'name' => $name,
                'color_pattern' => 'Orange Tabby',
                'presence_status' => 'ON_CAMPUS',
                'health_status' => 'HEALTHY',
                'adoption_status' => 'UNREVIEWED',
                'verification_status' => 'VERIFIED',
            ]);
        }

        // 1. Admin web membuat spot baru dengan 2 kucing sekaligus (cat_ids[])
        $this->actingAs($this->spotAdmin, 'web')
            ->post('/admin/feeding/spots', [
                'name' => 'Spot Multi Kucing TULT',
                'latitude' => -6.9693500,
                'longitude' => 107.6282000,
                'status' => 'ACTIVE',
                'cats_submitted' => '1',
                'cat_ids' => [$cats[0]->id, $cats[1]->id],
            ])
            ->assertRedirect();

        $spot = FeedingSpot::where('name', 'Spot Multi Kucing TULT')->firstOrFail();
        $this->assertCount(2, $spot->cats()->get());

        // 2. Tambah kucing ke-3 langsung dari tabel admin (add_cat_id) tanpa menimpa 2 kucing sebelumnya
        $addThirdResp = $this->actingAs($this->spotAdmin, 'web')
            ->postJson("/admin/feeding/spots/{$spot->id}/cats", [
                'add_cat_id' => $cats[2]->id,
            ]);
        $addThirdResp->assertStatus(200)
            ->assertJsonPath('data.cats_count', 3);

        // 3. Lepas 1 kucing -> tersisa 2 kucing, lalu edit spot sinkron kembali ke 3 kucing
        $this->actingAs($this->spotAdmin, 'web')
            ->postJson("/admin/feeding/spots/{$spot->id}/cats/{$cats[1]->id}/detach")
            ->assertStatus(200)
            ->assertJsonPath('data.cats_count', 2);

        $this->actingAs($this->spotAdmin, 'web')
            ->post("/admin/feeding/spots/{$spot->id}/update", [
                'name' => 'Spot Multi Kucing TULT',
                'cats_submitted' => '1',
                'cat_ids' => [$cats[0]->id, $cats[1]->id, $cats[2]->id],
            ])
            ->assertRedirect();
        $this->assertCount(3, $spot->fresh()->cats()->get());

        // 4. Halaman Web Admin menampilkan semua 3 chip kucing & API publik mengembalikan seluruh 3 kucing
        $this->actingAs($this->spotAdmin, 'web')
            ->get('/admin/feeding?tab=spots')
            ->assertStatus(200)
            ->assertSee('Oyen Multi')
            ->assertSee('Miko Multi')
            ->assertSee('Luna Multi')
            ->assertSee('Bisa Pilih Lebih dari 1');

        $publicList = $this->getJson('/api/v1/feeding/spots');
        $publicList->assertStatus(200);
        $listedSpot = collect($publicList->json('data'))->firstWhere('id', $spot->id);
        $this->assertNotNull($listedSpot);
        $this->assertCount(3, $listedSpot['cats']);

        $publicDetail = $this->getJson("/api/v1/feeding/spots/{$spot->id}");
        $publicDetail->assertStatus(200)
            ->assertJsonCount(3, 'data.cats');

        // 5. E2E penuh identik alur Flutter Live:
        //    Scan QR hasil generate Admin (MTP1.S.<qr_token>) -> intent -> POST /api/v1/media (local disk!) -> finalize -> review ACC -> poin masuk
        $qrPayload = "MTP1.S.{$spot->qr_token}";

        $openResp = $this->actingAs($this->student, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-e2e-live-open')
            ->postJson('/api/v1/feeding/activities', ['qr_token' => $qrPayload]);
        $openResp->assertStatus(201)
            ->assertJsonPath('data.spot_id', $spot->id)
            ->assertJsonCount(3, 'data.spot.cats');

        $activityId = $openResp->json('data.activity_id');

        $this->actingAs($this->student, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-e2e-live-intent')
            ->postJson("/api/v1/feeding/activities/{$activityId}/intent")
            ->assertStatus(200);

        $jpegBytes = "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x01\x00H\x00H\x00\x00\xFF\xDA\x00\x08\x01\x01\x00\x00\x3F\x00"
            . str_repeat("\x5A\xA5\x3C\xC3", 64) . "\xFF\xD9";
        $proofFile = \Illuminate\Http\UploadedFile::fake()->createWithContent('feeding-e2e.jpg', $jpegBytes);

        $uploadResp = $this->actingAs($this->student, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-e2e-live-media')
            ->post('/api/v1/media', [
                'purpose' => 'feeding_proof',
                'file' => $proofFile,
            ], ['Accept' => 'application/json']);
        $uploadResp->assertStatus(201);
        $mediaId = $uploadResp->json('data.id');
        $this->assertNotEmpty($mediaId);
        $this->assertNotEmpty($uploadResp->json('data.url'));

        $finalizeResp = $this->actingAs($this->student, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-e2e-live-fin')
            ->postJson("/api/v1/feeding/activities/{$activityId}/finalize", [
                'media_ids' => [$mediaId],
                'food_type' => 'dry_food',
                'food_amount' => '1 mangkuk',
                'cat_id' => $cats[0]->id,
                'cat_code' => $cats[0]->unique_code,
                'notes' => 'E2E dari scan QR sampai upload media berhasil',
            ]);
        $finalizeResp->assertStatus(200)
            ->assertJsonPath('data.status', 'UNDER_REVIEW')
            ->assertJsonPath('data.reward_status', 'PENDING');

        DB::table('point_balances')->updateOrInsert(
            ['user_id' => $this->student->id],
            ['total_points' => 0, 'updated_at' => now()]
        );

        $approveResp = $this->actingAs($this->spotAdmin, 'sanctum')
            ->postJson("/api/v1/admin/feeding/activities/{$activityId}/review", [
                'decision' => 'VERIFIED',
                'reason' => 'Foto E2E valid di spot multi-kucing',
            ]);
        $approveResp->assertStatus(200)
            ->assertJsonPath('data.status', 'VERIFIED')
            ->assertJsonPath('data.reward_status', 'CREDITED');
        $pts = (int) $approveResp->json('data.points_awarded');
        $this->assertGreaterThanOrEqual(5, $pts);
        $this->assertLessThanOrEqual(20, $pts);
    }

    public function test_manual_admin_points_with_system_suggestion_max_cap_and_daily_quota(): void
    {
        $spot = FeedingSpot::create([
            'code' => 'SPOT-MAN-PTS',
            'name' => 'Spot Poin Manual Admin',
            'latitude' => -6.9735,
            'longitude' => 107.6305,
            'status' => 'ACTIVE',
            'qr_token' => 'qr-token-man-pts-' . Str::random(10),
        ]);

        $otherStudent = User::create([
            'name' => 'Relawan Lain',
            'email' => 'relawan.lain.' . Str::random(5) . '@student.telkomuniversity.ac.id',
            'password' => bcrypt('password'),
            'user_type' => 'MAHASISWA',
            'is_active' => true,
        ]);

        foreach ([$this->student, $otherStudent] as $u) {
            DB::table('point_balances')->updateOrInsert(
                ['user_id' => $u->id],
                ['total_points' => 0, 'updated_at' => now()]
            );
        }

        $createPending = function (User $user, string $ref) use ($spot): FeedingActivity {
            return FeedingActivity::create([
                'user_id' => $user->id,
                'spot_id' => $spot->id,
                'feeding_record_ref' => $ref,
                'status' => 'UNDER_REVIEW',
                'reward_status' => 'PENDING',
                'potential_points' => 12,
                'food_type' => 'dry_food',
                'food_amount' => '1 mangkuk',
                'scanned_at' => now()->subMinutes(10),
                'intent_confirmed_at' => now()->subMinutes(8),
                'finalized_at' => now()->subMinutes(5),
                'flags' => [],
            ]);
        };

        // 1. Halaman Detail Review menampilkan saran sistem + input poin manual (min 0, max 20)
        $act1 = $createPending($this->student, 'REF-MAN-01');
        $this->actingAs($this->spotAdmin, 'web')
            ->get("/admin/feeding/reviews/{$act1->id}")
            ->assertStatus(200)
            ->assertSee('Poin Diberikan')
            ->assertSee('Saran sistem:')
            ->assertSee('name="points"', false)
            ->assertSee('min="0"', false)
            ->assertSee('max="20"', false);

        // 2. Admin menyetujui via Web dengan poin manual 3 (di bawah batas min lama 5 — diizinkan karena hanya pakai batas max!)
        $this->actingAs($this->spotAdmin, 'web')
            ->post("/admin/feeding/activities/{$act1->id}/review", [
                'decision' => 'VERIFIED',
                'points' => 3,
                'reason' => 'Pakan sedikit tapi valid, diberi 3 poin manual',
            ])
            ->assertRedirect();

        $act1->refresh();
        $this->assertSame('VERIFIED', $act1->status);
        $this->assertSame('CREDITED', $act1->reward_status);
        $this->assertSame(3, (int) ($act1->reward_snapshot['points_awarded'] ?? -1));
        $this->assertTrue((bool) ($act1->reward_snapshot['points_overridden'] ?? false));
        $this->assertGreaterThan(0, (int) ($act1->reward_snapshot['suggested_points'] ?? 0));
        $this->assertSame(3, (int) DB::table('point_balances')->where('user_id', $this->student->id)->value('total_points'));

        // 3. Validasi menolak poin > max_points (25 > 20) dan poin negatif (-1)
        $act2 = $createPending($this->student, 'REF-MAN-02');
        $this->actingAs($this->spotAdmin, 'sanctum')
            ->postJson("/api/v1/admin/feeding/activities/{$act2->id}/review", [
                'decision' => 'VERIFIED',
                'points' => 25,
                'reason' => 'Melebihi batas maks',
            ])
            ->assertStatus(422);

        $this->actingAs($this->spotAdmin, 'sanctum')
            ->postJson("/api/v1/admin/feeding/activities/{$act2->id}/review", [
                'decision' => 'VERIFIED',
                'points' => -1,
                'reason' => 'Negatif tidak valid',
            ])
            ->assertStatus(422);

        // 4. Admin menyetujui dengan 0 poin manual (diizinkan, status VERIFIED, reward NOT_ELIGIBLE)
        $this->actingAs($this->spotAdmin, 'sanctum')
            ->postJson("/api/v1/admin/feeding/activities/{$act2->id}/review", [
                'decision' => 'VERIFIED',
                'points' => 0,
                'reason' => 'Disetujui tanpa pemberian poin tambahan',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'VERIFIED')
            ->assertJsonPath('data.reward_status', 'NOT_ELIGIBLE')
            ->assertJsonPath('data.points_awarded', 0);

        // 5. Pengajuan ke-3 hari ini untuk student -> disetujui dengan poin manual 20 (tepat batas max)
        $act3 = $createPending($this->student, 'REF-MAN-03');
        $this->actingAs($this->spotAdmin, 'sanctum')
            ->postJson("/api/v1/admin/feeding/activities/{$act3->id}/review", [
                'decision' => 'VERIFIED',
                'points' => 20,
                'reason' => 'Pakan sangat lengkap dan bersih',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.points_awarded', 20);
        $this->assertSame(23, (int) DB::table('point_balances')->where('user_id', $this->student->id)->value('total_points'));

        // 6. Pengajuan ke-4 hari ini untuk student yang sama -> kuota 3x/hari per user tetap membatasi ke 0 poin
        $act4 = $createPending($this->student, 'REF-MAN-04');
        $this->actingAs($this->spotAdmin, 'web')
            ->get("/admin/feeding/reviews/{$act4->id}")
            ->assertStatus(200)
            ->assertSee('Kuota 3x/hari relawan sudah terpenuhi');

        $this->actingAs($this->spotAdmin, 'sanctum')
            ->postJson("/api/v1/admin/feeding/activities/{$act4->id}/review", [
                'decision' => 'VERIFIED',
                'points' => 15,
                'reason' => 'Pengajuan ke-4 tetap kena cap harian 3x',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'VERIFIED')
            ->assertJsonPath('data.points_awarded', 0)
            ->assertJsonPath('data.reward_capped', true);

        // 7. User berbeda pada hari yang sama tetap punya kuota 3x/hari sendiri dan menerima poin manual 18
        $actOther = $createPending($otherStudent, 'REF-MAN-OTHER-01');
        $this->actingAs($this->spotAdmin, 'sanctum')
            ->postJson("/api/v1/admin/feeding/activities/{$actOther->id}/review", [
                'decision' => 'VERIFIED',
                'points' => 18,
                'reason' => 'Relawan lain masih punya kuota harian sendiri',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.points_awarded', 18)
            ->assertJsonPath('data.reward_capped', false);
        $this->assertSame(18, (int) DB::table('point_balances')->where('user_id', $otherStudent->id)->value('total_points'));
    }

    public function test_heatmap_recency_colors_green_3h_yellow_6h_and_red_over_6h(): void
    {
        $spotGreen = FeedingSpot::create([
            'code' => 'SPOT-HM-GREEN',
            'name' => 'Spot Heatmap Hijau',
            'latitude' => -6.9731,
            'longitude' => 107.6301,
            'status' => 'ACTIVE',
            'qr_token' => 'qr-hm-green-' . Str::random(8),
        ]);
        $spotYellow = FeedingSpot::create([
            'code' => 'SPOT-HM-YELLOW',
            'name' => 'Spot Heatmap Kuning',
            'latitude' => -6.9732,
            'longitude' => 107.6302,
            'status' => 'ACTIVE',
            'qr_token' => 'qr-hm-yellow-' . Str::random(8),
        ]);
        $spotRed = FeedingSpot::create([
            'code' => 'SPOT-HM-RED',
            'name' => 'Spot Heatmap Merah',
            'latitude' => -6.9733,
            'longitude' => 107.6303,
            'status' => 'ACTIVE',
            'qr_token' => 'qr-hm-red-' . Str::random(8),
        ]);

        // Spot Hijau: 1 kali 1 jam lalu -> GREEN
        FeedingActivity::create([
            'user_id' => $this->student->id,
            'spot_id' => $spotGreen->id,
            'feeding_record_ref' => 'REF-HM-G1',
            'status' => 'VERIFIED',
            'reward_status' => 'CREDITED',
            'food_type' => 'dry_food',
            'scanned_at' => now()->subHours(1)->subMinutes(5),
            'finalized_at' => now()->subHours(1),
        ]);

        // Spot Kuning: terakhir 4 jam lalu -> YELLOW
        FeedingActivity::create([
            'user_id' => $this->student->id,
            'spot_id' => $spotYellow->id,
            'feeding_record_ref' => 'REF-HM-Y1',
            'status' => 'VERIFIED',
            'reward_status' => 'CREDITED',
            'food_type' => 'dry_food',
            'scanned_at' => now()->subHours(4)->subMinutes(5),
            'finalized_at' => now()->subHours(4),
        ]);

        // Spot Merah: meski diberi makan 3 kali sekaligus, terakhir 7 jam lalu -> tetap RED!
        foreach ([1, 2, 3] as $idx) {
            FeedingActivity::create([
                'user_id' => $this->student->id,
                'spot_id' => $spotRed->id,
                'feeding_record_ref' => "REF-HM-R{$idx}",
                'status' => 'VERIFIED',
                'reward_status' => 'CREDITED',
                'food_type' => 'dry_food',
                'scanned_at' => now()->subHours(7)->subMinutes(10 + $idx),
                'finalized_at' => now()->subHours(7)->subMinutes($idx),
            ]);
        }

        $resp = $this->getJson('/api/v1/feeding/heatmap');
        $resp->assertStatus(200);
        $items = collect($resp->json('data'))->keyBy('spot_id');

        $this->assertSame('GREEN', $items[$spotGreen->id]['heatmap_level']);
        $this->assertSame('YELLOW', $items[$spotYellow->id]['heatmap_level']);
        $this->assertSame('RED', $items[$spotRed->id]['heatmap_level']);
    }

    public function test_backend_sync_dynamic_potential_points_location_fields_and_api_campus_boundary(): void
    {
        // 1. Endpoint API admin spot menolak koordinat di luar batas kampus Telkom University (422)
        $this->actingAs($this->spotAdmin, 'sanctum')
            ->postJson('/api/v1/admin/feeding/spots', [
                'code' => 'SPOT-OUTSIDE-API',
                'name' => 'Spot Luar Kampus',
                'latitude' => -6.9600000,
                'longitude' => 107.6100000,
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'OUTSIDE_CAMPUS_BOUNDARY');

        // PATCH parsial (hanya latitude atau keduanya di luar kampus) juga ditolak 422
        $this->actingAs($this->spotAdmin, 'sanctum')
            ->patchJson("/api/v1/admin/feeding/spots/{$this->activeSpot->id}", [
                'latitude' => -6.9500000,
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'OUTSIDE_CAMPUS_BOUNDARY');

        // 2. Endpoint publik spots, detail, dan heatmap selalu mengirim location_name & location_number
        $this->getJson('/api/v1/feeding/spots')
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'code', 'name', 'location_name', 'location_number'],
                ],
            ]);

        $this->getJson("/api/v1/feeding/spots/{$this->activeSpot->id}")
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => ['id', 'code', 'name', 'location_name', 'location_number'],
            ]);

        $this->getJson('/api/v1/feeding/heatmap')
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    '*' => ['spot_id', 'code', 'name', 'location_name', 'location_number'],
                ],
            ]);

        // 3. startSession, confirmIntent, finalizeSession (dan replay), serta myActivities mengirim potential_points dinamis
        FeedingSetting::updateMany(['base_points' => 12], $this->spotAdmin);

        $startResp = $this->actingAs($this->student, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-sync-start-01')
            ->postJson('/api/v1/feeding/activities', [
                'qr_token' => "MTP1.S.{$this->activeSpot->qr_token}",
            ]);

        $startResp->assertStatus(201)
            ->assertJsonPath('data.reward_status', 'PENDING')
            ->assertJsonPath('data.reward_capped', false)
            ->assertJsonStructure([
                'data' => [
                    'activity_id',
                    'potential_points',
                    'reward_status',
                    'reward_capped',
                    'spot' => ['id', 'location_name', 'location_number'],
                ],
            ]);

        $activityId = $startResp->json('data.activity_id');
        $startPotential = (int) $startResp->json('data.potential_points');
        // Dengan base_p0 = 12 dan spot belum diberi makan hari ini (Sp=1, St=1, Sq=0), nilai tidak boleh hardcode 10
        $this->assertGreaterThan(10, $startPotential);
        $this->assertLessThanOrEqual(20, $startPotential);

        $intentResp = $this->actingAs($this->student, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-sync-intent-01')
            ->postJson("/api/v1/feeding/activities/{$activityId}/intent");

        $intentResp->assertStatus(200)
            ->assertJsonPath('data.potential_points', $startPotential)
            ->assertJsonPath('data.reward_status', 'PENDING');

        $mediaId = $this->createMediaRecord($this->student, hash('sha256', 'sync-proof-1'));

        $finalResp = $this->actingAs($this->student, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-sync-final-01')
            ->postJson("/api/v1/feeding/activities/{$activityId}/finalize", [
                'media_ids' => [$mediaId],
                'food_type' => 'dry_food',
                'food_amount' => '1 mangkuk',
            ]);

        $finalResp->assertStatus(200)
            ->assertJsonPath('data.status', 'UNDER_REVIEW')
            ->assertJsonPath('data.points_awarded', 0);

        $finalPotential = (int) $finalResp->json('data.potential_points');
        $this->assertGreaterThan(10, $finalPotential);

        // Replay finalize (idempotency key baru terhadap aktivitas yang sudah difinalisasi) tetap mengembalikan potential_points dan points_awarded = 0
        $replayResp = $this->actingAs($this->student, 'sanctum')
            ->withHeader('Idempotency-Key', 'idem-sync-final-replay-02')
            ->postJson("/api/v1/feeding/activities/{$activityId}/finalize", [
                'media_ids' => [$mediaId],
                'food_type' => 'dry_food',
                'food_amount' => '1 mangkuk',
            ]);

        $replayResp->assertStatus(200)
            ->assertJsonPath('data.is_replay', true)
            ->assertJsonPath('data.points_awarded', 0)
            ->assertJsonPath('data.potential_points', $finalPotential)
            ->assertJsonPath('data.food_type', 'dry_food')
            ->assertJsonPath('data.food_amount', '1 mangkuk');

        // myActivities menyertakan potential_points, cat_id, & spot.location_name/location_number
        $mineResp = $this->actingAs($this->student, 'sanctum')
            ->getJson('/api/v1/feeding/activities/mine');

        $mineResp->assertStatus(200);
        $mineItem = collect($mineResp->json('data'))->firstWhere('id', $activityId);
        $this->assertNotNull($mineItem);
        $this->assertArrayHasKey('cat_id', $mineItem);
        $this->assertSame($finalPotential, (int) $mineItem['potential_points']);
        $this->assertNotEmpty($mineItem['spot']['location_name']);
        $this->assertNotNull($mineItem['spot']['location_number']);
    }

    public function test_user_can_persist_and_remove_favorite_spots_with_isolation(): void
    {
        // 1. Belum login ditolak (401)
        $this->getJson('/api/v1/feeding/favorites')->assertStatus(401);
        $this->postJson("/api/v1/feeding/spots/{$this->activeSpot->id}/favorite")->assertStatus(401);
        $this->deleteJson("/api/v1/feeding/spots/{$this->activeSpot->id}/favorite")->assertStatus(401);

        // 2. Spot nonaktif / tidak ada ditolak (404)
        $this->actingAs($this->student, 'sanctum')
            ->postJson("/api/v1/feeding/spots/{$this->inactiveSpot->id}/favorite")
            ->assertStatus(404)
            ->assertJsonPath('code', 'SPOT_NOT_FOUND');

        $this->actingAs($this->student, 'sanctum')
            ->postJson('/api/v1/feeding/spots/01NONEXISTENTSPOT0000000000/favorite')
            ->assertStatus(404);

        // 3. Tambah favorit (termasuk idempoten jika dipanggil dua kali)
        $this->actingAs($this->student, 'sanctum')
            ->postJson("/api/v1/feeding/spots/{$this->activeSpot->id}/favorite")
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.is_favorite', true);

        $this->actingAs($this->student, 'sanctum')
            ->postJson("/api/v1/feeding/spots/{$this->activeSpot->id}/favorite")
            ->assertStatus(200);

        $this->assertSame(
            1,
            DB::table('feeding_spot_favorites')
                ->where('user_id', $this->student->id)
                ->where('spot_id', $this->activeSpot->id)
                ->count()
        );

        $this->actingAs($this->student, 'sanctum')
            ->getJson('/api/v1/feeding/favorites')
            ->assertStatus(200)
            ->assertJsonPath('data', [$this->activeSpot->id]);

        // 4. Isolasi lintas pengguna
        $this->actingAs($this->spotAdmin, 'sanctum')
            ->getJson('/api/v1/feeding/favorites')
            ->assertStatus(200)
            ->assertJsonPath('data', []);

        $this->actingAs($this->spotAdmin, 'sanctum')
            ->deleteJson("/api/v1/feeding/spots/{$this->activeSpot->id}/favorite")
            ->assertStatus(200);

        $this->assertDatabaseHas('feeding_spot_favorites', [
            'user_id' => $this->student->id,
            'spot_id' => $this->activeSpot->id,
        ]);

        // 5. Hapus favorit & replay idempoten
        $this->actingAs($this->student, 'sanctum')
            ->deleteJson("/api/v1/feeding/spots/{$this->activeSpot->id}/favorite")
            ->assertStatus(200)
            ->assertJsonPath('data.is_favorite', false);

        $this->actingAs($this->student, 'sanctum')
            ->deleteJson("/api/v1/feeding/spots/{$this->activeSpot->id}/favorite")
            ->assertStatus(200);

        $this->actingAs($this->student, 'sanctum')
            ->getJson('/api/v1/feeding/favorites')
            ->assertStatus(200)
            ->assertJsonPath('data', []);
    }

    public function test_review_queue_oldest_first_risk_filter_and_table_pagination(): void
    {
        $cleanOlder = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'feeding_record_ref' => 'REF-FLT-OLD-CLEAN',
            'user_id' => $this->student->id,
            'spot_id' => $this->activeSpot->id,
            'location_lat' => (float) $this->activeSpot->latitude,
            'location_lng' => (float) $this->activeSpot->longitude,
            'status' => 'UNDER_REVIEW',
            'reward_status' => 'PENDING',
            'potential_points' => 10,
            'flags' => ['RANDOM_SAMPLE'],
            'food_type' => 'dry_food',
            'food_amount' => '1 mangkuk',
            'scanned_at' => now()->subHours(5),
            'finalized_at' => now()->subHours(4),
        ]);

        $suspiciousMid = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'feeding_record_ref' => 'REF-FLT-MID-SUSP',
            'user_id' => $this->student->id,
            'spot_id' => $this->activeSpot->id,
            'location_lat' => (float) $this->activeSpot->latitude,
            'location_lng' => (float) $this->activeSpot->longitude,
            'status' => 'UNDER_REVIEW',
            'reward_status' => 'PENDING',
            'potential_points' => 10,
            'flags' => ['PHOTO_REUSED'],
            'food_type' => 'dry_food',
            'food_amount' => '1 mangkuk',
            'scanned_at' => now()->subHours(3),
            'finalized_at' => now()->subHours(2),
        ]);

        $cleanNewer = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'feeding_record_ref' => 'REF-FLT-NEW-CLEAN',
            'user_id' => $this->student->id,
            'spot_id' => $this->activeSpot->id,
            'location_lat' => (float) $this->activeSpot->latitude,
            'location_lng' => (float) $this->activeSpot->longitude,
            'status' => 'UNDER_REVIEW',
            'reward_status' => 'PENDING',
            'potential_points' => 10,
            'flags' => [],
            'food_type' => 'wet_food',
            'food_amount' => '1 sachet',
            'scanned_at' => now()->subMinutes(20),
            'finalized_at' => now()->subMinutes(10),
        ]);

        // 1. Default: terlama lebih dulu
        $this->actingAs($this->spotAdmin, 'web')
            ->get('/admin/feeding?tab=reviews')
            ->assertStatus(200)
            ->assertSeeInOrder(['REF-FLT-OLD-CLEAN', 'REF-FLT-MID-SUSP', 'REF-FLT-NEW-CLEAN']);

        // 2. Filter Mencurigakan saja
        $this->actingAs($this->spotAdmin, 'web')
            ->get('/admin/feeding?tab=reviews&review_risk=suspicious')
            ->assertStatus(200)
            ->assertSee('REF-FLT-MID-SUSP')
            ->assertDontSee('REF-FLT-OLD-CLEAN')
            ->assertDontSee('REF-FLT-NEW-CLEAN');

        // 3. Filter Tidak Mencurigakan saja (tetap terlama lebih dulu)
        $this->actingAs($this->spotAdmin, 'web')
            ->get('/admin/feeding?tab=reviews&review_risk=normal')
            ->assertStatus(200)
            ->assertSeeInOrder(['REF-FLT-OLD-CLEAN', 'REF-FLT-NEW-CLEAN'])
            ->assertDontSee('REF-FLT-MID-SUSP');

        // 4. Paginasi per halaman di Antrean Review & Tab Audit
        $this->actingAs($this->spotAdmin, 'web')
            ->get('/admin/feeding?tab=reviews&review_per_page=5&review_page=1')
            ->assertStatus(200)
            ->assertSee('Menampilkan');

        $this->actingAs($this->spotAdmin, 'web')
            ->get('/admin/feeding?tab=audit&audit_per_page=5&spot_history_page=1&review_history_page=1')
            ->assertStatus(200);

        // 5. API review-queue juga mendukung filter risk & paginasi opsional
        $this->actingAs($this->spotAdmin, 'sanctum')
            ->getJson('/api/v1/admin/feeding/review-queue?risk=suspicious&per_page=5')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.feeding_record_ref', 'REF-FLT-MID-SUSP');
    }

    public function test_soft_deleted_cats_are_excluded_from_spot_picker_and_attach_and_scan_resolver_is_case_insensitive(): void
    {
        $deletedCat = \App\Modules\Cat\Models\Cat::create([
            'id' => (string) Str::ulid(),
            'unique_code' => 'CDEL99',
            'name' => 'Kucing Arsip Terhapus',
            'presence_status' => 'ON_CAMPUS',
            'health_status' => 'HEALTHY',
            'adoption_status' => 'UNREVIEWED',
            'verification_status' => 'VERIFIED',
        ]);
        $deletedCat->delete();

        $this->actingAs($this->spotAdmin, 'web')
            ->get('/admin/feeding?tab=spots')
            ->assertStatus(200)
            ->assertDontSee('Kucing Arsip Terhapus');

        $this->actingAs($this->spotAdmin, 'sanctum')
            ->postJson("/api/v1/admin/feeding/spots/{$this->activeSpot->id}/cats", [
                'cat_ids' => [$deletedCat->id],
            ])
            ->assertStatus(422);

        $this->actingAs($this->student, 'sanctum')
            ->getJson('/api/v1/scan/resolve?code=' . strtolower($this->activeSpot->code))
            ->assertStatus(200)
            ->assertJsonPath('data.type', 'spot')
            ->assertJsonPath('data.id', $this->activeSpot->id);
    }

    public function test_verified_activity_does_not_expose_rejection_reason_and_mine_requires_auth(): void
    {
        $this->getJson('/api/v1/feeding/activities/mine')->assertStatus(401);

        $verified = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'feeding_record_ref' => 'REF-VER-NOREJ',
            'user_id' => $this->student->id,
            'spot_id' => $this->activeSpot->id,
            'location_lat' => (float) $this->activeSpot->latitude,
            'location_lng' => (float) $this->activeSpot->longitude,
            'status' => 'VERIFIED',
            'reward_status' => 'CREDITED',
            'potential_points' => 10,
            'reward_snapshot' => [
                'points_awarded' => 10,
                'rejection_reason' => 'Catatan lama sebelum banding',
            ],
            'food_type' => 'dry_food',
            'scanned_at' => now()->subHour(),
            'finalized_at' => now()->subMinutes(50),
        ]);

        \App\Modules\FeedingSpot\Models\FeedingReview::create([
            'id' => (string) Str::ulid(),
            'activity_id' => $verified->id,
            'reviewer_id' => $this->spotAdmin->id,
            'decision' => 'VERIFIED',
            'reason' => 'Bukti mangkuk terlihat jelas.',
        ]);

        $response = $this->actingAs($this->student, 'sanctum')
            ->getJson('/api/v1/feeding/activities/mine')
            ->assertStatus(200);

        $row = collect($response->json('data'))->firstWhere('id', $verified->id);
        $this->assertNotNull($row);
        $this->assertNull($row['rejection_reason']);
    }

    public function test_public_spot_share_page_renders_open_graph_metadata_and_blocks_inactive_spots(): void
    {
        $cat = \App\Modules\Cat\Models\Cat::create([
            'id' => (string) Str::ulid(),
            'unique_code' => 'CAT-SHARE-01',
            'name' => 'Oyen Share',
            'gender' => 'MALE',
            'age_group' => 'ADULT',
            'presence_status' => 'ON_CAMPUS',
            'health_status' => 'HEALTHY',
            'adoption_status' => 'UNREVIEWED',
            'verification_status' => 'VERIFIED',
        ]);
        $this->activeSpot->cats()->attach($cat->id);

        $response = $this->get('/spots/' . strtolower($this->activeSpot->code));

        $response->assertStatus(200)
            ->assertSee('property="og:title"', false)
            ->assertSee('property="og:description"', false)
            ->assertSee('property="og:image"', false)
            ->assertSee('name="twitter:card" content="summary_large_image"', false)
            ->assertSee($this->activeSpot->name)
            ->assertSee('Oyen Share')
            ->assertSee('google.com/maps/search', false)
            ->assertDontSee($this->activeSpot->qr_token);

        $inactiveSpot = FeedingSpot::create([
            'id' => (string) Str::ulid(),
            'code' => 'SPOT-INACTIVE-SHARE',
            'name' => 'Spot Nonaktif Share',
            'latitude' => -6.9731000,
            'longitude' => 107.6305000,
            'qr_token' => 'TOKEN_INACTIVE_SHARE_999',
            'status' => 'INACTIVE',
        ]);

        $this->get('/spots/' . $inactiveSpot->code)->assertStatus(404);
    }

    public function test_my_activities_excludes_unsubmitted_draft_and_expired_by_default(): void
    {
        $draft = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'feeding_record_ref' => 'REF-DRAFT-HIDDEN',
            'user_id' => $this->student->id,
            'spot_id' => $this->activeSpot->id,
            'location_lat' => (float) $this->activeSpot->latitude,
            'location_lng' => (float) $this->activeSpot->longitude,
            'status' => 'DRAFT',
            'reward_status' => 'PENDING',
            'scanned_at' => now()->subMinutes(2),
            'finalized_at' => null,
        ]);

        $expired = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'feeding_record_ref' => 'REF-EXP-HIDDEN',
            'user_id' => $this->student->id,
            'spot_id' => $this->activeSpot->id,
            'location_lat' => (float) $this->activeSpot->latitude,
            'location_lng' => (float) $this->activeSpot->longitude,
            'status' => 'EXPIRED',
            'reward_status' => 'NOT_ELIGIBLE',
            'scanned_at' => now()->subHours(2),
            'finalized_at' => null,
        ]);

        $submitted = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'feeding_record_ref' => 'REF-UNDER-REVIEW-SHOWN',
            'user_id' => $this->student->id,
            'spot_id' => $this->activeSpot->id,
            'location_lat' => (float) $this->activeSpot->latitude,
            'location_lng' => (float) $this->activeSpot->longitude,
            'status' => 'UNDER_REVIEW',
            'reward_status' => 'PENDING',
            'scanned_at' => now()->subMinutes(10),
            'finalized_at' => now()->subMinutes(8),
        ]);

        $response = $this->actingAs($this->student, 'sanctum')
            ->getJson('/api/v1/feeding/activities/mine')
            ->assertStatus(200);

        $ids = collect($response->json('data'))->pluck('id')->all();
        $this->assertContains($submitted->id, $ids);
        $this->assertNotContains($draft->id, $ids);
        $this->assertNotContains($expired->id, $ids);

        // Explicit filter still works when requested
        $draftFilterResp = $this->actingAs($this->student, 'sanctum')
            ->getJson('/api/v1/feeding/activities/mine?status=DRAFT')
            ->assertStatus(200);
        $this->assertContains($draft->id, collect($draftFilterResp->json('data'))->pluck('id')->all());
    }
}
