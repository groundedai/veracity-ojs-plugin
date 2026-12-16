<?php
/**
 * @file classes/UsageTracker.php
 *
 * Copyright (c) 2026 Veracity
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class UsageTracker
 * @brief Counts the checks each journal has sent to the Veracity API.
 *
 * The Veracity API does not report usage, so the plugin keeps its own count: one
 * plugin setting per check the API accepted, named after its transaction ID and
 * holding the date it was sent. Running a check again is a new transaction, so it
 * counts again; a file the API rejected has no transaction, so it does not count.
 */

namespace APP\plugins\generic\veracity\classes;

use APP\plugins\generic\veracity\VeracityPlugin;
use PKP\db\DAORegistry;

class UsageTracker
{
    public function __construct(private VeracityPlugin $plugin)
    {
    }

    /**
     * Record a check that the Veracity API accepted.
     */
    public function record(int $contextId, string $transactionId): void
    {
        $this->plugin->updateSetting($contextId, Constants::VERACITY_USAGE_PREFIX . $transactionId, date('c'));
    }

    /**
     * The journal's usage: this calendar year, since the start, and for each year.
     *
     * @return array{thisYear: int, allTime: int, years: array<int, int>}
     *               years has one count per year, most recent first, from the current
     *               year back to the year of the first check, 0 included
     */
    public function getUsage(int $contextId): array
    {
        $sentYears = array_map(fn (string $date) => (int) substr($date, 0, 4), $this->sentDates($contextId));
        $countByYear = array_count_values($sentYears);
        $currentYear = (int) date('Y');

        $years = [];
        foreach (range($currentYear, min([$currentYear, ...array_values($sentYears)])) as $year) {
            $years[$year] = $countByYear[$year] ?? 0;
        }

        return [
            'thisYear' => $years[$currentYear],
            'allTime' => count($sentYears),
            'years' => $years,
        ];
    }

    /**
     * The date each of the journal's checks was sent, by transaction ID.
     *
     * Checks sent before usage was recorded are taken from the file mappings. Those
     * only keep the latest check of each file, so earlier runs of a file are missing.
     *
     * @return array<string, string> ISO 8601 dates
     */
    private function sentDates(int $contextId): array
    {
        /** @var \PKP\plugins\PluginSettingsDAO $pluginSettingsDao */
        $pluginSettingsDao = DAORegistry::getDAO('PluginSettingsDAO');

        $dates = [];
        foreach ($pluginSettingsDao->getPluginSettings($contextId, $this->plugin->getName()) as $name => $value) {
            if (str_starts_with($name, Constants::VERACITY_USAGE_PREFIX)) {
                $dates[substr($name, strlen(Constants::VERACITY_USAGE_PREFIX))] = (string) $value;
            } elseif (str_starts_with($name, Constants::VERACITY_FILE_MAP_PREFIX)) {
                $mapping = json_decode((string) $value, true);
                if (!empty($mapping['transaction_id']) && !empty($mapping['timestamp'])) {
                    $dates[$mapping['transaction_id']] ??= $mapping['timestamp'];
                }
            }
        }

        return $dates;
    }
}
