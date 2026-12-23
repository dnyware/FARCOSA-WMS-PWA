import { PWA_CONFIG } from './config.js';

export const state = {
  sesion: JSON.parse(localStorage.getItem(PWA_CONFIG.storageSesion) || 'null'),
  plantillas: [],
  bodegas: [],
  racksRows: [],
  articulos: [],
  lotesActuales: [],
  articuloSel: null,
  series: [],
  criterio: 'todo',
  editandoUuid: null,
  registros: JSON.parse(localStorage.getItem(PWA_CONFIG.storageCola) || '[]')
};

export function guardarCola() {
  localStorage.setItem(PWA_CONFIG.storageCola, JSON.stringify(state.registros));
}

export function guardarSesion(sesion) {
  state.sesion = sesion;
  if (sesion) {
    localStorage.setItem(PWA_CONFIG.storageSesion, JSON.stringify(sesion));
  } else {
    localStorage.removeItem(PWA_CONFIG.storageSesion);
  }
}