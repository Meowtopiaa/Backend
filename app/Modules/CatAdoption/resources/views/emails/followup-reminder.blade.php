Halo {{ $followup->adoption->adopter->name }},

@if ($overdue)
Follow-up periode {{ $followup->period_no }} untuk {{ $followup->adoption->cat->name }} jatuh tempo pada {{ $followup->due_at->translatedFormat('j F Y') }} dan belum kami terima.
@else
Hari ini ({{ $followup->due_at->translatedFormat('j F Y') }}) jadwal follow-up periode {{ $followup->period_no }} untuk {{ $followup->adoption->cat->name }}.
@endif

Buka aplikasi Meowtopia, pilih Kucing Saya, lalu kirim foto dari kamera aplikasi beserta kondisi dan kendala kucing. Follow-up yang terlambat tetap diterima.

Terima kasih sudah merawat {{ $followup->adoption->cat->name }}.

Tim Adopsi Meowtopia
