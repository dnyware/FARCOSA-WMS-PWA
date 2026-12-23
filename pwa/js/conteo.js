import { apiListarArticulos } from './api.js';
import { actualizarHeaderConteo, cargarUbicacionesPorRack, getContextoPlantilla } from './plantilla.js';
import { guardarCola, state } from './state.js';

let onColaChange = null;
let editClientUuid = null;
let editIdNoGeneral = null;
let seriesActuales = [];
let articuloSeleccionado = null;
let cargandoArticulos = false;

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

const ICON_NEW_SVG = `
  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
    <polyline points="14 2 14 8 20 8"></polyline>
    <line x1="12" y1="11" x2="12" y2="17"></line>
    <line x1="9" y1="14" x2="15" y2="14"></line>
  </svg>
`;

const ICON_SAVE_SVG = `
  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path>
    <polyline points="17 21 17 13 7 13 7 21"></polyline>
    <polyline points="7 3 7 8 15 8"></polyline>
  </svg>
`;

function norm(val) {
  return String(val || '').trim().toUpperCase();
}

function normSearch(val) {
  return String(val || '')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
    .trim();
}

function normalizarArticulo(raw) {
  if (!raw || typeof raw !== 'object') return null;
  const codigo = String(
    raw.codigo ?? raw.Codigo ?? raw.articulo ?? raw.Articulo ?? ''
  ).trim();
  if (!codigo) return null;

  return {
    codigo,
    descripcion: String(
      raw.descripcion ?? raw.Descripcion ?? raw.detalle ?? raw.Detalle ?? raw.nombre ?? ''
    ).trim(),
    division: String(raw.division ?? raw.Division ?? '').trim(),
    proveedor: String(raw.proveedor ?? raw.Proveedor ?? raw.marca ?? '').trim()
  };
}

function obtenerCatalogoArticulos() {
  const fuente = Array.isArray(state.articulos)
    ? state.articulos
    : Array.isArray(state.articulos?.data)
      ? state.articulos.data
      : [];

  return fuente.map(normalizarArticulo).filter(Boolean);
}

async function asegurarArticulosCargados() {
  const actuales = obtenerCatalogoArticulos();
  if (actuales.length > 0 || cargandoArticulos || !navigator.onLine) {
    return actuales;
  }

  cargandoArticulos = true;
  try {
    const ctx = getContextoPlantilla();
    let rows = await apiListarArticulos(ctx.division || '');
    if ((!Array.isArray(rows) || rows.length === 0) && ctx.division) {
      rows = await apiListarArticulos('');
    }
    if (Array.isArray(rows) && rows.length > 0) {
      state.articulos = rows;
    }
  } catch {
    // Si falla el fetch, se mantiene lo que haya en state
  } finally {
    cargandoArticulos = false;
  }

  return obtenerCatalogoArticulos();
}

function getUsuarioActivo() {
  const ctx = getContextoPlantilla();
  return norm(state.sesion?.usuario || ctx?.usuario || 'DHERNANDEZ');
}

function setBannerEdicion(activo, texto = '') {
  const el = document.getElementById('bannerEdicion');
  if (!el) return;
  if (!activo) {
    el.style.display = 'none';
    el.innerHTML = '';
    return;
  }
  el.style.display = 'flex';
  el.innerHTML = `
    <span>${texto}</span>
    <button id="btnCancelarEdicion" class="btn-outline btn-sm" type="button" title="Cancelar edición">Cancelar</button>
  `;
  document.getElementById('btnCancelarEdicion').onclick = () => limpiarFormulario(true);
}

function renderSeries() {
  const box = document.getElementById('listaSeries');
  const cnt = document.getElementById('contadorSeries');
  if (!box || !cnt) return;
  cnt.textContent = String(seriesActuales.length);
  box.innerHTML = seriesActuales
    .map(
      (s, i) => `
        <span class="serie-item">
          ${s}
          <button class="serie-del" type="button" data-del-serie="${i}" title="Quitar serie" aria-label="Quitar serie">×</button>
        </span>
      `
    )
    .join('');

  box.querySelectorAll('[data-del-serie]').forEach((btn) => {
    btn.onclick = () => {
      seriesActuales.splice(Number(btn.dataset.delSerie), 1);
      renderSeries();
    };
  });
}

function actualizarInfoArticulo() {
  const info = document.getElementById('infoArticuloSeleccionado');
  if (!info) return;
  if (!articuloSeleccionado) {
    info.textContent = 'Sin artículo seleccionado';
    return;
  }
  const partes = [
    articuloSeleccionado.codigo,
    articuloSeleccionado.descripcion,
    articuloSeleccionado.division,
    articuloSeleccionado.proveedor
  ].filter(Boolean);
  info.textContent = partes.join(' · ');
}

