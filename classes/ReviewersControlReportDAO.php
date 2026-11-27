<?php

namespace APP\plugins\generic\reviewersControlReport\classes;

use APP\core\Application;
use APP\facades\Repo;
use APP\plugins\generic\reviewersControlReport\classes\traits\RCRStringLength;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use PKP\core\VirtualArrayIterator;
use PKP\db\DBResultRange;
use PKP\facades\Locale;
use PKP\security\Role;
use PKP\user\Collector as UserCollector;

class ReviewersControlReportDAO
{
    use RCRStringLength;

    public function getReviewersIds(int $contextId): array
    {
        return Repo::user()->getCollector()
            ->filterByContextIds([$contextId])
            ->filterByRoleIds([Role::ROLE_ID_REVIEWER])
            ->filterByStatus(UserCollector::STATUS_ALL)
            ->getIds()
            ->all();
    }

    /**
     * Every reviewer of the context, keyed by user id.
     *
     * @return array<int, RCRReviewerDTO>
     */
    public function getReviewers(int $contextId): array
    {
        return $this->createReviewers($contextId, $this->getReviewerCollector($contextId)->getMany()->all());
    }

    /**
     * One page of reviewers, in the iterator the grid pages through.
     */
    public function getReviewersPage(int $contextId, DBResultRange $dbResultRange): VirtualArrayIterator
    {
        $collector = $this->getReviewerCollector($contextId);
        $totalCount = $collector->getCount();

        $count = $dbResultRange->getCount();
        $offset = $dbResultRange->getOffset() + max(0, ($dbResultRange->getPage() - 1) * $count);
        $collector->limit($count)->offset($offset);

        $reviewers = $this->createReviewers($contextId, $collector->getMany()->all());

        return new VirtualArrayIterator($reviewers, $totalCount, $dbResultRange->getPage(), $count);
    }

    private function getReviewerCollector(int $contextId): UserCollector
    {
        return Repo::user()->getCollector()
            ->filterByContextIds([$contextId])
            ->filterByRoleIds([Role::ROLE_ID_REVIEWER])
            ->filterByStatus(UserCollector::STATUS_ALL)
            ->orderBy(UserCollector::ORDERBY_FAMILYNAME, UserCollector::ORDER_DIR_ASC);
    }

    private function createReviewers(int $contextId, array $reviewerUsers): array
    {
        $reviewerIds = array_map(fn ($reviewerUser) => (int) $reviewerUser->getId(), $reviewerUsers);
        $totals = $this->getReviewerTotals($contextId, $reviewerIds);

        $reviewers = [];
        foreach ($reviewerUsers as $reviewerUser) {
            $reviewerTotals = $totals[$reviewerUser->getId()] ?? RCRReviewerTotals::withoutReviews();
            $reviewers[$reviewerUser->getId()] = new RCRReviewerDTO(
                $reviewerUser->getId(),
                $reviewerUser->getEmail(),
                $reviewerUser->getFullName(true, false, Locale::getLocale()),
                (string) $reviewerUser->getLocalizedAffiliation(),
                $reviewerUser->getInterestString(),
                $reviewerTotals->getQualityAverage(),
                $reviewerTotals->getCompletedReviews()
            );
        }

        return $reviewers;
    }

    public function getReviewerTotals(int $contextId, array $reviewerIds): array
    {
        if (empty($reviewerIds)) {
            return [];
        }

        $rows = $this->completedReviewsOfContext($contextId)
            ->whereIn('ra.reviewer_id', $reviewerIds)
            ->groupBy('ra.reviewer_id')
            ->select([
                'ra.reviewer_id',
                DB::raw('COUNT(*) as completed_reviews'),
                DB::raw('AVG(ra.quality) as quality_average'),
            ])
            ->get();

        $totals = [];
        foreach ($rows as $row) {
            $totals[(int) $row->reviewer_id] = new RCRReviewerTotals(
                (int) $row->completed_reviews,
                $row->quality_average === null ? null : (float) $row->quality_average
            );
        }

        return $totals;
    }

    /**
     * The expandable rows the grid shows under a reviewer: one submission
     * title, the workflow it links to, and the date the review was completed.
     * The template renders and escapes them.
     *
     * @return list<array{submissionId: int, title: string, url: string, dateCompleted: string}>
     */
    public function getReviewsOfTheGrid(array $completedReviews): array
    {
        $reviews = [];

        foreach ($completedReviews as $completedReview) {
            $reviews[] = [
                'submissionId' => (int) $completedReview->getSubmissionId(),
                'title' => $this->formatStringLength(
                    $this->getPlainTextTitle($completedReview->getSubmissionTitle()),
                    40
                ),
                'url' => $this->getSubmissionWorkflowUrl($completedReview->getSubmissionId()),
                'dateCompleted' => date('Y-m-d', strtotime($completedReview->getDateCompleted())),
            ];
        }

        return $reviews;
    }

