import { formatNumber } from './formatters.js';
import { clampLabelX } from './chartMath.js';

function resolveColor(isDark, lightColor = '#0F172A', darkColor = '#F8FAFC') {
  return isDark ? darkColor : lightColor;
}

/**
 * Donut chart plugin: draws "count (pct%)" outside each slice with leader lines
 * and optionally draws the total in the center cutout.
 */
export function createDonutLabelsPlugin({
  id = 'donutSliceLabels',
  getIsDark = () => false,
  centerLabel = 'Total',
  showCenterTotal = true,
} = {}) {
  return {
    id,
    afterDatasetsDraw(chart) {
      const { ctx, chartArea } = chart;
      const meta = chart.getDatasetMeta(0);
      const data = chart.data?.datasets?.[0]?.data || [];
      if (!meta?.data?.length) return;

      const isDark = Boolean(getIsDark());
      const total = data.reduce((sum, v) => sum + (Number(v) || 0), 0);
      if (total <= 0) return;

      const textColor = resolveColor(isDark);
      const mutedColor = resolveColor(isDark, '#64748B', '#94A3B8');
      const leaderColor = resolveColor(isDark, 'rgba(71, 85, 105, 0.55)', 'rgba(148, 163, 184, 0.6)');

      ctx.save();

      if (showCenterTotal && meta.data[0]) {
        const cx = meta.data[0].x;
        const cy = meta.data[0].y;
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.font = '800 18px Inter, system-ui, sans-serif';
        ctx.fillStyle = textColor;
        ctx.fillText(formatNumber(total, 0), cx, cy - 7);
        ctx.font = '600 10.5px Inter, system-ui, sans-serif';
        ctx.fillStyle = mutedColor;
        ctx.fillText(centerLabel, cx, cy + 11);
      }

      ctx.font = '700 11px Inter, system-ui, sans-serif';
      const placedYs = { left: [], right: [] };

      meta.data.forEach((arc, idx) => {
        const val = Number(data[idx] || 0);
        if (val <= 0) return;

        const pct = Math.round((val / total) * 100);
        const label = `${formatNumber(val, 0)} (${pct}%)`;

        const midAngle = (arc.startAngle + arc.endAngle) / 2;
        const cos = Math.cos(midAngle);
        const sin = Math.sin(midAngle);
        const r = arc.outerRadius;

        const startX = arc.x + cos * (r + 2);
        const startY = arc.y + sin * (r + 2);
        const elbowX = arc.x + cos * (r + 12);
        let elbowY = arc.y + sin * (r + 12);

        const isRight = cos >= 0;
        const sideList = isRight ? placedYs.right : placedYs.left;
        for (const prevY of sideList) {
          if (Math.abs(elbowY - prevY) < 15) {
            elbowY = elbowY >= prevY ? prevY + 15 : prevY - 15;
          }
        }
        elbowY = Math.max(chartArea.top + 8, Math.min(chartArea.bottom - 8, elbowY));
        sideList.push(elbowY);

        const endX = elbowX + (isRight ? 10 : -10);

        ctx.strokeStyle = leaderColor;
        ctx.lineWidth = 1.2;
        ctx.beginPath();
        ctx.moveTo(startX, startY);
        ctx.lineTo(elbowX, elbowY);
        ctx.lineTo(endX, elbowY);
        ctx.stroke();

        ctx.fillStyle = textColor;
        ctx.textAlign = isRight ? 'left' : 'right';
        ctx.textBaseline = 'middle';
        ctx.fillText(label, endX + (isRight ? 4 : -4), elbowY);
      });

      ctx.restore();
    },
  };
}

/**
 * Bar chart plugin (supports both vertical and horizontal indexAxis: 'y' bars).
 */
export function createBarLabelsPlugin({
  id = 'barValueLabels',
  getIsDark = () => false,
  formatter = (val) => formatNumber(val, 0),
  font = '700 10.5px Inter, system-ui, sans-serif',
  skipZero = false,
} = {}) {
  return {
    id,
    afterDatasetsDraw(chart) {
      const { ctx, chartArea } = chart;
      const isHorizontal = chart.options?.indexAxis === 'y';
      const isDark = Boolean(getIsDark());
      const textColor = resolveColor(isDark);

      ctx.save();
      ctx.font = font;

      chart.data.datasets.forEach((dataset, dsIndex) => {
        const meta = chart.getDatasetMeta(dsIndex);
        if (!meta?.visible || !meta?.data?.length) return;

        meta.data.forEach((bar, idx) => {
          const raw = dataset.data?.[idx];
          if (raw === null || raw === undefined || !Number.isFinite(Number(raw))) return;
          const val = Number(raw);
          if (skipZero && val === 0) return;

          const label = formatter(val, { dataset, dataIndex: idx, datasetIndex: dsIndex });
          if (!label) return;

          if (isHorizontal) {
            const textWidth = ctx.measureText(label).width;
            const fitsOutside = bar.x + textWidth + 10 <= chartArea.right + 28;
            ctx.textBaseline = 'middle';
            if (fitsOutside) {
              ctx.textAlign = 'left';
              ctx.fillStyle = textColor;
              ctx.fillText(label, bar.x + 6, bar.y);
            } else {
              ctx.textAlign = 'right';
              ctx.fillStyle = '#FFFFFF';
              ctx.fillText(label, bar.x - 6, bar.y);
            }
          } else {
            ctx.textAlign = 'center';
            ctx.textBaseline = 'bottom';
            const textWidth = ctx.measureText(label).width;
            const xPos = clampLabelX(bar.x, textWidth, chartArea);
            const yPos = Math.max(chartArea.top + 10, bar.y - 5);

            // Latar pill agar label tetap terbaca di atas batang/gridline.
            ctx.fillStyle = isDark ? 'rgba(15, 23, 42, 0.85)' : 'rgba(255, 255, 255, 0.92)';
            ctx.fillRect(xPos - textWidth / 2 - 2, yPos - 11, textWidth + 4, 12);
            ctx.fillStyle = textColor;
            ctx.fillText(label, xPos, yPos);
          }
        });
      });

      ctx.restore();
    },
  };
}

