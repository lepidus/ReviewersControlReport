<?php

import('lib.pkp.classes.controllers.grid.GridCategoryRow');
import('lib.pkp.classes.linkAction.request.AjaxModal');
import('plugins.generic.reviewersControlReport.classes.RCRSubmissionAccess');

class ReviewersGridRow extends GridRow
{
    private $canEditUsers;
    private $submissionAccess;

    public function __construct(bool $canEditUsers = false, ?RCRSubmissionAccess $submissionAccess = null)
    {
        parent::__construct();
        $this->canEditUsers = $canEditUsers;
        $this->submissionAccess = $submissionAccess ?? RCRSubmissionAccess::toSubmissions([]);
    }

    public function initialize($request, $template = null)
    {
        $plugin = PluginRegistry::getPlugin('generic', 'ReviewersControlReportPlugin');
        parent::initialize($request, $plugin->getTemplateResource('gridRow.tpl'));

        if (!$this->canEditUsers) {
            return;
        }

        $rowId = $this->getId();
        $dispatcher = $request->getDispatcher();

        $this->addAction(new LinkAction(
            'edit',
            new AjaxModal(
                $dispatcher->url(
                    $request,
                    ROUTE_COMPONENT,
                    null,
                    'grid.settings.user.UserGridHandler',
                    'editUser',
                    null,
                    ['rowId' => $rowId]
                ),
                __('grid.user.edit'),
                'modal_edit',
                true
            ),
            __('grid.user.edit'),
            'edit'
        ));
    }

    public function getReviewsTemplate(): string
    {
        $plugin = PluginRegistry::getPlugin('generic', 'ReviewersControlReportPlugin');
        return $plugin->getTemplateResource('gridReviews.tpl');
    }

    public function getReviews()
    {
        $reviews = [];
        foreach ($this->getData()->getCompletedReviews() as $review) {
            if (!$this->submissionAccess->canOpen($review['submissionId'])) {
                $review['url'] = '';
            }
            $reviews[] = $review;
        }

        return $reviews;
    }
}
