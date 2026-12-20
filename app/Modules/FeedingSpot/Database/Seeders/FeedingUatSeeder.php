<?php

namespace App\Modules\FeedingSpot\Database\Seeders;

use App\Models\User;
use App\Modules\Cat\Models\Cat;
use App\Modules\Cat\Models\CatPhoto;
use App\Modules\Core\Services\PointService;
use App\Modules\FeedingSpot\Models\FeedingActivity;
use App\Modules\FeedingSpot\Models\FeedingEvidence;
use App\Modules\FeedingSpot\Models\FeedingReview;
use App\Modules\FeedingSpot\Models\FeedingRuleResult;
use App\Modules\FeedingSpot\Models\FeedingSetting;
use App\Modules\FeedingSpot\Models\FeedingSpot;
use App\Modules\FeedingSpot\Models\FeedingSpotHistory;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Seeder idempoten snapshot database UAT Adopt Feeding Spot (UAT-FS-01..12 & UAT-ADM-01..05).
 * Mencakup seluruh 6 spot beserta foto spot asli, 8 kucing kampus beserta foto asli,
 * akun uji, favorit, antrean review, riwayat verifikasi, dan kuota harian.
 * Aman dijalankan pada database kosong (otomatis memanggil DatabaseSeeder) maupun berulang.
 */
