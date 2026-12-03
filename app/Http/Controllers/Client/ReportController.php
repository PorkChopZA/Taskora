<?php

namespace App\Http\Controllers\Client;

use App\Enums\Report;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Support\CardReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The client's reports (ADR-32): the list of reports the viewer may open, each report as a page, and the same rows
 * as a CSV download. Client and platform administrators open every report; members only those they were given.
 */
class ReportController extends Controller
{
    public function index(Request $request, Client $client): View
    {
        $reports = self::reportsFor($client);
        abort_if($reports === [], 403);

        return view('client.reports.index', [
            'client' => $client,
            'reports' => $reports,
        ]);
    }

    public function show(Request $request, Client $client, Report $report): View
    {
        Gate::authorize('view-report', [$client, $report]);

        $cardReport = CardReport::fromRequest($request, $client, $report);

        return view('client.reports.show', [
            'client' => $client,
            'report' => $report,
            'reports' => self::reportsFor($client),
            'cardReport' => $cardReport,
            'cards' => $cardReport->query()->paginate(CardReport::PER_PAGE)->withQueryString(),
        ]);
    }

    public function download(Request $request, Client $client, Report $report): StreamedResponse
    {
        Gate::authorize('view-report', [$client, $report]);

        $cardReport = CardReport::fromRequest($request, $client, $report);
        $filename = $client->slug.'-'.$report->value.'-cards-'.$request->user()->localToday()->toDateString().'.csv';

        return response()->streamDownload(function () use ($cardReport): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, $cardReport->csvHeadings(), escape: '');

            foreach ($cardReport->query()->lazy(500) as $card) {
                fputcsv($output, $cardReport->csvRow($card), escape: '');
            }

            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * The reports the signed-in user may open in the client.
     *
     * @return list<Report>
     */
    public static function reportsFor(Client $client): array
    {
        return array_values(array_filter(Report::cases(), fn (Report $report): bool => Gate::allows('view-report', [$client, $report])));
    }
}
