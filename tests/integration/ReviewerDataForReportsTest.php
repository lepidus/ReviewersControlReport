<?php

use APP\facades\Repo;
use APP\plugins\generic\reviewersControlReport\classes\RCRCompletedReview;
use APP\plugins\generic\reviewersControlReport\classes\ReviewersControlReportDAO;
use APP\plugins\generic\reviewersControlReport\classes\ReviewersControlReportForm;
use Illuminate\Support\Facades\DB;
use PKP\db\DBResultRange;
use PKP\security\Role;
use PKP\submission\reviewAssignment\ReviewAssignment;

require_once __DIR__ . '/../ReviewersControlReportTestCase.php';
require_once __DIR__ . '/../RCRReportFixtures.php';

class ReviewerDataForReportsTest extends ReviewersControlReportTestCase
{
    use RCRReportFixtures;

    private $contextId;
    private $reviewerId;
    private $locale = 'en';
    private $givenName = 'Walter';
    private $familyName = 'Salles';
    private $username = 'walter.salles';
    private $email = 'walter.salles@ancine.com.br';
    private $affiliation = 'Agência Nacional do Cinema';

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        $this->contextId = $this->createContext('rcr-reviewer-data');
        $this->reviewerId = $this->createUser([
            'email' => $this->email,
            'userName' => $this->username,
        ]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function testGetsPersonalDataOfTheReviewersOfTheGivenReviews()
    {
        $form = new ReviewersControlReportForm(null, 'en', ['en']);
        $completedReview = new RCRCompletedReview(
            $this->reviewerId,
            100,
            'Central do Brasil',
            1,
            '2026-01-02 10:00:00',
            '2026-01-20 00:00:00',
            '2026-01-15 14:32:00',
            ReviewAssignment::SUBMISSION_REVIEWER_RECOMMENDATION_ACCEPT,
            4
        );

        $reviewersPersonalData = $form->getReviewersPersonalDataOfReviews(
            [$completedReview, $completedReview],
            'en'
        );

        $this->assertCount(1, $reviewersPersonalData);
        $this->assertEquals(
            $this->givenName . ' ' . $this->familyName,
            $reviewersPersonalData[$this->reviewerId][0]
        );
    }

    public function testGetsEmptyPersonalDataWhenTheReviewerNoLongerExists()
    {
        $form = new ReviewersControlReportForm(null, 'en', ['en']);

        $this->assertEquals(['', '', '', ''], $form->getReviewerPersonalData(999999, 'en'));
    }

    public function testGetsPersonalDataOfADisabledReviewer()
    {
        $reviewer = Repo::user()->get($this->reviewerId);
        Repo::user()->edit($reviewer, ['disabled' => true]);
        $form = new ReviewersControlReportForm(null, 'en', ['en']);

        $reviewerPersonalData = $form->getReviewerPersonalData($this->reviewerId, 'en');

        $this->assertEquals([$this->givenName . ' ' . $this->familyName, $this->email], array_slice($reviewerPersonalData, 0, 2));
    }

    public function testGetsReviewerPersonalData()
    {
        $form = new ReviewersControlReportForm(null, 'en', ['en']);

        $reviewerPersonalData = $form->getReviewerPersonalData($this->reviewerId, 'en');
        $emptyInterests = '';
        $expectedPersonalData = [
            $this->givenName . ' ' . $this->familyName,
            $this->email,
            $this->affiliation,
            $emptyInterests
        ];

        $this->assertEquals($expectedPersonalData, $reviewerPersonalData);
    }

    public function testPersonalDataLeftEmptyInTheRequestedLocaleFallsBackToAnotherTranslation()
    {
        $form = new ReviewersControlReportForm(null, 'en', ['en']);
        $this->giveTheUserAnEmptyTranslation('givenName', 'pt_BR');
        $this->giveTheUserAnEmptyTranslation('familyName', 'pt_BR');
        $this->giveTheUserAnEmptyTranslation('affiliation', 'pt_BR');

        $reviewerPersonalData = $form->getReviewerPersonalData($this->reviewerId, 'pt_BR');

        $this->assertEquals($this->givenName . ' ' . $this->familyName, $reviewerPersonalData[0]);
        $this->assertEquals($this->affiliation, $reviewerPersonalData[2]);
    }

    public function testReviewerIsNamedByThePreferredPublicNameTheGridShows()
    {
        $reviewer = Repo::user()->get($this->reviewerId);
        Repo::user()->edit($reviewer, ['preferredPublicName' => [$this->locale => 'Waltinho']]);
        $form = new ReviewersControlReportForm(null, 'en', ['en']);

        $reviewerPersonalData = $form->getReviewerPersonalData($this->reviewerId, $this->locale);

        $this->assertEquals('Waltinho', $reviewerPersonalData[0]);
    }

    public function testReviewerNameDoesNotJoinAFamilyNameOfAnotherLocale()
    {
        DB::table('user_settings')
            ->where('user_id', $this->reviewerId)
            ->where('setting_name', 'familyName')
            ->update(['locale' => 'pt_BR']);
        $form = new ReviewersControlReportForm(null, 'en', ['en']);

        $reviewerPersonalData = $form->getReviewerPersonalData($this->reviewerId, $this->locale);

        $this->assertEquals($this->givenName, $reviewerPersonalData[0]);
    }

    private function giveTheUserAnEmptyTranslation(string $settingName, string $locale): void
    {
        DB::table('user_settings')->insert([
            'user_id' => $this->reviewerId,
            'locale' => $locale,
            'setting_name' => $settingName,
            'setting_value' => '',
        ]);
    }

    public function testDisabledReviewerRemainsAvailableToBothReportsAndGrid()
    {
        $reviewer = Repo::user()->get($this->reviewerId);
        Repo::user()->edit($reviewer, ['disabled' => true]);

        $this->giveUserTheRole($this->reviewerId, Role::ROLE_ID_REVIEWER, $this->contextId);

        $dao = new ReviewersControlReportDAO();
        $this->assertContains($this->reviewerId, $dao->getReviewersIds($this->contextId));

        $firstPage = $dao->getReviewersPage($this->contextId, new DBResultRange(1, 1));
        $this->assertCount(1, $firstPage->toArray());
        $this->assertGreaterThanOrEqual(1, $firstPage->getCount());
    }

    public function testReviewerWhoseRoleEndedIsLeftOutOfTheGridAndTheReport()
    {
        $this->giveTheReviewerTheRoleBetween('2025-01-01 00:00:00', '2025-12-31 00:00:00');

        $this->assertSame([], $this->reviewerIdsOfTheGrid());
        $this->assertSame([], (new ReviewersControlReportDAO())->getReviewersIds($this->contextId));
    }

    public function testReviewerWhoseRoleStartsLaterIsLeftOutOfTheGridAndTheReport()
    {
        $this->giveTheReviewerTheRoleBetween('2099-01-01 00:00:00', null);

        $this->assertSame([], $this->reviewerIdsOfTheGrid());
        $this->assertSame([], (new ReviewersControlReportDAO())->getReviewersIds($this->contextId));
    }

    public function testReviewerWhoseRoleEndsLaterRemainsInTheGridAndTheReport()
    {
        $this->giveTheReviewerTheRoleBetween('2025-01-01 00:00:00', '2099-12-31 00:00:00');

        $this->assertSame([$this->reviewerId], $this->reviewerIdsOfTheGrid());
        $this->assertSame([$this->reviewerId], (new ReviewersControlReportDAO())->getReviewersIds($this->contextId));
    }

    public function testDisabledReviewerWhoseRoleEndedIsLeftOutOfTheReport()
    {
        Repo::user()->edit(Repo::user()->get($this->reviewerId), ['disabled' => true]);
        $this->giveTheReviewerTheRoleBetween('2025-01-01 00:00:00', '2025-12-31 00:00:00');

        $this->assertSame([], (new ReviewersControlReportDAO())->getReviewersIds($this->contextId));
    }

    private function giveTheReviewerTheRoleBetween(string $dateStart, ?string $dateEnd): void
    {
        $userGroupId = $this->giveUserTheRole($this->reviewerId, Role::ROLE_ID_REVIEWER, $this->contextId);
        DB::table('user_user_groups')
            ->where('user_id', $this->reviewerId)
            ->where('user_group_id', $userGroupId)
            ->update(['date_start' => $dateStart, 'date_end' => $dateEnd]);
    }

    private function reviewerIdsOfTheGrid(): array
    {
        $reviewers = (new ReviewersControlReportDAO())->getReviewersPage($this->contextId, new DBResultRange(10, 1));

        return array_map(fn ($reviewer) => $reviewer->getId(), array_values($reviewers->toArray()));
    }
}
