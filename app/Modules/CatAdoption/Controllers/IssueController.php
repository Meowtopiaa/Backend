<?php

namespace App\Modules\CatAdoption\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CatAdoption\Models\Adoption;
use App\Modules\CatAdoption\Models\AdoptionIssue;
use App\Support\ApiResponse;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Laporan kendala adopter (ADP-13). Foto opsional; laporan tidak mengubah status adopsi maupun kucing (OQ-12).
 */
class IssueController extends Controller
{
    public function store(Request $request, string $id)
    {
        $user = $request->user();
        $validator = validator($request->all(), [
            'category' => ['required', Rule::in(AdoptionIssue::TYPES)],
            'description' => ['required', 'string', 'max:2000'],
            'media_id' => ['nullable', 'string', Rule::exists('media_files', 'id')
                ->where('owner_id', $user->id)
                ->where('purpose', 'adoption_evidence')
                ->whereNull('deleted_at')],
            // Persetujuan adopter agar admin membuat tiket insiden Optimind; alamat adopter tidak ikut dikirim.
            'request_incident' => ['nullable', 'boolean'],
        ], [
            'media_id.exists' => 'Foto kendala tidak ditemukan atau bukan milikmu.',
        ]);
        if ($validator->fails()) {
            return ApiResponse::error('Data yang dikirim tidak valid.', 422, 'VALIDATION_ERROR', $validator->errors());
        }
        $data = $validator->validated();

        $issue = DB::transaction(function () use ($user, $id, $data) {
            $adoption = Adoption::lockForUpdate()->find($id);
            if ($adoption === null) {
                $this->fail(404, 'NOT_FOUND', 'Adopsi tidak ditemukan.');
            }
            if ($adoption->adopter_id !== $user->id) {
                $this->fail(403, 'FORBIDDEN', 'Kamu tidak memiliki akses ke adopsi ini.');
            }
            if ($adoption->status === Adoption::STATUS_CLOSED_RETURNED) {
                $this->fail(409, 'CONFLICT', 'Adopsi ini sudah ditutup.');
            }

            return $adoption->issues()->create([
                'type' => $data['category'],
                'description' => $data['description'],
                'media_id' => $data['media_id'] ?? null,
                'incident_requested' => (bool) ($data['request_incident'] ?? false),
            ]);
        });

        return ApiResponse::success($issue->fresh()->toSummary(), 'Laporan kendala terkirim dan akan ditinjau admin.', 201);
    }

    private function fail(int $status, string $code, string $message): never
    {
        throw new HttpResponseException(ApiResponse::error($message, $status, $code));
    }
}
