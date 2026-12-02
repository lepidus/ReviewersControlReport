<?php

use APP\plugins\generic\reviewersControlReport\classes\RCRReviewersFilter;

require_once __DIR__ . '/../ReviewersControlReportTestCase.php';

class RCRReviewersFilterTest extends ReviewersControlReportTestCase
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
            ['orderBy' => 'email', 'orderDirection' => 'desc', 'search' => 'salles', 'withCompletedReviewsOnly' => true],
            RCRReviewersFilter::fromValues('email', 'desc', 'salles', true)->toArray()
        );
    }

    public function testReviewersWithoutCompletedReviewsAreListedByDefault()
    {
        $this->assertFalse(RCRReviewersFilter::fromValues(null, null)->isWithCompletedReviewsOnly());
        $this->assertTrue(RCRReviewersFilter::fromValues(null, null, null, true)->isWithCompletedReviewsOnly());
    }

    public function testSearchIsTrimmed()
    {
        $this->assertSame('walter salles', RCRReviewersFilter::fromValues(null, null, "  walter salles \n")->getSearch());
    }

    public function testNoSearchMeansAnEmptySearch()
    {
        $this->assertSame('', RCRReviewersFilter::fromValues(null, null)->getSearch());
    }

    public function testSearchIsSplitIntoItsWords()
    {
        $this->assertSame(['walter', 'salles'], RCRReviewersFilter::fromValues(null, null, ' walter   salles ')->getSearchWords());
        $this->assertSame([], RCRReviewersFilter::fromValues(null, null, '   ')->getSearchWords());
    }

    public function testSearchIsCutToAHundredCharacters()
    {
        $search = RCRReviewersFilter::fromValues(null, null, str_repeat('ã', 150))->getSearch();

        $this->assertSame(str_repeat('ã', 100), $search);
    }

    public function testSearchUsesOnlyItsFirstTenWords()
    {
        $words = ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j', 'k', 'l'];

        $searchWords = RCRReviewersFilter::fromValues(null, null, implode(' ', $words))->getSearchWords();

        $this->assertSame(array_slice($words, 0, 10), $searchWords);
    }

    public function testSearchThatIsNotValidUtf8IsIgnored()
    {
        $filter = RCRReviewersFilter::fromValues(null, null, "walter \xFF\xFE");

        $this->assertSame('', $filter->getSearch());
        $this->assertSame([], $filter->getSearchWords());
    }

    public function testFilterGivenToTheScriptOfThePageCannotOpenOrCloseHtml()
    {
        $json = RCRReviewersFilter::fromValues(null, null, '</script><!--<script>"\'&')->toScriptJson();

        foreach (['<', '>', '&', "'"] as $htmlCharacter) {
            $this->assertStringNotContainsString($htmlCharacter, $json);
        }
        $this->assertSame('</script><!--<script>"\'&', json_decode($json, true)['search']);
    }
}
