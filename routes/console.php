<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Adopt Feeding Spot (Acumalaka) Scheduled Jobs (CRON)
|--------------------------------------------------------------------------
| 1. Menutup sesi pemberian makan yang melewati batas waktu (tiap 5 menit).
| 2. Memperbarui statistik & heatmap harian 24 jam tepat pukul 00:00 WIB.
| 3. Membersihkan foto bukti pakan yang melewati masa retensi (tiap 02:00 WIB).
*/
Schedule::command('feeding:expire-sessions')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::command('feeding:refresh-aggregates')
    ->dailyAt('00:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();

Schedule::command('feeding:cleanup-retention')
    ->dailyAt('02:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();

/*
|--------------------------------------------------------------------------
| Emergency Incident Reporting (Optimind) Scheduled Jobs (CRON)
|--------------------------------------------------------------------------
| Mengembalikan tawaran tugas relawan yang tidak direspons dalam 15 menit
| kembali ke antrean WAITING_ASSIGNMENT.
*/
Schedule::command('incident:expire-offers')
    ->everyMinute()
    ->withoutOverlapping();
