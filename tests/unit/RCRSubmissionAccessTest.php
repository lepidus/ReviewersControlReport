<?php

use APP\plugins\generic\reviewersControlReport\classes\RCRSubmissionAccess;

require_once __DIR__ . '/../ReviewersControlReportTestCase.php';

class RCRSubmissionAccessTest extends ReviewersControlReportTestCase
{
    public function testAccessToEverySubmissionOpensAnySubmission()
    {
        $access = RCRSubmissionAccess::toEverySubmission();

        $this->assertTrue($access->canOpen(11));
        $this->assertTrue($access->canOpen(12));
    }

    public function testAccessToSomeSubmissionsOpensOnlyThem()
    {
        $access = RCRSubmissionAccess::toSubmissions([11, '13']);

        $this->assertTrue($access->canOpen(11));
        $this->assertTrue($access->canOpen(13));
        $this->assertFalse($access->canOpen(12));
    }

    public function testAccessToNoSubmissionOpensNone()
    {
        $this->assertFalse(RCRSubmissionAccess::toSubmissions([])->canOpen(11));
    }
}
