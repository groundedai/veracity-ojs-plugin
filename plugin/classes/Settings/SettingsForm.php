<?php
/**
 * @file classes/Settings/SettingsForm.php
 *
 * Copyright (c) 2024 Veracity
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class SettingsForm
 * @brief Form for plugin settings.
 */

namespace APP\plugins\generic\veracity\classes\Settings;

use APP\plugins\generic\veracity\classes\Constants;
use APP\plugins\generic\veracity\VeracityPlugin;
use APP\template\TemplateManager;
use PKP\form\Form;
use PKP\form\validation\FormValidatorPost;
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
    }

    /**
     * @copydoc Form::readInputData()
     */
    public function readInputData(): void
    {
        $this->readUserVars([Constants::API_KEY]);
    }

    /**
     * @copydoc Form::fetch()
     */
    public function fetch($request, $template = null, $display = false): string
    {
        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->assign('pluginName', $this->plugin->getName());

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
        
        return parent::execute(...$functionArgs);
    }
}