class FeedingUatSeeder extends Seeder
{
    public function run(): void
    {
        config([
            'permission.column_names.role_pivot_key' => 'role_id',
            'permission.column_names.permission_pivot_key' => 'permission_id',
        ]);

        if (DB::table('users')->count() === 0 || DB::table('point_rules')->count() === 0) {
            $this->call(DatabaseSeeder::class);
        }
        FeedingSetting::ensureDefaults();

        $student = $this->ensureUser(
            'mahasiswa@student.telkomuniversity.ac.id',
            'Budi Mahasiswa',
            'MAHASISWA',
            'user'
        );
        $quotaStudent = $this->ensureUser(
            'mahasiswa.kuota@student.telkomuniversity.ac.id',
            'Siti Kuota Harian (UAT)',
            'MAHASISWA',
            'user'
        );
        $caretaker = $this->ensureUser(
            'caretaker@telkomuniversity.ac.id',
            'Relawan Caretaker Kampus',
            'MAHASISWA',
            'caretaker'
        );
        $spotAdmin = $this->ensureUser(
            'spotadmin@telkomuniversity.ac.id',
            'Admin Feeding Spot (Acumalaka)',
            'STAF',
            'spot_admin'
        );
        $reviewer2 = $this->ensureUser(
            'reviewer2@telkomuniversity.ac.id',
            'Reviewer Kedua (Acumalaka)',
            'STAF',
            'spot_admin'
        );

        // 1. Territories sesuai denah Telkom University
        $territories = [];
        foreach ([
            'TULT' => 'Telkom University Landmark Tower (TULT)',
            'GKU' => 'Gedung Tokong Nanas (Gd. Kuliah Umum-GKU)',
            'ASRAMA_PA' => 'Asrama Putra',
            'ASRAMA_PI' => 'Asrama Putri',
            'CACUK' => 'Cacuk',
        ] as $code => $name) {
            $id = DB::table('territories')->where('code', $code)->value('id') ?? (string) Str::ulid();
            DB::table('territories')->updateOrInsert(
                ['code' => $code],
                ['id' => $id, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]
            );
            $territories[$code] = $id;
        }

        // 2. Feeding Spots (6 spot lengkap dengan foto dokumentasi asli, 3 warna heatmap & 3 status)
        $spotDefs = [
            [
                'code' => 'SPOT-TULT-01',
                'name' => 'Spot Pakan TULT Lobby',
                'description' => 'Titik makan resmi dekat lobby Telkom University Landmark Tower (TULT).',
                'latitude' => -6.9693000,
                'longitude' => 107.6281500,
                'territory_id' => $territories['TULT'],
                'status' => 'ACTIVE',
                'status_reason' => null,
                'photo_asset' => 'spot-tult-01.jpg',
            ],
            [
                'code' => 'SPOT-SPORT-01',
                'name' => 'Spot Pakan Sport Center',
                'description' => 'Titik makan di area teduh dekat kursi kantin Sport Center.',
                'latitude' => -6.9716260,
                'longitude' => 107.6288241,
                'territory_id' => $territories['GKU'],
                'status' => 'ACTIVE',
                'status_reason' => null,
                'photo_asset' => 'spot-sport-01.jpg',
            ],
            [
                'code' => 'SPOT-ASPA-01',
                'name' => 'Spot Pakan Asrama Putra',
                'description' => 'Titik makan di tepi jalan paving depan gedung Asrama Putra.',
                'latitude' => -6.9704500,
                'longitude' => 107.6279500,
                'territory_id' => $territories['ASRAMA_PA'],
                'status' => 'ACTIVE',
                'status_reason' => null,
                'photo_asset' => 'spot-aspa-01.jpg',
            ],
            [
                'code' => 'SPOT-ASRP-01',
                'name' => 'Spot Pakan Asrama Putri',
                'description' => 'Titik makan samping pos satpam Asrama Putri.',
                'latitude' => -6.9722000,
                'longitude' => 107.6286500,
                'territory_id' => $territories['ASRAMA_PI'],
                'status' => 'ACTIVE',
                'status_reason' => null,
                'photo_asset' => 'spot-asrp-01.jpg',
            ],
            [
                'code' => 'SPOT-GKU-01',
                'name' => 'Spot Pakan GKU Gazebo',
                'description' => 'Titik makan di sebelah gazebo Gedung Tokong Nanas (Gd. Kuliah Umum-GKU).',
                'latitude' => -6.9719500,
                'longitude' => 107.6295500,
                'territory_id' => $territories['GKU'],
                'status' => 'TEMPORARILY_UNAVAILABLE',
                'status_reason' => 'Wadah pakan sedang dibersihkan dan dicat ulang.',
                'photo_asset' => 'spot-gku-01.jpg',
            ],
            [
                'code' => 'SPOT-REKT-01',
                'name' => 'Spot Pakan Gedung Bangkit',
                'description' => 'Titik makan taman Gedung Bangkit (Gd. Rektorat), nonaktif untuk uji UAT.',
                'latitude' => -6.9734500,
                'longitude' => 107.6301500,
                'territory_id' => $territories['GKU'],
                'status' => 'INACTIVE',
                'status_reason' => 'Dinonaktifkan sementara untuk pengujian UAT-FS-01.',
                'photo_asset' => 'spot-rekt-01.jpg',
            ],
        ];

        $spots = [];
        foreach ($spotDefs as $def) {
            $photoAsset = $def['photo_asset'] ?? null;
            unset($def['photo_asset']);

            $spot = FeedingSpot::where('code', $def['code'])->first();
            if (!$spot) {
                $spot = FeedingSpot::create(array_merge($def, [
                    'qr_token' => substr(hash('sha256', 'uat-spot-qr-' . $def['code']), 0, 32),
                ]));
            } else {
                $spot->fill([
                    'name' => $def['name'],
                    'description' => $def['description'],
                    'latitude' => $def['latitude'],
                    'longitude' => $def['longitude'],
                    'territory_id' => $def['territory_id'],
                    'status' => $def['status'],
                    'status_reason' => $def['status_reason'],
                ])->save();
            }

            if ($photoAsset) {
                $spotAssetPath = __DIR__ . '/assets/spots/' . $photoAsset;
                $disk = config('filesystems.default', 'local');
                $hasValidExistingPhoto = !empty($spot->photo_path) && Storage::disk($disk)->exists($spot->photo_path);
                if (is_file($spotAssetPath) && !$hasValidExistingPhoto) {
                    $storagePath = 'media/spot_photo/uat-' . $photoAsset;
                    $spotMediaId = $this->ensureMediaFromFile(
                        $spotAssetPath,
                        $storagePath,
                        'spot_photo',
                        'public',
                        $spotAdmin->id
                    );
                    $spot->photo_media_id = $spotMediaId;
                    $spot->photo_path = $storagePath;
                    $spot->save();
                }
            }

            if (Schema::hasTable('feeding_spot_qr_tokens')) {
                $hasActiveToken = DB::table('feeding_spot_qr_tokens')
                    ->where('spot_id', $spot->id)
                    ->where('status', 'ACTIVE')
                    ->exists();
                if (!$hasActiveToken) {
                    DB::table('feeding_spot_qr_tokens')->insertOrIgnore([
                        'id' => (string) Str::ulid(),
                        'spot_id' => $spot->id,
                        'token' => $spot->qr_token,
                        'status' => 'ACTIVE',
                        'issued_by' => $spotAdmin->id,
                        'issued_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            $spots[$def['code']] = $spot;
        }

        // 3. Kucing kampus dengan foto asli (snapshot 8 kucing aktif saat ini)
        $catDefs = [
            [
                'unique_code' => 'CAT001',
                'name' => 'Oyen',
                'color_pattern' => 'Tabby Cokelat-Oranye',
                'primary_color' => null,
                'fur_pattern' => null,
                'gender' => 'MALE',
                'age_group' => 'ADULT',
                'is_sterilized' => true,
                'adoption_status' => 'READY',
                'territory_id' => $territories['TULT'],
                'description' => 'Kucing berbulu lebat yang sering bersantai di bawah bangku area teduh TULT.',
                'asset' => 'oyen-tult.jpg',
                'spot_code' => 'SPOT-TULT-01',
            ],
            [
                'unique_code' => 'CAT004',
                'name' => 'Kuro',
                'color_pattern' => 'Hitam',
                'primary_color' => null,
                'fur_pattern' => null,
                'gender' => 'MALE',
                'age_group' => 'ADULT',
                'is_sterilized' => true,
                'adoption_status' => 'UNREVIEWED',
                'territory_id' => $territories['ASRAMA_PA'],
                'description' => 'Kucing hitam bermata kuning yang tenang dan sering terlihat di sekitar Asrama Putra.',
                'asset' => 'kucing-hitam-asrama-putra.jpg',
                'spot_code' => 'SPOT-ASPA-01',
            ],
            [
                'unique_code' => 'CAT005',
                'name' => 'Simba',
                'color_pattern' => 'Orange Tabby',
                'primary_color' => null,
                'fur_pattern' => null,
                'gender' => 'MALE',
                'age_group' => 'ADULT',
                'is_sterilized' => false,
                'adoption_status' => 'UNREVIEWED',
                'territory_id' => $territories['ASRAMA_PA'],
                'description' => 'Kucing oranye ramah yang sering menunggu di sekitar meja kantin Sport Center.',
                'asset' => 'oyen-sport-center.jpg',
                'spot_code' => 'SPOT-SPORT-01',
            ],
            [
                'unique_code' => 'CAT021',
                'name' => 'Himtam',
                'color_pattern' => 'Hitam Polos',
                'primary_color' => 'Hitam',
                'fur_pattern' => 'Polos',
                'gender' => 'MALE',
                'age_group' => 'ADULT',
                'is_sterilized' => null,
                'adoption_status' => 'UNREVIEWED',
                'territory_id' => $territories['CACUK'],
                'description' => null,
                'asset' => 'himtam.jpg',
                'spot_code' => null,
            ],
            [
                'unique_code' => 'CAT022',
                'name' => 'Sukinah',
                'color_pattern' => 'Oren Calico',
                'primary_color' => 'Oren',
                'fur_pattern' => 'Calico',
                'gender' => 'FEMALE',
                'age_group' => 'ADULT',
                'is_sterilized' => null,
                'adoption_status' => 'UNREVIEWED',
                'territory_id' => $territories['CACUK'],
                'description' => null,
                'asset' => 'sukinah.jpg',
                'spot_code' => null,
            ],
            [
                'unique_code' => 'CAT023',
                'name' => 'Kenzo',
                'color_pattern' => 'Hitam',
                'primary_color' => 'Hitam',
                'fur_pattern' => null,
                'gender' => 'UNKNOWN',
                'age_group' => 'ADULT',
                'is_sterilized' => null,
                'adoption_status' => 'UNREVIEWED',
                'territory_id' => $territories['TULT'],
                'description' => null,
                'asset' => 'kenzo.jpg',
                'spot_code' => null,
            ],
            [
                'unique_code' => 'CAT024',
                'name' => 'Bogel',
                'color_pattern' => null,
                'primary_color' => null,
                'fur_pattern' => null,
                'gender' => 'MALE',
                'age_group' => 'KITTEN',
                'is_sterilized' => null,
                'adoption_status' => 'UNREVIEWED',
                'territory_id' => $territories['TULT'],
                'description' => null,
                'asset' => 'bogel.jpg',
                'spot_code' => null,
            ],
            [
                'unique_code' => 'CAT025',
                'name' => 'Siti',
                'color_pattern' => null,
                'primary_color' => null,
                'fur_pattern' => null,
                'gender' => 'FEMALE',
                'age_group' => 'ADULT',
                'is_sterilized' => null,
                'adoption_status' => 'UNREVIEWED',
                'territory_id' => $territories['TULT'],
                'description' => null,
                'asset' => 'siti.jpg',
                'spot_code' => null,
            ],
        ];

        $cats = [];
        foreach ($catDefs as $cDef) {
            $cat = Cat::withTrashed()->where('unique_code', $cDef['unique_code'])->first();
            if (!$cat) {
                $cat = Cat::create([
                    'unique_code' => $cDef['unique_code'],
                    'name' => $cDef['name'],
                    'color_pattern' => $cDef['color_pattern'],
                    'primary_color' => $cDef['primary_color'],
                    'fur_pattern' => $cDef['fur_pattern'],
                    'gender' => $cDef['gender'],
                    'age_group' => $cDef['age_group'],
                    'is_sterilized' => $cDef['is_sterilized'],
                    'description' => $cDef['description'],
                    'presence_status' => 'ON_CAMPUS',
                    'health_status' => 'HEALTHY',
                    'adoption_status' => $cDef['adoption_status'],
                    'verification_status' => 'VERIFIED',
                    'territory_id' => $cDef['territory_id'],
                ]);
            } else {
                if ($cat->trashed()) {
                    $cat->restore();
                }
                $cat->fill([
                    'name' => $cDef['name'],
                    'color_pattern' => $cDef['color_pattern'],
                    'primary_color' => $cDef['primary_color'],
                    'fur_pattern' => $cDef['fur_pattern'],
                    'gender' => $cDef['gender'],
                    'age_group' => $cDef['age_group'],
                    'is_sterilized' => $cDef['is_sterilized'],
                    'description' => $cDef['description'],
                    'territory_id' => $cDef['territory_id'],
                ])->save();
            }

            if (!DB::table('cat_qr_tokens')->where('cat_id', $cat->id)->where('status', 'ACTIVE')->exists()) {
                DB::table('cat_qr_tokens')->insert([
                    'id' => (string) Str::ulid(),
                    'cat_id' => $cat->id,
                    'token' => substr(hash('sha256', 'uat-cat-qr-' . $cat->unique_code), 0, 32),
                    'status' => 'ACTIVE',
                    'issued_by' => $spotAdmin->id,
                    'issued_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $assetPath = __DIR__ . '/assets/cats/' . $cDef['asset'];
            if (is_file($assetPath)) {
                $mediaId = $this->ensureMediaFromFile(
                    $assetPath,
                    'media/cat_photo/uat-' . $cDef['asset'],
                    'cat_photo',
                    'public',
                    $spotAdmin->id
                );
                CatPhoto::where('cat_id', $cat->id)->where('media_id', '!=', $mediaId)->update(['sort_order' => 1]);
                CatPhoto::updateOrCreate(
                    ['cat_id' => $cat->id, 'media_id' => $mediaId],
                    ['angle' => 'front', 'sort_order' => 0]
                );
                if ($cat->primary_photo_media_id !== $mediaId) {
                    $cat->primary_photo_media_id = $mediaId;
                    $cat->save();
                }
            }

            if (!empty($cDef['spot_code']) && isset($spots[$cDef['spot_code']])) {
                $spots[$cDef['spot_code']]->cats()->sync([$cat->id]);
            }
            $cats[$cDef['unique_code']] = $cat;
        }

        // Lepas relasi kucing sisa seeder lama di spot lain yang belum punya kucing UAT
        foreach (['SPOT-ASRP-01', 'SPOT-GKU-01', 'SPOT-REKT-01'] as $emptySpotCode) {
            if (isset($spots[$emptySpotCode])) {
                $spots[$emptySpotCode]->cats()->detach();
            }
        }

        // Soft-delete kucing dummy seeder lama (CAT001..CAT020 & TELCAT-*) yang belum memiliki foto asli
        $realCatCodes = array_column($catDefs, 'unique_code');
        $dummySeedCodes = array_values(array_diff(
            array_map(static fn(int $i): string => sprintf('CAT%03d', $i), range(1, 20)),
            $realCatCodes
        ));
        DB::table('cats')
            ->where(function ($q) use ($dummySeedCodes): void {
                $q->whereIn('unique_code', $dummySeedCodes)
                    ->orWhere('unique_code', 'like', 'TELCAT-%');
            })
            ->whereNull('primary_photo_media_id')
            ->whereNull('deleted_at')
            ->update(['deleted_at' => now(), 'updated_at' => now()]);

        // 4. Contoh favorit awal untuk verifikasi sinkronisasi DB (UAT-FS-01)
        if (Schema::hasTable('feeding_spot_favorites')) {
            DB::table('feeding_spot_favorites')->insertOrIgnore([
                'id' => (string) Str::ulid(),
                'user_id' => $student->id,
                'spot_id' => $spots['SPOT-TULT-01']->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // 5. Aktivitas UAT (idempoten by feeding_record_ref) + berkas foto bukti nyata agar tidak 404
        $evidenceNormal = $this->ensureMediaFromFile(
            __DIR__ . '/assets/cats/oyen-tult.jpg',
            'media/feeding_proof/uat-evidence-normal.jpg',
            'feeding_proof',
            'private',
            $student->id
        );
        $evidenceFlagged = $this->ensureMediaFromFile(
            __DIR__ . '/assets/cats/oyen-sport-center.jpg',
            'media/feeding_proof/uat-evidence-flagged.jpg',
            'feeding_proof',
            'private',
            $student->id
        );
        $evidenceSelf = $this->ensureMediaFromFile(
            __DIR__ . '/assets/cats/kucing-hitam-asrama-putra.jpg',
            'media/feeding_proof/uat-evidence-self.jpg',
            'feeding_proof',
            'private',
            $spotAdmin->id
        );

        $pointService = app(PointService::class);

        // Normal pending (UAT-FS-09, UAT-ADM-03, UAT-ADM-04)
        $this->ensureActivity('REF-UAT-PENDING-01', [
            'user_id' => $student->id,
            'spot_id' => $spots['SPOT-TULT-01']->id,
            'cat_id' => $cats['CAT001']->id,
            'status' => 'UNDER_REVIEW',
            'reward_status' => 'PENDING',
            'potential_points' => 15,
            'food_type' => 'dry_food',
            'food_amount' => '1 mangkuk',
            'flags' => [],
            'minutes_ago' => 15,
            'media_id' => $evidenceNormal,
            'rules' => [
                ['R1_QR_VALID', 'PASS', 'Spot aktif dan QR resmi valid.'],
                ['R4_PHOTO_UNIQUE', 'PASS', 'Foto bukti belum pernah dipakai sebelumnya.'],
                ['R8_EXIF_TIME_MATCH', 'PASS', 'Waktu foto sesuai dengan waktu sesi.'],
            ],
        ]);

        // Flagged pending — baris merah (UAT-ADM-03)
        $this->ensureActivity('REF-UAT-FLAG-01', [
            'user_id' => $student->id,
            'spot_id' => $spots['SPOT-SPORT-01']->id,
            'cat_id' => $cats['CAT005']->id,
            'status' => 'UNDER_REVIEW',
            'reward_status' => 'PENDING',
            'potential_points' => 14,
            'food_type' => 'wet_food',
            'food_amount' => '1 mangkuk',
            'flags' => ['PHOTO_REUSED', 'TIME_MISMATCH'],
            'minutes_ago' => 35,
            'media_id' => $evidenceFlagged,
            'rules' => [
                ['R4_PHOTO_UNIQUE', 'REVIEW', 'Foto ini sama persis dengan pengajuan sebelumnya.'],
                ['R8_EXIF_TIME_MATCH', 'REVIEW', 'Waktu pengambilan foto terpaut lebih dari 15 menit dari sesi.'],
            ],
        ]);

        // Self-review pending milik spotadmin (UAT-ADM-03 — tersembunyi dari antrean spotadmin)
        $this->ensureActivity('REF-UAT-SELF-01', [
            'user_id' => $spotAdmin->id,
            'spot_id' => $spots['SPOT-ASPA-01']->id,
            'cat_id' => $cats['CAT004']->id,
            'status' => 'UNDER_REVIEW',
            'reward_status' => 'PENDING',
            'potential_points' => 12,
            'food_type' => 'water',
            'food_amount' => '1 mangkuk',
            'flags' => [],
            'minutes_ago' => 20,
            'media_id' => $evidenceSelf,
        ]);

        // Verified 45 menit lalu -> SPOT-TULT-01 HIJAU (<= 3 jam)
        $this->ensureVerifiedActivity($pointService, 'REF-UAT-VER-TULT', $student, $spots['SPOT-TULT-01'], $spotAdmin, 12, 45, $evidenceNormal, 'Bukti mangkuk terisi pakan kering terlihat jelas.');

        // Verified 4 jam lalu -> SPOT-SPORT-01 KUNING (3-6 jam)
        $this->ensureVerifiedActivity($pointService, 'REF-UAT-VER-SPORT', $caretaker, $spots['SPOT-SPORT-01'], $reviewer2, 10, 240, $evidenceFlagged, 'Pakan basah sudah diberikan dengan bersih.');

        // Rejected siap uji banding (UAT-FS-11)
        $rejected = $this->ensureActivity('REF-UAT-REJECT-01', [
            'user_id' => $student->id,
            'spot_id' => $spots['SPOT-ASPA-01']->id,
            'cat_id' => $cats['CAT004']->id,
            'status' => 'REJECTED',
            'reward_status' => 'NOT_ELIGIBLE',
            'potential_points' => 0,
            'food_type' => 'dry_food',
            'food_amount' => '1 genggam (perkiraan 60 g)',
            'flags' => [],
            'minutes_ago' => 120,
            'media_id' => $evidenceSelf,
            'reward_snapshot' => [
                'points_awarded' => 0,
                'rejection_reason' => 'Foto mangkuk kurang jelas, silakan ambil ulang saat mengisi pakan.',
            ],
        ]);
        if ($rejected->wasRecentlyCreated) {
            FeedingReview::create([
                'activity_id' => $rejected->id,
                'reviewer_id' => $spotAdmin->id,
                'decision' => 'REJECTED',
                'reason' => 'Foto mangkuk kurang jelas, silakan ambil ulang saat mengisi pakan.',
            ]);
        }

        // 3x Verified hari ini untuk mahasiswa.kuota -> siap uji ke-4 kena batas harian (UAT-FS-10)
        // Pakai jam relatif terhadap awal hari UTC agar tetap di hari yang sama.
        $minutesSinceUtcMidnight = (int) now()->utc()->startOfDay()->diffInMinutes(now()->utc());
        $maxAgo = max(3, $minutesSinceUtcMidnight - 1);
        $capOffsets = [
            min(10, $maxAgo),
            min(18, max(2, $maxAgo - 1)),
            min(26, max(1, $maxAgo - 2)),
        ];
        foreach ($capOffsets as $i => $minsAgo) {
            $ref = 'REF-UAT-CAP-0' . ($i + 1);
            $this->ensureVerifiedActivity(
                $pointService,
                $ref,
                $quotaStudent,
                $spots['SPOT-TULT-01'],
                $spotAdmin,
                10,
                max(1, $minsAgo),
                $evidenceNormal,
                'Verifikasi UAT kuota harian ' . ($i + 1) . '/3.'
            );
        }

        // 6. Contoh log riwayat lokasi spot agar tabel audit read-only tidak kosong (UAT-ADM-05)
        if (Schema::hasTable('feeding_spot_histories') && !FeedingSpotHistory::where('spot_id', $spots['SPOT-GKU-01']->id)->exists()) {
            FeedingSpotHistory::create([
                'spot_id' => $spots['SPOT-GKU-01']->id,
                'actor_id' => $spotAdmin->id,
                'action' => 'MARKED_UNAVAILABLE',
                'reason' => 'Spot ditandai sementara ditutup untuk pembersihan wadah.',
                'changes' => [
                    'status' => ['old' => 'ACTIVE', 'new' => 'TEMPORARILY_UNAVAILABLE'],
                    'status_reason' => ['old' => null, 'new' => 'Wadah pakan sedang dibersihkan dan dicat ulang.'],
                ],
            ]);
        }

        Artisan::call('feeding:refresh-aggregates');

        if ($this->command) {
            $this->command->info('FeedingUatSeeder selesai (idempoten).');
            $this->command->line('Akun (password: password):');
            $this->command->line(' - User utama     : mahasiswa@student.telkomuniversity.ac.id');
            $this->command->line(' - User kuota 3/3 : mahasiswa.kuota@student.telkomuniversity.ac.id');
            $this->command->line(' - Admin/Reviewer : spotadmin@telkomuniversity.ac.id');
            $this->command->line(' - Reviewer 2     : reviewer2@telkomuniversity.ac.id');
        }
    }

    private function ensureUser(string $email, string $name, string $userType, string $role): User
    {
        $user = User::where('email', $email)->first();
        if (!$user) {
            $user = new User();
            $user->id = (string) Str::ulid();
            $user->email = $email;
            $user->name = $name;
            $user->password = Hash::make('password');
            $user->user_type = $userType;
            $user->email_verified_at = now();
            $user->is_active = true;
            $user->save();
        }
        if (!$user->hasRole($role, 'web')) {
            $user->assignRole($role);
        }
        DB::table('point_balances')->insertOrIgnore([
            'user_id' => $user->id,
            'total_points' => 0,
            'updated_at' => now(),
        ]);

        return $user;
    }

    private function ensureMediaFromFile(string $sourcePath, string $storagePath, string $purpose, string $visibility, string $ownerId): string
    {
        $disk = config('filesystems.default', 'local');
        $bytes = is_file($sourcePath) ? (string) file_get_contents($sourcePath) : '';
        if ($bytes !== '' && !Storage::disk($disk)->exists($storagePath)) {
            Storage::disk($disk)->put($storagePath, $bytes);
        }

        $existingId = DB::table('media_files')->where('path', $storagePath)->value('id');
        if ($existingId) {
            return $existingId;
        }

        $mediaId = (string) Str::ulid();
        DB::table('media_files')->insert([
            'id' => $mediaId,
            'owner_id' => $ownerId,
            'disk' => $disk,
            'path' => $storagePath,
            'mime' => 'image/jpeg',
            'size_bytes' => strlen($bytes),
            'sha256' => hash('sha256', $bytes ?: $storagePath),
            'purpose' => $purpose,
            'visibility' => $visibility,
            'captured_at' => now(),
            'retention_until' => now()->addDays(180),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $mediaId;
    }

    private function ensureActivity(string $ref, array $cfg): FeedingActivity
    {
        $existing = FeedingActivity::where('feeding_record_ref', $ref)->first();
        if ($existing) {
            return $existing;
        }

        $spot = FeedingSpot::findOrFail($cfg['spot_id']);
        $mins = (int) ($cfg['minutes_ago'] ?? 15);
        $finalizedAt = now()->subMinutes($mins);

        $activity = FeedingActivity::create([
            'feeding_record_ref' => $ref,
            'user_id' => $cfg['user_id'],
            'spot_id' => $spot->id,
            'cat_id' => $cfg['cat_id'] ?? null,
            'location_lat' => (float) $spot->latitude,
            'location_lng' => (float) $spot->longitude,
            'status' => $cfg['status'],
            'reward_status' => $cfg['reward_status'],
            'potential_points' => $cfg['potential_points'] ?? 0,
            'reward_snapshot' => $cfg['reward_snapshot'] ?? null,
            'food_type' => $cfg['food_type'] ?? 'dry_food',
            'food_amount' => $cfg['food_amount'] ?? '1 mangkuk',
            'flags' => $cfg['flags'] ?? [],
            'scanned_at' => $finalizedAt->copy()->subMinutes(5),
            'intent_at' => $finalizedAt->copy()->subMinutes(3),
            'finalized_at' => $finalizedAt,
        ]);

        if (!empty($cfg['media_id'])) {
            FeedingEvidence::create([
                'activity_id' => $activity->id,
                'media_id' => $cfg['media_id'],
                'captured_at' => $finalizedAt->copy()->subMinute(),
                'sort_order' => 0,
            ]);
        }

        foreach ($cfg['rules'] ?? [] as [$rule, $result, $detail]) {
            FeedingRuleResult::create([
                'activity_id' => $activity->id,
                'rule' => $rule,
                'result' => $result,
                'detail' => $detail,
            ]);
        }

        return $activity;
    }

    private function ensureVerifiedActivity(
        PointService $pointService,
        string $ref,
        User $user,
        FeedingSpot $spot,
        User $reviewer,
        int $points,
        int $minutesAgo,
        string $mediaId,
        string $reason
    ): void {
        $activity = $this->ensureActivity($ref, [
            'user_id' => $user->id,
            'spot_id' => $spot->id,
            'status' => 'VERIFIED',
            'reward_status' => 'CREDITED',
            'potential_points' => $points,
            'reward_snapshot' => ['points_awarded' => $points, 'reward_capped' => false],
            'food_type' => 'dry_food',
            'food_amount' => '1 mangkuk',
            'flags' => [],
            'minutes_ago' => $minutesAgo,
            'media_id' => $mediaId,
        ]);

        if (!$activity->wasRecentlyCreated) {
            return;
        }

        FeedingReview::create([
            'activity_id' => $activity->id,
            'reviewer_id' => $reviewer->id,
            'decision' => 'VERIFIED',
            'reason' => $reason,
        ]);

        $pointService->award(
            user: $user,
            ruleKey: 'feeding.verified',
            sourceModule: 'FeedingSpot',
            sourceType: 'feeding_activity',
            sourceRefId: $activity->id,
            idempotencyKey: "feeding.verified:{$activity->id}",
            pointsOverride: $points
        );
    }
}
