<?php

import('lib.pkp.tests.DatabaseTestCase');
import('lib.pkp.classes.db.DBResultRange');
import('lib.pkp.classes.site.Site');
import('plugins.generic.reviewersControlReport.classes.RCRReviewersFilter');
import('plugins.generic.reviewersControlReport.classes.ReviewersControlReportDAO');

require_once __DIR__ . '/../RCRReportFixtures.php';

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Query\Builder;

class ReviewersPageQueryTest extends DatabaseTestCase
{
    use RCRReportFixtures;

    private $locale = 'en_US';
    private $dao;
    private $contextId = 9003;
    private $submissionId;
    private $fernanda;
    private $selton;
    private $marieta;
    private $requestBeforeTheTest;

    public function setUp(): void
    {
        parent::setUp();
        $this->dao = new ReviewersControlReportDAO();
        $this->submissionId = $this->createSubmission($this->contextId, 'Central do Brasil');

        $this->fernanda = $this->createReviewer('fernanda', 'Fernanda', 'Montenegro', 'zeta@example.test', 'Teatro Municipal');
        $this->selton = $this->createReviewer('selton', 'Selton', 'Mello', 'alpha@example.test', '');
        $this->marieta = $this->createReviewer('marieta', 'Marieta', 'Severo', 'mike@example.test', 'Academia Brasileira');

        $this->createCompletedReview($this->submissionId, $this->fernanda, '2026-01-15 14:32:00', ['quality' => 3]);
        $this->createCompletedReview($this->submissionId, $this->marieta, '2026-01-15 14:32:00', ['quality' => 5]);
        $this->createCompletedReview($this->submissionId, $this->marieta, '2026-02-15 14:32:00', ['quality' => 4]);
        $this->createCompletedReview($this->submissionId, $this->selton, '2026-02-15 14:32:00', ['quality' => null]);
        $this->createCompletedReview($this->submissionId, $this->selton, '2026-03-15 14:32:00', ['quality' => null]);
        $this->createCompletedReview($this->submissionId, $this->selton, '2026-04-15 14:32:00', ['quality' => null]);
    }

    public function tearDown(): void
    {
        if ($this->requestBeforeTheTest !== null) {
            Registry::set('request', $this->requestBeforeTheTest);
        }
        parent::tearDown();
    }

    protected function getAffectedTables()
    {
        return ['submissions', 'submission_settings', 'publications', 'publication_settings',
            'review_assignments', 'review_rounds', 'users', 'user_settings',
            'user_groups', 'user_group_settings', 'user_user_groups'];
    }

    private function createReviewer(string $userName, string $givenName, string $familyName, string $email, string $affiliation): int
    {
        $reviewerId = $this->createUser([
            'userName' => 'rcr.' . $userName,
            'givenName' => $givenName,
            'familyName' => $familyName,
            'email' => $email,
            'affiliation' => $affiliation,
        ]);
        $this->giveUserTheRole($reviewerId, ROLE_ID_REVIEWER, $this->contextId);

        return $reviewerId;
    }

    private function setUserSetting(int $userId, string $settingName, string $locale, string $value): void
    {
        Capsule::table('user_settings')->updateOrInsert(
            ['user_id' => $userId, 'setting_name' => $settingName, 'locale' => $locale],
            ['setting_value' => $value, 'setting_type' => 'string']
        );
    }

    private function orderedIds(?string $orderBy, ?string $direction, int $count = 10, int $page = 1, ?string $search = null): array
    {
        $reviewers = $this->dao->getReviewersPage(
            $this->contextId,
            new DBResultRange($count, $page),
            RCRReviewersFilter::fromValues($orderBy, $direction, $search)
        );

        return array_map(function ($reviewer) {
            return $reviewer->getId();
        }, array_values($reviewers->toArray()));
    }

    public function testReviewersAreOrderedAlphabeticallyByTheNameTheGridShowsByDefault()
    {
        $this->assertSame([$this->fernanda, $this->marieta, $this->selton], $this->orderedIds(null, null));
    }

    public function testReviewersAreOrderedByNameFromZToA()
    {
        $this->assertSame([$this->selton, $this->marieta, $this->fernanda], $this->orderedIds('fullName', 'desc'));
    }

