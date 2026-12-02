<?php

namespace APP\plugins\generic\reviewersControlReport\classes;

class RCRReviewersFilter
{
    public const ORDER_BY_NAME = 'fullName';
    public const ORDER_BY_EMAIL = 'email';
    public const ORDER_BY_AFFILIATION = 'affiliation';
    public const ORDER_BY_QUALITY_AVERAGE = 'score';
    public const ORDER_BY_COMPLETED_REVIEWS = 'totalReviews';

    public const DIRECTION_ASC = 'asc';
    public const DIRECTION_DESC = 'desc';

    private const MAX_SEARCH_LENGTH = 100;
    private const MAX_SEARCH_WORDS = 10;

    private const SORTABLE_COLUMNS = [
        self::ORDER_BY_NAME => self::DIRECTION_ASC,
        self::ORDER_BY_EMAIL => self::DIRECTION_ASC,
        self::ORDER_BY_AFFILIATION => self::DIRECTION_ASC,
        self::ORDER_BY_QUALITY_AVERAGE => self::DIRECTION_DESC,
        self::ORDER_BY_COMPLETED_REVIEWS => self::DIRECTION_DESC,
    ];

    private string $orderBy;
    private string $direction;
    private string $search;
    private bool $withCompletedReviewsOnly;

    private function __construct(string $orderBy, string $direction, string $search, bool $withCompletedReviewsOnly)
    {
        $this->orderBy = $orderBy;
        $this->direction = $direction;
        $this->search = $search;
        $this->withCompletedReviewsOnly = $withCompletedReviewsOnly;
    }

    public static function fromValues(?string $orderBy, ?string $direction, ?string $search = null, bool $withCompletedReviewsOnly = false): self
    {
        $search = self::usableSearch($search);
        if (!isset(self::SORTABLE_COLUMNS[$orderBy])) {
            return new self(self::ORDER_BY_NAME, self::SORTABLE_COLUMNS[self::ORDER_BY_NAME], $search, $withCompletedReviewsOnly);
        }

        $isKnownDirection = in_array($direction, [self::DIRECTION_ASC, self::DIRECTION_DESC], true);
        $direction = $isKnownDirection ? $direction : self::SORTABLE_COLUMNS[$orderBy];

        return new self($orderBy, $direction, $search, $withCompletedReviewsOnly);
    }

    private static function usableSearch(?string $search): string
    {
        $search = (string) $search;
        if (!mb_check_encoding($search, 'UTF-8')) {
            return '';
        }

        return mb_substr(trim($search), 0, self::MAX_SEARCH_LENGTH);
    }

    public static function getSortableColumns(): array
    {
        return self::SORTABLE_COLUMNS;
    }

    public function getOrderBy(): string
    {
        return $this->orderBy;
    }

    public function getDirection(): string
    {
        return $this->direction;
    }

    public function getSearch(): string
    {
        return $this->search;
    }

    public function getSearchWords(): array
    {
        return array_slice(preg_split('/\s+/u', $this->search, -1, PREG_SPLIT_NO_EMPTY), 0, self::MAX_SEARCH_WORDS);
    }

    public function isWithCompletedReviewsOnly(): bool
    {
        return $this->withCompletedReviewsOnly;
    }

    public function toScriptJson(): string
    {
        return json_encode($this->toArray(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    }

    public function toArray(): array
    {
        return [
            'orderBy' => $this->orderBy,
            'orderDirection' => $this->direction,
            'search' => $this->search,
            'withCompletedReviewsOnly' => $this->withCompletedReviewsOnly,
        ];
    }
}
