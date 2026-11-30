<?php

namespace APP\plugins\generic\reviewersControlReport\controllers\grid;

use PKP\controllers\grid\feature\PagingFeature;

class ReviewersGridPagingFeature extends PagingFeature
{
    public function fetchUIElements($request, $grid)
    {
        $this->addOptions(['currentItemsPerPage' => $grid->getGridRangeInfo($request, $grid->getId())->getCount()]);

        return parent::fetchUIElements($request, $grid);
    }
}
