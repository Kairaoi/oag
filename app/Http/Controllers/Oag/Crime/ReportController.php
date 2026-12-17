<?php

namespace App\Http\Controllers\Oag\Crime;

use App\Http\Controllers\Controller;
use App\Support\CrimeAccess;
use App\Support\CrimeReports;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function index()
    {
        $reports = $this->reports();

        return view('oag.crime.reports.index', [
            'headline' => $reports->headline(),
            'groups' => collect(CrimeReports::REPORTS)->groupBy(fn ($r) => $r[4], true),
            'ownOnly' => $this->ownOnly(),
        ]);
    }

    public function show(Request $request, string $key)
    {
        $reports = $this->reports();

        // Old links used a number for each report.
        if (!isset(CrimeReports::REPORTS[$key])) {
            return redirect()->route('crime.reports.index');
        }

        $filters = $this->filters($request);
        $report = $reports->run($key, $filters);
        [$title, $description, , $dateBasis] = CrimeReports::REPORTS[$key];

        if ($request->query('export') === 'csv') {
            return $this->csv($title, $report);
        }

        return view('oag.crime.reports.show', [
            'key' => $key,
            'title' => $title,
            'description' => $description,
            'dateBasis' => $dateBasis,
            'report' => $report,
            'filters' => $filters,
            'options' => $reports->options(),
            'periods' => $this->periods(),
            'ownOnly' => $this->ownOnly(),
        ]);
    }

    /** Reports name victims and accused, so they are for the criminal division only. */
    private function reports(): CrimeReports
    {
        abort_unless(CrimeAccess::allowed(auth()->user()), 403);

        return app(CrimeReports::class);
    }

    /** The same rule as every other criminal page: a lawyer without the Division's duties sees only their own cases. */
    private function ownOnly(): bool
    {
        return CrimeAccess::ownOnly(auth()->user());
    }

    private function filters(Request $request): array
    {
        $text = fn ($name) => is_string($request->query($name)) ? trim($request->query($name)) : '';
        $date = fn ($name) => Carbon::hasFormat($text($name), 'Y-m-d') ? $text($name) : '';
        [$from, $to] = [$date('from'), $date('to')];
        if ($from && $to && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [
            'from' => $from,
            'to' => $to,
            'island' => $text('island'),
            'lawyer' => $text('lawyer'),
            'state' => in_array($text('state'), ['open', 'closed'], true) ? $text('state') : '',
        ];
    }

    private function periods(): array
    {
        $today = now('Pacific/Tarawa');
        $range = fn ($start, $end) => ['from' => $start->toDateString(), 'to' => $end->toDateString()];
        $lastMonth = $today->copy()->subMonthNoOverflow();
        $lastYear = $today->copy()->subYearNoOverflow();

        return [
            'All dates' => ['from' => '', 'to' => ''],
            'This month' => $range($today->copy()->startOfMonth(), $today->copy()->endOfMonth()),
            'Last month' => $range($lastMonth->copy()->startOfMonth(), $lastMonth->copy()->endOfMonth()),
            'This quarter' => $range($today->copy()->startOfQuarter(), $today->copy()->endOfQuarter()),
            'This year' => $range($today->copy()->startOfYear(), $today->copy()->endOfYear()),
            'Last year' => $range($lastYear->copy()->startOfYear(), $lastYear->copy()->endOfYear()),
        ];
    }

    private function csv(string $title, array $report)
    {
        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads accents and dashes correctly
            fputcsv($out, array_values($report['columns']), ',', '"', '');
            foreach ($report['rows'] as $row) {
                fputcsv($out, array_map(function ($column) use ($row) {
                    $value = (string) ($row[$column] ?? '');

                    // Typed-in text must not run as an Excel formula.
                    return preg_match('/^[=+\-@\t\r]/', $value) && !is_numeric($value) ? "'" . $value : $value;
                }, array_keys($report['columns'])), ',', '"', '');
            }
            fclose($out);
        }, str($title)->slug() . '-' . now('Pacific/Tarawa')->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
