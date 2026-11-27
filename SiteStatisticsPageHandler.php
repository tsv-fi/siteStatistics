<?php

/**
 * @file plugins/generic/siteStatistics/SiteStatisticsPageHandler.php
 *
 * Copyright (c) 2014-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3 or later. For full terms see the file docs/COPYING.
 *
 * @class SiteStatisticsPageHandler
 *
 * @ingroup plugins_generic_siteStatistics
 *
 * @brief Handle requests for the site statistics page
 */

namespace APP\plugins\generic\siteStatistics;

use APP\core\Application;
use APP\core\Request;
use APP\core\Services;
use APP\facades\Repo;
use APP\handler\Handler;
use APP\plugins\generic\siteStatistics\classes\SiteStatisticsCompiler;
use APP\plugins\generic\siteStatistics\jobs\UpdateSiteStatisticsJob;
use APP\template\TemplateManager;
use NumberFormatter;
use PKP\core\Core;
use PKP\core\PKPString;
use PKP\facades\Locale;

class SiteStatisticsPageHandler extends Handler
{
    /** Minimum number of seconds between queueing update jobs from the statistics page */
    public const JOB_QUEUE_INTERVAL = 60 * 60;

    /** Age in seconds after which cached statistics may be stale: the daily update, plus a margin */
    public const STALE_AFTER = 25 * 60 * 60;

    /** Number of languages shown separately, the rest are combined as "Other" */
    public const LANGUAGE_COUNT = 5;

    public SiteStatisticsPlugin $plugin;

    /**
     * Constructor
     */
    public function __construct(SiteStatisticsPlugin $plugin)
    {
        parent::__construct();
        $this->plugin = $plugin;
    }

    /**
     * Display the site statistics page
     *
     * @param array $args
     * @param Request $request
     */
    public function index($args, $request)
    {
        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->addStyleSheet('siteStatisticsStyles', $this->getAssetUrl($request, 'css/siteStatistics.css'));

        // Chart.js is installed with composer, see composer.json
        $templateMgr->addJavaScript('siteStatisticsChartJs', $this->getAssetUrl($request, 'lib/vendor/chartjs/chart.js/dist/chart.umd.min.js'));
        $templateMgr->addJavaScript(
            'siteStatisticsCharts',
            $this->getAssetUrl($request, 'js/siteStatistics.js'),
            ['priority' => TemplateManager::STYLE_SEQUENCE_LATE]
        );

        // The statistics are compiled by a scheduled task. If they are
        // not available yet, e.g. right after enabling the plugin, queue
        // the update job instead of compiling them during the request.
        $statistics = $this->getStatistics();
        if (empty($statistics)) {
            $this->queueUpdateJob();
        }

        $this->setupTemplate($request);
        $templateMgr->assign([
            'siteName' => $request->getSite()->getLocalizedTitle(),
            'siteStatisticsContentTemplate' => $this->plugin->getTemplateResource('siteStatisticsContent.tpl'),
            'submissionListTemplate' => $this->plugin->getTemplateResource('submissionList.tpl'),
        ]);
        if (!empty($statistics)) {
            $templateMgr->assign([
                'generatedAt' => (int) $statistics['generatedAt'],
                'journalCount' => $this->formatNumber((int) $statistics['journalCount']),
                'issueCount' => $this->formatNumber((int) $statistics['issueCount']),
                'submissionCount' => $this->formatNumber((int) $statistics['submissionCount']),
                'allTimeDownloads' => $this->formatNumber((int) $statistics['allTimeDownloads']),
                'allTimeMostRead' => $this->getLocalizedMostReadArray($request, $statistics['allTimeMostRead']),
                'lastMonthMostRead' => $this->getLocalizedMostReadArray($request, $statistics['lastMonthMostRead']),
                'mostReadJournals' => $this->getLocalizedMostReadJournals($request, $statistics['mostReadJournals'] ?? []),
                'submissionsByYear' => $this->getChartItems(array_map(fn ($item) => [
                    'label' => (string) $item['year'],
                    'value' => $item['count'],
                ], $statistics['submissionsByYear'] ?? [])),
                'submissionsByLanguage' => $this->getChartItems($this->getLanguageItems($statistics['submissionsByLanguage'] ?? [])),
            ]);
        }

        return $templateMgr->display($this->plugin->getTemplateResource('siteStatistics.tpl'));
    }

