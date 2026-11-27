/**
 * @file plugins/generic/siteStatistics/js/siteStatistics.js
 *
 * Copyright (c) 2014-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @brief Draw the site statistics charts with Chart.js.
 *
 * Each chart is drawn from the data table next to it. The tables are only
 * visible to screen readers. Colors, fonts and the chart size are read from
 * the CSS of the page, see the custom properties in css/siteStatistics.css.
 */
(() => {
	'use strict';

	/** Number of pie chart colors defined in the CSS */
	const PIE_COLOR_COUNT = 6;

	/**
	 * Get the value of a CSS custom property, or the fallback if it is not set
	 */
	const cssVar = (element, name, fallback) =>
		getComputedStyle(element).getPropertyValue(name).trim() || fallback;

	/**
	 * Read the rows of a data table: the label from the row header, the
	 * value from the data-value attribute of the first cell and the
	 * already formatted texts of the cells for the tooltips.
	 */
	const readTable = (table) =>
		Array.from(table.tBodies[0].rows).map((row) => ({
			label: row.cells[0].textContent.trim(),
			value: Number(row.cells[1].dataset.value),
			formattedValue: row.cells[1].textContent.trim(),
			formattedShare: row.cells[2] ? row.cells[2].textContent.trim() : null,
		}));

	/**
	 * Get the options shared by all the charts
	 */
	const getCommonOptions = (items) => ({
		responsive: true,
		maintainAspectRatio: false,
		animation: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? false : undefined,
		plugins: {
			tooltip: {
				callbacks: {
					title: (tooltipItems) => items[tooltipItems[0].dataIndex].label,
					label: (tooltipItem) => {
						const item = items[tooltipItem.dataIndex];
						return item.formattedShare
							? `${item.formattedShare} (${item.formattedValue})`
							: item.formattedValue;
					},
				},
			},
		},
	});

	/**
	 * Column chart, e.g. articles per year
	 */
	const getBarChartConfig = (container, items) => {
		const options = getCommonOptions(items);
		const numberFormat = new Intl.NumberFormat(document.documentElement.lang || undefined);
		const gridColor = cssVar(container, '--site-stats-border', 'rgba(0, 0, 0, 0.1)');

		options.plugins.legend = {display: false};
		options.scales = {
			x: {
				grid: {display: false},
				ticks: {autoSkip: true, maxRotation: 0},
			},
			y: {
				beginAtZero: true,
				grid: {color: gridColor},
				border: {display: false},
				ticks: {precision: 0, callback: (value) => numberFormat.format(value)},
			},
		};

		return {
			type: 'bar',
			data: {
				labels: items.map((item) => item.label),
				datasets: [{
					data: items.map((item) => item.value),
					backgroundColor: cssVar(container, '--site-stats-accent', '#1e6292'),
					hoverBackgroundColor: cssVar(container, '--site-stats-accent-hover', '#164a6e'),
					borderRadius: 2,
					barPercentage: 1,
					categoryPercentage: 0.9,
					// Keep the bars narrow when there are only a few years
					maxBarThickness: 48,
				}],
			},
			options,
		};
	};

	/**
	 * Pie chart, e.g. articles by language
	 */
	const getPieChartConfig = (container, items) => {
		const options = getCommonOptions(items);
		const colors = [];
		for (let i = 1; i <= PIE_COLOR_COUNT; i++) {
			colors.push(cssVar(container, `--site-stats-chart-color-${i}`, '#1e6292'));
		}

		options.plugins.legend = {
			position: 'bottom',
			labels: {usePointStyle: true, pointStyle: 'circle'},
		};

		return {
			type: 'pie',
			data: {
				labels: items.map((item) => item.label),
				datasets: [{
					data: items.map((item) => item.value),
					backgroundColor: items.map((item, i) => colors[i % colors.length]),
					borderColor: cssVar(container, '--site-stats-chart-border', '#fff'),
					// A single slice would otherwise show a line at the top
					borderWidth: items.length > 1 ? 2 : 0,
				}],
			},
			options,
		};
	};

	const chartConfigs = {
		bar: getBarChartConfig,
		pie: getPieChartConfig,
	};

	const drawCharts = () => {
		if (typeof window.Chart === 'undefined') {
			return;
		}

		document.querySelectorAll('[data-site-stats-chart]').forEach((container) => {
			const getConfig = chartConfigs[container.dataset.siteStatsChart];
			const canvas = container.querySelector('canvas');
			const table = container.querySelector('table');
			if (!getConfig || !canvas || !table) {
				return;
			}

			// Use the fonts and text color of the theme
			const style = getComputedStyle(container);
			window.Chart.defaults.font.family = style.fontFamily;
			window.Chart.defaults.color = cssVar(container, '--site-stats-text-muted', style.color);

			new window.Chart(canvas, getConfig(container, readTable(table)));

			// The chart area is hidden until the chart has been drawn
			container.classList.add('site-stats__chart--ready');
		});
	};

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', drawCharts);
	} else {
		drawCharts();
	}
})();
