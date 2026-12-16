/**
 * Katalog metadata sumber data untuk diagram dan layer peta.
 * Nilai harus mencerminkan sumber aktual; jangan menambah URL/endpoint karangan.
 */

export const SOURCE_SYSTEMS = {
  SATU_DATA: 'Satu Data Bantul (API resmi)',
  WFS: 'Geoportal Bantul (GeoServer WFS)',
  IDW: 'Analisis IDW Power-2',
  OSM: 'OpenStreetMap',
  POSTGRES: 'PostgreSQL Bantul'
};

export const MAP_LAYER_SOURCES = {
  rainfall: { system: SOURCE_SYSTEMS.IDW, dataset: 'Interpolasi spasial curah hujan' },
  risk: { system: SOURCE_SYSTEMS.WFS, dataset: 'geonode:trisk_banjir' },
  settlement: { system: SOURCE_SYSTEMS.WFS, dataset: 'Permukiman rawan per Kalurahan' },
  stations: { system: SOURCE_SYSTEMS.WFS, dataset: 'geonode:poshujan_pt_5k' }
};

/**
 * Format ringkas: "Sumber: sistem · dataset · periode".
 */
export function formatSourceMeta({ system = '', dataset = '', period = '' } = {}) {
  const parts = [system, dataset, period].filter(
    (part) => part !== null && part !== undefined && String(part).trim() !== ''
  );

  return parts.length > 0 ? `Sumber: ${parts.join(' · ')}` : '';
}
