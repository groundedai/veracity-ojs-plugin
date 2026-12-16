<?php
/**
 * @file classes/Settings/Manage.php
 *
 * Copyright (c) 2024 Veracity
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class Manage
 * @brief Settings show and saving class for this plugin.
 */

namespace APP\plugins\generic\veracity\classes\Settings;

use APP\core\Request;
use APP\plugins\generic\veracity\VeracityPlugin;
use PKP\core\JSONMessage;

class Manage
{
    /** @var VeracityPlugin */
    public VeracityPlugin $plugin;

    /** @param VeracityPlugin $plugin */
    public function __construct(VeracityPlugin &$plugin)
    {
        $this->plugin = &$plugin;
    }

    /**
     * Load a form when the `settings` button is clicked and
     * save the form when the user saves it. A form that is not valid
     * is shown again with its errors.
     *
     * @param array $args
     * @param Request $request
     */
    public function execute(array $args, Request $request): JSONMessage
    {
        $contextId = $request->getContext()?->getId() ?? 0;
        
        switch ($request->getUserVar('verb')) {
            case 'settings':

                // Load the custom form
                $form = new SettingsForm($this->plugin, $contextId);

                // Fetch the form the first time it loads, before
                // the user has tried to save it
                if (!$request->getUserVar('save')) {
                    $form->initData();
                    return new JSONMessage(true, $form->fetch($request));
                }

                // Validate and save the form data
                $form->readInputData();
                if ($form->validate()) {
                    $form->execute();
                    return new JSONMessage(true);
                }

                return new JSONMessage(true, $form->fetch($request));
        }

        return new JSONMessage(false);
    }
}
