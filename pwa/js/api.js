import { PWA_CONFIG } from './config.js';
import { state } from './state.js';

async function requestJson(url, options = {}) {
  const headers = {
    'Content-Type': 'application/json',
    ...(options.headers || {})
  };
  if (state.sesion?.token) {
    headers.Authorization = `Bearer ${state.sesion.token}`;
  }

  const resp = await fetch(url, {
    ...options,
    headers
  });

  if (!resp.ok) {
    const txt = await resp.text().catch(() => '');
    throw new Error(txt || `HTTP ${resp.status}`);
  }
  return resp.json();
}

function buildCatalogUrl(tipo, extraParams = {}) {
  const params = new URLSearchParams({ tipo });
  Object.entries(extraParams || {}).forEach(([k, v]) => {
    if (v !== undefined && v !== null && String(v).trim() !== '') {
      params.set(k, String(v));
    }
  });
  return `${PWA_CONFIG.apiCatalogos}?${params.toString()}`;
}

export async function apiAuth(usuario, pin) {
  return requestJson(PWA_CONFIG.apiAuth, {
    method: 'POST',
    body: JSON.stringify({ usuario, pin })
  });
}

export const apiLogin = apiAuth;

export async function apiListarPlantillas() {
  const out = await requestJson(buildCatalogUrl('plantillas'));
  return Array.isArray(out) ? out : (out.data || []);
}

export async function apiListarBodegas(division = '') {
  const out = await requestJson(buildCatalogUrl('bodegas', { division }));
  return Array.isArray(out) ? out : (out.data || []);
}

export async function apiListarRacks(bodega = '') {
  const out = await requestJson(buildCatalogUrl('racks', { bodega }));
  return Array.isArray(out) ? out : (out.data || []);
}

export async function apiListarUbicaciones(params = {}) {
  const racks = await apiListarRacks(params.bodega || '');
  const rackFiltro = String(params.rack || '').trim().toUpperCase();
  return racks
    .filter((r) => !rackFiltro || String(r.Rack || r.rack || '').trim().toUpperCase() === rackFiltro)
    .map((r) => ({
      bodega: params.bodega || '',
      rack: r.Rack || r.rack || '',
      ubicacion: r.LocalizacionNombre || r.ubicacion || r.Rack || ''
    }));
}

export async function apiListarArticulos(division = '') {
  const out = await requestJson(buildCatalogUrl('articulos', { division }));
  return Array.isArray(out) ? out : (out.data || []);
}

export async function apiListarLotes(params = {}) {
  const out = await requestJson(buildCatalogUrl('lotes', params));
  return Array.isArray(out) ? out : (out.data || []);
}

export async function apiListarConteos(params = {}) {
  const q = new URLSearchParams();
  Object.entries(params || {}).forEach(([k, v]) => {
    if (v !== undefined && v !== null && String(v).trim() !== '') {
      q.set(k, String(v));
    }
  });
  const sep = PWA_CONFIG.apiConteosListar.includes('?') ? '&' : '?';
  const url = q.toString() ? `${PWA_CONFIG.apiConteosListar}${sep}${q.toString()}` : PWA_CONFIG.apiConteosListar;
  const out = await requestJson(url);
  return Array.isArray(out) ? out : (out.data || []);
}

export async function apiSyncConteos(registros = []) {
  return requestJson(PWA_CONFIG.apiSync, {
    method: 'POST',
    body: JSON.stringify({ registros })
  });
}