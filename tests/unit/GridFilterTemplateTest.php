<?php

use APP\template\TemplateManager;
use PKP\facades\Locale;

require_once __DIR__ . '/../ReviewersControlReportTestCase.php';

class GridFilterTemplateTest extends ReviewersControlReportTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Locale::registerPath(dirname(__DIR__, 2) . '/locale');
    }

    public function testFilterTakesTheGridBackToItsFirstPage()
    {
        $html = $this->renderFilter(['sortableColumns' => [], 'pageParamName' => 'reviewersgridPage', 'filterSelectionJson' => '{}']);

        $this->assertStringContainsString('<input type="hidden" name="reviewersgridPage" value="1">', $html);
    }

    public function testScriptOfTheFilterReadsTheSelectionEncodedForIt()
    {
        $html = $this->renderFilter([
            'sortableColumns' => [],
            'pageParamName' => 'reviewersgridPage',
            'filterSelectionJson' => '{"search":"\\u003C\\/script\\u003E"}',
        ]);

        $this->assertStringContainsString('var currentOrder = {"search":"\\u003C\\/script\\u003E"};', $html);
    }

    private function renderFilter(array $filterData): string
    {
        $request = $this->mockRequest();
        $request->getSession()->put('_token', 'csrf-token');
        $templateManager = TemplateManager::getManager($request);
        $templateManager->assign([
            'filterData' => $filterData,
            'filterSelectionData' => ['orderBy' => 'fullName', 'orderDirection' => 'asc', 'search' => '', 'withCompletedReviewsOnly' => false],
        ]);
        return $templateManager->fetch('file:' . dirname(__DIR__, 2) . '/templates/gridFilter.tpl');
    }
}
