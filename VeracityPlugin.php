<?php
/**
 * @file VeracityPlugin.php
 *
 * Copyright (c) 2024 Veracity
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class VeracityPlugin
 * @brief Plugin class for the Veracity plugin.
 */

namespace APP\plugins\generic\veracity;

use APP\core\Application;
use APP\core\Request;
use APP\plugins\generic\veracity\classes\Constants;
use APP\plugins\generic\veracity\classes\ManuscriptHandler;
use APP\plugins\generic\veracity\classes\Settings\Actions;
use APP\plugins\generic\veracity\classes\Settings\Manage;
use Illuminate\Support\Facades\DB;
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

            // Inject report link into the editorial workflow UI.
            Hook::add('TemplateManager::display', $this->injectWorkflowReportLink(...));
        }

        return $success;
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
     * Inject Veracity report link into workflow pages when available.
     *
     * @param string $hookName
     * @param array $args
     */
    public function injectWorkflowReportLink(string $hookName, array $args): bool
    {
        $request = Application::get()->getRequest();
        if (!$request) {
            return false;
        }

        // Only inject on dashboard/workflow pages where the workflow modal can appear.
        $page = $request->getRequestedPage();
        if (!in_array($page, ['dashboard', 'workflow', 'submission'])) {
            return false;
        }

        // Only inject once per page render.
        static $injected = false;
        if ($injected) {
            return false;
        }

        $contextId = $request->getContext()?->getId() ?? 0;
        if (!$contextId) {
            return false;
        }

        // Fetch ALL known submission→report_url mappings for this journal from the DB.
        $prefix = Constants::VERACITY_SUBMISSION_MAP_PREFIX;
        try {
            $rows = DB::table('plugin_settings')
                ->where('plugin_name', strtolower($this->getName()))
                ->where('context_id', $contextId)
                ->where('setting_name', 'LIKE', $prefix . '%')
                ->get(['setting_value']);
        } catch (\Exception $e) {
            error_log('Veracity: Failed to query mappings: ' . $e->getMessage());
            return false;
        }

        $reportUrls = [];
        foreach ($rows as $row) {
            $data = json_decode($row->setting_value, true);
            if (
                !empty($data['submission_id'])
                && !empty($data['report_url'])
                && is_string($data['report_url'])
                && preg_match('#^https?://#i', $data['report_url'])
            ) {
                $reportUrls[(int) $data['submission_id']] = $data['report_url'];
            }
        }

        if (empty($reportUrls)) {
            return false;
        }

        $injected = true;

        // Encode safely for embedding into a JS object literal.
        $jsData = json_encode($reportUrls, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

        // The workflow opens as a Vue side-modal: workflowSubmissionId is pushed
        // into the URL client-side by the Vue router AFTER the initial page load,
        // so we embed all known URLs and watch for navigation events.
        $jsCode = <<<JS
(function () {
    var REPORT_URLS = {$jsData};
    var LINK_ID = 'veracity-pre-review-report-link';

    function getSubmissionId() {
        var params = new URLSearchParams(window.location.search);
        return parseInt(params.get('workflowSubmissionId') || '0', 10);
    }

    function addLink() {
        var sid = getSubmissionId();
        var existing = document.getElementById(LINK_ID);

        if (!sid || !REPORT_URLS[sid]) {
            if (existing) { existing.remove(); }
            return;
        }

        var reportUrl = REPORT_URLS[sid];
        if (!/^https?:\/\//i.test(reportUrl)) {
            if (existing) { existing.remove(); }
            return;
        }

        // Remove stale link if submission changed.
        if (existing && existing.getAttribute('data-sid') !== String(sid)) {
            existing.remove();
            existing = null;
        }
        if (existing) { return; }

        // Scan for the "Pre-Review Discussions" heading (text-node match only,
        // so we don't false-match parent containers that contain extra text).
        var nodes = document.querySelectorAll('h2,h3,h4,span,div,button');
        for (var i = 0; i < nodes.length; i++) {
            var node = nodes[i];
            var text = '';
            for (var j = 0; j < node.childNodes.length; j++) {
                if (node.childNodes[j].nodeType === 3) {
                    text += node.childNodes[j].nodeValue;
                }
            }
            if (text.trim() !== 'Pre-Review Discussions') { continue; }

            var wrap = node.parentElement || node;
            if (wrap.querySelector('#' + LINK_ID)) { return; }

                var link = document.createElement('a');
                link.id = LINK_ID;
                link.setAttribute('data-sid', String(sid));
                link.href = reportUrl;
                link.target = '_blank';
                link.rel = 'noopener noreferrer';
                link.style.cssText = 'display:inline-flex;align-items:center;gap:6px;margin-left:12px;font-weight:600;font-size:1em;line-height:1;vertical-align:middle;text-decoration:none;';

                var img = document.createElement('img');
                img.src = 'https://groundedai.company/veracity/logo_1.svg';
                img.alt = 'Veracity';
                img.style.cssText = 'height:1.1em;width:auto;vertical-align:middle;';
                link.appendChild(img);

                var label = document.createElement('span');
                label.textContent = 'Veracity Report';
                link.appendChild(label);

                wrap.appendChild(link);
            return;
        }
    }

    // Intercept Vue/history navigation so we react when the modal opens/closes.
    var _push = history.pushState.bind(history);
    history.pushState = function () {
        _push.apply(this, arguments);
        setTimeout(addLink, 200);
    };
    window.addEventListener('popstate', function () { setTimeout(addLink, 200); });

    // Also watch DOM mutations for when the modal renders.
    var observer = new MutationObserver(addLink);

    function init() {
        addLink();
        observer.observe(document.body, { childList: true, subtree: true });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
JS;

        /** @var \APP\template\TemplateManager $templateMgr */
        $templateMgr = $args[0];
        $templateMgr->addJavaScript(
            'veracity-report-link',
            $jsCode,
            ['inline' => true, 'contexts' => ['backend']]
        );

        return false;
    }
}

// For backwards compatibility -- expect this to be removed approx. OJS/OMP/OPS 3.6
if (!PKP_STRICT_MODE) {
    class_alias('\APP\plugins\generic\veracity\VeracityPlugin', '\VeracityPlugin');
}
