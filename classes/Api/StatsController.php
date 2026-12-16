<?php
/**
 * @file classes/Api/StatsController.php
 *
 * Copyright (c) 2026 Veracity
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class StatsController
 * @brief API for the Veracity page of the Statistics menu, open to the same roles as that page.
 *
 * GET api/v1/veracityStats?dateStart=Y-m-d&dateEnd=Y-m-d returns the statistics of
 * QualityStats::getStats() for the timeframe, plus currentYear, which does not depend on
 * it, as QualityStats::getCurrentYear() gives it, and the journal's usage as
 * UsageTracker::getUsage() gives it. Both dates are optional. submissions is null for
 * section editors, who may not be assigned to all of them.
 *
 * POST api/v1/veracityStats/results?skip=0 stores a batch of results that are not known
 * yet, see ResultCollector::collect().
 */

namespace APP\plugins\generic\veracity\classes\Api;

use APP\core\Application;
use APP\plugins\generic\veracity\classes\QualityStats;
use APP\plugins\generic\veracity\classes\ResultCollector;
use APP\plugins\generic\veracity\classes\UsageTracker;
use APP\plugins\generic\veracity\VeracityPlugin;
use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;
use PKP\core\PKPBaseController;
use PKP\core\PKPRequest;
use PKP\security\authorization\ContextAccessPolicy;
use PKP\security\authorization\UserRolesRequiredPolicy;
use PKP\security\Role;

class StatsController extends PKPBaseController
{
    public function __construct(private VeracityPlugin $plugin)
    {
    }

    /** @copydoc PKPBaseController::getHandlerPath() */
    public function getHandlerPath(): string
    {
        return 'veracityStats';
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
            ]),
        ];
    }

    /** @copydoc PKPBaseController::getGroupRoutes() */
    public function getGroupRoutes(): void
    {
        Route::get('', $this->get(...))->name('veracity.stats.get');
        Route::post('results', $this->collect(...))->name('veracity.stats.collect');
    }

    /** @copydoc PKPBaseController::authorize() */
    public function authorize(PKPRequest $request, array &$args, array $roleAssignments): bool
    {
        $this->addPolicy(new UserRolesRequiredPolicy($request), true);
        $this->addPolicy(new ContextAccessPolicy($request, $roleAssignments));

        return parent::authorize($request, $args, $roleAssignments);
    }

    public function get(Request $illuminateRequest): JsonResponse
    {
        $dateStart = $illuminateRequest->query('dateStart') ?: null;
        $dateEnd = $illuminateRequest->query('dateEnd') ?: null;
        if (!$this->isDate($dateStart) || !$this->isDate($dateEnd)) {
            return response()->json(
                ['error' => __('plugins.generic.veracity.stats.invalidDate')],
                Response::HTTP_BAD_REQUEST
            );
        }

        $contextId = $this->getRequest()->getContext()->getId();
        $qualityStats = new QualityStats($this->plugin);
        $stats = $qualityStats->getStats($contextId, $dateStart, $dateEnd);
        $canSeeSubmissions = array_intersect(
            [Role::ROLE_ID_SITE_ADMIN, Role::ROLE_ID_MANAGER],
            $this->getAuthorizedContextObject(Application::ASSOC_TYPE_USER_ROLES)
        );

        return response()->json(array_merge($stats, [
            'submissions' => $canSeeSubmissions ? $stats['submissions'] : null,
            'currentYear' => $qualityStats->getCurrentYear($contextId),
            'usage' => (new UsageTracker($this->plugin))->getUsage($contextId),
        ]));
    }

    public function collect(Request $illuminateRequest): JsonResponse
    {
        return response()->json((new ResultCollector($this->plugin))->collect(
            $this->getRequest()->getContext()->getId(),
            max(0, (int) $illuminateRequest->query('skip'))
        ));
    }

    /**
     * Whether a date parameter is empty or a valid Y-m-d date.
     */
    private function isDate(mixed $date): bool
    {
        if ($date === null) {
            return true;
        }

        $parsed = is_string($date) ? DateTimeImmutable::createFromFormat('Y-m-d', $date) : false;

        return $parsed && $parsed->format('Y-m-d') === $date;
    }
}
