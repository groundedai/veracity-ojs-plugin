<?php
/**
 * @file classes/Api/CheckController.php
 *
 * Copyright (c) 2026 Veracity
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class CheckController
 * @brief Staff-only API for the Veracity Check panel in the submission workflow.
 *
 * GET api/v1/veracity/{submissionId} returns the latest check for a submission:
 * {status, fileName, fileUrl, issues, references, overallScore, scoreLabel,
 *  sourcesFound, sourcesFoundPercentage, authors, reportUrl, error, usageWarning}
 * where status is one of notRun, processing, completed, failed, and authors has
 * one {name, isCorresponding, orcidStatus, retractions, references} per
 * contributor of the submission. usageWarning is {status, message} from 80% of the
 * journal's yearly quota, and null otherwise.
 *
 * POST api/v1/veracity/{submissionId} sends the submission's latest manuscript
 * file to Veracity, then returns the same response as GET.
 */

namespace APP\plugins\generic\veracity\classes\Api;

use APP\core\Application;
use APP\facades\Repo;
use APP\plugins\generic\veracity\classes\Constants;
use APP\plugins\generic\veracity\classes\ManuscriptHandler;
use APP\plugins\generic\veracity\classes\UsageTracker;
use APP\plugins\generic\veracity\VeracityPlugin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;
use PKP\core\PKPBaseController;
use PKP\core\PKPRequest;
use PKP\security\authorization\ContextAccessPolicy;
use PKP\security\authorization\SubmissionAccessPolicy;
use PKP\security\authorization\UserRolesRequiredPolicy;
use PKP\security\Role;
use PKP\submission\PKPSubmission;
use PKP\submissionFile\SubmissionFile;
use RuntimeException;

class CheckController extends PKPBaseController
{
    public function __construct(private VeracityPlugin $plugin)
    {
    }

    /** @copydoc PKPBaseController::getHandlerPath() */
    public function getHandlerPath(): string
    {
        return 'veracity';
    }

    /** @copydoc PKPBaseController::getRouteGroupMiddleware() */
    public function getRouteGroupMiddleware(): array
    {
        return [
            'has.user',
            'has.context',
            self::roleAuthorizer([
                Role::ROLE_ID_SITE_ADMIN,
                Role::ROLE_ID_MANAGER,
                Role::ROLE_ID_SUB_EDITOR,
                Role::ROLE_ID_ASSISTANT,
            ]),
        ];
    }

    /** @copydoc PKPBaseController::getGroupRoutes() */
    public function getGroupRoutes(): void
    {
        Route::get('{submissionId}', $this->get(...))
            ->name('veracity.check.get')
            ->whereNumber('submissionId');

        Route::post('{submissionId}', $this->run(...))
            ->name('veracity.check.run')
            ->whereNumber('submissionId');
    }

    /** @copydoc PKPBaseController::authorize() */
    public function authorize(PKPRequest $request, array &$args, array $roleAssignments): bool
    {
        $this->addPolicy(new UserRolesRequiredPolicy($request), true);
        $this->addPolicy(new ContextAccessPolicy($request, $roleAssignments));
        $this->addPolicy(new SubmissionAccessPolicy($request, $args, $roleAssignments));

        return parent::authorize($request, $args, $roleAssignments);
    }

    public function get(): JsonResponse
    {
        $submission = $this->getAuthorizedContextObject(Application::ASSOC_TYPE_SUBMISSION);
        $contextId = (int) $submission->getData('contextId');
        $mapping = json_decode(
            (string) $this->plugin->getSetting($contextId, Constants::VERACITY_SUBMISSION_MAP_PREFIX . $submission->getId()),
            true
        );

        if (!is_array($mapping)) {
            return $this->checkResponse($contextId, ['status' => 'notRun']);
        }

        $check = [
            'status' => 'processing',
            'fileName' => $mapping['file_name'] ?? $mapping['sent_file_id'] ?? null,
            'fileUrl' => $this->fileUrl($submission, $mapping),
            'issues' => null,
            'references' => null,
            'overallScore' => null,
            'scoreLabel' => null,
            'sourcesFound' => null,
            'sourcesFoundPercentage' => null,
            'authors' => [],
            'reportUrl' => null,
            'error' => $mapping['error'] ?? null,
        ];

        if ($check['error'] || empty($mapping['transaction_id'])) {
            return $this->checkResponse($contextId, ['status' => 'failed'] + $check);
        }

        $apiKey = (string) $this->plugin->getSetting($contextId, Constants::API_KEY);
        $transaction = $this->apiGet('/status/' . rawurlencode($mapping['transaction_id']), $apiKey)['data'] ?? null;

        if (!$transaction) {
            return $this->checkResponse($contextId, ['status' => 'failed', 'error' => __('plugins.generic.veracity.check.unreachable')] + $check);
        }

        if (!empty($transaction['result_id'])) {
            $summary = $this->apiGet('/results/' . rawurlencode($transaction['result_id']) . '/summary', $apiKey)['data'] ?? [];
            $analysis = $this->apiGet('/results/' . rawurlencode($transaction['result_id']), $apiKey)['data'] ?? [];
            $reportUrl = $summary['report_url'] ?? $mapping['report_url'] ?? null;

            return $this->checkResponse($contextId, [
                'status' => 'completed',
                'issues' => count($summary['alerts'] ?? []),
                'references' => $summary['reference_count'] ?? null,
                'overallScore' => $summary['overall_score'] ?? null,
                'scoreLabel' => $summary['score_label'] ?? null,
                'sourcesFound' => $summary['sources_found_count'] ?? null,
                'sourcesFoundPercentage' => $summary['sources_found_percentage'] ?? null,
                'authors' => $this->authorRows($submission, $analysis),
                'reportUrl' => is_string($reportUrl) && preg_match('#^https?://#i', $reportUrl) ? $reportUrl : null,
            ] + $check);
        }

        if (preg_match('/fail|error|cancel/i', (string) ($transaction['status'] ?? ''))) {
            return $this->checkResponse($contextId, ['status' => 'failed', 'error' => __('plugins.generic.veracity.check.failedDefault')] + $check);
        }

        return $this->checkResponse($contextId, $check);
    }

