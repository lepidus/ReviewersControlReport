<?php

import('lib.pkp.tests.DatabaseTestCase');
import('lib.pkp.classes.db.DBResultRange');
import('plugins.generic.reviewersControlReport.classes.RCRClosedDateInterval');
import('plugins.generic.reviewersControlReport.classes.RCRReviewerDTO');
import('plugins.generic.reviewersControlReport.classes.ReviewersControlReportDAO');

require_once __DIR__ . '/../RCRReportFixtures.php';

use Illuminate\Database\Capsule\Manager as Capsule;

class CompletedReviewsQueryTest extends DatabaseTestCase
{
    use RCRReportFixtures;

    private $dao;
    private $locale = 'en_US';
    // Context ids of their own, so the reviews seeded in the test database
    // (all under journal 1) do not leak into the assertions
    private $contextId = 9001;
    private $otherContextId = 9002;
    private $reviewerId;
    private $submissionOfContext;
    private $submissionOfOtherContext;

    public function setUp(): void
    {
        parent::setUp();
        $this->dao = new ReviewersControlReportDAO();
        $this->reviewerId = $this->createUser();
        $this->submissionOfContext = $this->createSubmission($this->contextId, 'Central do Brasil');
        $this->submissionOfOtherContext = $this->createSubmission($this->otherContextId, 'Cidade de Deus');
    }

    protected function getAffectedTables()
    {
        return ['submissions', 'submission_settings', 'publications', 'publication_settings',
            'review_assignments', 'review_rounds', 'users', 'user_settings',
            'user_groups', 'user_group_settings', 'user_user_groups'];
    }

    private function createReviewAssignment($submissionId, $dateCompleted, $overrides = []): void
    {
        $this->createCompletedReview(
            $submissionId,
            $overrides['reviewerId'] ?? $this->reviewerId,
            $dateCompleted,
            $overrides
        );
    }

    public function testReturnsCompletedReviewsOfTheContextWhenNoIntervalIsGiven()
    {
        $this->createReviewAssignment($this->submissionOfContext, '2026-01-15 14:32:00');
        $this->createReviewAssignment($this->submissionOfContext, '2026-03-20 09:00:00');

        $completedReviews = $this->dao->getCompletedReviews($this->contextId, null);

        $this->assertCount(2, $completedReviews);
    }

    public function testDoesNotReturnReviewsOfAnotherContext()
    {
        $this->createReviewAssignment($this->submissionOfContext, '2026-01-15 14:32:00');
        $this->createReviewAssignment($this->submissionOfOtherContext, '2026-01-16 14:32:00');

        $completedReviews = $this->dao->getCompletedReviews($this->contextId, null);

        $this->assertCount(1, $completedReviews);
        $this->assertEquals('Central do Brasil', $completedReviews[0]->getSubmissionTitle());
    }

    public function testDoesNotReturnUnfinishedDeclinedOrCancelledReviews()
    {
        $this->createReviewAssignment($this->submissionOfContext, null);
        $this->createReviewAssignment($this->submissionOfContext, '2026-01-15 14:32:00', ['declined' => 1]);
        $this->createReviewAssignment($this->submissionOfContext, '2026-01-16 14:32:00', ['cancelled' => 1]);

        $completedReviews = $this->dao->getCompletedReviews($this->contextId, null);

        $this->assertEquals([], $completedReviews);
    }

    public function testReturnsOnlyReviewsCompletedInsideTheGivenInterval()
    {
        $this->createReviewAssignment($this->submissionOfContext, '2026-01-15 14:32:00');
        $this->createReviewAssignment($this->submissionOfContext, '2026-03-20 09:00:00');

        $interval = new RCRClosedDateInterval('2026-03-01', '2026-03-31');
        $completedReviews = $this->dao->getCompletedReviews($this->contextId, $interval);

        $this->assertCount(1, $completedReviews);
        $this->assertEquals('2026-03-20 09:00:00', $completedReviews[0]->getDateCompleted());
    }

    public function testIntervalIncludesReviewsCompletedAnyTimeOfTheBoundaryDays()
    {
        $this->createReviewAssignment($this->submissionOfContext, '2026-01-15 00:00:01');
        $this->createReviewAssignment($this->submissionOfContext, '2026-01-17 23:59:58');

        $interval = new RCRClosedDateInterval('2026-01-15', '2026-01-17');
        $completedReviews = $this->dao->getCompletedReviews($this->contextId, $interval);

        $this->assertCount(2, $completedReviews);
    }

