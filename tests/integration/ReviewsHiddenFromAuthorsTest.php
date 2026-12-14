<?php

use APP\core\Application;
use APP\facades\Repo;
use APP\plugins\generic\reviewersControlReport\classes\RCRReviewersFilter;
use APP\plugins\generic\reviewersControlReport\classes\ReviewersControlReportDAO;
use APP\plugins\generic\reviewersControlReport\classes\ReviewersControlReportForm;
use APP\plugins\generic\reviewersControlReport\ReviewersControlReportReportPlugin;
use Illuminate\Support\Facades\DB;
use PKP\core\PKPRequest;
use PKP\db\DBResultRange;
use PKP\facades\Locale;
use PKP\security\Role;
use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/../ReviewersControlReportTestCase.php';
require_once __DIR__ . '/../RCRReportFixtures.php';

class ReviewsHiddenFromAuthorsTest extends ReviewersControlReportTestCase
{
    use RCRReportFixtures;

    private $dao;
    private $contextId;
    private $authoredSubmissionId;
    private $editedSubmissionId;
    private $reviewerId;

    protected function setUp(): void
    {
        parent::setUp();
        Locale::registerPath(dirname(__DIR__, 2) . '/locale');
        DB::beginTransaction();
        $this->dao = new ReviewersControlReportDAO();
        $this->contextId = $this->createContext('rcr' . uniqid());
        $this->authoredSubmissionId = $this->createSubmission($this->contextId, 'Central do Brasil');
        $this->editedSubmissionId = $this->createSubmission($this->contextId, 'Cidade de Deus');
        $this->reviewerId = $this->createReviewer('fernanda', 'Fernanda', 'Montenegro');
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function createReviewer(string $userName, string $givenName, string $familyName): int
    {
        $reviewerId = $this->createUser([
            'userName' => 'rcr.' . $userName . uniqid(),
            'givenName' => $givenName,
            'familyName' => $familyName,
        ]);
        $this->giveUserTheRole($reviewerId, Role::ROLE_ID_REVIEWER, $this->contextId);

        return $reviewerId;
    }

    private function createSectionEditorWhoAuthors(array $authoredSubmissionIds, ?int $contextId = null): int
    {
        $contextId = $contextId ?? $this->contextId;
        $userId = $this->createUser(['userName' => 'rcr.editor' . uniqid()]);
        $this->assignUserToSubmission($userId, $this->editedSubmissionId, Role::ROLE_ID_SUB_EDITOR, $this->contextId);
        foreach ($authoredSubmissionIds as $submissionId) {
            $this->assignUserToSubmission($userId, $submissionId, Role::ROLE_ID_AUTHOR, $contextId);
        }

        return $userId;
    }

    private function hiddenFrom(int $userId): array
    {
        return $this->dao->getSubmissionIdsHiddenFrom(Repo::user()->get($userId), $this->contextId);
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
        $otherContextId = $this->createContext('rcr' . uniqid());
        $submissionOfOtherJournal = $this->createSubmission($otherContextId, 'Bacurau');
        $sectionEditorId = $this->createSectionEditorWhoAuthors([$submissionOfOtherJournal], $otherContextId);

        $this->assertSame([], $this->hiddenFrom($sectionEditorId));
    }

    public function testManagersWhoAuthorHaveNothingHidden()
    {
        $managerId = $this->createSectionEditorWhoAuthors([$this->authoredSubmissionId]);
        $this->giveUserTheRole($managerId, Role::ROLE_ID_MANAGER, $this->contextId);

        $this->assertSame([], $this->hiddenFrom($managerId));
    }

    public function testSiteAdministratorsWhoAuthorHaveNothingHidden()
    {
        $administratorId = $this->createSectionEditorWhoAuthors([$this->authoredSubmissionId]);
        $this->giveUserTheRole($administratorId, Role::ROLE_ID_SITE_ADMIN);

        $this->assertSame([], $this->hiddenFrom($administratorId));
    }

    public function testCompletedReviewsLeaveOutTheHiddenSubmissions()
    {
        $this->createCompletedReview($this->authoredSubmissionId, $this->reviewerId, '2026-01-15 14:32:00');
        $this->createCompletedReview($this->editedSubmissionId, $this->reviewerId, '2026-02-15 14:32:00');

        $completedReviews = $this->dao->getCompletedReviews($this->contextId, null, null, [$this->authoredSubmissionId]);

        $this->assertSame(
            [$this->editedSubmissionId],
            array_map(fn ($completedReview) => $completedReview->getSubmissionId(), $completedReviews)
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

        $orderedIds = array_map(
            fn ($reviewer) => $reviewer->getId(),
            $this->reviewersPage([$this->authoredSubmissionId], RCRReviewersFilter::ORDER_BY_COMPLETED_REVIEWS)
        );

        $this->assertSame([$selton, $this->reviewerId], $orderedIds);
    }

    #[DataProvider('reportTypeProvider')]
    public function testReportsOfSectionEditorsLeaveOutTheSubmissionsTheyAuthor(string $reportType)
    {
        $this->createCompletedReview($this->authoredSubmissionId, $this->reviewerId, '2026-01-15 14:32:00');
        $this->createCompletedReview($this->editedSubmissionId, $this->reviewerId, '2026-02-15 14:32:00');
        $sectionEditorId = $this->createSectionEditorWhoAuthors([$this->authoredSubmissionId]);

        $csv = $this->generateReportAs($sectionEditorId, $reportType);

        $this->assertStringContainsString('Cidade de Deus', $csv);
        $this->assertStringNotContainsString('Central do Brasil', $csv);
    }

    public static function reportTypeProvider(): array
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
        $managerId = $this->createSectionEditorWhoAuthors([$this->authoredSubmissionId]);
        $this->giveUserTheRole($managerId, Role::ROLE_ID_MANAGER, $this->contextId);

        $this->assertSame('', (new ReviewersControlReportReportPlugin())->getHiddenReviewsNotice($this->requestOf($managerId)));
    }

    private function generateReportAs(int $userId, string $reportType): string
    {
        $form = new ReviewersControlReportForm();
        $form->setData('reportType', $reportType);
        $form->setData('startDateInterval', '');
        $form->setData('endDateInterval', '');

        return json_encode($form->getReportRows($this->requestOf($userId)), JSON_UNESCAPED_UNICODE);
    }

    private function requestOf(int $userId): PKPRequest
    {
        $request = $this->createMock(PKPRequest::class);
        $request->method('getContext')->willReturn(Application::getContextDAO()->getById($this->contextId));
        $request->method('getUser')->willReturn(Repo::user()->get($userId));

        return $request;
    }
}
