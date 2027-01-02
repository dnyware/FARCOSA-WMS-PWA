import { apiListarBodegas, apiListarPlantillas, apiListarRacks, apiListarUbicaciones } from './api.js';
import { recargarCatalogoArticulos } from './conteo.js';
import { state } from './state.js';

let callbacks = { onAceptar: null, onContextoChange: null };

const ICON_SAVE_SVG = `
  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path>
    <polyline points="17 21 17 13 7 13 7 21"></polyline>
    <polyline points="7 3 7 8 15 8"></polyline>
  </svg>
`;

function toText(val) {
  if (val === null || val === undefined) return '';
  if (typeof val === 'object') {
    return String(val.codigo ?? val.bodega ?? val.Bodega ?? val.nombre ?? val.Nombre ?? '');
  }
  return String(val);
}

function norm(val) {
  return toText(val).trim().toUpperCase();
}

function getPlantillaId(p) {
  return Number(p?.idNo_Referencia ?? p?.IdNo_Referencia ?? p?.id ?? 0);
}

function getPlantillaDivision(p) {
  return norm(p?.division ?? p?.Division ?? '');
}

function getPlantillaDesc(p) {
  return toText(p?.descripcion ?? p?.Descripcion ?? '');
}

function getBodegaCodigo(b) {
  if (typeof b === 'string') return norm(b);
  return norm(b?.bodega ?? b?.Bodega ?? b?.codigo ?? b?.Codigo ?? '');
}

function getBodegaNombre(b, fallback = '') {
  if (typeof b === 'string') return b;
  return toText(b?.nombre ?? b?.Nombre ?? b?.descripcion ?? b?.Descripcion ?? fallback);
}

export function getContextoPlantilla() {
  const idRef = Number(document.getElementById('selPlantilla')?.value || state.contexto?.idNo_Referencia || 0);
  const plantilla = (state.plantillas || []).find((p) => getPlantillaId(p) === idRef) || null;
  const bodega = norm(document.getElementById('selBodega')?.value || state.contexto?.bodega || '');
  const rack = norm(document.getElementById('selRack')?.value || state.contexto?.rack || '');
  const conteo = Number(document.getElementById('selConteo')?.value || state.contexto?.conteo || 1);
  const usuario = norm(state.sesion?.usuario || document.getElementById('txtUsuarioCtx')?.value || 'USUARIO');

  return {
    idNo_Referencia: idRef,
    division: getPlantillaDivision(plantilla) || norm(state.contexto?.division || ''),
    descripcionPlantilla: getPlantillaDesc(plantilla) || toText(state.contexto?.descripcionPlantilla || ''),
    bodega,
    rack,
    conteo,
    usuario,
    requiereSerieTeorica: Boolean(plantilla?.requiereSerieTeorica ?? plantilla?.RequiereSerieTeorica)
  };
}

export function actualizarHeaderConteo() {
  const ctx = getContextoPlantilla();
  const el = document.getElementById('conteoHeader');
  if (!el) return;
  const divTxt = ctx.division ? ` (${ctx.division})` : '';
  el.textContent = `Plantilla ${ctx.idNo_Referencia || '-'}${divTxt} | Conteo ${ctx.conteo || '-'} | ${ctx.bodega || '-'} | ${ctx.rack || '-'}`;
}

function pintarBadgesContexto() {
  const bodega = norm(document.getElementById('selBodega')?.value || '');
  const rack = norm(document.getElementById('selRack')?.value || '');

  const bEl = document.getElementById('badgeBodega');
  const rEl = document.getElementById('badgeRack');
  if (bEl) {
    bEl.textContent = bodega || '-';
    bEl.style.display = bodega ? 'inline-flex' : 'none';
  }
  if (rEl) {
    rEl.textContent = rack || '-';
    rEl.style.display = rack ? 'inline-flex' : 'none';
  }
}

