<?php

import('lib.pkp.tests.PKPTestCase');
import('lib.pkp.classes.controllers.grid.GridRow');
import('lib.pkp.classes.core.PKPRequest');
import('lib.pkp.classes.core.Dispatcher');
import('plugins.generic.reviewersControlReport.classes.RCRReviewerDTO');
import('plugins.generic.reviewersControlReport.controllers.grid.ReviewersGridRow');

class ReviewersGridRowTest extends PKPTestCase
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
                ROUTE_COMPONENT,
                null,
                'plugins.generic.reviewersControlReport.controllers.grid.ReviewersGridHandler',
                'fetchReviews',
                null,
                ['reviewerId' => $reviewerId]
            )
            ->willReturn('https://example.test/fetch-reviews?reviewerId=7');

        $row = new ReviewersGridRow();
        $row->setId($reviewerId);
        $method = new ReflectionMethod($row, 'buildReviewsUrl');
        $method->setAccessible(true);

        $this->assertSame('https://example.test/fetch-reviews?reviewerId=7', $method->invoke($row, $request));
    }

    public function testRowOffersReviewsOnlyWhenTheReviewerCompletedSome()
    {
        $this->assertTrue($this->rowOfReviewerWithCompletedReviews(2)->hasReviews());
        $this->assertFalse($this->rowOfReviewerWithCompletedReviews(0)->hasReviews());
    }

    private function rowOfReviewerWithCompletedReviews(int $completedReviews): ReviewersGridRow
    {
        $row = new ReviewersGridRow();
        $reviewer = new RCRReviewerDTO(7, 'walter@example.test', 'Walter Salles', '', '', '', $completedReviews);
        $row->setData($reviewer);

        return $row;
    }
}
