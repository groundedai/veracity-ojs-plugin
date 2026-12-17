<?php
/**
 * @file classes/CheckLog.php
 *
 * Copyright (c) 2026 Veracity
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class CheckLog
 * @brief The checks each journal has sent to the Veracity API, with their results.
 *
 * Each check the API accepted is one plugin setting, named after its transaction ID
 * and holding {submission_id, sent_at, result}. Running a check again is a new
 * transaction, so a new entry; a file the API rejected has no transaction, so none.
 *
 * result is null until it is known, then {status: failed} or {status: completed,
 * overall_score, score_label, issues, references, sources_found}.
 */

namespace APP\plugins\generic\veracity\classes;

use APP\plugins\generic\veracity\VeracityPlugin;
use PKP\db\DAORegistry;

class CheckLog
{
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';

    public function __construct(private VeracityPlugin $plugin)
    {
    }

    /**
     * Add a check that the Veracity API accepted.
     */
    public function add(int $contextId, int $submissionId, string $transactionId): void
    {
        $this->store($contextId, $transactionId, [
            'submission_id' => $submissionId,
            'sent_at' => date('c'),
            'result' => null,
        ]);
    }

    /**
     * Store the result of a check, unless it is already stored.
     *
     * @param array $check The check, as returned by getChecks()
     * @param array $result See the class description
     */
    public function saveResult(int $contextId, string $transactionId, array $check, array $result): void
    {
        if ($check['result'] !== $result) {
            $this->store($contextId, $transactionId, array_merge($check, ['result' => $result]));
        }
    }

    /**
     * All the journal's checks, by transaction ID.
     *
     * Checks sent before this log existed are taken from the file mappings. Those
     * only keep the latest check of each file, so earlier runs of a file are missing.
     *
     * @return array<string, array{submission_id: int, sent_at: string, result: ?array}>
     */
    public function getChecks(int $contextId): array
    {
        /** @var \PKP\plugins\PluginSettingsDAO $pluginSettingsDao */
        $pluginSettingsDao = DAORegistry::getDAO('PluginSettingsDAO');

        $checks = [];
        foreach ($pluginSettingsDao->getPluginSettings($contextId, $this->plugin->getName()) as $name => $value) {
            if (str_starts_with($name, Constants::VERACITY_CHECK_PREFIX)) {
                $checks[substr($name, strlen(Constants::VERACITY_CHECK_PREFIX))] = json_decode((string) $value, true);
            } elseif (str_starts_with($name, Constants::VERACITY_FILE_MAP_PREFIX)) {
                $mapping = json_decode((string) $value, true);
                if (!empty($mapping['transaction_id']) && !empty($mapping['timestamp'])) {
                    $checks[$mapping['transaction_id']] ??= [
                        'submission_id' => (int) ($mapping['submission_id'] ?? 0),
                        'sent_at' => $mapping['timestamp'],
                        'result' => null,
                    ];
                }
            }
        }

        return $checks;
    }

    private function store(int $contextId, string $transactionId, array $check): void
    {
        $this->plugin->updateSetting(
            $contextId,
            Constants::VERACITY_CHECK_PREFIX . $transactionId,
            json_encode($check),
            'string'
        );
    }
}
