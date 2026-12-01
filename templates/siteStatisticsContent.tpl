{**
 * plugins/generic/siteStatistics/templates/siteStatisticsContent.tpl
 *
 * Copyright (c) 2014-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * Content of the site statistics page, without the page header, title and
 * footer. Included by siteStatistics.tpl, which themes can override to show
 * the content in their own page layout.
 *
 * The charts are drawn with Chart.js by js/siteStatistics.js, from the data
 * tables that are only visible to screen readers.
 *}
<div class="site-stats">
	{if !$generatedAt}
		<p class="site-stats__notice">
			{translate key="plugins.generic.siteStatistics.pending"}
		</p>
	{else}
		<p class="site-stats__updated">
			{translate key="plugins.generic.siteStatistics.updated" date=$generatedAt|date_format:$dateFormatShort}
		</p>

		{* Key figures *}
		<section class="site-stats__section site-stats__section--key-figures">
			<h2 class="site-stats__heading">
				{translate key="plugins.generic.siteStatistics.keyNumbers"}
			</h2>
			<ul class="site-stats__tiles">
				<li class="site-stats__tile">
					<span class="site-stats__tile-label">
						{include file=$siteStatisticsIconTemplate icon="journals"}
						{translate key="plugins.generic.siteStatistics.journalCount"}
					</span>
					<span class="site-stats__tile-value">{$journalCount|escape}</span>
				</li>
				<li class="site-stats__tile">
					<span class="site-stats__tile-label">
						{include file=$siteStatisticsIconTemplate icon="issues"}
						{translate key="plugins.generic.siteStatistics.issueCount"}
					</span>
					<span class="site-stats__tile-value">{$issueCount|escape}</span>
				</li>
				<li class="site-stats__tile">
					<span class="site-stats__tile-label">
						{include file=$siteStatisticsIconTemplate icon="articles"}
						{translate key="plugins.generic.siteStatistics.submissionCount"}
					</span>
					<span class="site-stats__tile-value">{$submissionCount|escape}</span>
				</li>
				<li class="site-stats__tile">
					<span class="site-stats__tile-label">
						{include file=$siteStatisticsIconTemplate icon="download"}
						{translate key="plugins.generic.siteStatistics.allTimeDownloads"}
					</span>
					<span class="site-stats__tile-value">{$allTimeDownloads|escape}</span>
				</li>
			</ul>
		</section>

		{* Articles published per year *}
		<section class="site-stats__section site-stats__section--by-year">
			<h2 class="site-stats__heading" id="site-stats-by-year-heading">
				{translate key="plugins.generic.siteStatistics.submissionsByYear"}
			</h2>
			{if $submissionsByYear}
				{*
				 * The chart is drawn from the table by js/siteStatistics.js. The chart is
				 * hidden from screen readers and the table is only visible to screen readers.
				 *}
				<div class="site-stats__chart site-stats__chart--bar" data-site-stats-chart="bar">
					<div class="site-stats__chart-canvas" aria-hidden="true">
						<canvas></canvas>
					</div>
					{* Visually hidden on a div: on a table, the height and overflow of the hidden class do not apply *}
					<div class="site-stats__screen-reader-only">
						<table aria-labelledby="site-stats-by-year-heading">
							<thead>
								<tr>
									<th scope="col">{translate key="plugins.generic.siteStatistics.year"}</th>
									<th scope="col">{translate key="plugins.generic.siteStatistics.submissionCount"}</th>
								</tr>
							</thead>
							<tbody>
								{foreach from=$submissionsByYear item="yearItem"}
									<tr>
										<th scope="row">{$yearItem.label|escape}</th>
										<td data-value="{$yearItem.value|escape}">{$yearItem.formattedValue|escape}</td>
									</tr>
								{/foreach}
							</tbody>
						</table>
					</div>
				</div>
			{else}
				<p class="site-stats__empty">
					{translate key="plugins.generic.siteStatistics.noData"}
				</p>
			{/if}
		</section>

		<div class="site-stats__grid">
			{* Most read journals *}
			<section class="site-stats__section site-stats__section--journals">
				<h2 class="site-stats__heading">
					{translate key="plugins.generic.siteStatistics.mostReadJournals"}
				</h2>
				{if $mostReadJournals}
					<ol class="site-stats__list">
						{foreach from=$mostReadJournals item="journal"}
							<li class="site-stats__list-item">
								<a href="{$journal.url|escape}" class="site-stats__list-link">
									<span class="site-stats__list-title">
										{$journal.name|escape}
									</span>
									<span class="site-stats__list-meta">
										<span class="site-stats__list-metric">
											{include file=$siteStatisticsIconTemplate icon="download"}
											{translate key="plugins.generic.siteStatistics.downloads" downloads=$journal.metric}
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
			</section>

			{* Articles by language and the current year, stacked in the same column *}
			<div class="site-stats__column">
				<section class="site-stats__section site-stats__section--languages">
					<h2 class="site-stats__heading" id="site-stats-languages-heading">
						{translate key="plugins.generic.siteStatistics.submissionsByLanguage"}
					</h2>
					{if $submissionsByLanguage}
						{*
						 * The chart is hidden from screen readers. The table is the legend of the chart,
						 * with the numbers, so also the smallest languages can be read.
						 *}
						<div class="site-stats__chart site-stats__chart--pie" data-site-stats-chart="pie">
							<div class="site-stats__chart-canvas" aria-hidden="true">
								<canvas></canvas>
							</div>
							<table class="site-stats__legend" aria-labelledby="site-stats-languages-heading">
								<thead>
									<tr>
										<th scope="col">{translate key="plugins.generic.siteStatistics.language"}</th>
										<th scope="col">{translate key="plugins.generic.siteStatistics.submissionCount"}</th>
										<th scope="col">{translate key="plugins.generic.siteStatistics.share"}</th>
									</tr>
								</thead>
								<tbody>
									{foreach from=$submissionsByLanguage item="language"}
										<tr>
											<th scope="row"><span class="site-stats__legend-swatch" aria-hidden="true"></span>{$language.label|escape}</th>
											<td data-value="{$language.value|escape}">{$language.formattedValue|escape}</td>
											<td>{$language.formattedPercentOfTotal|escape}</td>
										</tr>
									{/foreach}
								</tbody>
							</table>
						</div>
					{else}
						<p class="site-stats__empty">
							{translate key="plugins.generic.siteStatistics.noData"}
						</p>
					{/if}
				</section>

				{* The current year so far *}
				{if $currentYear}
					<section class="site-stats__section site-stats__section--year">
						<h2 class="site-stats__heading">
							{translate key="plugins.generic.siteStatistics.yearHeading" year=$currentYear}
						</h2>
						<ul class="site-stats__tiles site-stats__tiles--compact">
							<li class="site-stats__tile">
								<span class="site-stats__tile-label">
									{include file=$siteStatisticsIconTemplate icon="download"}
									{translate key="plugins.generic.siteStatistics.yearDownloads"}
								</span>
								<span class="site-stats__tile-value">{$yearDownloads|escape}</span>
							</li>
							<li class="site-stats__tile">
								<span class="site-stats__tile-label">
									{include file=$siteStatisticsIconTemplate icon="trend"}
									{translate key="plugins.generic.siteStatistics.yearDownloadsPerDay"}
								</span>
								<span class="site-stats__tile-value">{$yearDownloadsPerDay|escape}</span>
							</li>
							<li class="site-stats__tile">
								<span class="site-stats__tile-label">
									{include file=$siteStatisticsIconTemplate icon="issues"}
									{translate key="plugins.generic.siteStatistics.yearIssueCount"}
								</span>
								<span class="site-stats__tile-value">{$yearIssueCount|escape}</span>
							</li>
							<li class="site-stats__tile">
								<span class="site-stats__tile-label">
									{include file=$siteStatisticsIconTemplate icon="articles"}
									{translate key="plugins.generic.siteStatistics.yearSubmissionCount"}
								</span>
								<span class="site-stats__tile-value">{$yearSubmissionCount|escape}</span>
							</li>
						</ul>
					</section>
				{/if}
			</div>

			{* All time most read articles *}
			<section class="site-stats__section site-stats__section--most-read">
				<h2 class="site-stats__heading">
					{translate key="plugins.generic.siteStatistics.allTimeMostReadSubmissions"}
				</h2>
				{include file=$submissionListTemplate submissions=$allTimeMostRead}
			</section>

			{* Most read recently published articles during the last 30 days *}
			<section class="site-stats__section site-stats__section--trending">
				<h2 class="site-stats__heading">
					{translate key="plugins.generic.siteStatistics.lastMonthMostReadSubmissions"}
				</h2>
				<p class="site-stats__description">
					{translate key="plugins.generic.siteStatistics.lastMonthMostReadSubmissions.description"}
				</p>
				{include file=$submissionListTemplate submissions=$lastMonthMostRead}
			</section>
		</div>
	{/if}
</div>
