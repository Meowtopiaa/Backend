@php
    use App\Modules\IncidentReport\Controllers\AdminIncidentWebController as UI;
    $d = $detail;
    $status = $incident->status;
    $isFinal = $incident->isFinal();
    $active = $d['active_assignment'] ?? null;
    $fmt = fn ($iso) => $iso ? \Illuminate\Support\Carbon::parse($iso)->setTimezone($tz)->format('d M Y H:i') : '-';
    $sourceLabels = ['DIRECT' => 'Langsung', 'GAME' => 'Cat Hunter', 'PROFILE' => 'Profil Kucing', 'ADOPTION' => 'Adopsi'];
    $notifLabels = ['NOT_REQUESTED' => 'Belum diminta', 'PENDING' => 'Menunggu pengiriman', 'SENT' => 'Terkirim ke relawan', 'FAILED' => 'Gagal dikirim'];
    $assignLabels = ['OFFERED' => 'Ditawarkan', 'ACCEPTED' => 'Diterima', 'DECLINED' => 'Ditolak', 'DONE' => 'Selesai', 'CANCELLED' => 'Dibatalkan admin'];
    $endedLabels = ['DECLINED' => 'ditolak relawan', 'TIMEOUT' => 'tidak direspons 15 menit', 'REASSIGNED' => 'dialihkan admin', 'UNASSIGNED' => 'dilepas admin', 'ADMIN_HANDLING' => 'ditangani admin', 'REJECTED' => 'tiket ditolak', 'DUPLICATE' => 'tiket duplikat'];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Meowtopia Admin — {{ $incident->ticket_code }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
    @include('admin.partials.theme')
    <style>
        .panel + .panel { margin-top: 18px; }
        .panel-sub { font-size: 13px; color: var(--text-muted); margin-top: 2px; }
        .cell-sub { font-size: 12px; color: var(--text-muted); }
        .detail-grid { display: grid; grid-template-columns: minmax(0, 3fr) minmax(0, 2fr); gap: 18px; align-items: start; }
        @media (max-width: 1100px) { .detail-grid { grid-template-columns: 1fr; } }
        #incidentMap { height: 260px; border-radius: 12px; border: 1px solid var(--border); margin-top: 10px; }
        .action-block { padding: 16px 20px; border-top: 1px solid var(--border); }
        .action-block:first-of-type { border-top: none; }
        .action-title { font-weight: 700; font-size: 14px; margin-bottom: 8px; }
        .action-block .input, .action-block .select, .action-block .textarea { width: 100%; }
        .action-row { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; margin-top: 8px; }
        .desc-box { white-space: pre-line; line-height: 1.6; }
        .media-list { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 8px; }
        .media-list img { width: 120px; height: 120px; object-fit: cover; border-radius: 10px; border: 1px solid var(--border); }
    </style>
</head>
<body>
@include('admin.partials.sidebar', ['activeNav' => 'incidents-queue'])

<div class="main-wrapper">
    <main class="page-content">
        <div style="margin-bottom: 12px;"><a href="/admin/incidents?tab=queue" class="btn btn-neutral btn-sm">&larr; Kembali ke antrean</a></div>

        <section class="bento-hero bento-hero--reviews">
            <div class="bento-hero-left">
                <h1 class="bento-hero-title"><span class="mono-code">{{ $incident->ticket_code }}</span> — {{ UI::categoryLabel($incident->category) }}</h1>
                <p class="bento-hero-sub">
                    <span class="badge {{ UI::statusBadge($status) }}">{{ UI::statusLabel($status) }}</span>
                    <span class="badge {{ UI::urgencyBadge($incident->urgency) }}">Urgensi {{ UI::urgencyLabel($incident->urgency) }}</span>
                    <span class="badge badge-neutral">Sumber: {{ $sourceLabels[$d['source']] ?? $d['source'] }}</span>
                    &nbsp;Masuk {{ $fmt($d['created_at']) }} WIB
                </p>
            </div>
        </section>

        @if(request()->filled('notice'))
            <div class="alert alert-success"><span>{{ request()->query('notice') }}</span><button type="button" class="alert-close" onclick="this.closest('.alert').remove()" aria-label="Tutup">&times;</button></div>
        @endif
        @if(request()->filled('error'))
            <div class="alert alert-danger"><span>{{ request()->query('error') }}</span><button type="button" class="alert-close" onclick="this.closest('.alert').remove()" aria-label="Tutup">&times;</button></div>
        @endif

        <div class="detail-grid">
            {{-- ===================================================== KIRI: informasi --}}
            <div>
                <section class="panel">
                    <div class="panel-header"><div><h2 class="panel-title">Laporan</h2></div></div>
                    <div class="panel-body">
                        <div class="desc-box">{{ $d['description'] }}</div>
                        <div class="spec-grid" style="margin-top: 14px;">
                            <div class="spec-item"><div class="spec-label">Pelapor</div><div class="spec-value">{{ $d['reporter']['name'] ?? '-' }}</div></div>
                            <div class="spec-item"><div class="spec-label">Telepon pelapor</div><div class="spec-value">{{ $d['reporter']['phone'] ?? '-' }}</div></div>
                            <div class="spec-item"><div class="spec-label">Kucing</div><div class="spec-value">{{ $d['cat'] ? $d['cat']['name'] . ' (' . $d['cat']['unique_code'] . ')' : 'Tidak dikaitkan' }}</div></div>
                            <div class="spec-item"><div class="spec-label">Patokan lokasi</div><div class="spec-value">{{ $d['location_note'] ?? '-' }}</div></div>
                            <div class="spec-item"><div class="spec-label">Diverifikasi</div><div class="spec-value">{{ $d['verified_at'] ? $fmt($d['verified_at']) . ' WIB' : 'Belum' }}</div></div>
                            <div class="spec-item"><div class="spec-label">Notifikasi relawan</div><div class="spec-value">{{ $notifLabels[$d['notification_status']] ?? $d['notification_status'] }}</div></div>
                        </div>
                        @if($d['possible_duplicate_of'])
                            <div class="note-callout" style="margin-top: 12px;">Laporan ini mirip tiket aktif lain dari sumber atau kucing yang sama.
                                <a href="/admin/incidents/{{ $d['possible_duplicate_of'] }}">Lihat tiket yang mirip</a>.</div>
                        @endif
                        @if($d['duplicate_of'])
                            <div class="note-callout" style="margin-top: 12px;">Ditandai duplikat dari <a href="/admin/incidents/{{ $d['duplicate_of'] }}">tiket asal</a>.</div>
                        @endif
                        @if($d['handled_by_admin_only'])
                            <div class="note-callout" style="margin-top: 12px;">Tiket ini terkait kucing yang diadopsi, sehingga ditangani langsung oleh admin dan tidak ditawarkan ke relawan kampus.</div>
                        @endif
                        @if($d['resolution_note'])
                            <div class="detail-section" style="margin-top: 14px;"><div class="detail-section-title">Catatan penyelesaian</div><div class="desc-box">{{ $d['resolution_note'] }}</div></div>
                        @endif
                    </div>
                </section>

                <section class="panel">
                    <div class="panel-header"><div>
                        <h2 class="panel-title">Lokasi</h2>
                        <p class="panel-sub mono-code">{{ $d['location'] ? $d['location']['lat'] . ', ' . $d['location']['lng'] : '-' }}
                            @if(isset($d['location']['accuracy_m'])) (akurasi ±{{ round($d['location']['accuracy_m']) }} m) @endif</p>
                    </div></div>
                    <div class="panel-body"><div id="incidentMap"></div></div>
                </section>

                @if(!empty($d['media']))
                    <section class="panel">
                        <div class="panel-header"><div><h2 class="panel-title">Lampiran ({{ count($d['media']) }})</h2></div></div>
                        <div class="panel-body media-list">
                            @foreach($d['media'] as $m)
                                @if($m['url'] && str_starts_with($m['mime'], 'image/'))
                                    <a href="{{ $m['url'] }}" target="_blank" rel="noopener"><img src="{{ $m['url'] }}" alt="Lampiran laporan"></a>
                                @elseif($m['url'])
                                    <a href="{{ $m['url'] }}" target="_blank" rel="noopener" class="btn btn-neutral btn-sm">Buka {{ $m['mime'] }}</a>
                                @else
                                    <span class="badge badge-neutral">{{ $m['mime'] }} (tautan tidak tersedia)</span>
                                @endif
                            @endforeach
                        </div>
                    </section>
                @endif

                <section class="panel">
                    <div class="panel-header"><div><h2 class="panel-title">Riwayat Status</h2></div></div>
                    <div class="table-scroll">
                        <table class="data-table">
                            <thead><tr><th>Waktu (WIB)</th><th>Perubahan</th><th>Oleh</th><th>Catatan</th></tr></thead>
                            <tbody>
                            @foreach($d['status_logs'] as $log)
                                <tr>
                                    <td>{{ $fmt($log['created_at']) }}</td>
                                    <td>{{ $log['from_status'] ? UI::statusLabel($log['from_status']) . ' → ' : '' }}<strong>{{ UI::statusLabel($log['to_status']) }}</strong></td>
                                    <td>{{ $log['actor']['name'] ?? '-' }}</td>
                                    <td>{{ $log['note'] ?? '-' }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>

                @if(!empty($d['assignments']))
                    <section class="panel">
                        <div class="panel-header"><div><h2 class="panel-title">Riwayat Penugasan</h2></div></div>
                        <div class="table-scroll">
                            <table class="data-table">
                                <thead><tr><th>Relawan</th><th>Status</th><th>Ditawarkan (WIB)</th><th>Keterangan</th></tr></thead>
                                <tbody>
                                @foreach($d['assignments'] as $a)
                                    <tr>
                                        <td>{{ $a['caretaker']['name'] ?? '-' }}</td>
                                        <td><span class="badge badge-neutral">{{ $assignLabels[$a['status']] ?? $a['status'] }}</span></td>
                                        <td>{{ $fmt($a['offered_at']) }}</td>
                                        <td>
                                            {{ $a['ended_reason'] ? ($endedLabels[$a['ended_reason']] ?? $a['ended_reason']) : '' }}
                                            @if($a['decline_reason']) — {{ $a['decline_reason'] }} @endif
                                            @if($a['note']) <span class="cell-sub">({{ $a['note'] }})</span> @endif
                                        </td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    </section>
                @endif
            </div>

            {{-- ===================================================== KANAN: aksi --}}
            <div>
                <section class="panel">
                    <div class="panel-header"><div><h2 class="panel-title">Tindakan Admin</h2>
                        <p class="panel-sub">Semua tindakan tercatat di riwayat status dan log audit.</p></div></div>

                    @if($isFinal)
                        <div class="action-block"><div class="note-callout">Tiket sudah final ({{ UI::statusLabel($status) }}). Tidak ada tindakan lanjutan.</div></div>
                    @endif

                    @if($status === 'RECEIVED')
                        <form method="POST" action="/admin/incidents/{{ $incident->id }}/verify" class="action-block">
                            @csrf
                            <div class="action-title">Verifikasi laporan</div>
                            <p class="cell-sub">Laporan valid masuk antrean penugasan dan pelapor mendapat 20 poin. Laporan sakit atau terluka yang terkait kucing juga memperbarui status kesehatan kucing.</p>
                            <div class="action-row">
                                <select name="urgency" class="select">
                                    @foreach(\App\Modules\IncidentReport\Models\IncidentReport::URGENCIES as $u)
                                        <option value="{{ $u }}" @selected($incident->urgency === $u)>Urgensi {{ UI::urgencyLabel($u) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="action-row"><input type="text" name="note" class="input" maxlength="1000" placeholder="Catatan verifikasi (opsional)"></div>
                            <div class="action-row"><button type="submit" class="btn btn-primary btn-sm">Verifikasi</button></div>
                        </form>
                    @endif

                    @if(!$isFinal && $status !== 'RECEIVED')
                        <form method="POST" action="/admin/incidents/{{ $incident->id }}/urgency" class="action-block">
                            @csrf
                            <div class="action-title">Koreksi urgensi</div>
                            <div class="action-row">
                                <select name="urgency" class="select">
                                    @foreach(\App\Modules\IncidentReport\Models\IncidentReport::URGENCIES as $u)
                                        <option value="{{ $u }}" @selected($incident->urgency === $u)>{{ UI::urgencyLabel($u) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="action-row"><input type="text" name="reason" class="input" required maxlength="500" placeholder="Alasan koreksi"></div>
                            <div class="action-row"><button type="submit" class="btn btn-neutral btn-sm">Simpan urgensi</button></div>
                        </form>
                    @endif

                    @if(!empty($adminTargets) && !$isFinal)
                        <form method="POST" action="/admin/incidents/{{ $incident->id }}/status" class="action-block">
                            @csrf
                            <div class="action-title">Ubah status</div>
                            <p class="cell-sub">Contoh: tangani langsung oleh admin (Sedang Ditangani), lepas penanggung jawab (Menunggu Petugas), atau tandai Selesai Ditangani.</p>
                            <div class="action-row">
                                <select name="status" class="select">
                                    @foreach($adminTargets as $t)
                                        <option value="{{ $t }}">{{ UI::statusLabel($t) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="action-row"><input type="text" name="note" class="input" required maxlength="1000" placeholder="Catatan untuk riwayat tiket"></div>
                            <div class="action-row"><button type="submit" class="btn btn-neutral btn-sm">Ubah status</button></div>
                        </form>
                    @endif

                    @if($status === 'RESOLVED' && $canClose)
                        <form method="POST" action="/admin/incidents/{{ $incident->id }}/close" class="action-block">
                            @csrf
                            <div class="action-title">Tutup tiket</div>
                            <div class="action-row"><input type="text" name="note" class="input" required maxlength="1000" placeholder="Catatan peninjauan"></div>
                            @if($d['cat'])
                                <div class="action-row">
                                    <select name="cat_health_status" class="select">
                                        <option value="">Status kesehatan kucing tidak diubah</option>
                                        <option value="HEALTHY">Nyatakan kucing Sehat</option>
                                        <option value="UNDER_CARE">Tetap Dalam Perawatan</option>
                                    </select>
                                </div>
                            @endif
                            <div class="action-row"><button type="submit" class="btn btn-success btn-sm">Tutup tiket</button></div>
                        </form>
                    @endif

                    @if($canReject && $canClose)
                        <form method="POST" action="/admin/incidents/{{ $incident->id }}/status" class="action-block" onsubmit="return confirm('Tolak laporan ini? Pelapor tidak mendapat poin.');">
                            @csrf
                            <input type="hidden" name="status" value="REJECTED">
                            <div class="action-title">Tolak laporan</div>
                            <div class="action-row"><input type="text" name="note" class="input" required maxlength="1000" placeholder="Alasan penolakan"></div>
                            <div class="action-row"><button type="submit" class="btn btn-danger btn-sm">Tolak</button></div>
                        </form>
                        <form method="POST" action="/admin/incidents/{{ $incident->id }}/status" class="action-block">
                            @csrf
                            <input type="hidden" name="status" value="DUPLICATE">
                            <div class="action-title">Tandai duplikat</div>
                            <div class="action-row">
                                <select name="duplicate_of" class="select" required>
                                    <option value="">Pilih tiket asal</option>
                                    @foreach($recentTickets as $rt)
                                        <option value="{{ $rt->id }}" @selected($d['possible_duplicate_of'] === $rt->id)>{{ $rt->ticket_code }} — {{ UI::categoryLabel($rt->category) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="action-row"><input type="text" name="note" class="input" required maxlength="1000" placeholder="Alasan"></div>
                            <div class="action-row"><button type="submit" class="btn btn-neutral btn-sm">Tandai duplikat</button></div>
                        </form>
                    @endif
                </section>

                @if(!$isFinal && $status !== 'RESOLVED' && !$d['handled_by_admin_only'])
                    <section class="panel">
                        <div class="panel-header"><div>
                            <h2 class="panel-title">Tugaskan Relawan</h2>
                            <p class="panel-sub">
                                @if($active)
                                    Saat ini {{ $assignLabels[$active['status']] ?? $active['status'] }} ke <strong>{{ $active['caretaker']['name'] ?? '-' }}</strong>@if($active['status'] === 'OFFERED' && $active['offer_expires_at']), berlaku sampai {{ $fmt($active['offer_expires_at']) }} WIB @endif.
                                    Mengalihkan ke relawan lain wajib disertai alasan.
                                @else
                                    Rekomendasi diurutkan dari yang tersedia, beban tugas paling sedikit, satu wilayah, lalu terdekat. Keputusan tetap di tangan admin.
                                @endif
                            </p>
                        </div></div>
                        @if(count($candidates) > 0)
                            <div class="table-scroll">
                                <table class="data-table">
                                    <thead><tr><th>Relawan</th><th>Info</th><th style="width: 46%;">Tugaskan</th></tr></thead>
                                    <tbody>
                                    @foreach($candidates as $c)
                                        @php
                                            $isCurrent = $active && ($active['caretaker']['id'] ?? null) === $c['caretaker_id'];
                                            $needOverride = !$isCurrent && ($active || !$c['is_available']);
                                        @endphp
                                        <tr>
                                            <td><strong>{{ $c['name'] }}</strong><br><span class="cell-sub">{{ $c['phone'] ?? '-' }}</span></td>
                                            <td>
                                                <span class="badge {{ $c['is_available'] ? 'badge-success' : 'badge-neutral' }}">{{ $c['is_available'] ? 'Tersedia' : 'Tidak tersedia' }}</span>
                                                <div class="cell-sub">{{ $c['active_task_count'] }} tugas aktif · {{ $c['distance_m'] !== null ? number_format($c['distance_m']) . ' m' : 'jarak tidak diketahui' }}
                                                    @if($c['territory_match']) · satu wilayah @endif
                                                    @if($c['declined_before']) · pernah menolak tiket ini @endif</div>
                                            </td>
                                            <td>
                                                @if($isCurrent)
                                                    <span class="badge badge-info">Penanggung jawab saat ini</span>
                                                @else
                                                    <form method="POST" action="/admin/incidents/{{ $incident->id }}/assign" class="inline-form" style="display:flex; gap:6px; flex-wrap:wrap;">
                                                        @csrf
                                                        <input type="hidden" name="caretaker_id" value="{{ $c['caretaker_id'] }}">
                                                        @if($needOverride)
                                                            <input type="hidden" name="override" value="1">
                                                            <input type="text" name="reason" class="input" required maxlength="500" placeholder="Alasan override" style="flex:1; min-width: 140px; height: 34px;">
                                                        @endif
                                                        <button type="submit" class="btn btn-primary btn-sm">Tugaskan</button>
                                                    </form>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @else
                            <div class="empty-state">
                                <div class="empty-state-title">Belum ada relawan terdaftar.</div>
                                <p class="empty-state-desc">Tambahkan relawan di menu <a href="/admin/incidents?tab=caretakers">Relawan</a>, atau tangani langsung lewat Ubah status.</p>
                            </div>
                        @endif
                    </section>
                @endif
            </div>
        </div>
    </main>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<script>
    (function () {
        const loc = @json($d['location']);
        if (!loc) { document.getElementById('incidentMap').style.display = 'none'; return; }
        const map = L.map('incidentMap').setView([loc.lat, loc.lng], 18);
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(map);
        L.marker([loc.lat, loc.lng]).addTo(map);
        if (loc.accuracy_m) { L.circle([loc.lat, loc.lng], { radius: loc.accuracy_m, fillOpacity: 0.12 }).addTo(map); }
    })();
</script>
</body>
</html>
