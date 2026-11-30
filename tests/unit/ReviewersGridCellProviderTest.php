<?php

import('lib.pkp.tests.PKPTestCase');
import('lib.pkp.classes.controllers.grid.GridRow');
import('lib.pkp.classes.controllers.grid.GridColumn');
import('plugins.generic.reviewersControlReport.classes.RCRReviewerDTO');
import('plugins.generic.reviewersControlReport.controllers.grid.ReviewersGridCellProvider');

class ReviewersGridCellProviderTest extends PKPTestCase
{
    public function testQualityAverageIsShownWithTwoDecimals()
    {
        $this->assertSame('4.50', $this->qualityAverageLabelOf('4.50'));
    }

    public function testReviewerWithoutRatedReviewsIsShownAsNotRated()
    {
        $this->assertSame(__('plugins.reports.reviewersControlReport.notRated'), $this->qualityAverageLabelOf(''));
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