    /**
     * Titles may carry inline markup such as <i>, which the grid shows as
     * plain text: truncating markup could leave a tag open.
     */
    private function getPlainTextTitle(string $title): string
    {
        return html_entity_decode(strip_tags($title), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Only editorial roles see the grid, so every link goes to the editorial
     * workflow, which enforces its own access. Resolving the URL by the roles
     * of the user would cost several queries per listed review.
     */
    protected function getSubmissionWorkflowUrl(int $submissionId): string
    {
        $request = Application::get()->getRequest();
        $dispatcher = $request->getDispatcher();
        if (!$dispatcher) {
            return '';
        }

        return $dispatcher->url(
            $request,
            Application::ROUTE_PAGE,
            null,
            'dashboard',
            'editorial',
            null,
            ['workflowSubmissionId' => $submissionId]
        );
    }

    public function getAssignedSubmissionIds(int $userId, int $contextId): array
    {
        return DB::table('stage_assignments as sa')
            ->join('submissions as s', 's.submission_id', '=', 'sa.submission_id')
            ->where('s.context_id', $contextId)
            ->where('sa.user_id', $userId)
            ->distinct()
            ->pluck('sa.submission_id')
            ->map(fn ($submissionId) => (int) $submissionId)
            ->all();
    }

    /**
     * Completed reviews of a context: everything the reports and the grid
     * summarize. Equivalent to filtering review assignments by
     * ReviewAssignment::REVIEW_COMPLETE_STATUSES (RECEIVED, VIEWED, COMPLETE
     * and THANKED), but without going through
     * ReviewAssignment::getStatus(), whose isRead() check costs several
     * queries per assignment.
     *
     * @return list<RCRCompletedReview>
     */
    public function getCompletedReviews(int $contextId, ?RCRClosedDateInterval $interval = null, ?int $reviewerId = null): array
    {
        $query = $this->completedReviewsOfContext($contextId)
            ->select([
                'ra.reviewer_id',
                'ra.submission_id',
                'ra.round',
                'ra.date_assigned',
                'ra.date_due',
                'ra.date_completed',
                'ra.recommendation',
                'ra.quality',
                's.stage_id as submission_stage_id',
                'ra.review_id',
            ])
            ->orderBy('ra.date_completed')
            ->orderBy('ra.review_id');

        if ($reviewerId !== null) {
            $query->where('ra.reviewer_id', $reviewerId);
        }
        if ($interval !== null) {
            $query->whereBetween('ra.date_completed', [
                $interval->getBeginningDate(),
                $interval->getEndDate(),
            ]);
        }

        $rows = $query->get();
        $titles = $this->getSubmissionTitles($rows->pluck('submission_id')->all());

        $completedReviews = [];
        foreach ($rows as $row) {
            $completedReviews[] = new RCRCompletedReview(
                $row->reviewer_id,
                $row->submission_id,
                $titles[$row->submission_id] ?? '',
                $row->round,
                $row->date_assigned,
                $row->date_due,
                $row->date_completed,
                $row->recommendation,
                $row->quality,
                $row->submission_stage_id
            );
        }

        return $completedReviews;
    }

    private function completedReviewsOfContext(int $contextId): Builder
    {
        return DB::table('review_assignments as ra')
            ->join('submissions as s', 's.submission_id', '=', 'ra.submission_id')
            ->where('s.context_id', $contextId)
            ->whereNotNull('ra.date_completed')
            ->where('ra.declined', 0)
            ->where('ra.cancelled', 0);
    }

    /**
     * Titles of the current publication of each submission, in one query
     * instead of one submission fetch per review.
     */
    private function getSubmissionTitles(array $submissionIds): array
    {
        $submissionIds = array_values(array_unique(array_map('intval', $submissionIds)));
        if (empty($submissionIds)) {
            return [];
        }

        $rows = DB::table('submissions as s')
            ->join('publications as p', 'p.publication_id', '=', 's.current_publication_id')
            ->join('publication_settings as ps', function ($join) {
                $join->on('ps.publication_id', '=', 'p.publication_id')
                    ->where('ps.setting_name', '=', 'title');
            })
            ->whereIn('s.submission_id', $submissionIds)
            ->select(['s.submission_id', 's.locale as submission_locale', 'ps.locale', 'ps.setting_value'])
            ->get();

        $titlesByLocale = [];
        $submissionLocales = [];
        foreach ($rows as $row) {
            $submissionLocales[$row->submission_id] = $row->submission_locale;
            if ($row->setting_value === null || $row->setting_value === '') {
                continue;
            }
            $titlesByLocale[$row->submission_id][$row->locale] = $row->setting_value;
        }

        $currentLocale = Locale::getLocale();
        $titles = [];
        foreach ($titlesByLocale as $submissionId => $localizedTitles) {
            $titles[$submissionId] = $localizedTitles[$currentLocale]
                ?? $localizedTitles[$submissionLocales[$submissionId]]
                ?? reset($localizedTitles);
        }

        return $titles;
    }
}
