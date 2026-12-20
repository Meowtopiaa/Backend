<?php

namespace App\Modules\FeedingSpot\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\FeedingSpot\Filament\Resources\FeedingReviewQueueResource;
use App\Modules\FeedingSpot\Filament\Resources\FeedingSpotResource;
use App\Modules\FeedingSpot\Models\FeedingActivity;
use App\Modules\FeedingSpot\Models\FeedingReview;
use App\Modules\FeedingSpot\Models\FeedingSetting;
use App\Modules\FeedingSpot\Models\FeedingSpot;
use App\Modules\FeedingSpot\Models\FeedingSpotHistory;
use App\Modules\FeedingSpot\Services\FeedingReviewService;
use App\Modules\FeedingSpot\Services\FeedingSpotManagementService;
use App\Modules\FeedingSpot\Services\FeedingSpotQrCodeService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AdminFeedingSpotController extends Controller
{
    public function __construct(
        private readonly FeedingReviewService $reviewService,
        private readonly FeedingSpotManagementService $spotService,
        private readonly FeedingSpotQrCodeService $qrService,
    ) {}

    public function adminLogin()
    {
        Auth::shouldUse('web');
        if (Auth::guard('web')->check() && $this->canAccessAdminPanel(Auth::guard('web')->user())) {
            return redirect('/admin');
        }

        return view('feeding-spot::filament.admin-login');
    }

    public function adminAuthenticate(Request $request)
    {
        Auth::shouldUse('web');
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);
        $credentials['is_active'] = true;

        if (!Auth::guard('web')->attempt($credentials)) {
            return back()->withErrors(['email' => 'Email atau kata sandi tidak sesuai.'])->onlyInput('email');
        }

        $request->session()->regenerate();
        if (!$this->canAccessAdminPanel(Auth::guard('web')->user())) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()->withErrors(['email' => 'Akun ini tidak memiliki akses ke panel admin.'])->onlyInput('email');
        }

        return redirect()->intended('/admin');
    }

    public function adminLogout(Request $request)
    {
        Auth::shouldUse('web');
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/admin/login');
    }

    private function canAccessAdminPanel(?User $user): bool
    {
        return $user !== null && (
            $user->can('spot.manage')
            || $user->can('feeding.review')
            || $user->can('cat.edit')
            || $user->can('cat.curate')
            || $user->can('cat.qr.regenerate')
            // Panel admin adopsi (E-Nigma) memakai login yang sama.
            || $user->canAny(\App\Modules\CatAdoption\Controllers\AdminAdoptionWebController::PERMISSIONS)
        );
    }

    /**
     * GET /api/v1/admin/feeding/spots
     * Daftar seluruh feeding spot untuk admin (termasuk INACTIVE),
     * dengan filter status, pencarian nama/kode, dan paginasi (AFS-01, Bagian 8.4).
     * Permission: spot.manage
     */
    public function indexSpots(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', Rule::in(FeedingSpotManagementService::ALLOWED_STATUSES)],
            'territory_id' => ['nullable', 'string', 'size:26'],
            'search' => ['nullable', 'string', 'max:255'],
            'q' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 15);
        $paginator = $this->spotService->paginateAdminSpots($validated, $perPage);

        return ApiResponse::paginated($paginator, 'Daftar titik feeding spot admin berhasil diambil.');
    }

    /**
     * GET /api/v1/admin/feeding/spots/{id}
     * Detail lengkap feeding spot untuk admin, termasuk status_reason,
     * token QR aktif, kucing terkait, dan log audit (AFS-01, Bagian 8.4).
     * Permission: spot.manage
     */
    public function showSpot(string $id): JsonResponse
    {
        $spot = FeedingSpot::where('id', $id)->orWhere('code', $id)->first();
        if (!$spot) {
            return ApiResponse::error('Titik feeding spot tidak ditemukan.', 404, 'SPOT_NOT_FOUND');
        }

        $detail = $this->spotService->getAdminSpotDetail($spot);

        return ApiResponse::success($detail, 'Detail titik feeding spot berhasil diambil.');
    }

    /**
     * POST /api/v1/admin/feeding/spots
     * Buat titik feeding spot baru beserta token QR resmi (AFS-01, MEOW-7).
     * Permission: spot.manage
     */
    public function storeSpot(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['nullable', 'string', 'max:64', 'unique:feeding_spots,code'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'territory_id' => ['nullable', 'string', 'size:26', 'exists:territories,id'],
            'status' => ['nullable', 'string', Rule::in(FeedingSpotManagementService::ALLOWED_STATUSES)],
            'status_reason' => [
                'nullable',
                'string',
                'max:500',
                Rule::requiredIf(fn () => strtoupper((string) $request->input('status', 'ACTIVE')) === 'TEMPORARILY_UNAVAILABLE'),
            ],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'photo_media_id' => ['nullable', 'string', 'size:26', 'exists:media_files,id'],
            'cat_ids' => ['nullable', 'array'],
            'cat_ids.*' => ['required', 'string', 'size:26', Rule::exists('cats', 'id')->whereNull('deleted_at')],
        ]);

        if (!FeedingSpotManagementService::isPointInsideTelkomCampus((float) $validated['latitude'], (float) $validated['longitude'])) {
            return ApiResponse::error(
                'Titik lokasi ditolak: Koordinat berada di luar batas wilayah Kampus Telkom University.',
                422,
                'OUTSIDE_CAMPUS_BOUNDARY',
                ['latitude' => ['Koordinat berada di luar batas wilayah Kampus Telkom University.']]
            );
        }

        if ($request->hasFile('photo')) {
            $validated['photo'] = $request->file('photo');
        }

        $spot = $this->spotService->createSpot($validated, $request->user());

        if ($request->has('cat_ids')) {
            $spot->cats()->sync(array_values(array_unique($validated['cat_ids'] ?? [])));
        }
        $spot->load('cats:id,unique_code,name,presence_status,health_status');

        return ApiResponse::created(
            $this->spotService->formatAdminSpot($spot),
            'Titik feeding spot berhasil dibuat.'
        );
    }

    /**
     * PATCH /api/v1/admin/feeding/spots/{id}
     * Perbarui data, koordinat, atau status feeding spot (ACTIVE, MAINTENANCE, TEMPORARILY_UNAVAILABLE, INACTIVE).
     * Tidak ada DELETE: menonaktifkan spot dilakukan dengan PATCH status ke INACTIVE (AFS-01, Bagian 8.4).
     * Permission: spot.manage
     */
    public function updateSpot(Request $request, string $id): JsonResponse
    {
        $spot = FeedingSpot::where('id', $id)->orWhere('code', $id)->first();
        if (!$spot) {
            return ApiResponse::error('Titik feeding spot tidak ditemukan.', 404, 'SPOT_NOT_FOUND');
        }

        $validated = $request->validate([
            'code' => ['sometimes', 'required', 'string', 'max:64', Rule::unique('feeding_spots', 'code')->ignore($spot->id)],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'latitude' => ['sometimes', 'required', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'required', 'numeric', 'between:-180,180'],
            'territory_id' => ['nullable', 'string', 'size:26', 'exists:territories,id'],
            'status' => ['sometimes', 'required', 'string', Rule::in(FeedingSpotManagementService::ALLOWED_STATUSES)],
            'status_reason' => [
                'nullable',
                'string',
                'max:500',
                Rule::requiredIf(function () use ($request, $spot) {
                    $targetStatus = strtoupper((string) ($request->input('status') ?? $spot->status));
                    if ($targetStatus !== 'TEMPORARILY_UNAVAILABLE') {
                        return false;
                    }

                    return $request->has('status') || $request->has('status_reason') || empty($spot->status_reason);
                }),
            ],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'photo_media_id' => ['nullable', 'string', 'size:26', 'exists:media_files,id'],
            'remove_photo' => ['nullable', 'boolean'],
            'cat_ids' => ['nullable', 'array'],
            'cat_ids.*' => ['required', 'string', 'size:26', Rule::exists('cats', 'id')->whereNull('deleted_at')],
        ]);

        if (array_key_exists('latitude', $validated) || array_key_exists('longitude', $validated)) {
            $targetLat = array_key_exists('latitude', $validated) ? (float) $validated['latitude'] : (float) $spot->latitude;
            $targetLng = array_key_exists('longitude', $validated) ? (float) $validated['longitude'] : (float) $spot->longitude;
            if (!FeedingSpotManagementService::isPointInsideTelkomCampus($targetLat, $targetLng)) {
                return ApiResponse::error(
                    'Titik lokasi ditolak: Koordinat berada di luar batas wilayah Kampus Telkom University.',
                    422,
                    'OUTSIDE_CAMPUS_BOUNDARY',
                    ['latitude' => ['Koordinat berada di luar batas wilayah Kampus Telkom University.']]
                );
            }
        }

        if ($request->hasFile('photo')) {
            $validated['photo'] = $request->file('photo');
        }
        if ($request->boolean('remove_photo')) {
            $validated['remove_photo'] = true;
        }

        $updated = $this->spotService->updateSpot($spot, $validated, $request->user());

        if ($request->has('cat_ids')) {
            $updated->cats()->sync(array_values(array_unique($validated['cat_ids'] ?? [])));
        }
        $updated->load('cats:id,unique_code,name,presence_status,health_status');

        return ApiResponse::success(
            $this->spotService->formatAdminSpot($updated),
            'Titik feeding spot berhasil diperbarui.'
        );
    }

    /**
     * GET /api/v1/admin/feeding/review-queue
     * Daftar antrean pengajuan pemberian makan berstatus UNDER_REVIEW (AFS-07, MEOW-12, MEOW-22).
     * Permission: feeding.review
     */
    public function reviewQueue(Request $request): JsonResponse
    {
        $status = $request->filled('status')
            ? $request->string('status')->upper()->toString()
            : 'UNDER_REVIEW';

        $excludeSelf = $request->boolean('exclude_self', false);
        $risk = $request->query('risk');

        $query = $this->reviewService->applyOldestFirstOrder(
            $this->reviewService->applySuspiciousFilter(
                $this->reviewService->getReviewQueueQuery($request->user(), excludeSelf: $excludeSelf, status: $status),
                is_string($risk) ? $risk : null
            )
        );

        if ($request->filled('per_page')) {
            $perPage = max(1, min(50, (int) $request->query('per_page', 10)));
            $paginator = $query->paginate($perPage);
            $paginator->setCollection(
                $paginator->getCollection()->map(fn (FeedingActivity $a) => $this->reviewService->formatQueueItem($a))->values()
            );

            return ApiResponse::paginated($paginator, 'Antrean review pemberian pakan berhasil diambil.');
        }

        $items = $query->get()
            ->map(fn (FeedingActivity $a) => $this->reviewService->formatQueueItem($a))
            ->values();

        return ApiResponse::success($items, 'Antrean review pemberian pakan berhasil diambil.');
    }

    /**
     * POST /api/v1/admin/feeding/activities/{id}/review
     * Simpan keputusan reviewer (VERIFIED atau REJECTED) dengan larangan self-review (AFS-07, AFS-10, MEOW-12, MEOW-22).
     * Permission: feeding.review
     */
    public function reviewActivity(Request $request, string $id): JsonResponse
    {
        $activity = FeedingActivity::with(['user', 'spot'])->find($id);
        if (!$activity) {
            return ApiResponse::error('Aktivitas pemberian pakan tidak ditemukan.', 404, 'ACTIVITY_NOT_FOUND');
        }

        $reviewer = $request->user();

        // AFS-07: Reviewer tidak boleh me-review pengajuannya sendiri
        if ($activity->user_id === $reviewer->id) {
            return ApiResponse::error(
                'Reviewer tidak diperbolehkan memeriksa pengajuan pemberian pakan miliknya sendiri.',
                403,
                'SELF_REVIEW_FORBIDDEN'
            );
        }

        $maxPoints = max(0, (int) FeedingSetting::getFloat('reward_max_points', FeedingSetting::getFloat('max_points', 20.0)));

        $validated = $request->validate([
            'decision' => ['required', 'string', Rule::in(['VERIFIED', 'REJECTED'])],
            'notes' => ['required_without:reason', 'nullable', 'string', 'max:1000'],
            'reason' => ['required_without:notes', 'nullable', 'string', 'max:1000'],
            'points' => ['nullable', 'integer', 'min:0', "max:{$maxPoints}"],
        ]);

        if (!in_array($activity->status, ['UNDER_REVIEW', 'SUBMITTED', 'VERIFIED', 'REJECTED'], true)) {
            return ApiResponse::error(
                "Aktivitas berstatus {$activity->status} tidak dapat direview.",
                422,
                'INVALID_ACTIVITY_STATUS'
            );
        }

        $decision = $validated['decision'];
        $reason = $validated['notes'] ?? $validated['reason'] ?? null;
        $manualPoints = ($decision === 'VERIFIED' && array_key_exists('points', $validated) && $validated['points'] !== null)
            ? (int) $validated['points']
            : null;

        try {
            $payload = $this->reviewService->reviewActivity($activity, $reviewer, $decision, $reason, $manualPoints);
        } catch (HttpException $e) {
            $status = $e->getStatusCode();
            $code = match ($status) {
                409 => 'CONFLICT',
                403 => 'FORBIDDEN',
                default => 'INVALID_ACTIVITY_STATUS',
            };

            return ApiResponse::error($e->getMessage(), $status, $code);
        }

        return ApiResponse::success($payload, 'Keputusan review berhasil disimpan.');
    }

    /**
     * GET /api/v1/admin/feeding/settings
     * Ambil seluruh pengaturan feeding_settings (Bagian 8.4, MEOW-21).
     * Permission: spot.manage
     */
    public function getSettings(): JsonResponse
    {
        return ApiResponse::success(
            FeedingSetting::allEditable(),
            'Pengaturan modul Feeding Spot berhasil diambil.'
        );
    }

    /**
     * PUT /api/v1/admin/feeding/settings
     * Perbarui parameter feeding_settings tanpa rilis dan catat di audit_logs (Bagian 8.4, MEOW-21).
     * Permission: spot.manage
     */
    public function updateSettings(Request $request): JsonResponse
    {
        $validated = $this->validateSettingsRequest($request);
        $updated = FeedingSetting::updateMany($validated, $request->user());

        return ApiResponse::success($updated, 'Pengaturan modul Feeding Spot berhasil diperbarui.');
    }

    /**
     * GET /api/v1/admin/feeding/spot-histories
     * Daftar read-only riwayat perubahan lokasi spot dengan filter (MEOW-29, MEOW-30).
     * Permission: spot.manage
     */
    public function spotHistories(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'spot_id' => ['nullable', 'string', 'size:26'],
            'action' => ['nullable', 'string', Rule::in([
                'CREATED',
                'UPDATED',
                'DEACTIVATED',
                'REACTIVATED',
                'MARKED_UNAVAILABLE',
                'QR_REGENERATED',
            ])],
            'actor_id' => ['nullable', 'string', 'size:26'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 20);
        $paginator = $this->spotService
            ->getSpotHistoryQuery($validated)
            ->paginate($perPage);

        $paginator->getCollection()->transform(
            fn (FeedingSpotHistory $history) => $this->spotService->formatSpotHistoryItem($history)
        );

        return ApiResponse::paginated($paginator, 'Riwayat perubahan lokasi spot berhasil diambil.');
    }

    /**
     * GET /api/v1/admin/feeding/review-histories
     * Daftar read-only riwayat keputusan review manual tanpa PII pengguna (MEOW-30).
     * Permission: feeding.review
     */
    public function reviewHistories(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'decision' => ['nullable', 'string', Rule::in(['VERIFIED', 'REJECTED'])],
            'spot_id' => ['nullable', 'string', 'size:26'],
            'reviewer_id' => ['nullable', 'string', 'size:26'],
            'volunteer_search' => ['nullable', 'string', 'max:100'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 20);
        $paginator = $this->reviewService
            ->getReviewHistoryQuery($validated)
            ->paginate($perPage);

        $paginator->getCollection()->transform(
            fn (FeedingReview $review) => $this->reviewService->formatReviewHistoryItem($review)
        );

        return ApiResponse::paginated($paginator, 'Riwayat keputusan review berhasil diambil.');
    }

    /**
     * Validasi parameter feeding_settings (digunakan bersama API & Panel Admin Web).
     *
     * @return array<string, mixed>
     */
    private function validateSettingsRequest(Request $request): array
    {
        $rules = [];
        foreach (FeedingSetting::EDITABLE_SPECS as $key => $spec) {
            $rules[$key] = [
                'sometimes',
                'required',
                $spec['type'] === 'integer' ? 'integer' : 'numeric',
                "min:{$spec['min']}",
                "max:{$spec['max']}",
            ];
        }

        $validated = $request->validate($rules);

        $effectiveMin = array_key_exists('min_points', $validated)
            ? (int) $validated['min_points']
            : (int) FeedingSetting::getFloat('min_points', 5.0);
        $effectiveMax = array_key_exists('max_points', $validated)
            ? (int) $validated['max_points']
            : (int) FeedingSetting::getFloat('max_points', 20.0);

        if ($effectiveMin > $effectiveMax) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'min_points' => ['Poin minimum tidak boleh lebih besar daripada poin maksimum.'],
            ]);
        }

        $effectiveIntent = array_key_exists('intent_window_minutes', $validated)
            ? (int) $validated['intent_window_minutes']
            : (int) FeedingSetting::getFloat('intent_window_minutes', 15.0);
        $effectiveFinalize = array_key_exists('finalize_window_minutes', $validated)
            ? (int) $validated['finalize_window_minutes']
            : (int) FeedingSetting::getFloat('finalize_window_minutes', 60.0);

        if ($effectiveIntent > $effectiveFinalize) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'intent_window_minutes' => ['Batas waktu intent tidak boleh melebihi batas waktu finalisasi.'],
            ]);
        }

        return $validated;
    }

    /**
     * GET /api/v1/admin/feeding/spots/{id}/cats
     * Ambil daftar kucing yang terasosiasi dengan spot pakan (MEOW-23).
     */
    public function getSpotCats(string $id): JsonResponse
    {
        $spot = FeedingSpot::where('id', $id)->orWhere('code', $id)->first();
        if (!$spot) {
            return ApiResponse::error('Titik feeding spot tidak ditemukan.', 404, 'SPOT_NOT_FOUND');
        }

        $cats = $spot->cats()->select(['cats.id', 'cats.unique_code', 'cats.name', 'cats.presence_status', 'cats.health_status'])->get();

        return ApiResponse::success([
            'spot_id' => $spot->id,
            'spot_code' => $spot->code,
            'cats' => $cats,
        ], 'Daftar kucing terkait spot berhasil diambil.');
    }

    /**
     * POST /api/v1/admin/feeding/spots/{id}/cats
     * Asosiasikan kucing dengan spot pakan (MEOW-23).
     */
    public function attachCats(Request $request, string $id): JsonResponse
    {
        $spot = FeedingSpot::where('id', $id)->orWhere('code', $id)->first();
        if (!$spot) {
            return ApiResponse::error('Titik feeding spot tidak ditemukan.', 404, 'SPOT_NOT_FOUND');
        }

        $validated = $request->validate([
            'cat_ids' => ['required', 'array', 'min:1'],
            'cat_ids.*' => ['required', 'string', 'size:26', Rule::exists('cats', 'id')->whereNull('deleted_at')],
        ]);

        $spot->cats()->syncWithoutDetaching($validated['cat_ids']);

        return ApiResponse::success([
            'spot_id' => $spot->id,
            'attached_count' => count($validated['cat_ids']),
        ], 'Kucing berhasil diasosiasikan dengan spot pakan.');
    }

    /**
     * DELETE /api/v1/admin/feeding/spots/{id}/cats/{catId}
     * Hapus asosiasi kucing dari spot pakan (MEOW-23).
     */
    public function detachCat(string $id, string $catId): JsonResponse
    {
        $spot = FeedingSpot::where('id', $id)->orWhere('code', $id)->first();
        if (!$spot) {
            return ApiResponse::error('Titik feeding spot tidak ditemukan.', 404, 'SPOT_NOT_FOUND');
        }

        $spot->cats()->detach($catId);

        return ApiResponse::success(null, 'Asosiasi kucing dengan spot pakan berhasil dihapus.');
    }

    /**
     * GET /api/v1/admin/feeding/spots/{id}/qr-sheet
     * Tampilkan lembar cetak QR resmi untuk satu spot pakan (MEOW-21, MEOW-28).
     */
    public function printQrSheet(string $id)
    {
        $spot = FeedingSpot::where('id', $id)->orWhere('code', $id)->first();
        if (!$spot) {
            return ApiResponse::error('Titik feeding spot tidak ditemukan.', 404, 'SPOT_NOT_FOUND');
        }

        $payload = $this->qrService->formatSpotPayload($spot->qr_token);
        $campusLoc = FeedingSpotManagementService::resolveCampusLocation(
            (float) $spot->latitude,
            (float) $spot->longitude,
            $spot->code,
            $spot->name
        );

        $spotItem = [
            'spot' => $spot,
            'payload' => $payload,
            'qr_svg' => $this->qrService->renderSvg($payload, 240, 4),
            'location_name' => $campusLoc['name'],
            'location_number' => $campusLoc['number'],
        ];

        return view('feeding-spot::filament.qr-sheet', [
            'spot' => $spot,
            'spotItems' => [$spotItem],
            'qrSvg' => $spotItem['qr_svg'],
            'qrPayload' => $payload,
            'locationName' => $campusLoc['name'],
            'isMulti' => false,
        ]);
    }

    /**
     * GET /api/v1/admin/feeding/spots/qr-sheet
     * Tampilkan lembar cetak QR resmi untuk beberapa/seluruh spot pakan aktif (MEOW-7, MEOW-21).
     */
    public function printAllQrSheets(Request $request)
    {
        $query = FeedingSpot::query()->orderBy('code');

        if ($request->filled('ids')) {
            $ids = array_filter(array_map('trim', explode(',', (string) $request->query('ids'))));
            if (!empty($ids)) {
                $query->where(function ($q) use ($ids) {
                    $q->whereIn('id', $ids)->orWhereIn('code', $ids);
                });
            }
        } else {
            $query->where('status', '!=', 'INACTIVE');
        }

        $spots = $query->get();
        if ($spots->isEmpty()) {
            $spots = FeedingSpot::query()->orderBy('code')->get();
        }

        $spotItems = $spots->map(function (FeedingSpot $s) {
            $payload = $this->qrService->formatSpotPayload($s->qr_token);
            $campusLoc = FeedingSpotManagementService::resolveCampusLocation(
                (float) $s->latitude,
                (float) $s->longitude,
                $s->code,
                $s->name
            );

            return [
                'spot' => $s,
                'payload' => $payload,
                'qr_svg' => $this->qrService->renderSvg($payload, 220, 4),
                'location_name' => $campusLoc['name'],
                'location_number' => $campusLoc['number'],
            ];
        })->values()->all();

        $firstSpot = $spots->first();

        return view('feeding-spot::filament.qr-sheet', [
            'spot' => $firstSpot,
            'spotItems' => $spotItems,
            'qrSvg' => $spotItems[0]['qr_svg'] ?? '',
            'qrPayload' => $spotItems[0]['payload'] ?? '',
            'locationName' => $spotItems[0]['location_name'] ?? 'Area Kampus Telkom University',
            'isMulti' => count($spotItems) > 1,
        ]);
    }

    /**
     * GET /api/v1/admin/feeding/spots/{id}/qr-download?format=png|svg
     * GET /admin/feeding/spots/{id}/qr-download?format=png|svg
     * Unduh berkas gambar QR Code spot dalam format PNG atau SVG siap cetak (MEOW-21, MEOW-28).
     */
    public function downloadSpotQr(Request $request, string $id)
    {
        $spot = FeedingSpot::where('id', $id)->orWhere('code', $id)->first();
        if (!$spot) {
            return ApiResponse::error('Titik feeding spot tidak ditemukan.', 404, 'SPOT_NOT_FOUND');
        }

        $payload = $this->qrService->formatSpotPayload($spot->qr_token);
        $format = strtolower((string) $request->query('format', 'png'));
        $safeCode = preg_replace('/[^A-Za-z0-9\-_]/', '_', $spot->code);

        if ($format === 'pdf') {
            $campusLoc = FeedingSpotManagementService::resolveCampusLocation(
                (float) $spot->latitude,
                (float) $spot->longitude,
                $spot->code,
                $spot->name
            );
            $logoPath = app_path('Modules/FeedingSpot/resources/assets/meowtopia-logo.jpg');
            $pdf = $this->qrService->renderSpotPdf(
                $payload,
                $spot->name,
                $spot->code,
                $campusLoc['name'] ?? 'Area Kampus Telkom University',
                $logoPath
            );

            return response($pdf, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => "attachment; filename=\"QR-{$safeCode}.pdf\"",
            ]);
        }

        if ($format === 'svg') {
            $svg = $this->qrService->renderSvg($payload, 512, 4);
            return response($svg, 200, [
                'Content-Type' => 'image/svg+xml; charset=utf-8',
                'Content-Disposition' => "attachment; filename=\"QR-{$safeCode}.svg\"",
            ]);
        }

        $png = $this->qrService->renderPng($payload, 12, 4);
        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => "attachment; filename=\"QR-{$safeCode}.png\"",
        ]);
    }

    /**
     * GET /api/v1/admin/feeding/reviews/{id}
     * Halaman inspeksi bukti foto & hasil rule engine untuk reviewer (MEOW-22).
     */
    public function showReviewEvidence(Request $request, string $id)
    {
        $activity = FeedingActivity::with([
            'user:id,name,user_type',
            'spot:id,code,name,latitude,longitude,status',
            'cat:id,unique_code,name',
            'evidence',
            'ruleResults',
            'latestReview.reviewer:id,name',
            'reviews.reviewer:id,name',
        ])
            ->where('id', $id)
            ->orWhere('feeding_record_ref', $id)
            ->first();

        if (!$activity) {
            return ApiResponse::error('Aktivitas pemberian pakan tidak ditemukan.', 404, 'ACTIVITY_NOT_FOUND');
        }

        if ($request->user() && $activity->user_id === $request->user()->id) {
            return ApiResponse::error(
                'Reviewer tidak diperbolehkan memeriksa pengajuan pemberian pakan miliknya sendiri.',
                403,
                'SELF_REVIEW_FORBIDDEN'
            );
        }

        return view('feeding-spot::filament.review-evidence', [
            'activity' => $activity,
        ]);
    }

    /**
     * GET /api/v1/admin/feeding/evidence/{mediaId}/file
     * Stream foto bukti pakan hanya melalui URL bertanda tangan (berlaku 10 menit) (CORE-05, MEOW-22).
     */
    public function streamEvidenceMedia(Request $request, string $mediaId)
    {
        if (!$request->hasValidSignature()) {
            return ApiResponse::error(
                'Akses ditolak. Foto bukti hanya dapat dibuka melalui URL bertanda tangan yang valid (berlaku 10 menit).',
                403,
                'INVALID_SIGNATURE'
            );
        }

        $media = DB::table('media_files')->where('id', $mediaId)->first();
        if (!$media) {
            return ApiResponse::error('Berkas media bukti pakan tidak ditemukan.', 404, 'MEDIA_NOT_FOUND');
        }

        $disk = Storage::disk($media->disk ?? 'local');
        if (!empty($media->path) && $disk->exists($media->path)) {
            return response($disk->get($media->path), 200, [
                'Content-Type' => $media->mime ?? 'image/jpeg',
                'Cache-Control' => 'private, max-age=600',
            ]);
        }

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="480" height="320" viewBox="0 0 480 320">'
            . '<rect width="480" height="320" fill="#1E293B"/>'
            . '<circle cx="240" cy="145" r="70" fill="#F59E0B" opacity="0.2"/>'
            . '<text x="240" y="135" text-anchor="middle" fill="#F8FAFC" font-family="sans-serif" font-size="18" font-weight="bold">Foto Bukti Pakan (Signed 10m)</text>'
            . '<text x="240" y="165" text-anchor="middle" fill="#94A3B8" font-family="monospace" font-size="12">Media ID: ' . htmlspecialchars((string) $media->id) . '</text>'
            . '<text x="240" y="190" text-anchor="middle" fill="#38BDF8" font-family="monospace" font-size="11">SHA-256: ' . substr((string) ($media->sha256 ?? ''), 0, 24) . '...</text>'
            . '</svg>';

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'private, max-age=600',
        ]);
    }

    /**
     * GET /admin/feeding
     * Halaman web Dashboard Admin (MEOW-21 & MEOW-22) dengan CRUD Lokasi Spot,
     * filter status, pencarian nama, paginasi, audit log, dan antrean review.
     */
    public function adminPreviewPanel(Request $request)
    {
        $actor = $request->user();
        abort_unless($this->canAccessAdminPanel($actor), 403);
        $canManageSpots = $actor->can('spot.manage');
        $canReview = $actor->can('feeding.review');
        $defaultTab = $canManageSpots ? 'spots' : 'reviews';
        $activeTab = $request->query('tab', $defaultTab);
        if (
            ($activeTab === 'spots' && !$canManageSpots)
            || ($activeTab === 'settings' && !$canManageSpots)
            || ($activeTab === 'reviews' && !$canReview)
        ) {
            $activeTab = $defaultTab;
        }

        // MEOW-22: Antrean review diurutkan dari pengajuan paling lama menunggu lebih dulu (FIFO) + filter risiko + paginasi
        $rawReviewRisk = strtolower(trim((string) $request->query('review_risk', '')));
        $reviewRisk = in_array($rawReviewRisk, ['suspicious', 'normal'], true) ? $rawReviewRisk : '';
        $reviewPerPage = max(1, min(50, (int) $request->query('review_per_page', 10)));

        $baseReviewQuery = $canReview
            ? FeedingReviewQueueResource::getEloquentQuery($actor)
            : null;
        $pendingCount = $baseReviewQuery ? (clone $baseReviewQuery)->count() : 0;
        $pendingSuspiciousCount = $baseReviewQuery
            ? $this->reviewService->applySuspiciousFilter(clone $baseReviewQuery, 'suspicious')->count()
            : 0;
        $pendingNormalCount = max(0, $pendingCount - $pendingSuspiciousCount);

        $reviewsPaginator = $baseReviewQuery
            ? $this->reviewService->applyOldestFirstOrder(
                $this->reviewService->applySuspiciousFilter(
                    (clone $baseReviewQuery)->with(['evidence', 'cat:id,unique_code,name', 'ruleResults']),
                    $reviewRisk
                )
            )->paginate($reviewPerPage, ['*'], 'review_page')->appends($request->query())
            : FeedingActivity::query()->whereRaw('1 = 0')->paginate($reviewPerPage, ['*'], 'review_page');

        $spotHistoryFilters = [
            'spot_id' => (string) $request->query('history_spot_id', ''),
            'action' => (string) $request->query('history_action', ''),
            'date_from' => (string) $request->query('history_date_from', ''),
            'date_to' => (string) $request->query('history_date_to', ''),
        ];
        $reviewHistoryFilters = [
            'volunteer_search' => trim((string) $request->query('review_volunteer', '')),
            'decision' => (string) $request->query('review_decision', ''),
            'spot_id' => (string) $request->query('review_spot_id', ''),
            'date_from' => (string) $request->query('review_date_from', ''),
            'date_to' => (string) $request->query('review_date_to', ''),
        ];

        $auditPerPage = max(1, min(50, (int) $request->query('audit_per_page', 10)));
        $reviewHistoryCount = $canReview ? FeedingReview::query()->count() : 0;
        $reviewHistoryPaginator = ($canReview && $activeTab === 'audit')
            ? $this->reviewService->getReviewHistoryQuery($reviewHistoryFilters)
                ->paginate($auditPerPage, ['*'], 'review_history_page')
                ->appends($request->query())
            : FeedingReview::query()->whereRaw('1 = 0')->paginate($auditPerPage, ['*'], 'review_history_page');
        $spotHistoryCount = $canManageSpots ? FeedingSpotHistory::query()->count() : 0;
        $spotHistoryPaginator = ($canManageSpots && $activeTab === 'audit')
            ? $this->spotService->getSpotHistoryQuery($spotHistoryFilters)
                ->paginate($auditPerPage, ['*'], 'spot_history_page')
                ->appends($request->query())
            : FeedingSpotHistory::query()->whereRaw('1 = 0')->paginate($auditPerPage, ['*'], 'spot_history_page');

        $filterSpots = ($canManageSpots || $canReview)
            ? FeedingSpot::query()->select(['id', 'code', 'name'])->orderBy('name')->get()
            : collect();
        $settings = $canManageSpots ? FeedingSetting::allEditable() : [];

        $filters = [
            'status' => $request->query('status', ''),
            'search' => $request->query('search', $request->query('q', '')),
        ];
        $perPage = (int) $request->query('per_page', 10);

        $spotsPaginator = $canManageSpots
            ? FeedingSpotResource::paginateRecords($filters, $perPage)
            : FeedingSpot::query()->whereRaw('1 = 0')->paginate($perPage);
        $spotsPaginator->appends($request->query());

        $statusCounts = $canManageSpots ? FeedingSpot::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all() : [];

        $allSpotsCount = array_sum($statusCounts);
        $existingSpotCodes = $canManageSpots ? FeedingSpot::query()->pluck('code')->all() : [];
        $availableCats = $canManageSpots ? DB::table('cats')
            ->whereNull('deleted_at')
            ->select(['id', 'unique_code', 'name', 'color_pattern', 'primary_photo_media_id', 'presence_status', 'health_status'])
            ->orderBy('name')
            ->get()
            ->map(function ($cat) {
                $cat->photo_url = !empty($cat->primary_photo_media_id)
                    ? url("/api/v1/cats/{$cat->id}/photos/{$cat->primary_photo_media_id}")
                    : null;
                return $cat;
            }) : collect();

        $spotQrPreviewMap = [];
        $pageSpotItems = collect($spotsPaginator->items());
        if ($canManageSpots) {
            foreach ($pageSpotItems as $spotItem) {
                $tokenVal = (string) ($spotItem['qr_token'] ?? '');
                if ($tokenVal === '') {
                    continue;
                }
                $payloadStr = $this->qrService->formatSpotPayload($tokenVal);
                $locInfo = FeedingSpotManagementService::resolveCampusLocation(
                    (float) ($spotItem['latitude'] ?? 0),
                    (float) ($spotItem['longitude'] ?? 0),
                    (string) ($spotItem['code'] ?? ''),
                    (string) ($spotItem['name'] ?? '')
                );
                $spotQrPreviewMap[$spotItem['id']] = [
                    'payload' => $payloadStr,
                    'qr_svg' => $this->qrService->renderSvg($payloadStr, 260, 4),
                    'location_name' => $locInfo['name'] ?? 'Telkom University',
                ];
            }
        }

        $mapSpots = $canManageSpots
            ? FeedingSpot::query()
                ->select(['id', 'code', 'name', 'latitude', 'longitude', 'status'])
                ->orderBy('name')
                ->get()
                ->map(fn (FeedingSpot $s) => [
                    'id' => $s->id,
                    'code' => $s->code,
                    'name' => $s->name,
                    'latitude' => (float) $s->latitude,
                    'longitude' => (float) $s->longitude,
                    'status' => $s->status,
                ])
                ->values()
                ->all()
            : [];

        return view('feeding-spot::filament.admin-panel', [
            'pendingActivities' => collect($reviewsPaginator->items()),
            'reviewsPaginator' => $reviewsPaginator,
            'pendingCount' => $pendingCount,
            'pendingSuspiciousCount' => $pendingSuspiciousCount,
            'pendingNormalCount' => $pendingNormalCount,
            'reviewRisk' => $reviewRisk,
            'reviewHistory' => collect($reviewHistoryPaginator->items()),
            'reviewHistoryPaginator' => $reviewHistoryPaginator,
            'reviewHistoryCount' => $reviewHistoryCount,
            'spots' => $pageSpotItems,
            'mapSpots' => $mapSpots,
            'spotQrPreviewMap' => $spotQrPreviewMap,
            'spotsPaginator' => $spotsPaginator,
            'statusCounts' => $statusCounts,
            'allSpotsCount' => $allSpotsCount,
            'spotHistory' => collect($spotHistoryPaginator->items()),
            'spotHistoryPaginator' => $spotHistoryPaginator,
            'spotHistoryCount' => $spotHistoryCount,
            'spotHistoryFilters' => $spotHistoryFilters,
            'reviewHistoryFilters' => $reviewHistoryFilters,
            'filterSpots' => $filterSpots,
            'territoryNames' => ($canManageSpots && $activeTab === 'audit')
                ? DB::table('territories')->pluck('name', 'id')->all()
                : [],
            'settings' => $settings,
            'existingSpotCodes' => $existingSpotCodes,
            'availableCats' => $availableCats,
            'telkomBoundary' => FeedingSpotManagementService::TELKOM_BOUNDARY,
            'campusLocations' => FeedingSpotManagementService::CAMPUS_LOCATIONS,
            'filters' => $filters,
            'activeTab' => $activeTab,
            'canManageSpots' => $canManageSpots,
            'canReview' => $canReview,
        ]);
    }

    /**
     * GET /api/v1/feeding/assets/logo.jpg
     * Serve logo resmi aplikasi Meowtopia untuk Sidebar & Lembar Cetak QR.
     */
    public function serveLogoAsset()
    {
        $path = __DIR__ . '/../resources/assets/meowtopia-logo.jpg';
        if (!file_exists($path)) {
            abort(404);
        }

        return response(file_get_contents($path), 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    /**
     * POST /admin/feeding/spots
     * Buat spot baru melalui Dashboard Admin Web dengan validasi poligon wilayah Telkom University.
     */
    public function adminPreviewStoreSpot(Request $request)
    {
        $actor = $request->user();

        try {
            $validated = $request->validate([
                'code' => ['nullable', 'string', 'max:64'],
                'name' => ['required', 'string', 'max:255'],
                'description' => ['nullable', 'string', 'max:1000'],
                'latitude' => ['required', 'numeric', 'between:-90,90'],
                'longitude' => ['required', 'numeric', 'between:-180,180'],
                'status' => ['nullable', 'string', Rule::in(FeedingSpotManagementService::ALLOWED_STATUSES)],
                'status_reason' => [
                    'nullable',
                    'string',
                    'max:500',
                    Rule::requiredIf(fn () => strtoupper((string) $request->input('status', 'ACTIVE')) === 'TEMPORARILY_UNAVAILABLE'),
                ],
                'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $msg = collect($e->errors())->flatten()->implode(' ');
            return redirect('/admin/feeding?tab=spots&error=' . urlencode($msg));
        }

        if ($request->hasFile('photo')) {
            $validated['photo'] = $request->file('photo');
        }

        if (!FeedingSpotManagementService::isPointInsideTelkomCampus((float) $validated['latitude'], (float) $validated['longitude'])) {
            return redirect('/admin/feeding?tab=spots&error=' . urlencode('Titik lokasi ditolak: Koordinat berada di luar batas wilayah Kampus Telkom University.'));
        }

        // Jika kode tidak diisi atau sudah terpakai, hasilkan otomatis di backend (MEOW-29)
        $submittedCode = isset($validated['code']) ? strtoupper(trim((string) $validated['code'])) : '';
        if ($submittedCode === '' || FeedingSpot::query()->where('code', $submittedCode)->exists()) {
            $validated['auto_code'] = true;
            unset($validated['code']);
        } else {
            $validated['code'] = $submittedCode;
        }

        if ($request->filled('territory_code')) {
            $territoryId = DB::table('territories')
                ->where('code', strtoupper((string) $request->input('territory_code')))
                ->value('id');
            if ($territoryId) {
                $validated['territory_id'] = $territoryId;
            }
        }

        $spot = FeedingSpotResource::createRecord($validated, $actor);

        $rawCatIds = $request->input('cat_ids');
        if (is_array($rawCatIds)) {
            $cleanIds = array_values(array_unique(array_filter(array_map('trim', $rawCatIds))));
            if (!empty($cleanIds)) {
                $validIds = DB::table('cats')->whereNull('deleted_at')->whereIn('id', $cleanIds)->pluck('id')->all();
                $spot->cats()->sync($validIds);
            }
        } elseif ($request->filled('cat_id')) {
            $catId = trim((string) $request->input('cat_id'));
            if (DB::table('cats')->whereNull('deleted_at')->where('id', $catId)->exists()) {
                $spot->cats()->sync([$catId]);
            }
        }

        return redirect('/admin/feeding?tab=spots&notice=' . urlencode("Spot {$spot->code} ({$spot->name}) berhasil ditambahkan."));
    }

    /**
     * POST /admin/feeding/spots/{id}/update
     * Perbarui spot atau nonaktifkan ke INACTIVE melalui Dashboard Admin Web.
     */
    public function adminPreviewUpdateSpot(Request $request, string $id)
    {
        $spot = FeedingSpot::where('id', $id)->orWhere('code', $id)->firstOrFail();
        $actor = $request->user();

        try {
            $validated = $request->validate([
                'code' => ['sometimes', 'required', 'string', 'max:64', Rule::unique('feeding_spots', 'code')->ignore($spot->id)],
                'name' => ['sometimes', 'required', 'string', 'max:255'],
                'description' => ['nullable', 'string', 'max:1000'],
                'latitude' => ['sometimes', 'required', 'numeric', 'between:-90,90'],
                'longitude' => ['sometimes', 'required', 'numeric', 'between:-180,180'],
                'status' => ['sometimes', 'required', 'string', Rule::in(FeedingSpotManagementService::ALLOWED_STATUSES)],
                'status_reason' => [
                    'nullable',
                    'string',
                    'max:500',
                    Rule::requiredIf(function () use ($request, $spot) {
                        $targetStatus = strtoupper((string) ($request->input('status') ?? $spot->status));
                        return $targetStatus === 'TEMPORARILY_UNAVAILABLE';
                    }),
                ],
                'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
                'remove_photo' => ['nullable', 'boolean'],
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $msg = collect($e->errors())->flatten()->implode(' ');
            return redirect('/admin/feeding?tab=spots&error=' . urlencode($msg));
        }

        if ($request->hasFile('photo')) {
            $validated['photo'] = $request->file('photo');
        }
        if ($request->boolean('remove_photo')) {
            $validated['remove_photo'] = true;
        }

        if (array_key_exists('latitude', $validated) || array_key_exists('longitude', $validated)) {
            $targetLat = array_key_exists('latitude', $validated) ? (float) $validated['latitude'] : (float) $spot->latitude;
            $targetLng = array_key_exists('longitude', $validated) ? (float) $validated['longitude'] : (float) $spot->longitude;
            if (!FeedingSpotManagementService::isPointInsideTelkomCampus($targetLat, $targetLng)) {
                return redirect('/admin/feeding?tab=spots&error=' . urlencode('Titik lokasi ditolak: Koordinat berada di luar batas wilayah Kampus Telkom University.'));
            }
        }

        if ($request->filled('territory_code')) {
            $territoryId = DB::table('territories')
                ->where('code', strtoupper((string) $request->input('territory_code')))
                ->value('id');
            if ($territoryId) {
                $validated['territory_id'] = $territoryId;
            }
        }

        $updated = FeedingSpotResource::updateRecord($spot, $validated, $actor);

        if ($request->has('cat_ids') || $request->boolean('cats_submitted')) {
            $rawCatIds = $request->input('cat_ids', []);
            $cleanIds = is_array($rawCatIds)
                ? array_values(array_unique(array_filter(array_map('trim', $rawCatIds))))
                : [];
            $validIds = !empty($cleanIds)
                ? DB::table('cats')->whereNull('deleted_at')->whereIn('id', $cleanIds)->pluck('id')->all()
                : [];
            $updated->cats()->sync($validIds);
        } elseif ($request->has('cat_id')) {
            $catId = trim((string) $request->input('cat_id', ''));
            if ($catId === '') {
                $updated->cats()->detach();
            } elseif (DB::table('cats')->whereNull('deleted_at')->where('id', $catId)->exists()) {
                $updated->cats()->sync([$catId]);
            }
        }

        return redirect('/admin/feeding?tab=spots&notice=' . urlencode("Spot {$updated->code} berhasil diperbarui."));
    }

    /**
     * POST /admin/feeding/spots/{id}/cats
     * Kelola asosiasi multi-kucing pada spot pakan (tambah 1 kucing atau sinkronisasi daftar cat_ids[]) (MEOW-23).
     */
    public function adminPreviewAttachCat(Request $request, string $id)
    {
        $spot = FeedingSpot::where('id', $id)->orWhere('code', $id)->firstOrFail();

        if ($request->filled('add_cat_id')) {
            $addCatId = trim((string) $request->input('add_cat_id'));
            if (!DB::table('cats')->whereNull('deleted_at')->where('id', $addCatId)->exists()) {
                if ($request->expectsJson()) {
                    return ApiResponse::error('Pilih data kucing kampus yang valid.', 422, 'INVALID_CAT');
                }
                return redirect('/admin/feeding?tab=spots&error=' . urlencode('Pilih data kucing kampus yang valid.'));
            }
            $spot->cats()->syncWithoutDetaching([$addCatId]);
        } elseif ($request->has('cat_ids') || $request->boolean('cats_submitted')) {
            $rawCatIds = $request->input('cat_ids', []);
            $cleanIds = is_array($rawCatIds)
                ? array_values(array_unique(array_filter(array_map('trim', $rawCatIds))))
                : [];
            $validIds = !empty($cleanIds)
                ? DB::table('cats')->whereNull('deleted_at')->whereIn('id', $cleanIds)->pluck('id')->all()
                : [];
            $spot->cats()->sync($validIds);
        } else {
            $catId = trim((string) $request->input('cat_id', ''));
            if ($catId === '') {
                $spot->cats()->detach();
            } elseif (!DB::table('cats')->whereNull('deleted_at')->where('id', $catId)->exists()) {
                if ($request->expectsJson()) {
                    return ApiResponse::error('Pilih data kucing kampus yang valid.', 422, 'INVALID_CAT');
                }
                return redirect('/admin/feeding?tab=spots&error=' . urlencode('Pilih data kucing kampus yang valid.'));
            } else {
                $spot->cats()->syncWithoutDetaching([$catId]);
            }
        }

        $cats = $spot->cats()->select(['cats.id', 'cats.unique_code', 'cats.name'])->orderBy('cats.name')->get()->map(fn ($c) => [
            'id' => $c->id,
            'unique_code' => $c->unique_code,
            'name' => $c->name,
        ])->values()->all();

        if ($request->expectsJson()) {
            return ApiResponse::success([
                'spot_id' => $spot->id,
                'cats' => $cats,
                'cats_count' => count($cats),
            ], 'Daftar kucing pada spot berhasil diperbarui.');
        }

        return redirect('/admin/feeding?tab=spots&notice=' . urlencode("Daftar kucing pada spot {$spot->code} berhasil diperbarui."));
    }

    /**
     * POST /admin/feeding/spots/{id}/cats/{catId}/detach
     * Lepas asosiasi satu kucing dari spot pakan melalui Dashboard Admin Web (MEOW-23).
     */
    public function adminPreviewDetachCat(Request $request, string $id, string $catId)
    {
        $spot = FeedingSpot::where('id', $id)->orWhere('code', $id)->firstOrFail();
        $spot->cats()->detach($catId);

        if ($request->expectsJson()) {
            $cats = $spot->cats()->select(['cats.id', 'cats.unique_code', 'cats.name'])->orderBy('cats.name')->get()->map(fn ($c) => [
                'id' => $c->id,
                'unique_code' => $c->unique_code,
                'name' => $c->name,
            ])->values()->all();

            return ApiResponse::success([
                'spot_id' => $spot->id,
                'cats' => $cats,
                'cats_count' => count($cats),
            ], 'Kucing berhasil dilepas dari spot.');
        }

        return redirect('/admin/feeding?tab=spots&notice=' . urlencode("Asosiasi kucing pada spot {$spot->code} berhasil dilepas."));
    }

    /**
     * GET /admin/feeding/reviews/{id}
     * Halaman web inspeksi bukti foto dari Panel Admin browser.
     */
    public function adminPreviewReview(Request $request, string $id)
    {
        $activity = FeedingActivity::with([
            'user:id,name,user_type',
            'spot:id,code,name,latitude,longitude,status',
            'cat:id,unique_code,name',
            'evidence',
            'ruleResults',
            'latestReview.reviewer:id,name',
            'reviews.reviewer:id,name',
        ])
            ->where('id', $id)
            ->orWhere('feeding_record_ref', $id)
            ->firstOrFail();

        abort_unless($request->user()->can('feeding.review'), 403);
        if ($activity->status === 'UNDER_REVIEW' && $activity->user_id === $request->user()->id) {
            abort(403, 'Reviewer tidak diperbolehkan memeriksa pengajuan miliknya sendiri.');
        }

        $isReadOnly = $activity->status !== 'UNDER_REVIEW' || $request->query('from') === 'audit';
        $backUrl = $request->query('from') === 'audit'
            ? '/admin/feeding?tab=audit'
            : '/admin/feeding?tab=reviews';

        $maxPoints = max(0, (int) FeedingSetting::getFloat('reward_max_points', FeedingSetting::getFloat('max_points', 20.0)));
        $dailyCap = max(1, (int) FeedingSetting::getFloat('daily_reward_cap', FeedingSetting::getFloat('daily_reward_cap_count', 3.0)));
        $rewardPreview = app(\App\Modules\FeedingSpot\Services\FeedingRewardService::class)->calculateRewardSnapshot($activity, now());
        $isRewardCapped = (bool) ($rewardPreview['reward_capped'] ?? false);
        $suggestedPoints = $isRewardCapped ? 0 : (int) ($rewardPreview['dynamic_points'] ?? 0);

        return view('feeding-spot::filament.review-evidence', [
            'activity' => $activity,
            'isReadOnly' => $isReadOnly,
            'backUrl' => $backUrl,
            'reviewActionUrl' => "/admin/feeding/activities/{$activity->id}/review",
            'suggestedPoints' => $suggestedPoints,
            'maxPoints' => $maxPoints,
            'dailyCap' => $dailyCap,
            'isRewardCapped' => $isRewardCapped,
        ]);
    }

    /**
     * POST /admin/feeding/settings
     * Simpan pembaruan feeding_settings dari Panel Admin browser (MEOW-21).
     */
    public function adminPreviewUpdateSettings(Request $request)
    {
        try {
            $validated = $this->validateSettingsRequest($request);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $msg = collect($e->errors())->flatten()->implode(' ');
            return redirect('/admin/feeding?tab=settings&error=' . urlencode($msg));
        }

        FeedingSetting::updateMany($validated, $request->user());

        return redirect('/admin/feeding?tab=settings&notice=' . urlencode('Pengaturan feeding_settings berhasil disimpan dan langsung berlaku.'));
    }

    /**
     * POST /admin/feeding/activities/{id}/review
     * Submit keputusan VERIFIED / REJECTED dari Panel Admin browser.
     */
    public function adminPreviewSubmitReview(Request $request, string $id)
    {
        if (empty(config('permission.column_names.role_pivot_key'))) {
            config([
                'permission.column_names.role_pivot_key' => 'role_id',
                'permission.column_names.permission_pivot_key' => 'permission_id',
            ]);
        }

        $activity = FeedingActivity::with(['user', 'spot'])->findOrFail($id);
        $reviewer = $request->user();
        abort_unless($reviewer->can('feeding.review'), 403);

        $decision = strtoupper(trim((string) $request->input('decision', 'VERIFIED')));
        $reason = trim((string) ($request->input('reason') ?? $request->input('notes') ?? ''));

        if ($reason === '') {
            return redirect("/admin/feeding/reviews/{$activity->id}?error=" . urlencode('Alasan keputusan review wajib diisi sebelum menyetujui atau menolak pengajuan.'));
        }

        $manualPoints = null;
        if ($decision === 'VERIFIED' && $request->has('points') && trim((string) $request->input('points')) !== '') {
            $rawPoints = trim((string) $request->input('points'));
            if (!preg_match('/^\d+$/', $rawPoints)) {
                return redirect("/admin/feeding/reviews/{$activity->id}?error=" . urlencode('Poin harus berupa bilangan bulat non-negatif.'));
            }
            $manualPoints = (int) $rawPoints;
        }

        try {
            $result = FeedingReviewQueueResource::submitDecision(
                $activity,
                $reviewer,
                $decision,
                $reason,
                $manualPoints
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            $msg = collect($e->errors())->flatten()->implode(' ');
            return redirect("/admin/feeding/reviews/{$activity->id}?error=" . urlencode($msg));
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return redirect("/admin/feeding/reviews/{$activity->id}?error=" . urlencode($e->getMessage()));
        }

        if ($decision === 'REJECTED') {
            $notice = "Pengajuan {$activity->feeding_record_ref} berhasil DITOLAK (REJECTED), dikeluarkan dari Antrean Review aktif, dan tercatat di Riwayat Audit.";
        } else {
            $pts = (int) ($result['points_awarded'] ?? 0);
            $notice = "Pengajuan {$activity->feeding_record_ref} berhasil DISETUJUI (VERIFIED, +{$pts} poin), dikeluarkan dari Antrean Review aktif, dan tercatat di Riwayat Audit.";
        }

        return redirect('/admin/feeding?tab=reviews&notice=' . urlencode($notice));
    }

    /**
     * GET /admin/feeding/spots/{id}/qr-sheet
     * Lembar cetak QR dari Panel Admin browser.
     */
    public function adminPreviewQrSheet(string $id)
    {
        return $this->printQrSheet($id);
    }

    /**
     * GET /admin/feeding/qr-sheet
     * Lembar cetak seluruh QR spot aktif dari Panel Admin browser.
     */
    public function adminPreviewAllQrSheets(Request $request)
    {
        return $this->printAllQrSheets($request);
    }
}
