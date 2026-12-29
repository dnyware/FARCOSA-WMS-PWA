import { apiListarConteos, apiSyncConteos } from './api.js';
import { cargarRegistroEnConteo } from './conteo.js';
import { getContextoPlantilla } from './plantilla.js';
import { guardarCola, state } from './state.js';

const PAGE_SIZE = 30;
const TOP_BTN_THRESHOLD = 15;

let callbacks = { onEditar: null, onEstadoChange: null };
let registrosRemotos = [];
let cargandoRemotos = false;
let errorRemotos = '';
let limiteVisible = PAGE_SIZE;
let ultimaFirmaFiltro = '';

const ICON_SEARCH_SVG = `
  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <circle cx="11" cy="11" r="8"></circle>
    <path d="m21 21-4.3-4.3"></path>
  </svg>
`;

const ICON_CLEAR_SVG = `
  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <path d="M18 6 6 18"></path>
    <path d="m6 6 12 12"></path>
  </svg>
`;

const ICON_EDIT_SVG = `
  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
    <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
  </svg>
`;

const ICON_ANULAR_SVG = `
  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <circle cx="12" cy="12" r="9"></circle>
    <path d="m15 9-6 6"></path>
    <path d="m9 9 6 6"></path>
  </svg>
`;

const ICON_UP_SVG = `
  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <path d="m18 15-6-6-6 6"></path>
  </svg>
`;

function norm(val) {
  return String(val || '').trim().toUpperCase();
}

function normUuid(val) {
  return String(val || '').trim().toLowerCase();
}

function getKeyRegistro(r) {
  const uuid = normUuid(r?.clientUuid ?? r?.ClientUuid);
  if (uuid) return `uuid:${uuid}`;
  if (r?.idNo_general) return `sql:${r.idNo_general}`;
  return `tmp:${norm(r?.articulo)}|${norm(r?.ubicacion)}|${norm(r?.lote)}|${r?.conteo || 0}`;
}

function getUsuarioActivo(ctx) {
  return norm(state.sesion?.usuario || ctx?.usuario || '');
}

function coincideContexto(reg, ctx, usuarioActivo) {
  if (ctx.idNo_Referencia && Number(reg.idNo_Referencia || 0) !== Number(ctx.idNo_Referencia)) {
    return false;
  }
  if (ctx.bodega && norm(reg.bodega) !== norm(ctx.bodega)) {
    return false;
  }
  if (ctx.conteo && Number(reg.conteo || 0) !== Number(ctx.conteo)) {
    return false;
  }
  if (ctx.rack && norm(reg.rack) !== norm(ctx.rack)) {
    return false;
  }
  if (usuarioActivo && norm(reg.usuario) !== usuarioActivo) {
    return false;
  }
  return true;
}

function resolverDescripcion(codigo) {
  const art = (state.articulos || []).find((a) => norm(a.codigo) === norm(codigo));
  return art?.descripcion || '';
}

function getRegistrosCombinados(ctx, usuarioActivo) {
  const mapa = new Map();

  for (const r of registrosRemotos) {
    if (!coincideContexto(r, ctx, usuarioActivo)) continue;
    const key = getKeyRegistro(r);
    mapa.set(key, {
      ...r,
      descripcion: r.descripcion || resolverDescripcion(r.articulo),
      synced: true
    });
  }

  for (const r of state.registros) {
    if (r.synced) continue;
    if (!coincideContexto(r, ctx, usuarioActivo)) continue;
    const key = getKeyRegistro(r);
    const previo = mapa.get(key);
    mapa.set(key, {
      ...(previo || {}),
      ...r,
      idNo_general: r.idNo_general ?? previo?.idNo_general ?? null,
      descripcion: r.descripcion || previo?.descripcion || resolverDescripcion(r.articulo)
    });
  }

  return [...mapa.values()];
}

