<?php

namespace App\Modules\IncidentReport\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\IncidentReport\Exceptions\IncidentDomainException;
use App\Modules\IncidentReport\Models\CaretakerProfile;
use App\Modules\IncidentReport\Models\IncidentReport;
use App\Modules\IncidentReport\Models\VetContact;
use App\Modules\IncidentReport\Services\IncidentAccess;
use App\Modules\IncidentReport\Services\IncidentDirectoryService;
use App\Modules\IncidentReport\Services\IncidentDispatchService;
use App\Modules\IncidentReport\Services\IncidentInsightService;
use App\Modules\IncidentReport\Services\IncidentPresenter;
use App\Modules\IncidentReport\Services\IncidentWorkflowService;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Panel admin web modul insiden (master menu "CatCare" di sidebar admin bersama).
 *
 * Seluruh aksi memanggil service yang sama dengan REST API admin, sehingga aturan bisnis,
 * audit, poin, dan perubahan status kucing tetap satu sumber. Akses: incident.view +
 * incident.dispatch; tutup, tolak, dan duplikat tetap butuh incident.close (dicek service).
 */
class AdminIncidentWebController extends Controller
{
    private const TABS = ['queue', 'caretakers', 'vets', 'hotspots'];
    private const TZ = 'Asia/Jakarta';

    public function __construct(
        private readonly IncidentAccess $access,
        private readonly IncidentWorkflowService $workflow,
        private readonly IncidentDispatchService $dispatch,
        private readonly IncidentDirectoryService $directory,
        private readonly IncidentInsightService $insight,
        private readonly IncidentPresenter $presenter,
    ) {}

    // ================================================================== halaman

    public function index(Request $request)
    {
        $admin = $this->admin();
        $this->dispatch->expireStaleOffers();

        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'queue';
        $filters = [
            'status' => strtoupper(trim((string) $request->query('status', ''))),
            'urgency' => strtoupper(trim((string) $request->query('urgency', ''))),
            'category' => strtoupper(trim((string) $request->query('category', ''))),
            'q' => trim((string) $request->query('q', '')),
            'days' => max(1, min(365, (int) $request->query('days', 30))),
        ];

        $data = [
            'tab' => $tab,
            'filters' => $filters,
            'stats' => $this->insight->queueStats(),
            'tz' => self::TZ,
            'canClose' => $this->access->canClose($admin),
        ];

        if ($tab === 'queue') {
            $data['incidents'] = $this->queueQuery($filters)->paginate(15)->withQueryString();
        } elseif ($tab === 'caretakers') {
            $data['caretakers'] = CaretakerProfile::with('user:id,name,email')
                ->orderByDesc('is_available')->orderBy('updated_at', 'desc')->get()
                ->map(fn (CaretakerProfile $p) => $this->presenter->caretaker($p));
            $data['territories'] = DB::table('territories')->orderBy('name')->get(['id', 'code', 'name']);
        } elseif ($tab === 'vets') {
            $data['vets'] = VetContact::orderByDesc('is_active')->orderBy('name')->get();
        } else {
            $data['hotspots'] = $this->insight->hotspots($filters['days']);
        }

        return view('incident-report::admin.index', $data);
    }

    public function show(string $id)
    {
        $this->admin();
        $this->dispatch->expireStaleOffers();

        $incident = IncidentReport::withCount('media')->find($id);
        if ($incident === null) {
            return $this->toQueue(error: 'Tiket tidak ditemukan.');
        }

        $detail = $this->presenter->incident($incident, IncidentAccess::VIEW_ADMIN, true);
        $from = $incident->status;
        $adminTargets = array_values(array_filter(
            IncidentWorkflowService::TRANSITIONS[$from] ?? [],
            fn ($s) => !in_array($s, [IncidentReport::STATUS_ASSIGNED, IncidentReport::STATUS_CLOSED, IncidentReport::STATUS_REJECTED, IncidentReport::STATUS_DUPLICATE], true)
        ));

        return view('incident-report::admin.show', [
            'incident' => $incident,
            'detail' => $detail,
            'candidates' => in_array($from, IncidentDispatchService::ASSIGNABLE_STATUSES, true) && !$detail['handled_by_admin_only']
                ? $this->dispatch->candidates($incident)
                : [],
            'adminTargets' => $adminTargets,
            'canReject' => in_array(IncidentReport::STATUS_REJECTED, IncidentWorkflowService::TRANSITIONS[$from] ?? [], true),
            'canClose' => $this->access->canClose(Auth::guard('web')->user()),
            'recentTickets' => IncidentReport::where('id', '!=', $incident->id)
                ->whereNotIn('status', IncidentReport::FINAL_STATUSES)
                ->latest('created_at')->limit(30)->get(['id', 'ticket_code', 'category']),
            'tz' => self::TZ,
        ]);
    }

