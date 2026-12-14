<?php

/**
 * @file plugins/reports/reviewersControlReport/ReviewersControlReportReportPlugin.inc.php
 *
 * Copyright (c) 2019-2023 Lepidus Tecnologia
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ReviewersControlReportReportPlugin
 * @ingroup plugin_reports_reviewersControlReport
 *
 * @brief reviewersControlReport plugin class
 */

import('lib.pkp.classes.plugins.ReportPlugin');
import('plugins.generic.reviewersControlReport.classes.ReviewersControlReportForm');
import('plugins.generic.reviewersControlReport.classes.ReviewersControlReportDAO');

class ReviewersControlReportReportPlugin extends ReportPlugin
{
    public function register($category, $path, $mainContextId = null): ?bool
    {
        $success = parent::register($category, $path, $mainContextId);
        if ($success && Config::getVar('general', 'installed')) {
            $this->addLocaleData();
            return true;
        }
        return $success;
    }

    public function getName(): string
    {
        return 'ReviewersControlReportReportPlugin';
    }

    public function getDisplayName(): string
    {
        return __('plugins.reports.reviewersControlReport.displayName');
    }

    public function getDescription(): string
    {
        return __('plugins.reports.reviewersControlReport.description');
    }

    public function display($args, $request): void
    {
        AppLocale::requireComponents(
            LOCALE_COMPONENT_PKP_GRID
        );

        $form = new ReviewersControlReportForm($this);

        if ($request->isPost()) {
            $form->readInputData();
            if ($form->validate()) {
                $form->generateReport($request);
                return;
            }
        } else {
            $form->initData();
        }

        $templateManager = TemplateManager::getManager($request);
        $templateManager->addStyleSheet(
            'reviewersControlReport',
            $this->getStyleSheetUrl($request),
            ['contexts' => 'backend']
        );
        $templateManager->assign([
            'breadcrumbs' => [
                [
                    'id' => 'reports',
                    'name' => __('manager.statistics.reports'),
                    'url' => $request->getRouter()->url($request, null, 'stats', 'reports'),
                ],
                [
                    'id' => 'reviewersControlReport',
                    'name' => __('plugins.reports.reviewersControlReport.displayName')
                ],
            ],
            'pageTitle' => __('plugins.reports.reviewersControlReport.displayName'),
            'hiddenReviewsNotice' => $this->getHiddenReviewsNotice($request),
            'reportTypes' => [
                ReviewersControlReportForm::REPORT_TYPE_REVIEWERS => __('plugins.reports.reviewersControlReport.reportType.reviewers'),
                ReviewersControlReportForm::REPORT_TYPE_REVIEWS => __('plugins.reports.reviewersControlReport.reportType.reviews'),
            ],
        ]);
        $form->display($request);
    }

    public function getHiddenReviewsNotice($request): string
    {
        $contextId = (int) $request->getContext()->getId();
        $reviewersControlReportDAO = new ReviewersControlReportDAO();
        $hiddenSubmissionIds = $reviewersControlReportDAO->getSubmissionIdsHiddenFrom($request->getUser(), $contextId);

        return $reviewersControlReportDAO->hasCompletedReviewsOf($contextId, $hiddenSubmissionIds)
            ? __('plugins.reports.reviewersControlReport.reviewsOfAuthoredSubmissionsHidden')
            : '';
    }

    /**
     * Versioned by the file itself: OJS would add its own version only, so
     * browsers would keep using a cached copy after the stylesheet changes.
     */
    public function getStyleSheetUrl($request): string
    {
        $styleSheet = 'styles/reviewersControlReport.css';
        return $request->getBaseUrl() . '/' . $this->getPluginPath() . '/' . $styleSheet
            . '?v=' . filemtime(__DIR__ . '/' . $styleSheet);
    }
}
