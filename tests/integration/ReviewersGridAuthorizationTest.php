<?php

use APP\core\Application;
use APP\core\PageRouter;
use APP\facades\Repo;
use APP\plugins\generic\reviewersControlReport\classes\RCRSubmissionAccess;
use APP\plugins\generic\reviewersControlReport\controllers\grid\ReviewersGridHandler;
use APP\plugins\generic\reviewersControlReport\ReviewersControlReportPlugin;
use Illuminate\Support\Facades\DB;
use PKP\core\Dispatcher;
use PKP\core\Registry;
use PKP\db\DAORegistry;
use PKP\db\DBResultRange;
use PKP\security\authorization\UserRolesRequiredPolicy;
use PKP\security\Role;

require_once __DIR__ . '/../ReviewersControlReportTestCase.php';
require_once __DIR__ . '/../RCRReportFixtures.php';

class ReviewersGridAuthorizationTest extends ReviewersControlReportTestCase
{
    use RCRReportFixtures;

    private $contextId;
    private $contextPath;
    private $serverBackup;

    protected function getMockedRegistryKeys(): array
    {
        return [...parent::getMockedRegistryKeys(), 'request', 'user'];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->serverBackup = $_SERVER;
        DB::beginTransaction();
        $this->contextPath = 'rcr' . uniqid();
        $this->contextId = $this->createContext($this->contextPath);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        $_SERVER = $this->serverBackup;
        parent::tearDown();
    }

    public function testManagersReachTheGrid()
    {
        $this->assertTrue($this->authorizeAs(Role::ROLE_ID_MANAGER, 'fetchGrid'));
    }

    public function testSectionEditorsReachTheGrid()
    {
        $this->assertTrue($this->authorizeAs(Role::ROLE_ID_SUB_EDITOR, 'fetchGrid'));
    }

    public function testReviewersDoNotReachTheGrid()
    {
        $this->assertFalse($this->authorizeAs(Role::ROLE_ID_REVIEWER, 'fetchGrid'));
    }

    public function testAuthorsDoNotReachTheGrid()
    {
        $this->assertFalse($this->authorizeAs(Role::ROLE_ID_AUTHOR, 'fetchGrid'));
    }

    public function testSectionEditorsFetchTheReviewsOfAReviewer()
    {
        $this->assertTrue($this->authorizeAs(Role::ROLE_ID_SUB_EDITOR, 'fetchReviews'));
    }

    public function testReviewersDoNotFetchTheReviewsOfAReviewer()
    {
        $this->assertFalse($this->authorizeAs(Role::ROLE_ID_REVIEWER, 'fetchReviews'));
    }

    public function testFetchedReviewsLinkOnlyTheSubmissionsTheSectionEditorIsAssignedTo()
    {
        $reviewerId = $this->createUser(['userName' => 'rcr' . uniqid()]);
        $assignedSubmissionId = $this->createSubmission($this->contextId, 'Central do Brasil');
        $unassignedSubmissionId = $this->createSubmission($this->contextId, 'Abril Despedaçado');
        $this->createCompletedReview($assignedSubmissionId, $reviewerId, '2026-01-15 14:32:00');
        $this->createCompletedReview($unassignedSubmissionId, $reviewerId, '2026-02-15 14:32:00');

        $handler = $this->handlerAuthorizedAs(Role::ROLE_ID_SUB_EDITOR, [$assignedSubmissionId]);
        $html = $handler->fetchReviews(['reviewerId' => $reviewerId], Application::get()->getRequest())->getContent();

        $this->assertMatchesRegularExpression('/<a href="[^"]+">Central do Brasil<\/a>/', $html);
        $this->assertStringContainsString('>Abril Despedaçado</td>', $html);
    }

    public function testFetchedReviewsLeaveOutTheSubmissionsTheSectionEditorAuthors()
    {
        $reviewerId = $this->createUser(['userName' => 'rcr' . uniqid()]);
        $editedSubmissionId = $this->createSubmission($this->contextId, 'Central do Brasil');
        $authoredSubmissionId = $this->createSubmission($this->contextId, 'Aquarius');
        $this->createCompletedReview($editedSubmissionId, $reviewerId, '2026-01-15 14:32:00');
        $this->createCompletedReview($authoredSubmissionId, $reviewerId, '2026-02-15 14:32:00');

        $handler = $this->handlerAuthorizedAs(Role::ROLE_ID_SUB_EDITOR, [$editedSubmissionId], [$authoredSubmissionId]);
        $html = $handler->fetchReviews(['reviewerId' => $reviewerId], Application::get()->getRequest())->getContent();

        $this->assertStringContainsString('Central do Brasil', $html);
        $this->assertStringNotContainsString('Aquarius', $html);
    }