    public function testReviewersWithTheSameGivenNameAreOrderedByFamilyName()
    {
        $fernandaTorres = $this->createReviewer('fernanda.torres', 'Fernanda', 'Torres', 'torres@example.test', '');
        $fernandaAbreu = $this->createReviewer('fernanda.abreu', 'Fernanda', 'Abreu', 'abreu@example.test', '');

        $this->assertSame(
            [$fernandaAbreu, $this->fernanda, $fernandaTorres, $this->marieta, $this->selton],
            $this->orderedIds(null, null)
        );
    }

    public function testReviewersAreOrderedByTheirPreferredPublicNameWhenTheyHaveOne()
    {
        $this->setUserSetting($this->selton, 'preferredPublicName', $this->locale, 'Benedito Ruy Barbosa');

        $this->assertSame([$this->selton, $this->fernanda, $this->marieta], $this->orderedIds(null, null));
        $this->assertSame([$this->marieta, $this->fernanda, $this->selton], $this->orderedIds('fullName', 'desc'));
    }

    public function testReviewersAreOrderedByEmail()
    {
        $this->assertSame([$this->selton, $this->marieta, $this->fernanda], $this->orderedIds('email', 'asc'));
    }

    public function testReviewersWithoutAffiliationComeLastWhenOrderedByAffiliation()
    {
        $this->assertSame([$this->marieta, $this->fernanda, $this->selton], $this->orderedIds('affiliation', 'asc'));
        $this->assertSame([$this->fernanda, $this->marieta, $this->selton], $this->orderedIds('affiliation', 'desc'));
    }

    public function testReviewersAreOrderedByTheAffiliationTheGridShowsFromAnotherLanguage()
    {
        $this->setUserSetting($this->selton, 'affiliation', 'fr_CA', 'Alpha Filmes');

        $this->assertSame([$this->marieta, $this->selton, $this->fernanda], $this->orderedIds('affiliation', 'asc'));
    }

    public function testReviewersAreOrderedByTheAffiliationOfTheSiteLanguageBeforeTheJournalLanguage()
    {
        $this->setUserSetting($this->selton, 'affiliation', 'pt_BR', 'Alpha Filmes');
        $this->setUserSetting($this->selton, 'affiliation', 'fr_CA', 'Zulu Filmes');
        $this->useRequestOfSiteAndJournalLanguages('fr_CA', 'pt_BR');

        $reviewers = $this->dao->getReviewersPage(
            $this->contextId,
            new DBResultRange(10, 1),
            RCRReviewersFilter::fromValues('affiliation', 'asc')
        )->toArray();

        $this->assertSame('Zulu Filmes', $reviewers[$this->selton]->getAffiliation());
        $this->assertSame([$this->marieta, $this->fernanda, $this->selton], array_keys($reviewers));
    }

    private function useRequestOfSiteAndJournalLanguages(string $siteLocale, string $journalLocale): void
    {
        $site = new Site();
        $site->setPrimaryLocale($siteLocale);
        $journal = new Journal();
        $journal->setPrimaryLocale($journalLocale);
        $request = $this->createMock(PKPRequest::class);
        $request->method('getSite')->willReturn($site);
        $request->method('getContext')->willReturn($journal);
        $this->requestBeforeTheTest = Registry::get('request');
        Registry::set('request', $request);
    }

    public function testEveryOrderOfTheReviewersNamesItsJoinsAsPostgreSQLFindsThem()
    {
        $dao = new ReviewersControlReportDAOWithQueries();
        foreach (array_keys(RCRReviewersFilter::getSortableColumns()) as $orderBy) {
            $filter = RCRReviewersFilter::fromValues($orderBy, null, 'Fernanda', true);
            $query = $this->builtOnPostgreSQL(function () use ($dao, $filter) {
                return $dao->getOrderedReviewersQuery($this->contextId, $filter);
            });

            $this->assertSame([], $this->joinsPostgreSQLCannotFind($query->toSql()), $orderBy);
        }
    }

