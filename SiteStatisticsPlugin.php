<?php

/**
 * @file plugins/generic/siteStatistics/SiteStatisticsPlugin.php
 *
 * Copyright (c) 2013-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class SiteStatisticsPlugin
 *
 * @brief This plugin creates a public site wide statistics page.
 */

namespace APP\plugins\generic\siteStatistics;

use APP\core\Application;
use APP\core\Request;
use APP\core\Services;
use APP\facades\Repo;
use APP\plugins\generic\siteStatistics\classes\SiteStatisticsCompiler;
use NumberFormatter;
use PKP\core\PKPApplication;
use PKP\db\DAORegistry;
use PKP\facades\Locale;
use PKP\plugins\GenericPlugin;
use PKP\plugins\Hook;
use PKP\plugins\PluginRegistry;
use PKP\plugins\PluginSettingsDAO;

class SiteStatisticsPlugin extends GenericPlugin
{
    /** Navigation menu item type for the site statistics page */
    public const NMI_TYPE = 'SITESTATISTICS_NMI';

    /** Plugin setting holding the compiled site statistics */
    public const SETTING_STATISTICS = 'statistics';

    /** Plugin setting holding the time the update job was last queued from the statistics page */
    public const SETTING_JOB_QUEUED_AT = 'jobQueuedAt';

    /** Age in seconds after which cached statistics may be stale: the daily update, plus a margin */
    public const STALE_AFTER = 25 * 60 * 60;

    /**
     * Get the plugin instance, loading the plugin if needed (e.g. in a job or a scheduled task)
     */
    public static function getPluginInstance(): ?self
    {
        $plugin = PluginRegistry::getPlugin('generic', 'sitestatisticsplugin')
            ?? PluginRegistry::loadPlugin('generic', 'siteStatistics');
        return $plugin instanceof self ? $plugin : null;
    }

    /**
     * Flush the cache of the site level settings of this plugin
     *
     * PluginSettingsDAO::updateSetting() flushes the settings cache before it
     * writes the new value to the database. A request that reads the settings
     * in between rebuilds the cache from the old values, and the cache then
     * stays stale. This happens easily on a busy site, because every request
     * reads the settings of this plugin. Flushing again after the update makes
     * the next read load the new values from the database.
     */
    public function flushSettingsCache(): void
    {
        $pluginSettingsDao = DAORegistry::getDAO('PluginSettingsDAO'); /** @var PluginSettingsDAO $pluginSettingsDao */
        $pluginSettingsDao->_getCache(Application::CONTEXT_ID_NONE, $this->getName())->flush();
    }

    /**
     * Get the compiled statistics
     *
     * The statistics are saved by the update job, in another process than the
     * one reading them. If the cached settings have no statistics or only old
     * ones, the settings cache may be stale, so flush it and read the
     * statistics again from the database.
     */
    public function getStatistics(): ?array
    {
        $statistics = $this->getSetting(Application::CONTEXT_ID_NONE, self::SETTING_STATISTICS);
        if (empty($statistics) || time() - (int) ($statistics['generatedAt'] ?? 0) > self::STALE_AFTER) {
            $this->flushSettingsCache();
            $statistics = $this->getSetting(Application::CONTEXT_ID_NONE, self::SETTING_STATISTICS);
        }
        return is_array($statistics) && !empty($statistics) ? $statistics : null;
    }

    /**
     * Get the most read recently published submissions of the last days, e.g. for a theme
     *
     * @param ?int $count Maximum number of submissions, all when null
     *
     * @return array List of [url, submission, context, metric] items, see getLocalizedMostRead()
     */
    public function getRecentMostRead(Request $request, ?int $count = null): array
    {
        return $this->getLocalizedMostRead($request, $this->getStatistics()['lastMonthMostRead'] ?? [], $count);
    }

    /**
     * Localize a list of most read submissions for display
     *
     * Submissions that are no longer published, or whose journal is no longer
     * enabled, are left out.
     *
     * @param array $mostRead List of [submissionId, metric] items
     * @param ?int $count Maximum number of submissions, all when null
     *
     * @return array List of items with the URL of the submission, its title as
     *  HTML, the name of the journal and the formatted number of downloads:
     *  [url, submission, context, metric]
     */
    public function getLocalizedMostRead(Request $request, array $mostRead, ?int $count = null): array
    {
        $compiler = new SiteStatisticsCompiler();
        $localizedMostRead = [];
        foreach ($mostRead as $item) {
            if ($count !== null && count($localizedMostRead) >= $count) {
                break;
            }

            // The submission may have been unpublished or deleted after the statistics were compiled
            $submission = Repo::submission()->get($item['submissionId']);
            if (!$compiler->isPublished($submission)) {
                continue;
            }

            // The journal may have been disabled after the statistics were compiled
            $context = Services::get('context')->get($submission->getData('contextId'));
            if (!$context?->getEnabled()) {
                continue;
            }

            $localizedMostRead[] = [
                'url' => $request->getDispatcher()->url($request, Application::ROUTE_PAGE, $context->getPath(), 'article', 'view', [$submission->getBestId()]),
                'submission' => $submission->getCurrentPublication()->getLocalizedFullTitle(null, 'html'),
                'context' => $context->getLocalizedName(),
                'metric' => $this->formatNumber($item['metric']),
            ];
        }
        return $localizedMostRead;
    }