    public function testGridOfTheSectionEditorLeavesOutTheReviewsOfTheSubmissionsTheyAuthor()
    {
        $reviewerId = $this->createUser(['userName' => 'rcr' . uniqid()]);
        $this->giveUserTheRole($reviewerId, Role::ROLE_ID_REVIEWER, $this->contextId);
        $editedSubmissionId = $this->createSubmission($this->contextId, 'Central do Brasil');
        $authoredSubmissionId = $this->createSubmission($this->contextId, 'Aquarius');
        $this->createCompletedReview($editedSubmissionId, $reviewerId, '2026-01-15 14:32:00');
        $this->createCompletedReview($authoredSubmissionId, $reviewerId, '2026-02-15 14:32:00');

        $handler = $this->handlerAuthorizedAs(Role::ROLE_ID_SUB_EDITOR, [$editedSubmissionId], [$authoredSubmissionId]);
        $loadData = new ReflectionMethod($handler, 'loadData');
        $loadData->setAccessible(true);
        $reviewers = $loadData->invoke($handler, Application::get()->getRequest(), [])->toArray();

        $this->assertSame(1, $reviewers[$reviewerId]->getTotalReviewedSubmissions());
    }

    public function testGridOfManagersWhoAuthorKeepsEveryReview()
    {
        $authoredSubmissionId = $this->createSubmission($this->contextId, 'Aquarius');

        $handler = $this->handlerAuthorizedAs(Role::ROLE_ID_MANAGER, [], [$authoredSubmissionId]);

        $this->assertSame([], $handler->getSubmissionIdsHiddenFromCurrentUser());
    }

    public function testUndeclaredOperationsAreDeniedToManagers()
    {
        $this->assertFalse($this->authorizeAs(Role::ROLE_ID_MANAGER, 'enable'));
    }

    public function testManagersMayEditTheListedReviewers()
    {
        $this->assertTrue($this->mayEditUsersAs(Role::ROLE_ID_MANAGER));
    }

    public function testSiteAdministratorsMayEditTheListedReviewers()
    {
        $this->assertTrue($this->mayEditUsersAs(Role::ROLE_ID_SITE_ADMIN));
    }

    public function testSectionEditorsMayNotEditTheListedReviewers()
    {
        $this->assertFalse($this->mayEditUsersAs(Role::ROLE_ID_SUB_EDITOR));
    }

    public function testManagersOpenEverySubmission()
    {
        $submissionId = $this->createSubmission($this->contextId, 'Central do Brasil');

        $this->assertTrue($this->submissionAccessAs(Role::ROLE_ID_MANAGER)->canOpen($submissionId));
    }

    public function testSiteAdministratorsOpenEverySubmission()
    {
        $submissionId = $this->createSubmission($this->contextId, 'Central do Brasil');

        $this->assertTrue($this->submissionAccessAs(Role::ROLE_ID_SITE_ADMIN)->canOpen($submissionId));
    }

    public function testSectionEditorsOpenOnlyTheSubmissionsTheyAreAssignedTo()
    {
        $assignedSubmissionId = $this->createSubmission($this->contextId, 'Central do Brasil');
        $unassignedSubmissionId = $this->createSubmission($this->contextId, 'Abril Despedaçado');

        $access = $this->submissionAccessAs(Role::ROLE_ID_SUB_EDITOR, [$assignedSubmissionId]);

        $this->assertTrue($access->canOpen($assignedSubmissionId));
        $this->assertFalse($access->canOpen($unassignedSubmissionId));
    }

