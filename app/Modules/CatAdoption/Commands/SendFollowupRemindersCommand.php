<?php

namespace App\Modules\CatAdoption\Commands;

use App\Modules\CatAdoption\Mail\FollowupReminderMail;
use App\Modules\CatAdoption\Models\Adoption;
use App\Modules\CatAdoption\Models\AdoptionFollowup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * ADP-14: email pengingat follow-up PENDING pada adopsi ACTIVE, di hari jatuh tempo dan 3 hari setelahnya.
 * Waktu kirim dicatat hanya bila berhasil; yang gagal dicoba lagi pada jalan berikutnya.
 */
class SendFollowupRemindersCommand extends Command
{
    public const SECOND_REMINDER_DAYS = 3;

    protected $signature = 'adoption:send-followup-reminders';

    protected $description = 'Kirim email pengingat follow-up adopsi (hari jatuh tempo dan hari ke-3).';

    public function handle(): int
    {
        $today = now()->startOfDay();
        $sent = 0;
        $failed = 0;

        AdoptionFollowup::query()
            ->where('status', AdoptionFollowup::STATUS_PENDING)
            ->where('due_at', '<', $today->copy()->addDay())
            ->whereHas('adoption', fn ($q) => $q->where('status', Adoption::STATUS_ACTIVE))
            ->where(fn ($q) => $q->whereNull('reminder_due_sent_at')->orWhereNull('reminder_day3_sent_at'))
            ->with(['adoption.adopter:id,name,email', 'adoption.cat:id,name'])
            ->chunkById(100, function ($followups) use ($today, &$sent, &$failed) {
                foreach ($followups as $followup) {
                    $daysLate = (int) $followup->due_at->copy()->startOfDay()->diffInDays($today);
                    // Terlewat beberapa hari: kirim pengingat terbaru saja, bukan keduanya sekaligus.
                    $second = $daysLate >= self::SECOND_REMINDER_DAYS;
                    $column = $second ? 'reminder_day3_sent_at' : 'reminder_due_sent_at';
                    if ($followup->{$column} !== null) {
                        continue;
                    }

                    try {
                        Mail::to($followup->adoption->adopter->email)->send(new FollowupReminderMail($followup, $second));
                        $followup->update([$column => now()]);
                        $sent++;
                    } catch (Throwable $e) {
                        report($e);
                        $failed++;
                    }
                }
            });

        $this->info("Pengingat follow-up: {$sent} terkirim, {$failed} gagal.");

        return self::SUCCESS;
    }
}