export async function cargarUbicacionesPorRack() {
  const ctx = getContextoPlantilla();
  const selLoc = document.getElementById('txtUbicacion');
  const chipsLoc = document.getElementById('chipsUbicacion');
  if (!selLoc) return;

  let ubicaciones = [];
  if (navigator.onLine && ctx.bodega) {
    try {
      const rows = await apiListarUbicaciones({
        bodega: ctx.bodega,
        rack: ctx.rack || ''
      });
      ubicaciones = Array.isArray(rows)
        ? rows.map((u) => norm(u?.ubicacion ?? u?.LocalizacionNombre ?? u)).filter(Boolean)
        : [];
    } catch {
      ubicaciones = [];
    }
  }

  if (!ubicaciones.length && Array.isArray(state.ubicaciones)) {
    ubicaciones = state.ubicaciones
      .filter((u) => !ctx.bodega || norm(u?.bodega ?? u?.Bodega) === ctx.bodega)
      .filter((u) => !ctx.rack || norm(u?.rack ?? u?.Rack) === ctx.rack)
      .map((u) => norm(u?.ubicacion ?? u?.LocalizacionNombre ?? u))
      .filter(Boolean);
  }

  const unicas = [...new Set(ubicaciones)];
  const valorPrevio = norm(selLoc.value);

  selLoc.innerHTML =
    '<option value="">-- Seleccionar ubicación --</option>' +
    unicas.map((u) => `<option value="${u}">${u}</option>`).join('');

  if (valorPrevio && unicas.includes(valorPrevio)) {
    selLoc.value = valorPrevio;
  }

  if (chipsLoc) {
    chipsLoc.innerHTML = unicas
      .slice(0, 20)
      .map(
        (u) =>
          `<button type="button" class="chip ${selLoc.value === u ? 'active' : ''}" data-loc="${u}">${u}</button>`
      )
      .join('');

    chipsLoc.querySelectorAll('[data-loc]').forEach((btn) => {
      btn.onclick = () => {
        selLoc.value = btn.dataset.loc;
        chipsLoc.querySelectorAll('.chip').forEach((c) => c.classList.toggle('active', c === btn));
      };
    });
  }
}

async function cargarRacksPorBodega() {
  const selBod = document.getElementById('selBodega');
  const selRack = document.getElementById('selRack');
  if (!selBod || !selRack) return;

  const bodega = norm(selBod.value);
  let racks = [];

  if (navigator.onLine && bodega) {
    try {
      const rows = await apiListarRacks(bodega);
      racks = Array.isArray(rows)
        ? rows.map((r) => norm(r?.rack ?? r?.Rack ?? r)).filter(Boolean)
        : [];
    } catch {
      racks = [];
    }
  }

  if (!racks.length && Array.isArray(state.racks)) {
    racks = state.racks
      .filter((r) => !bodega || norm(r?.bodega ?? r?.Bodega) === bodega)
      .map((r) => norm(r?.rack ?? r?.Rack ?? r))
      .filter(Boolean);
  }

  const unicos = [...new Set(racks)];
  const previo = norm(state.contexto?.rack || selRack.value);

  selRack.innerHTML =
    '<option value="">-- Todos / Sin rack --</option>' +
    unicos.map((r) => `<option value="${r}">${r}</option>`).join('');

  if (previo && unicos.includes(previo)) {
    selRack.value = previo;
  }

  pintarBadgesContexto();
  await cargarUbicacionesPorRack();
}

async function cargarBodegasPorPlantilla() {
  const idRef = Number(document.getElementById('selPlantilla')?.value || 0);
  const plantilla = (state.plantillas || []).find((p) => getPlantillaId(p) === idRef) || null;
  const division = getPlantillaDivision(plantilla);

  let bodegas = [];
  if (navigator.onLine) {
    try {
      const rows = await apiListarBodegas(division);
      bodegas = Array.isArray(rows) ? rows : [];
    } catch {
      bodegas = [];
    }
  }

  if (!bodegas.length && Array.isArray(state.bodegas)) {
    bodegas = division
      ? state.bodegas.filter((b) => (!b?.division && !b?.Division) || norm(b?.division ?? b?.Division) === division)
      : state.bodegas;
  }

  const selBod = document.getElementById('selBodega');
  if (!selBod) return;

  const previo = norm(state.contexto?.bodega || selBod.value);
  const opciones = bodegas
    .map((b) => {
      const cod = getBodegaCodigo(b);
      if (!cod) return '';
      const nom = getBodegaNombre(b, cod);
      return `<option value="${cod}">${cod} - ${nom}</option>`;
    })
    .filter(Boolean);

  selBod.innerHTML = opciones.length
    ? opciones.join('')
    : '<option value="">-- Sin bodegas --</option>';

  if (previo && [...selBod.options].some((o) => o.value === previo)) {
    selBod.value = previo;
  }

  await cargarRacksPorBodega();
  await recargarCatalogoArticulos(division, true);
}

