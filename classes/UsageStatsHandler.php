<?php
/**
 * @file classes/UsageStatsHandler.php
 *
 * Copyright (c) 2026 Veracity
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class UsageStatsHandler
 * @brief The Veracity page of the Statistics menu (stats/veracity), open to the same
 *        roles as the other statistics pages.
 */

namespace APP\plugins\generic\veracity\classes;

use APP\core\Request;
use APP\handler\Handler;
use APP\plugins\generic\veracity\VeracityPlugin;
use APP\template\TemplateManager;
use PKP\security\authorization\ContextAccessPolicy;
use PKP\security\Role;

class UsageStatsHandler extends Handler
{
    /** @copydoc PKPHandler::_isBackendPage */
    public $_isBackendPage = true;

    public function __construct(private VeracityPlugin $plugin)
    {
        parent::__construct();
        $this->addRoleAssignment(
            [Role::ROLE_ID_SITE_ADMIN, Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR],
            ['veracity']
        );
    }

    /** @copydoc PKPHandler::authorize() */
    public function authorize($request, &$args, $roleAssignments)
    {
        $this->addPolicy(new ContextAccessPolicy($request, $roleAssignments));

        return parent::authorize($request, $args, $roleAssignments);
    }

    /**
     * Display the quality of the submissions received and the journal's usage of Veracity.
     *
     * The page is a Vue component, which reads its data from the API (see Api\StatsController).
     */
    public function veracity(array $args, Request $request): void
    {
        $this->setupTemplate($request);

        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->assign([
            'pageTitle' => __('plugins.generic.veracity.stats.title'),
            'pageWidth' => TemplateManager::PAGE_WIDTH_WIDE,
        ]);
        $templateMgr->display($this->plugin->getTemplateResource(Constants::USAGE_TEMPLATE));
    }
}
