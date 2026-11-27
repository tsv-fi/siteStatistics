{**
 * plugins/generic/siteStatistics/templates/siteStatistics.tpl
 *
 * Copyright (c) 2014-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * Site statistics page, for themes that use the header and footer components
 * of the default theme.
 *
 * Themes with their own page layout can override this template and include
 * $siteStatisticsContentTemplate in their layout. Example for a theme that
 * extends a layout template, in
 * <theme>/templates/plugins/generic/siteStatistics/templates/siteStatistics.tpl:
 *
 *   {extends file="frontend/layout.tpl"}
 *   {block name="content"}
 *     <h1>...</h1>
 *     {include file=$siteStatisticsContentTemplate}
 *   {/block}
 *}
{capture assign="pageTitle"}{translate key="plugins.generic.siteStatistics.pageTitle" siteName=$siteName}{/capture}
{include file="frontend/components/header.tpl" pageTitleTranslated=$pageTitle}

<div class="page page_index_statistics">
	{include file="frontend/components/breadcrumbs.tpl" currentTitle=$pageTitle}
	<h1>
		{$pageTitle|escape}
	</h1>

	{include file=$siteStatisticsContentTemplate}
</div>

{include file="frontend/components/footer.tpl"}