/**
 * Line chart plugin: draws value labels above non-null points, with collision avoidance
 * when multiple datasets are plotted simultaneously.
 */
export function createLineLabelsPlugin({
  id = 'linePointLabels',
  getIsDark = () => false,
  formatter = (val) => formatNumber(val, 1),
  font = '700 10.5px Inter, system-ui, sans-serif',
} = {}) {
  return {
    id,
    afterDatasetsDraw(chart) {
      const { ctx, chartArea } = chart;
      const isDark = Boolean(getIsDark());
      const defaultTextColor = resolveColor(isDark);
      const bgPill = isDark ? 'rgba(15, 23, 42, 0.82)' : 'rgba(255, 255, 255, 0.88)';
      const placedBoxes = [];

      ctx.save();
      ctx.font = font;
      ctx.textAlign = 'center';
      ctx.textBaseline = 'bottom';

      const dsCount = chart.data.datasets.filter((_, i) => chart.getDatasetMeta(i)?.visible).length;

      chart.data.datasets.forEach((dataset, dsIndex) => {
        const meta = chart.getDatasetMeta(dsIndex);
        if (!meta?.visible || !meta?.data?.length) return;

        meta.data.forEach((pt, idx) => {
          const raw = dataset.data?.[idx];
          if (raw === null || raw === undefined || !Number.isFinite(Number(raw))) return;
          const val = Number(raw);
          const label = formatter(val, { dataset, dataIndex: idx, datasetIndex: dsIndex });
          if (!label) return;

          const textW = ctx.measureText(label).width;
          const x = pt.x;
          let y = Math.max(chartArea.top + 12, pt.y - 8);

          // Avoid collisions when comparing multiple stations
          const collides = placedBoxes.some(
            (b) => Math.abs(b.x - x) < (b.w + textW) / 2 + 4 && Math.abs(b.y - y) < 14
          );
          if (collides) {
            const altY = pt.y + 18;
            const altCollides = placedBoxes.some(
              (b) => Math.abs(b.x - x) < (b.w + textW) / 2 + 4 && Math.abs(b.y - altY) < 14
            );
            if (!altCollides && altY <= chartArea.bottom - 4) {
              y = altY;
            } else if (dsCount > 2) {
              return;
            }
          }

          placedBoxes.push({ x, y, w: textW });

          if (dsCount > 1) {
            ctx.fillStyle = bgPill;
            ctx.fillRect(x - textW / 2 - 3, y - 12, textW + 6, 13);
            ctx.fillStyle = dataset.borderColor || defaultTextColor;
          } else {
            ctx.fillStyle = defaultTextColor;
          }

          ctx.fillText(label, x, y);
        });
      });

      ctx.restore();
    },
  };
}

/**
 * Stacked horizontal/vertical bar plugin: draws counts inside segments if tall enough,
 * or stacked cleanly above the top of the bar for tiny segments.
 */
