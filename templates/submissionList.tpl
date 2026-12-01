{**
 * plugins/generic/siteStatistics/templates/submissionList.tpl
 *
 * Copyright (c) 2014-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * List of most read submissions on the site statistics page.
 *
 * @uses $submissions array List of [url, submission, context, metric] items
 * @uses $siteStatisticsIconTemplate string Template resource of the icons
 *}
{if $submissions}
	<ol class="site-stats__list">
		{foreach from=$submissions item="submission"}
			<li class="site-stats__list-item">
				<a href="{$submission.url|escape}" class="site-stats__list-link">
					<span class="site-stats__list-title">
						{$submission.submission|strip_unsafe_html}
					</span>
					<span class="site-stats__list-meta">
						<span class="site-stats__list-secondary">
							{$submission.context|escape}
						</span>
						<span class="site-stats__list-metric">
							{include file=$siteStatisticsIconTemplate icon="download"}
							{translate key="plugins.generic.siteStatistics.downloads" downloads=$submission.metric}
						</span>
					</span>
				</a>
			</li>
		{/foreach}
	</ol>
{else}
	<p class="site-stats__empty">
		{translate key="plugins.generic.siteStatistics.noData"}
	</p>
{/if}
