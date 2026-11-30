<?php

namespace App\Modules\FeedingSpot\Services;

use App\Modules\FeedingSpot\Models\FeedingActivity;
use App\Modules\FeedingSpot\Models\FeedingEvidence;
use App\Modules\FeedingSpot\Models\FeedingRuleResult;
use App\Modules\FeedingSpot\Models\FeedingSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FeedingRuleEngine
{
    /**
     * Daftar flag risiko tinggi yang menandai baris antrean review berwarna MERAH
     * dan menampilkan kotak peringatan detail alasan bagi reviewer manusia.
     */
    public const SUSPICIOUS_FLAGS = [
        'PHOTO_REUSED',
        'PHOTO_SIMILAR',
        'TIME_MISMATCH',
        'HIGH_DAILY_FREQUENCY',
    ];

    public const PHASH_HAMMING_THRESHOLD = 8;

    private readonly ImageForensicsService $forensics;

    public function __construct(?ImageForensicsService $forensics = null)
    {
        $this->forensics = $forensics ?? new ImageForensicsService();
    }

    /**
     * Cek apakah daftar flag mengandung indikator mencurigakan (baris merah di Antrean Review).
     *
     * @param  array<int, string>|null  $flags
     */
    public static function hasSuspiciousFlags(?array $flags): bool
    {
        if (empty($flags)) {
            return false;
        }

        foreach ($flags as $flag) {
            if (in_array((string) $flag, self::SUSPICIOUS_FLAGS, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Evaluasi aturan peringatan dini pemberian pakan tanpa GPS dan tanpa auto-ACC:
     * - Tidak ada cooldown 6 jam (ditiadakan sesuai keputusan operasional).
     * - Tidak ada auto-VERIFIED / sampling 10%: 100% pengajuan valid WAJIB validasi manusia (UNDER_REVIEW).
     * - R1_QR_VALID: Spot valid dan berstatus ACTIVE (gagal keras -> REJECTED).
     * - R2_SESSION_TIMELY: Finalisasi <= batas waktu 60 menit sejak scan QR (gagal keras -> REJECTED).
     * - R4_PHOTO_UNIQUE: Deteksi duplikasi file persis sama (SHA-256 -> flag PHOTO_REUSED).
     * - R7_PHOTO_SIMILAR: Deteksi kemiripan visual 64-bit pHash dalam 90 hari (Hamming <= 8 -> flag PHOTO_SIMILAR).
     * - R8_EXIF_TIME_MATCH: Cek metadata jam EXIF foto terhadap waktu scan/intent (selisih > 15 menit -> flag TIME_MISMATCH).
     * - R8_RATE_LIMIT_OK: Kewajaran frekuensi pengajuan harian (>= 5x hari ini -> flag HIGH_DAILY_FREQUENCY).
     *
     * @param  FeedingActivity  $activity
     * @param  array<int, string>  $mediaIds
     * @return array{status: string, flags: array<int, string>, results: array<int, array{rule: string, result: string, detail: string}>}
     */
    public function evaluateAndRecord(FeedingActivity $activity, array $mediaIds): array
    {
        FeedingSetting::ensureDefaults();

        $results = [];
        $flags = [];
        $hardFailure = false;

        // R1: Validitas Spot & QR
        $spot = $activity->spot;
        $r1Pass = $spot !== null && $spot->status === 'ACTIVE';
        if (!$r1Pass) {
            $hardFailure = true;
            $flags[] = 'SPOT_INACTIVE_OR_MISSING';
        }
        $results[] = [
            'rule' => 'R1_QR_VALID',
            'result' => $r1Pass ? 'PASS' : 'FAIL',
            'detail' => $r1Pass
                ? 'Spot aktif dan token QR resmi valid.'
                : 'Spot tidak ditemukan atau sedang tidak aktif.',
        ];

        // R2: Ketepatan Waktu Sesi (<= 60 menit sejak scan QR)
        $finalizeWindowMinutes = (int) FeedingSetting::getFloat('finalize_window_minutes', 60.0);
        $elapsedMinutes = $activity->scanned_at ? (int) round($activity->scanned_at->diffInMinutes(now())) : 999;
        $r2Pass = $elapsedMinutes <= $finalizeWindowMinutes;
        if (!$r2Pass) {
            $hardFailure = true;
            $flags[] = 'SESSION_EXPIRED';
        }
        $results[] = [
            'rule' => 'R2_SESSION_TIMELY',
            'result' => $r2Pass ? 'PASS' : 'FAIL',
            'detail' => "Sesi diselesaikan dalam {$elapsedMinutes} menit (batas {$finalizeWindowMinutes} menit).",
        ];

        // Ambil baris media untuk analisis SHA-256, pHash, dan EXIF
        $photoCount = count($mediaIds);
        $hasCountValid = $photoCount >= 1 && $photoCount <= 3;
        $mediaRows = $hasCountValid
            ? DB::table('media_files')->whereIn('id', $mediaIds)->get()->keyBy('id')
            : collect();

        // R4: Keunikan Bukti Foto (SHA-256 persis sama pada pengajuan lain)
        $reusedRef = null;
        if ($hasCountValid) {
            $hashes = $mediaRows->pluck('sha256')->filter()->values()->all();
            if (!empty($hashes)) {
                $reusedRow = DB::table('feeding_evidence')
                    ->join('media_files', 'feeding_evidence.media_id', '=', 'media_files.id')
                    ->join('feeding_activities', 'feeding_evidence.activity_id', '=', 'feeding_activities.id')
                    ->where('feeding_evidence.activity_id', '!=', $activity->id)
                    ->whereIn('media_files.sha256', $hashes)
                    ->select('feeding_activities.feeding_record_ref')
                    ->first();

                if ($reusedRow) {
                    $reusedRef = (string) ($reusedRow->feeding_record_ref ?: 'sesi sebelumnya');
                }
            }
        }

        $r4Pass = $hasCountValid && $reusedRef === null;
        if (!$hasCountValid) {
            $hardFailure = true;
            $flags[] = 'INVALID_PHOTO_COUNT';
        } elseif ($reusedRef !== null) {
            $flags[] = 'PHOTO_REUSED';
        }
        $results[] = [
            'rule' => 'R4_PHOTO_UNIQUE',
            'result' => !$hasCountValid ? 'FAIL' : ($r4Pass ? 'PASS' : 'REVIEW'),
            'detail' => $r4Pass
                ? "Bukti {$photoCount} foto unik tervalidasi melalui SHA-256."
                : (!$hasCountValid
                    ? 'Jumlah foto wajib 1 sampai 3.'
                    : "Berkas foto identik (SHA-256 sama persis) dengan pengajuan sebelumnya ({$reusedRef})."),
        ];

        // R7 (P1): Deteksi Kemiripan Visual 64-bit pHash (Hamming <= 8 dalam 90 hari)
        $hasPhashColumn = Schema::hasColumn('feeding_evidence', 'phash');
        $similarMatch = null;
        $computedPhashes = 0;

        if ($hasCountValid && $hasPhashColumn) {
            $currentPhashes = [];
            foreach ($mediaIds as $mediaId) {
                $mRow = $mediaRows[$mediaId] ?? null;
                $localPath = $this->forensics->resolveLocalPath($mRow);
                $phash = $localPath ? $this->forensics->computePerceptualHash($localPath) : null;
                if ($phash !== null) {
                    $computedPhashes++;
                    $currentPhashes[$mediaId] = $phash;
                    FeedingEvidence::query()
                        ->where('activity_id', $activity->id)
                        ->where('media_id', $mediaId)
                        ->update(['phash' => $phash]);
                }
            }

            if (!empty($currentPhashes)) {
                $recentEvidences = DB::table('feeding_evidence')
                    ->join('feeding_activities', 'feeding_evidence.activity_id', '=', 'feeding_activities.id')
                    ->join('media_files', 'feeding_evidence.media_id', '=', 'media_files.id')
                    ->where('feeding_evidence.activity_id', '!=', $activity->id)
                    ->whereNotNull('feeding_evidence.phash')
                    ->where('feeding_evidence.created_at', '>=', now()->subDays(90))
                    ->select([
                        'feeding_evidence.phash',
                        'feeding_activities.feeding_record_ref',
                        'media_files.sha256',
                    ])
                    ->limit(500)
                    ->get();

                $bestDistance = 65;
                foreach ($currentPhashes as $mId => $curHash) {
                    $curSha = (string) ($mediaRows[$mId]->sha256 ?? '');
                    foreach ($recentEvidences as $prev) {
                        // Jika SHA-256 sudah sama persis, sudah ditandai PHOTO_REUSED (bukan duplikat flag)
                        if ($curSha !== '' && $prev->sha256 === $curSha) {
                            continue;
                        }
                        $dist = $this->forensics->hammingDistance($curHash, (string) $prev->phash);
                        if ($dist <= self::PHASH_HAMMING_THRESHOLD && $dist < $bestDistance) {
                            $bestDistance = $dist;
                            $similarMatch = [
                                'distance' => $dist,
                                'ref' => (string) ($prev->feeding_record_ref ?: 'sesi sebelumnya'),
                            ];
                        }
                    }
                }
            }
        }

        if ($similarMatch !== null) {
            $flags[] = 'PHOTO_SIMILAR';
            $results[] = [
                'rule' => 'R7_PHOTO_SIMILAR',
                'result' => 'REVIEW',
                'detail' => "Foto terdeteksi sangat mirip secara visual (jarak pHash {$similarMatch['distance']}/64, ambang <= " . self::PHASH_HAMMING_THRESHOLD . ") dengan pengajuan {$similarMatch['ref']}.",
            ];
        } else {
            $results[] = [
                'rule' => 'R7_PHOTO_SIMILAR',
                'result' => 'PASS',
                'detail' => $computedPhashes > 0
                    ? "Sidik visual pHash ({$computedPhashes} foto) tidak memiliki kemiripan mencurigakan dalam 90 hari terakhir."
                    : 'Sidik visual pHash tidak menemukan duplikasi foto serupa.',
            ];
        }

        // R8: Pemeriksaan Metadata Jam Foto EXIF (selisih > 15 menit dari waktu scan/intent -> TIME_MISMATCH)
        $exifToleranceMinutes = (int) FeedingSetting::getFloat('exif_time_tolerance_minutes', 15.0);
        $referenceTime = ($activity->intent_at ?? $activity->scanned_at ?? now())->copy()->timezone('Asia/Jakarta');
        $exifMismatchDetail = null;
        $exifCheckedCount = 0;
        $maxValidDiff = 0;

        if ($hasCountValid) {
            foreach ($mediaIds as $mediaId) {
                $mRow = $mediaRows[$mediaId] ?? null;
                $localPath = $this->forensics->resolveLocalPath($mRow);
                if (!$localPath) {
                    continue;
                }
                $exifTime = $this->forensics->extractExifTimestamp($localPath);
                if ($exifTime === null) {
                    continue;
                }

                $exifCheckedCount++;
                $diffMinutes = (int) round(abs($exifTime->diffInMinutes($referenceTime, false)));
                if ($diffMinutes > $exifToleranceMinutes) {
                    $exifMismatchDetail = "Jam pengambilan foto EXIF ({$exifTime->format('d M Y, H:i')} WIB) berselisih {$diffMinutes} menit dari waktu sesi ({$referenceTime->format('d M Y, H:i')} WIB; batas toleransi {$exifToleranceMinutes} menit).";
                    break;
                }
                $maxValidDiff = max($maxValidDiff, $diffMinutes);
            }
        }

        if ($exifMismatchDetail !== null) {
            $flags[] = 'TIME_MISMATCH';
            $results[] = [
                'rule' => 'R8_EXIF_TIME_MATCH',
                'result' => 'REVIEW',
                'detail' => $exifMismatchDetail,
            ];
        } else {
            $results[] = [
                'rule' => 'R8_EXIF_TIME_MATCH',
                'result' => 'PASS',
                'detail' => $exifCheckedCount > 0
                    ? "Metadata jam EXIF pada {$exifCheckedCount} foto sesuai dengan waktu sesi (selisih maks {$maxValidDiff} menit)."
                    : 'Metadata waktu EXIF tidak tersedia pada berkas foto; tetap menunggu verifikasi visual reviewer.',
            ];
        }

        // Rate Limit / Kewajaran Frekuensi Harian (WIB)
        $todayStartUtc = now()->timezone('Asia/Jakarta')->startOfDay()->utc();
        $todaySubmittedCount = FeedingActivity::query()
            ->where('user_id', $activity->user_id)
            ->where('id', '!=', $activity->id)
            ->whereIn('status', ['SUBMITTED', 'UNDER_REVIEW', 'VERIFIED'])
            ->where('finalized_at', '>=', $todayStartUtc)
            ->count();

        $rRatePass = $todaySubmittedCount < 5;
        if (!$rRatePass) {
            $flags[] = 'HIGH_DAILY_FREQUENCY';
        }
        $results[] = [
            'rule' => 'R8_RATE_LIMIT_OK',
            'result' => $rRatePass ? 'PASS' : 'REVIEW',
            'detail' => $rRatePass
                ? "Frekuensi pengajuan hari ini wajar ({$todaySubmittedCount} kali)."
                : "Frekuensi pengajuan hari ini tinggi ({$todaySubmittedCount} kali); perlu perhatian khusus reviewer.",
        ];

        // Simpan ke tabel feeding_rule_results
        FeedingRuleResult::where('activity_id', $activity->id)->delete();
        foreach ($results as $r) {
            FeedingRuleResult::create([
                'activity_id' => $activity->id,
                'rule' => $r['rule'],
                'result' => $r['result'],
                'detail' => $r['detail'],
            ]);
        }

        $flags = array_values(array_unique($flags));
        $activity->update(['flags' => $flags]);

        // Kebijakan Wajib Validasi Manusia (Tanpa Auto-ACC):
        // Gagal keras -> REJECTED; selain itu SELALU UNDER_REVIEW menunggu keputusan reviewer admin.
        $finalStatus = $hardFailure ? 'REJECTED' : 'UNDER_REVIEW';

        return [
            'status' => $finalStatus,
            'flags' => $flags,
            'results' => $results,
        ];
    }
}