export function createStackedBarLabelsPlugin({
  id = 'stackedBarLabels',
  getIsDark = () => false,
  segmentTextColors = ['#FFFFFF', '#0F172A', '#0F172A'],
} = {}) {
  return {
    id,
    afterDatasetsDraw(chart) {
      const { ctx, chartArea } = chart;
      const isDark = Boolean(getIsDark());
      const smallTextColor = resolveColor(isDark);

      ctx.save();
      ctx.font = '700 10px Inter, system-ui, sans-serif';
      ctx.textAlign = 'center';

      const labelsLen = chart.data.labels?.length || 0;
      for (let i = 0; i < labelsLen; i += 1) {
        let topY = chartArea.bottom;
        const smallLabels = [];

        chart.data.datasets.forEach((ds, dsIdx) => {
          const meta = chart.getDatasetMeta(dsIdx);
          if (!meta?.visible) return;
          const bar = meta.data[i];
          const val = Number(ds.data?.[i] || 0);
          if (!bar || val <= 0) return;

          const segH = Math.abs(bar.base - bar.y);
          topY = Math.min(topY, bar.y);

          if (segH >= 14) {
            ctx.textBaseline = 'middle';
            ctx.fillStyle = segmentTextColors[dsIdx] || '#FFFFFF';
            ctx.fillText(formatNumber(val, 0), bar.x, (bar.y + bar.base) / 2);
          } else {
            smallLabels.push({ val, color: ds.backgroundColor || smallTextColor });
          }
        });

        if (smallLabels.length > 0) {
          ctx.textBaseline = 'bottom';
          let offsetY = Math.max(chartArea.top + 10, topY - 3);
          for (const item of smallLabels) {
            const bar = chart.getDatasetMeta(0).data[i];
            if (!bar) break;
            ctx.fillStyle = smallTextColor;
            ctx.fillText(formatNumber(item.val, 0), bar.x, offsetY);
            offsetY -= 11;
          }
        }
      }

      ctx.restore();
    },
  };
}

/**
 * Combo chart plugin for GeospatialView (dataset 0 = bar in ha, dataset 1 = line in %).
 */
export function createComboLabelsPlugin({
  id = 'comboBarLineLabels',
  getIsDark = () => false,
  barFormatter = (val) => `${formatNumber(val, 1)} ha`,
  lineFormatter = (val) => `${val > 0 ? '+' : ''}${formatNumber(val, 1)}%`,
  barPosition = 'above',
} = {}) {
  return {
    id,
    afterDatasetsDraw(chart) {
      const { ctx, chartArea } = chart;
      const isDark = Boolean(getIsDark());
      const textColor = resolveColor(isDark);
      const pillBg = isDark ? 'rgba(15, 23, 42, 0.9)' : 'rgba(255, 255, 255, 0.95)';

      ctx.save();
      ctx.font = '700 10.5px Inter, system-ui, sans-serif';
      ctx.textAlign = 'center';

      const barMeta = chart.getDatasetMeta(0);
      const barDs = chart.data.datasets?.[0];
      const barLabelBoxes = [];

      if (barMeta?.visible && barDs) {
        barMeta.data.forEach((bar, idx) => {
          const raw = barDs.data?.[idx];
          if (raw === null || raw === undefined || !Number.isFinite(Number(raw))) return;
          const val = Number(raw);
          const label = barFormatter(val, idx);
          const barH = Math.abs(bar.base - bar.y);
          const textW = ctx.measureText(label).width;
          const x = Math.min(Math.max(bar.x, chartArea.left + textW / 2 + 3), chartArea.right - textW / 2 - 3);

          if (barPosition !== 'above' && barH >= 24) {
            ctx.textBaseline = 'top';
            ctx.fillStyle = '#FFFFFF';
            const yInside = bar.y + 6;
            ctx.fillText(label, x, yInside);
            barLabelBoxes.push({ x, y: yInside + 6 });
          } else {
            // Label luas selalu di atas batang dengan latar pill agar tidak menabrak warna batang.
            const yAbove = Math.max(chartArea.top + 12, bar.y - 6);
            ctx.textBaseline = 'bottom';
            ctx.fillStyle = pillBg;
            ctx.fillRect(x - textW / 2 - 3, yAbove - 12, textW + 6, 13);
            ctx.fillStyle = textColor;
            ctx.fillText(label, x, yAbove);
            barLabelBoxes.push({ x, y: yAbove - 6 });
          }
        });
      }

      const lineMeta = chart.getDatasetMeta(1);
      const lineDs = chart.data.datasets?.[1];
      if (lineMeta?.visible && lineDs) {
        lineMeta.data.forEach((pt, idx) => {
          const raw = lineDs.data?.[idx];
          if (raw === null || raw === undefined || !Number.isFinite(Number(raw))) return;
          const val = Number(raw);
          const label = lineFormatter(val, idx);
          const textW = ctx.measureText(label).width;
          const x = Math.min(Math.max(pt.x, chartArea.left + textW / 2 + 4), chartArea.right - textW / 2 - 4);

          let y = pt.y - 12;
          if (y < chartArea.top + 12) {
            y = pt.y + 18;
          }
          const nearBarLabel = barLabelBoxes.some(
            (b) => Math.abs(b.x - x) < 34 && Math.abs(b.y - y) < 16
          );
          if (nearBarLabel) {
            y = pt.y < chartArea.top + 40 ? pt.y + 22 : pt.y - 18;
          }

          ctx.fillStyle = pillBg;
          ctx.fillRect(x - textW / 2 - 3, y - 11, textW + 6, 13);

          ctx.textBaseline = 'bottom';
          ctx.fillStyle = isDark ? '#FCA5A5' : '#DC2626';
          ctx.fillText(label, x, y);
        });
      }

      ctx.restore();
    },
  };
}
