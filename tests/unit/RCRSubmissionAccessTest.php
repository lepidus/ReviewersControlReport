<?php

import('lib.pkp.tests.PKPTestCase');
import('plugins.generic.reviewersControlReport.classes.RCRSubmissionAccess');

class RCRSubmissionAccessTest extends PKPTestCase
{
    public function testAccessToEverySubmissionOpensAnySubmission()
    {
        $access = RCRSubmissionAccess::toEverySubmission();

        $this->assertTrue($access->canOpen(11));
        $this->assertTrue($access->canOpen(12));
    }

    public function testAccessToSomeSubmissionsOpensOnlyThem()
    {
        $access = RCRSubmissionAccess::toSubmissions([11, '13']);

        $this->assertTrue($access->canOpen(11));
        $this->assertTrue($access->canOpen(13));
        $this->assertFalse($access->canOpen(12));
    }

    public function testAccessToNoSubmissionOpensNone()
    {
        $this->assertFalse(RCRSubmissionAccess::toSubmissions([])->canOpen(11));
    }

    public function testReviewsOfSubmissionsItCannotOpenLoseTheirLink()
    {
        $reviews = RCRSubmissionAccess::toSubmissions([11])->withLinksItCanOpen($this->reviewsOf([11, 12]));

        $this->assertSame('https://example.test/11', $reviews[0]['url']);
        $this->assertSame('', $reviews[1]['url']);
        $this->assertSame('Submission 12', $reviews[1]['title']);
    }

    public function testReviewsKeepTheirLinkWhenItOpensEverySubmission()
    {
        $reviews = RCRSubmissionAccess::toEverySubmission()->withLinksItCanOpen($this->reviewsOf([11, 12]));

        $this->assertSame(['https://example.test/11', 'https://example.test/12'], array_column($reviews, 'url'));
    }

    private function reviewsOf(array $submissionIds): array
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

        return $reviews;
    }
}
