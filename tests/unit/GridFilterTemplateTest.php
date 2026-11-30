<?php

use APP\core\Application;
use APP\core\PageRouter;
use APP\template\TemplateManager;
use PKP\core\Dispatcher;
use PKP\core\Registry;
use PKP\facades\Locale;

require_once __DIR__ . '/../ReviewersControlReportTestCase.php';

class GridFilterTemplateTest extends ReviewersControlReportTestCase
{
    protected function getMockedRegistryKeys(): array
    {
        return ['request'];
    }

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
        $templateManager = TemplateManager::getManager($this->requestWithoutSession());
        $templateManager->unregisterPlugin('function', 'csrf');
        $templateManager->registerPlugin('function', 'csrf', fn () => '');
        $templateManager->assign([
            'filterData' => $filterData,
            'filterSelectionData' => ['orderBy' => 'fullName', 'orderDirection' => 'asc', 'search' => '', 'withCompletedReviewsOnly' => false],
        ]);
        return $templateManager->fetch('file:' . dirname(__DIR__, 2) . '/templates/gridFilter.tpl');
    }

    private function requestWithoutSession()
    {
        Registry::delete('request');
        $_SERVER['PATH_INFO'] = 'index/test-page/test-op';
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
}
