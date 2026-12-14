<?php

use APP\facades\Repo;
use APP\plugins\generic\reviewersControlReport\classes\RCRClosedDateInterval;
use APP\plugins\generic\reviewersControlReport\classes\RCRReviewerDTO;
use APP\plugins\generic\reviewersControlReport\classes\ReviewersControlReportDAO;
use Illuminate\Support\Facades\DB;
use PKP\db\DBResultRange;
use PKP\security\Role;
use PKP\submission\reviewAssignment\ReviewAssignment;

require_once __DIR__ . '/../ReviewersControlReportTestCase.php';
require_once __DIR__ . '/../RCRReportFixtures.php';

class CompletedReviewsQueryTest extends ReviewersControlReportTestCase
{
    use RCRReportFixtures;

    private $dao;
    private $locale = 'en';
    // Context ids of their own, so the reviews seeded in the test database
    // (all under journal 1) do not leak into the assertions
    private $contextId;
    private $otherContextId;
    private $reviewerId;
    private $submissionOfContext;
    private $submissionOfOtherContext;

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        $this->dao = new ReviewersControlReportDAO();
        $this->contextId = $this->createContext('rcr' . uniqid());
        $this->otherContextId = $this->createContext('rcr' . uniqid());
        $this->reviewerId = $this->createReviewer();
        $this->submissionOfContext = $this->createSubmission($this->contextId, 'Central do Brasil');
        $this->submissionOfOtherContext = $this->createSubmission($this->otherContextId, 'Cidade de Deus');
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function createReviewer(): int
    {
        $suffix = uniqid();

        return $this->createUser(['userName' => 'rcr' . $suffix, 'email' => 'rcr.' . $suffix . '@example.test']);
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

    public function testDisabledReviewersRemainInReportAndPaginatedGrid()
    {
        $group = Repo::userGroup()->newDataObject([
            'contextId' => $this->contextId,
            'roleId' => Role::ROLE_ID_REVIEWER,
            'name' => [$this->locale => 'Reviewers'],
            'abbrev' => [$this->locale => 'R'],
        ]);
        $groupId = Repo::userGroup()->add($group);
        Repo::userGroup()->assignUserToGroup($this->reviewerId, $groupId);
        $reviewer = Repo::user()->get($this->reviewerId);
        Repo::user()->edit($reviewer, ['disabled' => true]);
        $activeReviewerId = $this->createReviewer();
        Repo::userGroup()->assignUserToGroup($activeReviewerId, $groupId);
        Repo::user()->edit(Repo::user()->get($activeReviewerId), [
            'familyName' => [$this->locale => 'Zulu'],
        ]);

        $this->assertContains($this->reviewerId, $this->dao->getReviewersIds($this->contextId));
        $grid = $this->dao->getReviewersPage($this->contextId, new DBResultRange(1, 1));
        $this->assertSame(2, $grid->getCount());
        $this->assertArrayHasKey($this->reviewerId, $grid->toArray());
        $this->assertCount(1, $grid->toArray());
        $secondPage = $this->dao->getReviewersPage($this->contextId, new DBResultRange(1, 2));
        $this->assertSame(2, $secondPage->getPage());
        $this->assertArrayHasKey($activeReviewerId, $secondPage->toArray());
        $this->assertCount(1, $secondPage->toArray());
        $this->assertSame([], $this->dao->getReviewersIds($this->otherContextId));
    }

    public function testFullListCarriesEveryReviewerOfTheContext()
    {
        $otherReviewerId = $this->createReviewer();
        $this->giveUserTheRole($this->reviewerId, Role::ROLE_ID_REVIEWER, $this->contextId);
        $this->giveUserTheRole($otherReviewerId, Role::ROLE_ID_REVIEWER, $this->contextId);

        $reviewers = $this->dao->getReviewersPage($this->contextId, new DBResultRange(100, 1))->toArray();

        $this->assertEqualsCanonicalizing([$this->reviewerId, $otherReviewerId], array_keys($reviewers));
        $this->assertSame([], $this->dao->getReviewersPage($this->otherContextId, new DBResultRange(100, 1))->toArray());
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

    public function testTitleIsThePlainTextOfItsMarkup()
    {
        $submissionId = $this->createSubmission($this->contextId, 'The <i>Homo sapiens</i> &amp; &lt;script&gt; case');
        $this->createReviewAssignment($submissionId, '2026-01-15 14:32:00');

        $completedReviews = $this->dao->getCompletedReviews($this->contextId);

        $this->assertSame('The Homo sapiens & <script> case', $completedReviews[0]->getSubmissionTitle());
    }

    public function testPrefixIsKeptAsThePlainTextItIs()
    {
        $this->givePublicationSetting($this->submissionOfContext, $this->locale, 'prefix', 'R&D <Lab>');
        $this->createReviewAssignment($this->submissionOfContext, '2026-01-15 14:32:00');

        $completedReviews = $this->dao->getCompletedReviews($this->contextId);

        $this->assertSame('R&D <Lab> Central do Brasil', $completedReviews[0]->getSubmissionTitle());
    }

    public function testTitleEndingInAQuestionMarkInsideItsMarkupIsFollowedByTheSubtitleWithoutAColon()
    {
        $submissionId = $this->createSubmission($this->contextId, '<i>Que Horas Ela Volta?</i>');
        $this->givePublicationSetting($submissionId, $this->locale, 'subtitle', '<b>A Family Drama</b>');
        $this->createReviewAssignment($submissionId, '2026-01-15 14:32:00');

        $completedReviews = $this->dao->getCompletedReviews($this->contextId);

        $this->assertSame('Que Horas Ela Volta? A Family Drama', $completedReviews[0]->getSubmissionTitle());
    }

    private function givePublicationSetting(int $submissionId, string $locale, string $settingName, string $value): void
    {
        $publicationId = DB::table('submissions')
            ->where('submission_id', $submissionId)
            ->value('current_publication_id');
        DB::table('publication_settings')->insert([
            'publication_id' => $publicationId,
            'locale' => $locale,
            'setting_name' => $settingName,
            'setting_value' => $value,
        ]);
    }

    private function giveTheTitleAnEmptyTranslation(int $submissionId, string $locale): void
    {
        $publicationId = DB::table('submissions')
            ->where('submission_id', $submissionId)
            ->value('current_publication_id');
        DB::table('publication_settings')->insert([
            'publication_id' => $publicationId,
            'locale' => $locale,
            'setting_name' => 'title',
            'setting_value' => '',
        ]);
    }

    private function countQueriesOfCompletedReviews(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->dao->getCompletedReviews($this->contextId);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        return count($queries);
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
        $reviewerWithoutReviews = $this->createReviewer();
        $this->createReviewAssignment($this->submissionOfContext, '2026-01-15 14:32:00');

        $reviewer = $this->reviewerOfThePage($reviewerWithoutReviews);

        $this->assertSame(0, $reviewer->getTotalReviewedSubmissions());
        $this->assertSame('', $reviewer->getQualityAverage());
    }

    private function reviewerOfThePage(int $reviewerId): RCRReviewerDTO
    {
        $this->giveUserTheRole($reviewerId, Role::ROLE_ID_REVIEWER, $this->contextId);
        $reviewers = $this->dao->getReviewersPage($this->contextId, new DBResultRange(100, 1))->toArray();
        $this->assertArrayHasKey($reviewerId, $reviewers);

        return $reviewers[$reviewerId];
    }

    public function testReviewersPageReadsTheReviewsOfAllItsReviewersInASingleQuery()
    {
        $this->giveUserTheRole($this->reviewerId, Role::ROLE_ID_REVIEWER, $this->contextId);
        $this->createReviewAssignment($this->submissionOfContext, '2026-01-15 14:32:00');
        for ($i = 0; $i < 3; $i++) {
            $reviewerId = $this->createReviewer();
            $this->giveUserTheRole($reviewerId, Role::ROLE_ID_REVIEWER, $this->contextId);
            $this->createReviewAssignment($this->submissionOfContext, '2026-02-15 14:32:00', ['reviewerId' => $reviewerId]);
            $this->createReviewAssignment($this->submissionOfContext, '2026-03-15 14:32:00', ['reviewerId' => $reviewerId]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $page = $this->dao->getReviewersPage($this->contextId, new DBResultRange(10, 1));
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $reviewQueries = array_filter($queries, fn ($query) => str_contains($query['query'], 'review_assignments'));
        $this->assertCount(1, $reviewQueries);
        $this->assertCount(4, $page->toArray());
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
        $this->assertEquals(
            ReviewAssignment::SUBMISSION_REVIEWER_RECOMMENDATION_ACCEPT,
            $completedReview->getRecommendation()
        );
        $this->assertEquals(4, $completedReview->getQuality());
    }
}
