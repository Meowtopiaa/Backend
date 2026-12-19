<?php

namespace App\Modules\CatAdoption\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CatAdoption\Models\Adoption;
use App\Modules\CatAdoption\Models\AdoptionFollowup;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

/**
 * ADP-09, ADP-10: Follow-up berkala tiap 14 hari.
 */
class FollowupController extends Controller
{
    public function submit(Request $request, string $adoptionId)
    {
        $validator = validator($request->all(), [
            'period_no' => ['required', 'integer', 'min:1'],
            'media_id' => ['nullable', 'string', 'size:26'],
            'condition_note' => ['required', 'string', 'min:10', 'max:1000'],
            'issue_note' => ['nullable', 'string', 'max:1000'],
        ]);
        if ($validator->fails()) {
            return ApiResponse::error('Data tidak valid.', 422, 'VALIDATION_ERROR', $validator->errors());
        }

        $adoption = Adoption::where('id', $adoptionId)
            ->where('adopter_id', $request->user()->id)
            ->where('status', Adoption::STATUS_ACTIVE)
            ->firstOrFail();

        $followup = AdoptionFollowup::where('adoption_id', $adoption->id)
            ->where('period_no', $request->input('period_no'))
            ->first();

        if (!$followup) {
            return ApiResponse::error('Periode follow-up tidak ditemukan.', 404, 'NOT_FOUND');
        }

        if ($followup->status === AdoptionFollowup::STATUS_SUBMITTED || $followup->status === AdoptionFollowup::STATUS_REVIEWED) {
            return ApiResponse::error('Follow-up periode ini sudah dikirim.', 409, 'ALREADY_SUBMITTED');
        }

        $isLate = now()->isAfter($followup->due_at);

        $followup->update([
            'submitted_at' => now(),
            'condition_note' => $request->input('condition_note'),
            'issue_note' => $request->input('issue_note'),
            'media_id' => $request->input('media_id'),
            'status' => $isLate ? AdoptionFollowup::STATUS_LATE : AdoptionFollowup::STATUS_SUBMITTED,
        ]);

        return ApiResponse::success([
            'followup_id' => $followup->id,
            'period_no' => $followup->period_no,
            'status' => $followup->status,
            'submitted_at' => $followup->submitted_at->toIso8601String(),
        ], $isLate ? 'Follow-up diterima (terlambat).' : 'Follow-up berhasil dikirim.');
    }
}