    /**
     * A check as a JSON response, with the journal's quota warning added.
     */
    private function checkResponse(int $contextId, array $check): JsonResponse
    {
        return response()->json(array_merge($check, [
            'usageWarning' => (new UsageTracker($this->plugin))->getUsage($contextId)['warning'],
        ]));
    }

    /**
     * Send the submission's latest manuscript file to Veracity, using the same code
     * and storage as the upload hook, then return the check as GET does.
     */
    public function run(): JsonResponse
    {
        $submission = $this->getAuthorizedContextObject(Application::ASSOC_TYPE_SUBMISSION);
        $submissionFile = $this->latestManuscriptFile($submission);

        if (!$submissionFile) {
            return response()->json(
                ['error' => __('plugins.generic.veracity.check.noManuscript')],
                Response::HTTP_BAD_REQUEST
            );
        }

        try {
            (new ManuscriptHandler($this->plugin))->sendToVeracity($submissionFile, (int) $submission->getData('contextId'));
        } catch (RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }

        return $this->get();
    }

    /**
     * The submission's authors that Veracity matched to earlier retracted work.
     *
     * Only the full result has this: the summary endpoint does not return author checks.
     *
     * @param array $analysis The full Veracity result
     * @return array|null List of {name, count}, count being the retractions matched;
     *                    null when the check was not run
     */
    private function previousRetractions(array $analysis): ?array
    {
        foreach ($analysis['aggregate_checks'] ?? [] as $check) {
            if (($check['type'] ?? null) === 'aggregate_previous_retractions_check') {
                return array_map(
                    fn (array $author) => [
                        'name' => $author['generated_full_name'] ?? $author['full_name'] ?? '',
                        'count' => count($author['matched_retractions'] ?? []),
                    ],
                    $check['authors_with_matched_retractions'] ?? []
                );
            }
        }

        return null;
    }

    /**
     * The submission's authors whose own work is cited in the manuscript.
     *
     * Veracity lists every cited author; only those it matched to an author of the
     * submission are kept, under the submission author's name. An author cited under
     * several name forms is listed once, each reference counted once.
     *
     * @param array $analysis The full Veracity result
     * @return array|null List of {name, count}, count being the references they authored;
     *                    null when the analysis was not run
     */
    private function selfCitations(array $analysis): ?array
    {
        if (!isset($analysis['representation_analysis']['author']['table'])) {
            return null;
        }

        $referenceIds = [];
        foreach ($analysis['representation_analysis']['author']['table'] as $author) {
            if ($author['doc_author_match']['is_match'] ?? false) {
                $name = $author['doc_author_match']['generated_full_name'] ?? $author['generated_full_name'] ?? '';
                $referenceIds[$name] = array_merge($referenceIds[$name] ?? [], $author['ref_ids'] ?? []);
            }
        }

        return array_map(
            fn (string $name, array $ids) => ['name' => $name, 'count' => count(array_unique($ids))],
            array_map('strval', array_keys($referenceIds)),
            array_values($referenceIds)
        );
    }

