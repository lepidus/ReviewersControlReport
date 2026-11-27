<?php

use APP\plugins\generic\reviewersControlReport\classes\RCRReviewerDTO;

require_once __DIR__ . '/../ReviewersControlReportTestCase.php';

class RCRReviewerDTOTest extends ReviewersControlReportTestCase
{
    public function testReviewerDataIsShownInFull()
    {
        $reviewer = new RCRReviewerDTO(
            7,
            'maria.da.conceicao.tavares@universidade.example.test',
            'Maria da Conceição Tavares',
            'National University of Singapore, Faculty of Arts and Social Sciences',
            'cinema, documentary, Latin American film history',
            '4.50',
            3
        );

        $this->assertSame('Maria da Conceição Tavares', $reviewer->getFullName());
        $this->assertSame('maria.da.conceicao.tavares@universidade.example.test', $reviewer->getEmail());
        $this->assertSame('National University of Singapore, Faculty of Arts and Social Sciences', $reviewer->getAffiliation());
        $this->assertSame('cinema, documentary, Latin American film history', $reviewer->getInterests());
    }
}
