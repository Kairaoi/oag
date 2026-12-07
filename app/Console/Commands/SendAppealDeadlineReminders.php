<?php

namespace App\Console\Commands;

use App\Models\OAG\Crime\CourtCase;
use App\Models\User;
use App\Notifications\AppealNeedsAction;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use Illuminate\Console\Command;

class SendAppealDeadlineReminders extends Command
{
    /** Remind this many days before the last day to appeal. */
    public const DAYS_BEFORE = 7;

    protected $signature = 'appeals:remind-deadline';

    protected $description = 'Remind the AG, DPP and lawyer of lost cases whose last day to appeal is in the next ' . self::DAYS_BEFORE . ' days';

    public function handle(CriminalCaseRepository $cases): int
    {
        $sent = 0;
        $lost = $cases->getForDataTable()->unique('id')->filter(fn ($r) => $r->appeal_deadline && $r->case_status === 'Judgment — Lost');
        foreach ($lost as $row) {
            $judgment = CourtCase::with('case')->find($row->latest_judged_court_case_id);
            $deadline = $judgment?->lastDayToAppeal();
            $left = $deadline ? CourtCase::daysLeft($deadline) : -1;
            if ($left < 0 || $left > self::DAYS_BEFORE || $judgment->appeal_reminded_for?->isSameDay($deadline)) {
                continue;
            }

            // Marked first: a failed email must not repeat the reminder every day.
            $judgment->update(['appeal_reminded_for' => $deadline->toDateString()]);
            AppealNeedsAction::send(
                User::role(['ag', 'dpp'])->get()->merge(User::whereKey($row->lawyer_id)->get()),
                $judgment->case,
                'Last day for the OAG to appeal is ' . $deadline->format('j M Y'),
                route('crime.criminalCase.show', $row->id)
            );
            $sent++;
        }

        $this->info("{$sent} appeal deadline reminder(s) sent.");

        return self::SUCCESS;
    }
}
