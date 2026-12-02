<?php

import('lib.pkp.tests.DatabaseTestCase');
import('plugins.generic.reviewersControlReport.classes.ReviewersControlReportDAO');

require_once __DIR__ . '/../RCRReportFixtures.php';

use Illuminate\Database\Capsule\Manager as Capsule;

class AssignedSubmissionsQueryTest extends DatabaseTestCase
{
    use RCRReportFixtures;

    private $locale = 'en_US';
    private $contextId = 9004;
    private $editorId;

    public function setUp(): void
    {
        parent::setUp();
        $this->editorId = $this->createUser(['userName' => 'rcr.editor']);
    }

    protected function getAffectedTables()
    {
        return ['submissions', 'submission_settings', 'publications', 'publication_settings',
            'users', 'user_settings', 'user_groups', 'user_group_settings', 'user_user_groups',
            'stage_assignments'];
    }

    private function assignToSubmission(int $submissionId, int $roleId): void
    {
        Capsule::table('stage_assignments')->insert([
            'submission_id' => $submissionId,
            'user_group_id' => $this->giveUserTheRole($this->editorId, $roleId, $this->contextId),
            'user_id' => $this->editorId,
            'date_assigned' => '2026-01-01 00:00:00',
            'recommend_only' => 0,
            'can_change_metadata' => 0,
        ]);
    }

    public function testOnlyTheEditorialAssignmentsOfTheUserCount()
    {
        $editedAsSectionEditor = $this->createSubmission($this->contextId, 'Central do Brasil');
        $editedAsManager = $this->createSubmission($this->contextId, 'Cidade de Deus');
        $assisted = $this->createSubmission($this->contextId, 'Bacurau');
        $authored = $this->createSubmission($this->contextId, 'Aquarius');
        $this->assignToSubmission($editedAsSectionEditor, ROLE_ID_SUB_EDITOR);
        $this->assignToSubmission($editedAsManager, ROLE_ID_MANAGER);
        $this->assignToSubmission($assisted, ROLE_ID_ASSISTANT);
        $this->assignToSubmission($authored, ROLE_ID_AUTHOR);

        $assignedSubmissionIds = (new ReviewersControlReportDAO())->getAssignedSubmissionIds($this->editorId, $this->contextId);

        sort($assignedSubmissionIds);
        $this->assertSame([$editedAsSectionEditor, $editedAsManager, $assisted], $assignedSubmissionIds);
    }
}
