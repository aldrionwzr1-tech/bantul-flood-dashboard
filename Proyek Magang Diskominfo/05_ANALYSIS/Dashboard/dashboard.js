const paths = {
  annual: "tables/dashboard_annual_rainfall.csv",
  monthly: "tables/dashboard_monthly_rainfall.csv",
  stations: "tables/dashboard_station_summary.csv",
  risk: "tables/dashboard_risk_kapanewon.csv",
  riskClass: "tables/dashboard_risk_class.csv",
  settlement: "tables/dashboard_settlement.csv",
  settlementQuality: "tables/dashboard_settlement_completeness.csv",
  insights: "../Insight_Analytics/dashboard_insight_matrix.csv",
  kalurahan: "../Geospatial/settlement_kalurahan_2023_tabular.csv",
  kapanewon: "../Geospatial/settlement_kapanewon_2023_tabular.csv",
  stationGeo: "../Geospatial/rainfall_stations.geojson",
  kalurahanGeo: "../Geospatial/settlement_kalurahan_2023_PARTIAL.geojson",
  kapanewonGeo: "../Geospatial/settlement_kapanewon_2023_PARTIAL.geojson",
};

const monthNames = [
  "Januari",
  "Februari",
  "Maret",
  "April",
  "Mei",
  "Juni",
  "Juli",
  "Agustus",
  "September",
  "Oktober",
  "November",
  "Desember",
];
const chartInstances = new Map();
const numberFormat = new Intl.NumberFormat("id-ID", {
  maximumFractionDigits: 2,
});
const percentFormat = new Intl.NumberFormat("id-ID", {
  maximumFractionDigits: 2,
});
let dashboardData = {};
let geoData = {};
let leafletMap;
let activeGeoLayer;

function parseCSV(text) {
  const rows = [];
  let row = [];
  let field = "";
  let quoted = false;
  const source = text.replace(/^\uFEFF/, "");
  for (let index = 0; index < source.length; index += 1) {
    const character = source[index];
    if (character === '"') {
      if (quoted && source[index + 1] === '"') {
        field += '"';
        index += 1;
      } else {
        quoted = !quoted;
      }
    } else if (character === "," && !quoted) {
      row.push(field);
      field = "";
    } else if ((character === "\n" || character === "\r") && !quoted) {
      if (character === "\r" && source[index + 1] === "\n") index += 1;
      row.push(field);
      if (row.some((value) => value !== "")) rows.push(row);
      row = [];
      field = "";
    } else {
      field += character;
    }
  }
  if (field !== "" || row.length) {
    row.push(field);
    rows.push(row);
  }
  const headers = rows.shift() || [];
  return rows.map((values) =>
    Object.fromEntries(
      headers.map((header, index) => [header, values[index] ?? ""]),
    ),
  );
}

async function loadCSV(path) {
  const response = await fetch(path);
  if (!response.ok) throw new Error(`Tidak dapat membaca ${path}`);
  return parseCSV(await response.text());
}

async function loadJSON(path) {
  const response = await fetch(path);
  if (!response.ok) throw new Error(`Tidak dapat membaca ${path}`);
  return response.json();
}

function value(row, key) {
  const parsed = Number(row?.[key]);
  return row?.[key] === "" || !Number.isFinite(parsed) ? null : parsed;
}

function formatNumber(input, digits = 2) {
  if (input === null || input === undefined || !Number.isFinite(Number(input)))
    return "Tidak tersedia";
  return new Intl.NumberFormat("id-ID", {
    maximumFractionDigits: digits,
  }).format(Number(input));
}

