<?php

import('lib.pkp.tests.PKPTestCase');
import('lib.pkp.classes.core.PKPRequest');
import('lib.pkp.classes.core.PKPComponentRouter');
import('classes.journal.Journal');
import('plugins.generic.reviewersControlReport.controllers.grid.ReviewersGridHandler');

class ReviewersGridHandlerTest extends PKPTestCase
{
    public function testGridHasNoTitleOfItsOwnSinceThePageAlreadyHeadsIt()
    {
        $context = $this->createMock(Journal::class);
        $context->method('getId')->willReturn(1);
        $request = $this->createMock(PKPRequest::class);
        $request->method('getContext')->willReturn($context);
        $request->method('getRouter')->willReturn($this->createMock(PKPComponentRouter::class));

        $gridHandler = new ReviewersGridHandlerWithTemplatesOfItsOwn();
        $gridHandler->initialize($request);

        $this->assertEmpty($gridHandler->getTitle());
        $this->assertCount(6, $gridHandler->getColumns());
        $this->assertEmpty($gridHandler->getActions(GRID_ACTION_POSITION_ABOVE));
    }

    public function testGridSharesItsWidthAmongTheColumnsAndAlignsTheTotalsToTheRight()
    {
        $context = $this->createMock(Journal::class);
        $context->method('getId')->willReturn(1);
        $request = $this->createMock(PKPRequest::class);
        $request->method('getContext')->willReturn($context);
        $request->method('getRouter')->willReturn($this->createMock(PKPComponentRouter::class));
        $gridHandler = new ReviewersGridHandlerWithTemplatesOfItsOwn();
        $gridHandler->initialize($request);
        $columns = $gridHandler->getColumns();

        $widths = array_map(function ($column) {
            return $column->getFlag('width');
        }, $columns);
        $this->assertSame(100, array_sum($widths));
        $this->assertSame(COLUMN_ALIGNMENT_RIGHT, $columns['score']->getFlag('alignment'));
        $this->assertSame(COLUMN_ALIGNMENT_RIGHT, $columns['totalReviews']->getFlag('alignment'));
        $this->assertFalse($columns['fullName']->hasFlag('alignment'));
    }

    public function testGridReadsTheChosenOrderFromTheRequest()
    {
        $request = $this->createMock(PKPRequest::class);
        $request->method('getUserVar')->willReturnMap([
            ['orderBy', 'totalReviews'],
            ['orderDirection', 'asc'],
            ['search', 'salles'],
            ['withCompletedReviewsOnly', '1'],
        ]);

        $gridHandler = new ReviewersGridHandler();

        $this->assertSame(
            ['orderBy' => 'totalReviews', 'orderDirection' => 'asc', 'search' => 'salles', 'withCompletedReviewsOnly' => true],
            $gridHandler->getFilterSelectionData($request)
        );
    }

    public function testGridKeepsListingTheReviewersWithoutCompletedReviewsWhenThePagingSendsTheFilterBack()
    {
        $request = $this->createMock(PKPRequest::class);
        $request->method('getUserVar')->willReturnMap([
            ['withCompletedReviewsOnly', 'false'],
        ]);

        $gridHandler = new ReviewersGridHandler();

        $this->assertFalse($gridHandler->getFilterSelectionData($request)['withCompletedReviewsOnly']);
    }

    public function testGridKeepsItsPagesWithinValidNumbersAndAHundredReviewers()
    {
        $cases = [
            [['abc', 'abc'], 1, 25],
            [[['x'], '-1'], 1, 25],
            [['0', '0'], 1, 25],
            [['3', '100000'], 3, 100],
            [['2', '10'], 2, 10],
        ];
        foreach ($cases as $case) {
            list(list($page, $itemsPerPage), $expectedPage, $expectedCount) = $case;
            $context = $this->createMock(Journal::class);
            $context->method('getId')->willReturn(1);
            $request = $this->createMock(PKPRequest::class);
            $request->method('getContext')->willReturn($context);
            $request->method('getRouter')->willReturn($this->createMock(PKPComponentRouter::class));
            $request->method('getUserVar')->willReturnCallback(function ($name) use ($page, $itemsPerPage) {
                if (substr($name, -strlen('ItemsPerPage')) === 'ItemsPerPage') {
                    return $itemsPerPage;
                }
                return substr($name, -strlen('Page')) === 'Page' ? $page : null;
            });
            $gridHandler = new ReviewersGridHandlerWithTemplatesOfItsOwn();
            $gridHandler->initialize($request);

            $rangeInfo = $gridHandler->getGridRangeInfo($request, $gridHandler->getId());

            $this->assertSame($expectedPage, $rangeInfo->getPage());
            $this->assertSame($expectedCount, $rangeInfo->getCount());
        }
    }
}

class ReviewersGridHandlerWithTemplatesOfItsOwn extends ReviewersGridHandler
{
    protected function getPluginTemplate(string $template): string
    {
        return $template;
    }
}
