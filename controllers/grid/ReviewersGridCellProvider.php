<?php

namespace APP\plugins\generic\reviewersControlReport\controllers\grid;

use PKP\controllers\grid\GridCellProvider;

class ReviewersGridCellProvider extends GridCellProvider
{
    public function getTemplateVarsFromRowColumn($row, $column)
    {
        $reviewer = $row->getData();
        $columnId = $column->getId();

        switch ($columnId) {
            case 'email':
                return array('label' => $reviewer->getEmail());
            case 'fullName':
                return array('label' => $reviewer->getFullName());
            case 'affiliation':
                return array('label' => $reviewer->getAffiliation());
            case 'interests':
                return array('label' => $reviewer->getInterests());
            case 'score':
                return ['label' => $reviewer->getQualityAverage() ?: __('plugins.reports.reviewersControlReport.notRated')];
            case 'totalReviews':
                return array('label' => $reviewer->getTotalReviewedSubmissions());
            default:
                break;
        }

        return parent::getTemplateVarsFromRowColumn($row, $column);
    }
}