function safeText(input) {
  return String(input ?? "").replace(
    /[&<>"']/g,
    (character) =>
      ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[
        character
      ],
  );
}

function openView(viewName) {
  document.querySelectorAll(".view").forEach((section) => {
    const active = section.id === `view-${viewName}`;
    section.hidden = !active;
    section.classList.toggle("is-visible", active);
  });
  document.querySelectorAll(".nav-link").forEach((button) => {
    const active = button.dataset.view === viewName;
    button.classList.toggle("is-active", active);
    if (active) button.setAttribute("aria-current", "page");
    else button.removeAttribute("aria-current");
  });
  const activeButton = document.querySelector(
    `.nav-link[data-view="${viewName}"]`,
  );
  document.getElementById("current-section").textContent =
    activeButton?.textContent.replace(/^\d+/, "").trim() || "Ikhtisar";
  if (viewName === "geospatial" && leafletMap)
    window.setTimeout(() => leafletMap.invalidateSize(), 80);
}

document
  .querySelectorAll(".nav-link")
  .forEach((button) =>
    button.addEventListener("click", () => openView(button.dataset.view)),
  );
document
  .querySelectorAll("[data-open-view]")
  .forEach((button) =>
    button.addEventListener("click", () => openView(button.dataset.openView)),
  );
document.querySelectorAll("a[href^='#']").forEach((link) => {
  if (!link.dataset.openView && link.getAttribute("href") !== "#overview") {
    link.addEventListener("click", (event) => {
      const viewName = link.getAttribute("href").slice(1);
      if (document.getElementById(`view-${viewName}`)) {
        event.preventDefault();
        openView(viewName);
      }
    });
  }
});

function makeChart(id, configuration) {
  if (!window.Chart) return;
  chartInstances.get(id)?.destroy();
  const canvas = document.getElementById(id);
  if (!canvas) return;
  const chart = new Chart(canvas, configuration);
  chartInstances.set(id, chart);
}

const chartDefaults = {
  responsive: true,
  maintainAspectRatio: false,
  animation: { duration: 500 },
  plugins: {
    legend: {
      labels: {
        color: "#66766f",
        usePointStyle: true,
        pointStyle: "circle",
        boxWidth: 8,
        padding: 18,
        font: { family: "DM Sans", size: 11 },
      },
    },
    tooltip: {
      backgroundColor: "#19372f",
      titleFont: { family: "DM Sans" },
      bodyFont: { family: "DM Sans" },
      padding: 10,
      cornerRadius: 4,
    },
  },
  scales: {
    x: {
      grid: { color: "#edf0ec" },
      border: { display: false },
      ticks: { color: "#77847e", font: { family: "DM Sans", size: 10 } },
    },
    y: {
      grid: { color: "#edf0ec" },
      border: { display: false },
      ticks: { color: "#77847e", font: { family: "DM Sans", size: 10 } },
      beginAtZero: true,
    },
  },
};

function lineConfig(labels, datasets, extra = {}) {
  return {
    type: "line",
    data: {
      labels,
      datasets: datasets.map((dataset, index) => ({
        ...dataset,
        borderColor: index === 0 ? "#28745b" : "#d79547",
        backgroundColor:
          index === 0 ? "rgba(40,116,91,.11)" : "rgba(215,149,71,.09)",
        borderWidth: 2,
        pointRadius: 3,
        pointHoverRadius: 5,
        pointBackgroundColor: index === 0 ? "#28745b" : "#d79547",
        tension: 0.28,
        fill: index === 0,
      })),
    },
    options: {
      ...chartDefaults,
      ...extra,
      plugins: { ...chartDefaults.plugins, ...extra.plugins },
      scales: { ...chartDefaults.scales, ...extra.scales },
    },
  };
}

function barConfig(labels, label, data, horizontal = false, color = "#43856c") {
  const base = JSON.parse(JSON.stringify(chartDefaults));
  if (horizontal) {
    base.indexAxis = "y";
    base.scales.x = { ...base.scales.x, beginAtZero: true };
    base.scales.y = {
      ...base.scales.y,
      grid: { display: false },
      ticks: { ...base.scales.y.ticks, autoSkip: false },
    };
  }
  return {
    type: "bar",
    data: {
      labels,
      datasets: [
        {
          label,
          data,
          backgroundColor: labels.map((_, index) =>
            index === 0 ? "#28745b" : color,
          ),
          borderRadius: 3,
          maxBarThickness: horizontal ? 15 : 24,
        },
      ],
    },
    options: {
      ...base,
      plugins: { ...base.plugins, legend: { display: false } },
    },
  };
}

function renderAnnualCharts(rows, selectedYear = "all") {
  const visibleRows =
    selectedYear === "all"
      ? rows
      : rows.filter((row) => String(row.tahun) === selectedYear);
  const labels = visibleRows.map((row) => row.tahun);
  const mean = visibleRows.map((row) => value(row, "mean_mm"));
  const median = visibleRows.map((row) => value(row, "median_mm"));
  makeChart(
    "overview-rain-chart",
    lineConfig(
      labels,
      [
        { label: "Rata-rata", data: mean },
        { label: "Median", data: median },
      ],
      { plugins: { legend: { display: false } } },
    ),
  );
  makeChart(
    "annual-chart",
    lineConfig(labels, [
      { label: "Rata-rata", data: mean },
      { label: "Median", data: median },
    ]),
  );
}

function renderInsight(row, compact = false) {
  return `<article class="insight-item${compact ? " insight-compact" : ""}"><span class="insight-domain">${safeText(row.domain)}</span><h3>${safeText(row.fakta)}</h3><p>${safeText(row.interpretasi)}</p>${compact ? "" : `<div class="insight-detail"><span>IMPLIKASI</span><p>${safeText(row.implikasi)}</p><span>BATASAN</span><p>${safeText(row.keterbatasan)}</p></div>`}</article>`;
}

function renderLayerStatus() {
  const rows = [
    ["Stasiun hujan", "9/9", "status-pass", "Valid"],
    ["Settlement Kalurahan", "70/75", "status-partial", "PARTIAL"],
    ["Settlement Kapanewon", "7/17", "status-partial", "PARTIAL"],
    ["Risiko banjir", "249", "status-review", "CRS belum terkonfirmasi"],
  ];
  document.getElementById("overview-layer-status").innerHTML = rows
    .map(
      ([name, count, status, label]) =>
        `<div class="layer-status-row"><span>${name}</span><strong>${count}</strong><span class="status-text ${status}">${label}</span></div>`,
    )
    .join("");
}

function renderRisk(rows, classes) {
  const riskRows = [...rows].sort(
    (a, b) =>
      (value(b, "risk_score_eda") ?? -Infinity) -
      (value(a, "risk_score_eda") ?? -Infinity),
  );
  makeChart(
    "risk-class-chart",
    barConfig(
      classes.map((row) => `TRISK ${row.trisk}`),
      "Jumlah record",
      classes.map((row) => value(row, "jumlah_record_eda")),
      false,
      "#d5a36b",
    ),
  );
  makeChart(
    "risk-area-chart",
    barConfig(
      riskRows.map((row) => row.kapanewon),
      "Skor ringkasan",
      riskRows.map((row) => value(row, "risk_score_eda")),
      true,
    ),
  );
  document.getElementById("risk-table-body").innerHTML = riskRows
    .map(
      (row) =>
        `<tr><td>${safeText(row.kapanewon)}</td><td>${formatNumber(value(row, "risk_record_count"), 0)}</td><td>${formatNumber(value(row, "skor_trisk_mean"))}</td><td>${formatNumber(value(row, "skor_trisk_median"))}</td><td>${formatNumber(value(row, "skor_trisk_min"), 0)}—${formatNumber(value(row, "skor_trisk_max"), 0)}</td><td><span class="table-status">${safeText(row.status_grain_eda)}</span></td></tr>`,
    )
    .join("");
}

function renderSettlement(rows, quality) {
  makeChart(
    "settlement-trend-chart",
    lineConfig(
      rows.map((row) => row.tahun),
      [
        {
          label: "Nilai total",
          data: rows.map((row) => value(row, "total_nilai")),
        },
      ],
      { plugins: { legend: { display: false } } },
    ),
  );
  makeChart(
    "settlement-completeness-chart",
    barConfig(
      quality.map((row) => row.tahun),
      "Nilai valid (%)",
      quality.map((row) => value(row, "valid_pct")),
      false,
      "#d5a36b",
    ),
  );
}

function renderSettlementTable(bodyId, rows) {
  document.getElementById(bodyId).innerHTML = rows
    .map((row) => {
      const valid = String(row.geometry_status).toUpperCase() === "VALID";
      const statusClass = valid ? "status-pass" : "status-review";
      const statusLabel = valid ? "VALID" : "SOURCE LIMITATION";
      return `<tr><td>${safeText(row.wilayah)}</td><td>${safeText(row.tahun || "2023")}</td><td>${formatNumber(value(row, "luas_permukiman"))}</td><td><span class="status-text ${statusClass}">${statusLabel}</span></td></tr>`;
    })
    .join("");
}

function renderMap(layerName) {
  if (!window.L || !leafletMap) return;
  const config = {
    stations: {
      data: geoData.stations,
      title: "Sebaran stasiun hujan",
      subtitle: "9 dari 9 geometri valid · EPSG:4326",
      source: "rainfall_stations.geojson",
      kind: "point",
      color: "#28745b",
      label: "Stasiun hujan",
    },
    kalurahan: {
      data: geoData.kalurahan,
      title: "Permukiman Kalurahan",
      subtitle: "PARTIAL · 70 dari 75 geometri valid · EPSG:4326",
      source: "settlement_kalurahan_2023_PARTIAL.geojson",
      kind: "area",
      color: "#d79547",
      label: "Geometri settlement valid",
    },
    kapanewon: {
      data: geoData.kapanewon,
      title: "Permukiman Kapanewon",
      subtitle: "PARTIAL · 7 dari 17 geometri valid · EPSG:4326",
      source: "settlement_kapanewon_2023_PARTIAL.geojson",
      kind: "area",
      color: "#547a92",
      label: "Geometri settlement valid",
    },
  }[layerName];
  if (!config?.data) return;
  if (activeGeoLayer) activeGeoLayer.remove();
  document.getElementById("map-title").textContent = config.title;
  document.getElementById("map-subtitle").textContent = config.subtitle;
  document.getElementById("map-source").textContent =
    `Sumber geometri: Geospatial Tahap 6 · ${config.source}`;
  document.getElementById("map-legend").innerHTML =
    `<span class="${config.kind === "point" ? "legend-dot" : "legend-area"}" style="--layer-color:${config.color}"></span><span>${config.label}</span>${config.kind === "area" ? '<span class="partial-badge">PARTIAL</span>' : ""}`;
  activeGeoLayer = L.geoJSON(config.data, {
    pointToLayer: (_, latlng) =>
      L.circleMarker(latlng, {
        radius: 7,
        fillColor: config.color,
        color: "#fff",
        weight: 2,
        opacity: 1,
        fillOpacity: 0.95,
      }),
    style: () => ({
      color: config.color,
      weight: 1.25,
      opacity: 0.9,
      fillColor: config.color,
      fillOpacity: 0.15,
    }),
    onEachFeature: (feature, featureLayer) => {
      const properties = feature.properties || {};
      const name =
        properties.namobj || properties.wilayah || "Fitur geospasial";
      const attributes =
        config.kind === "area" && properties.luas_permukiman !== undefined
          ? `<br>Nilai sumber: ${safeText(properties.luas_permukiman)}`
          : "";
      featureLayer.bindPopup(
        `<strong>${safeText(name)}</strong>${attributes}<br><small>${safeText(properties.geometry_status || "Geometri valid pada ekspor parsial")}</small>`,
      );
    },
  }).addTo(leafletMap);
  const bounds = activeGeoLayer.getBounds();
  if (bounds.isValid())
    leafletMap.fitBounds(bounds.pad(0.08), {
      maxZoom: config.kind === "point" ? 11 : 10,
    });
}

function setupMap() {
  if (!window.L) return;
  leafletMap = L.map("district-map", {
    scrollWheelZoom: false,
    zoomControl: true,
  }).setView([-7.91, 110.36], 10);
  L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
    maxZoom: 18,
    attribution: "&copy; OpenStreetMap contributors",
  }).addTo(leafletMap);
  document
    .getElementById("map-layer-select")
    .addEventListener("change", (event) => renderMap(event.target.value));
  renderMap("stations");
}

