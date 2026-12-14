<?php

import('lib.pkp.tests.DatabaseTestCase');
import('lib.pkp.classes.core.PKPRequest');
import('lib.pkp.classes.db.DBResultRange');
import('plugins.generic.reviewersControlReport.classes.RCRReviewersFilter');
import('plugins.generic.reviewersControlReport.classes.ReviewersControlReportDAO');
import('plugins.generic.reviewersControlReport.classes.ReviewersControlReportForm');
import('plugins.generic.reviewersControlReport.ReviewersControlReportReportPlugin');

require_once __DIR__ . '/../RCRReportFixtures.php';

class ReviewsHiddenFromAuthorsTest extends DatabaseTestCase
{
    use RCRReportFixtures;

    private $dao;
    private $contextId;
    private $authoredSubmissionId;
    private $editedSubmissionId;
    private $reviewerId;

    protected function getAffectedTables()
    {
        return ['journals', 'journal_settings', 'users', 'user_settings',
            'user_groups', 'user_group_settings', 'user_user_groups',
            'submissions', 'submission_settings', 'publications', 'publication_settings', 'stage_assignments',
            'review_assignments', 'review_rounds'];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->dao = new ReviewersControlReportDAO();
        $this->contextId = $this->createContext('rcr-hidden-reviews');
        $this->authoredSubmissionId = $this->createSubmission($this->contextId, 'Central do Brasil');
        $this->editedSubmissionId = $this->createSubmission($this->contextId, 'Cidade de Deus');
        $this->reviewerId = $this->createReviewer('fernanda', 'Fernanda', 'Montenegro');
    }

    private function createReviewer(string $userName, string $givenName, string $familyName): int
    {
        $reviewerId = $this->createUser([
            'userName' => 'rcr.' . $userName,
            'givenName' => $givenName,
            'familyName' => $familyName,
        ]);
        $this->giveUserTheRole($reviewerId, ROLE_ID_REVIEWER, $this->contextId);

        return $reviewerId;
    }

    private function createSectionEditorWhoAuthors(array $authoredSubmissionIds, ?int $contextId = null): int
    {
        $contextId = $contextId ?? $this->contextId;
        $userId = $this->createUser(['userName' => 'rcr.editor']);
        $this->assignUserToSubmission($userId, $this->editedSubmissionId, ROLE_ID_SUB_EDITOR, $this->contextId);
        foreach ($authoredSubmissionIds as $submissionId) {
            $this->assignUserToSubmission($userId, $submissionId, ROLE_ID_AUTHOR, $contextId);
        }

        return $userId;
    }

    private function hiddenFrom(int $userId): array
    {
        return $this->dao->getSubmissionIdsHiddenFrom(DAORegistry::getDAO('UserDAO')->getById($userId), $this->contextId);
    }

    private function reviewersPage(array $hiddenSubmissionIds, ?string $orderBy = null, bool $withCompletedReviewsOnly = false): array
    {
        return array_values($this->dao->getReviewersPage(
            $this->contextId,
            new DBResultRange(10, 1),
            RCRReviewersFilter::fromValues($orderBy, null, null, $withCompletedReviewsOnly),
            $hiddenSubmissionIds
        )->toArray());
    }

    public function testSectionEditorsHaveTheReviewsOfTheSubmissionsTheyAuthorHidden()
    {
        $sectionEditorId = $this->createSectionEditorWhoAuthors([$this->authoredSubmissionId]);

        $this->assertSame([$this->authoredSubmissionId], $this->hiddenFrom($sectionEditorId));
    }

    public function testSectionEditorsWhoAuthorNothingHaveNothingHidden()
    {
        $sectionEditorId = $this->createSectionEditorWhoAuthors([]);

        $this->assertSame([], $this->hiddenFrom($sectionEditorId));
    }

    public function testSubmissionsAuthoredInAnotherJournalHideNothingHere()
    {
        $otherContextId = $this->createContext('rcr-hidden-reviews-other');
        $submissionOfOtherJournal = $this->createSubmission($otherContextId, 'Bacurau');
        $sectionEditorId = $this->createSectionEditorWhoAuthors([$submissionOfOtherJournal], $otherContextId);

        $this->assertSame([], $this->hiddenFrom($sectionEditorId));
    }

    public function testManagersWhoAuthorHaveNothingHidden()
    {
        $managerId = $this->createSectionEditorWhoAuthors([$this->authoredSubmissionId]);
        $this->giveUserTheRole($managerId, ROLE_ID_MANAGER, $this->contextId);

        $this->assertSame([], $this->hiddenFrom($managerId));
    }

    public function testSiteAdministratorsWhoAuthorHaveNothingHidden()
    {
        $administratorId = $this->createSectionEditorWhoAuthors([$this->authoredSubmissionId]);
        $this->giveUserTheRole($administratorId, ROLE_ID_SITE_ADMIN);

        $this->assertSame([], $this->hiddenFrom($administratorId));
    }

    public function testCompletedReviewsLeaveOutTheHiddenSubmissions()
    {
        $this->createCompletedReview($this->authoredSubmissionId, $this->reviewerId, '2026-01-15 14:32:00');
        $this->createCompletedReview($this->editedSubmissionId, $this->reviewerId, '2026-02-15 14:32:00');

        $completedReviews = $this->dao->getCompletedReviews($this->contextId, null, null, [$this->authoredSubmissionId]);

        $this->assertSame(
            [$this->editedSubmissionId],
            array_map(function ($completedReview) {
                return $completedReview->getSubmissionId();
            }, $completedReviews)
        );
    }

