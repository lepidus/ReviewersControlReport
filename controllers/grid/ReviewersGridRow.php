<?php

namespace APP\plugins\generic\reviewersControlReport\controllers\grid;

use APP\plugins\generic\reviewersControlReport\classes\RCRSubmissionAccess;
use PKP\controllers\grid\GridRow;
use PKP\core\PKPApplication;
use PKP\linkAction\LinkAction;
use PKP\linkAction\request\RedirectAction;
use PKP\plugins\PluginRegistry;

class ReviewersGridRow extends GridRow
{
    private bool $canEditUsers;
    private RCRSubmissionAccess $submissionAccess;

    public function __construct(bool $canEditUsers = false, ?RCRSubmissionAccess $submissionAccess = null)
    {
        parent::__construct();
        $this->canEditUsers = $canEditUsers;
        $this->submissionAccess = $submissionAccess ?? RCRSubmissionAccess::toSubmissions([]);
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

    public function getReviewsTemplate(): string
    {
        return $this->getPlugin()->getTemplateResource('gridReviews.tpl');
    }

    private function getPlugin()
    {
        return PluginRegistry::getPlugin('generic', 'ReviewersControlReportPlugin');
    }

    public function getReviews()
    {
        return array_map(
            fn (array $review) => $this->submissionAccess->canOpen($review['submissionId'])
                ? $review
                : [...$review, 'url' => ''],
            $this->getData()->getCompletedReviews()
        );
    }
}
