<?php

namespace App\Modules\CatAdoption\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cat\Models\Cat;
use App\Modules\CatAdoption\Models\Adoption;
use App\Modules\CatAdoption\Models\AdoptionPickupLock;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;

class AdoptionController extends Controller
{
    /**
     * Kolom yang boleh tampil di katalog publik (CAT-09, NFR-04). Tidak ada koordinat,
     * unique_code, token QR, traits, territory, atau waktu perjumpaan.
     */
    public const CATALOG_COLUMNS = [
        'id', 'name', 'gender', 'color_pattern', 'age_group',
        'is_sterilized', 'description', 'primary_photo_media_id', 'adoption_status',
    ];

    /**
     * EN-12: katalog kucing READY di kampus, tanpa adopsi terbuka dan tanpa lock HELD (FIX-05).
     * unique_code tidak dikirim agar pengambilan tetap lewat pindai QR kalung (ADP-06).
     */
    public function cats(Request $request)
    {
        $validator = Validator::make($request->query(), ['per_page' => ['nullable', 'integer', 'min:1', 'max:50']]);
        if ($validator->fails()) {
            return ApiResponse::error('Parameter tidak valid.', 422, 'VALIDATION_ERROR', $validator->errors());
        }

        $cats = Cat::query()
            ->where('adoption_status', 'READY')
            ->where('presence_status', 'ON_CAMPUS')
            ->whereNotIn('id', Adoption::open()->select('cat_id'))
            ->whereNotIn('id', AdoptionPickupLock::active()->select('cat_id'))
            ->orderBy('name')
            ->select(self::CATALOG_COLUMNS)
            ->paginate($request->integer('per_page', 20));

        return ApiResponse::paginated($cats, 'Kucing siap diadopsi.');
    }

    /**
<<<<<<< HEAD
     * Kucing Saya: hanya adopsi dari pengambilan yang berhasil, bukan aplikasi APPROVED (FIX-06).
     * Include follow-up schedule dan return status.
=======
     * Kucing Saya (ADP-08): adopsi dari pengambilan yang berhasil, bukan aplikasi APPROVED (FIX-06).
     * Adopsi yang sedang proses pengembalian tetap tampil sampai admin memverifikasi (ADP-12),
     * agar adopter bisa melihat keputusan dan mengirim bukti. latest_return membawa pengajuan terakhir.
>>>>>>> d8fb4c8fe059c09f5b6fe2570b58e227accc11a4
     */
    public function mine(Request $request)
    {
        $adoptions = Adoption::open()
            ->where('adopter_id', $request->user()->id)
<<<<<<< HEAD
            ->with([
                'cat:id,name,primary_photo_media_id',
                'followups' => fn ($q) => $q->orderBy('period_no'),
                'returns' => fn ($q) => $q->latest(),
            ])
=======
            ->with(['cat:id,name,primary_photo_media_id', 'followups', 'latestReturn'])
            ->orderBy('picked_up_at')
>>>>>>> d8fb4c8fe059c09f5b6fe2570b58e227accc11a4
            ->get()
            ->map(fn (Adoption $adoption) => [
                'id' => $adoption->id,
                'cat_id' => $adoption->cat_id,
                'status' => $adoption->status,
                'picked_up_at' => $adoption->picked_up_at?->toIso8601String(),
                'trial_ends_at' => $adoption->trial_ends_at?->toIso8601String(),
                'cat' => $adoption->cat?->only(['id', 'name', 'primary_photo_media_id']),
<<<<<<< HEAD
                'followups' => $adoption->followups->map(fn ($f) => [
                    'id' => $f->id,
                    'period_no' => $f->period_no,
                    'due_at' => $f->due_at->toIso8601String(),
                    'status' => $f->status,
                    'submitted_at' => $f->submitted_at?->toIso8601String(),
                ]),
                'return' => $adoption->returns->first() ? [
                    'id' => $adoption->returns->first()->id,
                    'type' => $adoption->returns->first()->type,
                    'status' => $adoption->returns->first()->status,
                    'created_at' => $adoption->returns->first()->created_at->toIso8601String(),
                ] : null,
=======
                'followup_schedule' => $adoption->followups->map->toSchedule(),
                'latest_return' => $adoption->latestReturn?->toAdopterSummary(),
>>>>>>> d8fb4c8fe059c09f5b6fe2570b58e227accc11a4
            ]);

        // shortcut: belum ada config/adoption.php (milik Core), sama dengan ReturnController::ensureEnabled.
        // ADP-12: masa tunggu 30 hari setelah pengembalian diverifikasi.
        $cooldownUntil = Adoption::where('adopter_id', $request->user()->id)
            ->where('rehome_cooldown_until', '>', now())
            ->max('rehome_cooldown_until');

        return ApiResponse::success($adoptions, 'Kucing Saya.', 200, [
            'return_enabled' => (bool) config('adoption.return_enabled', false),
            'rehome_cooldown_until' => $cooldownUntil ? Carbon::parse($cooldownUntil)->toIso8601String() : null,
        ]);
    }
}
