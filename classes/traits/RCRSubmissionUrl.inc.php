<?php

trait RCRSubmissionUrl
{
    public function getSubmissionWorkflowUrl($submissionId)
    {
        $request = \Application::get()->getRequest();
        $dispatcher = $request->getDispatcher();
        if ($dispatcher) {
            return $dispatcher->url($request, ROUTE_PAGE, null, 'workflow', 'access', array((int) $submissionId));
        }
        return "";
    }
}
