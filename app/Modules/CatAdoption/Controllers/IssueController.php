<?php

namespace App\Modules\CatAdoption\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CatAdoption\Models\Adoption;
use App\Modules\CatAdoption\Models\AdoptionIssue;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

/**
 * ADP-13: Laporan kendala adopter. Foto tidak wajib, tidak menutup adopsi.
 */
class IssueController extends Controller
{
    public const ISSUE_TYPES = ['SICK', 'INJURED', 'MISSING', 'DECEASED', 'QR_DAMAGED', 'UNDER_CARE', 'OTHER'];

    public function store(Request $request, string $adoptionId)
    {
        $validator = validator($request->all(), [
            'type' => ['required', 'string', 'in:' . implode(',', self::ISSUE_TYPES)],
            'description' => ['required', 'string', 'min:10', 'max:2000'],
            'media_id' => ['nullable', 'string', 'size:26'],
        ]);
        if ($validator->fails()) {
            return ApiResponse::error('Data tidak valid.', 422, 'VALIDATION_ERROR', $validator->errors());
        }

        $adoption = Adoption::where('id', $adoptionId)
            ->where('adopter_id', $request->user()->id)
            ->open()
            ->firstOrFail();

        $issue = AdoptionIssue::create([
            'adoption_id' => $adoption->id,
            'type' => $request->input('type'),
            'description' => $request->input('description'),
            'media_id' => $request->input('media_id'),
            'status' => AdoptionIssue::STATUS_OPEN,
        ]);

        return ApiResponse::created([
            'issue_id' => $issue->id,
            'type' => $issue->type,
            'status' => $issue->status,
        ], 'Laporan kendala berhasil dibuat. Admin akan menghubungimu.');
    }
}
