<?php
/**
 * @file classes/QualityStats.php
 *
 * Copyright (c) 2026 Veracity
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class QualityStats
 * @brief What the Veracity checks say about the submissions a journal received in a timeframe.
 *
 * Submissions count from the date they were submitted. Each one counts once, with its
 * latest completed check, so that running a check again does not weigh on the averages.
 */

namespace APP\plugins\generic\veracity\classes;

use APP\plugins\generic\veracity\VeracityPlugin;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use PKP\facades\Locale;

class QualityStats
{
    public function __construct(private VeracityPlugin $plugin)
    {
    }

    /**
     * Statistics for the submissions received from $dateStart to $dateEnd, both included.
     *
     * @param string|null $dateStart Y-m-d, null for no limit
     * @param string|null $dateEnd Y-m-d, null for no limit
     * @return array summary: see summarize(), plus labels, a list of {label, count};
     *               months: one summary per month, most recent first, plus label and checksSent;
     *               submissions: the submissions with a completed check, lowest score first;
     *               pending: number of checks of the journal whose result is not known yet
     */
    public function getStats(int $contextId, ?string $dateStart, ?string $dateEnd): array
    {
        $checks = (new CheckLog($this->plugin))->getChecks($contextId);
        $results = $this->resultBySubmission($checks);
        $received = $this->receivedSubmissions($contextId, $dateStart, $dateEnd);
        $completed = array_filter(
            array_intersect_key($results, $received),
            fn (array $result) => $result['status'] === CheckLog::STATUS_COMPLETED
        );

        $labels = array_count_values(array_filter(array_column($completed, 'score_label')));
        arsort($labels);

        return [
            'summary' => array_merge($this->summarize($received, $results), [
                'labels' => array_map(
                    fn (string $label, int $count) => ['label' => $label, 'count' => $count],
                    array_map('strval', array_keys($labels)),
                    array_values($labels)
                ),
            ]),
            'months' => $this->monthRows($received, $results, $this->sentByMonth($checks, $dateStart, $dateEnd)),
            'submissions' => $this->submissionRows($received, $completed),
            'pending' => count(array_filter($checks, fn (array $check) => $check['result'] === null)),
        ];
    }

    /**
     * The submissions received in each month of the current year, for the graph.
     *
     * @return array{year: int, months: array} months has January to December, each as
     *               {label, summary}; summary is null for the months to come, see summarize()
     */
    public function getCurrentYear(int $contextId): array
    {
        $year = (int) date('Y');
        $results = $this->resultBySubmission((new CheckLog($this->plugin))->getChecks($contextId));
        $receivedByMonth = $this->groupByMonth($this->receivedSubmissions($contextId, "{$year}-01-01", "{$year}-12-31"));

        $months = [];
        foreach (range(1, 12) as $number) {
            $month = Carbon::create($year, $number);
            $months[] = [
                'label' => $month->locale(Locale::getLocale())->translatedFormat('M'),
                'summary' => $month->isFuture()
                    ? null
                    : $this->summarize($receivedByMonth[$month->format('Y-m')] ?? [], $results),
            ];
        }

        return ['year' => $year, 'months' => $months];
    }

    /**
     * The result to count for each submission: its latest completed check or, when none
     * completed, a failed one.
     *
     * @return array<int, array> Results by submission ID
     */
    private function resultBySubmission(array $checks): array
    {
        $checks = array_filter($checks, fn (array $check) => $check['result'] !== null);
        uasort($checks, fn (array $a, array $b) => strtotime($a['sent_at']) <=> strtotime($b['sent_at']));

        $results = [];
        foreach ($checks as $check) {
            if ($check['result']['status'] === CheckLog::STATUS_COMPLETED || !isset($results[$check['submission_id']])) {
                $results[$check['submission_id']] = $check['result'];
            }
        }

        return $results;
    }

    /**
     * The date each submission was received, leaving out those the author has not finished.
     *
     * @return array<int, string> Dates (Y-m-d H:i:s) by submission ID
     */
    private function receivedSubmissions(int $contextId, ?string $dateStart, ?string $dateEnd): array
    {
        return DB::table('submissions')
            ->where('context_id', $contextId)
            ->where('submission_progress', '')
            ->whereNotNull('date_submitted')
            ->when($dateStart, fn ($query) => $query->where('date_submitted', '>=', "{$dateStart} 00:00:00"))
            ->when($dateEnd, fn ($query) => $query->where('date_submitted', '<=', "{$dateEnd} 23:59:59"))
            ->pluck('date_submitted', 'submission_id')
            ->all();
    }

