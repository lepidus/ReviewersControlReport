<?php

use APP\journal\Journal;
use APP\plugins\generic\reviewersControlReport\controllers\grid\ReviewersGridHandler;
use APP\plugins\generic\reviewersControlReport\ReviewersControlReportPlugin;
use PKP\controllers\grid\GridColumn;
use PKP\core\PKPComponentRouter;
use PKP\core\PKPRequest;

require_once __DIR__ . '/../ReviewersControlReportTestCase.php';

class ReviewersGridHandlerTest extends ReviewersControlReportTestCase
{
    public function testGridHasNoTitleOfItsOwnSinceThePageAlreadyHeadsIt()
    {
        $gridHandler = $this->createInitializedGridHandler();

        $this->assertEmpty($gridHandler->getTitle());
        $this->assertCount(6, $gridHandler->getColumns());
        $this->assertEmpty($gridHandler->getActions(ReviewersGridHandler::GRID_ACTION_POSITION_ABOVE));
    }

    public function testGridSharesItsWidthAmongTheColumnsAndAlignsTheTotalsToTheRight()
    {
        $gridHandler = $this->createInitializedGridHandler();
        $columns = $gridHandler->getColumns();

        $this->assertSame(100, array_sum(array_map(fn ($column) => $column->getFlag('width'), $columns)));
        $this->assertSame(GridColumn::COLUMN_ALIGNMENT_RIGHT, $columns['score']->getFlag('alignment'));
        $this->assertSame(GridColumn::COLUMN_ALIGNMENT_RIGHT, $columns['totalReviews']->getFlag('alignment'));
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

        $gridHandler = new ReviewersGridHandler($this->createStub(ReviewersControlReportPlugin::class));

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

        $gridHandler = new ReviewersGridHandler($this->createStub(ReviewersControlReportPlugin::class));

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
        foreach ($cases as [[$page, $itemsPerPage], $expectedPage, $expectedCount]) {
            $request = $this->createGridRequest(fn (string $name) => match (true) {
                str_ends_with($name, 'ItemsPerPage') => $itemsPerPage,
                str_ends_with($name, 'Page') => $page,
                default => null,
            });
            $gridHandler = $this->createInitializedGridHandler($request);

            $rangeInfo = $gridHandler->getGridRangeInfo($request, $gridHandler->getId());

            $this->assertSame($expectedPage, $rangeInfo->getPage());
            $this->assertSame($expectedCount, $rangeInfo->getCount());
        }
    }

    private function createGridRequest(?callable $userVars = null): PKPRequest
    {
        $context = $this->createMock(Journal::class);
        $context->method('getId')->willReturn(1);
        $request = $this->createMock(PKPRequest::class);
        $request->method('getContext')->willReturn($context);
        $request->method('getRouter')->willReturn($this->createMock(PKPComponentRouter::class));
        $request->method('getUserVar')->willReturnCallback($userVars ?? fn () => null);

        return $request;
    }

    private function createInitializedGridHandler(?PKPRequest $request = null): ReviewersGridHandler
    {
        $request ??= $this->createGridRequest();

        $plugin = $this->createStub(ReviewersControlReportPlugin::class);
        $plugin->method('getTemplateResource')->willReturnArgument(0);

        $gridHandler = new ReviewersGridHandler($plugin);
        $gridHandler->initialize($request);

        return $gridHandler;
    }
}
