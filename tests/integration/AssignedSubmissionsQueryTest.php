<?php

use APP\plugins\generic\reviewersControlReport\classes\ReviewersControlReportDAO;
use Illuminate\Support\Facades\DB;
use PKP\security\Role;

require_once __DIR__ . '/../ReviewersControlReportTestCase.php';
require_once __DIR__ . '/../RCRReportFixtures.php';

class AssignedSubmissionsQueryTest extends ReviewersControlReportTestCase
{
    use RCRReportFixtures;

    private $locale = 'en';
    private $contextId;
    private $editorId;

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        $this->contextId = $this->createContext('rcr-assigned');
        $this->editorId = $this->createUser(['userName' => 'rcr.editor']);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function assignToSubmission(int $submissionId, int $roleId): void
    {
        DB::table('stage_assignments')->insert([
            'submission_id' => $submissionId,
            'user_group_id' => $this->giveUserTheRole($this->editorId, $roleId, $this->contextId),
            'user_id' => $this->editorId,
            'date_assigned' => '2026-01-01 00:00:00',
        ]);
    }

    public function testOnlyTheEditorialAssignmentsOfTheUserCount()
    {
        $editedAsSectionEditor = $this->createSubmission($this->contextId, 'Central do Brasil');
        $editedAsManager = $this->createSubmission($this->contextId, 'Cidade de Deus');
        $assisted = $this->createSubmission($this->contextId, 'Bacurau');
        $authored = $this->createSubmission($this->contextId, 'Aquarius');
        $this->assignToSubmission($editedAsSectionEditor, Role::ROLE_ID_SUB_EDITOR);
        $this->assignToSubmission($editedAsManager, Role::ROLE_ID_MANAGER);
        $this->assignToSubmission($assisted, Role::ROLE_ID_ASSISTANT);
        $this->assignToSubmission($authored, Role::ROLE_ID_AUTHOR);

        $assignedSubmissionIds = (new ReviewersControlReportDAO())->getAssignedSubmissionIds($this->editorId, $this->contextId);

        sort($assignedSubmissionIds);
        $this->assertSame([$editedAsSectionEditor, $editedAsManager, $assisted], $assignedSubmissionIds);
    }
}
