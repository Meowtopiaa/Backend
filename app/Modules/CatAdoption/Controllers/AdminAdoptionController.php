<?php

namespace App\Modules\CatAdoption\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cat\Models\Cat;
use App\Modules\CatAdoption\Models\Adoption;
use App\Modules\CatAdoption\Models\AdoptionApplication;
use App\Modules\CatAdoption\Models\AdoptionIssue;
use App\Modules\CatAdoption\Models\AdoptionReturn;
use App\Modules\Core\Services\CatStatusService;
use App\Support\ApiResponse;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\component\HttpKernel\Exception\ConflictHttpException;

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

    /**
     * ADP-11: Admin setujui atau tolak pengajuan pengembalian.
     */
    public function decideReturn(Request $request, string $returnId)
    {
        if (!$request->user()->can('adoption.review')) {
            return ApiResponse::error('Kamu tidak memiliki izin.', 403, 'FORBIDDEN');
        }

        $validator = validator($request->all(), [
            'decision' => ['required', 'in:APPROVE,REJECT'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);
        if ($validator->fails()) {
            return ApiResponse::error('Data tidak valid.', 422, 'VALIDATION_ERROR', $validator->errors());
        }

        $return = AdoptionReturn::with('adoption')->findOrFail($returnId);

        if ($return->status !== AdoptionReturn::STATUS_PENDING) {
            return ApiResponse::error('Pengajuan sudah diputuskan.', 409, 'CONFLICT');
        }

        $decision = $request->input('decision');

        DB::transaction(function () use ($return, $decision, $request) {
            if ($decision === 'APPROVE') {
                $return->update(['status' => AdoptionReturn::STATUS_APPROVED]);
                $return->adoption->update(['status' => Adoption::STATUS_RETURN_APPROVED]);
            } else {
                $return->update(['status' => AdoptionReturn::STATUS_REJECTED]);
                $return->adoption->update(['status' => Adoption::STATUS_ACTIVE]);
            }
        });

        return ApiResponse::success([
            'return_id' => $return->id,
            'status' => $return->status,
        ], $decision === 'APPROVE' ? 'Pengembalian disetujui. Adopter dapat mengunggah bukti.' : 'Pengembalian ditolak.');
    }

    /**
     * ADP-12: Admin verifikasi bukti pengembalian fisik.
     */
    public function verifyReturn(Request $request, string $returnId, CatStatusService $statuses)
    {
        if (!$request->user()->can('adoption.verify_return')) {
            return ApiResponse::error('Kamu tidak memiliki izin.', 403, 'FORBIDDEN');
        }

        $return = AdoptionReturn::with(['adoption.cat'])->findOrFail($returnId);

        if ($return->status !== AdoptionReturn::STATUS_VERIFIED) {
            return ApiResponse::error('Belum ada bukti pengembalian.', 409, 'NO_PROOF');
        }

        if ($return->adoption->status === Adoption::STATUS_CLOSED_RETURNED) {
            return ApiResponse::error('Pengembalian sudah diverifikasi sebelumnya.', 409, 'ALREADY_VERIFIED');
        }

        DB::transaction(function () use ($return, $request, $statuses) {
            $adoption = $return->adoption;
            $cat = $adoption->cat;

            // Update return
            $return->update([
                'verified_by' => $request->user()->id,
                'verified_at' => now(),
            ]);

            // Close adoption
            $adoption->update([
                'status' => Adoption::STATUS_CLOSED_RETURNED,
                'closed_at' => now(),
                'rehome_cooldown_until' => now()->addDays(Adoption::REHOME_COOLDOWN_DAYS),
            ]);

            // Update cat status: ADOPTED -> RETURN_PENDING -> RETURNED_REVIEW
            if ($cat->adoption_status === 'ADOPTED') {
                $statuses->change($cat, 'adoption_status', 'RETURN_PENDING', $request->user(), 'CatAdoption', 'Pengembalian diverifikasi - transisi', Adoption::class, $adoption->id);
            }
            $statuses->change($cat, 'adoption_status', 'RETURNED_REVIEW', $request->user(), 'CatAdoption', 'Pengembalian diverifikasi', Adoption::class, $adoption->id);
            $statuses->change($cat, 'presence_status', 'ON_CAMPUS', $request->user(), 'CatAdoption', 'Pengembalian diverifikasi', Adoption::class, $adoption->id);
        });

        return ApiResponse::success([
            'return_id' => $return->id,
            'adoption_id' => $return->adoption->id,
            'adoption_status' => $return->adoption->status,
        ], 'Pengembalian berhasil diverifikasi. Kucing kembali ke kampus dengan status RETURNED_REVIEW.');
    }

    /**
     * ADP-15: Daftar kendala adopsi untuk admin.
     */
    public function issues(Request $request)
    {
        if (!$request->user()->can('adoption.review')) {
            return ApiResponse::error('Kamu tidak memiliki izin.', 403, 'FORBIDDEN');
        }

        $issues = AdoptionIssue::with(['adoption.cat:id,name', 'adoption.adopter:id,name,email'])
            ->where('status', AdoptionIssue::STATUS_OPEN)
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        $issues->getCollection()->transform(fn (AdoptionIssue $issue) => [
            'id' => $issue->id,
            'type' => $issue->type,
            'description' => $issue->description,
            'media_id' => $issue->media_id,
            'cat' => $issue->adoption->cat?->only(['id', 'name']),
            'adopter' => $issue->adoption->adopter?->only(['id', 'name', 'email']),
            'created_at' => $issue->created_at->toIso8601String(),
        ]);

        return ApiResponse::paginated($issues, 'Daftar kendala adopsi.');
    }

    /**
     * ADP-13: Admin handle issue (tandai handled atau buat tiket insiden).
     */
    public function handleIssue(Request $request, string $issueId)
    {
        if (!$request->user()->can('adoption.review')) {
            return ApiResponse::error('Kamu tidak memiliki izin.', 403, 'FORBIDDEN');
        }

        $validator = validator($request->all(), [
            'incident_report_id' => ['nullable', 'string', 'size:26'],
        ]);
        if ($validator->fails()) {
            return ApiResponse::error('Data tidak valid.', 422, 'VALIDATION_ERROR', $validator->errors());
        }

        $issue = AdoptionIssue::findOrFail($issueId);

        $issue->update([
            'handled_by' => $request->user()->id,
            'incident_report_id' => $request->input('incident_report_id'),
            'status' => 'HANDLED',
        ]);

        return ApiResponse::success([
            'issue_id' => $issue->id,
            'status' => $issue->status,
        ], 'Kendala ditandai ditangani.');
    }
}
