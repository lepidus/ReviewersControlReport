<?php

namespace APP\plugins\generic\reviewersControlReport\classes;

class RCRReviewerTotals
{
    private int $completedReviews;
    private ?float $qualityAverage;

    public function __construct(int $completedReviews, ?float $qualityAverage)
    {
        $this->completedReviews = $completedReviews;
        $this->qualityAverage = $qualityAverage;
    }

    public static function withoutReviews(): self
    {
        return new self(0, null);
    }

    public function getCompletedReviews(): int
    {
        return $this->completedReviews;
    }

    public function getQualityAverage(): string
    {
        if ($this->qualityAverage === null) {
            return '';
        }

        return number_format($this->qualityAverage, 2, '.', '');
    }
}
