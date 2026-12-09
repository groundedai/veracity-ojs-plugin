<?php
/**
 * @file VeracityPlugin.php
 *
 * Copyright (c) 2026 Veracity
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class VeracityPlugin
 * @brief Plugin class for the Veracity plugin.
 */

namespace APP\plugins\generic\veracity;

use APP\core\Application;
use APP\core\Request;
use APP\plugins\generic\veracity\classes\Api\CheckController;
use APP\plugins\generic\veracity\classes\Constants;
use APP\plugins\generic\veracity\classes\enums\TriggerMode;
use APP\plugins\generic\veracity\classes\ManuscriptHandler;
use APP\plugins\generic\veracity\classes\Settings\Actions;
use APP\plugins\generic\veracity\classes\Settings\Manage;
use APP\template\TemplateManager;
use PKP\core\APIRouter;
use PKP\core\JSONMessage;
use PKP\plugins\GenericPlugin;
use PKP\plugins\Hook;

class VeracityPlugin extends GenericPlugin
{
    /** @copydoc GenericPlugin::register() */
    public function register($category, $path, $mainContextId = null): bool
    {
        $success = parent::register($category, $path);

        if ($success && $this->getEnabled()) {
            // Hook into submission file upload
            $manuscriptHandler = new ManuscriptHandler($this);
            Hook::add('SubmissionFile::add', $manuscriptHandler->onSubmissionFileAdd(...));

            // GroundedAI check panel in the submission workflow (staff only).
            Hook::add('TemplateManager::display', $this->addCheckPanel(...));
            Hook::add('APIHandler::endpoints::plugin', function (string $hookName, APIRouter $apiRouter): bool {
                $apiRouter->registerPluginApiControllers([new CheckController($this)]);
                return Hook::CONTINUE;
            });
        }

        return $success;
    }

    /**
     * @copydoc LazyLoadPlugin::setEnabled()
     *
     * Store the default settings the first time the plugin is enabled for a context,
     * leaving any value the context has already chosen untouched.
     */
    public function setEnabled($enabled): void
    {
        parent::setEnabled($enabled);

        $contextId = $this->getCurrentContextId();
        if ($enabled && $this->getSetting($contextId, Constants::TRIGGER_MODE) === null) {
            $this->updateSetting($contextId, Constants::TRIGGER_MODE, TriggerMode::AUTOMATIC->value);
        }
    }

    /**
     * Provide a name for this plugin
     *
     * The name will appear in the Plugin Gallery where editors can
     * install, enable and disable plugins.
     */
    public function getDisplayName(): string
    {
        return __('plugins.generic.veracity.displayName');
    }

    /**
     * Provide a description for this plugin
     *
     * The description will appear in the Plugin Gallery where editors can
     * install, enable and disable plugins.
     */
    public function getDescription(): string
    {
        return __('plugins.generic.veracity.description');
    }

    /**
     * Add a settings action to the plugin's entry in the plugins list.
     *
     * @param Request $request
     * @param array $actionArgs
     */
    public function getActions($request, $actionArgs): array
    {
        $actions = new Actions($this);
        return $actions->execute($request, $actionArgs, parent::getActions($request, $actionArgs));
    }

    /**
     * Load a form when the `settings` button is clicked and
     * save the form when the user saves it.
     *
     * @param array $args
     * @param Request $request
     */
    public function manage($args, $request): JSONMessage
    {
        $manage = new Manage($this);
        return $manage->execute($args, $request);
    }

    /**
     * Load the GroundedAI check panel (Vue) on backend pages.
     *
     * The journal's trigger mode is written to the page as window.veracity.triggerMode,
     * so the panel knows whether to offer the Run check button.
     *
     * @param string $hookName
     * @param array $args
     */
    public function addCheckPanel(string $hookName, array $args): bool
    {
        /** @var \APP\template\TemplateManager $templateMgr */
        $templateMgr = $args[0];
        $request = Application::get()->getRequest();
        $buildUrl = "{$request->getBaseUrl()}/{$this->getPluginPath()}/public/build";
        $triggerMode = TriggerMode::fromSetting(
            $this->getSetting($request->getContext()?->getId() ?? 0, Constants::TRIGGER_MODE)
        );

        $templateMgr->addJavaScript(
            'veracitySettings',
            'window.veracity = ' . json_encode(['triggerMode' => $triggerMode->value]) . ';',
            [
                'contexts' => ['backend'],
                'inline' => true,
            ]
        );

        $templateMgr->addJavaScript('veracityCheckPanel', "{$buildUrl}/build.iife.js", [
            'contexts' => ['backend'],
            'priority' => TemplateManager::STYLE_SEQUENCE_LAST,
        ]);
        $templateMgr->addStyleSheet('veracityCheckPanel', "{$buildUrl}/build.css", [
            'contexts' => ['backend'],
        ]);

        return Hook::CONTINUE;
    }
}

// For backwards compatibility -- expect this to be removed approx. OJS/OMP/OPS 3.6
if (!PKP_STRICT_MODE) {
    class_alias('\APP\plugins\generic\veracity\VeracityPlugin', '\VeracityPlugin');
}