function attachYearFilter(rows) {
  const select = document.getElementById("rain-year-filter");
  rows.forEach((row) => {
    const option = document.createElement("option");
    option.value = row.tahun;
    option.textContent = row.tahun;
    select.append(option);
  });
  select.addEventListener("change", () =>
    renderAnnualCharts(rows, select.value),
  );
}

function attachKalurahanSearch(rows) {
  const input = document.getElementById("kalurahan-search");
  const update = () => {
    const query = input.value.trim().toLocaleLowerCase("id-ID");
    renderSettlementTable(
      "kalurahan-table-body",
      rows.filter((row) =>
        String(row.wilayah).toLocaleLowerCase("id-ID").includes(query),
      ),
    );
  };
  input.addEventListener("input", update);
  update();
}

async function loadDashboard() {
  const csvEntries = Object.entries(paths).filter(
    ([key]) => !key.endsWith("Geo"),
  );
  const [csvValues, geoValues] = await Promise.all([
    Promise.all(
      csvEntries.map(async ([key, path]) => [key, await loadCSV(path)]),
    ),
    Promise.all(
      [
        ["stations", paths.stationGeo],
        ["kalurahan", paths.kalurahanGeo],
        ["kapanewon", paths.kapanewonGeo],
      ].map(async ([key, path]) => [key, await loadJSON(path)]),
    ),
  ]);
  dashboardData = Object.fromEntries(csvValues);
  geoData = Object.fromEntries(geoValues);

  const annual = dashboardData.annual;
  renderAnnualCharts(annual);
  attachYearFilter(annual);
  makeChart(
    "monthly-chart",
    lineConfig(
      dashboardData.monthly.map(
        (row) => monthNames[Math.max(0, Number(row.bulan) - 1)],
      ),
      [
        {
          label: "Rata-rata",
          data: dashboardData.monthly.map((row) => value(row, "mean_mm")),
        },
      ],
      { plugins: { legend: { display: false } } },
    ),
  );
  const stationRows = [...dashboardData.stations].sort(
    (a, b) => (value(a, "mean_mm") ?? 0) - (value(b, "mean_mm") ?? 0),
  );
  makeChart(
    "station-chart",
    barConfig(
      stationRows.map((row) => row.nama_stasiun.replace(/^Stasiun /, "")),
      "Rata-rata (mm)",
      stationRows.map((row) => value(row, "mean_mm")),
      true,
    ),
  );
  makeChart(
    "rain-completeness-chart",
    barConfig(
      dashboardData.monthly.map(
        (row) => monthNames[Math.max(0, Number(row.bulan) - 1)],
      ),
      "Jumlah record",
      dashboardData.monthly.map((row) => value(row, "jumlah_record")),
      false,
      "#d5a36b",
    ),
  );
  renderRisk(dashboardData.risk, dashboardData.riskClass);
  renderSettlement(dashboardData.settlement, dashboardData.settlementQuality);

  document.getElementById("overview-insights").innerHTML =
    dashboardData.insights
      .slice(0, 3)
      .map((row) => renderInsight(row, true))
      .join("");
  document.getElementById("quality-insights").innerHTML = dashboardData.insights
    .map((row) => renderInsight(row))
    .join("");
  renderLayerStatus();
  attachKalurahanSearch(dashboardData.kalurahan);
  renderSettlementTable("kapanewon-table-body", dashboardData.kapanewon);
  setupMap();
}

loadDashboard().catch((error) => {
  console.error("Dashboard data load failed:", error);
  document.getElementById("load-error").hidden = false;
});
