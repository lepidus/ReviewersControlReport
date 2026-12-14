<?php

import('lib.pkp.classes.db.DAO');
import('plugins.generic.reviewersControlReport.classes.traits.RCRSubmissionUrl');
import('plugins.generic.reviewersControlReport.classes.RCRReviewerDTO');
import('plugins.generic.reviewersControlReport.classes.RCRClosedDateInterval');
import('plugins.generic.reviewersControlReport.classes.RCRCompletedReview');
import('plugins.generic.reviewersControlReport.classes.RCRReviewerTotals');
import('lib.pkp.classes.core.VirtualArrayIterator');
import('plugins.generic.reviewersControlReport.classes.RCRReviewersFilter');

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Query\Builder;

/** @class */
class ReviewersControlReportDAO extends DAO
{
    use RCRSubmissionUrl;

    public const DEFAULT_REVIEWERS_PER_PAGE = 25;
    public const MAX_REVIEWERS_PER_PAGE = 100;
    private const COMPLETED_REVIEWS_OF_CONTEXT = 's.context_id = ?
        AND ra.date_completed IS NOT NULL
        AND ra.declined = 0
        AND ra.cancelled = 0';

    public function getReviewersIds($journalId)
    {
        $roleDao = DAORegistry::getDAO('RoleDAO'); /* @var $roleDao RoleDAO */

        $reviewers = $roleDao
            ->getUsersByRoleId(ROLE_ID_REVIEWER, $journalId)
            ->toAssociativeArray();
        $allUserReviewersIds = array_keys($reviewers);

        return $allUserReviewersIds;
    }

    /**
     * One page of reviewers, in the iterator the grid pages through.
     */
    public function getReviewersPage(int $contextId, DBResultRange $dbResultRange, ?RCRReviewersFilter $filter = null, array $hiddenSubmissionIds = []): VirtualArrayIterator
    {
        if ($filter === null) {
            $filter = RCRReviewersFilter::fromValues(null, null);
        }
        $query = $this->filteredReviewersOfContext($contextId, $filter, $hiddenSubmissionIds);
        $totalCount = (clone $query)->count();

        $this->boundRange($dbResultRange);
        $count = $dbResultRange->getCount();
        $page = $dbResultRange->getPage();
        $offset = max(0, (int) $dbResultRange->getOffset()) + ($page - 1) * $count;
        $rows = $this->orderReviewers($query, $contextId, $filter, $hiddenSubmissionIds)
            ->limit($count)
            ->offset($offset)
            ->get(['u.user_id', 'totals.completed_reviews', 'totals.quality_average']);

        $totals = [];
        $reviewerIds = [];
        foreach ($rows as $row) {
            $reviewerIds[] = (int) $row->user_id;
            if ($row->completed_reviews !== null) {
                $totals[(int) $row->user_id] = $this->createTotals($row);
            }
        }

        $reviewers = $this->createReviewers($reviewerIds, $totals);

        return new VirtualArrayIterator(
            $reviewers,
            $totalCount,
            $page,
            $count
        );
    }

    public function boundRange(DBResultRange $dbResultRange): DBResultRange
    {
        $dbResultRange->setCount(min(
            self::MAX_REVIEWERS_PER_PAGE,
            $this->positiveNumber($dbResultRange->getCount(), self::DEFAULT_REVIEWERS_PER_PAGE)
        ));
        $dbResultRange->setPage($this->positiveNumber($dbResultRange->getPage(), 1));

        return $dbResultRange;
    }

    private function positiveNumber($value, int $default): int
    {
        return is_numeric($value) && (int) $value >= 1 ? (int) $value : $default;
    }

