<?php

use APP\core\Application;
use APP\plugins\generic\reviewersControlReport\classes\RCRReviewerDTO;
use APP\plugins\generic\reviewersControlReport\controllers\grid\ReviewersGridRow;
use APP\plugins\generic\reviewersControlReport\ReviewersControlReportPlugin;
use PKP\core\Dispatcher;
use PKP\core\PKPRequest;

require_once __DIR__ . '/../ReviewersControlReportTestCase.php';

class ReviewersGridRowTest extends ReviewersControlReportTestCase
{
    public function testReviewsAreFetchedFromTheGridForTheReviewerOfTheRow()
    {
        $reviewerId = 7;
        $request = $this->createMock(PKPRequest::class);
        $dispatcher = $this->createMock(Dispatcher::class);
        $request->method('getDispatcher')->willReturn($dispatcher);
        $dispatcher->expects($this->once())
            ->method('url')
            ->with(
                $request,
                Application::ROUTE_COMPONENT,
                null,
                'plugins.generic.reviewersControlReport.controllers.grid.ReviewersGridHandler',
                'fetchReviews',
                null,
                ['reviewerId' => $reviewerId]
            )
            ->willReturn('https://example.test/fetch-reviews?reviewerId=7');

        $row = $this->createRow();
        $row->setId($reviewerId);
        $method = new ReflectionMethod($row, 'buildReviewsUrl');

        $this->assertSame('https://example.test/fetch-reviews?reviewerId=7', $method->invoke($row, $request));
    }

    public function testRowOffersReviewsOnlyWhenTheReviewerCompletedSome()
    {
        $this->assertTrue($this->rowOfReviewerWithCompletedReviews(2)->hasReviews());
        $this->assertFalse($this->rowOfReviewerWithCompletedReviews(0)->hasReviews());
    }

    private function rowOfReviewerWithCompletedReviews(int $completedReviews): ReviewersGridRow
    {
        $row = $this->createRow();
        $reviewer = new RCRReviewerDTO(7, 'walter@example.test', 'Walter Salles', '', '', '', $completedReviews);
        $row->setData($reviewer);

        return $row;
    }

    private function createRow(): ReviewersGridRow
    {
        return new ReviewersGridRow($this->createStub(ReviewersControlReportPlugin::class));
    }
}