function actualizarBotonResetModal() {
  const input = document.getElementById('txtBuscarModal');
  const btn = document.getElementById('btnLimpiarModal');
  if (!input || !btn) return;
  btn.style.display = input.value.trim() ? 'inline-flex' : 'none';
}

function filtrarArticulos(rawQuery) {
  const q = normSearch(rawQuery);
  const catalog = obtenerCatalogoArticulos();
  if (!q) return catalog.slice(0, 60);

  const tokens = q.split(/\s+/).filter(Boolean);
  return catalog
    .filter((a) => {
      const codigo = normSearch(a.codigo);
      const desc = normSearch(a.descripcion);
      const prov = normSearch(a.proveedor);
      const div = normSearch(a.division);
      return tokens.every(
        (t) =>
          codigo.startsWith(t) ||
          codigo.includes(t) ||
          desc.includes(t) ||
          prov.includes(t) ||
          div.includes(t)
      );
    })
    .slice(0, 60);
}

function renderResultadosModal() {
  const q = document.getElementById('txtBuscarModal')?.value || '';
  const items = filtrarArticulos(q);
  const cont = document.getElementById('resultadosArticulo');
  if (!cont) return;

  actualizarBotonResetModal();

  if (!items.length) {
    const totalCatalogo = obtenerCatalogoArticulos().length;
    const msg =
      totalCatalogo === 0
        ? 'El catálogo de artículos está vacío o no se ha sincronizado.'
        : 'No se encontraron artículos para ese criterio.';
    cont.innerHTML = `<div class="muted mt-8">${msg}</div>`;
    return;
  }

  cont.innerHTML = items
    .map(
      (a, idx) => `
        <div class="result-item" data-idx-art="${idx}">
          <div><strong>${a.codigo}</strong> — ${a.descripcion || ''}</div>
          <div class="muted">${[a.division, a.proveedor].filter(Boolean).join(' · ') || 'Catálogo'}</div>
        </div>
      `
    )
    .join('');

  cont.querySelectorAll('[data-idx-art]').forEach((el) => {
    el.onclick = () => {
      const art = items[Number(el.dataset.idxArt)];
      if (!art) return;
      articuloSeleccionado = art;
      document.getElementById('txtArticulo').value = art.codigo;
      actualizarInfoArticulo();
      cerrarModalArticulo();
    };
  });
}

export async function abrirModalArticulo(textoInicial = '') {
  const modal = document.getElementById('modalArticulo');
  const input = document.getElementById('txtBuscarModal');
  const cont = document.getElementById('resultadosArticulo');
  if (!modal || !input) return;

  input.value = textoInicial || document.getElementById('txtArticulo')?.value || '';
  modal.classList.add('open');
  input.focus();

  if (obtenerCatalogoArticulos().length === 0 && cont) {
    cont.innerHTML = '<div class="muted mt-8">Cargando catálogo de artículos...</div>';
    await asegurarArticulosCargados();
  }

  renderResultadosModal();
}

export function cerrarModalArticulo() {
  const modal = document.getElementById('modalArticulo');
  if (modal) modal.classList.remove('open');
}

export function limpiarFormulario(mantenerUbicacion = true) {
  editClientUuid = null;
  editIdNoGeneral = null;
  articuloSeleccionado = null;
  seriesActuales = [];
  setBannerEdicion(false);

  document.getElementById('txtArticulo').value = '';
  actualizarInfoArticulo();
  document.getElementById('selLote').value = '';
  document.getElementById('txtVence').value = '';
  document.getElementById('txtCantidad').value = '0';
  document.getElementById('txtNota').value = '';
  document.getElementById('txtSerie').value = '';

  if (!mantenerUbicacion) {
    cargarUbicacionesPorRack();
  }
  renderSeries();
}

