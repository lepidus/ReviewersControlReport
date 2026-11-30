<?php

import('lib.pkp.classes.controllers.grid.feature.PagingFeature');

class ReviewersGridPagingFeature extends PagingFeature
{
    public function fetchUIElements($request, $grid)
    {
        $this->addOptions(['currentItemsPerPage' => $grid->getGridRangeInfo($request, $grid->getId())->getCount()]);

        return parent::fetchUIElements($request, $grid);
    }
}
