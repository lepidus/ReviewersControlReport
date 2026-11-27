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

    private function __construct(string $orderBy, string $direction, string $search)
    {
        $this->orderBy = $orderBy;
        $this->direction = $direction;
        $this->search = $search;
    }

    public static function fromValues(?string $orderBy, ?string $direction, ?string $search = null): self
    {
        $search = trim((string) $search);
        if (!isset(self::SORTABLE_COLUMNS[$orderBy])) {
            return new self(self::ORDER_BY_NAME, self::SORTABLE_COLUMNS[self::ORDER_BY_NAME], $search);
        }

        $isKnownDirection = in_array($direction, [self::DIRECTION_ASC, self::DIRECTION_DESC], true);

        return new self($orderBy, $isKnownDirection ? $direction : self::SORTABLE_COLUMNS[$orderBy], $search);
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
        return preg_split('/\s+/u', $this->search, -1, PREG_SPLIT_NO_EMPTY);
    }

    public function toArray(): array
    {
        return ['orderBy' => $this->orderBy, 'orderDirection' => $this->direction, 'search' => $this->search];
    }
}
