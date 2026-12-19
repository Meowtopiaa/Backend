<?php

namespace App\Modules\CatAdoption\Controllers;

use App\Http\Controllers\Controller;
<<<<<<< HEAD
use App\Modules\CatAdoption\Models\Adoption;
use App\Modules\CatAdoption\Models\AdoptionReturn;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * ADP-11, ADP-12: Pengembalian kucing. REGULAR setelah 3 bulan, EMERGENCY sebelum.
 */
class ReturnController extends Controller
{
    public function request(Request $request, string $adoptionId)
    {
        $validator = validator($request->all(), [
            'reason' => ['required', 'string', 'min:20', 'max:2000'],
        ]);
        if ($validator->fails()) {
            return ApiResponse::error('Data tidak valid.', 422, 'VALIDATION_ERROR', $validator->errors());
        }

        $adoption = Adoption::where('id', $adoptionId)
            ->where('adopter_id', $request->user()->id)
            ->where('status', Adoption::STATUS_ACTIVE)
            ->firstOrFail();

        $existingReturn = AdoptionReturn::where('adoption_id', $adoption->id)
            ->whereIn('status', [AdoptionReturn::STATUS_PENDING, AdoptionReturn::STATUS_APPROVED])
            ->exists();

        if ($existingReturn) {
            return ApiResponse::error('Sudah ada pengajuan pengembalian yang menunggu keputusan.', 409, 'ALREADY_REQUESTED');
        }

        $threeMonthsPassed = now()->isAfter($adoption->trial_ends_at);
        $type = $threeMonthsPassed ? AdoptionReturn::TYPE_REGULAR : AdoptionReturn::TYPE_EMERGENCY;

        $return = DB::transaction(function () use ($adoption, $type, $request) {
            $return = AdoptionReturn::create([
                'adoption_id' => $adoption->id,
                'type' => $type,
                'reason' => $request->input('reason'),
                'status' => AdoptionReturn::STATUS_PENDING,
            ]);

            $adoption->update(['status' => Adoption::STATUS_RETURN_REQUESTED]);
=======
use App\Models\User;
use App\Modules\CatAdoption\Models\Adoption;
use App\Modules\CatAdoption\Models\AdoptionReturn;
use App\Modules\Core\Services\ScanResolver;
use App\Support\ApiResponse;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Pengembalian oleh adopter (ADP-11, ADP-12). Pengajuan dan bukti tidak menutup adopsi;
 * hanya verifikasi admin yang menutup. Seluruh alur dimatikan lewat adoption.return_enabled (OQ-08).
 */
class ReturnController extends Controller
{
    public function store(Request $request, string $id)
    {
        $this->ensureEnabled();
        $validator = validator($request->all(), ['reason' => ['required', 'string', 'max:2000']]);
        if ($validator->fails()) {
            return ApiResponse::error('Data yang dikirim tidak valid.', 422, 'VALIDATION_ERROR', $validator->errors());
        }

        $return = DB::transaction(function () use ($request, $id, $validator) {
            $adoption = $this->ownAdoptionOrFail($request->user(), $id);
            if ($adoption->status !== Adoption::STATUS_ACTIVE) {
                $this->fail(409, 'CONFLICT', 'Adopsi ini sudah dalam proses pengembalian atau sudah ditutup.');
            }

            // Sebelum tiga bulan kalender hanya lewat jalur darurat (ADP-11); jenis ditentukan server.
            $regular = $adoption->trial_ends_at !== null && $adoption->trial_ends_at->isPast();
            $adoption->update(['status' => Adoption::STATUS_RETURN_REQUESTED]);

            return $adoption->returns()->create([
                'type' => $regular ? AdoptionReturn::TYPE_REGULAR : AdoptionReturn::TYPE_EMERGENCY,
                'reason' => $validator->validated()['reason'],
            ]);
        });

        return ApiResponse::success($return->fresh()->toSummary(), 'Pengajuan pengembalian terkirim dan menunggu keputusan admin.', 201);
    }

    /** Bukti serah: QR kalung kucing ini, foto kamera, waktu server, dan lokasi bila tersedia. Menunggu verifikasi admin. */
    public function evidence(Request $request, string $id, ScanResolver $resolver)
    {
        $this->ensureEnabled();
        $user = $request->user();
        $validator = validator($request->all(), [
            'cat_code' => ['required', 'string', 'max:255'],
            'proof_media_id' => ['required', 'string', Rule::exists('media_files', 'id')
                ->where('owner_id', $user->id)
                ->where('purpose', 'adoption_evidence')
                ->whereNull('deleted_at')],
            'location' => ['nullable', 'array'],
            'location.lat' => ['required_with:location', 'numeric', 'between:-90,90'],
            'location.lng' => ['required_with:location', 'numeric', 'between:-180,180'],
            'location.accuracy_m' => ['nullable', 'numeric', 'min:0'],
        ], [
            'proof_media_id.exists' => 'Foto bukti pengembalian tidak ditemukan atau bukan milikmu.',
        ]);
        if ($validator->fails()) {
            return ApiResponse::error('Data yang dikirim tidak valid.', 422, 'VALIDATION_ERROR', $validator->errors());
        }
        $data = $validator->validated();

        try {
            $scan = $resolver->resolve($data['cat_code']);
        } catch (HttpException $e) {
            // ScanResolver memakai pesan "KODE: penjelasan".
            [$code, $message] = array_pad(explode(': ', $e->getMessage(), 2), 2, null);

            return ApiResponse::error($message ?? $e->getMessage(), 422, $message ? $code : 'QR_INVALID');
        }

        $return = DB::transaction(function () use ($user, $id, $data, $scan) {
            $adoption = $this->ownAdoptionOrFail($user, $id);
            if ($adoption->status !== Adoption::STATUS_RETURN_APPROVED) {
                $this->fail(409, 'CONFLICT', 'Bukti hanya dapat dikirim setelah pengembalian disetujui admin.');
            }
            if ($scan['type'] !== 'cat' || $scan['id'] !== $adoption->cat_id) {
                $this->fail(422, 'VALIDATION_ERROR', 'QR yang dipindai bukan kalung kucing adopsi ini.');
            }

            $return = $adoption->returns()->where('status', AdoptionReturn::STATUS_APPROVED)->lockForUpdate()->firstOrFail();
            $return->update([
                'proof_media_id' => $data['proof_media_id'],
                // Koordinat presisi privat (aturan 9). shortcut: toleransi 100 m (OQ-09) belum dicek karena titik pengembalian belum disahkan.
                'return_location' => isset($data['location']) ? json_encode($data['location']) : null,
                'evidence_submitted_at' => now(),
            ]);
            $adoption->update(['status' => Adoption::STATUS_RETURN_EVIDENCE_PENDING]);
>>>>>>> d8fb4c8fe059c09f5b6fe2570b58e227accc11a4

            return $return;
        });

<<<<<<< HEAD
        return ApiResponse::created([
            'return_id' => $return->id,
            'type' => $return->type,
            'status' => $return->status,
        ], 'Pengajuan pengembalian berhasil dibuat. Tunggu keputusan admin.');
    }

    public function uploadProof(Request $request, string $adoptionId)
    {
        $validator = validator($request->all(), [
            'proof_media_id' => ['nullable', 'string', 'size:26'],
            'return_location' => ['nullable', 'string', 'max:500'],
        ]);
        if ($validator->fails()) {
            return ApiResponse::error('Data tidak valid.', 422, 'VALIDATION_ERROR', $validator->errors());
        }

        $adoption = Adoption::where('id', $adoptionId)
            ->where('adopter_id', $request->user()->id)
            ->where('status', Adoption::STATUS_RETURN_APPROVED)
            ->firstOrFail();

        $return = AdoptionReturn::where('adoption_id', $adoption->id)
            ->where('status', AdoptionReturn::STATUS_APPROVED)
            ->firstOrFail();

        DB::transaction(function () use ($return, $adoption, $request) {
            $return->update([
                'proof_media_id' => $request->input('proof_media_id'),
                'return_location' => $request->input('return_location'),
                'status' => AdoptionReturn::STATUS_VERIFIED, // shortcut: langsung VERIFIED, admin verify endpoint ubah status adopsi
            ]);

            $adoption->update(['status' => Adoption::STATUS_RETURN_EVIDENCE_PENDING]);
        });

        return ApiResponse::success([
            'return_id' => $return->id,
            'status' => $return->status,
        ], 'Bukti pengembalian berhasil diunggah. Tunggu verifikasi admin.');
=======
        return ApiResponse::success($return->fresh()->toSummary(), 'Bukti pengembalian terkirim dan menunggu verifikasi admin.');
    }

    private function ensureEnabled(): void
    {
        // shortcut: belum ada config/adoption.php (milik Core), jadi default false sampai file itu dibuat.
        if (! config('adoption.return_enabled', false)) {
            $this->fail(409, 'CONFLICT', 'Pengembalian kucing belum dibuka oleh pengelola.');
        }
    }

    private function ownAdoptionOrFail(User $user, string $id): Adoption
    {
        $adoption = Adoption::lockForUpdate()->find($id);
        if ($adoption === null) {
            $this->fail(404, 'NOT_FOUND', 'Adopsi tidak ditemukan.');
        }
        if ($adoption->adopter_id !== $user->id) {
            $this->fail(403, 'FORBIDDEN', 'Kamu tidak memiliki akses ke adopsi ini.');
        }

        return $adoption;
    }

    private function fail(int $status, string $code, string $message): never
    {
        throw new HttpResponseException(ApiResponse::error($message, $status, $code));
>>>>>>> d8fb4c8fe059c09f5b6fe2570b58e227accc11a4
    }
}