    // ================================================================== aksi tiket

    public function verify(Request $request, string $id): RedirectResponse
    {
        return $this->act($request, $id, [
            'urgency' => ['nullable', Rule::in(IncidentReport::URGENCIES)],
            'note' => ['nullable', 'string', 'max:1000'],
        ], function (User $admin, array $data) use ($id) {
            $result = $this->workflow->verify($admin, $id, $data['note'] ?? null, $data['urgency'] ?? null);
            $reward = $result['reward'];

            return $reward === null
                ? 'Tiket sudah diverifikasi sebelumnya.'
                : 'Laporan diverifikasi. Poin pelapor: ' . match ($reward['status']) {
                    'CREDITED' => "{$reward['points']} poin dikreditkan" . (!empty($reward['reward_capped']) ? ' (batas harian tercapai)' : '') . '.',
                    'NOT_ELIGIBLE' => 'tidak diberikan (' . ($reward['reason'] ?? 'tidak memenuhi syarat') . ').',
                    default => 'gagal dicatat, cek log audit.',
                };
        });
    }

    public function urgency(Request $request, string $id): RedirectResponse
    {
        return $this->act($request, $id, [
            'urgency' => ['required', Rule::in(IncidentReport::URGENCIES)],
            'reason' => ['required', 'string', 'max:500'],
        ], function (User $admin, array $data) use ($id) {
            $this->workflow->changeUrgency($admin, $id, $data['urgency'], trim($data['reason']));

            return 'Urgensi tiket diperbarui.';
        });
    }

    public function assign(Request $request, string $id): RedirectResponse
    {
        return $this->act($request, $id, [
            'caretaker_id' => ['required', 'string', 'size:26'],
            'override' => ['nullable', 'boolean'],
            'reason' => ['required_if:override,1', 'nullable', 'string', 'max:500'],
        ], function (User $admin, array $data) use ($id) {
            $assignment = $this->dispatch->assign($admin, $id, $data['caretaker_id'], (bool) ($data['override'] ?? false), $data['reason'] ?? null);
            $name = $assignment->caretaker?->name ?? 'relawan';

            return "Tugas ditawarkan ke {$name}. Relawan punya waktu 15 menit untuk menerima.";
        });
    }

    public function status(Request $request, string $id): RedirectResponse
    {
        return $this->act($request, $id, [
            'status' => ['required', Rule::in(IncidentReport::STATUSES)],
            'note' => ['required', 'string', 'max:1000'],
            'duplicate_of' => ['nullable', 'string', 'size:26'],
        ], function (User $admin, array $data) use ($id) {
            $updated = $this->workflow->transition($admin, $id, $data['status'], trim($data['note']), [
                'duplicate_of' => $data['duplicate_of'] ?? null,
            ]);

            return 'Status tiket menjadi ' . self::statusLabel($updated->status) . '.';
        });
    }

    public function close(Request $request, string $id): RedirectResponse
    {
        return $this->act($request, $id, [
            'note' => ['required', 'string', 'max:1000'],
            'cat_health_status' => ['nullable', Rule::in(['HEALTHY', 'UNDER_CARE'])],
        ], function (User $admin, array $data) use ($id) {
            $this->workflow->close($admin, $id, trim($data['note']), $data['cat_health_status'] ?? null);

            return 'Tiket ditutup setelah peninjauan.';
        });
    }

    // ================================================================== relawan & dokter hewan

