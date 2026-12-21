<?php

namespace App\Modules\IncidentReport\Services;

use App\Models\User;
use App\Modules\IncidentReport\Exceptions\IncidentDomainException;
use App\Modules\IncidentReport\Models\CaretakerProfile;
use App\Modules\IncidentReport\Models\IncidentAssignment;
use App\Modules\IncidentReport\Models\VetContact;

/**
 * Pengelolaan data relawan (caretaker_profiles) dan kontak dokter hewan (vet_contacts).
 * Dipakai bersama oleh REST API admin dan panel admin web. Setiap perubahan diaudit.
 * Tidak menetapkan role Spatie (wewenang super_admin, PRD 3.1).
 */
class IncidentDirectoryService
{
    public function __construct(private readonly IncidentAuditLogger $audit) {}

    // ---------------------------------------------------------------- relawan

    public function createCaretaker(User $actor, array $data): CaretakerProfile
    {
        if (CaretakerProfile::whereKey($data['user_id'])->exists()) {
            throw IncidentDomainException::validation('Pengguna ini sudah terdaftar sebagai relawan.', [
                'user_id' => ['Pengguna ini sudah terdaftar sebagai relawan.'],
            ]);
        }

        $profile = CaretakerProfile::create($this->caretakerAttributes($data) + [
            'user_id' => $data['user_id'],
            'is_available' => $data['is_available'] ?? true,
        ]);
        $this->audit->log($actor, 'incident.caretaker_created', 'caretaker_profile', $profile->user_id);

        return $profile->fresh();
    }

    public function updateCaretaker(User $actor, string $userId, array $data): CaretakerProfile
    {
        $profile = $this->findCaretaker($userId);
        $profile->fill($this->caretakerAttributes($data))->save();
        $this->audit->log($actor, 'incident.caretaker_updated', 'caretaker_profile', $profile->user_id);

        return $profile->fresh();
    }

    public function deleteCaretaker(User $actor, string $userId): void
    {
        $profile = $this->findCaretaker($userId);

        $hasActive = IncidentAssignment::where('caretaker_id', $userId)
            ->whereIn('status', IncidentAssignment::ACTIVE_STATUSES)
            ->exists();
        if ($hasActive) {
            throw IncidentDomainException::conflict('Relawan masih memiliki tugas aktif. Alihkan tugasnya terlebih dahulu.');
        }

        $profile->delete();
        $this->audit->log($actor, 'incident.caretaker_deleted', 'caretaker_profile', $userId);
    }

    public function findCaretaker(string $userId): CaretakerProfile
    {
        return CaretakerProfile::with('user:id,name,email')->find($userId)
            ?? throw IncidentDomainException::notFound('Relawan tidak ditemukan.');
    }

    // ---------------------------------------------------------------- dokter hewan

    public function createVet(User $actor, array $data): VetContact
    {
        $vet = VetContact::create($this->vetAttributes($data) + ['is_active' => true]);
        $this->audit->log($actor, 'incident.vet_created', 'vet_contact', $vet->id);

        return $vet->fresh();
    }

    public function updateVet(User $actor, string $id, array $data): VetContact
    {
        $vet = $this->findVet($id);
        $vet->fill($this->vetAttributes($data))->save();
        $this->audit->log($actor, 'incident.vet_updated', 'vet_contact', $vet->id);

        return $vet->fresh();
    }

    public function deleteVet(User $actor, string $id): void
    {
        $vet = $this->findVet($id);
        $vet->delete();
        $this->audit->log($actor, 'incident.vet_deleted', 'vet_contact', $id);
    }

    public function findVet(string $id): VetContact
    {
        return VetContact::find($id) ?? throw IncidentDomainException::notFound('Kontak dokter hewan tidak ditemukan.');
    }

    // ---------------------------------------------------------------- internal

    private function caretakerAttributes(array $data): array
    {
        $attributes = array_intersect_key($data, array_flip(['is_available', 'phone', 'territory_ids']));

        if (array_key_exists('last_location', $data)) {
            $attributes['last_location_lat'] = $data['last_location']['lat'] ?? null;
            $attributes['last_location_lng'] = $data['last_location']['lng'] ?? null;
        }

        return $attributes;
    }

    private function vetAttributes(array $data): array
    {
        $attributes = array_intersect_key($data, array_flip(['name', 'address', 'phone', 'whatsapp', 'open_hours', 'is_active']));

        if (array_key_exists('location', $data)) {
            $attributes['latitude'] = $data['location']['lat'] ?? null;
            $attributes['longitude'] = $data['location']['lng'] ?? null;
        }

        return $attributes;
    }
}
