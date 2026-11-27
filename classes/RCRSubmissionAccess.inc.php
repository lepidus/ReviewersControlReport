<?php

class RCRSubmissionAccess
{
    private $opensEverySubmission;
    private $openableSubmissionIds;

    private function __construct(bool $opensEverySubmission, array $openableSubmissionIds)
    {
        $this->opensEverySubmission = $opensEverySubmission;
        $this->openableSubmissionIds = array_fill_keys(array_map('intval', $openableSubmissionIds), true);
    }

    public static function toEverySubmission(): self
    {
        return new self(true, []);
    }

    public static function toSubmissions(array $submissionIds): self
    {
        return new self(false, $submissionIds);
    }

    public function canOpen(int $submissionId): bool
    {
        return $this->opensEverySubmission || isset($this->openableSubmissionIds[$submissionId]);
    }

    public function withLinksItCanOpen(array $reviews): array
    {
        $linkedReviews = [];
        foreach ($reviews as $review) {
            if (!$this->canOpen($review['submissionId'])) {
                $review['url'] = '';
            }
            $linkedReviews[] = $review;
        }

        return $linkedReviews;
    }
}
