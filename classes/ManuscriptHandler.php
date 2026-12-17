<?php
/**
 * @file classes/ManuscriptHandler.php
 *
 * Copyright (c) 2026 Veracity
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class ManuscriptHandler
 * @brief Handles manuscript file uploads and sends to Veracity API for citation checking.
 */

namespace APP\plugins\generic\veracity\classes;

use APP\core\Application;
use APP\facades\Repo;
use APP\plugins\generic\veracity\classes\Constants;
use APP\plugins\generic\veracity\classes\enums\TriggerMode;
use APP\plugins\generic\veracity\VeracityPlugin;
use PKP\submissionFile\SubmissionFile;
use RuntimeException;

class ManuscriptHandler
{
    /** @var VeracityPlugin */
    public VeracityPlugin $plugin;

    /** @param VeracityPlugin $plugin */
    public function __construct(VeracityPlugin &$plugin)
    {
        $this->plugin = &$plugin;
    }

    /**
     * Handle the SubmissionFile::add hook and send new manuscripts to Veracity.
     *
     * Steps, in order; any failed check stops processing:
     *  - Only SubmissionFile objects are processed.
     *  - Only manuscript submissions are processed.
     *  - In Manual trigger mode nothing is sent: staff start the check from the submission page instead.
     *  - The Veracity API key must be configured.
     *  - The file must exist on disk.
     *  - The file is sent to the Veracity API, and the outcome (IDs or error) is stored so the workflow panel can show it.
     *
     * @param string $hookName
     * @param array $args [SubmissionFile $submissionFile, ...]
     * @return bool Always false, so other hooks keep running
     */
    public function onSubmissionFileAdd(string $hookName, array $args): bool
    {
        $submissionFile = $args[0];

        if (!($submissionFile instanceof SubmissionFile)) {
            return false;
        }

        $fileStage = $submissionFile->getData('fileStage');
        if ($fileStage !== Constants::MANUSCRIPT_FILE_STAGE) {
            error_log("Veracity: Skipping file - not a manuscript submission (stage: {$fileStage})");
            return false;
        }

        $contextId = Application::get()->getRequest()->getContext()?->getId() ?? 0;

        if (TriggerMode::fromSetting($this->plugin->getSetting($contextId, Constants::TRIGGER_MODE)) === TriggerMode::MANUAL) {
            return false;
        }

        try {
            $this->sendToVeracity($submissionFile, $contextId);
        } catch (RuntimeException $e) {
            error_log("Veracity: {$e->getMessage()}");
        }

        return false;
    }

    /**
     * Send a manuscript file to the Veracity API and store the outcome.
     *
     * Used by both the upload hook (Automatic mode) and the manual run endpoint.
     * The outcome (IDs or error) is stored per file and as the submission's latest
     * check, so the workflow panel can show it. The file name and OJS file ID are
     * added to the API response, as the panel needs them and the API does not return them.
     * A check the API accepted is also added to the journal's check log.
     *
     * @param SubmissionFile $submissionFile
     * @param int $contextId
     * @return array The stored result: transaction_id, file_id and report_url, or error,
     *               plus file_name and ojs_file_id
     * @throws RuntimeException When nothing could be sent: no API key, or the file is missing on disk
     */
    public function sendToVeracity(SubmissionFile $submissionFile, int $contextId): array
    {
        $apiKey = $this->plugin->getSetting($contextId, Constants::API_KEY);
        if (empty($apiKey)) {
            throw new RuntimeException(__('plugins.generic.veracity.check.apiKeyMissing'));
        }

        $filePath = $this->getFilePath($submissionFile);
        if (!$filePath || !file_exists($filePath)) {
            throw new RuntimeException(__('plugins.generic.veracity.check.fileMissing'));
        }

        $submissionId = (int) $submissionFile->getData('submissionId');
        $fileName = $submissionFile->getLocalizedData('name');
        $documentAuthors = $this->getSubmissionAuthors($submissionId);

        $apiResult = $this->sendToVeracityAPI(
            $filePath,
            $fileName,
            $apiKey,
            $submissionId,
            $this->buildVeracityFileId($submissionFile),
            $documentAuthors
        );

        $result = array_merge($apiResult, [
            'file_name' => $fileName,
            'ojs_file_id' => $submissionFile->getData('fileId'),
        ]);

        $this->storeVeracityMapping($contextId, $submissionId, $submissionFile->getId(), $result);

        if (isset($result['transaction_id'])) {
            (new CheckLog($this->plugin))->add($contextId, $submissionId, $result['transaction_id']);
        }

        return $result;
    }

    /**
     * Store Veracity file mapping in plugin settings
     *
     * @param int $contextId
     * @param int $submissionId
     * @param int $submissionFileId
     * @param array $result
     */
    private function storeVeracityMapping(int $contextId, int $submissionId, int $submissionFileId, array $result): void
    {
        $settingName = Constants::VERACITY_FILE_MAP_PREFIX . $submissionFileId;
        $submissionSettingName = Constants::VERACITY_SUBMISSION_MAP_PREFIX . $submissionId;
        $mapping = json_encode([
            'submission_id' => $submissionId,
            'submission_file_id' => $submissionFileId,
            'sent_file_id' => $result['sent_file_id'] ?? null,
            'file_name' => $result['file_name'] ?? null,
            'ojs_file_id' => $result['ojs_file_id'] ?? null,
            'transaction_id' => $result['transaction_id'] ?? null,
            'file_id' => $result['file_id'] ?? null,
            'report_url' => $result['report_url'] ?? null,
            'error' => $result['error'] ?? null,
            'timestamp' => date('c')
        ]);
        
        $this->plugin->updateSetting($contextId, $settingName, $mapping);
        $this->plugin->updateSetting($contextId, $submissionSettingName, $mapping);
        error_log("Veracity: Stored mapping for submission file {$submissionFileId}");
    }