    /**
     * Format a number for display according to the current locale
     */
    public function formatNumber(int $number): string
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
     * @copydoc Plugin::register()
     *
     * @param null|mixed $mainContextId
     */
    public function register($category, $path, $mainContextId = null): bool
    {
        $success = parent::register($category, $path, $mainContextId);

        if (!$success || Application::isUnderMaintenance()) {
            return $success;
        }

        // Site plugin: the enabled setting is always stored for the site (context ID 0)
        if (!$this->getEnabled()) {
            return $success;
        }

        // Register the scheduled task. This is done also within journals,
        // because the Acron plugin may parse the cron tab on any request.
        Hook::add('AcronPlugin::parseCronTab', $this->addScheduledTasks(...));

        // Only active on site level requests, never within a journal
        if (Application::get()->getRequest()->getContext() !== null) {
            return $success;
        }

        Hook::add('LoadHandler', $this->setPageHandler(...));
        Hook::add('NavigationMenus::itemTypes', $this->addMenuItemTypes(...));
        Hook::add('NavigationMenus::displaySettings', $this->setMenuItemDisplayDetails(...));

        return $success;
    }

    /**
     * Add the plugin scheduled tasks to the Acron plugin cron tab
     *
     * @param array $args [
     *
     *      @option array Paths to the scheduled task files
     * ]
     */
    public function addScheduledTasks(string $hookName, array $args): bool
    {
        $taskFilesPath = & $args[0];
        $taskFilesPath[] = $this->getPluginPath() . '/scheduledTasks.xml';
        return Hook::CONTINUE;
    }

    /**
     * Route requests for the site statistics page handler
     *
     * @param array $args [
     *
     *      @option string Page
     *      @option string Operation
     *      @option string Source file
     *      @option Handler Handler
     * ]
     */
    public function setPageHandler(string $hookName, array $args): bool
    {
        $page = $args[0];
        $op = $args[1];
        $handler = & $args[3];

        // Only the index operation is a page. Without this check every public
        // method of the handler, e.g. setupTemplate(), could be called as a page.
        // The operation is empty when the URL does not include it.
        if ($page === 'statistics' && in_array($op, ['', 'index'], true)) {
            $handler = new SiteStatisticsPageHandler($this);
            return Hook::ABORT;
        }
        return Hook::CONTINUE;
    }

    /**
     * Add the navigation menu item type
     *
     * @param array $args [
     *
     *      @option array Existing menu item types
     * ]
     */
    public function addMenuItemTypes(string $hookName, array $args): bool
    {
        $types = & $args[0];
        $types[self::NMI_TYPE] = [
            'title' => __('plugins.generic.siteStatistics.navMenuItem'),
            'description' => __('plugins.generic.siteStatistics.navMenuItem.description'),
        ];
        return Hook::CONTINUE;
    }

    /**
     * Set the display details for the custom menu item type
     *
     * @param array $args [
     *
     *      @option NavigationMenuItem
     * ]
     */
    public function setMenuItemDisplayDetails(string $hookName, array $args): bool
    {
        $navigationMenuItem = $args[0];
        if ($navigationMenuItem->getType() === self::NMI_TYPE) {
            $request = Application::get()->getRequest();
            $navigationMenuItem->setUrl($request->getDispatcher()->url(
                $request,
                PKPApplication::ROUTE_PAGE,
                'index',
                'statistics'
            ));
        }
        return Hook::CONTINUE;
    }

    /**
     * @copydoc Plugin::isSitePlugin()
     */
    public function isSitePlugin(): bool
    {
        return true;
    }

    /**
     * @copydoc Plugin::getDisplayName()
     */
    public function getDisplayName(): string
    {
        return __('plugins.generic.siteStatistics.name');
    }

    /**
     * @copydoc Plugin::getDescription()
     */
    public function getDescription(): string
    {
        return __('plugins.generic.siteStatistics.description');
    }
}
