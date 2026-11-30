<?php

import('lib.pkp.tests.PKPTestCase');
import('plugins.generic.reviewersControlReport.classes.RCRReviewersFilter');

class RCRReviewersFilterTest extends PKPTestCase
{
    public function testReviewersAreOrderedByNameByDefault()
    {
        $filter = RCRReviewersFilter::fromValues(null, null);

        $this->assertSame(RCRReviewersFilter::ORDER_BY_NAME, $filter->getOrderBy());
        $this->assertSame(RCRReviewersFilter::DIRECTION_ASC, $filter->getDirection());
    }

    public function testChosenOrderIsKept()
    {
        $filter = RCRReviewersFilter::fromValues('totalReviews', 'desc');

        $this->assertSame(RCRReviewersFilter::ORDER_BY_COMPLETED_REVIEWS, $filter->getOrderBy());
        $this->assertSame(RCRReviewersFilter::DIRECTION_DESC, $filter->getDirection());
    }

    public function testUnknownOrderFallsBackToTheDefault()
    {
        $filter = RCRReviewersFilter::fromValues('password', 'sideways');

        $this->assertSame(RCRReviewersFilter::ORDER_BY_NAME, $filter->getOrderBy());
        $this->assertSame(RCRReviewersFilter::DIRECTION_ASC, $filter->getDirection());
    }

    public function testChosenColumnWithoutDirectionStartsFromItsNaturalDirection()
    {
        $this->assertSame(RCRReviewersFilter::DIRECTION_ASC, RCRReviewersFilter::fromValues('email', null)->getDirection());
        $this->assertSame(RCRReviewersFilter::DIRECTION_DESC, RCRReviewersFilter::fromValues('score', null)->getDirection());
    }

    public function testTextColumnsSortFromAToZAndTotalsFromTheHighest()
    {
        $this->assertSame([
            'fullName' => 'asc',
            'email' => 'asc',
            'affiliation' => 'asc',
            'score' => 'desc',
            'totalReviews' => 'desc',
        ], RCRReviewersFilter::getSortableColumns());
    }

    public function testFilterTravelsAsTheGridRequestParameters()
    {
        $this->assertSame(
            ['orderBy' => 'email', 'orderDirection' => 'desc'],
            RCRReviewersFilter::fromValues('email', 'desc')->toArray()
        );
    }
}