    public function testQueriesDoNotGrowWithTheNumberOfCompletedReviews()
    {
        $this->createReviewAssignment($this->submissionOfContext, '2026-01-15 14:32:00');
        $this->createReviewAssignment($this->submissionOfContext, '2026-02-15 14:32:00');
        $queriesOfTwoReviews = $this->countQueriesOfCompletedReviews();

        $otherSubmission = $this->createSubmission($this->contextId, 'Ainda Estou Aqui');
        $this->createReviewAssignment($otherSubmission, '2026-03-15 14:32:00');
        $this->createReviewAssignment($otherSubmission, '2026-04-15 14:32:00');
        $queriesOfFourReviews = $this->countQueriesOfCompletedReviews();

        $this->assertSame($queriesOfTwoReviews, $queriesOfFourReviews);
    }

    public function testEachCompletedReviewCarriesTheTitleOfItsOwnSubmission()
    {
        $otherSubmission = $this->createSubmission($this->contextId, 'Ainda Estou Aqui');
        $this->createReviewAssignment($this->submissionOfContext, '2026-01-15 14:32:00');
        $this->createReviewAssignment($otherSubmission, '2026-03-15 14:32:00');

        $completedReviews = $this->dao->getCompletedReviews($this->contextId);

        $this->assertCount(2, $completedReviews);
        $this->assertEquals('Central do Brasil', $completedReviews[0]->getSubmissionTitle());
        $this->assertEquals('Ainda Estou Aqui', $completedReviews[1]->getSubmissionTitle());
    }

    public function testTitleLeftEmptyInTheCurrentLocaleFallsBackToTheSubmissionLocale()
    {
        $submissionId = $this->createSubmission($this->contextId, 'O Auto da Compadecida', 'fr_CA');
        $this->giveTheTitleAnEmptyTranslation($submissionId, $this->locale);
        $this->createReviewAssignment($submissionId, '2026-01-15 14:32:00');

        $completedReviews = $this->dao->getCompletedReviews($this->contextId);

        $this->assertEquals('O Auto da Compadecida', $completedReviews[0]->getSubmissionTitle());
    }

    public function testTitleIsLedByThePrefixOfItsLocale()
    {
        $this->givePublicationSetting($this->submissionOfContext, $this->locale, 'prefix', 'The');
        $this->createReviewAssignment($this->submissionOfContext, '2026-01-15 14:32:00');

        $completedReviews = $this->dao->getCompletedReviews($this->contextId);

        $this->assertEquals('The Central do Brasil', $completedReviews[0]->getSubmissionTitle());
    }

    public function testTitleIsNotLedByThePrefixOfAnotherLocale()
    {
        $this->givePublicationSetting($this->submissionOfContext, 'fr_CA', 'prefix', 'Le');
        $this->createReviewAssignment($this->submissionOfContext, '2026-01-15 14:32:00');

        $completedReviews = $this->dao->getCompletedReviews($this->contextId);

        $this->assertEquals('Central do Brasil', $completedReviews[0]->getSubmissionTitle());
    }

    public function testTitleIsFollowedByTheSubtitleOfItsLanguage()
    {
        $this->givePublicationSetting($this->submissionOfContext, $this->locale, 'subtitle', 'A Road Movie');
        $this->givePublicationSetting($this->submissionOfContext, 'fr_CA', 'subtitle', 'Un road movie');
        $this->createReviewAssignment($this->submissionOfContext, '2026-01-15 14:32:00');

        $completedReviews = $this->dao->getCompletedReviews($this->contextId);

        $this->assertEquals('Central do Brasil: A Road Movie', $completedReviews[0]->getSubmissionTitle());
    }

    public function testTitleIsFollowedByTheSubtitleOfAnotherLanguageWhenItsOwnLanguageHasNone()
    {
        $this->givePublicationSetting($this->submissionOfContext, 'fr_CA', 'subtitle', 'Un road movie');
        $this->createReviewAssignment($this->submissionOfContext, '2026-01-15 14:32:00');

        $completedReviews = $this->dao->getCompletedReviews($this->contextId);

        $this->assertEquals('Central do Brasil: Un road movie', $completedReviews[0]->getSubmissionTitle());
    }

    public function testTitleEndingInAQuestionMarkIsFollowedByTheSubtitleWithoutAColon()
    {
        $submissionId = $this->createSubmission($this->contextId, 'Que Horas Ela Volta?');
        $this->givePublicationSetting($submissionId, $this->locale, 'subtitle', 'A Family Drama');
        $this->createReviewAssignment($submissionId, '2026-01-15 14:32:00');

        $completedReviews = $this->dao->getCompletedReviews($this->contextId);

        $this->assertEquals('Que Horas Ela Volta? A Family Drama', $completedReviews[0]->getSubmissionTitle());
    }

    private function givePublicationSetting(int $submissionId, string $locale, string $settingName, string $value): void
    {
        $publicationId = Capsule::table('submissions')
            ->where('submission_id', $submissionId)
            ->value('current_publication_id');
        Capsule::table('publication_settings')->insert([
            'publication_id' => $publicationId,
            'locale' => $locale,
            'setting_name' => $settingName,
            'setting_value' => $value,
        ]);
    }

