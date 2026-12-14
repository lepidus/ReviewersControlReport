<?php

namespace APP\plugins\generic\reviewersControlReport\controllers\grid;

use APP\core\Application;
use APP\plugins\generic\reviewersControlReport\classes\RCRReviewersFilter;
use APP\plugins\generic\reviewersControlReport\classes\RCRSubmissionAccess;
use APP\plugins\generic\reviewersControlReport\classes\ReviewersControlReportDAO;
use APP\plugins\generic\reviewersControlReport\ReviewersControlReportPlugin;
use APP\template\TemplateManager;
use PKP\controllers\grid\GridColumn;
use PKP\controllers\grid\GridHandler;
use PKP\core\JSONMessage;
use PKP\security\authorization\ContextAccessPolicy;
use PKP\security\Role;

class ReviewersGridHandler extends GridHandler
{
    private $contextId;
    private ReviewersControlReportPlugin $plugin;
    private ?RCRSubmissionAccess $submissionAccess = null;
    private ?array $hiddenSubmissionIds = null;

    public function __construct(ReviewersControlReportPlugin $plugin)
    {
        parent::__construct();
        $this->plugin = $plugin;

        $this->addRoleAssignment(
            [Role::ROLE_ID_SITE_ADMIN, Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR],
            [
                'fetchGrid',
                'fetchRow',
                'fetchReviews',
            ]
        );
    }

    public function authorize($request, &$args, $roleAssignments)
    {
        $this->addPolicy(new ContextAccessPolicy($request, $roleAssignments));

        return parent::authorize($request, $args, $roleAssignments);
    }

    public function initialize($request, $args = null)
    {
        parent::initialize($request, $args);

        $context = $request->getContext();
        $this->contextId = $context->getId();

        $cellProvider = new ReviewersGridCellProvider();

        $alignRight = ['alignment' => GridColumn::COLUMN_ALIGNMENT_RIGHT];
        $columnsInfo = [
            ['id' => 'fullName', 'title' => 'plugins.reports.reviewersControlReport.field.fullName', 'flags' => ['width' => 20]],
            ['id' => 'email', 'title' => 'plugins.reports.reviewersControlReport.field.email', 'flags' => ['width' => 22]],
            ['id' => 'affiliation', 'title' => 'plugins.reports.reviewersControlReport.field.affiliation', 'flags' => ['width' => 22]],
            ['id' => 'interests', 'title' => 'plugins.reports.reviewersControlReport.field.interests', 'flags' => ['width' => 16]],
            ['id' => 'score', 'title' => 'plugins.reports.reviewersControlReport.field.qualityAverage', 'flags' => ['width' => 10] + $alignRight],
            ['id' => 'totalReviews', 'title' => 'plugins.reports.reviewersControlReport.field.reviewedSubmissionsTotal', 'flags' => ['width' => 10] + $alignRight],
        ];

        foreach ($columnsInfo as $columnInfo) {
            $this->addColumn(
                new GridColumn(
                    $columnInfo['id'],
                    $columnInfo['title'],
                    null,
                    null,
                    $cellProvider,
                    $columnInfo['flags']
                )
            );
        }
    }

    protected function loadData($request, $filter)
    {
        return (new ReviewersControlReportDAO())->getReviewersPage(
            $this->getContextId(),
            $this->getGridRangeInfo($request, $this->getId()),
            $this->createFilter((array) $filter),
            $this->getSubmissionIdsHiddenFromCurrentUser()
        );
    }

    protected function getFilterForm()
    {
        return $this->plugin->getTemplateResource('gridFilter.tpl');
    }

    protected function isFilterFormCollapsible()
    {
        return false;
    }

    public function getFilterSelectionData($request)
    {
        return RCRReviewersFilter::fromValues(
            $this->stringOrNull($request->getUserVar('orderBy')),
            $this->stringOrNull($request->getUserVar('orderDirection')),
            $this->stringOrNull($request->getUserVar('search')),
            filter_var($request->getUserVar('withCompletedReviewsOnly'), FILTER_VALIDATE_BOOLEAN)
        )->toArray();
    }

