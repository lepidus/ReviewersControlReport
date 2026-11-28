<?php

use APP\plugins\generic\reviewersControlReport\classes\RCRReviewerDTO;
use APP\plugins\generic\reviewersControlReport\controllers\grid\ReviewersGridCellProvider;
use PKP\controllers\grid\GridColumn;
use PKP\controllers\grid\GridRow;

require_once __DIR__ . '/../ReviewersControlReportTestCase.php';

class ReviewersGridCellProviderTest extends ReviewersControlReportTestCase
{
    public function testQualityAverageIsShownWithTwoDecimals()
    {
        $this->assertSame('4.50', $this->qualityAverageLabelOf('4.50'));
    }

    public function testReviewerWithoutRatedReviewsIsShownAsNotRated()
    {
        $this->assertSame(__('plugins.reports.reviewersControlReport.notRated'), $this->qualityAverageLabelOf(''));
        $this->assertSame('Not rated', $this->qualityAverageLabelOf(''));
    }

    private function qualityAverageLabelOf(string $qualityAverage): string
    {
        $reviewer = new RCRReviewerDTO(7, 'walter@example.test', 'Walter Salles', '', '', $qualityAverage, 2);
        $row = new GridRow();
        $row->setData($reviewer);

        $templateVars = (new ReviewersGridCellProvider())->getTemplateVarsFromRowColumn($row, new GridColumn('score', 'title'));

        return $templateVars['label'];
    }
}