    /**
     * Get Veracity mapping for a submission file
     *
     * @param int $contextId
     * @param int $submissionFileId
     * @return array|null
     */
    public function getVeracityMapping(int $contextId, int $submissionFileId): ?array
    {
        $settingName = Constants::VERACITY_FILE_MAP_PREFIX . $submissionFileId;
        $mapping = $this->plugin->getSetting($contextId, $settingName);
        
        if ($mapping) {
            return json_decode($mapping, true);
        }
        
        return null;
    }

    /**
     * Get the full file path for the submission file
     *
     * @param SubmissionFile $submissionFile
     * @return string|null
     */
    private function getFilePath(SubmissionFile $submissionFile): ?string
    {
        $filePath = $submissionFile->getData('path');
        
        if (!$filePath) {
            return null;
        }

        // Docker environment uses /var/www/files/
        $filesBaseDir = '/var/www/files/';
        $fullPath = $filesBaseDir . $filePath;
        
        if (file_exists($fullPath)) {
            return $fullPath;
        }

        // Try using Config to get files_dir
        $filesDir = \PKP\config\Config::getVar('files', 'files_dir');
        if ($filesDir) {
            $altPath = rtrim($filesDir, '/') . '/' . $filePath;
            if (file_exists($altPath)) {
                return $altPath;
            }
        }

        return null;
    }

    /**
     * Send file to Veracity API for processing
     *
     * @param string $filePath
     * @param string $fileName
     * @param string $apiKey
     * @param int $submissionId
     * @param string $sentFileId
     * @param string|null $documentAuthors Comma-separated submission contributors, when set
     * @return array transaction_id, file_id and optional report_url, or 'error' on failure
     */
    private function sendToVeracityAPI(
        string $filePath,
        string $fileName,
        string $apiKey,
        int $submissionId,
        string $sentFileId,
        ?string $documentAuthors = null
    ): array {
        $url = Constants::API_BASE_URL . '/files/process';

        error_log("Veracity: Sending file to API: {$url}");

        // Create CURLFile object for multipart upload
        $cFile = new \CURLFile($filePath, $this->getMimeType($filePath), $fileName);

        // Prepare POST data
        $postData = [
            'file' => $cFile,
            // Deterministic client-provided identifier for this specific OJS file revision.
            'file_id' => $sentFileId
        ];

        if ($documentAuthors !== null && $documentAuthors !== '') {
            $postData['document_authors'] = $documentAuthors;
        }

        // Initialize cURL
        $ch = curl_init($url);
        
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $postData,
            CURLOPT_HTTPHEADER => [
                'X-Api-Key: ' . $apiKey,
                'Accept: application/json'
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_CONNECTTIMEOUT => 30,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        
        curl_close($ch);

        if ($error) {
            error_log("Veracity: cURL error: {$error}");
            return ['sent_file_id' => $sentFileId, 'error' => $error];
        }

        error_log("Veracity: API response (HTTP {$httpCode}): " . substr($response, 0, 500));

        if ($httpCode >= 200 && $httpCode < 300) {
            $data = json_decode($response, true);
            
            if (isset($data['transaction_id']) && isset($data['file_id'])) {
                return [
                    'sent_file_id' => $sentFileId,
                    'transaction_id' => $data['transaction_id'],
                    'file_id' => $data['file_id'],
                    'report_url' => $data['report_url'] ?? null
                ];
            }
        }

        error_log("Veracity: Failed to submit file to API (HTTP {$httpCode})");
        $data = json_decode((string) $response, true);
        $detail = is_string($data['detail'] ?? null) ? $data['detail'] : "HTTP {$httpCode}";
        return ['sent_file_id' => $sentFileId, 'error' => $detail];
    }

    /**
     * Collect comma-separated contributor names from the submission's current publication.
     *
     * @param int $submissionId
     * @return string|null Comma-separated author names, or null if none are set
     */
    private function getSubmissionAuthors(int $submissionId): ?string
    {
        $submission = Repo::submission()->get($submissionId);
        $publication = $submission?->getCurrentPublication();
        $authors = $publication?->getData('authors');

        if (!$authors || $authors->isEmpty()) {
            return null;
        }

        $locale = $submission->getData('locale') ?: null;
        $names = [];
        foreach ($authors as $author) {
            $name = trim($author->getFullName(true, false, $locale));
            if ($name !== '') {
                $names[] = $name;
            }
        }

        return $names ? implode(', ', $names) : null;
    }

    /**
     * Build deterministic file ID for outbound Veracity requests.
     * Format: ojs-s{submission}-f{file}-r{revision}-st{stage}
     *
     * @param SubmissionFile $submissionFile
     * @return string
     */
    private function buildVeracityFileId(SubmissionFile $submissionFile): string
    {
        $submissionId = (int) ($submissionFile->getData('submissionId') ?? 0);
        $fileId = (int) ($submissionFile->getData('fileId') ?? $submissionFile->getId() ?? 0);
        $revision = (int) ($submissionFile->getData('revision') ?? 0);
        $fileStage = (int) ($submissionFile->getData('fileStage') ?? 0);

        return sprintf('ojs-s%d-f%d-r%d-st%d', $submissionId, $fileId, $revision, $fileStage);
    }

    /**
     * Get MIME type for a file
     *
     * @param string $filePath
     * @return string
     */
    private function getMimeType(string $filePath): string
    {
        $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        
        $mimeTypes = [
            'pdf' => 'application/pdf',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'txt' => 'text/plain',
            'rtf' => 'application/rtf',
            'odt' => 'application/vnd.oasis.opendocument.text'
        ];

        return $mimeTypes[$extension] ?? 'application/octet-stream';
    }
}
