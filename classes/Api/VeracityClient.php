<?php
/**
 * @file classes/Api/VeracityClient.php
 *
 * Copyright (c) 2026 Veracity
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class VeracityClient
 * @brief Reads the status and results of checks from the Veracity API.
 */

namespace APP\plugins\generic\veracity\classes\Api;

use APP\plugins\generic\veracity\classes\CheckLog;
use APP\plugins\generic\veracity\classes\Constants;

class VeracityClient
{
    /** @var bool Whether the last request got no usable answer: no connection, refused API key or server error */
    public bool $isUnavailable = false;

    public function __construct(private string $apiKey)
    {
    }

    /**
     * The status of a check, or null if it could not be read.
     */
    public function getTransaction(string $transactionId): ?array
    {
        return $this->get('/status/' . rawurlencode($transactionId));
    }

    /**
     * The summary of a result, or null if it could not be read.
     */
    public function getSummary(string $resultId): ?array
    {
        return $this->get('/results/' . rawurlencode($resultId) . '/summary');
    }

    /**
     * The full result, or null if it could not be read.
     */
    public function getAnalysis(string $resultId): ?array
    {
        return $this->get('/results/' . rawurlencode($resultId));
    }

    /**
     * Whether Veracity gave up on a check.
     */
    public static function hasFailed(array $transaction): bool
    {
        return empty($transaction['result_id'])
            && preg_match('/fail|error|cancel/i', (string) ($transaction['status'] ?? ''));
    }

    /**
     * A result summary reduced to what CheckLog stores.
     */
    public static function toLogResult(array $summary): array
    {
        return [
            'status' => CheckLog::STATUS_COMPLETED,
            'overall_score' => $summary['overall_score'] ?? null,
            'score_label' => $summary['score_label'] ?? null,
            'issues' => count($summary['alerts'] ?? []),
            'references' => $summary['reference_count'] ?? null,
            'sources_found' => $summary['sources_found_count'] ?? null,
        ];
    }

    /**
     * GET a Veracity API path, returning the data of the JSON body or null on failure.
     */
    private function get(string $path): ?array
    {
        $ch = curl_init(Constants::API_BASE_URL . $path);
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER => ['X-Api-Key: ' . $this->apiKey, 'Accept: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $this->isUnavailable = $response === false || in_array($httpCode, [401, 403, 429], true) || $httpCode >= 500;

        if ($response === false || $httpCode < 200 || $httpCode >= 300) {
            error_log("Veracity: GET {$path} failed (HTTP {$httpCode})");
            return null;
        }

        return json_decode($response, true)['data'] ?? null;
    }
}
