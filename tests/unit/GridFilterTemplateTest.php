<?php

import('lib.pkp.tests.PKPTestCase');
import('classes.core.PageRouter');
import('lib.pkp.classes.core.Dispatcher');

class GridFilterTemplateTest extends PKPTestCase
{
    protected function getMockedRegistryKeys()
    {
        return ['request'];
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
        $templateManager->registerPlugin('function', 'csrf', function () {
            return '';
        });
        $templateManager->assign([
            'filterData' => $filterData,
            'filterSelectionData' => ['orderBy' => 'fullName', 'orderDirection' => 'asc', 'search' => '', 'withCompletedReviewsOnly' => false],
        ]);
        return $templateManager->fetch('file:' . dirname(__DIR__, 2) . '/templates/gridFilter.tpl');
    }

    private function requestWithoutSession()
    {
        Registry::delete('request');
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