    public function storeCaretaker(Request $request): RedirectResponse
    {
        return $this->manage($request, 'caretakers', [
            'email' => ['required', 'email', Rule::exists('users', 'email')->whereNull('deleted_at')],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9\s\-]{6,30}$/'],
            'territory_ids' => ['nullable', 'array'],
            'territory_ids.*' => ['string', Rule::exists('territories', 'id')],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
        ], function (User $admin, array $data) {
            $user = User::where('email', $data['email'])->firstOrFail();
            $this->directory->createCaretaker($admin, array_filter([
                'user_id' => $user->id,
                'phone' => $data['phone'] ?? null,
                'territory_ids' => $data['territory_ids'] ?? null,
                'last_location' => isset($data['lat']) ? ['lat' => (float) $data['lat'], 'lng' => (float) $data['lng']] : null,
            ], fn ($v) => $v !== null));

            return "{$user->name} terdaftar sebagai relawan.";
        }, ['email.exists' => 'Tidak ada akun dengan email tersebut.']);
    }

    public function updateCaretaker(Request $request, string $userId): RedirectResponse
    {
        return $this->manage($request, 'caretakers', [
            'is_available' => ['required', 'boolean'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9\s\-]{6,30}$/'],
        ], function (User $admin, array $data) use ($userId) {
            $this->directory->updateCaretaker($admin, $userId, [
                'is_available' => (bool) $data['is_available'],
                'phone' => $data['phone'] ?? null,
            ]);

            return 'Data relawan diperbarui.';
        });
    }

    public function deleteCaretaker(Request $request, string $userId): RedirectResponse
    {
        return $this->manage($request, 'caretakers', [], function (User $admin) use ($userId) {
            $this->directory->deleteCaretaker($admin, $userId);

            return 'Relawan dihapus dari daftar. Riwayat penugasannya tetap tersimpan.';
        });
    }

    public function storeVet(Request $request): RedirectResponse
    {
        return $this->manage($request, 'vets', $this->vetRules(true), function (User $admin, array $data) {
            $this->directory->createVet($admin, $this->vetPayload($data));

            return 'Kontak dokter hewan tersimpan.';
        });
    }

    public function updateVet(Request $request, string $id): RedirectResponse
    {
        return $this->manage($request, 'vets', $this->vetRules(false), function (User $admin, array $data) use ($id) {
            $this->directory->updateVet($admin, $id, $this->vetPayload($data));

            return 'Kontak dokter hewan diperbarui.';
        });
    }

    public function deleteVet(Request $request, string $id): RedirectResponse
    {
        return $this->manage($request, 'vets', [], function (User $admin) use ($id) {
            $this->directory->deleteVet($admin, $id);

            return 'Kontak dokter hewan dihapus.';
        });
    }

    // ================================================================== util tampilan

    public static function statusLabel(?string $status): string
    {
        return [
            'RECEIVED' => 'Diterima',
            'WAITING_ASSIGNMENT' => 'Menunggu Petugas',
            'ASSIGNED' => 'Ditugaskan',
            'IN_PROGRESS' => 'Sedang Ditangani',
            'RESOLVED' => 'Selesai Ditangani',
            'CLOSED' => 'Ditutup',
            'REJECTED' => 'Ditolak',
            'DUPLICATE' => 'Duplikat',
        ][$status] ?? (string) $status;
    }

    public static function statusBadge(?string $status): string
    {
        return match ($status) {
            'RECEIVED' => 'badge-info',
            'WAITING_ASSIGNMENT' => 'badge-warning',
            'ASSIGNED', 'IN_PROGRESS' => 'badge-info',
            'RESOLVED', 'CLOSED' => 'badge-success',
            'REJECTED', 'DUPLICATE' => 'badge-neutral',
            default => 'badge-neutral',
        };
    }

    public static function categoryLabel(?string $category): string
    {
        return [
            'SICK' => 'Sakit', 'INJURED' => 'Terluka', 'AGGRESSIVE' => 'Agresif', 'DECEASED' => 'Meninggal',
            'OTHER' => 'Lainnya', 'MISSING' => 'Hilang', 'FOUND' => 'Ditemukan', 'NEW_CAT' => 'Kucing Baru',
            'DAMAGED_QR' => 'QR Rusak',
        ][$category] ?? (string) $category;
    }

    public static function urgencyLabel(?string $urgency): string
    {
        return ['LOW' => 'Rendah', 'MEDIUM' => 'Sedang', 'HIGH' => 'Tinggi'][$urgency] ?? (string) $urgency;
    }

    public static function urgencyBadge(?string $urgency): string
    {
        return match ($urgency) {
            'HIGH' => 'badge-danger',
            'MEDIUM' => 'badge-warning',
            default => 'badge-info',
        };
    }

    // ================================================================== internal

    private function admin(): User
    {
        Auth::shouldUse('web');
        $user = Auth::guard('web')->user();

        if (!$this->access->isQueueAdmin($user)) {
            abort(403, 'Anda tidak memiliki izin mengelola modul insiden.');
        }

        return $user;
    }

    private function queueQuery(array $filters)
    {
        $query = IncidentReport::withCount('media')
            ->with(['cat:id,name,unique_code', 'reporter:id,name', 'activeAssignment.caretaker:id,name', 'assignee:id,name']);

        if (in_array($filters['status'], IncidentReport::STATUSES, true)) {
            $query->where('status', $filters['status']);
        } elseif ($filters['status'] === 'ALL') {
            // semua status
        } else {
            $query->whereNotIn('status', IncidentReport::FINAL_STATUSES);
        }
        if (in_array($filters['urgency'], IncidentReport::URGENCIES, true)) {
            $query->where('urgency', $filters['urgency']);
        }
        if (in_array($filters['category'], IncidentReport::CATEGORIES, true)) {
            $query->where('category', $filters['category']);
        }
        if ($filters['q'] !== '') {
            $query->where('ticket_code', 'like', '%' . strtoupper($filters['q']) . '%');
        }

        return $query->orderByRaw("CASE urgency WHEN 'HIGH' THEN 0 WHEN 'MEDIUM' THEN 1 ELSE 2 END")
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /** Jalankan aksi tiket, lalu kembali ke detail tiket dengan pesan berhasil atau gagal. */
    private function act(Request $request, string $id, array $rules, Closure $run): RedirectResponse
    {
        $admin = $this->admin();
        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return $this->toDetail($id, error: $validator->errors()->first());
        }

        try {
            return $this->toDetail($id, notice: $run($admin, $validator->validated()));
        } catch (IncidentDomainException $e) {
            return $this->toDetail($id, error: $e->getMessage());
        }
    }

    /** Jalankan aksi data relawan/dokter hewan, lalu kembali ke tab terkait. */
    private function manage(Request $request, string $tab, array $rules, Closure $run, array $messages = []): RedirectResponse
    {
        $admin = $this->admin();
        $validator = Validator::make($request->all(), $rules, $messages);
        if ($validator->fails()) {
            return $this->toTab($tab, error: $validator->errors()->first());
        }

        try {
            return $this->toTab($tab, notice: $run($admin, $validator->validated()));
        } catch (IncidentDomainException $e) {
            return $this->toTab($tab, error: $e->getMessage());
        }
    }

    private function vetRules(bool $create): array
    {
        $phone = ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9\s\-]{6,30}$/'];

        return [
            'name' => [$create ? 'required' : 'sometimes', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => $phone,
            'whatsapp' => $phone,
            'open_hours' => ['nullable', 'string', 'max:150'],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    private function vetPayload(array $data): array
    {
        $payload = array_intersect_key($data, array_flip(['name', 'address', 'phone', 'whatsapp', 'open_hours']));
        if (array_key_exists('is_active', $data) && $data['is_active'] !== null) {
            $payload['is_active'] = (bool) $data['is_active'];
        }
        if (isset($data['lat'], $data['lng'])) {
            $payload['location'] = ['lat' => (float) $data['lat'], 'lng' => (float) $data['lng']];
        }

        return $payload;
    }

    private function toDetail(string $id, ?string $notice = null, ?string $error = null): RedirectResponse
    {
        return redirect('/admin/incidents/' . $id . $this->flash($notice, $error));
    }

    private function toTab(string $tab, ?string $notice = null, ?string $error = null): RedirectResponse
    {
        return redirect('/admin/incidents?tab=' . $tab . str_replace('?', '&', $this->flash($notice, $error)));
    }

    private function toQueue(?string $notice = null, ?string $error = null): RedirectResponse
    {
        return $this->toTab('queue', $notice, $error);
    }

    private function flash(?string $notice, ?string $error): string
    {
        if ($error !== null) {
            return '?error=' . urlencode($error);
        }

        return $notice !== null ? '?notice=' . urlencode($notice) : '';
    }
}