export async function cargarPlantillas() {
  const selPlantilla = document.getElementById('selPlantilla');
  const txtUsuario = document.getElementById('txtUsuarioCtx');
  if (txtUsuario) {
    txtUsuario.value = norm(state.sesion?.usuario || 'usuario');
  }

  let plantillas = [];
  if (navigator.onLine) {
    try {
      const rows = await apiListarPlantillas();
      plantillas = Array.isArray(rows) ? rows : [];
      state.plantillas = plantillas;
    } catch {
      plantillas = state.plantillas || [];
    }
  } else {
    plantillas = state.plantillas || [];
  }

  if (!selPlantilla) return;

  const previo = Number(state.contexto?.idNo_Referencia || selPlantilla.value || 0);
  selPlantilla.innerHTML = plantillas
    .map((p) => {
      const id = getPlantillaId(p);
      const desc = getPlantillaDesc(p);
      const div = getPlantillaDivision(p);
      const divTxt = div ? ` (${div})` : '';
      return `<option value="${id}">${id} - ${desc}${divTxt}</option>`;
    })
    .join('');

  if (previo && [...selPlantilla.options].some((o) => Number(o.value) === previo)) {
    selPlantilla.value = String(previo);
  }

  const selConteo = document.getElementById('selConteo');
  if (selConteo && state.contexto?.conteo) {
    selConteo.value = String(state.contexto.conteo);
  }

  await cargarBodegasPorPlantilla();
  actualizarHeaderConteo();
}

async function aceptarContexto() {
  const ctx = getContextoPlantilla();
  if (!ctx.idNo_Referencia || !ctx.bodega) {
    alert('Selecciona una plantilla y una bodega válidas.');
    return;
  }

  const divisionCambio = norm(state.contexto?.division) !== norm(ctx.division);
  state.contexto = {
    ...(state.contexto || {}),
    ...ctx
  };

  if (divisionCambio) {
    await recargarCatalogoArticulos(ctx.division, true);
  }

  actualizarHeaderConteo();
  if (callbacks.onContextoChange) callbacks.onContextoChange(ctx);
  if (callbacks.onAceptar) callbacks.onAceptar(ctx);
}

export function initPlantilla(onAceptar, onContextoChange) {
  callbacks = { onAceptar, onContextoChange };

  const view = document.getElementById('view-plantilla');
  view.innerHTML = `
    <div class="meta">1. Configuración de Plantilla, Bodega (C/F) y Rack</div>

    <label for="selPlantilla">Plantilla activa</label>
    <select id="selPlantilla"></select>

    <label for="selBodega">Bodega (filtrada por división de la plantilla)</label>
    <select id="selBodega"></select>
    <div class="badges"><span id="badgeBodega" class="badge" style="display:none;"></span></div>

    <label for="selRack">Rack (perteneciente a la bodega)</label>
    <select id="selRack"></select>
    <div class="badges"><span id="badgeRack" class="badge" style="display:none;"></span></div>

    <div class="row">
      <div class="col">
        <label for="selConteo">Conteo</label>
        <select id="selConteo">
          <option value="1">1</option>
          <option value="2">2</option>
          <option value="3">3</option>
        </select>
      </div>
      <div class="col">
        <label for="txtUsuarioCtx">Usuario</label>
        <input id="txtUsuarioCtx" readonly />
      </div>
    </div>

    <div class="form-actions-right mt-14">
      <button id="btnAceptarPlantilla" class="btn-icon-action save" type="button" title="Guardar contexto y pasar a Conteo" aria-label="Guardar contexto y pasar a Conteo">
        ${ICON_SAVE_SVG}
      </button>
    </div>
  `;

  document.getElementById('selPlantilla').onchange = async () => {
    await cargarBodegasPorPlantilla();
    actualizarHeaderConteo();
  };
  document.getElementById('selBodega').onchange = async () => {
    await cargarRacksPorBodega();
    actualizarHeaderConteo();
  };
  document.getElementById('selRack').onchange = async () => {
    pintarBadgesContexto();
    await cargarUbicacionesPorRack();
    actualizarHeaderConteo();
  };
  document.getElementById('selConteo').onchange = actualizarHeaderConteo;
  document.getElementById('btnAceptarPlantilla').onclick = aceptarContexto;
}