function coincideBusquedaContextual(r, rawQuery) {
  const q = String(rawQuery || '').trim().toLowerCase();
  if (!q) return true;

  const idStr = r.idNo_general ? String(r.idNo_general) : '';
  const codigo = String(r.articulo || '').toLowerCase();
  const desc = String(r.descripcion || resolverDescripcion(r.articulo) || '').toLowerCase();
  const ubicacion = String(r.ubicacion || '').toLowerCase();

  if (q.startsWith('#')) {
    const num = q.slice(1).trim();
    return num ? idStr === num || idStr.includes(num) : true;
  }
  if (q.startsWith('reg:')) {
    const num = q.slice(4).trim();
    return num ? idStr === num || idStr.includes(num) : true;
  }

  const tokens = q.split(/\s+/).filter(Boolean);
  return tokens.every(
    (t) =>
      ubicacion.startsWith(t) ||
      idStr.includes(t) ||
      codigo.includes(t) ||
      desc.includes(t)
  );
}

function limpiarNotasDuplicadas(nota) {
  const texto = String(nota || '').trim();
  if (!texto) return '';
  const partes = texto
    .split(/(?=\[ALERTA SERIE:)/g)
    .map((p) => p.trim())
    .filter(Boolean);
  return [...new Set(partes)].join(' ');
}

function actualizarBotonReset() {
  const input = document.getElementById('filtroTexto');
  const btn = document.getElementById('btnLimpiarFiltro');
  if (!input || !btn) return;
  btn.style.display = input.value.trim() ? 'inline-flex' : 'none';
}

export function resetFiltroRegistros() {
  const input = document.getElementById('filtroTexto');
  if (input) input.value = '';
  limiteVisible = PAGE_SIZE;
  actualizarBotonReset();
  renderRegistros();
  input?.focus();
}

export async function cargarRegistrosSQL(silencioso = false) {
  if (!navigator.onLine) {
    if (!silencioso) alert('Sin conexión: mostrando solo la cola local de la PWA.');
    renderRegistros();
    return;
  }

  const ctx = getContextoPlantilla();
  const usuarioActivo = getUsuarioActivo(ctx);
  cargandoRemotos = true;
  errorRemotos = '';
  limiteVisible = PAGE_SIZE;
  renderRegistros();

  try {
    const params = {};
    if (ctx.idNo_Referencia) params.idNo_Referencia = ctx.idNo_Referencia;
    if (ctx.bodega) params.bodega = norm(ctx.bodega);
    if (ctx.rack) params.rack = norm(ctx.rack);
    if (ctx.conteo) params.conteo = ctx.conteo;
    if (usuarioActivo) params.usuario = usuarioActivo;

    const rows = await apiListarConteos(params);
    registrosRemotos = Array.isArray(rows) ? rows : [];
  } catch (err) {
    errorRemotos = err?.message || 'No se pudo consultar SQL Server.';
  } finally {
    cargandoRemotos = false;
    renderRegistros();
  }
}

export function renderRegistros() {
  const ctx = getContextoPlantilla();
  const usuarioActivo = getUsuarioActivo(ctx);
  const rawQ = document.getElementById('filtroTexto')?.value || '';
  const firma = [
    ctx.idNo_Referencia || 0,
    norm(ctx.bodega),
    norm(ctx.rack),
    ctx.conteo || 0,
    usuarioActivo,
    rawQ.trim().toLowerCase()
  ].join('|');

  if (firma !== ultimaFirmaFiltro) {
    ultimaFirmaFiltro = firma;
    limiteVisible = PAGE_SIZE;
  }

  const combinados = getRegistrosCombinados(ctx, usuarioActivo);
  const rows = combinados.filter((r) => coincideBusquedaContextual(r, rawQ));
  const ubicacionesUnicas = [...new Set(rows.map((r) => r.ubicacion).filter(Boolean))];
  const visibles = rows.slice(0, limiteVisible);
  const restantes = Math.max(0, rows.length - visibles.length);

  actualizarBotonReset();

  const contextoEl = document.getElementById('contextoRegistros');
  if (contextoEl) {
    contextoEl.innerHTML = `
      <span class="badge">Plantilla: ${ctx.idNo_Referencia || '-'}</span>
      <span class="badge">Bodega: ${ctx.bodega || '-'}</span>
      <span class="badge">Rack: ${ctx.rack || '-'}</span>
      <span class="badge">Conteo: ${ctx.conteo || '-'}</span>
      <span class="badge">Usuario: ${usuarioActivo || '-'}</span>
    `;
  }

  const resumenEl = document.getElementById('resumenRegistros');
  if (resumenEl) {
    const mostrarSubir = rows.length > TOP_BTN_THRESHOLD;
    resumenEl.innerHTML = `
      <div class="resumen-badges">
        <span class="badge">Registros: ${visibles.length}/${rows.length}</span>
        <span class="badge">Ubicaciones: ${ubicacionesUnicas.length}</span>
      </div>
      ${
        mostrarSubir
          ? `<button id="btnSubirRegistros" class="btn-subir" type="button" title="Subir al inicio de la lista" aria-label="Subir al inicio">${ICON_UP_SVG}<span>Subir</span></button>`
          : ''
      }
    `;

    const btnSubir = document.getElementById('btnSubirRegistros');
    if (btnSubir) {
      btnSubir.onclick = () => {
        const listaEl = document.getElementById('listaRegistros');
        if (listaEl) listaEl.scrollTo({ top: 0, behavior: 'smooth' });
        window.scrollTo({ top: 0, behavior: 'smooth' });
      };
    }
  }

  const estadoHtml = cargandoRemotos
    ? '<div class="muted mt-6">Consultando historial en SQL Server...</div>'
    : errorRemotos
      ? `<div class="error-msg">${errorRemotos}</div>`
      : '';

  const listHtml =
    visibles
      .map((r) => {
        const noRegistro = r.idNo_general ? `#${r.idNo_general}` : 'LOCAL';
        const desc = r.descripcion || resolverDescripcion(r.articulo) || 'Sin descripción en catálogo';
        const notaLimpia = limpiarNotasDuplicadas(r.nota);
        const seriesCount = Array.isArray(r.series) ? r.series.length : 0;

        return `
          <div class="reg-row ${r.estado === 'ANULADO' ? 'anulado' : ''}">
            <div class="reg-main">
              <div class="reg-line">
                <span class="reg-no">${noRegistro}</span>
                <strong class="reg-code">${r.articulo}</strong>
                <span class="reg-loc">${r.ubicacion || '-'}</span>
                <span class="reg-qty">Cant: <strong>${r.cantidad}</strong></span>
                <span class="badge ${r.synced ? '' : 'warn'}">${r.synced ? 'SQL' : 'PENDIENTE'}</span>
              </div>
              <div class="reg-desc">${desc}</div>
              <div class="muted">${r.bodega}/${r.rack || '-'} · ${r.usuario || usuarioActivo} · Lote: ${r.lote} · Vence: ${r.vence || '-'} · Series: ${seriesCount} · ${r.estado}</div>
              ${notaLimpia ? `<div class="muted warn-text">${notaLimpia}</div>` : ''}
            </div>
            ${
              r.estado === 'ACTIVO'
                ? `<div class="reg-actions">
                     <button class="btn-icon-action edit" type="button" data-edit="${r.clientUuid}" title="Editar registro" aria-label="Editar registro">${ICON_EDIT_SVG}</button>
                     <button class="btn-icon-action void" type="button" data-del="${r.clientUuid}" title="Anular registro" aria-label="Anular registro">${ICON_ANULAR_SVG}</button>
                   </div>`
                : ''
            }
          </div>
        `;
      })
      .join('') || '<div class="muted">Sin registros para este filtro.</div>';

  const listaEl = document.getElementById('listaRegistros');
  listaEl.innerHTML = estadoHtml + listHtml;

  const paginacionEl = document.getElementById('paginacionRegistros');
  if (paginacionEl) {
    if (restantes > 0) {
      const siguienteBloque = Math.min(PAGE_SIZE, restantes);
      paginacionEl.innerHTML = `
        <button id="btnCargarMasRegistros" class="btn-outline full-btn mt-10" type="button">
          Cargar más (${siguienteBloque} de ${restantes} restantes)
        </button>
      `;
      document.getElementById('btnCargarMasRegistros').onclick = () => {
        limiteVisible += PAGE_SIZE;
        renderRegistros();
      };
    } else {
      paginacionEl.innerHTML = '';
    }
  }

  document.querySelectorAll('[data-edit]').forEach((btn) => {
    btn.onclick = () => {
      const r = combinados.find((x) => x.clientUuid === btn.dataset.edit);
      if (!r) return;
      cargarRegistroEnConteo(r);
      if (callbacks.onEditar) callbacks.onEditar();
    };
  });

  document.querySelectorAll('[data-del]').forEach((btn) => {
    btn.onclick = () => {
      const motivo = prompt('Motivo de anulación (obligatorio):');
      if (!motivo || !motivo.trim()) return;
      const base = combinados.find((x) => x.clientUuid === btn.dataset.del);
      if (!base) return;

      const idxLocal = state.registros.findIndex(
        (x) => normUuid(x.clientUuid) === normUuid(base.clientUuid)
      );
      const actualizado = {
        ...base,
        modo: 'ANULAR',
        estado: 'ANULADO',
        motivoAnulacion: motivo.trim(),
        synced: false
      };

      if (idxLocal >= 0) state.registros[idxLocal] = actualizado;
      else state.registros.unshift(actualizado);

      guardarCola();
      if (callbacks.onEstadoChange) callbacks.onEstadoChange();
      renderRegistros();
    };
  });
}

export async function sincronizarCola() {
  const pendientes = state.registros.filter((r) => !r.synced);
  if (!pendientes.length) {
    alert('No hay registros pendientes.');
    return;
  }

  try {
    const out = await apiSyncConteos(pendientes);
    if (!out.ok) {
      alert('Error parcial al sincronizar: ' + JSON.stringify(out.errores));
      return;
    }

    const keysEnviados = new Set(pendientes.map(getKeyRegistro));
    state.registros = state.registros.filter((r) => !keysEnviados.has(getKeyRegistro(r)));

    guardarCola();
    if (callbacks.onEstadoChange) callbacks.onEstadoChange();
    await cargarRegistrosSQL(true);
    alert(`Sync OK: ${out.insertados} insertados, ${out.actualizados} editados, ${out.anulados} anulados.`);
  } catch {
    alert('Sin conexión al servidor; los registros siguen seguros en la cola PWA.');
  }
}

export function initRegistros(cbs) {
  callbacks = cbs || {};
  document.getElementById('view-registros').innerHTML = `
    <div id="contextoRegistros" class="badges"></div>

    <div class="row mt-8">
      <div class="search-wrap col">
        <input id="filtroTexto" placeholder="Buscar (#reg, A01, código, descripción)" />
        <button id="btnLimpiarFiltro" class="btn-clear" type="button" title="Limpiar búsqueda (Esc)" aria-label="Limpiar búsqueda" style="display:none;">${ICON_CLEAR_SVG}</button>
      </div>
      <button id="btnRefrescarRegistros" class="btn-icon-action search" type="button" title="Buscar y actualizar desde SQL Server" aria-label="Buscar registros">${ICON_SEARCH_SVG}</button>
    </div>

    <div id="resumenRegistros" class="resumen-bar mt-8"></div>
    <div id="listaRegistros" class="registros-scroll mt-10"></div>
    <div id="paginacionRegistros"></div>
  `;

  const input = document.getElementById('filtroTexto');
  input.oninput = renderRegistros;
  input.addEventListener('keydown', (e) => {
    if (e.key === 'Enter') {
      e.preventDefault();
      cargarRegistrosSQL(false);
    } else if (e.key === 'Escape') {
      e.preventDefault();
      resetFiltroRegistros();
    }
  });

  document.getElementById('btnLimpiarFiltro').onclick = resetFiltroRegistros;
  document.getElementById('btnRefrescarRegistros').onclick = () => cargarRegistrosSQL(false);
}
