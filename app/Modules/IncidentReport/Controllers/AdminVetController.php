<?php

namespace App\Modules\IncidentReport\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IncidentReport\Models\VetContact;
use App\Modules\IncidentReport\Requests\VetContactRequest;
use App\Modules\IncidentReport\Services\IncidentDirectoryService;
use App\Modules\IncidentReport\Services\IncidentPresenter;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

/**
 * CRUD /admin/vets (EIR-12). Data kontak klinik hanya diisi data mitra yang benar.
 */
class AdminVetController extends Controller
{
    public function __construct(
        private readonly IncidentPresenter $presenter,
        private readonly IncidentDirectoryService $directory,
    ) {}

    public function index()
    {
        return ApiResponse::success(
            VetContact::orderByDesc('is_active')->orderBy('name')->get()
                ->map(fn (VetContact $v) => $this->presenter->vet($v, true))->values()->all(),
            'Daftar kontak dokter hewan.'
        );
    }

    public function show(string $id)
    {
        return ApiResponse::success($this->presenter->vet($this->directory->findVet($id), true), 'Detail kontak dokter hewan.');
    }

    public function store(VetContactRequest $request)
    {
        $vet = $this->directory->createVet($request->user(), $request->validated());

        return ApiResponse::created($this->presenter->vet($vet, true), 'Kontak dokter hewan tersimpan.');
    }

    public function update(VetContactRequest $request, string $id)
    {
        $vet = $this->directory->updateVet($request->user(), $id, $request->validated());

        return ApiResponse::success($this->presenter->vet($vet, true), 'Kontak dokter hewan diperbarui.');
    }

    public function destroy(Request $request, string $id)
    {
        $this->directory->deleteVet($request->user(), $id);

        return ApiResponse::success(['id' => $id], 'Kontak dokter hewan dihapus.');
    }
}
