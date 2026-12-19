<?php

namespace App\Modules\CatAdoption\Controllers;

use App\Http\Controllers\Controller;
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

            return $return;
        });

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
    }
}
