<?php

use APP\plugins\generic\reviewersControlReport\classes\RCRReviewerDTO;
use APP\plugins\generic\reviewersControlReport\classes\RCRSubmissionAccess;
use APP\plugins\generic\reviewersControlReport\controllers\grid\ReviewersGridRow;
use PKP\core\Dispatcher;
use PKP\core\PKPApplication;
use PKP\core\PKPRequest;
use PKP\linkAction\request\RedirectAction;

require_once __DIR__ . '/../ReviewersControlReportTestCase.php';

class ReviewersGridRowTest extends ReviewersControlReportTestCase
{
    public function testEditUserActionOpensTheUserPageOfTheJournalSettings()
    {
        $reviewerId = 7;
        $request = $this->createMock(PKPRequest::class);
        $dispatcher = $this->createMock(Dispatcher::class);
        $request->method('getDispatcher')->willReturn($dispatcher);
        $dispatcher->expects($this->once())
            ->method('url')
            ->with($request, PKPApplication::ROUTE_PAGE, null, 'management', 'settings', ['user', $reviewerId])
            ->willReturn('https://example.test/index.php/journal/management/settings/user/7');

        $row = new ReviewersGridRow(true);
        $row->setId($reviewerId);
        $method = new ReflectionMethod($row, 'getEditUserAction');
        $action = $method->invoke($row, $request);

        $actionRequest = $action->getActionRequest();
        $this->assertInstanceOf(RedirectAction::class, $actionRequest);
        $this->assertSame('https://example.test/index.php/journal/management/settings/user/7', $actionRequest->getUrl());
    }

    public function testReviewsOfSubmissionsTheUserCannotOpenLoseTheirLink()
    {
        $row = new ReviewersGridRow(false, RCRSubmissionAccess::toSubmissions([11]));
        $reviewer = $this->reviewerWithReviewsOf([11, 12]);
        $row->setData($reviewer);

        $reviews = $row->getReviews();

        $this->assertSame('https://example.test/11', $reviews[0]['url']);
        $this->assertSame('', $reviews[1]['url']);
        $this->assertSame('Submission 12', $reviews[1]['title']);
    }

    public function testReviewsKeepTheirLinkForWhoOpensEverySubmission()
    {
        $row = new ReviewersGridRow(true, RCRSubmissionAccess::toEverySubmission());
        $reviewer = $this->reviewerWithReviewsOf([11, 12]);
        $row->setData($reviewer);

        $this->assertSame(
            ['https://example.test/11', 'https://example.test/12'],
            array_column($row->getReviews(), 'url')
        );
    }

    public function testReviewsHaveNoLinkWhenTheRowKnowsNoAccess()
    {
        $row = new ReviewersGridRow();
        $reviewer = $this->reviewerWithReviewsOf([11]);
        $row->setData($reviewer);

        $this->assertSame('', $row->getReviews()[0]['url']);
    }

    private function reviewerWithReviewsOf(array $submissionIds): RCRReviewerDTO
    {
        $reviews = array_map(fn (int $submissionId) => [
            'submissionId' => $submissionId,
            'title' => 'Submission ' . $submissionId,
            'url' => 'https://example.test/' . $submissionId,
            'dateCompleted' => '2026-01-15',
        ], $submissionIds);

        return new RCRReviewerDTO(7, 'walter@example.test', 'Walter Salles', '', '', '', count($reviews), $reviews);
    }
}
