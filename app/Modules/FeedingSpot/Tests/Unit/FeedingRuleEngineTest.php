<?php

namespace App\Modules\FeedingSpot\Tests\Unit;

use App\Models\User;
use App\Modules\FeedingSpot\Database\Seeders\FeedingSettingSeeder;
use App\Modules\FeedingSpot\Models\FeedingActivity;
use App\Modules\FeedingSpot\Models\FeedingEvidence;
use App\Modules\FeedingSpot\Models\FeedingRuleResult;
use App\Modules\FeedingSpot\Models\FeedingSpot;
use App\Modules\FeedingSpot\Services\FeedingRuleEngine;
use App\Modules\FeedingSpot\Services\ImageForensicsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class FeedingRuleEngineTest extends TestCase
{
    use RefreshDatabase;

    private FeedingSpot $spot;
    private FeedingSpot $otherSpot;
    private User $trustedUser;
    private User $newUser;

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

        $this->seed(FeedingSettingSeeder::class);

        $this->spot = FeedingSpot::create([
            'id' => (string) Str::ulid(),
            'code' => 'FS-UNIT-01',
            'name' => 'Spot Unit Test TULT',
            'latitude' => -6.9732000,
            'longitude' => 107.6304000,
            'qr_token' => 'UNITSPOTTOKEN01',
            'status' => 'ACTIVE',
        ]);

        $this->otherSpot = FeedingSpot::create([
            'id' => (string) Str::ulid(),
            'code' => 'FS-UNIT-02',
            'name' => 'Spot Unit Test GKU',
            'latitude' => -6.9742000,
            'longitude' => 107.6314000,
            'qr_token' => 'UNITSPOTTOKEN02',
            'status' => 'ACTIVE',
        ]);

        $this->newUser = User::create([
            'id' => (string) Str::ulid(),
            'name' => 'Mahasiswa Baru',
            'email' => 'new@student.telkomuniversity.ac.id',
            'password' => Hash::make('password'),
            'user_type' => 'MAHASISWA',
            'is_active' => true,
        ]);

        $this->trustedUser = User::create([
            'id' => (string) Str::ulid(),
            'name' => 'Mahasiswa Terpercaya',
            'email' => 'trusted@student.telkomuniversity.ac.id',
            'password' => Hash::make('password'),
            'user_type' => 'MAHASISWA',
            'is_active' => true,
        ]);
    }

    private function createMedia(User $user, string $hashSeed, ?string $rawBytes = null, string $ext = 'jpg'): string
    {
        $mediaId = (string) Str::ulid();
        $path = "media/feeding_proof/{$mediaId}.{$ext}";
        if ($rawBytes !== null) {
            Storage::disk('local')->put($path, $rawBytes);
        }

        DB::table('media_files')->insert([
            'id' => $mediaId,
            'owner_id' => $user->id,
            'purpose' => 'feeding_proof',
            'disk' => 'local',
            'path' => $path,
            'mime' => $ext === 'png' ? 'image/png' : 'image/jpeg',
            'size_bytes' => $rawBytes !== null ? strlen($rawBytes) : 100000,
            'sha256' => $rawBytes !== null ? hash('sha256', $rawBytes) : hash('sha256', $hashSeed),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $mediaId;
    }

    /**
     * Buat PNG RGB 16x16 valid secara pure-PHP dengan gradien terkontrol untuk uji pHash 64-bit.
     */
    private function buildSyntheticPng(int $brightnessOffset = 0): string
    {
        $w = 16;
        $h = 16;
        $raw = '';
        for ($y = 0; $y < $h; $y++) {
            $raw .= "\x00"; // filter none
            for ($x = 0; $x < $w; $x++) {
                $r = max(0, min(255, $x * 14 + $brightnessOffset));
                $g = max(0, min(255, $y * 14 + $brightnessOffset));
                $b = max(0, min(255, (($x + $y) * 7) + $brightnessOffset));
                $raw .= chr($r) . chr($g) . chr($b);
            }
        }
        $idat = gzcompress($raw);
        $chunk = static function (string $type, string $data): string {
            return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
        };
        $ihdr = pack('NNCCCCC', $w, $h, 8, 2, 0, 0, 0);

        return "\x89PNG\r\n\x1A\n" . $chunk('IHDR', $ihdr) . $chunk('IDAT', $idat) . $chunk('IEND', '');
    }

    /**
     * Buat JPEG minimal dengan segmen APP1 EXIF DateTimeOriginal untuk uji R8_EXIF_TIME_MATCH.
     */
    private function buildJpegWithExifDate(string $exifDateStr): string
    {
        $exifBody = "Exif\x00\x00II\x2A\x00\x08\x00\x00\x00\x01\x00\x32\x01\x02\x00\x14\x00\x00\x00\x1A\x00\x00\x00\x00\x00\x00\x00" . $exifDateStr . "\x00";
        $app1 = "\xFF\xE1" . pack('n', strlen($exifBody) + 2) . $exifBody;
        $sos = "\xFF\xDA\x00\x08\x01\x01\x00\x00\x3F\x00" . str_repeat("\x55\xAA\x33\xCC", 16);

        return "\xFF\xD8" . $app1 . $sos . "\xFF\xD9";
    }

    public function test_rule_engine_requires_human_validation_without_auto_acc_and_without_cooldown(): void
    {
        $engine = app(FeedingRuleEngine::class);

        $activity = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'user_id' => $this->trustedUser->id,
            'spot_id' => $this->spot->id,
            'status' => 'DRAFT',
            'scanned_at' => now()->subMinutes(5),
        ]);

        $mediaId = $this->createMedia($this->trustedUser, 'unit-unique-photo-1');
        $result = $engine->evaluateAndRecord($activity, [$mediaId]);

        // Wajib validasi manusia (tidak ada auto-VERIFIED), namun bebas flag merah
        $this->assertEquals('UNDER_REVIEW', $result['status']);
        $this->assertEmpty($result['flags']);
        $this->assertFalse(FeedingRuleEngine::hasSuspiciousFlags($result['flags']));

        $ruleNames = FeedingRuleResult::where('activity_id', $activity->id)->pluck('rule')->all();
        $this->assertEquals([
            'R1_QR_VALID',
            'R2_SESSION_TIMELY',
            'R4_PHOTO_UNIQUE',
            'R7_PHOTO_SIMILAR',
            'R8_EXIF_TIME_MATCH',
            'R8_RATE_LIMIT_OK',
        ], $ruleNames);
    }

    public function test_rule_engine_flags_exif_time_mismatch_phash_similar_and_rate_limit(): void
    {
        $engine = app(FeedingRuleEngine::class);

        // 1. Foto dengan EXIF 60 menit lebih lama dari waktu sesi -> flag TIME_MISMATCH
        $oldExifTime = now()->timezone('Asia/Jakarta')->subMinutes(60)->format('Y:m:d H:i:s');
        $jpegBytes = $this->buildJpegWithExifDate($oldExifTime);
        $exifMediaId = $this->createMedia($this->newUser, 'exif-seed', $jpegBytes, 'jpg');

        $exifAct = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'user_id' => $this->newUser->id,
            'spot_id' => $this->spot->id,
            'status' => 'DRAFT',
            'scanned_at' => now()->subMinutes(4),
            'intent_at' => now()->subMinutes(3),
        ]);
        $resExif = $engine->evaluateAndRecord($exifAct, [$exifMediaId]);
        $this->assertEquals('UNDER_REVIEW', $resExif['status']);
        $this->assertContains('TIME_MISMATCH', $resExif['flags']);
        $this->assertTrue(FeedingRuleEngine::hasSuspiciousFlags($resExif['flags']));

        // 2. Foto PNG mirip secara visual (byte & SHA-256 beda, tapi pHash Hamming <= 8) -> flag PHOTO_SIMILAR
        $pngA = $this->buildSyntheticPng(0);
        $pngB = $this->buildSyntheticPng(3); // sedikit lebih terang -> SHA-256 beda, pHash identik/sangat dekat
        $this->assertNotSame(hash('sha256', $pngA), hash('sha256', $pngB));

        $prevAct = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'feeding_record_ref' => 'AFS-PHASH-PREV-01',
            'user_id' => $this->trustedUser->id,
            'spot_id' => $this->otherSpot->id,
            'status' => 'VERIFIED',
            'scanned_at' => now()->subDays(1),
            'finalized_at' => now()->subDays(1),
        ]);
        $mediaA = $this->createMedia($this->trustedUser, 'png-a', $pngA, 'png');
        $forensics = new ImageForensicsService();
        $phashA = $forensics->computePerceptualHash(Storage::disk('local')->path("media/feeding_proof/{$mediaA}.png"));
        $this->assertNotNull($phashA);
        $this->assertSame(16, strlen($phashA));

        FeedingEvidence::create([
            'activity_id' => $prevAct->id,
            'media_id' => $mediaA,
            'captured_at' => now()->subDays(1),
            'sort_order' => 0,
            'phash' => $phashA,
        ]);

        $simAct = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'user_id' => $this->newUser->id,
            'spot_id' => $this->spot->id,
            'status' => 'DRAFT',
            'scanned_at' => now()->subMinutes(2),
        ]);
        $mediaB = $this->createMedia($this->newUser, 'png-b', $pngB, 'png');
        FeedingEvidence::create([
            'activity_id' => $simAct->id,
            'media_id' => $mediaB,
            'captured_at' => now(),
            'sort_order' => 0,
        ]);

        $resSim = $engine->evaluateAndRecord($simAct, [$mediaB]);
        $this->assertEquals('UNDER_REVIEW', $resSim['status']);
        $this->assertContains('PHOTO_SIMILAR', $resSim['flags']);
        $this->assertNotContains('PHOTO_REUSED', $resSim['flags']);
        $this->assertTrue(FeedingRuleEngine::hasSuspiciousFlags($resSim['flags']));

        // 3. Rate limit (>= 5 pengajuan hari ini) -> HIGH_DAILY_FREQUENCY
        for ($i = 0; $i < 5; $i++) {
            FeedingActivity::create([
                'id' => (string) Str::ulid(),
                'user_id' => $this->trustedUser->id,
                'spot_id' => $this->otherSpot->id,
                'status' => 'VERIFIED',
                'scanned_at' => now()->subMinutes(30),
                'finalized_at' => now(),
            ]);
        }

        $rateActivity = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'user_id' => $this->trustedUser->id,
            'spot_id' => $this->spot->id,
            'status' => 'DRAFT',
            'scanned_at' => now()->subMinutes(2),
        ]);
        $mRate = $this->createMedia($this->trustedUser, 'unit-rate-limit-photo');
        $resRate = $engine->evaluateAndRecord($rateActivity, [$mRate]);

        $this->assertEquals('UNDER_REVIEW', $resRate['status']);
        $this->assertContains('HIGH_DAILY_FREQUENCY', $resRate['flags']);
    }

    public function test_rule_engine_flags_photo_reused_for_review_and_rejects_expired_session(): void
    {
        $engine = app(FeedingRuleEngine::class);

        $existingActivity = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'user_id' => $this->trustedUser->id,
            'spot_id' => $this->otherSpot->id,
            'status' => 'VERIFIED',
            'scanned_at' => now()->subDays(1),
            'finalized_at' => now()->subDays(1),
        ]);
        $usedMedia = $this->createMedia($this->trustedUser, 'unit-reused-hash');
        FeedingEvidence::create([
            'activity_id' => $existingActivity->id,
            'media_id' => $usedMedia,
            'captured_at' => now()->subDays(1),
            'sort_order' => 0,
        ]);

        // 1. Foto duplikat SHA-256 dalam waktu sesi normal -> UNDER_REVIEW dengan flag PHOTO_REUSED
        $reusedPhotoActivity = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'user_id' => $this->trustedUser->id,
            'spot_id' => $this->spot->id,
            'status' => 'DRAFT',
            'scanned_at' => now()->subMinutes(10),
        ]);
        $reusedMediaCopy = $this->createMedia($this->trustedUser, 'unit-reused-hash');

        $resReused = $engine->evaluateAndRecord($reusedPhotoActivity, [$reusedMediaCopy]);
        $this->assertEquals('UNDER_REVIEW', $resReused['status']);
        $this->assertContains('PHOTO_REUSED', $resReused['flags']);

        // 2. Sesi lewat > 60 menit -> REJECTED dengan flag SESSION_EXPIRED
        $expiredActivity = FeedingActivity::create([
            'id' => (string) Str::ulid(),
            'user_id' => $this->trustedUser->id,
            'spot_id' => $this->spot->id,
            'status' => 'DRAFT',
            'scanned_at' => now()->subMinutes(75),
        ]);
        $freshMedia = $this->createMedia($this->trustedUser, 'unit-fresh-hash');

        $resExpired = $engine->evaluateAndRecord($expiredActivity, [$freshMedia]);
        $this->assertEquals('REJECTED', $resExpired['status']);
        $this->assertContains('SESSION_EXPIRED', $resExpired['flags']);
    }
}