export function cargarRegistroEnConteo(reg) {
  if (!reg) return;
  editClientUuid = reg.clientUuid || null;
  editIdNoGeneral = reg.idNo_general ?? null;

  articuloSeleccionado = {
    codigo: reg.articulo,
    descripcion: reg.descripcion || '',
    division: getContextoPlantilla().division || '',
    proveedor: ''
  };

  document.getElementById('txtArticulo').value = reg.articulo || '';
  actualizarInfoArticulo();

  if (reg.ubicacion) {
    const selLoc = document.getElementById('txtUbicacion');
    if (selLoc && ![...selLoc.options].some((o) => o.value === reg.ubicacion)) {
      const opt = document.createElement('option');
      opt.value = reg.ubicacion;
      opt.textContent = reg.ubicacion;
      selLoc.appendChild(opt);
    }
    if (selLoc) selLoc.value = reg.ubicacion;
  }

  const selLote = document.getElementById('selLote');
  if (selLote) {
    const loteVal = reg.lote || 'ND';
    if (![...selLote.options].some((o) => o.value === loteVal)) {
      const opt = document.createElement('option');
      opt.value = loteVal;
      opt.textContent = loteVal;
      selLote.appendChild(opt);
    }
    selLote.value = loteVal;
  }

  document.getElementById('txtVence').value = reg.vence || '';
  document.getElementById('txtCantidad').value = String(reg.cantidad ?? 0);
  document.getElementById('txtNota').value = reg.nota || '';
  seriesActuales = Array.isArray(reg.series) ? [...reg.series] : [];
  renderSeries();

  setBannerEdicion(
    true,
    `Editando ${reg.idNo_general ? `#${reg.idNo_general}` : 'registro local'} · ${reg.articulo}`
  );
}

function guardarRegistro() {
  const ctx = getContextoPlantilla();
  const usuario = getUsuarioActivo();
  const articulo = norm(document.getElementById('txtArticulo').value);
  const ubicacion = (document.getElementById('txtUbicacion').value || '').trim();
  const lote = (document.getElementById('selLote').value || 'ND').trim() || 'ND';
  const vence = (document.getElementById('txtVence').value || '').trim() || null;
  const cantidad = Number(document.getElementById('txtCantidad').value || 0);
  const nota = (document.getElementById('txtNota').value || '').trim();

  if (!ctx.idNo_Referencia || !ctx.bodega) {
    alert('Configura primero Plantilla y Bodega en 1. Plantilla.');
    return;
  }
  if (!articulo) {
    alert('Selecciona o escribe un código de artículo.');
    return;
  }
  if (Number.isNaN(cantidad) || cantidad < 0) {
    alert('La cantidad debe ser un número mayor o igual a 0.');
    return;
  }

  const esEdicion = Boolean(editClientUuid);
  const clientUuid =
    editClientUuid ||
    (crypto?.randomUUID ? crypto.randomUUID() : `pwa-${Date.now()}-${Math.random().toString(16).slice(2)}`);

  const previo = esEdicion ? state.registros.find((r) => r.clientUuid === clientUuid) : null;

  const registro = {
    ...(previo || {}),
    clientUuid,
    idNo_general: editIdNoGeneral ?? previo?.idNo_general ?? null,
    modo: esEdicion ? 'EDITAR' : 'INSERTAR',
    idNo_Referencia: ctx.idNo_Referencia,
    bodega: norm(ctx.bodega),
    rack: norm(ctx.rack),
    ubicacion,
    conteo: Number(ctx.conteo || 1),
    usuario,
    articulo,
    descripcion: articuloSeleccionado?.descripcion || previo?.descripcion || '',
    reqLote: lote !== 'ND',
    reqSerie: ctx.requiereSerieTeorica || seriesActuales.length > 0,
    lote,
    vence,
    cantidad,
    series: [...seriesActuales],
    nota,
    estado: 'ACTIVO',
    origen: 'PWA',
    motivoAnulacion: null,
    synced: false
  };

  const idx = state.registros.findIndex((r) => r.clientUuid === clientUuid);
  if (idx >= 0) state.registros[idx] = registro;
  else state.registros.unshift(registro);

  guardarCola();
  if (onColaChange) onColaChange();
  limpiarFormulario(true);
  actualizarHeaderConteo();
  alert(esEdicion ? 'Registro actualizado en la cola para sincronizar.' : 'Registro guardado en la cola para sincronizar.');
}

