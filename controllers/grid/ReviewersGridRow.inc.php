<?php

import('lib.pkp.classes.controllers.grid.GridCategoryRow');
import('lib.pkp.classes.linkAction.request.AjaxModal');

class ReviewersGridRow extends GridRow
{
    private $canEditUsers;
    private $reviewsUrl = '';

    public function __construct(bool $canEditUsers = false)
    {
        parent::__construct();
        $this->canEditUsers = $canEditUsers;
    }

    public function initialize($request, $template = null)
    {
        $plugin = PluginRegistry::getPlugin('generic', 'ReviewersControlReportPlugin');
        parent::initialize($request, $plugin->getTemplateResource('gridRow.tpl'));

        $this->reviewsUrl = $this->buildReviewsUrl($request);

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

    protected function buildReviewsUrl($request): string
    {
        return $request->getDispatcher()->url(
            $request,
            ROUTE_COMPONENT,
            null,
            'plugins.generic.reviewersControlReport.controllers.grid.ReviewersGridHandler',
            'fetchReviews',
            null,
            ['reviewerId' => $this->getId()]
        );
    }

    public function hasReviews(): bool
    {
        return $this->getData()->getTotalReviewedSubmissions() > 0;
    }

    public function getReviewsUrl(): string
    {
        return $this->reviewsUrl;
    }
}
