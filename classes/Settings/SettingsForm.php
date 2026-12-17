<?php
/**
 * @file classes/Settings/SettingsForm.php
 *
 * Copyright (c) 2026 Veracity
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class SettingsForm
 * @brief Form for plugin settings.
 */

namespace APP\plugins\generic\veracity\classes\Settings;

use APP\core\Application;
use APP\plugins\generic\veracity\classes\Constants;
use APP\plugins\generic\veracity\classes\enums\TriggerMode;
use APP\plugins\generic\veracity\classes\UsageTracker;
use APP\plugins\generic\veracity\VeracityPlugin;
use APP\template\TemplateManager;
use PKP\form\Form;
use PKP\form\validation\FormValidator;
use PKP\form\validation\FormValidatorPost;
use PKP\form\validation\FormValidatorRegExp;
use PKP\form\validation\FormValidatorCSRF;

class SettingsForm extends Form
{
    /** @var int */
    public int $contextId;

    /** @var VeracityPlugin */
    public VeracityPlugin $plugin;

    /**
     * @param VeracityPlugin $plugin
     * @param int $contextId
     */
    public function __construct(VeracityPlugin &$plugin, int $contextId)
    {
        $this->contextId = $contextId;
        $this->plugin = &$plugin;

        parent::__construct($plugin->getTemplateResource(Constants::SETTINGS_TEMPLATE));
        $this->addCheck(new FormValidatorPost($this));
        $this->addCheck(new FormValidatorCSRF($this));
        $this->addCheck(new FormValidatorRegExp(
            $this,
            Constants::YEARLY_QUOTA,
            FormValidator::FORM_VALIDATOR_OPTIONAL_VALUE,
            'plugins.generic.veracity.settings.yearlyQuotaInvalid',
            '/^[1-9]\d{0,8}$/'
        ));
    }

    /**
     * @copydoc Form::initData()
     */
    public function initData(): void
    {
        $this->setData(
            Constants::API_KEY,
            $this->plugin->getSetting($this->contextId, Constants::API_KEY)
        );
        $this->setData(
            Constants::TRIGGER_MODE,
            TriggerMode::fromSetting(
                $this->plugin->getSetting($this->contextId, Constants::TRIGGER_MODE)
            )->value
        );
        $this->setData(
            Constants::YEARLY_QUOTA,
            $this->plugin->getSetting($this->contextId, Constants::YEARLY_QUOTA) ?: ''
        );
    }

    /**
     * @copydoc Form::readInputData()
     */
    public function readInputData(): void
    {
        $this->readUserVars([Constants::API_KEY, Constants::TRIGGER_MODE, Constants::YEARLY_QUOTA]);
    }

    /**
     * @copydoc Form::fetch()
     */
    public function fetch($request, $template = null, $display = false): string
    {
        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->assign([
            'pluginName' => $this->plugin->getName(),
            'triggerModeAutomatic' => TriggerMode::AUTOMATIC->value,
            'triggerModeManual' => TriggerMode::MANUAL->value,
            'usage' => (new UsageTracker($this->plugin))->getUsage($this->contextId),
            'usageUrl' => $request->getDispatcher()->url(
                $request,
                Application::ROUTE_PAGE,
                $request->getContext()?->getPath(),
                'stats',
                'veracity'
            ),
        ]);

        return parent::fetch($request, $template, $display);
    }

    /**
     * @copydoc Form::execute()
     */
    public function execute(...$functionArgs): mixed
    {
        $this->plugin->updateSetting(
            $this->contextId,
            Constants::API_KEY,
            $this->getData(Constants::API_KEY)
        );

        $this->plugin->updateSetting(
            $this->contextId,
            Constants::TRIGGER_MODE,
            TriggerMode::fromSetting($this->getData(Constants::TRIGGER_MODE))->value
        );

        $this->plugin->updateSetting(
            $this->contextId,
            Constants::YEARLY_QUOTA,
            (int) trim((string) $this->getData(Constants::YEARLY_QUOTA)),
            'int'
        );

        return parent::execute(...$functionArgs);
    }
}