    /**
     * Get the URL of a CSS or JavaScript file of the plugin
     *
     * The modification time of the file is added to the URL, so that browsers
     * load the file again when the plugin is updated. Otherwise the template
     * manager adds the OJS version, which does not change with the plugin.
     *
     * @param string $path Path of the file within the plugin folder
     */
    protected function getAssetUrl(Request $request, string $path): string
    {
        $url = $request->getBaseUrl() . '/' . $this->plugin->getPluginPath() . '/' . $path;
        $modified = @filemtime(Core::getBaseDir() . '/' . $this->plugin->getPluginPath() . '/' . $path);
        return $modified ? $url . '?v=' . $modified : $url;
    }

    /**
     * Get the compiled statistics
     *
     * The statistics are saved by the update job, in another process than the
     * one showing the page. If the cached settings have no statistics or only
     * old ones, the settings cache may be stale, so flush it and read the
     * statistics again from the database.
     */
    protected function getStatistics(): ?array
    {
        $statistics = $this->plugin->getSetting(Application::CONTEXT_ID_NONE, SiteStatisticsPlugin::SETTING_STATISTICS);
        if (empty($statistics) || time() - (int) ($statistics['generatedAt'] ?? 0) > self::STALE_AFTER) {
            $this->plugin->flushSettingsCache();
            $statistics = $this->plugin->getSetting(Application::CONTEXT_ID_NONE, SiteStatisticsPlugin::SETTING_STATISTICS);
        }
        return is_array($statistics) && !empty($statistics) ? $statistics : null;
    }

    /**
     * Queue the statistics update job, unless it was queued recently
     */
    protected function queueUpdateJob(): void
    {
        $queuedAt = (int) $this->plugin->getSetting(Application::CONTEXT_ID_NONE, SiteStatisticsPlugin::SETTING_JOB_QUEUED_AT);
        if (time() - $queuedAt < self::JOB_QUEUE_INTERVAL) {
            return;
        }

        $this->plugin->updateSetting(Application::CONTEXT_ID_NONE, SiteStatisticsPlugin::SETTING_JOB_QUEUED_AT, time(), 'int');
        dispatch(new UpdateSiteStatisticsJob());
    }

    /**
     * Format a number for display according to the current locale
     */
    protected function formatNumber(int $number): string
    {
        if (class_exists(NumberFormatter::class)) {
            $formatted = (new NumberFormatter(Locale::getLocale(), NumberFormatter::DECIMAL))->format($number);
            if ($formatted !== false) {
                return $formatted;
            }
        }
        return number_format($number);
    }

