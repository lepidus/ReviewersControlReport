<?php

use APP\core\Application;
use APP\facades\Repo;
use APP\plugins\generic\reviewersControlReport\classes\RCRSubmissionAccess;
use APP\plugins\generic\reviewersControlReport\controllers\grid\ReviewersGridHandler;
use Illuminate\Support\Facades\DB;
use PKP\core\Registry;
use PKP\security\authorization\UserRolesRequiredPolicy;
use PKP\security\Role;
use PKP\userGroup\UserGroup;

require_once __DIR__ . '/../ReviewersControlReportTestCase.php';
require_once __DIR__ . '/../RCRReportFixtures.php';

class ReviewersGridAuthorizationTest extends ReviewersControlReportTestCase
{
    use RCRReportFixtures;

    private $contextId;
    private $contextPath = 'rcr-grid-access';

    protected function getMockedRegistryKeys(): array
    {
        return [...parent::getMockedRegistryKeys(), 'user'];
    }

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        $this->contextId = $this->createContext($this->contextPath);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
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

    public function testUndeclaredOperationsAreDeniedToManagers()
    {
        $this->assertFalse($this->authorizeAs(Role::ROLE_ID_MANAGER, 'enable'));
    }

    public function testManagersAllowedToChangeTheSettingsMayEditTheListedReviewers()
    {
        $this->assertTrue($this->mayEditUsersAs(Role::ROLE_ID_MANAGER, ['permitSettings' => true]));
    }

    public function testManagersWithoutAccessToTheSettingsMayNotEditTheListedReviewers()
    {
        $this->assertFalse($this->mayEditUsersAs(Role::ROLE_ID_MANAGER, ['permitSettings' => false]));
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
        $otherContextId = $this->createContext('rcr-grid-access-other');
        $submissionOfOtherJournalId = $this->createSubmission($otherContextId, 'Central do Brasil');

        $access = $this->submissionAccessAs(Role::ROLE_ID_SUB_EDITOR, [$submissionOfOtherJournalId]);

        $this->assertFalse($access->canOpen($submissionOfOtherJournalId));
    }

    private function submissionAccessAs(int $roleId, array $assignedSubmissionIds = []): RCRSubmissionAccess
    {
        $userId = $this->createUser(['userName' => 'walter.salles.' . $roleId]);
        $userGroupId = $this->giveUserTheRole($userId, $roleId, $this->contextId);
        foreach ($assignedSubmissionIds as $submissionId) {
            Repo::stageAssignment()->build($submissionId, $userGroupId, $userId);
        }
        $handler = new ReviewersGridHandler();
        $this->authorizeHandler($handler, $userId, $roleId, 'fetchGrid');
        $handler->initialize(Application::get()->getRequest());

        return $handler->getSubmissionAccessOfCurrentUser();
    }

    private function mayEditUsersAs(int $roleId, array $userGroupOverrides = []): bool
    {
        $handler = new ReviewersGridHandler();
        $this->authorizeHandler($handler, $this->createUserWithRole($roleId, $userGroupOverrides), $roleId, 'fetchGrid');

        return $handler->canCurrentUserEditUsers();
    }

    private function authorizeAs(int $roleId, string $operation): bool
    {
        return $this->authorizeHandler(new ReviewersGridHandler(), $this->createUserWithRole($roleId), $roleId, $operation);
    }

    private function authorizeHandler(ReviewersGridHandler $handler, int $userId, int $roleId, string $operation): bool
    {
        $request = $this->mockRequest($this->contextPath . '/reviewers-grid/' . $operation, $userId);
        $user = Repo::user()->get($userId);
        Registry::set('user', $user);
        $request->getRouter()->setHandler($handler);
        // Tests run with the session disabled, and the core only loads the
        // roles of the user into the authorized context when it is enabled.
        $userRolesPolicy = new UserRolesRequiredPolicy($request);
        $handler->addPolicy($userRolesPolicy, true);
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

    private function createUserWithRole(int $roleId, array $userGroupOverrides = []): int
    {
        $userId = $this->createUser(['userName' => 'walter.salles.' . $roleId]);
        $this->giveUserTheRole($userId, $roleId, $this->contextId, $userGroupOverrides);

        return $userId;
    }
}