    private function builtOnPostgreSQL(callable $buildQuery): Builder
    {
        $buildQuery();
        $globalCapsule = new ReflectionProperty(Capsule::class, 'instance');
        $globalCapsule->setAccessible(true);
        $mySqlCapsule = $globalCapsule->getValue();
        $postgreSqlCapsule = new Capsule();
        $postgreSqlCapsule->addConnection(['driver' => 'pgsql', 'database' => 'ojs', 'username' => 'ojs']);
        $postgreSqlCapsule->setAsGlobal();
        try {
            return $buildQuery();
        } finally {
            $globalCapsule->setValue($mySqlCapsule);
        }
    }

    private function joinsPostgreSQLCannotFind(string $sql): array
    {
        preg_match_all('/\bas "(\w+)"/i', $sql, $quotedAliases);
        preg_match_all('/\buser_settings\s+(\w+)/i', $sql, $unquotedAliases);
        $aliases = array_merge($quotedAliases[1], array_map('strtolower', $unquotedAliases[1]));
        preg_match_all('/(?<!")\b(us_\w+)\./', $sql, $references);

        return array_values(array_unique(array_filter($references[1], function ($reference) use ($aliases) {
            return !in_array(strtolower($reference), $aliases, true);
        })));
    }

    public function testReviewersAreOrderedByCompletedReviews()
    {
        $this->assertSame([$this->selton, $this->marieta, $this->fernanda], $this->orderedIds('totalReviews', 'desc'));
        $this->assertSame([$this->fernanda, $this->marieta, $this->selton], $this->orderedIds('totalReviews', 'asc'));
    }

    public function testReviewersWithoutRatedReviewsComeLastWhenOrderedByQualityAverage()
    {
        $this->assertSame([$this->marieta, $this->fernanda, $this->selton], $this->orderedIds('score', 'desc'));
        $this->assertSame([$this->fernanda, $this->marieta, $this->selton], $this->orderedIds('score', 'asc'));
    }

    public function testPagesFollowTheChosenOrder()
    {
        $this->assertSame([$this->selton, $this->marieta], $this->orderedIds('totalReviews', 'desc', 2, 1));
        $this->assertSame([$this->fernanda], $this->orderedIds('totalReviews', 'desc', 2, 2));
    }

    public function testInvalidPageFallsBackToTheFirstPage()
    {
        foreach (['abc', ['x'], 0, -3] as $page) {
            $reviewers = $this->dao->getReviewersPage($this->contextId, new DBResultRange(2, $page), RCRReviewersFilter::fromValues(null, null));
            $this->assertSame(1, $reviewers->getPage());
            $this->assertCount(2, $reviewers->toArray());
        }
    }

    public function testInvalidPageSizeFallsBackToTwentyFiveAndLargePageSizeIsCappedAtAHundred()
    {
        foreach (['abc' => 25, -1 => 25, 0 => 25, 100000 => 100, 101 => 100, 2 => 2] as $count => $expectedCount) {
            $this->assertSame($expectedCount, $this->dao->boundRange(new DBResultRange($count, 1))->getCount(), (string) $count);
        }
        $this->assertCount(2, $this->dao->getReviewersPage($this->contextId, new DBResultRange(2, 1))->toArray());
    }

    public function testPageAfterTheLastHasNoReviewersButKeepsTheirTotal()
    {
        $reviewers = $this->dao->getReviewersPage($this->contextId, new DBResultRange(2, 999), RCRReviewersFilter::fromValues(null, null));

        $this->assertSame([], $reviewers->toArray());
        $this->assertSame(3, $reviewers->getCount());
    }

    public function testPageCarriesTheTotalsOfEachReviewer()
    {
        $reviewers = $this->dao->getReviewersPage($this->contextId, new DBResultRange(10, 1), RCRReviewersFilter::fromValues(null, null));
        $reviewersById = [];
        foreach ($reviewers->toArray() as $reviewer) {
            $reviewersById[$reviewer->getId()] = $reviewer;
        }

        $this->assertSame(3, $reviewers->getCount());
        $this->assertSame(2, $reviewersById[$this->marieta]->getTotalReviewedSubmissions());
        $this->assertSame('4.50', $reviewersById[$this->marieta]->getQualityAverage());
        $this->assertSame(3, $reviewersById[$this->selton]->getTotalReviewedSubmissions());
        $this->assertSame('', $reviewersById[$this->selton]->getQualityAverage());
    }