    /**
     * The number of checks sent in the timeframe, by month (Y-m), re-runs included.
     */
    private function sentByMonth(array $checks, ?string $dateStart, ?string $dateEnd): array
    {
        $dates = array_filter(
            array_map(fn (array $check) => substr($check['sent_at'], 0, 10), $checks),
            fn (string $date) => (!$dateStart || $date >= $dateStart) && (!$dateEnd || $date <= $dateEnd)
        );

        return array_count_values(array_map(fn (string $date) => substr($date, 0, 7), $dates));
    }

    /**
     * Totals and averages for a set of received submissions.
     *
     * The percentage of sources found is over all references, so that a submission
     * with many references weighs more than one with few.
     *
     * @param array<int, string> $received Submissions to summarize, by ID
     * @param array<int, array> $results Results by submission ID
     * @return array{received: int, checked: int, failed: int, averageScore: ?float, averageIssues: ?float, references: int, sourcesFoundPercentage: ?float}
     *               averages are null when there is nothing to average
     */
    private function summarize(array $received, array $results): array
    {
        $results = array_intersect_key($results, $received);
        $completed = array_filter($results, fn (array $result) => $result['status'] === CheckLog::STATUS_COMPLETED);
        $scores = array_filter(array_column($completed, 'overall_score'), 'is_numeric');
        $references = array_sum(array_column($completed, 'references'));

        return [
            'received' => count($received),
            'checked' => count($completed),
            'failed' => count($results) - count($completed),
            'averageScore' => $scores ? round(array_sum($scores) / count($scores), 1) : null,
            'averageIssues' => $completed ? round(array_sum(array_column($completed, 'issues')) / count($completed), 1) : null,
            'references' => $references,
            'sourcesFoundPercentage' => $references
                ? round(array_sum(array_column($completed, 'sources_found')) / $references * 100, 1)
                : null,
        ];
    }

    /**
     * Submissions grouped by the month (Y-m) they were received in.
     *
     * @param array<int, string> $received Dates by submission ID
     * @return array<string, array<int, string>>
     */
    private function groupByMonth(array $received): array
    {
        $receivedByMonth = [];
        foreach ($received as $submissionId => $date) {
            $receivedByMonth[substr($date, 0, 7)][$submissionId] = $date;
        }

        return $receivedByMonth;
    }

    /**
     * One summary per month, from the latest month with activity back to the first.
     */
    private function monthRows(array $received, array $results, array $sentByMonth): array
    {
        $receivedByMonth = $this->groupByMonth($received);
        $checkedMonths = array_map(
            fn (string $date) => substr($date, 0, 7),
            array_intersect_key($received, $results)
        );
        $activeMonths = array_merge(array_values($checkedMonths), array_keys($sentByMonth));
        if (!$activeMonths) {
            return [];
        }

        $rows = [];
        $first = Carbon::parse(min($activeMonths) . '-01');
        for ($month = Carbon::parse(max($activeMonths) . '-01'); $month >= $first; $month = $month->copy()->subMonth()) {
            $key = $month->format('Y-m');
            $rows[] = array_merge($this->summarize($receivedByMonth[$key] ?? [], $results), [
                'label' => $month->locale(Locale::getLocale())->translatedFormat('F Y'),
                'checksSent' => $sentByMonth[$key] ?? 0,
            ]);
        }

        return $rows;
    }

    /**
     * The submissions with a completed check, lowest score first and those without a score last.
     *
     * @param array<int, string> $received
     * @param array<int, array> $completed Results by submission ID
     */
    private function submissionRows(array $received, array $completed): array
    {
        $titles = DB::table('submissions AS s')
            ->join('publication_settings AS ps', function ($join) {
                $join->on('ps.publication_id', '=', 's.current_publication_id')
                    ->on('ps.locale', '=', 's.locale')
                    ->where('ps.setting_name', 'title');
            })
            ->whereIn('s.submission_id', array_keys($completed))
            ->pluck('ps.setting_value', 's.submission_id');

        $rows = [];
        foreach ($completed as $submissionId => $result) {
            $rows[] = [
                'id' => $submissionId,
                'title' => html_entity_decode(strip_tags((string) ($titles[$submissionId] ?? '')), ENT_QUOTES),
                'dateReceived' => substr($received[$submissionId], 0, 10),
                'score' => $result['overall_score'],
                'scoreLabel' => $result['score_label'],
                'issues' => $result['issues'],
                'references' => $result['references'],
                'sourcesFoundPercentage' => $result['references']
                    ? round($result['sources_found'] / $result['references'] * 100, 1)
                    : null,
            ];
        }

        usort($rows, fn (array $a, array $b) => [$a['score'] === null, $a['score'], $b['id']] <=> [$b['score'] === null, $b['score'], $a['id']]);

        return $rows;
    }
}
