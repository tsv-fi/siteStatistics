<?php

/**
 * @file plugins/generic/siteStatistics/classes/SiteStatisticsCompiler.php
 *
 * Copyright (c) 2014-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3 or later. For full terms see the file docs/COPYING.
 *
 * @class SiteStatisticsCompiler
 *
 * @ingroup plugins_generic_siteStatistics
 *
 * @brief Compile the site wide statistics shown on the site statistics page
 *
 * The download statistics are read directly from the metrics_submission table
 * instead of the publication stats service. The table has no index for date
 * ranges, so the queries built by the service read the whole table, which takes
 * minutes on large sites. See getAllTimeDownloads() and getLastDaysDownloads().
 */

namespace APP\plugins\generic\siteStatistics\classes;

use APP\core\Application;
use APP\core\Services;
use APP\facades\Repo;
use APP\submission\Submission;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class SiteStatisticsCompiler
{
    /** Number of submissions in the most read lists */
    public const MOST_READ_COUNT = 20;

    /** Number of journals in the most read journals list */
    public const MOST_READ_JOURNALS_COUNT = 10;

    /** Submissions first published within this number of days are recently published */
    public const RECENT_PUBLISHED_DAYS = 365;

    /** Number of most read submissions checked at a time for being still published */
    public const PUBLISHED_CHECK_BATCH_SIZE = 30;

    /** Number of days in the "last days" statistics */
    public const LAST_DAYS = 30;

    /**
     * Indexes MySQL must not use for the all time downloads query. MySQL would
     * use them to avoid sorting for the GROUP BY, and then fetch every row of the
     * table separately, which is several times slower than reading the table.
     */
    protected const ALL_TIME_IGNORED_INDEXES = [
        'metrics_submission_submission_id',
        'ms_context_id_submission_id_assoc_type_file_type',
    ];

    /**
     * Compile the site statistics
     *
     * @return array Site statistics
     */
    public function compile(): array
    {
        // Only include enabled journals
        $contextIds = array_map('intval', Services::get('context')->getIds(['isEnabled' => true]));

        $statistics = [
            'generatedAt' => time(),
            'journalCount' => count($contextIds),
            'submissionCount' => 0,
            'issueCount' => 0,
            'allTimeDownloads' => 0,
            'allTimeMostRead' => [],
            'lastMonthMostRead' => [],
            'mostReadJournals' => [],
            'submissionsByYear' => [],
            'submissionsByLanguage' => [],
            'year' => (int) date('Y'),
            'yearDownloads' => 0,
            'yearDownloadsPerDay' => 0,
            'yearIssueCount' => 0,
            'yearSubmissionCount' => 0,
        ];

        if (empty($contextIds)) {
            return $statistics;
        }

        // Number of published submissions
        $statistics['submissionCount'] = Repo::submission()
            ->getCollector()
            ->filterByContextIds($contextIds)
            ->filterByStatus([Submission::STATUS_PUBLISHED])
            ->getCount();

        // Number of published issues
        $statistics['issueCount'] = Repo::issue()
            ->getCollector()
            ->filterByContextIds($contextIds)
            ->filterByPublished(true)
            ->getCount();

        // Total downloads and the all time most read submissions, from one query
        $allTimeDownloads = $this->getAllTimeDownloads($contextIds);
        $statistics['allTimeDownloads'] = array_sum($allTimeDownloads);
        $statistics['allTimeMostRead'] = $this->getMostReadPublished($allTimeDownloads);
        unset($allTimeDownloads);

        // Most read recently published submissions and most read journals during the last days, from one query
        [$lastDaysDownloads, $lastDaysContextIds] = $this->getLastDaysDownloads($contextIds);
        $statistics['lastMonthMostRead'] = $this->getMostReadPublished(
            array_intersect_key($lastDaysDownloads, $this->getRecentlyPublishedSubmissionIds($contextIds))
        );
        $statistics['mostReadJournals'] = $this->getMostReadJournals($lastDaysDownloads, $lastDaysContextIds);

        $statistics['submissionsByYear'] = $this->getSubmissionsByYear($contextIds);
        $statistics['submissionsByLanguage'] = $this->getSubmissionsByLanguage($contextIds);

        // The current year so far
        $year = $statistics['year'];
        $statistics['yearDownloads'] = $this->getYearDownloads($contextIds, $year);
        // The downloads are counted until yesterday, i.e. for the full days of the year so far
        $yearDays = (int) date('z');
        $statistics['yearDownloadsPerDay'] = $yearDays > 0 ? (int) round($statistics['yearDownloads'] / $yearDays) : 0;
        $statistics['yearIssueCount'] = $this->getYearIssueCount($contextIds, $year);
        $statistics['yearSubmissionCount'] = (int) (collect($statistics['submissionsByYear'])->firstWhere('year', $year)['count'] ?? 0);

        return $statistics;
    }

    /**
     * Check whether the submission exists and its current publication is published
     */
    public function isPublished(?Submission $submission): bool
    {
        return $submission?->getCurrentPublication()?->getData('status') === Submission::STATUS_PUBLISHED;
    }

    /**
     * Get the all time downloads of each submission
     *
     * Reads the whole metrics_submission table once. There is no date range,
     * because all the data is included anyway and checking it for every row
     * takes time.
     *
     * @param int[] $contextIds Journals to include, must not be empty
     *
     * @return array<int,int> Downloads by submission ID
     */
    protected function getAllTimeDownloads(array $contextIds): array
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            $table = DB::raw('metrics_submission IGNORE INDEX (' . implode(', ', self::ALL_TIME_IGNORED_INDEXES) . ')');
            try {
                return $this->getDownloads($table, $contextIds)[0];
            } catch (QueryException $e) {
                // The indexes have been renamed or removed, run the query without the hint
                error_log('Site statistics: ' . $e->getMessage());
            }
        }
        return $this->getDownloads('metrics_submission', $contextIds)[0];
    }

    /**
     * Get the downloads of each submission during the last days, until yesterday
     *
     * The usage statistics of each day are loaded from a log file named
     * usage_events_YYYYMMDD.log, which is stored in the indexed load_id column.
     * The range of log files is used to read only the rows of the last days,
     * and the date range makes sure that no other rows are included.
     *
     * @param int[] $contextIds Journals to include, must not be empty
     *
     * @return array{0: array<int,int>, 1: array<int,int>} Downloads by submission ID, and journal IDs by submission ID
     */
    protected function getLastDaysDownloads(array $contextIds): array
    {
        $firstDay = strtotime('-' . self::LAST_DAYS . ' days');
        $lastDay = strtotime('yesterday');

        return $this->getDownloads('metrics_submission', $contextIds, function ($query) use ($firstDay, $lastDay) {
            $query
                ->whereBetween('load_id', [$this->getLoadId($firstDay), $this->getLoadId($lastDay)])
                ->whereBetween('date', [date('Y-m-d', $firstDay), date('Y-m-d', $lastDay)]);
        });
    }

    /**
     * Get the downloads of each submission from the metrics_submission table
     *
     * @param string|Expression $table The table, with index hints if needed
     * @param int[] $contextIds Journals to include, must not be empty
     * @param ?callable $filter Adds more conditions to the query
     *
     * @return array{0: array<int,int>, 1: array<int,int>} Downloads by submission ID, and journal IDs by submission ID
     */
    protected function getDownloads(string|Expression $table, array $contextIds, ?callable $filter = null): array
    {
        $query = DB::table($table)
            ->select('submission_id', 'context_id')
            ->selectRaw('SUM(metric) AS metric')
            ->whereIn('context_id', $contextIds)
            ->where('assoc_type', Application::ASSOC_TYPE_SUBMISSION_FILE)
            ->groupBy('submission_id', 'context_id');

        if ($filter) {
            $filter($query);
        }

        // Read the rows one at a time, there is one row for each submission with downloads
        $downloads = [];
        $submissionContextIds = [];
        foreach ($query->cursor() as $row) {
            $downloads[(int) $row->submission_id] = (int) $row->metric;
            $submissionContextIds[(int) $row->submission_id] = (int) $row->context_id;
        }
        return [$downloads, $submissionContextIds];
    }

    /**
     * Get the name of the usage statistics log file of a day, used as the load_id
     *
     * @see PKPUsageStatsLoader, the file name must be of the form usage_events_YYYYMMDD.log
     */
    protected function getLoadId(int $timestamp): string
    {
        return 'usage_events_' . date('Ymd', $timestamp) . '.log';
    }

    /**
     * Get the most downloaded submissions that are still published
     *
     * @param array<int,int> $downloads Downloads by submission ID
     *
     * @return array List of [submissionId, metric] items, most downloaded first
     */
    protected function getMostReadPublished(array $downloads): array
    {
        arsort($downloads);

        // Check the submissions in batches until there are enough published ones
        $mostRead = [];
        foreach (array_chunk(array_keys($downloads), self::PUBLISHED_CHECK_BATCH_SIZE) as $submissionIds) {
            $publishedIds = $this->getPublishedSubmissionIds($submissionIds);
            foreach ($submissionIds as $submissionId) {
                if (!isset($publishedIds[$submissionId]) || $downloads[$submissionId] <= 0) {
                    continue;
                }
                $mostRead[] = ['submissionId' => $submissionId, 'metric' => $downloads[$submissionId]];
                if (count($mostRead) === self::MOST_READ_COUNT) {
                    return $mostRead;
                }
            }
        }
        return $mostRead;
    }

    /**
     * Get the IDs of the published submissions that were first published recently
     *
     * A submission may have several published versions. It is recently
     * published only when its first version is, so that a new version of an
     * old submission does not make it recent.
     *
     * @param int[] $contextIds Journals to include, must not be empty
     *
     * @return array<int,true> Submission IDs as keys
     */
    protected function getRecentlyPublishedSubmissionIds(array $contextIds): array
    {
        return DB::table('publications as p')
            ->join('submissions as s', 's.submission_id', '=', 'p.submission_id')
            ->whereIn('s.context_id', $contextIds)
            ->where('s.status', Submission::STATUS_PUBLISHED)
            ->where('p.status', Submission::STATUS_PUBLISHED)
            ->whereNotNull('p.date_published')
            ->groupBy('p.submission_id')
            ->havingRaw('MIN(p.date_published) >= ?', [date('Y-m-d', strtotime('-' . self::RECENT_PUBLISHED_DAYS . ' days'))])
            ->pluck('p.submission_id')
            ->mapWithKeys(fn ($submissionId) => [(int) $submissionId => true])
            ->all();
    }

    /**
     * Get the IDs of the given submissions whose current publication is published
     *
     * @param int[] $submissionIds
     *
     * @return array<int,true> Published submission IDs as keys
     */
    protected function getPublishedSubmissionIds(array $submissionIds): array
    {
        return DB::table('submissions as s')
            ->join('publications as p', 'p.publication_id', '=', 's.current_publication_id')
            ->whereIn('s.submission_id', $submissionIds)
            ->where('p.status', Submission::STATUS_PUBLISHED)
            ->pluck('s.submission_id')
            ->mapWithKeys(fn ($submissionId) => [(int) $submissionId => true])
            ->all();
    }

    /**
     * Get the journals with the most downloads
     *
     * @param array<int,int> $downloads Downloads by submission ID
     * @param array<int,int> $submissionContextIds Journal IDs by submission ID
     *
     * @return array List of [contextId, metric] items, most downloaded first
     */
    protected function getMostReadJournals(array $downloads, array $submissionContextIds): array
    {
        $journalDownloads = [];
        foreach ($downloads as $submissionId => $metric) {
            $contextId = $submissionContextIds[$submissionId];
            $journalDownloads[$contextId] = ($journalDownloads[$contextId] ?? 0) + $metric;
        }
        arsort($journalDownloads);

        $mostRead = [];
        foreach (array_slice($journalDownloads, 0, self::MOST_READ_JOURNALS_COUNT, true) as $contextId => $metric) {
            if ($metric > 0) {
                $mostRead[] = ['contextId' => $contextId, 'metric' => $metric];
            }
        }
        return $mostRead;
    }

    /**
     * Get the number of published submissions per year, by the date the
     * submission was first published. Years without submissions are included.
     *
     * @param int[] $contextIds Journals to include, must not be empty
     *
     * @return array List of [year, count] items, oldest year first
     */
    protected function getSubmissionsByYear(array $contextIds): array
    {
        // A submission may have several published versions, use the first one
        $firstPublished = DB::table('publications as p')
            ->join('submissions as s', 's.submission_id', '=', 'p.submission_id')
            ->whereIn('s.context_id', $contextIds)
            ->where('s.status', Submission::STATUS_PUBLISHED)
            ->where('p.status', Submission::STATUS_PUBLISHED)
            ->whereNotNull('p.date_published')
            ->groupBy('p.submission_id')
            ->select('p.submission_id')
            ->selectRaw('MIN(p.date_published) AS first_published');

        $counts = DB::query()
            ->fromSub($firstPublished, 'fp')
            ->selectRaw('EXTRACT(YEAR FROM fp.first_published) AS publication_year, COUNT(*) AS submission_count')
            ->groupByRaw('EXTRACT(YEAR FROM fp.first_published)')
            ->pluck('submission_count', 'publication_year')
            ->mapWithKeys(fn ($count, $year) => [(int) $year => (int) $count]);

        if ($counts->isEmpty()) {
            return [];
        }

        $submissionsByYear = [];
        for ($year = $counts->keys()->min(); $year <= $counts->keys()->max(); $year++) {
            $submissionsByYear[] = ['year' => $year, 'count' => $counts->get($year, 0)];
        }
        return $submissionsByYear;
    }

    /**
     * Get the number of downloads during a year, until yesterday
     *
     * Read from the monthly COUNTER statistics, which are small compared to
     * the metrics_submission table. The requests are the file downloads.
     *
     * @param int[] $contextIds Journals to include, must not be empty
     */
    protected function getYearDownloads(array $contextIds, int $year): int
    {
        return (int) DB::table('metrics_counter_submission_monthly')
            ->whereIn('context_id', $contextIds)
            ->whereBetween('month', [$year * 100 + 1, $year * 100 + 12])
            ->sum('metric_requests');
    }

    /**
     * Get the number of issues published during a year
     *
     * @param int[] $contextIds Journals to include, must not be empty
     */
    protected function getYearIssueCount(array $contextIds, int $year): int
    {
        return DB::table('issues')
            ->whereIn('journal_id', $contextIds)
            ->where('published', 1)
            ->whereBetween('date_published', [$year . '-01-01 00:00:00', $year . '-12-31 23:59:59'])
            ->count();
    }

    /**
     * Get the number of published submissions per submission language
     *
     * @param int[] $contextIds Journals to include, must not be empty
     *
     * @return array List of [locale, count] items, most common language first
     */
    protected function getSubmissionsByLanguage(array $contextIds): array
    {
        return DB::table('submissions')
            ->whereIn('context_id', $contextIds)
            ->where('status', Submission::STATUS_PUBLISHED)
            ->whereNotNull('locale')
            ->where('locale', '<>', '')
            ->groupBy('locale')
            ->select('locale')
            ->selectRaw('COUNT(*) AS submission_count')
            ->orderByDesc('submission_count')
            ->get()
            ->map(fn ($row) => [
                'locale' => $row->locale,
                'count' => (int) $row->submission_count,
            ])
            ->toArray();
    }
}
