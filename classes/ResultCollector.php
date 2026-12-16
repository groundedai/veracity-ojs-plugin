<?php
/**
 * @file classes/ResultCollector.php
 *
 * Copyright (c) 2026 Veracity
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class ResultCollector
 * @brief Stores the results of checks that nobody has opened in the Veracity Check panel.
 */

namespace APP\plugins\generic\veracity\classes;

use APP\plugins\generic\veracity\classes\Api\VeracityClient;
use APP\plugins\generic\veracity\VeracityPlugin;

class ResultCollector
{
    /** Number of checks read from Veracity per call, to keep each request short */
    public const BATCH_SIZE = 10;

    public function __construct(private VeracityPlugin $plugin)
    {
    }

    /**
     * Read the results of a batch of checks from Veracity, most recent first.
     *
     * Stops early when Veracity is unavailable. To go through all the checks, call
     * again with $skip raised by the checks tried but not collected, until none is tried.
     *
     * @param int $skip Number of checks without a result to pass over
     * @return array{tried: int, collected: int}
     */
    public function collect(int $contextId, int $skip): array
    {
        $log = new CheckLog($this->plugin);
        $pending = array_filter($log->getChecks($contextId), fn (array $check) => $check['result'] === null);
        uasort($pending, fn (array $a, array $b) => strtotime($b['sent_at']) <=> strtotime($a['sent_at']));

        $client = new VeracityClient((string) $this->plugin->getSetting($contextId, Constants::API_KEY));
        $tried = 0;
        $collected = 0;
        foreach (array_slice($pending, $skip, self::BATCH_SIZE, true) as $transactionId => $check) {
            $result = $this->readResult($client, (string) $transactionId);
            if ($client->isUnavailable) {
                break;
            }

            $tried++;
            if ($result) {
                $log->saveResult($contextId, (string) $transactionId, $check, $result);
                $collected++;
            }
        }

        return ['tried' => $tried, 'collected' => $collected];
    }

    /**
     * The result of a check as CheckLog stores it, or null if there is none yet.
     */
    private function readResult(VeracityClient $client, string $transactionId): ?array
    {
        $transaction = $client->getTransaction($transactionId);
        if (!$transaction) {
            return null;
        }

        if (VeracityClient::hasFailed($transaction)) {
            return ['status' => CheckLog::STATUS_FAILED];
        }

        $summary = empty($transaction['result_id']) ? null : $client->getSummary($transaction['result_id']);

        return $summary ? VeracityClient::toLogResult($summary) : null;
    }
}
