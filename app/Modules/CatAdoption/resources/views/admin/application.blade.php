@php
    $L = \App\Modules\CatAdoption\Controllers\AdminAdoptionWebController::class;
    $tz = 'Asia/Jakarta';
    $yesNo = fn ($value) => $value === null ? 'Belum diisi' : ($value ? 'Ya' : 'Tidak');
    $isOpen = $application->status === 'SUBMITTED';
    $answers = is_array($application->answers) ? $application->answers : [];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    @include('cat-adoption::admin.partials.head', ['pageTitle' => 'Pengajuan kelayakan'])
</head>
<body>
@include('admin.partials.sidebar', ['activeNav' => 'adoption-applications'])

<div class="main-wrapper">
    <main class="page-content">
        <a href="/admin/adoption?tab=applications" class="adp-back">&larr; Kembali ke antrean</a>

        <section class="bento-hero bento-hero--adoption">
            <div class="bento-hero-left">
                <h1 class="bento-hero-title">{{ $application->applicant?->name ?? 'Pemohon' }}</h1>
                <p class="bento-hero-sub">
                    Pengajuan kelayakan ·
                    dikirim {{ $application->submitted_at?->copy()->setTimezone($tz)->format('d M Y H:i') ?? '-' }} WIB
                </p>
            </div>
            <span class="badge {{ $L::badge('application', $application->status) }}">{{ $L::label('application', $application->status) }}</span>
        </section>

        @include('cat-adoption::admin.partials.alerts')

        <div class="adp-grid">
            <div>
                <section class="panel">
                    <div class="panel-header"><h2 class="panel-title">Data pemohon</h2></div>
                    <div class="panel-body">
                        <div class="adp-facts">
                            <div><div class="adp-fact-label">Email</div><div class="adp-fact-value">{{ $application->applicant?->email ?? '-' }}</div></div>
                            <div><div class="adp-fact-label">Nomor HP</div><div class="adp-fact-value">{{ $application->applicant?->phone ?? '-' }}</div></div>
                            <div><div class="adp-fact-label">Tempat tinggal</div><div class="adp-fact-value">{{ $application->housing_type ?? '-' }}</div></div>
                            <div><div class="adp-fact-label">Izin pemilik tempat</div><div class="adp-fact-value">{{ $yesNo($application->owner_permission) }}</div></div>
                            <div><div class="adp-fact-label">Sanggup membiayai</div><div class="adp-fact-value">{{ $yesNo($application->can_afford) }}</div></div>
                            <div>
                                <div class="adp-fact-label">Cek otomatis</div>
                                <div class="adp-fact-value">
                                    @if($application->precheck_passed)
                                        <span class="badge badge-success">Lolos</span>
                                    @else
                                        <span class="badge badge-warning">Ada syarat belum terpenuhi</span>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <section class="panel">
                    <div class="panel-header"><h2 class="panel-title">Rencana jangka panjang</h2></div>
                    <div class="panel-body">
                        <p class="adp-text">{{ $application->long_term_plan ?: 'Tidak diisi.' }}</p>
                        @if(!empty($answers))
                            <div class="adp-facts" style="margin-top: 16px;">
                                @foreach($answers as $key => $value)
                                    <div>
                                        <div class="adp-fact-label">{{ \Illuminate\Support\Str::headline((string) $key) }}</div>
                                        <div class="adp-fact-value">{{ is_bool($value) ? ($value ? 'Ya' : 'Tidak') : (is_scalar($value) ? $value : json_encode($value)) }}</div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </section>

                <section class="panel">
                    <div class="panel-header"><h2 class="panel-title">Foto tempat tinggal</h2></div>
                    <div class="panel-body">
                        @if($housingMediaId)
                            <a href="/admin/adoption/media/{{ $housingMediaId }}" target="_blank" rel="noopener">
                                <img class="adp-photo" src="/admin/adoption/media/{{ $housingMediaId }}" alt="Foto tempat tinggal pemohon">
                            </a>
                            <p class="adp-hint">Foto privat. Jangan dibagikan di luar panel ini.</p>
                        @else
                            <p class="panel-sub">Pemohon tidak melampirkan foto.</p>
                        @endif
                    </div>
                </section>
            </div>

            <div>
                <section class="panel adp-decision">
                    <div class="panel-header"><h2 class="panel-title">Keputusan</h2></div>
                    <div class="panel-body">
                        @if($isOpen)
                            <form method="POST" action="/admin/adoption/applications/{{ $application->id }}/decision">
                                @csrf
                                <label for="reason">Alasan atau catatan untuk pemohon</label>
                                <textarea id="reason" name="reason" required maxlength="1000" class="textarea-control" placeholder="Contoh: Lampirkan surat izin tertulis dari pemilik kos.">{{ old('reason') }}</textarea>
                                <p class="adp-hint">Catatan ini terlihat oleh pemohon. Persetujuan berlaku 30 hari dan belum membuat adopsi aktif.</p>
                                <div class="adp-decision-actions">
                                    @if($canApprove)
                                        <button type="submit" name="decision" value="APPROVE" class="btn btn-success">Setujui</button>
                                    @endif
                                    @if($canReview)
                                        <button type="submit" name="decision" value="REQUEST_CHANGES" class="btn btn-neutral">Minta revisi</button>
                                        <button type="submit" name="decision" value="REJECT" class="btn btn-danger" onclick="return confirm('Tolak pengajuan ini?');">Tolak</button>
                                    @endif
                                </div>
                            </form>
                        @else
                            <p class="panel-sub">Pengajuan ini sudah diputuskan{{ $application->reviewer ? ' oleh ' . $application->reviewer->name : '' }}.</p>
                            @if($application->review_note)
                                <p class="adp-text" style="margin-top: 10px;">{{ $application->review_note }}</p>
                            @endif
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
