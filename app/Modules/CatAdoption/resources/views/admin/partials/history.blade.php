@php $L = \App\Modules\CatAdoption\Controllers\AdminAdoptionWebController::class; @endphp
<section class="panel">
    <div class="panel-header">
        <h2 class="panel-title">Riwayat keputusan</h2>
    </div>
    <div class="panel-body">
        @if($history->isEmpty())
            <p class="panel-sub">Belum ada keputusan.</p>
        @else
            <ol class="adp-history">
                @foreach($history as $log)
                    <li>
                        <span class="badge {{ $L::badge('action', $log->action) }}">{{ $L::label('action', $log->action) }}</span>
                        <div class="adp-history-meta">
                            {{ $log->actor?->name ?? 'Admin' }} · {{ $log->created_at?->copy()->setTimezone('Asia/Jakarta')->format('d M Y H:i') }} WIB
                        </div>
                        @if($log->note)
                            <div class="adp-history-note">{{ $log->note }}</div>
                        @endif
                    </li>
                @endforeach
            </ol>
        @endif
    </div>
</section>
