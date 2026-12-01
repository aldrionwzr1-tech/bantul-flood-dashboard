import Chart from 'chart.js/auto';
import { useTheme } from './useTheme.js';

// Module-scoped singleton registry for charts
const charts = new Map();

export function useChartManager() {
  const { isDarkMode } = useTheme();

  const centerTextPlugin = {
    id: 'centerText',
    beforeDraw(chart) {
      if (chart.config.type !== 'doughnut') return;
      const { width, height, ctx } = chart;
      ctx.save();
      const count = chart.config.data?.datasets?.[0]?.data?.reduce((a, b) => a + b, 0) || 0;

      ctx.font = 'bold 20px Sora, sans-serif';
      ctx.fillStyle = isDarkMode.value ? '#F8FAFC' : '#0F172A';
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      ctx.fillText(`${count}`, width / 2, height / 2 - 8);

      ctx.font = '600 10px Plus Jakarta Sans, sans-serif';
      ctx.fillStyle = isDarkMode.value ? '#94A3B8' : '#64748B';
      ctx.fillText('RECORD RISIKO', width / 2, height / 2 + 12);
      ctx.restore();
    }
  };

  function destroyChart(id) {
    if (charts.has(id)) {
      try {
        charts.get(id)?.destroy();
      } catch (e) {
        console.warn(`[useChartManager] Error destroying chart ${id}:`, e);
      }
      charts.delete(id);
    }
  }

  function clearAllCharts() {
    charts.forEach((chart, id) => {
      try {
        chart?.destroy();
      } catch (e) {
        console.warn(`[useChartManager] Error destroying chart ${id}:`, e);
      }
    });
    charts.clear();
  }

  function replaceChart(id, config) {
    destroyChart(id);
    if (typeof document === 'undefined') return null;
    const canvas = document.getElementById(id);
    if (!canvas) return null;
    try {
      const chart = new Chart(canvas, config);
      charts.set(id, chart);
      return chart;
    } catch (e) {
      console.error(`[useChartManager] Failed to create chart ${id}:`, e);
      return null;
    }
  }

  function getChart(id) {
    return charts.get(id);
  }

  return {
    charts,
    replaceChart,
    destroyChart,
    clearAllCharts,
    getChart,
    centerTextPlugin
  };
}
