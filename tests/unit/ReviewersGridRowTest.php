<?php

import('lib.pkp.tests.PKPTestCase');
import('lib.pkp.classes.controllers.grid.GridRow');
import('plugins.generic.reviewersControlReport.classes.RCRReviewerDTO');
import('plugins.generic.reviewersControlReport.classes.RCRSubmissionAccess');
import('plugins.generic.reviewersControlReport.controllers.grid.ReviewersGridRow');

class ReviewersGridRowTest extends PKPTestCase
{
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
        $reviews = [];
        foreach ($submissionIds as $submissionId) {
            $reviews[] = [
                'submissionId' => $submissionId,
                'title' => 'Submission ' . $submissionId,
                'url' => 'https://example.test/' . $submissionId,
                'dateCompleted' => '2026-01-15',
            ];
        }

        return new RCRReviewerDTO(7, 'walter@example.test', 'Walter Salles', '', '', '', count($reviews), $reviews);
    }
}
