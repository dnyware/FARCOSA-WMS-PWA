const PAGE_SIZES = [10, 25, 50, 100, 200, 500, 1000];
const COLS_STORAGE_KEY = 'wms_conteo_monitor_cols_v1';
const DESC_MAX_CHARS = 50;

const COLUMN_DEFS = [
  { key: 'noreg',    label: '#NoReg',                defaultVisible: true,  optional: false },
  { key: 'bru',      label: 'Bod-Rack-Ubic',         defaultVisible: true,  optional: false },
  { key: 'articulo', label: 'Artículo / Descripción', defaultVisible: true,  optional: false },
  { key: 'usuario',  label: 'Usuario',               defaultVisible: true,  optional: false },
  { key: 'ronda',    label: 'Ronda',                 defaultVisible: true,  optional: false },
  { key: 'teorico',  label: 'Teórico',               defaultVisible: true,  optional: false },
  { key: 'fisico',   label: 'Físico',                defaultVisible: true,  optional: false },
  { key: 'difund',   label: 'Dif. Und',              defaultVisible: true,  optional: false },
  { key: 'difusd',   label: 'Dif. USD',              defaultVisible: true,  optional: false },
  { key: 'estado',   label: 'Estado',                defaultVisible: true,  optional: false },
  { key: 'lote',     label: 'Lote',                  defaultVisible: false, optional: true },
  { key: 'serie',    label: 'Serie',                 defaultVisible: false, optional: true },
  { key: 'nota',     label: 'Nota',                  defaultVisible: false, optional: true }
];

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

const ICON_SEARCH_SM_SVG = `
  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <circle cx="11" cy="11" r="8"></circle>
    <path d="m21 21-4.3-4.3"></path>
  </svg>
`;

const ICON_RESET_DOC_SVG = `
  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
    <polyline points="14 2 14 8 20 8"></polyline>
    <path d="M12 18v-6"></path>
    <path d="m9 15 3-3 3 3"></path>
  </svg>
`;

const ICON_SAVE_FLOPPY_SVG = `
  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path>
    <polyline points="17 21 17 13 7 13 7 21"></polyline>
    <polyline points="7 3 7 8 15 8"></polyline>
  </svg>
`;

const ICON_COLUMNS_SVG = `
  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <rect x="3" y="4" width="18" height="16" rx="2"></rect>
    <line x1="9" y1="4" x2="9" y2="20"></line>
    <line x1="15" y1="4" x2="15" y2="20"></line>
  </svg>
`;

const ICON_REPORT_SVG = `
  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <path d="M9 17v-6"></path>
    <path d="M12 17v-4"></path>
    <path d="M15 17v-8"></path>
    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
    <polyline points="14 2 14 8 20 8"></polyline>
  </svg>
`;

async function fetchJsonSafe(url, options = undefined) {
  const res = await fetch(url, options);
  const text = await res.text();
  try {
    const data = JSON.parse(text);
    if (!res.ok) {
      return { ok: false, error: data?.error || `HTTP ${res.status}` };
    }
    return data;
  } catch {
    return {
      ok: false,
      error: `Respuesta no JSON (HTTP ${res.status}): ${text.slice(0, 180)}`
    };
  }
}

