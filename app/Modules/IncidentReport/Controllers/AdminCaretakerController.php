<?php

namespace App\Modules\IncidentReport\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IncidentReport\Models\CaretakerProfile;
use App\Modules\IncidentReport\Requests\CaretakerProfileRequest;
use App\Modules\IncidentReport\Services\IncidentDirectoryService;
use App\Modules\IncidentReport\Services\IncidentPresenter;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

/**
 * CRUD /admin/caretakers: daftar relawan penerima penugasan insiden.
 * Tidak menetapkan role Spatie (itu wewenang super_admin, PRD 3.1).
 */
class AdminCaretakerController extends Controller
{
    public function __construct(
        private readonly IncidentPresenter $presenter,
        private readonly IncidentDirectoryService $directory,
    ) {}

    public function index(Request $request)
    {
        $query = CaretakerProfile::with('user:id,name,email')->orderByDesc('is_available')->orderBy('updated_at', 'desc');
        if ($request->has('available')) {
            $query->where('is_available', $request->boolean('available'));
        }

        return ApiResponse::success(
            $query->get()->map(fn (CaretakerProfile $p) => $this->presenter->caretaker($p))->values()->all(),
            'Daftar relawan insiden.'
        );
    }

    public function show(string $userId)
    {
        return ApiResponse::success($this->presenter->caretaker($this->directory->findCaretaker($userId)), 'Detail relawan insiden.');
    }

    public function store(CaretakerProfileRequest $request)
    {
        $profile = $this->directory->createCaretaker($request->user(), $request->validated());

        return ApiResponse::created($this->presenter->caretaker($profile), 'Relawan insiden terdaftar.');
    }

    public function update(CaretakerProfileRequest $request, string $userId)
    {
        $profile = $this->directory->updateCaretaker($request->user(), $userId, $request->validated());

        return ApiResponse::success($this->presenter->caretaker($profile), 'Data relawan diperbarui.');
    }

    public function destroy(Request $request, string $userId)
    {
        $this->directory->deleteCaretaker($request->user(), $userId);

        return ApiResponse::success(['user_id' => $userId], 'Relawan dihapus dari daftar penugasan. Riwayat penugasan tetap tersimpan.');
    }
}
