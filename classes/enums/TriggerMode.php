<?php
/**
 * @file classes/enums/TriggerMode.php
 *
 * Copyright (c) 2026 Veracity
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @enum TriggerMode
 * @brief When manuscripts are sent to Veracity for checking.
 */

namespace APP\plugins\generic\veracity\classes\enums;

enum TriggerMode: string
{
    /** Send each manuscript as soon as it is uploaded */
    case AUTOMATIC = 'automatic';

    /** Staff start the check from the submission page */
    case MANUAL = 'manual';

    /**
     * Resolve a stored setting value, falling back to Automatic when unset or unknown.
     */
    public static function fromSetting(mixed $value): self
    {
        return is_string($value) ? (self::tryFrom($value) ?? self::AUTOMATIC) : self::AUTOMATIC;
    }
}
