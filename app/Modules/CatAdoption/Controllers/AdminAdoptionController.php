<?php

namespace App\Modules\CatAdoption\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cat\Models\Cat;
use App\Modules\CatAdoption\Models\Adoption;
use App\Modules\CatAdoption\Models\AdoptionApplication;
use App\Modules\CatAdoption\Models\AdoptionFollowup;
use App\Modules\CatAdoption\Models\AdoptionIssue;
use App\Modules\CatAdoption\Models\AdoptionReturn;
use App\Modules\Core\Services\CatStatusService;
use App\Support\ApiResponse;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Aksi adoption_admin (PRD 8.6). Izin lewat permission Spatie.
 */
class AdminAdoptionController extends Controller
{
    /** Status yang boleh dilihat admin. DRAFT tidak ditampilkan karena belum dikirim pemohon. */
    private const REVIEWABLE_STATUSES = [
        AdoptionApplication::STATUS_SUBMITTED,
        AdoptionApplication::STATUS_REVISION_REQUESTED,
        AdoptionApplication::STATUS_APPROVED,
        AdoptionApplication::STATUS_REJECTED,
    ];

    /** ADP-14: follow-up yang terlambat sekian hari masuk daftar kontak manual. */
    public const MANUAL_CONTACT_DAYS = 7;

    /** Keputusan admin -> status hasil (ADP-04). */
    private const DECISIONS = [
        'APPROVE' => AdoptionApplication::STATUS_APPROVED,
        'REQUEST_CHANGES' => AdoptionApplication::STATUS_REVISION_REQUESTED,
        'REJECT' => AdoptionApplication::STATUS_REJECTED,
    ];

    /** ADP-05: tetapkan READY dengan alasan; riwayat dicatat CatStatusService di cat_status_logs. */
    public function setReady(Request $request, string $catId, CatStatusService $statuses)
    {
        if (! $request->user()->can('adoption.set_ready')) {
            return ApiResponse::error('Kamu tidak memiliki izin menetapkan kesiapan adopsi.', 403, 'FORBIDDEN');
        }

        $validator = validator($request->all(), ['reason' => ['required', 'string', 'max:1000']]);
        if ($validator->fails()) {
            return ApiResponse::error('Data yang dikirim tidak valid.', 422, 'VALIDATION_ERROR', $validator->errors());
        }

        $cat = Cat::find($catId);
        if ($cat === null) {
            return ApiResponse::error('Kucing tidak ditemukan.', 404, 'NOT_FOUND');
        }

        // Kucing hilang, mati, atau sedang diadopsi tidak boleh masuk katalog.
        if ($cat->presence_status !== 'ON_CAMPUS') {
            return ApiResponse::error('Kucing sedang tidak berada di kampus.', 409, 'CAT_NOT_AVAILABLE');
        }

        try {
            $statuses->change($cat, 'adoption_status', 'READY', $request->user(), 'CatAdoption', $validator->validated()['reason']);
        } catch (ConflictHttpException) {
            return ApiResponse::error("Kucing berstatus {$cat->adoption_status} tidak dapat ditetapkan READY.", 409, 'CONFLICT');
        }

        return ApiResponse::success([
            'id' => $cat->id,
            'name' => $cat->name,
            'adoption_status' => $cat->adoption_status,
        ], 'Kucing ditetapkan siap adopsi.');
    }