    protected function renderFilter($request, $filterData = [])
    {
        $defaultDirections = RCRReviewersFilter::getSortableColumns();
        $sortableColumns = [];
        $headerIndex = 0;
        foreach ($this->getColumns() as $column) {
            if ($column->hasFlag('indent')) {
                continue;
            }
            if (isset($defaultDirections[$column->getId()])) {
                $sortableColumns[] = [
                    'headerIndex' => $headerIndex,
                    'orderBy' => $column->getId(),
                    'defaultDirection' => $defaultDirections[$column->getId()],
                ];
            }
            $headerIndex++;
        }

        return parent::renderFilter($request, array_merge($filterData, [
            'sortableColumns' => $sortableColumns,
            'filterSelectionJson' => $this->createFilter($this->getFilterSelectionData($request))->toScriptJson(),
            'pageParamName' => self::getPageParamName($this->getId()),
        ]));
    }

    private function createFilter(array $filterSelectionData): RCRReviewersFilter
    {
        return RCRReviewersFilter::fromValues(
            $filterSelectionData['orderBy'] ?? null,
            $filterSelectionData['orderDirection'] ?? null,
            $filterSelectionData['search'] ?? null,
            (bool) ($filterSelectionData['withCompletedReviewsOnly'] ?? false)
        );
    }

    private function stringOrNull($value): ?string
    {
        return is_string($value) ? $value : null;
    }

    protected function getRowInstance()
    {
        return new ReviewersGridRow($this->canCurrentUserEditUsers());
    }

    public function fetchReviews($args, $request): JSONMessage
    {
        $reviewersControlReportDAO = new ReviewersControlReportDAO();
        $completedReviews = $reviewersControlReportDAO->getCompletedReviews(
            (int) $this->getContextId(),
            null,
            (int) ($args['reviewerId'] ?? 0),
            $this->getSubmissionIdsHiddenFromCurrentUser()
        );
        $reviews = $this->getSubmissionAccessOfCurrentUser()->withLinksItCanOpen(
            $reviewersControlReportDAO->getReviewsOfTheGrid($completedReviews)
        );

        $templateManager = TemplateManager::getManager($request);
        $templateManager->assign([
            'reviews' => $reviews,
            'columnsCount' => $this->getColumnsCount('indent'),
        ]);
        return new JSONMessage(true, $templateManager->fetch($this->plugin->getTemplateResource('gridReviews.tpl')));
    }

    public function getSubmissionIdsHiddenFromCurrentUser(): array
    {
        $this->hiddenSubmissionIds ??= (new ReviewersControlReportDAO())->getSubmissionIdsHiddenFrom(
            Application::get()->getRequest()->getUser(),
            (int) $this->getContextId()
        );

        return $this->hiddenSubmissionIds;
    }

    public function getSubmissionAccessOfCurrentUser(): RCRSubmissionAccess
    {
        if ($this->submissionAccess === null) {
            $this->submissionAccess = $this->isCurrentUserManager()
                ? RCRSubmissionAccess::toEverySubmission()
                : RCRSubmissionAccess::toSubmissions(
                    (new ReviewersControlReportDAO())->getAssignedSubmissionIds(
                        (int) Application::get()->getRequest()->getUser()->getId(),
                        (int) $this->getContextId()
                    )
                );
        }

        return $this->submissionAccess;
    }

    private function isCurrentUserManager(): bool
    {
        $roles = (array) $this->getAuthorizedContextObject(Application::ASSOC_TYPE_USER_ROLES);

        return (bool) array_intersect([Role::ROLE_ID_SITE_ADMIN, Role::ROLE_ID_MANAGER], $roles);
    }

    /**
     * Section editors reach this grid, but the user page sits under the
     * journal settings, which CanAccessSettingsPolicy opens only to site
     * administrators and to managers allowed to change the settings.
     */
    public function canCurrentUserEditUsers(): bool
    {
        $userGroups = (array) $this->getAuthorizedContextObject(Application::ASSOC_TYPE_USER_GROUP);
        foreach ($userGroups as $userGroup) {
            if ($userGroup->roleId == Role::ROLE_ID_SITE_ADMIN) {
                return true;
            }
            if ($userGroup->roleId == Role::ROLE_ID_MANAGER && $userGroup->permitSettings) {
                return true;
            }
        }

        return false;
    }

    public function initFeatures($request, $args)
    {
        return [new ReviewersGridPagingFeature()];
    }

    public function getGridRangeInfo($request, $rangeName, $contextData = null)
    {
        return (new ReviewersControlReportDAO())->boundRange(parent::getGridRangeInfo($request, $rangeName, $contextData));
    }

    private function getContextId()
    {
        return $this->contextId;
    }
}
