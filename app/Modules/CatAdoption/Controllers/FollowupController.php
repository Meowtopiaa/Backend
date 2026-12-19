<?php

namespace App\Modules\CatAdoption\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CatAdoption\Models\Adoption;
use App\Modules\CatAdoption\Models\AdoptionFollowup;
use App\Support\ApiResponse;
<<<<<<< HEAD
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
=======
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Follow-up adopter (ADP-09, ADP-10). Jadwal dibuat saat pickup confirm.
 */
class FollowupController extends Controller
{
    /**
     * Mengisi periode terlama yang belum dikirim dan sudah dibuka (due_at - 14 hari <= sekarang),
     * sehingga keterlambatan tidak melompati periode. Dikirim setelah due_at = LATE.
     */
    public function store(Request $request, string $id)
    {
        $user = $request->user();
        $validator = validator($request->all(), [
            'media_id' => ['required', 'string', Rule::exists('media_files', 'id')
                ->where('owner_id', $user->id)
                ->where('purpose', 'adoption_evidence')
                ->whereNull('deleted_at')],
            'condition' => ['required', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'media_id.exists' => 'Foto follow-up tidak ditemukan atau bukan milikmu.',
        ]);
        if ($validator->fails()) {
            return ApiResponse::error('Data yang dikirim tidak valid.', 422, 'VALIDATION_ERROR', $validator->errors());
        }
        $data = $validator->validated();

        $followup = DB::transaction(function () use ($user, $id, $data) {
            $adoption = Adoption::lockForUpdate()->find($id);
            if ($adoption === null) {
                $this->fail(404, 'NOT_FOUND', 'Adopsi tidak ditemukan.');
            }
            if ($adoption->adopter_id !== $user->id) {
                $this->fail(403, 'FORBIDDEN', 'Kamu tidak memiliki akses ke adopsi ini.');
            }
            if ($adoption->status !== Adoption::STATUS_ACTIVE) {
                $this->fail(409, 'CONFLICT', 'Follow-up hanya untuk adopsi yang masih aktif.');
            }

            $followup = $adoption->followups()
                ->where('status', AdoptionFollowup::STATUS_PENDING)
                ->where('due_at', '<=', now()->addDays(AdoptionFollowup::INTERVAL_DAYS))
                ->orderBy('period_no')
                ->first();
            if ($followup === null) {
                $this->fail(409, 'CONFLICT', 'Belum ada periode follow-up yang dibuka atau semua sudah dikirim.');
            }

            $followup->update([
                'submitted_at' => now(),
                'media_id' => $data['media_id'],
                'condition_note' => $data['condition'],
                'issue_note' => $data['notes'] ?? null,
                'status' => now()->gt($followup->due_at) ? AdoptionFollowup::STATUS_LATE : AdoptionFollowup::STATUS_SUBMITTED,
            ]);

            return $followup;
        });

        return ApiResponse::success($followup->toSchedule(), 'Follow-up terkirim.', 201);
    }

    private function fail(int $status, string $code, string $message): never
    {
        throw new HttpResponseException(ApiResponse::error($message, $status, $code));
>>>>>>> d8fb4c8fe059c09f5b6fe2570b58e227accc11a4
    }
}
