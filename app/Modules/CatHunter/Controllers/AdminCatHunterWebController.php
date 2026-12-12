<?php

namespace App\Modules\CatHunter\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Cat\Models\Cat;
use App\Modules\Cat\Models\Territory;
use App\Modules\CatHunter\Models\CatEncounter;
use App\Modules\CatHunter\Models\UserCatDex;
use App\Modules\CatHunter\Services\CatHunterService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AdminCatHunterWebController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeGameAdmin();

        $tab = $request->query('tab', 'overview');
        if (!in_array($tab, ['overview', 'encounters', 'dex'], true)) {
            $tab = 'overview';
        }

        $todayStartUtc = Carbon::now(CatHunterService::TIMEZONE)->startOfDay()->utc();

        $stats = [
            'total_encounters' => CatEncounter::count(),
            'today_encounters' => CatEncounter::where('scanned_at', '>=', $todayStartUtc)->count(),
            'active_players' => UserCatDex::distinct('user_id')->count('user_id'),
            'named_cats' => Cat::where('is_name_locked', true)->count(),
            'total_cats' => Cat::count(),
        ];

        $zoneStats = $this->buildZoneStats();
        $mostActiveZone = collect($zoneStats)->sortByDesc('encounters_count')->first();

        $filters = [
            'zone' => trim((string) $request->query('zone', '')),
            'date' => trim((string) $request->query('date', '')),
            'search' => trim((string) $request->query('search', '')),
        ];

        $encounters = null;
        if ($tab === 'encounters') {
            $encounters = $this->queryEncounters($filters);
        }

        $namedCats = collect();
        $playerStats = collect();
        if ($tab === 'dex') {
            $namedCatsQuery = Cat::query()
                ->with('territory')
                ->where('is_name_locked', true)
                ->orderByDesc('updated_at');

            if ($filters['search'] !== '') {
                $like = '%' . mb_strtolower($filters['search'], 'UTF-8') . '%';
                $namedCatsQuery->where(function ($q) use ($like) {
                    $q->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(unique_code) LIKE ?', [$like]);
                });
            }

            $namedCats = $namedCatsQuery->get();
            $playerStats = $this->buildPlayerStats();
        }

        return view('cathunter::admin.index', [
            'tab' => $tab,
            'stats' => $stats,
            'zoneStats' => $zoneStats,
            'mostActiveZone' => $mostActiveZone,
            'zones' => CatHunterService::ZONES,
            'filters' => $filters,
            'encounters' => $encounters,
            'namedCats' => $namedCats,
            'playerStats' => $playerStats,
            'timezone' => CatHunterService::TIMEZONE,
        ]);
    }

    public function resetCatName(Request $request, string $catId): RedirectResponse
    {
        $this->authorizeGameAdmin();

        $cat = Cat::findOrFail($catId);
        $oldName = $cat->name;

        DB::transaction(function () use ($cat) {
            $fallback = $cat->unique_code ?: ('Kucing ' . substr($cat->id, -4));
            $cat->name = $fallback;
            $cat->is_name_locked = false;
            $cat->save();
        });

        return redirect('/admin/cat-hunter?tab=dex&notice=' . urlencode(
            "Nama permanen \"{$oldName}\" berhasil di-reset menjadi \"{$cat->name}\"."
        ));
    }

    private function authorizeGameAdmin(): void
    {
        Auth::shouldUse('web');
        $user = Auth::guard('web')->user();

        if (!$user || !$user->can('game.config')) {
            abort(403, 'Anda tidak memiliki izin mengelola modul CatHunter.');
        }
    }

    private function buildZoneStats(): array
    {
        $territories = Territory::query()->get(['id', 'code']);
        $territoryIdsByCode = $territories->pluck('id', 'code');

        $result = [];
        foreach (CatHunterService::ZONES as $code => $zone) {
            $tIds = collect($zone['territory_codes'])
                ->map(fn (string $tCode) => $territoryIdsByCode->get($tCode))
                ->filter()
                ->values()
                ->all();

            $catIds = empty($tIds)
                ? []
                : Cat::whereIn('territory_id', $tIds)->pluck('id')->all();

            $encountersCount = empty($catIds)
                ? 0
                : CatEncounter::whereIn('cat_id', $catIds)->count();

            $playersCount = empty($catIds)
                ? 0
                : UserCatDex::whereIn('cat_id', $catIds)->distinct('user_id')->count('user_id');

            $result[] = [
                'code' => $code,
                'name' => $zone['name'],
                'landmark' => $zone['landmark'],
                'cats_count' => count($catIds),
                'encounters_count' => $encountersCount,
                'players_count' => $playersCount,
            ];
        }

        return $result;
    }

    private function queryEncounters(array $filters)
    {
        $query = CatEncounter::query()
            ->with(['user:id,name,email', 'cat:id,name,unique_code,territory_id', 'cat.territory:id,code,name'])
            ->orderByDesc('scanned_at');

        if ($filters['zone'] !== '' && isset(CatHunterService::ZONES[$filters['zone']])) {
            $tCodes = CatHunterService::ZONES[$filters['zone']]['territory_codes'];
            $tIds = Territory::whereIn('code', $tCodes)->pluck('id')->all();
            if (empty($tIds)) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereHas('cat', fn ($q) => $q->whereIn('territory_id', $tIds));
            }
        }

        if ($filters['date'] !== '') {
            try {
                $startUtc = Carbon::parse($filters['date'], CatHunterService::TIMEZONE)->startOfDay()->utc();
                $endUtc = Carbon::parse($filters['date'], CatHunterService::TIMEZONE)->endOfDay()->utc();
                $query->whereBetween('scanned_at', [$startUtc, $endUtc]);
            } catch (\Throwable) {
                // Abaikan tanggal tidak valid
            }
        }

        if ($filters['search'] !== '') {
            $like = '%' . mb_strtolower($filters['search'], 'UTF-8') . '%';
            $query->where(function ($q) use ($like) {
                $q->whereHas('cat', function ($catQ) use ($like) {
                    $catQ->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(unique_code) LIKE ?', [$like]);
                })->orWhereHas('user', function ($userQ) use ($like) {
                    $userQ->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(email) LIKE ?', [$like]);
                });
            });
        }

        return $query->paginate(15)->withQueryString();
    }

    private function buildPlayerStats()
    {
        $rows = UserCatDex::query()
            ->selectRaw('user_id, COUNT(*) as cats_collected, SUM(encounter_count) as total_encounters, MAX(last_scanned_at) as last_active')
            ->groupBy('user_id')
            ->orderByDesc('total_encounters')
            ->limit(50)
            ->get();

        $userIds = $rows->pluck('user_id')->all();
        $users = User::whereIn('id', $userIds)->get(['id', 'name', 'email'])->keyBy('id');

        $avatars = UserCatDex::query()
            ->with('cat:id,name,unique_code')
            ->whereIn('user_id', $userIds)
            ->where('is_favorite_avatar', true)
            ->get()
            ->keyBy('user_id');

        return $rows->map(function ($row) use ($users, $avatars) {
            $total = (int) $row->total_encounters;
            $title = match (true) {
                $total >= 15 => CatHunterService::TITLE_MASTER,
                $total >= 5 => CatHunterService::TITLE_FRIEND,
                default => CatHunterService::TITLE_NEWCOMER,
            };

            $user = $users->get($row->user_id);
            $avatarCat = $avatars->get($row->user_id)?->cat;

            return [
                'user_name' => $user?->name ?? 'Pengguna',
                'user_email' => $user?->email ?? '-',
                'cats_collected' => (int) $row->cats_collected,
                'total_encounters' => $total,
                'title' => $title,
                'avatar_cat' => $avatarCat ? ($avatarCat->name . ' (' . $avatarCat->unique_code . ')') : '-',
                'last_active' => $row->last_active
                    ? Carbon::parse($row->last_active)->setTimezone(CatHunterService::TIMEZONE)->format('d M Y H:i')
                    : '-',
            ];
        });
    }
}
