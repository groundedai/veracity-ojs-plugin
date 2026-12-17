<?php
/**
 * @file classes/Constants.php
 *
 * Copyright (c) 2026 Veracity
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class Constants
 * @brief Constants used in this plugin.
 */

namespace APP\plugins\generic\veracity\classes;

class Constants
{
    /**
     * The file name of the settings template
     */
    public const SETTINGS_TEMPLATE = 'settings.tpl';

    /**
     * The file name of the usage statistics template
     */
    public const USAGE_TEMPLATE = 'usage.tpl';

    /**
     * The API Key setting name
     */
    public const API_KEY = 'apiKey';

    /**
     * The trigger mode setting name (values: see enums\TriggerMode)
     */
    public const TRIGGER_MODE = 'triggerMode';

    /**
     * The yearly quota setting name: the number of checks in the journal's subscription, 0 when not set
     */
    public const YEARLY_QUOTA = 'yearlyQuota';

    /**
     * The Veracity API base URL
     */
    public const API_BASE_URL = 'https://veracity.groundedai.company/api/v0.1';

    /**
     * OJS file stage constants for manuscript files
     * SUBMISSION_FILE_SUBMISSION = 2 (initial manuscript upload)
     */
    public const MANUSCRIPT_FILE_STAGE = 2;

    /**
     * Prefix for storing Veracity file mappings
     */
    public const VERACITY_FILE_MAP_PREFIX = 'veracityFileMap_';

    /**
     * Prefix for storing latest Veracity report mapping per submission
     */
    public const VERACITY_SUBMISSION_MAP_PREFIX = 'veracitySubmissionMap_';

    /**
     * Prefix for storing each check the Veracity API accepted, by transaction ID (see CheckLog)
     */
    public const VERACITY_CHECK_PREFIX = 'veracityCheck_';
}
