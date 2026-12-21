<?php

namespace App\Modules\IncidentReport\Services;

use App\Modules\IncidentReport\Models\IncidentReport;

/**
 * Ringkasan dan agregasi untuk admin insiden: peta hotspot (EIR-13) dan angka antrean.
 * Dipakai bersama oleh REST API admin dan panel admin web.
 */
class IncidentInsightService
{
    public const HOTSPOT_CELL_DEG = 0.001; // sekitar 110 meter

    /**
     * @return array{cells: array<int, array>, total: int}
     */
    public function hotspots(int $days, array $categories = []): array
    {
        $days = max(1, min(365, $days));
        $cell = self::HOTSPOT_CELL_DEG;

        $rows = IncidentReport::query()
            ->where('created_at', '>=', now()->subDays($days))
            ->whereNotIn('status', [IncidentReport::STATUS_REJECTED, IncidentReport::STATUS_DUPLICATE])
            ->when($categories !== [], fn ($q) => $q->whereIn('category', $categories))
            ->get(['location_lat', 'location_lng', 'category', 'status']);

        $cells = [];
        foreach ($rows as $row) {
            if ($row->location_lat === null || $row->location_lng === null) {
                continue;
            }
            $gy = (int) floor($row->location_lat / $cell);
            $gx = (int) floor($row->location_lng / $cell);
            $key = "{$gy}:{$gx}";
            $cells[$key] ??= [
                'lat' => round(($gy + 0.5) * $cell, 6),
                'lng' => round(($gx + 0.5) * $cell, 6),
                'count' => 0,
                'open_count' => 0,
                'categories' => [],
            ];
            $cells[$key]['count']++;
            if (!in_array($row->status, [IncidentReport::STATUS_RESOLVED, IncidentReport::STATUS_CLOSED], true)) {
                $cells[$key]['open_count']++;
            }
            $cells[$key]['categories'][$row->category] = ($cells[$key]['categories'][$row->category] ?? 0) + 1;
        }

        $cells = array_values($cells);
        usort($cells, fn ($a, $b) => $b['count'] <=> $a['count']);

        return ['cells' => $cells, 'total' => $rows->count()];
    }

    /**
     * Angka ringkas antrean untuk kartu statistik panel admin.
     */
    public function queueStats(): array
    {
        $count = fn (array $statuses) => IncidentReport::whereIn('status', $statuses)->count();

        return [
            'received' => $count([IncidentReport::STATUS_RECEIVED]),
            'waiting' => $count([IncidentReport::STATUS_WAITING_ASSIGNMENT]),
            'handling' => $count([IncidentReport::STATUS_ASSIGNED, IncidentReport::STATUS_IN_PROGRESS]),
            'resolved' => $count([IncidentReport::STATUS_RESOLVED]),
            'high_open' => IncidentReport::where('urgency', 'HIGH')
                ->whereNotIn('status', array_merge(IncidentReport::FINAL_STATUSES, [IncidentReport::STATUS_RESOLVED]))
                ->count(),
        ];
    }
}
