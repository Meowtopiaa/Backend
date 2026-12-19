<?php

namespace App\Modules\CatAdoption\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Cat\Models\Cat;
use App\Modules\CatAdoption\Models\Adoption;
use App\Modules\CatAdoption\Models\AdoptionApplication;
use App\Modules\CatAdoption\Models\AdoptionDecisionLog;
use App\Modules\CatAdoption\Models\AdoptionFollowup;
use App\Modules\CatAdoption\Models\AdoptionIssue;
use App\Modules\CatAdoption\Models\AdoptionReturn;
use App\Modules\Core\Services\CatStatusService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Panel admin adopsi (/admin/adoption, sesi web). Halaman ini hanya tampilan:
 * setiap keputusan diteruskan ke AdminAdoptionController supaya aturan status,
 * izin, alasan wajib, dan riwayat keputusan sama persis dengan API admin.
 */
class AdminAdoptionWebController extends Controller
{
    /** Tab panel dan izin yang membukanya (salah satu cukup). */
    public const TABS = [
        'applications' => ['adoption.review', 'adoption.approve'],
        'returns' => ['adoption.verify_return'],
        'issues' => ['adoption.review'],
        'followups' => ['adoption.review'],
        'cats' => ['adoption.set_ready'],
    ];

    public const PERMISSIONS = ['adoption.review', 'adoption.approve', 'adoption.verify_return', 'adoption.set_ready'];

    private const APPLICATION_STATUSES = [
        AdoptionApplication::STATUS_SUBMITTED,
        AdoptionApplication::STATUS_REVISION_REQUESTED,
        AdoptionApplication::STATUS_APPROVED,
        AdoptionApplication::STATUS_REJECTED,
    ];

    private const RETURN_STATUSES = [
        AdoptionReturn::STATUS_PENDING,
        AdoptionReturn::STATUS_APPROVED,
        AdoptionReturn::STATUS_CHANGES_REQUESTED,
        AdoptionReturn::STATUS_REJECTED,
        AdoptionReturn::STATUS_VERIFIED,
    ];

    /** Kucing yang menunggu penetapan kesiapan adopsi (ADP-05). */
    private const CAT_REVIEW_STATUSES = ['UNREVIEWED', 'RETURNED_REVIEW'];

    /** Label bahasa Indonesia dan warna badge untuk status di panel. */
    private const LABELS = [
        'application' => [
            'SUBMITTED' => ['Menunggu keputusan', 'badge-warning'],
            'REVISION_REQUESTED' => ['Perlu revisi', 'badge-info'],
            'APPROVED' => ['Disetujui', 'badge-success'],
            'REJECTED' => ['Ditolak', 'badge-danger'],
            'DRAFT' => ['Draf', 'badge-neutral'],
        ],
        'return' => [
            'PENDING' => ['Menunggu keputusan', 'badge-warning'],
            'APPROVED' => ['Disetujui', 'badge-info'],
            'CHANGES_REQUESTED' => ['Diminta perbaikan', 'badge-neutral'],
            'REJECTED' => ['Ditolak', 'badge-danger'],
            'VERIFIED' => ['Terverifikasi', 'badge-success'],
        ],
        'return_type' => [
            'REGULAR' => ['Biasa', 'badge-neutral'],
            'EMERGENCY' => ['Darurat', 'badge-danger'],
        ],
        'adoption' => [
            'ACTIVE' => ['Aktif', 'badge-success'],
            'RETURN_REQUESTED' => ['Pengembalian diajukan', 'badge-warning'],
            'RETURN_APPROVED' => ['Menunggu bukti', 'badge-info'],
            'RETURN_EVIDENCE_PENDING' => ['Bukti masuk', 'badge-warning'],
            'CLOSED_RETURNED' => ['Ditutup', 'badge-neutral'],
        ],
        'issue' => [
            'OPEN' => ['Baru', 'badge-warning'],
            'IN_PROGRESS' => ['Ditangani', 'badge-info'],
            'RESOLVED' => ['Selesai', 'badge-success'],
        ],
        'issue_type' => [
            'SICK' => ['Sakit', 'badge-danger'],
            'MISSING' => ['Hilang', 'badge-danger'],
            'DECEASED' => ['Meninggal', 'badge-neutral'],
            'DAMAGED_QR' => ['Kalung/QR rusak', 'badge-info'],
            'CARE' => ['Perawatan', 'badge-info'],
            'OTHER' => ['Lainnya', 'badge-neutral'],
        ],
        'followup' => [
            'PENDING' => ['Belum dikirim', 'badge-neutral'],
            'SUBMITTED' => ['Terkirim', 'badge-success'],
            'LATE' => ['Terlambat', 'badge-warning'],
            'REVIEWED' => ['Diperiksa', 'badge-info'],
        ],
        'cat' => [
            'UNREVIEWED' => ['Belum ditinjau', 'badge-neutral'],
            'RETURNED_REVIEW' => ['Baru dikembalikan', 'badge-warning'],
            'READY' => ['Siap adopsi', 'badge-success'],
        ],
        'action' => [
            'APPROVE' => ['Disetujui', 'badge-success'],
            'REQUEST_CHANGES' => ['Diminta perbaikan', 'badge-info'],
            'REJECT' => ['Ditolak', 'badge-danger'],
            'VERIFY' => ['Diverifikasi', 'badge-success'],
            'REQUEST_NEW_EVIDENCE' => ['Diminta bukti baru', 'badge-info'],
            'ACKNOWLEDGE' => ['Mulai ditangani', 'badge-info'],
            'RESOLVE' => ['Diselesaikan', 'badge-success'],
            'LINK_INCIDENT' => ['Ditautkan ke tiket insiden', 'badge-info'],
        ],
    ];

