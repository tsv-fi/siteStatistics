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
use PKP\core\PKPApplication;
use PKP\db\DAORegistry;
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
