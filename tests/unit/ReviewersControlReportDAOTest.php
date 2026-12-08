<?php

import('lib.pkp.tests.PKPTestCase');
import('classes.core.PageRouter');
import('lib.pkp.classes.core.Dispatcher');
import('lib.pkp.classes.submission.reviewAssignment.ReviewAssignment');
import('plugins.generic.reviewersControlReport.classes.RCRCompletedReview');
import('plugins.generic.reviewersControlReport.classes.ReviewersControlReportDAO');

class ReviewersControlReportDAOTest extends PKPTestCase
{
    public function testReviewOfTheGridCarriesItsTitleLinkAndCompletionDate()
    {
        $dao = new TestableReviewersControlReportDAO();
        $dao->workflowUrl = 'https://example.test/workflow';

        $review = $dao->getReviewsOfTheGrid([$this->completedReviewOfTitle('Central do Brasil')])[0];

        $this->assertSame(100, $review['submissionId']);
        $this->assertSame('Central do Brasil', $review['title']);
        $this->assertSame('https://example.test/workflow', $review['url']);
        $this->assertSame('2026-01-15', $review['dateCompleted']);
    }

    public function testSubmissionTitleIsCarriedAsPlainTextWithoutItsInlineMarkup()
    {
        $dao = new TestableReviewersControlReportDAO();

        $review = $dao->getReviewsOfTheGrid([
            $this->completedReviewOfTitle('The <i>Homo sapiens</i> &lt;script&gt; case'),
        ])[0];

        $this->assertSame('The Homo sapiens <script> case', $review['title']);
    }

    public function testHostileSubmissionTitleIsNeverMarkup()
    {
        $dao = new TestableReviewersControlReportDAO();

        $review = $dao->getReviewsOfTheGrid([
            $this->completedReviewOfTitle('<img src=x onerror=alert(1)>'),
        ])[0];

        $this->assertStringNotContainsString('<img', $review['title']);
        $this->assertStringNotContainsString('onerror', $review['title']);
    }

    public function testLongSubmissionTitleIsShownInFull()
    {
        $dao = new TestableReviewersControlReportDAO();
        $title = 'Developing efficacy beliefs in the classroom: a study of novice teachers and their mentors';

        $review = $dao->getReviewsOfTheGrid([$this->completedReviewOfTitle($title)])[0];

        $this->assertSame($title, $review['title']);
    }

    public function testReviewedSubmissionLinksToTheWorkflowStageTheUserMayOpen()
    {
        $this->requestWithoutSession();

        $url = (new ReviewersControlReportDAO())->getSubmissionWorkflowUrl(100);

        $this->assertStringEndsWith('/workflow/access/100', $url);
    }

    private function requestWithoutSession()
    {
        Registry::delete('request');
        $application = Application::get();
        $request = $application->getRequest();
        $router = new PageRouter();
        $router->setApplication($application);
        $dispatcher = new Dispatcher();
        $dispatcher->setApplication($application);
        $router->setDispatcher($dispatcher);
        $request->setRouter($router);
        $request->setDispatcher($application->getDispatcher());

        return $request;
    }

    private function completedReviewOfTitle(string $title): RCRCompletedReview
    {
        return new RCRCompletedReview(
            11,
            100,
            $title,
            1,
            '2026-01-02 10:00:00',
            '2026-01-20 00:00:00',
            '2026-01-15 14:32:00',
            SUBMISSION_REVIEWER_RECOMMENDATION_ACCEPT,
            4
        );
    }
}

class TestableReviewersControlReportDAO extends ReviewersControlReportDAO
{
    public $workflowUrl;

    public function getSubmissionWorkflowUrl($submissionId)
    {
        return $this->workflowUrl;
    }
}