export function initConteo(onColaActualizada) {
  onColaChange = onColaActualizada;

  const view = document.getElementById('view-conteo');
  view.innerHTML = `
    <div id="conteoHeader" class="meta"></div>
    <div id="bannerEdicion" class="banner-edit"></div>

    <label for="txtArticulo">Artículo (código, descripción, proveedor o categoría)</label>
    <div class="row">
      <input id="txtArticulo" placeholder="Ej. YU18AKV o aire acondicionado" autocomplete="off" />
      <button id="btnBuscarArticulo" class="btn-icon-action search" type="button" title="Buscar artículo" aria-label="Buscar artículo">${ICON_SEARCH_SVG}</button>
    </div>
    <div id="infoArticuloSeleccionado" class="muted mt-6">Sin artículo seleccionado</div>

    <label for="txtUbicacion">Ubicación (de la bodega/rack)</label>
    <select id="txtUbicacion"></select>
    <div class="chips" id="chipsUbicacion"></div>

    <div class="row">
      <div class="col">
        <label for="selLote">Lote (cargado masivamente)</label>
        <select id="selLote">
          <option value="ND">ND</option>
        </select>
      </div>
      <div class="col">
        <label for="txtVence">Vence (bloqueado del lote)</label>
        <input id="txtVence" placeholder="dd/mm/aaaa" readonly />
      </div>
    </div>

    <label for="txtCantidad">Cantidad</label>
    <input id="txtCantidad" type="number" min="0" step="any" value="0" />

    <div class="serie-box">
      <div class="serie-head">
        <strong>Series (<span id="contadorSeries">0</span>)</strong>
      </div>
      <div class="row mt-6">
        <input id="txtSerie" placeholder="Escanear o escribir serie" autocomplete="off" />
        <button id="btnAgregarSerie" class="btn-outline btn-sm" type="button" title="Agregar serie">Agregar</button>
      </div>
      <div id="listaSeries" class="mt-6"></div>
    </div>

    <label for="txtNota">Notas</label>
    <input id="txtNota" placeholder="Observación (si faltan series, se anexa alerta)" />

    <div class="form-actions-right mt-14">
      <button id="btnNuevoConteo" class="btn-icon-action new" type="button" title="Nuevo registro" aria-label="Nuevo registro">${ICON_NEW_SVG}</button>
      <button id="btnGuardarConteo" class="btn-icon-action save" type="button" title="Guardar registro" aria-label="Guardar registro">${ICON_SAVE_SVG}</button>
    </div>
  `;

  if (!document.getElementById('modalArticulo')) {
    const modal = document.createElement('div');
    modal.id = 'modalArticulo';
    modal.className = 'modal';
    modal.innerHTML = `
      <div class="sheet" role="dialog" aria-modal="true" aria-labelledby="tituloModalArticulo">
        <div class="modal-head">
          <strong id="tituloModalArticulo">Buscar artículo</strong>
          <button id="btnCerrarModalArticulo" class="btn-outline btn-sm" type="button">Cerrar</button>
        </div>
        <div class="search-wrap mt-8">
          <input id="txtBuscarModal" placeholder="Escriba código, descripción o proveedor..." autocomplete="off" />
          <button id="btnLimpiarModal" class="btn-clear" type="button" title="Limpiar búsqueda (Esc)" aria-label="Limpiar búsqueda" style="display:none;">${ICON_CLEAR_SVG}</button>
        </div>
        <div id="resultadosArticulo" class="mt-8"></div>
      </div>
    `;
    document.body.appendChild(modal);

    modal.addEventListener('click', (e) => {
      if (e.target === modal) cerrarModalArticulo();
    });
    document.getElementById('btnCerrarModalArticulo').onclick = cerrarModalArticulo;

    const inputModal = document.getElementById('txtBuscarModal');
    inputModal.oninput = renderResultadosModal;
    inputModal.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        e.preventDefault();
        if (inputModal.value.trim()) {
          inputModal.value = '';
          renderResultadosModal();
        } else {
          cerrarModalArticulo();
        }
      }
    });

    document.getElementById('btnLimpiarModal').onclick = () => {
      inputModal.value = '';
      renderResultadosModal();
      inputModal.focus();
    };
  }

  const txtArt = document.getElementById('txtArticulo');
  txtArt.addEventListener('keydown', (e) => {
    if (e.key === 'Enter') {
      e.preventDefault();
      abrirModalArticulo(txtArt.value);
    }
  });
  document.getElementById('btnBuscarArticulo').onclick = () => abrirModalArticulo(txtArt.value);

  const agregarSerie = () => {
    const inp = document.getElementById('txtSerie');
    const val = norm(inp.value);
    if (!val) return;
    if (!seriesActuales.includes(val)) seriesActuales.push(val);
    inp.value = '';
    renderSeries();
    inp.focus();
  };
  document.getElementById('btnAgregarSerie').onclick = agregarSerie;
  document.getElementById('txtSerie').addEventListener('keydown', (e) => {
    if (e.key === 'Enter') {
      e.preventDefault();
      agregarSerie();
    }
  });

  document.getElementById('btnNuevoConteo').onclick = () => limpiarFormulario(true);
  document.getElementById('btnGuardarConteo').onclick = guardarRegistro;
  renderSeries();
}