    private function giveTheTitleAnEmptyTranslation(int $submissionId, string $locale): void
    {
        $publicationId = Capsule::table('submissions')
            ->where('submission_id', $submissionId)
            ->value('current_publication_id');
        Capsule::table('publication_settings')->insert([
            'publication_id' => $publicationId,
            'locale' => $locale,
            'setting_name' => 'title',
            'setting_value' => '',
        ]);
    }

    public function testTotalsCountTheCompletedReviewsAndAverageTheirRatedQuality()
    {
        $this->createReviewAssignment($this->submissionOfContext, '2026-01-15 14:32:00', ['quality' => 4]);
        $this->createReviewAssignment($this->submissionOfContext, '2026-02-15 14:32:00', ['quality' => 5]);
        $this->createReviewAssignment($this->submissionOfContext, '2026-03-15 14:32:00', ['quality' => null]);
        $this->createReviewAssignment($this->submissionOfContext, null);
        $this->createReviewAssignment($this->submissionOfOtherContext, '2026-03-15 14:32:00', ['quality' => 1]);

        $reviewer = $this->reviewerOfThePage($this->reviewerId);

        $this->assertSame(3, $reviewer->getTotalReviewedSubmissions());
        $this->assertSame('4.50', $reviewer->getQualityAverage());
    }

    public function testTotalsLeaveOutReviewersWithoutCompletedReviews()
    {
        $reviewerWithoutReviews = $this->createUser(['userName' => 'fernanda.montenegro']);
        $this->createReviewAssignment($this->submissionOfContext, '2026-01-15 14:32:00');

        $reviewer = $this->reviewerOfThePage($reviewerWithoutReviews);

        $this->assertSame(0, $reviewer->getTotalReviewedSubmissions());
        $this->assertSame('', $reviewer->getQualityAverage());
    }

    private function reviewerOfThePage(int $reviewerId): RCRReviewerDTO
    {
        $this->giveUserTheRole($reviewerId, ROLE_ID_REVIEWER, $this->contextId);
        $reviewers = $this->dao->getReviewersPage($this->contextId, new DBResultRange(100, 1))->toArray();
        $this->assertArrayHasKey($reviewerId, $reviewers);

        return $reviewers[$reviewerId];
    }

    public function testReviewersPageReadsTheReviewsOfAllItsReviewersInASingleQuery()
    {
        $this->giveUserTheRole($this->reviewerId, ROLE_ID_REVIEWER, $this->contextId);
        $this->createReviewAssignment($this->submissionOfContext, '2026-01-15 14:32:00');
        foreach (['fernanda.montenegro', 'selton.mello', 'marieta.severo'] as $userName) {
            $reviewerId = $this->createUser(['userName' => $userName]);
            $this->giveUserTheRole($reviewerId, ROLE_ID_REVIEWER, $this->contextId);
            $this->createReviewAssignment($this->submissionOfContext, '2026-02-15 14:32:00', ['reviewerId' => $reviewerId]);
            $this->createReviewAssignment($this->submissionOfContext, '2026-03-15 14:32:00', ['reviewerId' => $reviewerId]);
        }

        Capsule::flushQueryLog();
        Capsule::enableQueryLog();
        $page = $this->dao->getReviewersPage($this->contextId, new DBResultRange(10, 1));
        $queries = Capsule::getQueryLog();
        Capsule::disableQueryLog();

        $reviewQueries = array_filter($queries, function ($query) {
            return strpos($query['query'], 'review_assignments') !== false;
        });
        $this->assertCount(1, $reviewQueries);
        $this->assertCount(4, $page->toArray());
        $this->assertSame(4, $page->getCount());
    }

    private function countQueriesOfCompletedReviews(): int
    {
        Capsule::flushQueryLog();
        Capsule::enableQueryLog();
        $this->dao->getCompletedReviews($this->contextId);
        $queries = Capsule::getQueryLog();
        Capsule::disableQueryLog();

        return count($queries);
    }

    public function testCompletedReviewCarriesTheDataTheReportNeeds()
    {
        $this->createReviewAssignment($this->submissionOfContext, '2026-01-15 14:32:00');

        $completedReview = $this->dao->getCompletedReviews($this->contextId, null)[0];

        $this->assertEquals($this->reviewerId, $completedReview->getReviewerId());
        $this->assertEquals($this->submissionOfContext, $completedReview->getSubmissionId());
        $this->assertEquals('Central do Brasil', $completedReview->getSubmissionTitle());
        $this->assertEquals(1, $completedReview->getRound());
        $this->assertEquals('2026-01-02 10:00:00', $completedReview->getDateAssigned());
        $this->assertEquals('2026-01-20 00:00:00', $completedReview->getDateDue());
        $this->assertEquals(SUBMISSION_REVIEWER_RECOMMENDATION_ACCEPT, $completedReview->getRecommendation());
        $this->assertEquals(4, $completedReview->getQuality());
    }
}