    /**
     * One row per contributor of the submission, in contributor order.
     *
     * The ORCID status comes from OJS: verified, unverified or missing. The counts
     * come from Veracity and are matched by name, as it returns no OJS author ID.
     *
     * @param PKPSubmission $submission
     * @param array $analysis The full Veracity result
     * @return array List of {name, isCorresponding, orcidStatus, retractions, references}
     */
    private function authorRows(PKPSubmission $submission, array $analysis): array
    {
        $publication = $submission->getCurrentPublication();
        $checkedNames = array_map(
            fn (array $author) => $this->nameKey($author['generated_full_name'] ?? $author['full_name'] ?? ''),
            $analysis['authors'] ?? []
        );
        $retractions = $this->previousRetractions($analysis);
        $selfCitations = $this->selfCitations($analysis);

        $rows = [];
        foreach ($publication?->getData('authors') ?? [] as $author) {
            $name = trim($author->getFullName(true, false, $submission->getData('locale') ?: null));
            $isChecked = in_array($this->nameKey($name), $checkedNames, true);

            $rows[] = [
                'name' => $name,
                'isCorresponding' => $author->getId() === $publication->getData('primaryContactId'),
                'orcidStatus' => match (true) {
                    !$author->getOrcid() => 'missing',
                    $author->hasVerifiedOrcid() => 'verified',
                    default => 'unverified',
                },
                'retractions' => $isChecked ? $this->countForName($retractions, $name, $checkedNames) : null,
                'references' => $isChecked ? $this->countForName($selfCitations, $name, $checkedNames) : null,
            ];
        }

        return $rows;
    }

    /**
     * An author's count in a {name, count} list.
     *
     * An entry under a name that is not one of the checked authors could belong to
     * anyone, so an author who is not listed then gets null rather than a false 0.
     *
     * @param array|null $counts
     * @param string $name
     * @param array $checkedNames Name keys of the authors Veracity checked
     * @return int|null 0 when the author has none; null when that is not known
     */
    private function countForName(?array $counts, string $name, array $checkedNames): ?int
    {
        if ($counts === null) {
            return null;
        }

        foreach ($counts as $entry) {
            if ($this->nameKey($entry['name']) === $this->nameKey($name)) {
                return $entry['count'];
            }
        }

        $entryNames = array_map(fn (array $entry) => $this->nameKey($entry['name']), $counts);

        return array_diff($entryNames, $checkedNames) ? null : 0;
    }

    /**
     * A name reduced to its sorted lowercase words, so that case, punctuation and
     * word order ("Smith, Jane" and "Jane Smith") do not prevent a match.
     */
    private function nameKey(string $name): string
    {
        $words = preg_split('/[^\p{L}\p{M}\p{N}]+/u', mb_strtolower($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        sort($words, SORT_STRING);

        return implode(' ', $words);
    }

    /**
     * The most recently updated manuscript file of a submission, or null if it has none.
     */
    private function latestManuscriptFile(PKPSubmission $submission): ?SubmissionFile
    {
        return Repo::submissionFile()
            ->getCollector()
            ->filterBySubmissionIds([$submission->getId()])
            ->filterByFileStages([Constants::MANUSCRIPT_FILE_STAGE])
            ->getMany()
            ->sortByDesc(fn (SubmissionFile $file) => [$file->getData('updatedAt'), $file->getId()])
            ->first();
    }

    /**
     * Download URL for the manuscript file that was sent to Veracity, or null if
     * that file no longer belongs to the submission.
     */
    private function fileUrl(PKPSubmission $submission, array $mapping): ?string
    {
        $submissionFileId = (int) ($mapping['submission_file_id'] ?? 0);
        $submissionFile = $submissionFileId ? Repo::submissionFile()->get($submissionFileId, $submission->getId()) : null;
        if (!$submissionFile) {
            return null;
        }

        $params = [
            'submissionFileId' => $submissionFile->getId(),
            'submissionId' => $submission->getId(),
            'stageId' => Repo::submissionFile()->getWorkflowStageId($submissionFile),
        ];
        // Point at the exact revision that was sent, when it was recorded.
        if (!empty($mapping['ojs_file_id'])) {
            $params['fileId'] = (int) $mapping['ojs_file_id'];
        }

        $request = $this->getRequest();
        return $request->getDispatcher()->url(
            $request,
            Application::ROUTE_COMPONENT,
            $request->getContext()->getPath(),
            'api.file.FileApiHandler',
            'downloadFile',
            null,
            $params
        );
    }

    /**
     * GET a Veracity API path, returning the decoded JSON body or null on failure.
     */
    private function apiGet(string $path, string $apiKey): ?array
    {
        $ch = curl_init(Constants::API_BASE_URL . $path);
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER => ['X-Api-Key: ' . $apiKey, 'Accept: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false || $httpCode < 200 || $httpCode >= 300) {
            error_log("Veracity: GET {$path} failed (HTTP {$httpCode})");
            return null;
        }

        return json_decode($response, true) ?: null;
    }
}
