/**
 * Ringkasan status sinkronisasi per layer peta dari metadata sumber PostgreSQL.
 * Setiap layer dinilai dari sumbernya sendiri, bukan dari keberhasilan satu sumber.
 */

export const LAYER_SOURCE_NAMES = {
  hujan_kalurahan: ['Satu Data Bantul - Curah Hujan', 'WFS Geoportal - Stasiun Hujan Spasial'],
  risk: ['WFS Geoportal - Risiko Banjir'],
  settlement: ['WFS Geoportal - Permukiman Rawan'],
  stations: ['WFS Geoportal - Stasiun Hujan Spasial']
};

export function summarizeLayerSources(dataSources = [], layerKey = '') {
  const names = LAYER_SOURCE_NAMES[layerKey] ?? [];
  const entries = (dataSources ?? []).filter((source) =>
    names.some((name) => String(source?.source_name ?? '').includes(name))
  );

  const statuses = [...new Set(
    entries
      .map((source) => String(source?.status ?? '').toUpperCase())
      .filter(Boolean)
  )];
  const syncTimes = entries
    .flatMap((source) => [source?.last_success, source?.last_attempt])
    .filter(Boolean)
    .map(String)
    .sort();

  return {
    sourceNames: entries.map((source) => String(source.source_name)),
    statuses,
    status: statuses.join(' · '),
    lastSync: syncTimes.length > 0 ? syncTimes[syncTimes.length - 1] : null,
    hasSource: entries.length > 0
  };
}
