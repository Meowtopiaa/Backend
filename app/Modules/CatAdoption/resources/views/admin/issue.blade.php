@php
    $L = \App\Modules\CatAdoption\Controllers\AdminAdoptionWebController::class;
    $tz = 'Asia/Jakarta';
    $fmt = fn ($date) => $date ? $date->copy()->setTimezone($tz)->format('d M Y H:i') . ' WIB' : '-';
    $resolved = $issue->status === 'RESOLVED';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    @include('cat-adoption::admin.partials.head', ['pageTitle' => 'Kendala'])
</head>
<body>
@include('admin.partials.sidebar', ['activeNav' => 'adoption-issues'])

<div class="main-wrapper">
    <main class="page-content">
        <a href="/admin/adoption?tab=issues" class="adp-back">&larr; Kembali ke antrean</a>

        <section class="bento-hero bento-hero--adoption">
            <div class="bento-hero-left">
                <h1 class="bento-hero-title">{{ $L::label('issue_type', $issue->type) }}: {{ $adoption?->cat?->name ?? 'kucing' }}</h1>
                <p class="bento-hero-sub">Dilaporkan {{ $fmt($issue->created_at) }} oleh {{ $adoption?->adopter?->name ?? 'adopter' }}</p>
            </div>
            <div style="display:flex; gap:6px; flex-wrap:wrap;">
                @if($issue->incident_requested)
                    <span class="badge badge-danger">Minta tiket darurat</span>
                @endif
                <span class="badge {{ $L::badge('issue', $issue->status) }}">{{ $L::label('issue', $issue->status) }}</span>
            </div>
        </section>

        @include('cat-adoption::admin.partials.alerts')

        <div class="adp-grid">
            <div>
                <section class="panel">
                    <div class="panel-header"><h2 class="panel-title">Laporan adopter</h2></div>
                    <div class="panel-body">
                        <p class="adp-text">{{ $issue->description }}</p>
                        @if($issue->media_id)
                            <a href="/admin/adoption/media/{{ $issue->media_id }}" target="_blank" rel="noopener" style="display:block; margin-top: 14px;">
                                <img class="adp-photo" src="/admin/adoption/media/{{ $issue->media_id }}" alt="Foto kendala">
                            </a>
                        @endif
                    </div>
                </section>

                <section class="panel">
                    <div class="panel-header"><h2 class="panel-title">Adopsi</h2></div>
                    <div class="panel-body">
                        <div class="adp-facts">
                            <div><div class="adp-fact-label">Kucing</div><div class="adp-fact-value">{{ $adoption?->cat?->name ?? '-' }}</div></div>
                            <div><div class="adp-fact-label">Kode kalung</div><div class="adp-fact-value mono-code">{{ $adoption?->cat?->unique_code ?? '-' }}</div></div>
                            <div><div class="adp-fact-label">Adopter</div><div class="adp-fact-value">{{ $adoption?->adopter?->name ?? '-' }}</div></div>
                            <div><div class="adp-fact-label">Kontak</div><div class="adp-fact-value">{{ $adoption?->adopter?->phone ?? $adoption?->adopter?->email ?? '-' }}</div></div>
                            <div><div class="adp-fact-label">Tiket insiden</div><div class="adp-fact-value mono-code">{{ $issue->incident_report_id ?? 'Belum ditautkan' }}</div></div>
                        </div>
                        <p class="adp-hint">Kendala tidak mengubah status adopsi maupun kucing. Alamat adopter tidak dibagikan ke relawan.</p>
                    </div>
                </section>
            </div>

            <div>
                <section class="panel adp-decision">
                    <div class="panel-header"><h2 class="panel-title">Penanganan</h2></div>
                    <div class="panel-body">
                        @if($resolved)
                            <p class="panel-sub">Kendala ini sudah selesai.</p>
                            @if($issue->handle_note)
                                <p class="adp-text" style="margin-top: 10px;">{{ $issue->handle_note }}</p>
                            @endif
                        @else
                            <form method="POST" action="/admin/adoption/issues/{{ $issue->id }}/handle">
                                @csrf
                                <label for="notes">Catatan penanganan</label>
                                <textarea id="notes" name="notes" required maxlength="1000" class="textarea-control" placeholder="Contoh: Sudah ditelepon, adopter membawa kucing ke klinik mitra.">{{ old('notes') }}</textarea>
                                <label for="incident_report_id" style="margin-top: 12px;">ID tiket insiden (hanya untuk menautkan)</label>
                                <input id="incident_report_id" name="incident_report_id" type="text" maxlength="26" class="input-control" value="{{ old('incident_report_id') }}" placeholder="Buat tiket di panel Insiden, lalu tempel ID-nya di sini">
                                <div class="adp-decision-actions">
                                    @if($issue->status === 'OPEN')
                                        <button type="submit" name="action" value="ACKNOWLEDGE" class="btn btn-neutral">Mulai tangani</button>
                                    @endif
                                    <button type="submit" name="action" value="LINK_INCIDENT" class="btn btn-neutral">Tautkan tiket</button>
                                    <button type="submit" name="action" value="RESOLVE" class="btn btn-success">Selesai</button>
                                </div>
                            </form>
                        @endif
                    </div>
                </section>

                @include('cat-adoption::admin.partials.history', ['history' => $history])
            </div>
        </div>
    </main>
</div>
</body>
</html>
