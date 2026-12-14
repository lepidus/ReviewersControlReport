<?php

import('lib.pkp.classes.controllers.grid.GridHandler');
import('plugins.generic.reviewersControlReport.controllers.grid.ReviewersGridCellProvider');
import('plugins.generic.reviewersControlReport.classes.ReviewersControlReportDAO');
import('plugins.generic.reviewersControlReport.classes.RCRSubmissionAccess');
import('plugins.generic.reviewersControlReport.classes.RCRReviewersFilter');
import('lib.pkp.classes.core.JSONMessage');

class ReviewersGridHandler extends GridHandler
{
    private $contextId;
    private $submissionAccess;
    private $hiddenSubmissionIds;

    public function __construct()
    {
        parent::__construct();

        $this->addRoleAssignment(
            array(ROLE_ID_SITE_ADMIN, ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR),
            array(
                'fetchGrid',
                'fetchRow',
                'fetchReviews',
            )
        );
    }

    public function authorize($request, &$args, $roleAssignments)
    {
        import('lib.pkp.classes.security.authorization.ContextAccessPolicy');
        $this->addPolicy(new ContextAccessPolicy($request, $roleAssignments));

        return parent::authorize($request, $args, $roleAssignments);
    }

    public function initialize($request, $args = null)
    {
        parent::initialize($request, $args);

        $context = $request->getContext();
        $this->contextId = $context->getId();

        AppLocale::requireComponents(
            LOCALE_COMPONENT_PKP_USER,
            LOCALE_COMPONENT_PKP_MANAGER,
            LOCALE_COMPONENT_APP_MANAGER,
            LOCALE_COMPONENT_PKP_SUBMISSION
        );

        $cellProvider = new ReviewersGridCellProvider();

        $alignRight = ['alignment' => COLUMN_ALIGNMENT_RIGHT];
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
        $contextId = $this->getContextId();
        $rangeInfo = $this->getGridRangeInfo($request, $this->getId());

        $reviewersControlReportDAO = new ReviewersControlReportDAO();
        return $reviewersControlReportDAO->getReviewersPage(
            $contextId,
            $rangeInfo,
            $this->createFilter((array) $filter),
            $this->getSubmissionIdsHiddenFromCurrentUser()
        );
    }

    protected function getFilterForm()
    {
        return $this->getPluginTemplate('gridFilter.tpl');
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
        import('plugins.generic.reviewersControlReport.controllers.grid.ReviewersGridRow');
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
        return new JSONMessage(true, $templateManager->fetch($this->getPluginTemplate('gridReviews.tpl')));
    }

    protected function getPluginTemplate(string $template): string
    {
        return PluginRegistry::getPlugin('generic', 'ReviewersControlReportPlugin')->getTemplateResource($template);
    }

    public function getSubmissionIdsHiddenFromCurrentUser(): array
    {
        if ($this->hiddenSubmissionIds === null) {
            $this->hiddenSubmissionIds = (new ReviewersControlReportDAO())->getSubmissionIdsHiddenFrom(
                Application::get()->getRequest()->getUser(),
                (int) $this->getContextId()
            );
        }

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
        $roles = (array) $this->getAuthorizedContextObject(ASSOC_TYPE_USER_ROLES);

        return (bool) array_intersect([ROLE_ID_SITE_ADMIN, ROLE_ID_MANAGER], $roles);
    }

    /**
     * Section editors can see the grid, but the core user grid only lets
     * managers and site administrators edit users.
     */
    public function canCurrentUserEditUsers(): bool
    {
        $roles = (array) $this->getAuthorizedContextObject(ASSOC_TYPE_USER_ROLES);

        return (bool) array_intersect([ROLE_ID_SITE_ADMIN, ROLE_ID_MANAGER], $roles);
    }

    public function initFeatures($request, $args)
    {
        import('plugins.generic.reviewersControlReport.controllers.grid.ReviewersGridPagingFeature');
        return array(new ReviewersGridPagingFeature());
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