    /**
     * Format a fraction (0-1) as a percentage according to the current locale
     */
    protected function formatPercent(float $fraction): string
    {
        if (class_exists(NumberFormatter::class)) {
            $formatter = new NumberFormatter(Locale::getLocale(), NumberFormatter::PERCENT);
            $formatter->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, 1);
            $formatted = $formatter->format($fraction);
            if ($formatted !== false) {
                return $formatted;
            }
        }
        return number_format($fraction * 100, 1) . ' %';
    }

    /**
     * Add the formatted value and the formatted share of the total to each chart item
     *
     * @param array $items List of [label, value] items
     *
     * @return array List of [label, value, formattedValue, formattedPercentOfTotal] items
     */
    protected function getChartItems(array $items): array
    {
        $total = max(1, array_sum(array_column($items, 'value')));

        return array_map(fn ($item) => [
            'label' => $item['label'],
            'value' => $item['value'],
            'formattedValue' => $this->formatNumber($item['value']),
            'formattedPercentOfTotal' => $this->formatPercent($item['value'] / $total),
        ], $items);
    }


    /**
     * Get the language chart items: the most common languages, and the rest combined as "Other"
     *
     * @param array $submissionsByLanguage List of [locale, count] items, most common language first
     *
     * @return array List of [label, value] items
     */
    protected function getLanguageItems(array $submissionsByLanguage): array
    {
        $items = array_map(fn ($item) => [
            'label' => $this->getLanguageName($item['locale']),
            'value' => $item['count'],
        ], array_slice($submissionsByLanguage, 0, self::LANGUAGE_COUNT));

        $otherCount = array_sum(array_column(array_slice($submissionsByLanguage, self::LANGUAGE_COUNT), 'count'));
        if ($otherCount > 0) {
            $items[] = [
                'label' => __('plugins.generic.siteStatistics.otherLanguages'),
                'value' => $otherCount,
            ];
        }
        return $items;
    }

    /**
     * Get the name of the language of a locale, in the current locale
     *
     * Uses the ISO 639 language list, so that languages that are not
     * installed in the application also get a name.
     */
    protected function getLanguageName(string $locale): string
    {
        $currentLocale = Locale::getLocale();

        // Installed locales, including the country when the locale has one, e.g. "Portuguese (Brazil)"
        $metadata = Locale::getMetadata($locale);
        if ($metadata) {
            return $metadata->getDisplayName($currentLocale, true);
        }

        if (!preg_match('/^[a-z]{2,3}/', $locale, $matches)) {
            return $locale;
        }
        $languages = Locale::getLanguages($currentLocale);
        $language = strlen($matches[0]) === 2
            ? $languages->getByAlpha2($matches[0])
            : $languages->getByAlpha3($matches[0]);

        return $language ? PKPString::ucfirst($language->getLocalName()) : $locale;
    }

    /**
     * Localize the data in an array containing the most read journals
     *
     * @param array $mostReadJournals List of [contextId, metric] items
     *
     * @return array List of [url, name, metric] items
     */
    protected function getLocalizedMostReadJournals(Request $request, array $mostReadJournals): array
    {
        $journals = [];
        foreach ($mostReadJournals as $item) {
            $context = Services::get('context')->get($item['contextId']);
            // The journal may have been disabled after the statistics were compiled
            if (!$context?->getEnabled()) {
                continue;
            }
            $journals[] = [
                'url' => $request->getDispatcher()->url($request, Application::ROUTE_PAGE, $context->getPath()),
                'name' => $context->getLocalizedName(),
                'metric' => $this->formatNumber($item['metric']),
            ];
        }
        return $journals;
    }

    /**
     * Localize the data in an array containing most read submissions
     *
     * @param array $mostReadArray List of [submissionId, metric] items
     *
     * @return array List of [url, submission, context, metric] items
     */
    protected function getLocalizedMostReadArray(Request $request, array $mostReadArray): array
    {
        $compiler = new SiteStatisticsCompiler();
        $localizedMostReadArray = [];
        foreach ($mostReadArray as $metric) {
            // The submission may have been unpublished or deleted after the statistics were compiled
            $submission = Repo::submission()->get($metric['submissionId']);
            if (!$compiler->isPublished($submission)) {
                continue;
            }
            $publication = $submission->getCurrentPublication();

            $context = Services::get('context')->get($submission->getData('contextId'));
            // The journal may have been disabled after the statistics were compiled
            if (!$context?->getEnabled()) {
                continue;
            }

            $localizedMostReadArray[] = [
                'url' => $request->getDispatcher()->url($request, Application::ROUTE_PAGE, $context->getPath(), 'article', 'view', [$submission->getBestId()]),
                'submission' => $publication->getLocalizedFullTitle(null, 'html'),
                'context' => $context->getLocalizedName(),
                'metric' => $this->formatNumber($metric['metric']),
            ];
        }
        return $localizedMostReadArray;
    }
}