    public function testReviewersAreFoundByPartOfTheirName()
    {
        $this->assertSame([$this->fernanda], $this->orderedIds(null, null, 10, 1, 'monte'));
        $this->assertSame([$this->marieta], $this->orderedIds(null, null, 10, 1, 'MARIETA'));
    }

    public function testReviewersAreFoundByTheirFullName()
    {
        $this->assertSame([$this->selton], $this->orderedIds(null, null, 10, 1, 'Selton Mello'));
        $this->assertSame([], $this->orderedIds(null, null, 10, 1, 'Selton Severo'));
    }

    public function testReviewersAreFoundByPartOfTheirEmail()
    {
        $this->assertSame([$this->marieta], $this->orderedIds(null, null, 10, 1, 'mike@'));
    }

    public function testSearchDoesNotMatchOtherData()
    {
        $this->assertSame([], $this->orderedIds(null, null, 10, 1, 'Teatro'));
    }

    public function testSearchTreatsWildcardsAsText()
    {
        $this->assertSame([], $this->orderedIds(null, null, 10, 1, '%'));
        $this->assertSame([], $this->orderedIds(null, null, 10, 1, '_'));
    }

    public function testFoundReviewersAreCountedAndOrdered()
    {
        $reviewers = $this->dao->getReviewersPage(
            $this->contextId,
            new DBResultRange(10, 1),
            RCRReviewersFilter::fromValues('totalReviews', 'desc', 'example.test')
        );

        $this->assertSame(3, $reviewers->getCount());
        $this->assertSame(
            [$this->selton, $this->marieta, $this->fernanda],
            array_map(function ($reviewer) {
                return $reviewer->getId();
            }, array_values($reviewers->toArray()))
        );
        $this->assertSame(1, $this->dao->getReviewersPage(
            $this->contextId,
            new DBResultRange(10, 1),
            RCRReviewersFilter::fromValues(null, null, 'zeta')
        )->getCount());
    }

    public function testReviewersWithoutCompletedReviewsCanBeLeftOut()
    {
        $withoutReviews = $this->createReviewer('fernanda.torres', 'Fernanda', 'Torres', 'torres@example.test', '');
        $this->createCompletedReview($this->submissionId, $withoutReviews, null);

        $this->assertContains($withoutReviews, $this->orderedIds(null, null));

        $reviewers = $this->dao->getReviewersPage(
            $this->contextId,
            new DBResultRange(10, 1),
            RCRReviewersFilter::fromValues(null, null, null, true)
        );
        $this->assertSame(3, $reviewers->getCount());
        $this->assertSame(
            [$this->fernanda, $this->marieta, $this->selton],
            array_map(function ($reviewer) {
                return $reviewer->getId();
            }, array_values($reviewers->toArray()))
        );
    }

    public function testReviewerWhoDisappearsWhileThePageLoadsIsLeftOutOfIt()
    {
        $dao = new ReviewersControlReportDAOMissingUsers([$this->marieta]);

        $reviewers = $dao->getReviewersPage($this->contextId, new DBResultRange(10, 1));

        $this->assertSame([$this->fernanda, $this->selton], array_keys($reviewers->toArray()));
    }
}

class ReviewersControlReportDAOMissingUsers extends ReviewersControlReportDAO
{
    private $missingUserIds;

    public function __construct(array $missingUserIds)
    {
        parent::__construct();
        $this->missingUserIds = $missingUserIds;
    }

    public function getReviewerUser($reviewerId)
    {
        return in_array((int) $reviewerId, $this->missingUserIds, true) ? null : parent::getReviewerUser($reviewerId);
    }
}

class ReviewersControlReportDAOWithQueries extends ReviewersControlReportDAO
{
    public function getOrderedReviewersQuery(int $contextId, RCRReviewersFilter $filter): Builder
    {
        return $this->orderReviewers($this->filteredReviewersOfContext($contextId, $filter), $contextId, $filter);
    }
}