const API = {
  registros: (params) => fetchJsonSafe(`/api/conteo_registros.php?${new URLSearchParams(params)}`),
  guardar: (payload) =>
    fetchJsonSafe('/api/conteo_editar_wms.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    })
};

function loadVisibleColumns() {
  const base = {};
  for (const col of COLUMN_DEFS) base[col.key] = col.defaultVisible;
  try {
    const raw = localStorage.getItem(COLS_STORAGE_KEY);
    if (!raw) return base;
    const parsed = JSON.parse(raw);
    for (const col of COLUMN_DEFS) {
      if (typeof parsed?.[col.key] === 'boolean') {
        base[col.key] = parsed[col.key];
      }
    }
  } catch {
    // Ignorar errores de storage
  }
  return base;
}

function saveVisibleColumns(map) {
  try {
    localStorage.setItem(COLS_STORAGE_KEY, JSON.stringify(map));
  } catch {
    // Ignorar errores de storage
  }
}

const stateMonitor = {
  plantilla: 0,
  plantillaEstado: '',
  bodega: '',
  usuario: '',
  rack: '',
  cruce: 'TODOS',
  q: '',
  soloDif: false,
  rol: 'SUPERVISOR',
  bodegasCargadas: false,
  rowsCache: [],
  page: 1,
  pageSize: 50,
  colPickerOpen: false,
  visibleCols: loadVisibleColumns(),
  colFilters: {
    noreg: '',
    bru: '',
    articulo: '',
    usuario: '',
    ronda: '',
    estado: '',
    lote: '',
    serie: '',
    nota: ''
  },
  debounceTimer: null
};

const fmtNum = (n) => Number(n || 0).toLocaleString('es-NI', { maximumFractionDigits: 2 });
const fmtUsd = (n) => Number(n || 0).toLocaleString('es-NI', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

function escapeHtml(val) {
  return String(val ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;');
}

function truncateText(val, maxChars = DESC_MAX_CHARS) {
  const clean = String(val ?? '').replace(/\s+/g, ' ').trim();
  if (clean.length <= maxChars) return clean;
  return `${clean.slice(0, maxChars - 1).trimEnd()}…`;
}

function getActiveColumns() {
  return COLUMN_DEFS.filter((c) => Boolean(stateMonitor.visibleCols[c.key]));
}

function resolverEstadoPlantilla(meta = {}) {
  const desdeMeta = String(meta?.Estado ?? meta?.estado ?? '').trim().toUpperCase();
  if (desdeMeta) return desdeMeta;
  const sel = document.getElementById('fPlantilla');
  const txt = sel?.selectedOptions?.[0]?.textContent || '';
  const match = txt.match(/\[([^\]]+)\]\s*$/);
  return match ? match[1].trim().toUpperCase() : '';
}

function esPlantillaEditable() {
  const est = String(stateMonitor.plantillaEstado || '').trim().toUpperCase();
  if (!est) return true;
  return est === 'P' || est === 'A';
}

function calcularMetricasFila(d) {
  const estado = String(d.Estado || 'ACTIVO').toUpperCase();
  const cantidad = Number(d.Cantidad ?? 0);
  const teorico = Number(d.TeoricoUnd ?? 0);

  if (estado === 'ANULADO') {
    return {
      cantidad,
      teorico,
      difUnd: 0,
      difUsd: 0,
      esGanador: false,
      fisicoValido: null,
      estadoCruce: ''
    };
  }

  const difUnd = cantidad - teorico;
  const difCon = Number(d.DifCostoUSD ?? 0);
  const fisVal = d.FisicoValido !== undefined && d.FisicoValido !== null ? Number(d.FisicoValido) : cantidad;
  const difConUnd = fisVal - teorico;

  let difUsd = 0;
  if (Math.abs(difConUnd) > 1e-9) {
    const costoUnit = difCon / difConUnd;
    difUsd = difUnd * costoUnit;
  } else if (Math.abs(difUnd) < 1e-9) {
    difUsd = 0;
  } else {
    difUsd = difCon;
  }

  const esGanador = d.EsRegistroValido === undefined || d.EsRegistroValido === null
    ? true
    : Number(d.EsRegistroValido) === 1;

  return {
    cantidad,
    teorico,
    difUnd,
    difUsd,
    esGanador,
    fisicoValido: fisVal,
    estadoCruce: String(d.EstadoCruce || '').toUpperCase()
  };
}

function asegurarBotonResultados() {
  const btn = document.getElementById('btnResultados');
  if (btn) {
    if (!btn.dataset.iconApplied) {
      btn.innerHTML = `${ICON_REPORT_SVG} <span>Resultados</span>`;
      btn.title = 'Ver Resultados (Por Bodega, Por Proveedor, Detallado)';
      btn.dataset.iconApplied = '1';
    }
    btn.onclick = () => abrirResultados();
    return;
  }

  const anchor = document.getElementById('btnBoleta') || document.getElementById('btnExportCsv');
  if (!anchor?.parentElement) return;

  const created = document.createElement('button');
  created.id = 'btnResultados';
  created.type = 'button';
  created.className = 'btn-outline';
  created.title = 'Ver Resultados (Por Bodega, Por Proveedor, Detallado)';
  created.setAttribute('aria-label', 'Ver Resultados');
  created.innerHTML = `${ICON_REPORT_SVG} <span>Resultados</span>`;
  created.onclick = () => abrirResultados();
  anchor.insertAdjacentElement('afterend', created);
}

export async function initConteoMonitor(containerId = 'conteo-monitor-app', opts = {}) {
  const host = document.getElementById(containerId);
  if (!host) return;

  stateMonitor.plantilla = Number(opts.plantilla || 0);
  stateMonitor.bodega = String(opts.bodega || '').toUpperCase();
  stateMonitor.rol = String(opts.rol || 'SUPERVISOR').toUpperCase();

  renderTableHead();

  ['fPlantilla', 'fBodega', 'fUsuario', 'fCruce'].forEach((id) => {
    const el = document.getElementById(id);
    if (el) {
      el.onchange = () => {
        stateMonitor.page = 1;
        cargarRegistros();
      };
    }
  });

  const fSoloDif = document.getElementById('fSoloDif');
  if (fSoloDif) {
    fSoloDif.onchange = (e) => {
      stateMonitor.soloDif = Boolean(e.target.checked);
    };
  }

  ['fBuscar', 'fRack'].forEach((id) => {
    const el = document.getElementById(id);
    if (el) {
      const handler = () => {
        clearTimeout(stateMonitor.debounceTimer);
        stateMonitor.debounceTimer = setTimeout(() => {
          stateMonitor.page = 1;
          cargarRegistros();
        }, 220);
      };
      el.oninput = handler;
      el.onchange = handler;
    }
  });

  document.getElementById('btnLimpiarFiltros')?.addEventListener('click', () => {
    document.getElementById('fUsuario').value = '';
    document.getElementById('fRack').value = '';
    document.getElementById('fBuscar').value = '';
    document.getElementById('fCruce').value = 'TODOS';
    document.getElementById('fSoloDif').checked = false;
    stateMonitor.soloDif = false;
    stateMonitor.page = 1;
    for (const k of Object.keys(stateMonitor.colFilters)) {
      stateMonitor.colFilters[k] = '';
    }
    renderTableHead();
    cargarRegistros();
  });

  document.addEventListener('click', (ev) => {
    if (!stateMonitor.colPickerOpen) return;
    const wrap = document.querySelector('.col-picker-wrap');
    if (wrap && !wrap.contains(ev.target)) {
      stateMonitor.colPickerOpen = false;
      renderTableHead();
    }
  });

  document.getElementById('btnRefrescar')?.addEventListener('click', () => cargarRegistros());
  document.getElementById('btnExportCsv')?.addEventListener('click', () => exportarCsvBodega());
  document.getElementById('btnBoleta')?.addEventListener('click', abrirActaImprimible);
  document.getElementById('btnPrint')?.addEventListener('click', abrirActaImprimible);
  asegurarBotonResultados();

  host.innerHTML = '';
  await cargarRegistros();
}

function renderTableHead() {
  const thead = document.getElementById('monitorThead');
  if (!thead) return;

  const cols = getActiveColumns();

  const headerCells = cols
    .map((c) => `<th class="col-${c.key}">${escapeHtml(c.label)}</th>`)
    .join('');

  const pickerMenuHtml = stateMonitor.colPickerOpen
    ? `
      <div class="col-picker-popover" role="dialog" aria-label="Selector de columnas">
        <div class="col-picker-title">Columnas visibles</div>
        ${COLUMN_DEFS.map((c) => {
          const checked = Boolean(stateMonitor.visibleCols[c.key]);
          return `
            <label class="col-picker-item">
              <input type="checkbox" data-col-toggle="${c.key}" ${checked ? 'checked' : ''} />
              <span>${escapeHtml(c.label)}</span>
            </label>
          `;
        }).join('')}
        <button type="button" class="col-picker-reset" id="btnResetCols">Restaurar base</button>
      </div>
    `
    : '';

  const filterCells = cols
    .map((c) => {
      const val = escapeHtml(stateMonitor.colFilters[c.key] || '');
      if (c.key === 'ronda') {
        return `
          <th>
            <select class="col-filter" data-col="ronda">
              <option value="" ${val === '' ? 'selected' : ''}>Todas</option>
              <option value="C1" ${val === 'C1' ? 'selected' : ''}>C1</option>
              <option value="C2" ${val === 'C2' ? 'selected' : ''}>C2</option>
              <option value="C3" ${val === 'C3' ? 'selected' : ''}>C3</option>
            </select>
          </th>
        `;
      }
      if (c.key === 'estado') {
        return `
          <th>
            <select class="col-filter" data-col="estado">
              <option value="" ${val === '' ? 'selected' : ''}>Todos</option>
              <option value="ACTIVO" ${val === 'ACTIVO' ? 'selected' : ''}>ACTIVO</option>
              <option value="ANULADO" ${val === 'ANULADO' ? 'selected' : ''}>ANULADO</option>
            </select>
          </th>
        `;
      }
      if (['teorico', 'fisico', 'difund', 'difusd'].includes(c.key)) {
        return '<th>—</th>';
      }
      const placeholders = {
        noreg: 'ID...',
        bru: 'Bod-Rack...',
        articulo: 'Código / desc...',
        usuario: 'Usr...',
        lote: 'Lote...',
        serie: 'Serie...',
        nota: 'Nota...'
      };
      return `<th><input type="text" class="col-filter" data-col="${c.key}" value="${val}" placeholder="${placeholders[c.key] || ''}" /></th>`;
    })
    .join('');

  thead.innerHTML = `
    <tr>
      ${headerCells}
      <th class="col-acciones">Acciones</th>
    </tr>
    <tr class="filter-row">
      ${filterCells}
      <th class="col-acciones">
        <div class="col-picker-wrap">
          <button type="button" class="btn-col-picker" id="btnToggleColPicker" title="Elegir columnas visibles" aria-label="Elegir columnas visibles">
            ${ICON_COLUMNS_SVG}
          </button>
          ${pickerMenuHtml}
        </div>
      </th>
    </tr>
  `;

  thead.querySelectorAll('.col-filter').forEach((input) => {
    const col = input.dataset.col;
    const handler = () => {
      stateMonitor.colFilters[col] = String(input.value || '').trim().toUpperCase();
      stateMonitor.page = 1;
      renderTablaFiltrada();
    };
    input.addEventListener('input', handler);
    input.addEventListener('change', handler);
  });

  document.getElementById('btnToggleColPicker')?.addEventListener('click', (ev) => {
    ev.stopPropagation();
    stateMonitor.colPickerOpen = !stateMonitor.colPickerOpen;
    renderTableHead();
  });

  thead.querySelectorAll('[data-col-toggle]').forEach((chk) => {
    chk.addEventListener('change', (ev) => {
      const key = ev.target.dataset.colToggle;
      const next = { ...stateMonitor.visibleCols, [key]: Boolean(ev.target.checked) };
      const anyVisible = COLUMN_DEFS.some((c) => Boolean(next[c.key]));
      if (!anyVisible) {
        ev.target.checked = true;
        return;
      }
      stateMonitor.visibleCols = next;
      saveVisibleColumns(next);
      renderTableHead();
      renderTablaFiltrada();
    });
  });

  document.getElementById('btnResetCols')?.addEventListener('click', () => {
    const base = {};
    for (const col of COLUMN_DEFS) base[col.key] = col.defaultVisible;
    stateMonitor.visibleCols = base;
    saveVisibleColumns(base);
    stateMonitor.colPickerOpen = false;
    renderTableHead();
    renderTablaFiltrada();
  });

  if (stateMonitor.rowsCache.length > 0) {
    renderTablaFiltrada();
  }
}

function poblarCatalogos(catalogos, plantillaActiva) {
  const selPlantilla = document.getElementById('fPlantilla');
  if (selPlantilla && Array.isArray(catalogos?.plantillas) && catalogos.plantillas.length > 0) {
    selPlantilla.innerHTML = catalogos.plantillas
      .map((p) => {
        const id = Number(p.idNo_Referencia);
        const desc = p.Descripcion ? ` · ${p.Descripcion}` : '';
        const estado = p.Estado ? ` [${p.Estado}]` : '';
        return `<option value="${id}">#${id}${escapeHtml(desc)}${escapeHtml(estado)}</option>`;
      })
      .join('');
    if (plantillaActiva > 0) selPlantilla.value = String(plantillaActiva);
  }

  const selBodega = document.getElementById('fBodega');
  if (selBodega && Array.isArray(catalogos?.bodegas) && !stateMonitor.bodegasCargadas) {
    const actual = stateMonitor.bodega || selBodega.value || '';
    const opts = ['<option value="">Todas las bodegas</option>'];
    for (const b of catalogos.bodegas) {
      const cod = String(b.Bodega || '').toUpperCase();
      if (!cod) continue;
      const nom = b.BodegaNombre ? ` · ${b.BodegaNombre}` : '';
      opts.push(`<option value="${escapeHtml(cod)}">${escapeHtml(cod + nom)}</option>`);
    }
    selBodega.innerHTML = opts.join('');
    if (actual) selBodega.value = actual;
    stateMonitor.bodegasCargadas = true;
  }

  const selUsuario = document.getElementById('fUsuario');
  if (selUsuario && Array.isArray(catalogos?.usuarios)) {
    const actual = stateMonitor.usuario || selUsuario.value || '';
    const opts = ['<option value="">Todos los usuarios</option>'];
    for (const u of catalogos.usuarios) {
      const usr = String(u || '').toUpperCase();
      if (!usr) continue;
      opts.push(`<option value="${escapeHtml(usr)}">${escapeHtml(usr)}</option>`);
    }
    selUsuario.innerHTML = opts.join('');
    if (actual && catalogos.usuarios.includes(actual)) selUsuario.value = actual;
  }
}

function leerFiltros() {
  const pVal = document.getElementById('fPlantilla')?.value;
  stateMonitor.plantilla = pVal ? Number(pVal) : stateMonitor.plantilla;
  stateMonitor.bodega = String(document.getElementById('fBodega')?.value || '').trim().toUpperCase();
  stateMonitor.usuario = String(document.getElementById('fUsuario')?.value || '').trim().toUpperCase();
  stateMonitor.rack = String(document.getElementById('fRack')?.value || '').trim().toUpperCase();
  stateMonitor.cruce = String(document.getElementById('fCruce')?.value || 'TODOS');
  stateMonitor.q = String(document.getElementById('fBuscar')?.value || '').trim();
  stateMonitor.soloDif = Boolean(document.getElementById('fSoloDif')?.checked);

  return {
    plantilla: stateMonitor.plantilla,
    bodega: stateMonitor.bodega,
    usuario: stateMonitor.usuario,
    rack: stateMonitor.rack,
    cruce: stateMonitor.cruce,
    q: stateMonitor.q,
    soloDif: stateMonitor.soloDif
  };
}

async function cargarRegistros() {
  const f = leerFiltros();
  const metaEl = document.getElementById('monitorMeta');
  if (metaEl) metaEl.textContent = 'Consultando SQL Server...';

  const params = {
    bodega: f.bodega,
    usuario: f.usuario,
    rack: f.rack,
    cruce: f.cruce,
    q: f.q,
    include_analytics: '1'
  };
  if (f.plantilla > 0) params.plantilla = String(f.plantilla);

  const data = await API.registros(params);
  const body = document.getElementById('monitorBody');
  const colSpan = getActiveColumns().length + 1;

  if (!data?.ok) {
    if (metaEl) metaEl.textContent = 'Error al cargar datos';
    if (body) {
      body.innerHTML = `<tr><td colspan="${colSpan}" class="error-msg">${escapeHtml(data?.error || 'Error al cargar registros.')}</td></tr>`;
    }
    renderPaginador(0, 0, 0);
    return;
  }

  const plantillaResuelta = Number(data.meta?.idNo_Referencia || f.plantilla || 0);
  stateMonitor.plantilla = plantillaResuelta;
  poblarCatalogos(data.catalogos || {}, plantillaResuelta);
  stateMonitor.plantillaEstado = resolverEstadoPlantilla(data.meta || {});

  renderMeta(data.meta || {});
  renderKpis(data.kpis || {});
  renderAnalytics(data.kpis || {}, data.analytics || {});

  stateMonitor.rowsCache = Array.isArray(data.rows) ? data.rows : [];
  renderTablaFiltrada();
}

function renderTablaFiltrada() {
  const body = document.getElementById('monitorBody');
  if (!body) return;

  const cols = getActiveColumns();
  const colSpan = cols.length + 1;
  const cf = stateMonitor.colFilters;
  const qUpper = String(stateMonitor.q || '').trim().toUpperCase();
  const plantillaEditable = esPlantillaEditable();
  const bloqueoTitle = escapeHtml(`Plantilla cerrada o histórica (${stateMonitor.plantillaEstado || 'C'})`);

  const filtradas = stateMonitor.rowsCache.filter((r) => {
    const noReg = String(r.NoReg ?? '');
    const bru = `${r.Bodega || ''}-${r.Rack || 'SIN_RACK'}-${r.Ubicacion || ''}`.toUpperCase();
    const art = `${r.Articulo || ''} ${r.Descripcion || ''}`.toUpperCase();
    const usr = String(r.Usuario || '').toUpperCase();
    const lote = String(r.Lote || '').toUpperCase();
    const seriesTxt = String(r.SeriesTexto || (Array.isArray(r.series) ? r.series.join(', ') : '')).toUpperCase();
    const nota = String(r.Nota || '').toUpperCase();
    const ronda = `C${Number(r.Conteo || 1)}`;
    const estado = String(r.Estado || 'ACTIVO').toUpperCase();

    if (cf.noreg && !noReg.includes(cf.noreg)) return false;
    if (cf.bru && !bru.includes(cf.bru)) return false;
    if (cf.articulo && !art.includes(cf.articulo)) return false;
    if (cf.usuario && !usr.includes(cf.usuario)) return false;
    if (cf.ronda && ronda !== cf.ronda) return false;
    if (cf.estado && estado !== cf.estado) return false;
    if (cf.lote && !lote.includes(cf.lote)) return false;
    if (cf.serie && !seriesTxt.includes(cf.serie)) return false;
    if (cf.nota && !nota.includes(cf.nota)) return false;

    if (qUpper) {
      const hay = `${art} ${lote} ${seriesTxt} ${nota} ${usr} ${bru}`;
      if (!hay.includes(qUpper)) return false;
    }

    return true;
  });

  const total = filtradas.length;
  const size = PAGE_SIZES.includes(stateMonitor.pageSize) ? stateMonitor.pageSize : 50;
  const totalPages = Math.max(1, Math.ceil(total / size));
  if (stateMonitor.page > totalPages) stateMonitor.page = totalPages;

  const startIdx = (stateMonitor.page - 1) * size;
  const pagina = filtradas.slice(startIdx, startIdx + size);

  if (pagina.length === 0) {
    body.innerHTML = `<tr><td colspan="${colSpan}" class="muted">Sin registros para los filtros actuales.</td></tr>`;
    renderPaginador(0, stateMonitor.page, totalPages);
    return;
  }

  body.innerHTML = pagina
    .map((d) => {
      const noReg = Number(d.NoReg || 0);
      const bru = `${d.Bodega || ''}-${d.Rack || 'SIN_RACK'}-${d.Ubicacion || ''}`;
      const ronda = `C${Number(d.Conteo || 1)}`;
      const estado = String(d.Estado || 'ACTIVO').toUpperCase();
      const payload = encodeURIComponent(JSON.stringify(d));
      const seriesTxt = String(d.SeriesTexto || (Array.isArray(d.series) ? d.series.join(', ') : ''));
      const descCorta = truncateText(d.Descripcion || '', DESC_MAX_CHARS);
      const m = calcularMetricasFila(d);

      const difBadge =
        estado === 'ANULADO'
          ? '<span class="muted">—</span>'
          : m.difUnd > 0
            ? `<span class="badge ok">+${fmtNum(m.difUnd)}</span>`
            : m.difUnd < 0
              ? `<span class="badge danger">${fmtNum(m.difUnd)}</span>`
              : '<span class="badge">0</span>';

      const cellsHtml = cols
        .map((c) => {
          switch (c.key) {
            case 'noreg':
              return `<td class="col-noreg">#${noReg}</td>`;
            case 'bru':
              return `<td class="col-bru" title="${escapeHtml(bru)}"><strong>${escapeHtml(bru)}</strong></td>`;
            case 'articulo':
              return `
                <td class="col-articulo" title="${escapeHtml(`${d.Articulo || ''} — ${d.Descripcion || ''}`)}">
                  <div class="art-cell-clamp">
                    <strong>${escapeHtml(d.Articulo)}</strong>
                    <span class="muted">${escapeHtml(descCorta)}</span>
                  </div>
                </td>
              `;
            case 'usuario':
              return `<td class="col-usuario"><span class="badge">${escapeHtml(d.Usuario || '-')}</span></td>`;
            case 'ronda':
              return `<td class="col-ronda">${ronda}</td>`;
            case 'teorico':
              return `<td class="col-teorico">${fmtNum(m.teorico)}</td>`;
            case 'fisico': {
              const badgeVal =
                estado !== 'ANULADO' && !m.esGanador && m.fisicoValido !== null
                  ? ` <span class="badge" title="Valor consolidado vigente para KPI">Val: ${fmtNum(m.fisicoValido)}</span>`
                  : '';
              return `<td class="col-fisico"><strong>${fmtNum(m.cantidad)}</strong>${badgeVal}</td>`;
            }
            case 'difund':
              return `<td class="col-difund">${difBadge}</td>`;
            case 'difusd':
              return `<td class="col-difusd">$${fmtUsd(m.difUsd)}</td>`;
            case 'estado': {
              const cruceBadge =
                estado !== 'ANULADO' && m.estadoCruce && m.estadoCruce !== 'RONDA_UNICA'
                  ? ` <span class="badge">${escapeHtml(m.estadoCruce)}</span>`
                  : '';
              return `<td class="col-estado">${escapeHtml(estado)}${cruceBadge}</td>`;
            }
            case 'lote':
              return `<td class="col-lote">${escapeHtml(d.Lote || 'ND')}</td>`;
            case 'serie':
              return `<td class="col-serie" title="${escapeHtml(seriesTxt)}">${escapeHtml(seriesTxt || '—')}</td>`;
            case 'nota':
              return `<td class="col-nota" title="${escapeHtml(d.Nota || '')}">${escapeHtml(truncateText(d.Nota || '—', DESC_MAX_CHARS))}</td>`;
            default:
              return '<td>—</td>';
          }
        })
        .join('');

      const accionesHtml =
        estado === 'ANULADO'
          ? '<span class="muted">Anulado</span>'
          : plantillaEditable
            ? `<button class="btn-icon-action edit" type="button" data-edit="${payload}" title="Editar registro" aria-label="Editar registro">${ICON_EDIT_SVG}</button>
               <button class="btn-icon-action void" type="button" data-void="${noReg}" title="Anular registro" aria-label="Anular registro">${ICON_ANULAR_SVG}</button>`
            : `<button class="btn-icon-action edit" type="button" disabled aria-disabled="true" title="${bloqueoTitle}" aria-label="${bloqueoTitle}">${ICON_EDIT_SVG}</button>
               <button class="btn-icon-action void" type="button" disabled aria-disabled="true" title="${bloqueoTitle}" aria-label="${bloqueoTitle}">${ICON_ANULAR_SVG}</button>`;

      return `
        <tr class="${estado === 'ANULADO' ? 'row-void' : ''}">
          ${cellsHtml}
          <td class="col-acciones">
            ${accionesHtml}
          </td>
        </tr>
      `;
    })
    .join('');

  bindAcciones(body);
  renderPaginador(total, stateMonitor.page, totalPages);
}

function renderPaginador(total, page, totalPages) {
  const el = document.getElementById('monitorPager');
  if (!el) return;

  const size = stateMonitor.pageSize;
  const desde = total === 0 ? 0 : (page - 1) * size + 1;
  const hasta = Math.min(total, page * size);

  const optionsHtml = PAGE_SIZES.map(
    (n) => `<option value="${n}" ${n === size ? 'selected' : ''}>${n}</option>`
  ).join('');

  el.innerHTML = `
    <div class="pager-info">
      Mostrando <strong>${desde}-${hasta}</strong> de <strong>${total}</strong> registros
    </div>
    <div class="pager-controls">
      <label class="pager-size">
        Mostrar
        <select id="pagerPageSize" aria-label="Registros por página">${optionsHtml}</select>
      </label>
      <button type="button" class="btn-outline pager-btn" id="pagerPrev" ${page <= 1 ? 'disabled' : ''}>‹ Anterior</button>
      <span class="pager-page">Página <strong>${page}</strong> / ${totalPages}</span>
      <button type="button" class="btn-outline pager-btn" id="pagerNext" ${page >= totalPages ? 'disabled' : ''}>Siguiente ›</button>
    </div>
  `;

  document.getElementById('pagerPageSize')?.addEventListener('change', (e) => {
    stateMonitor.pageSize = Number(e.target.value) || 50;
    stateMonitor.page = 1;
    renderTablaFiltrada();
  });

  document.getElementById('pagerPrev')?.addEventListener('click', () => {
    if (stateMonitor.page > 1) {
      stateMonitor.page -= 1;
      renderTablaFiltrada();
    }
  });

  document.getElementById('pagerNext')?.addEventListener('click', () => {
    if (stateMonitor.page < totalPages) {
      stateMonitor.page += 1;
      renderTablaFiltrada();
    }
  });
}

function bindAcciones(body) {
  body.querySelectorAll('[data-edit]').forEach((btn) => {
    btn.onclick = () => abrirEditor(JSON.parse(decodeURIComponent(btn.dataset.edit)));
  });
  body.querySelectorAll('[data-void]').forEach((btn) => {
    btn.onclick = () => abrirAnularModal(Number(btn.dataset.void));
  });
}

function obtenerUbicacionesContexto(d) {
  const bod = String(d.Bodega || '').toUpperCase();
  const rack = String(d.Rack || '').toUpperCase();
  const set = new Set();
  if (d.Ubicacion) set.add(String(d.Ubicacion).toUpperCase());

  for (const r of stateMonitor.rowsCache || []) {
    if (String(r.Bodega || '').toUpperCase() === bod && String(r.Rack || '').toUpperCase() === rack) {
      if (r.Ubicacion) set.add(String(r.Ubicacion).toUpperCase());
    }
  }
  return [...set];
}

function obtenerLotesContexto(d) {
  const art = String(d.Articulo || '').toUpperCase();
  const set = new Set(['ND']);
  if (d.Lote) set.add(String(d.Lote).toUpperCase());

  for (const r of stateMonitor.rowsCache || []) {
    if (String(r.Articulo || '').toUpperCase() === art && r.Lote) {
      set.add(String(r.Lote).toUpperCase());
    }
  }
  return [...set];
}

function abrirAnularModal(noReg) {
  if (!esPlantillaEditable()) {
    alert(`Plantilla #${stateMonitor.plantilla} en estado '${stateMonitor.plantillaEstado || 'C'}': cerrada o histórica, no se permite editar ni anular.`);
    return;
  }

  const drawer = document.getElementById('editorDrawer');
  if (!drawer) return;
  drawer.classList.remove('hidden');
  drawer.innerHTML = `
    <div class="drawer-card pwa-editor">
      <div class="pwa-banner">
        <span>Anular registro <strong>#${noReg}</strong></span>
        <button id="btnCancelarAnular" class="btn-pwa-sm" type="button">Cancelar</button>
      </div>
      <div class="pwa-field">
        <label for="anMotivo">Motivo de anulación (obligatorio)</label>
        <textarea id="anMotivo" rows="3" required placeholder="Ej. Conteo duplicado o error de ubicación"></textarea>
      </div>
      <div class="pwa-footer">
        <button id="btnConfirmarAnular" class="btn danger" type="button">${ICON_ANULAR_SVG} Confirmar anulación</button>
      </div>
    </div>
  `;

  const cerrar = () => drawer.classList.add('hidden');
  document.getElementById('btnCancelarAnular').onclick = cerrar;
  document.getElementById('btnConfirmarAnular').onclick = async () => {
    const motivo = document.getElementById('anMotivo').value.trim();
    if (!motivo) return alert('El motivo de anulación es obligatorio.');
    const out = await API.guardar({
      modo: 'ANULAR',
      noReg,
      rol: stateMonitor.rol,
      motivo
    });
    if (!out?.ok) return alert(out?.error || 'No se pudo anular.');
    cerrar();
    await cargarRegistros();
  };
}

function abrirEditor(d) {
  if (!esPlantillaEditable()) {
    alert(`Plantilla #${stateMonitor.plantilla} en estado '${stateMonitor.plantillaEstado || 'C'}': cerrada o histórica, no se permite editar ni anular.`);
    return;
  }

  const drawer = document.getElementById('editorDrawer');
  if (!drawer) return;

  const noReg = Number(d.NoReg || 0);
  const plantillaId = Number(stateMonitor.plantilla || 1);
  const division = String(document.getElementById('monitorMeta')?.textContent || '').includes('CONSUMO')
    ? 'CONSUMO'
    : 'GENERAL';
  const rondaActual = Number(d.Conteo || 1);
  const ubicaciones = obtenerUbicacionesContexto(d);
  const lotes = obtenerLotesContexto(d);
  const seriesIniciales = Array.isArray(d.series) ? [...d.series] : [];
  let seriesDraft = [...seriesIniciales];

  drawer.classList.remove('hidden');
  drawer.innerHTML = `
    <div class="drawer-card pwa-editor">
      <div class="pwa-ctx">
        Plantilla ${plantillaId} (${escapeHtml(division)}) | Conteo ${rondaActual} | ${escapeHtml(d.Bodega || '')} | ${escapeHtml(d.Rack || 'SIN_RACK')}
      </div>

      <div class="pwa-banner">
        <span>Editando #${noReg} · <strong>${escapeHtml(d.Articulo || '')}</strong></span>
        <button id="btnCancelarPwa" class="btn-pwa-sm" type="button">Cancelar</button>
      </div>

      <div class="pwa-field">
        <label for="edArt">Artículo (código, descripción, proveedor o categoría)</label>
        <div class="pwa-row-inline">
          <input id="edArt" value="${escapeHtml(d.Articulo || '')}" readonly />
          <button id="btnBuscarArtPwa" class="btn-pwa-sm primary" type="button" title="Filtrar tabla por artículo" aria-label="Filtrar tabla por artículo">${ICON_SEARCH_SM_SVG}</button>
        </div>
        <div class="pwa-desc">${escapeHtml(`${d.Articulo || ''} · ${d.Descripcion || ''} · ${division}`)}</div>
      </div>

      <div class="pwa-field">
        <label for="edUbicSelect">Ubicación (de la bodega/rack)</label>
        <select id="edUbicSelect">
          ${ubicaciones.map((u) => `<option value="${escapeHtml(u)}" ${u === String(d.Ubicacion || '').toUpperCase() ? 'selected' : ''}>${escapeHtml(u)}</option>`).join('')}
        </select>
        <div class="pwa-chips" id="edUbicChips">
          ${ubicaciones
            .map(
              (u) => `<button type="button" class="pwa-chip ${u === String(d.Ubicacion || '').toUpperCase() ? 'active' : ''}" data-ubic-chip="${escapeHtml(u)}">${escapeHtml(u)}</button>`
            )
            .join('')}
        </div>
      </div>

      <div class="pwa-grid-2">
        <div class="pwa-field">
          <label for="edLoteSelect">Lote (cargado masivamente)</label>
          <select id="edLoteSelect">
            ${lotes.map((l) => `<option value="${escapeHtml(l)}" ${l === String(d.Lote || 'ND').toUpperCase() ? 'selected' : ''}>${escapeHtml(l)}</option>`).join('')}
          </select>
        </div>
        <div class="pwa-field">
          <label for="edVence">Vence (bloqueado del lote)</label>
          <input id="edVence" type="text" placeholder="dd/mm/aaaa" value="${escapeHtml(d.Vence || '')}" readonly />
        </div>
      </div>

      <div class="pwa-field">
        <label for="edCant">Cantidad</label>
        <input id="edCant" type="number" step="any" value="${d.Cantidad ?? 0}" />
      </div>

      <div class="pwa-series-box">
        <div class="pwa-series-title" id="edSeriesTitle">Series (${seriesDraft.length})</div>
        <div class="pwa-row-inline">
          <input id="edSerieInput" type="text" placeholder="Escanear o escribir serie" />
          <button id="btnAddSerie" class="btn-pwa-sm" type="button">Agregar</button>
        </div>
        <div class="pwa-series-list" id="edSeriesList"></div>
      </div>

      <div class="pwa-field">
        <label for="edNota">Notas</label>
        <input id="edNota" type="text" value="${escapeHtml(d.Nota || '')}" placeholder="Motivo o nota de edición (obligatorio)" />
      </div>

      <div class="pwa-footer">
        <button id="btnResetPwa" class="btn-pwa-icon" type="button" title="Restaurar valores originales" aria-label="Restaurar valores">${ICON_RESET_DOC_SVG}</button>
        <button id="btnGuardarPwa" class="btn-pwa-icon save" type="button" title="Guardar en SQL" aria-label="Guardar en SQL">${ICON_SAVE_FLOPPY_SVG}</button>
      </div>
    </div>
  `;

  const cerrar = () => drawer.classList.add('hidden');
  document.getElementById('btnCancelarPwa').onclick = cerrar;

  document.getElementById('btnBuscarArtPwa').onclick = () => {
    const fBuscar = document.getElementById('fBuscar');
    if (fBuscar) {
      fBuscar.value = d.Articulo || '';
      stateMonitor.page = 1;
      cargarRegistros();
    }
  };

  const selUbic = document.getElementById('edUbicSelect');
  const syncChips = (val) => {
    drawer.querySelectorAll('[data-ubic-chip]').forEach((chip) => {
      chip.classList.toggle('active', chip.dataset.ubicChip === val);
    });
  };
  selUbic.onchange = () => syncChips(selUbic.value);
  drawer.querySelectorAll('[data-ubic-chip]').forEach((chip) => {
    chip.onclick = () => {
      selUbic.value = chip.dataset.ubicChip;
      syncChips(selUbic.value);
    };
  });

  const renderSeries = () => {
    const titleEl = document.getElementById('edSeriesTitle');
    const listEl = document.getElementById('edSeriesList');
    if (titleEl) titleEl.textContent = `Series (${seriesDraft.length})`;
    if (listEl) {
      listEl.innerHTML = seriesDraft
        .map(
          (s, idx) => `<span class="pwa-serie-tag">${escapeHtml(s)}<button type="button" data-rm-serie="${idx}" aria-label="Quitar serie">×</button></span>`
        )
        .join('');
      listEl.querySelectorAll('[data-rm-serie]').forEach((btn) => {
        btn.onclick = () => {
          seriesDraft.splice(Number(btn.dataset.rmSerie), 1);
          renderSeries();
        };
      });
    }
  };
  renderSeries();

  const agregarSerie = () => {
    const inp = document.getElementById('edSerieInput');
    const val = String(inp?.value || '').trim().toUpperCase();
    if (!val) return;
    if (!seriesDraft.includes(val)) seriesDraft.push(val);
    inp.value = '';
    renderSeries();
  };
  document.getElementById('btnAddSerie').onclick = agregarSerie;
  document.getElementById('edSerieInput').addEventListener('keydown', (e) => {
    if (e.key === 'Enter') {
      e.preventDefault();
      agregarSerie();
    }
  });

  document.getElementById('btnResetPwa').onclick = () => {
    selUbic.value = String(d.Ubicacion || '').toUpperCase();
    syncChips(selUbic.value);
    document.getElementById('edLoteSelect').value = String(d.Lote || 'ND').toUpperCase();
    document.getElementById('edCant').value = d.Cantidad ?? 0;
    document.getElementById('edNota').value = d.Nota || '';
    seriesDraft = [...seriesIniciales];
    renderSeries();
  };

  document.getElementById('btnGuardarPwa').onclick = async () => {
    const ubicacion = String(selUbic.value || '').trim().toUpperCase();
    const lote = String(document.getElementById('edLoteSelect').value || 'ND').trim().toUpperCase();
    const cantidad = Number(document.getElementById('edCant').value || 0);
    const nota = String(document.getElementById('edNota').value || '').trim();

    if (!ubicacion) return alert('La ubicación es obligatoria.');
    if (!nota) return alert('La nota o motivo de edición es obligatorio.');

    const out = await API.guardar({
      modo: 'EDITAR',
      noReg,
      rol: stateMonitor.rol,
      rack: String(d.Rack || '').toUpperCase(),
      ubicacion,
      lote,
      conteo1: rondaActual === 1 ? cantidad : Number(d.Conteo1 ?? 0),
      conteo2: rondaActual === 2 ? cantidad : Number(d.Conteo2 ?? 0),
      conteo3: rondaActual === 3 ? cantidad : Number(d.Conteo3 ?? 0),
      cantidad,
      series: seriesDraft,
      nota
    });

    if (!out?.ok) return alert(out?.error || 'Error al guardar.');
    cerrar();
    await cargarRegistros();
  };
}

function renderMeta(meta) {
  const el = document.getElementById('monitorMeta');
  if (!el) return;
  const est = stateMonitor.plantillaEstado;
  const sufijoEstado = est ? ` [${est}]` : '';
  const soloLectura = !esPlantillaEditable() ? ' · Solo lectura' : '';
  el.textContent = `#${Number(meta.idNo_Referencia || 0)} · ${meta.descripcion || 'Plantilla'} · División ${meta.division || 'CONSUMO'}${sufijoEstado}${soloLectura}`;
}

function renderKpis(k) {
  document.getElementById('monitorKpis').innerHTML = `
    <div class="kpi"><span>Cobertura (n/N)</span><strong>${Number(k.n_Contados || 0)} / ${Number(k.N_Teoricos || 0)} (${Number(k.pct_Cobertura || 0)}%)</strong></div>
    <div class="kpi"><span>Fuera de corte</span><strong>${Number(k.FueraCorte_Arts || 0)}</strong></div>
    <div class="kpi"><span>Teórico Und</span><strong>${fmtNum(k.TeoricoUnd)}</strong></div>
    <div class="kpi"><span>Físico Consolidado</span><strong>${fmtNum(k.FisicoUnd)}</strong></div>
    <div class="kpi"><span>Dif. Costo USD</span><strong>$${fmtUsd(k.DifCostoUSD)}</strong></div>
    <div class="kpi"><span>Δ (C2 - C1)</span><strong>${fmtNum(k.DeltaC2_C1)}</strong></div>
  `;
}

function renderAnalytics(kpis, analytics) {
  const difUsd = Number(kpis.DifCostoUSD || 0);
  const posUsd = difUsd > 0 ? difUsd : 0;
  const negUsd = difUsd < 0 ? difUsd : 0;
  const wfEl = document.getElementById('waterfallBox');
  if (wfEl) {
    wfEl.innerHTML = `
      <div class="wf-item"><span>Sobran (USD)</span><strong>+$${fmtUsd(posUsd)}</strong></div>
      <div class="wf-item"><span>Faltan (USD)</span><strong>-$${fmtUsd(Math.abs(negUsd))}</strong></div>
      <div class="wf-item"><span>Neto (USD)</span><strong>$${fmtUsd(difUsd)}</strong></div>
      <div class="wf-item"><span>Bodegas 0%</span><strong>${Number(kpis.BodegasSinConteo || 0)}</strong></div>
    `;
  }

  const pEl = document.getElementById('paretoBox');
  if (pEl) {
    const items = analytics.pareto_usd || [];
    pEl.innerHTML =
      items
        .map(
          (it) => `<div class="pareto-row"><span><strong>${escapeHtml(it.Articulo)}</strong> · ${escapeHtml(it.Bodega)}</span><span>$${fmtUsd(it.DifCostoUSD)}</span></div>`
        )
        .join('') || '<span class="muted">Sin varianzas relevantes.</span>';
  }
}

function exportarCsvBodega(bodegaForzada = '') {
  const f = leerFiltros();
  const bod = String(bodegaForzada || f.bodega || '').trim().toUpperCase();
  if (!bod) return alert('Selecciona una bodega para exportar el layout de Softland.');

  const qs = new URLSearchParams({
    plantilla: String(f.plantilla),
    bodega: bod,
    solo_dif: f.soloDif ? '1' : '0'
  });
  window.open(`/api/conteo_export_softland.php?${qs.toString()}`, '_blank');
}

function abrirActaImprimible() {
  const f = leerFiltros();
  const qs = new URLSearchParams({
    r: 'conteo_acta',
    plantilla: String(f.plantilla || ''),
    bodega: f.bodega || '',
    usuario: f.usuario || '',
    rack: f.rack || '',
    q: f.q || ''
  });
  window.open(`/?${qs.toString()}`, '_blank');
}

function abrirResultados() {
  const f = leerFiltros();
  const qs = new URLSearchParams({
    r: 'conteo_resultados',
    plantilla: String(f.plantilla || ''),
    bodega: f.bodega || '',
    q: f.q || ''
  });
  window.location.href = `/?${qs.toString()}`;
}