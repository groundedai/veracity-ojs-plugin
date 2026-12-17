<?php
/**
 * @file classes/UsageTracker.php
 *
 * Copyright (c) 2026 Veracity
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class UsageTracker
 * @brief Counts the checks each journal has sent to the Veracity API, against its quota.
 *
 * The Veracity API does not report usage, so the plugin counts the checks in its own
 * log: each one the API accepted, re-runs included.
 */

namespace APP\plugins\generic\veracity\classes;

use APP\plugins\generic\veracity\VeracityPlugin;

class UsageTracker
{
    /** Share of the yearly quota, in percent, from which the journal is warned */
    public const WARNING_PERCENTAGE = 80;

    public function __construct(private VeracityPlugin $plugin)
    {
    }

    /**
     * The journal's usage: this calendar year, since the start, and for each year.
     *
     * @return array{thisYear: int, allTime: int, years: array<int, int>, quota: ?int, remaining: ?int, warning: ?array}
     *               quota and remaining are null when the journal has not set a quota;
     *               warning is described in getWarning();
     *               years has one count per year, from the current year back to the
     *               year of the first check, 0 included
     */
    public function getUsage(int $contextId): array
    {
        $sentYears = array_map(
            fn (array $check) => (int) substr($check['sent_at'], 0, 4),
            (new CheckLog($this->plugin))->getChecks($contextId)
        );
        $countByYear = array_count_values($sentYears);
        $currentYear = (int) date('Y');

        $years = [];
        foreach (range($currentYear, min([$currentYear, ...array_values($sentYears)])) as $year) {
            $years[$year] = $countByYear[$year] ?? 0;
        }

        $quota = (int) $this->plugin->getSetting($contextId, Constants::YEARLY_QUOTA) ?: null;

        return [
            'thisYear' => $years[$currentYear],
            'allTime' => count($sentYears),
            'years' => $years,
            'quota' => $quota,
            'remaining' => $quota ? max(0, $quota - $years[$currentYear]) : null,
            'warning' => $quota ? $this->getWarning($years[$currentYear], $quota) : null,
        ];
    }

    /**
     * The warning to show for a number of checks sent this year, if any.
     *
     * It is only a warning: checks are still sent once the quota is reached.
     *
     * @return array{status: string, message: string}|null status is near from
     *               WARNING_PERCENTAGE of the quota and reached from all of it;
     *               null below that
     */
    private function getWarning(int $used, int $quota): ?array
    {
        if ($used * 100 < $quota * self::WARNING_PERCENTAGE) {
            return null;
        }

        $status = $used >= $quota ? 'reached' : 'near';

        return [
            'status' => $status,
            'message' => __("plugins.generic.veracity.usage.warning.{$status}", ['used' => $used, 'quota' => $quota]),
        ];
    }
}
