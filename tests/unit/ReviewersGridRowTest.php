<?php

use APP\plugins\generic\reviewersControlReport\classes\RCRReviewerDTO;
use APP\plugins\generic\reviewersControlReport\classes\RCRSubmissionAccess;
use APP\plugins\generic\reviewersControlReport\controllers\grid\ReviewersGridRow;
use APP\plugins\generic\reviewersControlReport\ReviewersControlReportPlugin;

require_once __DIR__ . '/../ReviewersControlReportTestCase.php';

class ReviewersGridRowTest extends ReviewersControlReportTestCase
{
    public function testReviewsOfSubmissionsTheUserCannotOpenLoseTheirLink()
    {
        $row = $this->createRow(RCRSubmissionAccess::toSubmissions([11]));
        $reviewer = $this->reviewerWithReviewsOf([11, 12]);
        $row->setData($reviewer);

        $reviews = $row->getReviews();

        $this->assertSame('https://example.test/11', $reviews[0]['url']);
        $this->assertSame('', $reviews[1]['url']);
        $this->assertSame('Submission 12', $reviews[1]['title']);
    }

    public function testReviewsKeepTheirLinkForWhoOpensEverySubmission()
    {
        $row = $this->createRow(RCRSubmissionAccess::toEverySubmission());
        $reviewer = $this->reviewerWithReviewsOf([11, 12]);
        $row->setData($reviewer);

        $this->assertSame(
            ['https://example.test/11', 'https://example.test/12'],
            array_column($row->getReviews(), 'url')
        );
    }

    public function testReviewsHaveNoLinkWhenTheRowKnowsNoAccess()
    {
        $row = new ReviewersGridRow($this->createStub(ReviewersControlReportPlugin::class));
        $reviewer = $this->reviewerWithReviewsOf([11]);
        $row->setData($reviewer);

        $this->assertSame('', $row->getReviews()[0]['url']);
    }

    private function createRow(RCRSubmissionAccess $submissionAccess): ReviewersGridRow
    {
        return new ReviewersGridRow($this->createStub(ReviewersControlReportPlugin::class), false, $submissionAccess);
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
