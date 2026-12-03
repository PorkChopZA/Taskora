<?php

namespace App\Support;

use App\Enums\Report;
use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use App\Models\Swimlane;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * One client report (ADR-32) with its filters from the query string. The page and the CSV download read the same
 * cards from query(). Only active boards the viewer can see are included (ADR-30); dates are the viewer's local
 * dates (ADR-10).
 *
 * - Completed cards: cards in their board's Done swimlane (ADR-29), archived ones included, completed (entered Done)
 *   within the date range. Newest first.
 * - Open cards: active cards in an active swimlane that isn't their board's Done swimlane. Longest in their
 *   swimlane first.
 */
class CardReport
{
    public const PER_PAGE = 50;

    /**
     * The Completed cards report starts with this many days, today included.
     */
    public const DEFAULT_DAYS = 30;

    /**
     * Characters that make a spreadsheet read a cell as a formula. Cells starting with one get a leading quote.
     */
    private const FORMULA_PREFIXES = ['=', '+', '-', '@', "\t", "\r"];

    /**
     * @param  Collection<int, Board>  $boards
     * @param  Collection<int, Swimlane>  $swimlanes
     */
    public function __construct(
        public readonly Client $client,
        public readonly User $viewer,
        public readonly Report $report,
        public readonly Collection $boards,
        public readonly ?Board $board,
        public readonly Collection $swimlanes,
        public readonly ?Swimlane $swimlane,
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
    ) {}

    /**
     * Read the filters: board (one of the viewer's active boards), swimlane (Open cards, an active swimlane of
     * that board), and from and to (Completed cards, Y-m-d dates). Anything unknown falls back to the default.
     */
    public static function fromRequest(Request $request, Client $client, Report $report): self
    {
        $viewer = $request->user();
        $boards = $client->boards()->active()->visibleTo($viewer)->orderBy('name')->get();
        $boardId = (string) $request->query('board');
        $board = Str::isUuid($boardId) ? $boards->firstWhere('id', $boardId) : null;

        $swimlanes = $report === Report::Open && $board !== null
            ? $board->swimlanes()->active()->where('id', '!=', $board->done_swimlane_id ?? '')->orderBy('position')->get()
            : collect();
        $swimlaneId = (string) $request->query('swimlane');
        $swimlane = Str::isUuid($swimlaneId) ? $swimlanes->firstWhere('id', $swimlaneId) : null;

        $today = $viewer->localToday();
        $from = self::localDate($request->query('from'), $viewer) ?? $today->subDays(self::DEFAULT_DAYS - 1);
        $to = self::localDate($request->query('to'), $viewer) ?? $today;

        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }

        return new self($client, $viewer, $report, $boards, $board, $swimlanes, $swimlane, $from, $to);
    }

    /**
     * The report's cards, in order, with what the rows show.
     *
     * @return Builder<Card>
     */
    public function query(): Builder
    {
        $query = $this->client->cards()->getQuery()
            ->whereIn('board_id', $this->board ? [$this->board->getKey()] : $this->boards->modelKeys())
            ->with(['board', 'swimlane', 'assignees']);

        if ($this->report === Report::Completed) {
            return $query->done()
                ->whereBetween('swimlane_entered_at', [$this->from->utc(), $this->to->endOfDay()->utc()])
                ->orderByDesc('swimlane_entered_at')
                ->orderBy('number');
        }

        return $query->active()
            ->notDone()
            ->whereHas('swimlane', fn (Builder $swimlane) => $swimlane->active())
            ->when($this->swimlane, fn (Builder $cards) => $cards->where('swimlane_id', $this->swimlane->getKey()))
            ->orderBy('swimlane_entered_at')
            ->orderBy('number');
    }

    /**
     * The filters as query parameters, for links to the CSV download and between pages.
     *
     * @return array<string, string>
     */
    public function parameters(): array
    {
        return array_filter([
            'board' => $this->board?->getKey(),
            'swimlane' => $this->swimlane?->getKey(),
            'from' => $this->report === Report::Completed ? $this->from->toDateString() : null,
            'to' => $this->report === Report::Completed ? $this->to->toDateString() : null,
        ]);
    }

    /**
     * When the card entered its swimlane: the completed time in the Completed cards report. Cards from before the
     * column existed and missed by the backfill fall back to their created time.
     */
    public static function enteredAt(Card $card): CarbonInterface
    {
        return $card->swimlane_entered_at ?? $card->created_at;
    }

    /**
     * How long the card was open: from being created to entering its swimlane (both reports).
     */
    public static function secondsOpen(Card $card): int
    {
        return max(0, (int) $card->created_at->diffInSeconds(self::enteredAt($card)));
    }

    /**
     * A duration for people: "45 min", "5 h" or "3 d 4 h".
     */
    public static function duration(int $seconds): string
    {
        if ($seconds < 3600) {
            return intdiv($seconds, 60).' min';
        }

        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);

        return $days === 0 ? "{$hours} h" : "{$days} d {$hours} h";
    }

    public static function assigneeNames(Card $card): string
    {
        return $card->assignees->isEmpty() ? 'Unassigned' : $card->assignees->pluck('name')->join(', ');
    }

    /**
     * The CSV's first row. Times are in the viewer's time zone, which the headings name.
     *
     * @return list<string>
     */
    public function csvHeadings(): array
    {
        $zone = $this->viewer->timezone;

        return $this->report === Report::Completed
            ? ['Card ID', 'Title', 'Board', 'Assigned to', "Created ({$zone})", "Completed ({$zone})", 'Open for', 'Open for (days)']
            : ['Card ID', 'Title', 'Board', 'Assigned to', "Created ({$zone})", 'Swimlane', "In swimlane since ({$zone})", 'Open for', 'Open for (days)'];
    }

    /**
     * One card as a CSV row, in the order of csvHeadings().
     *
     * @return list<string|int>
     */
    public function csvRow(Card $card): array
    {
        $seconds = self::secondsOpen($card);
        $created = $this->viewer->localTime($card->created_at)->format('Y-m-d H:i');
        $entered = $this->viewer->localTime(self::enteredAt($card))->format('Y-m-d H:i');

        $row = $this->report === Report::Completed
            ? [$card->number, $card->title, $card->board->name, self::assigneeNames($card), $created, $entered]
            : [$card->number, $card->title, $card->board->name, self::assigneeNames($card), $created, $card->swimlane->name, $entered];

        $row[] = self::duration($seconds);
        $row[] = number_format($seconds / 86400, 2, '.', '');

        return array_map(fn (string|int $cell): string|int => is_string($cell) && Str::startsWith($cell, self::FORMULA_PREFIXES) ? "'".$cell : $cell, $row);
    }

    /**
     * A Y-m-d date in the viewer's time zone, or null when the value isn't one.
     */
    private static function localDate(mixed $value, User $viewer): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, $viewer->timezone);

        return $date !== false && $date->toDateString() === $value ? $date : null;
    }
}
