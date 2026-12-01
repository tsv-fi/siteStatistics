# Site Statistics

A plugin for OJS 3.4 that creates a public statistics page for the whole site, covering all enabled journals.

## Statistics

- **Key figures**: number of journals, published issues, published articles and article downloads.
- **Articles published per year**: a column chart from the first published article to the current year. Articles are counted by the date they were first published, so new versions do not move them to a later year.
- **Most read journals**: the 10 journals with the most article downloads during the last 30 days.
- **Articles by language**: a pie chart of the 5 most common article languages and the rest combined as "Other", by the language chosen at submission.
- **The current year so far**: article downloads, downloads per day, published issues and new articles of the current year, shown under the language chart. The downloads are read from the monthly COUNTER statistics.
- **Most read articles**: the 20 most downloaded articles of all time, and the 20 most downloaded articles of the last 30 days among the articles first published within the last year.

Downloads are counted from the OJS usage statistics (article file downloads, abstract views are not included). Disabled journals are not included in any of the statistics.

The charts are drawn with [Chart.js](https://www.chartjs.org/). The data of each chart is also on the page as a table that is only visible to screen readers.

## Installation

The plugin uses Chart.js, which is installed with Composer. When installing the plugin from the source code, run in the plugin folder:

```
composer install
```

This downloads Chart.js into `lib/vendor`.

## Usage

1. Enable the plugin in the site administration plugin settings.
2. Go to the site navigation menu settings, add a navigation menu item with the type "Site Statistics" and add it to the site navigation menu.
3. The page is available at `index/statistics`.

The plugin works only on the site level. It is not available within journals.

## Updating the statistics

The statistics are compiled once a day by a scheduled task, which queues a job that does the work. This keeps the page fast also on large sites. The page shows the date of the last update.

Both scheduled tasks and jobs need to be running:

- **Scheduled tasks**: enable the Acron plugin, or run the plugin's tasks file from the server's cron, e.g. once an hour:
  ```
  php tools/runScheduledTasks.php plugins/generic/siteStatistics/scheduledTasks.xml
  ```
  The task runs once a day after 3 am, so that the usage statistics of the previous day have been processed. When using Acron on a site where the plugin was already enabled, disable and enable the plugin once after upgrading, so that Acron finds the new task.
- **Jobs**: run a queue worker (`php lib/pkp/tools/jobs.php work`), or enable `job_runner` in the `[queues]` section of `config.inc.php`.

Right after the plugin is enabled there are no statistics yet. The first visit to the page queues the job, and the page shows a message until the job has run.

For performance, the download statistics are read directly from the `metrics_submission` table instead of through the OJS publication statistics service. The table has no index for date ranges, so the queries of the service read the whole table, which can take several minutes on large sites. The plugin reads the table once for the all time statistics, and uses the indexed `load_id` column (the name of the daily usage log file, `usage_events_YYYYMMDD.log`) to read only the rows of the last 30 days. On a site with 35 million rows in the table, these queries take about a minute. Because the statistics service is not used, plugins that change the statistics through its hooks do not affect these statistics.

## Using the statistics in a theme

A theme can show the recently published most read articles, e.g. on the site front page:

```php
$plugin = PluginRegistry::getPlugin('generic', 'sitestatisticsplugin');
$mostRead = $plugin?->getEnabled() ? $plugin->getRecentMostRead($request, 6) : [];
```

Each item has the article `url`, the article title as HTML (`submission`), the journal name (`context`) and the formatted number of downloads (`metric`). The list is read from the compiled statistics, so it adds no statistics queries to the page.

## Customizing the look

The page uses the fonts and text color of the theme. Colors, spacing and chart sizes are CSS custom properties, which can be overridden in the theme or in custom CSS, for example:

```css
.site-stats {
    --site-stats-accent: #8a1538;
    --site-stats-chart-height: 20rem;
    --site-stats-chart-color-1: #8a1538;
}
```

All the properties are listed at the top of `css/siteStatistics.css`. The charts read their colors from these properties when the page is loaded: `--site-stats-accent` for the column chart, and `--site-stats-chart-color-1` to `--site-stats-chart-color-6` for the pie chart slices.

## Translations

English, Finnish and Swedish.

[![Plugin created by The Federation of Finnish Learned Societies](https://img.shields.io/badge/Plugin%20created%20by-The%20Federation%20of%20Finnish%20Learned%20Societies-5A2A82?style=for-the-badge&labelColor=4B196E&logoColor=white)](https://tsv.fi/en/)
