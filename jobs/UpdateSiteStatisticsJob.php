<?php

/**
 * @file plugins/generic/siteStatistics/jobs/UpdateSiteStatisticsJob.php
 *
 * Copyright (c) 2014-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3 or later. For full terms see the file docs/COPYING.
 *
 * @class UpdateSiteStatisticsJob
 *
 * @ingroup plugins_generic_siteStatistics
 *
 * @brief Compile the site statistics and store them in the plugin settings
 */

namespace APP\plugins\generic\siteStatistics\jobs;

use APP\core\Application;
use APP\plugins\generic\siteStatistics\classes\SiteStatisticsCompiler;
use APP\plugins\generic\siteStatistics\SiteStatisticsPlugin;
use PKP\jobs\BaseJob;

class UpdateSiteStatisticsJob extends BaseJob
{
    /** Compiling the statistics can take a while on large sites */
    public int $timeout = 600;

    /**
     * Execute the job
     */
    public function handle(): void
    {
        $plugin = SiteStatisticsPlugin::getPluginInstance();
        if (!$plugin?->getEnabled()) {
            return;
        }

        $plugin->updateSetting(
            Application::CONTEXT_ID_NONE,
            SiteStatisticsPlugin::SETTING_STATISTICS,
            (new SiteStatisticsCompiler())->compile(),
            'array'
        );

        // The settings cache may have been rebuilt from the old values during the update
        $plugin->flushSettingsCache();
    }
}
