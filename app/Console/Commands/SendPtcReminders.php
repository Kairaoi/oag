<?php

namespace App\Console\Commands;

use App\Models\OAG\Crime\CourtHearing;
use App\Notifications\PtcReminder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/** Began with PTCs only; the name stays because the schedule uses it. */
class SendPtcReminders extends Command
{
    /** Remind the lawyer this many days before a hearing. */
    public const DAYS_BEFORE = 3;

    protected $signature = 'hearings:remind-ptc';

    protected $description = 'Remind each assigned lawyer of a PTC or other court hearing in the next ' . self::DAYS_BEFORE . ' days';

    public function handle(): int
    {
        // The app runs on UTC; the court's "today" is Tarawa's.
        $today = now('Pacific/Tarawa');

        // A window, not one exact day, so a hearing recorded late or a day the
        // server was off still gets its reminder.
        $hearings = CourtHearing::with('case.lawyer')
            ->where('is_completed', false)
            ->whereBetween('hearing_date', [$today->toDateString(), $today->copy()->addDays(self::DAYS_BEFORE)->toDateString()])
            ->whereHas('case', fn ($q) => $q->whereNotIn('status', ['closed', 'rejected']))
            ->get();

        $sent = 0;
        foreach ($hearings as $hearing) {
            $lawyer = $hearing->case->lawyer;
            if (!$lawyer || (int) $hearing->reminded_lawyer_id === (int) $lawyer->id) {
                continue;
            }

            try {
                $lawyer->notifyNow(new PtcReminder($hearing), ['database']);
            } catch (\Throwable $e) {
                // Not marked as reminded, so the next run tries again.
                Log::warning('Hearing reminder failed', ['hearing_id' => $hearing->id, 'error' => $e->getMessage()]);
                continue;
            }
            $hearing->update(['reminded_lawyer_id' => $lawyer->id]);
            $sent++;

            try {
                $lawyer->notifyNow(new PtcReminder($hearing), ['mail']);
            } catch (\Throwable $e) {
                Log::warning('Hearing reminder email failed', ['hearing_id' => $hearing->id, 'error' => $e->getMessage()]);
            }
        }

        $this->info("{$sent} hearing reminder(s) sent.");

        return self::SUCCESS;
    }
}