    public function testSectionEditorsDoNotOpenSubmissionsOfOtherJournalsTheyAreAssignedTo()
    {
        $otherContextId = $this->createContext('rcr' . uniqid());
        $submissionOfOtherJournalId = $this->createSubmission($otherContextId, 'Central do Brasil');

        $access = $this->submissionAccessAs(Role::ROLE_ID_SUB_EDITOR, [$submissionOfOtherJournalId]);

        $this->assertFalse($access->canOpen($submissionOfOtherJournalId));
    }

    private function submissionAccessAs(int $roleId, array $assignedSubmissionIds = []): RCRSubmissionAccess
    {
        return $this->handlerAuthorizedAs($roleId, $assignedSubmissionIds)->getSubmissionAccessOfCurrentUser();
    }

    private function handlerAuthorizedAs(int $roleId, array $assignedSubmissionIds = [], array $authoredSubmissionIds = []): ReviewersGridHandler
    {
        $userId = $this->createUser(['userName' => 'rcr' . uniqid()]);
        $userGroupId = $this->giveUserTheRole($userId, $roleId, $this->contextId);
        $stageAssignmentDao = DAORegistry::getDAO('StageAssignmentDAO');
        foreach ($assignedSubmissionIds as $submissionId) {
            $stageAssignmentDao->build($submissionId, $userGroupId, $userId);
        }
        foreach ($authoredSubmissionIds as $submissionId) {
            $this->assignUserToSubmission($userId, $submissionId, Role::ROLE_ID_AUTHOR, $this->contextId);
        }
        $handler = $this->createGridHandler();
        $this->authorizeHandler($handler, $userId, $roleId, 'fetchGrid');
        $handler->initialize(Application::get()->getRequest());

        return $handler;
    }

    private function mayEditUsersAs(int $roleId): bool
    {
        $handler = $this->createGridHandler();
        $this->authorizeHandler($handler, $this->createUserWithRole($roleId), $roleId, 'fetchGrid');

        return $handler->canCurrentUserEditUsers();
    }

    private function authorizeAs(int $roleId, string $operation): bool
    {
        return $this->authorizeHandler($this->createGridHandler(), $this->createUserWithRole($roleId), $roleId, $operation);
    }

    private function createGridHandler(): ReviewersGridHandler
    {
        $plugin = $this->createStub(ReviewersControlReportPlugin::class);
        $plugin->method('getTemplateResource')
            ->willReturnCallback(fn (string $template) => 'file:' . dirname(__DIR__, 2) . '/templates/' . $template);

        return new class ($plugin) extends ReviewersGridHandler {
            public function getGridRangeInfo($request, $rangeName, $contextData = null)
            {
                return new DBResultRange(10, 1);
            }
        };
    }

    private function authorizeHandler(ReviewersGridHandler $handler, int $userId, int $roleId, string $operation): bool
    {
        $request = $this->requestFor($this->contextPath . '/reviewers-grid/' . $operation);
        $user = Repo::user()->get($userId);
        Registry::set('user', $user);
        $request->getRouter()->setHandler($handler);
        // Tests run with the session disabled, and the core only loads the
        // roles of the user into the authorized context when it is enabled.
        $handler->addPolicy(new UserRolesRequiredPolicy($request), true);
        $args = [];

        $decision = $handler->authorize($request, $args, $handler->getRoleAssignments());

        // A denial means nothing when the roles of the user never reached the
        // authorized context: every role would be denied, for the wrong reason.
        $this->assertContains(
            $roleId,
            (array) $handler->getAuthorizedContextObject(Application::ASSOC_TYPE_USER_ROLES),
            'The role of the user did not reach the authorized context'
        );

        return $decision;
    }

    /**
     * PKPTestCase::mockRequest() would also start a session, which PHPUnit
     * cannot do once it has written its own output.
     */
    private function requestFor(string $path)
    {
        Registry::delete('request');
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['PATH_INFO'] = $path;
        $application = Application::get();
        $request = $application->getRequest();
        $router = new PageRouter();
        $router->setApplication($application);
        $dispatcher = new Dispatcher();
        $dispatcher->setApplication($application);
        $router->setDispatcher($dispatcher);
        $request->setRouter($router);

        return $request;
    }

    private function createUserWithRole(int $roleId): int
    {
        $userId = $this->createUser(['userName' => 'rcr' . uniqid()]);
        $this->giveUserTheRole($userId, $roleId, $this->contextId);

        return $userId;
    }
}
