<?php

/**
 * @file plugins/generic/siteStatistics/tasks/UpdateSiteStatisticsTask.php
 *
 * Copyright (c) 2014-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3 or later. For full terms see the file docs/COPYING.
 *
 * @class UpdateSiteStatisticsTask
 *
 * @ingroup plugins_generic_siteStatistics
 *
 * @brief Scheduled task to queue the update of the site statistics
 */

namespace APP\plugins\generic\siteStatistics\tasks;

use APP\plugins\generic\siteStatistics\jobs\UpdateSiteStatisticsJob;
use APP\plugins\generic\siteStatistics\SiteStatisticsPlugin;
use PKP\scheduledTask\ScheduledTask;

class UpdateSiteStatisticsTask extends ScheduledTask
{
    /**
     * @copydoc ScheduledTask::getName()
     */
    public function getName()
    {
        // Make sure the plugin locale data is available, e.g. when run from the command line
        SiteStatisticsPlugin::getPluginInstance();
        return __('plugins.generic.siteStatistics.task.name');
    }

    /**
     * @copydoc ScheduledTask::executeActions()
     */
    protected function executeActions()
    {
        dispatch(new UpdateSiteStatisticsJob());
        return true;
    }
}
