@php
    $L = \App\Modules\CatAdoption\Controllers\AdminAdoptionWebController::class;
    $tz = 'Asia/Jakarta';
    $fmt = fn ($date) => $date ? $date->copy()->setTimezone($tz)->format('d M Y H:i') . ' WIB' : '-';
    $canDecide = $return->status === 'PENDING';
    $canVerify = $return->status === 'APPROVED' && $adoption?->status === 'RETURN_EVIDENCE_PENDING';
    $waitingEvidence = $return->status === 'APPROVED' && ! $canVerify;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    @include('cat-adoption::admin.partials.head', ['pageTitle' => 'Pengembalian'])
</head>
<body>
@include('admin.partials.sidebar', ['activeNav' => 'adoption-returns'])

<div class="main-wrapper">
    <main class="page-content">
        <a href="/admin/adoption?tab=returns" class="adp-back">&larr; Kembali ke antrean</a>

        <section class="bento-hero bento-hero--adoption">
            <div class="bento-hero-left">
                <h1 class="bento-hero-title">Pengembalian {{ $adoption?->cat?->name ?? 'kucing' }}</h1>
                <p class="bento-hero-sub">Diajukan {{ $fmt($return->created_at) }} oleh {{ $adoption?->adopter?->name ?? 'adopter' }}</p>
            </div>
            <div style="display:flex; gap:6px; flex-wrap:wrap;">
                <span class="badge {{ $L::badge('return_type', $return->type) }}">{{ $L::label('return_type', $return->type) }}</span>
                <span class="badge {{ $L::badge('return', $return->status) }}">{{ $L::label('return', $return->status) }}</span>
            </div>
        </section>

        @include('cat-adoption::admin.partials.alerts')

        <div class="adp-grid">
            <div>
                <section class="panel">
                    <div class="panel-header"><h2 class="panel-title">Alasan adopter</h2></div>
                    <div class="panel-body">
                        <p class="adp-text">{{ $return->reason }}</p>
                        @if($return->type === 'EMERGENCY')
                            <p class="adp-hint">Jalur darurat: diajukan sebelum tiga bulan kalender sejak pengambilan.</p>
                        @endif
                    </div>
                </section>

                <section class="panel">
                    <div class="panel-header"><h2 class="panel-title">Adopsi</h2></div>
                    <div class="panel-body">
                        <div class="adp-facts">
                            <div><div class="adp-fact-label">Kucing</div><div class="adp-fact-value">{{ $adoption?->cat?->name ?? '-' }}</div></div>
                            <div><div class="adp-fact-label">Kode kalung</div><div class="adp-fact-value mono-code">{{ $adoption?->cat?->unique_code ?? '-' }}</div></div>
                            <div><div class="adp-fact-label">Status adopsi</div><div class="adp-fact-value"><span class="badge {{ $L::badge('adoption', $adoption?->status) }}">{{ $L::label('adoption', $adoption?->status) }}</span></div></div>
                            <div><div class="adp-fact-label">Diambil</div><div class="adp-fact-value">{{ $fmt($adoption?->picked_up_at) }}</div></div>
                            <div><div class="adp-fact-label">Adopter</div><div class="adp-fact-value">{{ $adoption?->adopter?->name ?? '-' }}</div></div>
                            <div><div class="adp-fact-label">Kontak</div><div class="adp-fact-value">{{ $adoption?->adopter?->phone ?? $adoption?->adopter?->email ?? '-' }}</div></div>
                        </div>
                    </div>
                </section>

                <section class="panel">
                    <div class="panel-header"><h2 class="panel-title">Bukti serah terima</h2></div>
                    <div class="panel-body">
                        @if($return->evidence_submitted_at)
                            @if($return->proof_media_id)
                                <a href="/admin/adoption/media/{{ $return->proof_media_id }}" target="_blank" rel="noopener">
                                    <img class="adp-photo" src="/admin/adoption/media/{{ $return->proof_media_id }}" alt="Foto serah terima">
                                </a>
                            @endif
                            <div class="adp-facts" style="margin-top: 14px;">
                                <div><div class="adp-fact-label">Dikirim</div><div class="adp-fact-value">{{ $fmt($return->evidence_submitted_at) }}</div></div>
                                <div><div class="adp-fact-label">QR kalung</div><div class="adp-fact-value">Cocok dengan kucing ini</div></div>
                                <div><div class="adp-fact-label">Lokasi</div><div class="adp-fact-value">{{ $return->return_location ? 'Terekam (privat)' : 'Tidak dikirim' }}</div></div>
                            </div>
                            <p class="adp-hint">Server sudah menolak QR yang tidak cocok saat adopter mengirim bukti. Waktu dicatat server.</p>
                        @elseif($waitingEvidence)
                            <p class="panel-sub">Permohonan sudah disetujui. Menunggu adopter memindai QR kalung dan memfoto serah terima.</p>
                        @else
                            <p class="panel-sub">Bukti dikirim setelah permohonan disetujui.</p>
                        @endif
                    </div>
                </section>
            </div>

            <div>
                <section class="panel adp-decision">
                    <div class="panel-header"><h2 class="panel-title">{{ $canVerify ? 'Verifikasi bukti' : 'Keputusan' }}</h2></div>
                    <div class="panel-body">
                        @if($canDecide)
                            <form method="POST" action="/admin/adoption/returns/{{ $return->id }}/decision">
                                @csrf
                                <label for="reason">Catatan untuk adopter</label>
                                <textarea id="reason" name="reason" required maxlength="1000" class="textarea-control" placeholder="Contoh: Bawa kucing ke pos adopsi Gedung A, Senin–Jumat 09.00–15.00.">{{ old('reason') }}</textarea>
                                <p class="adp-hint">Setuju tidak menutup adopsi. Adopter lalu diminta memindai QR kalung dan memfoto serah terima.</p>
                                <div class="adp-decision-actions">
                                    <button type="submit" name="decision" value="APPROVE" class="btn btn-success">Setujui</button>
                                    <button type="submit" name="decision" value="REQUEST_CHANGES" class="btn btn-neutral">Minta perbaikan</button>
                                    <button type="submit" name="decision" value="REJECT" class="btn btn-danger" onclick="return confirm('Tolak permohonan pengembalian ini?');">Tolak</button>
                                </div>
                            </form>
                        @elseif($canVerify)
                            <form method="POST" action="/admin/adoption/returns/{{ $return->id }}/verify">
                                @csrf
                                <label for="reason">Catatan pemeriksaan</label>
                                <textarea id="reason" name="reason" required maxlength="1000" class="textarea-control" placeholder="Contoh: Kucing diterima di pos adopsi dalam kondisi sehat.">{{ old('reason') }}</textarea>
                                <p class="adp-hint">Verifikasi menutup adopsi, memulai masa tunggu 30 hari untuk adopter, dan mengembalikan kucing ke kampus berstatus perlu ditinjau (tidak langsung siap adopsi).</p>
                                <div class="adp-decision-actions">
                                    <button type="submit" name="decision" value="VERIFY" class="btn btn-success" onclick="return confirm('Verifikasi dan tutup adopsi ini?');">Verifikasi</button>
                                    <button type="submit" name="decision" value="REQUEST_NEW_EVIDENCE" class="btn btn-neutral">Minta bukti baru</button>
                                    <button type="submit" name="decision" value="REJECT" class="btn btn-danger" onclick="return confirm('Batalkan pengembalian? Adopsi kembali aktif.');">Batalkan</button>
                                </div>
                            </form>
                        @elseif($waitingEvidence)
                            <p class="panel-sub">Belum ada yang perlu diputuskan. Tunggu bukti dari adopter.</p>
                        @else
                            <p class="panel-sub">Pengembalian ini sudah selesai diproses.</p>
                        @endif
                        @if($return->decision_note && ! $canDecide)
                            <div class="detail-section-soft" style="margin-top: 14px;">
                                <div class="adp-fact-label">Catatan terakhir</div>
                                <p class="adp-text">{{ $return->decision_note }}</p>
                            </div>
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
