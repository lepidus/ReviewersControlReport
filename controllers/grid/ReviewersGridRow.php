<?php

namespace APP\plugins\generic\reviewersControlReport\controllers\grid;

use PKP\controllers\grid\GridRow;
use PKP\core\PKPApplication;
use PKP\linkAction\LinkAction;
use PKP\linkAction\request\RedirectAction;
use PKP\plugins\PluginRegistry;

class ReviewersGridRow extends GridRow
{
    private bool $canEditUsers;
    private string $reviewsUrl = '';

    public function __construct(bool $canEditUsers = false)
    {
        parent::__construct();
        $this->canEditUsers = $canEditUsers;
    }

    /**
     * The user page sits under the journal settings, so the row offers the
     * action only to those who may open them.
     */
    public function canEditUsers(): bool
    {
        return $this->canEditUsers;
    }

    public function initialize($request, $template = null)
    {
        parent::initialize($request, $this->getPlugin()->getTemplateResource('gridRow.tpl'));

        $this->reviewsUrl = $this->buildReviewsUrl($request);

        if ($this->canEditUsers) {
            $this->addAction($this->getEditUserAction($request));
        }
    }

    protected function getEditUserAction($request): LinkAction
    {
        $editUserUrl = $request->getDispatcher()->url(
            $request,
            PKPApplication::ROUTE_PAGE,
            null,
            'management',
            'settings',
            ['user', $this->getId()]
        );

        return new LinkAction(
            'edit',
            new RedirectAction($editUserUrl),
            __('grid.user.edit'),
            'edit'
        );
    }

    protected function buildReviewsUrl($request): string
    {
        return $request->getDispatcher()->url(
            $request,
            PKPApplication::ROUTE_COMPONENT,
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

    private function getPlugin()
    {
        return PluginRegistry::getPlugin('generic', 'ReviewersControlReportPlugin');
    }
}