    protected function filteredReviewersOfContext(int $contextId, RCRReviewersFilter $filter, array $hiddenSubmissionIds = []): Builder
    {
        $query = $this->searchReviewers($this->reviewersOfContext($contextId), $filter->getSearchWords());
        if ($filter->isWithCompletedReviewsOnly()) {
            $query->addWhereExistsQuery(
                $this->completedReviewsOfContext($contextId, $hiddenSubmissionIds)->whereColumn('ra.reviewer_id', 'u.user_id')
            );
        }

        return $query;
    }

    private function reviewersOfContext(int $contextId): Builder
    {
        return Capsule::table('users AS u')
            ->whereExists(function (Builder $query) use ($contextId) {
                $query->from('user_user_groups AS uug')
                    ->join('user_groups AS ug', 'ug.user_group_id', '=', 'uug.user_group_id')
                    ->whereColumn('uug.user_id', 'u.user_id')
                    ->where('ug.role_id', ROLE_ID_REVIEWER)
                    ->where('ug.context_id', $contextId);
            });
    }

    private function searchReviewers(Builder $query, array $searchWords): Builder
    {
        foreach ($searchWords as $searchWord) {
            $pattern = '%' . addcslashes(mb_strtolower($searchWord), '%_\\') . '%';
            $query->where(function (Builder $query) use ($pattern) {
                $query->whereRaw('LOWER(u.email) LIKE ?', [$pattern])
                    ->orWhereExists(function (Builder $query) use ($pattern) {
                        $query->from('user_settings AS us')
                            ->whereColumn('us.user_id', 'u.user_id')
                            ->whereIn('us.setting_name', ['givenName', 'familyName', 'preferredPublicName'])
                            ->whereRaw('LOWER(us.setting_value) LIKE ?', [$pattern]);
                    });
            });
        }

        return $query;
    }

    protected function orderReviewers(Builder $query, int $contextId, RCRReviewersFilter $filter, array $hiddenSubmissionIds = []): Builder
    {
        $direction = $filter->getDirection();
        $query->leftJoinSub($this->totalsOfContext($contextId, $hiddenSubmissionIds), 'totals', 'totals.reviewer_id', '=', 'u.user_id');

        switch ($filter->getOrderBy()) {
            case RCRReviewersFilter::ORDER_BY_EMAIL:
                $query->orderBy('u.email', $direction);
                break;
            case RCRReviewersFilter::ORDER_BY_AFFILIATION:
                $affiliation = $this->shownAffiliation($query);
                $query->orderByRaw("{$affiliation} = ''")->orderByRaw("{$affiliation} {$direction}");
                break;
            case RCRReviewersFilter::ORDER_BY_QUALITY_AVERAGE:
                $query->orderByRaw('totals.quality_average IS NULL')->orderBy('totals.quality_average', $direction);
                break;
            case RCRReviewersFilter::ORDER_BY_COMPLETED_REVIEWS:
                $query->orderByRaw("COALESCE(totals.completed_reviews, 0) {$direction}");
                break;
        }

        $nameDirection = $filter->getOrderBy() === RCRReviewersFilter::ORDER_BY_NAME ? $direction : RCRReviewersFilter::DIRECTION_ASC;
        $query->orderByRaw($this->shownName($query) . " {$nameDirection}");

        return $query->orderBy('u.user_id');
    }

    private function shownName(Builder $query): string
    {
        $locale = AppLocale::getLocale();
        $siteLocale = Application::get()->getRequest()->getSite()->getPrimaryLocale();
        $preferredPublicName = $this->userSettingIn($query, 'preferredPublicName', $locale);
        $givenName = $this->userSettingIn($query, IDENTITY_SETTING_GIVENNAME, $locale);
        $fullName = $this->joinedName($givenName, $this->userSettingIn($query, IDENTITY_SETTING_FAMILYNAME, $locale));
        if ($siteLocale !== $locale) {
            $siteFullName = $this->joinedName(
                $this->userSettingIn($query, IDENTITY_SETTING_GIVENNAME, $siteLocale),
                $this->userSettingIn($query, IDENTITY_SETTING_FAMILYNAME, $siteLocale)
            );
            $fullName = "CASE WHEN {$givenName} IS NULL THEN {$siteFullName} ELSE {$fullName} END";
        }

        return "COALESCE({$preferredPublicName}, {$fullName})";
    }