    public function testTotalAndAverageOfTheGridLeaveOutTheHiddenReviews()
    {
        $this->createCompletedReview($this->authoredSubmissionId, $this->reviewerId, '2026-01-15 14:32:00', ['quality' => 1]);
        $this->createCompletedReview($this->editedSubmissionId, $this->reviewerId, '2026-02-15 14:32:00', ['quality' => 5]);

        $reviewer = $this->reviewersPage([$this->authoredSubmissionId])[0];

        $this->assertSame(1, $reviewer->getTotalReviewedSubmissions());
        $this->assertSame('5.00', $reviewer->getQualityAverage());
    }

    public function testReviewersWhoseOnlyReviewsAreHiddenAreNotAmongThoseWithCompletedReviews()
    {
        $this->createCompletedReview($this->authoredSubmissionId, $this->reviewerId, '2026-01-15 14:32:00');

        $this->assertSame([], $this->reviewersPage([$this->authoredSubmissionId], null, true));
    }

    public function testOrderingByCompletedReviewsLeavesOutTheHiddenReviews()
    {
        $selton = $this->createReviewer('selton', 'Selton', 'Mello');
        $this->createCompletedReview($this->authoredSubmissionId, $this->reviewerId, '2026-01-15 14:32:00');
        $this->createCompletedReview($this->authoredSubmissionId, $this->reviewerId, '2026-02-15 14:32:00');
        $this->createCompletedReview($this->editedSubmissionId, $selton, '2026-03-15 14:32:00');

        $orderedIds = array_map(function ($reviewer) {
            return $reviewer->getId();
        }, $this->reviewersPage([$this->authoredSubmissionId], RCRReviewersFilter::ORDER_BY_COMPLETED_REVIEWS));

        $this->assertSame([$selton, $this->reviewerId], $orderedIds);
    }

    /**
     * @dataProvider reportTypeProvider
     */
    public function testReportsOfSectionEditorsLeaveOutTheSubmissionsTheyAuthor(string $reportType)
    {
        $this->createCompletedReview($this->authoredSubmissionId, $this->reviewerId, '2026-01-15 14:32:00');
        $this->createCompletedReview($this->editedSubmissionId, $this->reviewerId, '2026-02-15 14:32:00');
        $sectionEditorId = $this->createSectionEditorWhoAuthors([$this->authoredSubmissionId]);

        $reportRows = json_encode($this->reportRowsOf($sectionEditorId, $reportType), JSON_UNESCAPED_UNICODE);

        $this->assertStringContainsString('Cidade de Deus', $reportRows);
        $this->assertStringNotContainsString('Central do Brasil', $reportRows);
    }

    public function reportTypeProvider(): array
    {
        return [
            'report by reviewers' => [ReviewersControlReportForm::REPORT_TYPE_REVIEWERS],
            'report by reviews' => [ReviewersControlReportForm::REPORT_TYPE_REVIEWS],
        ];
    }

    public function testSectionEditorsWhoAuthorAreToldTheirReviewsAreHidden()
    {
        $this->createCompletedReview($this->authoredSubmissionId, $this->reviewerId, '2026-01-15 14:32:00');
        $sectionEditorId = $this->createSectionEditorWhoAuthors([$this->authoredSubmissionId]);

        $this->assertSame(
            __('plugins.reports.reviewersControlReport.reviewsOfAuthoredSubmissionsHidden'),
            (new ReviewersControlReportReportPlugin())->getHiddenReviewsNotice($this->requestOf($sectionEditorId))
        );
    }

    public function testSectionEditorsWhoAuthorSubmissionsWithoutCompletedReviewsAreNotToldOfHiddenReviews()
    {
        $this->createCompletedReview($this->authoredSubmissionId, $this->reviewerId, null);
        $this->createCompletedReview($this->authoredSubmissionId, $this->reviewerId, '2026-01-15 14:32:00', ['declined' => 1]);
        $this->createCompletedReview($this->editedSubmissionId, $this->reviewerId, '2026-02-15 14:32:00');
        $sectionEditorId = $this->createSectionEditorWhoAuthors([$this->authoredSubmissionId]);

        $this->assertSame('', (new ReviewersControlReportReportPlugin())->getHiddenReviewsNotice($this->requestOf($sectionEditorId)));
    }

    public function testManagersWhoAuthorAreNotToldOfHiddenReviews()
    {
        $this->createCompletedReview($this->authoredSubmissionId, $this->reviewerId, '2026-01-15 14:32:00');
        $managerId = $this->createSectionEditorWhoAuthors([$this->authoredSubmissionId]);
        $this->giveUserTheRole($managerId, ROLE_ID_MANAGER, $this->contextId);

        $this->assertSame('', (new ReviewersControlReportReportPlugin())->getHiddenReviewsNotice($this->requestOf($managerId)));
    }

    private function reportRowsOf(int $userId, string $reportType): array
    {
        $form = new ReviewersControlReportForm();
        $form->setData('reportType', $reportType);
        $form->setData('startDateInterval', '');
        $form->setData('endDateInterval', '');

        return $form->getReportRows($this->requestOf($userId));
    }

    private function requestOf(int $userId): PKPRequest
    {
        $request = $this->createMock(PKPRequest::class);
        $request->method('getContext')->willReturn(DAORegistry::getDAO('JournalDAO')->getById($this->contextId));
        $request->method('getUser')->willReturn(DAORegistry::getDAO('UserDAO')->getById($userId));

        return $request;
    }
}