    /** ADP-15 (dasar): antrean pengajuan kelayakan untuk admin. Default SUBMITTED, terlama lebih dulu. */
    public function applications(Request $request)
    {
        $user = $request->user();
        if (! $user->can('adoption.review') && ! $user->can('adoption.approve')) {
            return ApiResponse::error('Kamu tidak memiliki izin melihat pengajuan kelayakan.', 403, 'FORBIDDEN');
        }

        $validator = validator($request->query(), [
            'status' => ['nullable', Rule::in(self::REVIEWABLE_STATUSES)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        if ($validator->fails()) {
            return ApiResponse::error('Parameter tidak valid.', 422, 'VALIDATION_ERROR', $validator->errors());
        }

        $applications = AdoptionApplication::query()
            ->where('status', $request->query('status', AdoptionApplication::STATUS_SUBMITTED))
            ->with(['applicant:id,name,email', 'media'])
            ->orderBy('submitted_at')
            ->paginate($request->integer('per_page', 20));

        $applications->getCollection()->transform(fn (AdoptionApplication $application) => $this->present($application));

        return ApiResponse::paginated($applications, 'Antrean pengajuan kelayakan.');
    }

    /**
     * ADP-04: admin meminta perbaikan, menyetujui, atau menolak dengan alasan; aktor dan waktu tercatat.
     * Persetujuan tidak membuat adopsi aktif (FIX-06). Notifikasi ke pemohon menunggu layanan notifikasi Core.
     */
    public function decide(Request $request, string $id)
    {
        $validator = validator($request->all(), [
            'decision' => ['required', Rule::in(array_keys(self::DECISIONS))],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        if ($validator->fails()) {
            return ApiResponse::error('Data yang dikirim tidak valid.', 422, 'VALIDATION_ERROR', $validator->errors());
        }
        $data = $validator->validated();

        // Usulan pemetaan izin: APPROVE butuh adoption.approve; minta perbaikan dan tolak butuh adoption.review.
        $permission = $data['decision'] === 'APPROVE' ? 'adoption.approve' : 'adoption.review';
        if (! $request->user()->can($permission)) {
            return ApiResponse::error('Kamu tidak memiliki izin untuk keputusan ini.', 403, 'FORBIDDEN');
        }

        $application = DB::transaction(function () use ($request, $id, $data) {
            $application = AdoptionApplication::lockForUpdate()->find($id);

            if ($application === null) {
                throw new HttpResponseException(ApiResponse::error('Pengajuan kelayakan tidak ditemukan.', 404, 'NOT_FOUND'));
            }

            // Hanya pengajuan yang sudah dikirim dan belum diputuskan yang boleh diputuskan.
            if ($application->status !== AdoptionApplication::STATUS_SUBMITTED) {
                throw new HttpResponseException(ApiResponse::error(
                    "Pengajuan berstatus {$application->status} tidak dapat diputuskan.", 409, 'CONFLICT'
                ));
            }

            $application->update([
                'status' => self::DECISIONS[$data['decision']],
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'review_note' => $data['reason'],
            ]);

            return $application;
        });

        return ApiResponse::success(
            $this->present($application->fresh(['applicant:id,name,email', 'media'])),
            'Keputusan kelayakan berhasil disimpan.'
        );
    }

    /**
     * ADP-11: keputusan atas pengajuan pengembalian. Persetujuan tidak menutup adopsi; kucing menjadi RETURN_PENDING.
     * REQUEST_CHANGES dan REJECT mengembalikan adopsi ke ACTIVE; adopter dapat mengajukan ulang.
     */
    public function decideReturn(Request $request, string $id, CatStatusService $statuses)
    {
        return $this->returnStep($request, $id, AdoptionReturn::STATUS_PENDING, ['APPROVE', 'REQUEST_CHANGES', 'REJECT'],
            function (AdoptionReturn $return, Adoption $adoption, string $decision, $admin) use ($statuses) {
                [$returnStatus, $adoptionStatus] = match ($decision) {
                    'APPROVE' => [AdoptionReturn::STATUS_APPROVED, Adoption::STATUS_RETURN_APPROVED],
                    'REQUEST_CHANGES' => [AdoptionReturn::STATUS_CHANGES_REQUESTED, Adoption::STATUS_ACTIVE],
                    'REJECT' => [AdoptionReturn::STATUS_REJECTED, Adoption::STATUS_ACTIVE],
                };
                $return->update(['status' => $returnStatus]);
                $adoption->update(['status' => $adoptionStatus]);
                if ($decision === 'APPROVE') {
                    $statuses->change($adoption->cat, 'adoption_status', 'RETURN_PENDING', $admin, 'CatAdoption', $return->decision_note, 'adoption_return', $return->id);
                }
            }, 'Keputusan pengembalian berhasil disimpan.');
    }

    /**
     * ADP-12: verifikasi bukti. VERIFY menutup adopsi, memulai masa tunggu 30 hari, dan mengembalikan kucing ke kampus
     * berstatus RETURNED_REVIEW (tidak otomatis READY). REQUEST_NEW_EVIDENCE meminta bukti ulang; REJECT membatalkan
     * pengembalian sehingga adopsi ACTIVE dan kucing kembali ADOPTED.
     */
    public function verifyReturn(Request $request, string $id, CatStatusService $statuses)
    {
        return $this->returnStep($request, $id, AdoptionReturn::STATUS_APPROVED, ['VERIFY', 'REQUEST_NEW_EVIDENCE', 'REJECT'],
            function (AdoptionReturn $return, Adoption $adoption, string $decision, $admin) use ($statuses) {
                if ($adoption->status !== Adoption::STATUS_RETURN_EVIDENCE_PENDING) {
                    throw new HttpResponseException(ApiResponse::error('Bukti pengembalian belum dikirim adopter.', 409, 'CONFLICT'));
                }
                $log = fn (string $dimension, string $value) => $statuses->change($adoption->cat, $dimension, $value, $admin, 'CatAdoption', $return->decision_note, 'adoption_return', $return->id);

                if ($decision === 'VERIFY') {
                    $return->update(['status' => AdoptionReturn::STATUS_VERIFIED, 'verified_by' => $admin->id, 'verified_at' => now()]);
                    $adoption->update([
                        'status' => Adoption::STATUS_CLOSED_RETURNED,
                        'closed_at' => now(),
                        'rehome_cooldown_until' => now()->addDays(Adoption::REHOME_COOLDOWN_DAYS),
                    ]);
                    $log('adoption_status', 'RETURNED_REVIEW');
                    $log('presence_status', 'ON_CAMPUS');
                } elseif ($decision === 'REQUEST_NEW_EVIDENCE') {
                    $adoption->update(['status' => Adoption::STATUS_RETURN_APPROVED]);
                } else {
                    $return->update(['status' => AdoptionReturn::STATUS_REJECTED]);
                    $adoption->update(['status' => Adoption::STATUS_ACTIVE]);
                    $log('adoption_status', 'ADOPTED');
                }
            }, 'Verifikasi pengembalian berhasil disimpan.');
    }

    /** Kerangka bersama keputusan pengembalian: izin, validasi, kunci baris, status awal, aktor, dan alasan. */
    private function returnStep(Request $request, string $id, string $requiredStatus, array $decisions, callable $apply, string $message)
    {
        // Usulan pemetaan izin: seluruh langkah pengembalian memakai adoption.verify_return.
        if (! $request->user()->can('adoption.verify_return')) {
            return ApiResponse::error('Kamu tidak memiliki izin memproses pengembalian.', 403, 'FORBIDDEN');
        }

        $validator = validator($request->all(), [
            'decision' => ['required', Rule::in($decisions)],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        if ($validator->fails()) {
            return ApiResponse::error('Data yang dikirim tidak valid.', 422, 'VALIDATION_ERROR', $validator->errors());
        }
        $data = $validator->validated();

        try {
            $return = DB::transaction(function () use ($request, $id, $requiredStatus, $data, $apply) {
                $return = AdoptionReturn::lockForUpdate()->find($id);
                if ($return === null) {
                    throw new HttpResponseException(ApiResponse::error('Pengembalian tidak ditemukan.', 404, 'NOT_FOUND'));
                }
                if ($return->status !== $requiredStatus) {
                    throw new HttpResponseException(ApiResponse::error(
                        "Pengembalian berstatus {$return->status} tidak dapat diproses pada langkah ini.", 409, 'CONFLICT'
                    ));
                }
                $adoption = Adoption::lockForUpdate()->findOrFail($return->adoption_id);

                $return->update(['decision_note' => $data['reason'], 'decided_by' => $request->user()->id, 'decided_at' => now()]);
                $apply($return, $adoption, $data['decision'], $request->user());

                return $return;
            });
        } catch (ConflictHttpException) {
            // Status kucing tidak sesuai alur (data tidak konsisten); seluruh transaksi dibatalkan.
            return ApiResponse::error('Status kucing tidak sesuai untuk langkah pengembalian ini.', 409, 'CONFLICT');
        }

        return ApiResponse::success($return->fresh()->toSummary(), $message);
    }

    /**
     * ADP-14: daftar kontak manual. Follow-up PENDING pada adopsi ACTIVE yang terlambat 7 hari atau lebih,
     * terlama lebih dulu. Kontak adopter privat, hanya untuk admin. Tautan WhatsApp bukan bukti pesan terkirim.
     */
    public function overdueFollowups(Request $request)
    {
        if (! $request->user()->can('adoption.review')) {
            return ApiResponse::error('Kamu tidak memiliki izin melihat daftar kontak adopter.', 403, 'FORBIDDEN');
        }

        $validator = validator($request->query(), ['per_page' => ['nullable', 'integer', 'min:1', 'max:50']]);
        if ($validator->fails()) {
            return ApiResponse::error('Parameter tidak valid.', 422, 'VALIDATION_ERROR', $validator->errors());
        }

        $today = now()->startOfDay();
        $followups = AdoptionFollowup::query()
            ->where('status', AdoptionFollowup::STATUS_PENDING)
            ->where('due_at', '<', $today->copy()->subDays(self::MANUAL_CONTACT_DAYS - 1))
            ->whereHas('adoption', fn ($q) => $q->where('status', Adoption::STATUS_ACTIVE))
            ->with(['adoption.adopter:id,name,email,phone', 'adoption.cat:id,name'])
            ->orderBy('due_at')
            ->paginate($request->integer('per_page', 20));

        $followups->getCollection()->transform(function (AdoptionFollowup $followup) use ($today) {
            $adopter = $followup->adoption->adopter;
            $digits = preg_replace('/\D/', '', (string) $adopter->phone);

            return [
                'followup_id' => $followup->id,
                'adoption_id' => $followup->adoption_id,
                'period_no' => $followup->period_no,
                'due_at' => $followup->due_at->toIso8601String(),
                'days_overdue' => (int) $followup->due_at->copy()->startOfDay()->diffInDays($today),
                'reminder_due_sent_at' => $followup->reminder_due_sent_at?->toIso8601String(),
                'reminder_day3_sent_at' => $followup->reminder_day3_sent_at?->toIso8601String(),
                'adopter' => $adopter->only(['id', 'name', 'email', 'phone']),
                'cat' => $followup->adoption->cat?->only(['id', 'name']),
                // Nomor lokal 08xx dijadikan 628xx untuk wa.me.
                'whatsapp_url' => $digits === '' ? null : 'https://wa.me/' . preg_replace('/^0/', '62', $digits),
            ];
        });

        return ApiResponse::paginated($followups, 'Daftar kontak manual. Membuka tautan WhatsApp bukan bukti pesan terkirim.');
    }

    /**
     * ADP-13: antrean kendala adopsi. Default yang belum selesai (OPEN, IN_PROGRESS); permintaan tiket darurat
     * lebih dulu, lalu terlama. Kontak adopter privat, hanya untuk admin.
     */
    public function issues(Request $request)
    {
        if (! $request->user()->can('adoption.review')) {
            return ApiResponse::error('Kamu tidak memiliki izin melihat kendala adopsi.', 403, 'FORBIDDEN');
        }

        $validator = validator($request->query(), [
            'status' => ['nullable', Rule::in(AdoptionIssue::STATUSES)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        if ($validator->fails()) {
            return ApiResponse::error('Parameter tidak valid.', 422, 'VALIDATION_ERROR', $validator->errors());
        }

        $status = $request->query('status');
        $issues = AdoptionIssue::query()
            ->whereIn('status', $status ? [$status] : [AdoptionIssue::STATUS_OPEN, AdoptionIssue::STATUS_IN_PROGRESS])
            ->with(['adoption.adopter:id,name,email,phone', 'adoption.cat:id,name'])
            ->orderByDesc('incident_requested')
            ->orderBy('created_at')
            ->paginate($request->integer('per_page', 20));

        $issues->getCollection()->transform(fn (AdoptionIssue $issue) => $issue->toSummary() + [
            'adopter' => $issue->adoption->adopter?->only(['id', 'name', 'email', 'phone']),
            'cat' => $issue->adoption->cat?->only(['id', 'name']),
        ]);

        return ApiResponse::paginated($issues, 'Antrean kendala adopsi.');
    }

    /**
     * ADP-13: penanganan kendala dengan catatan, aktor, dan waktu. ACKNOWLEDGE (OPEN -> IN_PROGRESS), RESOLVE,
     * LINK_INCIDENT (menautkan tiket Optimind yang dibuat admin). Tidak mengubah status adopsi maupun kucing (OQ-12).
     */
    public function handleIssue(Request $request, string $id)
    {
        if (! $request->user()->can('adoption.review')) {
            return ApiResponse::error('Kamu tidak memiliki izin menangani kendala adopsi.', 403, 'FORBIDDEN');
        }

        $validator = validator($request->all(), [
            'action' => ['required', Rule::in(['ACKNOWLEDGE', 'RESOLVE', 'LINK_INCIDENT'])],
            'notes' => ['required', 'string', 'max:1000'],
            'incident_report_id' => ['required_if:action,LINK_INCIDENT', 'nullable', 'string', Rule::exists('incident_reports', 'id')],
        ]);
        if ($validator->fails()) {
            return ApiResponse::error('Data yang dikirim tidak valid.', 422, 'VALIDATION_ERROR', $validator->errors());
        }
        $data = $validator->validated();

        $issue = DB::transaction(function () use ($request, $id, $data) {
            $issue = AdoptionIssue::lockForUpdate()->find($id);
            if ($issue === null) {
                throw new HttpResponseException(ApiResponse::error('Kendala tidak ditemukan.', 404, 'NOT_FOUND'));
            }
            $allowed = $data['action'] === 'ACKNOWLEDGE'
                ? $issue->status === AdoptionIssue::STATUS_OPEN
                : $issue->status !== AdoptionIssue::STATUS_RESOLVED;
            if (! $allowed) {
                throw new HttpResponseException(ApiResponse::error(
                    "Kendala berstatus {$issue->status} tidak dapat diproses dengan aksi {$data['action']}.", 409, 'CONFLICT'
                ));
            }

            $issue->update([
                'status' => $data['action'] === 'RESOLVE' ? AdoptionIssue::STATUS_RESOLVED : AdoptionIssue::STATUS_IN_PROGRESS,
                'incident_report_id' => $data['action'] === 'LINK_INCIDENT' ? $data['incident_report_id'] : $issue->incident_report_id,
                'handle_note' => $data['notes'],
                'handled_by' => $request->user()->id,
                'handled_at' => now(),
            ]);

            return $issue;
        });

        return ApiResponse::success($issue->fresh()->toSummary(), 'Penanganan kendala berhasil disimpan.');
    }

    /** Data privat pemohon: hanya untuk adoption_admin (ADP-02). */
    private function present(AdoptionApplication $application): array
    {
        return [
            'id' => $application->id,
            'status' => $application->status,
            'precheck_passed' => $application->precheck_passed,
            'admin_note' => $application->review_note,
            'applicant' => $application->applicant?->only(['id', 'name', 'email']),
            'housing_type' => $application->housing_type,
            'owner_permission' => $application->owner_permission,
            'can_afford' => $application->can_afford,
            'long_term_plan' => $application->long_term_plan,
            'answers' => $application->answers,
            'housing_media_id' => $application->media->first()?->media_id,
            'submitted_at' => $application->submitted_at?->toIso8601String(),
            'reviewed_by' => $application->reviewed_by,
            'reviewed_at' => $application->reviewed_at?->toIso8601String(),
        ];
    }
}