    public static function label(string $group, ?string $value): string
    {
        return self::LABELS[$group][$value][0] ?? ($value ?? '-');
    }

    public static function badge(string $group, ?string $value): string
    {
        return self::LABELS[$group][$value][1] ?? 'badge-neutral';
    }

    public function index(Request $request)
    {
        $user = $this->adminOrAbort();
        $allowedTabs = array_values(array_filter(array_keys(self::TABS), fn ($tab) => $this->canTab($user, $tab)));
        $tab = in_array($request->query('tab'), $allowedTabs, true) ? $request->query('tab') : $allowedTabs[0];
        $status = (string) $request->query('status', '');

        $data = match ($tab) {
            'applications' => $this->applicationsTab($status),
            'returns' => $this->returnsTab($status),
            'issues' => $this->issuesTab($status),
            'followups' => $this->followupsTab(),
            'cats' => $this->catsTab(),
        };

        return view('cat-adoption::admin.index', $data + [
            'tab' => $tab,
            'status' => $status,
            'allowedTabs' => $allowedTabs,
            'stats' => $this->stats($user),
        ]);
    }

    public function showApplication(string $id)
    {
        $this->authorizeTab('applications');
        $application = AdoptionApplication::with(['applicant:id,name,email,phone', 'media', 'reviewer:id,name'])->findOrFail($id);

        return view('cat-adoption::admin.application', [
            'application' => $application,
            'housingMediaId' => $application->media->first()?->media_id,
            'history' => $this->history(AdoptionDecisionLog::SUBJECT_APPLICATION, $application->id),
            'canApprove' => Auth::user()->can('adoption.approve'),
            'canReview' => Auth::user()->can('adoption.review'),
        ]);
    }

    public function decideApplication(Request $request, string $id): RedirectResponse
    {
        $this->authorizeTab('applications');

        return $this->forward(
            fn () => app(AdminAdoptionController::class)->decide($request, $id),
            "/admin/adoption/applications/{$id}",
        );
    }

    public function showReturn(string $id)
    {
        $this->authorizeTab('returns');
        $return = AdoptionReturn::with(['adoption.adopter:id,name,email,phone', 'adoption.cat:id,name,unique_code'])->findOrFail($id);

        return view('cat-adoption::admin.return', [
            'return' => $return,
            'adoption' => $return->adoption,
            'history' => $this->history(AdoptionDecisionLog::SUBJECT_RETURN, $return->id),
        ]);
    }

    public function decideReturn(Request $request, string $id): RedirectResponse
    {
        $this->authorizeTab('returns');

        return $this->forward(
            fn () => app(AdminAdoptionController::class)->decideReturn($request, $id, app(CatStatusService::class)),
            "/admin/adoption/returns/{$id}",
        );
    }

    public function verifyReturn(Request $request, string $id): RedirectResponse
    {
        $this->authorizeTab('returns');

        return $this->forward(
            fn () => app(AdminAdoptionController::class)->verifyReturn($request, $id, app(CatStatusService::class)),
            "/admin/adoption/returns/{$id}",
        );
    }