    private function joinedName(string $givenName, string $familyName): string
    {
        return "TRIM(CONCAT(COALESCE({$givenName}, ''), ' ', COALESCE({$familyName}, '')))";
    }

    private function shownAffiliation(Builder $query): string
    {
        $request = Application::get()->getRequest();
        $context = $request->getContext();
        $locales = array_unique(array_filter([
            AppLocale::getLocale(),
            $request->getSite()->getPrimaryLocale(),
            $context ? $context->getPrimaryLocale() : null,
        ]));
        $values = [];
        foreach ($locales as $locale) {
            $values[] = $this->userSettingIn($query, 'affiliation', $locale);
        }
        $values[] = "(SELECT us_affiliation_any.setting_value FROM user_settings us_affiliation_any
            WHERE us_affiliation_any.user_id = u.user_id
                AND us_affiliation_any.setting_name = 'affiliation'
                AND us_affiliation_any.setting_value <> ''
            ORDER BY us_affiliation_any.locale LIMIT 1)";

        return 'COALESCE(' . implode(', ', $values) . ", '')";
    }

    private function userSettingIn(Builder $query, string $settingName, string $locale): string
    {
        $alias = strtolower('us_' . $settingName . '_' . preg_replace('/\W/', '_', $locale));
        $query->leftJoin("user_settings AS {$alias}", function ($join) use ($alias, $settingName, $locale) {
            $join->on("{$alias}.user_id", '=', 'u.user_id')
                ->where("{$alias}.setting_name", '=', $settingName)
                ->where("{$alias}.locale", '=', $locale);
        });

        return "NULLIF({$alias}.setting_value, '')";
    }

    private function totalsOfContext(int $contextId, array $hiddenSubmissionIds): Builder
    {
        return $this->completedReviewsOfContext($contextId, $hiddenSubmissionIds)
            ->groupBy('ra.reviewer_id')
            ->select([
                'ra.reviewer_id',
                Capsule::raw('COUNT(*) AS completed_reviews'),
                Capsule::raw('AVG(ra.quality) AS quality_average'),
            ]);
    }

    private function completedReviewsOfContext(int $contextId, array $hiddenSubmissionIds = []): Builder
    {
        return Capsule::table('review_assignments AS ra')
            ->join('submissions AS s', 's.submission_id', '=', 'ra.submission_id')
            ->whereRaw(self::COMPLETED_REVIEWS_OF_CONTEXT, [$contextId])
            ->whereNotIn('ra.submission_id', array_map('intval', $hiddenSubmissionIds));
    }

    private function createTotals(object $row): RCRReviewerTotals
    {
        return new RCRReviewerTotals(
            (int) $row->completed_reviews,
            $row->quality_average === null ? null : (float) $row->quality_average
        );
    }

    public function getReviewerUser($reviewerId)
    {
        $userDao = DAORegistry::getDAO('UserDAO'); /* @var $userDao UserDAO */
        $user = $userDao->getById($reviewerId);
        return $user;
    }

    private function createReviewers(array $reviewerIds, array $totals): array
    {
        $reviewers = [];
        foreach ($reviewerIds as $reviewerId) {
            $reviewerUser = $this->getReviewerUser($reviewerId);
            if ($reviewerUser === null) {
                continue;
            }
            $reviewerTotals = $totals[$reviewerId] ?? RCRReviewerTotals::withoutReviews();
            $reviewers[$reviewerId] = new RCRReviewerDTO(
                $reviewerUser->getId(),
                $reviewerUser->getEmail(),
                $reviewerUser->getFullName(),
                $reviewerUser->getLocalizedAffiliation(),
                $reviewerUser->getInterestString(),
                $reviewerTotals->getQualityAverage(),
                $reviewerTotals->getCompletedReviews()
            );
        }

        return $reviewers;
    }

    /**
     * The expandable rows the grid shows under a reviewer: one submission
     * title, the workflow it links to, and the date the review was completed.
     * The template renders and escapes them.
     */
    public function getReviewsOfTheGrid(array $completedReviews): array
    {
        $reviews = [];

        foreach ($completedReviews as $completedReview) {
            $reviews[] = [
                'submissionId' => (int) $completedReview->getSubmissionId(),
                'title' => $completedReview->getSubmissionTitle(),
                'url' => $this->getSubmissionWorkflowUrl($completedReview->getSubmissionId()),
                'dateCompleted' => date('Y-m-d', strtotime($completedReview->getDateCompleted())),
            ];
        }

        return $reviews;
    }

    public function getSubmissionIdsHiddenFrom(User $user, int $contextId): array
    {
        $seesEveryReview = $user->hasRole([ROLE_ID_MANAGER], $contextId)
            || $user->hasRole([ROLE_ID_SITE_ADMIN], CONTEXT_SITE);
        if ($seesEveryReview) {
            return [];
        }

        $submissionIds = Capsule::table('stage_assignments AS sa')
            ->join('submissions AS s', 's.submission_id', '=', 'sa.submission_id')
            ->join('user_groups AS ug', 'ug.user_group_id', '=', 'sa.user_group_id')
            ->where('s.context_id', $contextId)
            ->where('sa.user_id', (int) $user->getId())
            ->where('ug.role_id', ROLE_ID_AUTHOR)
            ->distinct()
            ->orderBy('sa.submission_id')
            ->pluck('sa.submission_id')
            ->all();

        return array_map('intval', $submissionIds);
    }

    public function hasCompletedReviewsOf(int $contextId, array $submissionIds): bool
    {
        if (empty($submissionIds)) {
            return false;
        }

        return $this->completedReviewsOfContext($contextId)
            ->whereIn('ra.submission_id', array_map('intval', $submissionIds))
            ->exists();
    }

    public function getAssignedSubmissionIds(int $userId, int $contextId): array
    {
        $rows = $this->retrieve(
            'SELECT DISTINCT sa.submission_id
                FROM stage_assignments sa
                JOIN submissions s ON s.submission_id = sa.submission_id
                JOIN user_groups ug ON ug.user_group_id = sa.user_group_id
                WHERE s.context_id = ? AND sa.user_id = ? AND ug.role_id IN (?, ?, ?)',
            [$contextId, $userId, ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR, ROLE_ID_ASSISTANT]
        );

        $submissionIds = [];
        foreach ($rows as $row) {
            $submissionIds[] = (int) $row->submission_id;
        }

        return $submissionIds;
    }

    /**
     * Completed reviews of a context: everything the reports and the grid
     * summarize. Equivalent to filtering review assignments by the statuses
     * RECEIVED, COMPLETE and THANKED, but without going through
     * ReviewAssignment::getStatus(), whose isRead() check costs several
     * queries per assignment.
     */
    public function getCompletedReviews($contextId, $interval = null, $reviewerId = null, array $hiddenSubmissionIds = []): array
    {
        $params = [(int) $contextId];
        $sql = 'SELECT ra.reviewer_id, ra.submission_id, ra.round,
                    ra.date_assigned, ra.date_due, ra.date_completed,
                    ra.recommendation, ra.quality
                FROM review_assignments ra
                    JOIN submissions s ON (s.submission_id = ra.submission_id)
                WHERE ' . self::COMPLETED_REVIEWS_OF_CONTEXT;

        if (!empty($hiddenSubmissionIds)) {
            $sql .= ' AND ra.submission_id NOT IN (' . substr(str_repeat('?,', count($hiddenSubmissionIds)), 0, -1) . ')';
            $params = array_merge($params, array_map('intval', array_values($hiddenSubmissionIds)));
        }

        if (!is_null($reviewerId)) {
            $sql .= ' AND ra.reviewer_id = ?';
            $params[] = (int) $reviewerId;
        }

        if (!is_null($interval)) {
            $sql .= ' AND ra.date_completed BETWEEN ? AND ?';
            $params[] = $interval->getBeginningDate();
            $params[] = $interval->getEndDate();
        }

        $sql .= ' ORDER BY ra.date_completed, ra.review_id';

        $rows = [];
        foreach ($this->retrieve($sql, $params) as $row) {
            $rows[] = (array) $row;
        }

        $titles = $this->getSubmissionTitles(array_column($rows, 'submission_id'));

        $completedReviews = [];
        foreach ($rows as $row) {
            $completedReviews[] = new RCRCompletedReview(
                $row['reviewer_id'],
                $row['submission_id'],
                $titles[$row['submission_id']] ?? '',
                $row['round'],
                $row['date_assigned'],
                $row['date_due'],
                $row['date_completed'],
                $row['recommendation'],
                $row['quality']
            );
        }

        return $completedReviews;
    }

    /**
     * Titles of the current publication of each submission, in one query
     * instead of one submission fetch per review.
     */
    private function getSubmissionTitles(array $submissionIds): array
    {
        $submissionIds = array_unique(array_map('intval', $submissionIds));
        if (empty($submissionIds)) {
            return [];
        }

        $placeholders = substr(str_repeat('?,', count($submissionIds)), 0, -1);
        $result = $this->retrieve(
            'SELECT s.submission_id, s.locale AS submission_locale, ps.setting_name, ps.locale, ps.setting_value
            FROM submissions s
                JOIN publications p ON (p.publication_id = s.current_publication_id)
                JOIN publication_settings ps ON (ps.publication_id = p.publication_id AND ps.setting_name IN (?, ?, ?))
            WHERE s.submission_id IN (' . $placeholders . ')',
            array_merge(['title', 'prefix', 'subtitle'], array_values($submissionIds))
        );

        $settingsByLocale = [];
        $submissionLocales = [];
        foreach ($result as $row) {
            $row = (array) $row;
            $submissionLocales[$row['submission_id']] = $row['submission_locale'];
            if ($row['setting_value'] === null || $row['setting_value'] === '') {
                continue;
            }
            $settingsByLocale[$row['submission_id']][$row['setting_name']][$row['locale']] = $row['setting_value'];
        }

        $currentLocale = AppLocale::getLocale();
        $titles = [];
        foreach ($settingsByLocale as $submissionId => $settings) {
            $localizedTitles = $settings['title'] ?? [];
            if (empty($localizedTitles)) {
                continue;
            }
            $titleLocale = $this->getTitleLocale($localizedTitles, $currentLocale, $submissionLocales[$submissionId]);
            $prefix = $settings['prefix'][$titleLocale] ?? '';
            $title = $prefix === ''
                ? $localizedTitles[$titleLocale]
                : $prefix . ' ' . $localizedTitles[$titleLocale];
            $localizedSubtitles = $settings['subtitle'] ?? [];
            $subtitle = empty($localizedSubtitles)
                ? ''
                : $localizedSubtitles[$this->getTitleLocale($localizedSubtitles, $currentLocale, $submissionLocales[$submissionId])];
            $titles[$submissionId] = $subtitle === '' ? $title : PKPString::concatTitleFields([$title, $subtitle]);
        }

        return $titles;
    }

    private function getTitleLocale(array $localizedTitles, string $currentLocale, ?string $submissionLocale): string
    {
        if (isset($localizedTitles[$currentLocale])) {
            return $currentLocale;
        }
        if ($submissionLocale !== null && isset($localizedTitles[$submissionLocale])) {
            return $submissionLocale;
        }

        return array_keys($localizedTitles)[0];
    }
}
