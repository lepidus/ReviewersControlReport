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

    private function createInitializedGridHandler(): ReviewersGridHandler
    {
        $context = $this->createMock(Journal::class);
        $context->method('getId')->willReturn(1);
        $request = $this->createMock(PKPRequest::class);
        $request->method('getContext')->willReturn($context);
        $request->method('getRouter')->willReturn($this->createMock(PKPComponentRouter::class));

        $plugin = $this->createStub(ReviewersControlReportPlugin::class);
        $plugin->method('getTemplateResource')->willReturnArgument(0);

        $gridHandler = new ReviewersGridHandler($plugin);
        $gridHandler->initialize($request);

        return $gridHandler;
    }
}