    public function showIssue(string $id)
    {
        $this->authorizeTab('issues');
        $issue = AdoptionIssue::with(['adoption.adopter:id,name,email,phone', 'adoption.cat:id,name,unique_code'])->findOrFail($id);

        return view('cat-adoption::admin.issue', [
            'issue' => $issue,
            'adoption' => $issue->adoption,
            'history' => $this->history(AdoptionDecisionLog::SUBJECT_ISSUE, $issue->id),
        ]);
    }

    public function handleIssue(Request $request, string $id): RedirectResponse
    {
        $this->authorizeTab('issues');

        return $this->forward(
            fn () => app(AdminAdoptionController::class)->handleIssue($request, $id),
            "/admin/adoption/issues/{$id}",
        );
    }

    public function setReady(Request $request, string $catId): RedirectResponse
    {
        $this->authorizeTab('cats');

        return $this->forward(
            fn () => app(AdminAdoptionController::class)->setReady($request, $catId, app(CatStatusService::class)),
            '/admin/adoption?tab=cats',
        );
    }

    /**
     * Foto privat adopsi (rumah, laporan kondisi, bukti pengembalian) hanya
     * untuk admin adopsi yang sudah masuk. Tidak lewat URL publik.
     */
    public function media(string $mediaId)
    {
        $this->adminOrAbort();

        $media = DB::table('media_files')->where('id', $mediaId)->first();
        abort_if($media === null || $media->purpose !== 'adoption_evidence', 404);

        $disk = Storage::disk($media->disk ?? 'local');
        abort_unless(! empty($media->path) && $disk->exists($media->path), 404);

        return response($disk->get($media->path), 200, [
            'Content-Type' => $media->mime ?? 'image/jpeg',
            'Cache-Control' => 'private, max-age=600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    // ── Data tiap tab ──────────────────────────────────────────────────────

    private function applicationsTab(string $status): array
    {
        $status = in_array($status, self::APPLICATION_STATUSES, true) ? $status : AdoptionApplication::STATUS_SUBMITTED;

        return [
            'status' => $status,
            'statusOptions' => self::APPLICATION_STATUSES,
            'applications' => AdoptionApplication::query()
                ->where('status', $status)
                ->with('applicant:id,name,email')
                ->orderBy('submitted_at')
                ->paginate(15)
                ->withQueryString(),
        ];
    }

    private function returnsTab(string $status): array
    {
        $statuses = in_array($status, self::RETURN_STATUSES, true)
            ? [$status]
            : [AdoptionReturn::STATUS_PENDING, AdoptionReturn::STATUS_APPROVED];

        return [
            'statusOptions' => self::RETURN_STATUSES,
            'returns' => AdoptionReturn::query()
                ->whereIn('status', $statuses)
                ->with(['adoption:id,status,adopter_id,cat_id', 'adoption.adopter:id,name,email', 'adoption.cat:id,name'])
                ->orderBy('created_at')
                ->paginate(15)
                ->withQueryString(),
        ];
    }

    private function issuesTab(string $status): array
    {
        $statuses = in_array($status, AdoptionIssue::STATUSES, true)
            ? [$status]
            : [AdoptionIssue::STATUS_OPEN, AdoptionIssue::STATUS_IN_PROGRESS];

        return [
            'statusOptions' => AdoptionIssue::STATUSES,
            'issues' => AdoptionIssue::query()
                ->whereIn('status', $statuses)
                ->with(['adoption:id,adopter_id,cat_id', 'adoption.adopter:id,name,email', 'adoption.cat:id,name'])
                ->orderByDesc('incident_requested')
                ->orderBy('created_at')
                ->paginate(15)
                ->withQueryString(),
        ];
    }

    private function followupsTab(): array
    {
        $today = now()->startOfDay();

        $overdue = AdoptionFollowup::query()
            ->where('status', AdoptionFollowup::STATUS_PENDING)
            ->where('due_at', '<', $today->copy()->subDays(AdminAdoptionController::MANUAL_CONTACT_DAYS - 1))
            ->whereHas('adoption', fn ($q) => $q->where('status', Adoption::STATUS_ACTIVE))
            ->with(['adoption.adopter:id,name,email,phone', 'adoption.cat:id,name'])
            ->orderBy('due_at')
            ->limit(50)
            ->get()
            ->map(function (AdoptionFollowup $followup) use ($today) {
                $digits = preg_replace('/\D/', '', (string) $followup->adoption->adopter?->phone);

                return [
                    'followup' => $followup,
                    'days_overdue' => (int) $followup->due_at->copy()->startOfDay()->diffInDays($today),
                    'whatsapp_url' => $digits === '' ? null : 'https://wa.me/' . preg_replace('/^0/', '62', $digits),
                ];
            });

        return [
            'overdue' => $overdue,
            'followups' => AdoptionFollowup::query()
                ->whereIn('status', [AdoptionFollowup::STATUS_SUBMITTED, AdoptionFollowup::STATUS_LATE])
                ->with(['adoption:id,adopter_id,cat_id', 'adoption.adopter:id,name,email', 'adoption.cat:id,name'])
                ->orderByDesc('submitted_at')
                ->paginate(15)
                ->withQueryString(),
        ];
    }

    private function catsTab(): array
    {
        return [
            'cats' => Cat::query()
                ->whereIn('adoption_status', self::CAT_REVIEW_STATUSES)
                ->where('presence_status', 'ON_CAMPUS')
                ->orderBy('name')
                ->paginate(15, ['id', 'name', 'unique_code', 'gender', 'age_group', 'adoption_status', 'updated_at'])
                ->withQueryString(),
        ];
    }

    private function stats(User $user): array
    {
        return [
            'applications' => $this->canTab($user, 'applications')
                ? AdoptionApplication::where('status', AdoptionApplication::STATUS_SUBMITTED)->count() : null,
            'returns' => $this->canTab($user, 'returns')
                ? AdoptionReturn::whereIn('status', [AdoptionReturn::STATUS_PENDING, AdoptionReturn::STATUS_APPROVED])->count() : null,
            'issues' => $this->canTab($user, 'issues')
                ? AdoptionIssue::whereIn('status', [AdoptionIssue::STATUS_OPEN, AdoptionIssue::STATUS_IN_PROGRESS])->count() : null,
            'overdue' => $this->canTab($user, 'followups')
                ? AdoptionFollowup::where('status', AdoptionFollowup::STATUS_PENDING)
                    ->where('due_at', '<', now()->startOfDay()->subDays(AdminAdoptionController::MANUAL_CONTACT_DAYS - 1))
                    ->whereHas('adoption', fn ($q) => $q->where('status', Adoption::STATUS_ACTIVE))
                    ->count() : null,
        ];
    }

    private function history(string $subject, string $id)
    {
        return AdoptionDecisionLog::query()
            ->where('subject_type', $subject)
            ->where('subject_id', $id)
            ->with('actor:id,name')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    // ── Izin dan penerusan keputusan ──────────────────────────────────────

    /**
     * Menjalankan aksi API admin lalu mengubah JSON-nya menjadi redirect dengan
     * pesan. Pesan sukses hanya muncul bila API benar-benar menyimpan.
     */
    private function forward(callable $action, string $back): RedirectResponse
    {
        try {
            $response = $action();
        } catch (HttpResponseException $e) {
            $response = $e->getResponse();
        }

        $payload = $response instanceof JsonResponse ? $response->getData(true) : [];
        if ($response->getStatusCode() < 300 && ($payload['success'] ?? false)) {
            return redirect($back)->with('notice', $payload['message'] ?? 'Tersimpan.');
        }

        $errors = collect($payload['errors'] ?? [])->flatten()->all();

        return redirect($back)
            ->withInput()
            ->with('error', $errors[0] ?? $payload['message'] ?? 'Keputusan belum tersimpan. Coba lagi.');
    }

    private function adminOrAbort(): User
    {
        Auth::shouldUse('web');
        $user = Auth::guard('web')->user();
        abort_unless($user instanceof User && $user->canAny(self::PERMISSIONS), 403, 'Anda tidak memiliki izin mengelola adopsi.');

        return $user;
    }

    private function authorizeTab(string $tab): void
    {
        abort_unless($this->canTab($this->adminOrAbort(), $tab), 403, 'Anda tidak memiliki izin untuk bagian ini.');
    }

    private function canTab(User $user, string $tab): bool
    {
        return $user->canAny(self::TABS[$tab]);
    }
}
