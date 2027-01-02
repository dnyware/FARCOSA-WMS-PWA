const stateRes = {
  vista: 'bodega', // 'bodega' | 'proveedor' | 'detallado'
  plantilla: 0,
  bodega: '',
  proveedor: '',
  q: '',
  data: null,
  catalogosCargados: false,
  collapsed: new Set(),
  descargandoSoftland: false
};

function escapeHtml(val) {
  return String(val ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;');
}

function fmtSigned(n, dec = 0) {
  const val = Number(n || 0);
  const abs = Math.abs(val).toLocaleString('es-NI', {
    minimumFractionDigits: dec,
    maximumFractionDigits: dec
  });
  return val < 0 ? `<span class="neg">(${abs})</span>` : abs;
}

function syncVistaSelect() {
  const sel = document.getElementById('fVistaRes');
  if (sel && sel.value !== stateRes.vista) {
    sel.value = stateRes.vista;
  }
}

function getPlantillaActiva() {
  return Number(document.getElementById('fPlantilla')?.value || stateRes.plantilla || 0);
}

function getBodegaActiva() {
  return String(document.getElementById('fBodega')?.value || stateRes.bodega || '')
    .trim()
    .toUpperCase();
}

export async function initConteoResultados(opts = {}) {
  stateRes.plantilla = Number(opts.plantilla || 0);
  stateRes.bodega = String(opts.bodega || '').toUpperCase();
  stateRes.proveedor = String(opts.proveedor || '').toUpperCase();
  stateRes.q = String(opts.q || '');
  stateRes.vista = stateRes.bodega || stateRes.proveedor ? 'detallado' : 'bodega';
  syncVistaSelect();

  const selVista = document.getElementById('fVistaRes');
  if (selVista) {
    selVista.onchange = () => {
      stateRes.vista = selVista.value;
      renderResultados();
    };
  }

  ['fPlantilla', 'fBodega', 'fProveedor'].forEach((id) => {
    const el = document.getElementById(id);
    if (el) {
      el.onchange = () => {
        if (id === 'fPlantilla') stateRes.catalogosCargados = false;
        cargarResultados();
      };
    }
  });

  const fBuscar = document.getElementById('fBuscar');
  if (fBuscar) {
    let t = null;
    fBuscar.oninput = () => {
      clearTimeout(t);
      t = setTimeout(() => cargarResultados(), 250);
    };
  }

  document.getElementById('btnLimpiarResultados')?.addEventListener('click', () => {
    stateRes.bodega = '';
    stateRes.proveedor = '';
    stateRes.q = '';
    stateRes.vista = 'bodega';
    syncVistaSelect();
    const selB = document.getElementById('fBodega');
    const selP = document.getElementById('fProveedor');
    const inpQ = document.getElementById('fBuscar');
    if (selB) selB.value = '';
    if (selP) selP.value = '';
    if (inpQ) inpQ.value = '';
    cargarResultados();
  });

  document.getElementById('btnRefrescarRes')?.addEventListener('click', () => cargarResultados());
  document.getElementById('btnExportResultadosCsv')?.addEventListener('click', exportarCsvActual);

  const btnBoleta = document.getElementById('btnBoletaCsv') || document.getElementById('btnBoletaResultados');
  btnBoleta?.addEventListener('click', () => descargarSoftlandCsv('boleta'));
  document.getElementById('btnSeriesCsv')?.addEventListener('click', () => descargarSoftlandCsv('series'));

  await cargarResultados();
}

function poblarFiltros(data) {
  const selPlantilla = document.getElementById('fPlantilla');
  if (
    selPlantilla &&
    Array.isArray(data.catalogos?.plantillas) &&
    data.catalogos.plantillas.length > 0 &&
    !stateRes.catalogosCargados
  ) {
    selPlantilla.innerHTML = data.catalogos.plantillas
      .map((p) => {
        const id = Number(p.idNo_Referencia);
        const desc = p.Descripcion ? ` · ${p.Descripcion}` : '';
        const est = p.Estado ? ` [${p.Estado}]` : '';
        return `<option value="${id}">#${id}${escapeHtml(desc)}${escapeHtml(est)}</option>`;
      })
      .join('');
    if (stateRes.plantilla > 0) selPlantilla.value = String(stateRes.plantilla);
    stateRes.catalogosCargados = true;
  }

  const bodegas = [...new Set((data.por_bodega || []).map((r) => String(r.Bodega || '').toUpperCase()).filter(Boolean))];
  const proveedores = [...new Set((data.por_proveedor || []).map((r) => String(r.Proveedor || '').toUpperCase()).filter(Boolean))];

  const selB = document.getElementById('fBodega');
  if (selB) {
    const actual = stateRes.bodega || selB.value || '';
    selB.innerHTML = [
      '<option value="">Todas las bodegas</option>',
      ...bodegas.map((b) => `<option value="${escapeHtml(b)}">${escapeHtml(b)}</option>`)
    ].join('');
    selB.value = bodegas.includes(actual) ? actual : '';
  }

  const selP = document.getElementById('fProveedor');
  if (selP) {
    const actual = stateRes.proveedor || selP.value || '';
    selP.innerHTML = [
      '<option value="">Todos los proveedores</option>',
      ...proveedores.map((p) => `<option value="${escapeHtml(p)}">${escapeHtml(p)}</option>`)
    ].join('');
    selP.value = proveedores.includes(actual) ? actual : '';
  }

  const chipsB = document.getElementById('chipsBodega');
  if (chipsB) {
    chipsB.innerHTML = bodegas
      .map((b) => `<button type="button" class="res-chip ${stateRes.bodega === b ? 'active' : ''}" data-chip-bodega="${escapeHtml(b)}">${escapeHtml(b)}</button>`)
      .join('');
    chipsB.querySelectorAll('[data-chip-bodega]').forEach((btn) => {
      btn.onclick = () => {
        const val = btn.dataset.chipBodega;
        stateRes.bodega = stateRes.bodega === val ? '' : val;
        if (selB) selB.value = stateRes.bodega;
        if (stateRes.bodega) stateRes.vista = 'detallado';
        syncVistaSelect();
        cargarResultados();
      };
    });
  }

  const chipsP = document.getElementById('chipsProveedor');
  if (chipsP) {
    chipsP.innerHTML = proveedores
      .map((p) => `<button type="button" class="res-chip ${stateRes.proveedor === p ? 'active' : ''}" data-chip-prov="${escapeHtml(p)}">${escapeHtml(p)}</button>`)
      .join('');
    chipsP.querySelectorAll('[data-chip-prov]').forEach((btn) => {
      btn.onclick = () => {
        const val = btn.dataset.chipProv;
        stateRes.proveedor = stateRes.proveedor === val ? '' : val;
        if (selP) selP.value = stateRes.proveedor;
        if (stateRes.proveedor) stateRes.vista = 'detallado';
        syncVistaSelect();
        cargarResultados();
      };
    });
  }
}

async function cargarResultados() {
  const host = document.getElementById('resultadosBody');
  if (host) host.innerHTML = '<div class="muted">Consultando SQL Server...</div>';

  const p = getPlantillaActiva();
  const b = String(document.getElementById('fBodega')?.value ?? stateRes.bodega ?? '').toUpperCase();
  const prov = String(document.getElementById('fProveedor')?.value ?? stateRes.proveedor ?? '').toUpperCase();
  const q = String(document.getElementById('fBuscar')?.value ?? stateRes.q ?? '').trim();

  stateRes.plantilla = p;
  stateRes.bodega = b;
  stateRes.proveedor = prov;
  stateRes.q = q;

  const qs = new URLSearchParams({ plantilla: String(p), bodega: b, proveedor: prov, q });
  let data = null;
  try {
    const res = await fetch(`/api/conteo_resultados.php?${qs.toString()}`, { credentials: 'same-origin' });
    const text = await res.text();
    data = JSON.parse(text);
    if (!res.ok) data = { ok: false, error: data?.error || `HTTP ${res.status}` };
  } catch (err) {
    data = { ok: false, error: err?.message || 'Error de red al consultar resultados.' };
  }

  if (!data?.ok) {
    if (host) host.innerHTML = `<div class="error-msg">${escapeHtml(data?.error || 'Error al cargar resultados.')}</div>`;
    return;
  }

  stateRes.data = data;
  stateRes.plantilla = Number(data.meta?.idNo_Referencia || p);
  poblarFiltros(data);

  const metaEl = document.getElementById('monitorMeta');
  if (metaEl) {
    metaEl.textContent = `#${data.meta.idNo_Referencia} · ${data.meta.Descripcion} · División ${data.meta.Division} [${data.meta.Estado}]`;
  }

  renderBreadcrumb();
  renderResultados();
}

function renderBreadcrumb() {
  const el = document.getElementById('resultadosBreadcrumb');
  if (!el) return;

  const parts = [`<span>Nivel: <strong>${escapeHtml(stateRes.vista.toUpperCase())}</strong></span>`];
  if (stateRes.bodega) {
    parts.push(`<button type="button" class="res-crumb-btn" data-clear="bodega">Bodega: ${escapeHtml(stateRes.bodega)} ×</button>`);
  }
  if (stateRes.proveedor) {
    parts.push(`<button type="button" class="res-crumb-btn" data-clear="proveedor">Proveedor: ${escapeHtml(stateRes.proveedor)} ×</button>`);
  }
  if (stateRes.vista === 'detallado' && (stateRes.bodega || stateRes.proveedor)) {
    parts.push('<button type="button" class="res-crumb-btn" data-back="bodega">← Volver a Bodegas</button>');
  }

  el.innerHTML = parts.join('');

  el.querySelector('[data-clear="bodega"]')?.addEventListener('click', () => {
    stateRes.bodega = '';
    const selB = document.getElementById('fBodega');
    if (selB) selB.value = '';
    cargarResultados();
  });

  el.querySelector('[data-clear="proveedor"]')?.addEventListener('click', () => {
    stateRes.proveedor = '';
    const selP = document.getElementById('fProveedor');
    if (selP) selP.value = '';
    cargarResultados();
  });

  el.querySelector('[data-back="bodega"]')?.addEventListener('click', () => {
    stateRes.bodega = '';
    stateRes.proveedor = '';
    stateRes.vista = 'bodega';
    syncVistaSelect();
    const selB = document.getElementById('fBodega');
    const selP = document.getElementById('fProveedor');
    if (selB) selB.value = '';
    if (selP) selP.value = '';
    cargarResultados();
  });
}

function renderResultados() {
  const host = document.getElementById('resultadosBody');
  const d = stateRes.data;
  if (!host || !d) return;

  renderBreadcrumb();

  if (stateRes.vista === 'bodega') {
    const rows = d.por_bodega || [];
    const tot = rows.reduce(
      (a, r) => ({
        t: a.t + Number(r.TeoricoUnd || 0),
        f: a.f + Number(r.FisicoUnd || 0),
        du: a.du + Number(r.DifUnd || 0),
        dv: a.dv + Number(r.VariacionCostoUsd || 0)
      }),
      { t: 0, f: 0, du: 0, dv: 0 }
    );

    host.innerHTML = `
      <div class="res-table-wrap">
        <table class="res-table">
          <thead>
            <tr class="total-row">
              <th>TOTAL (clic en fila para drill-down)</th>
              <th class="num">${fmtSigned(tot.t)}</th>
              <th class="num">${fmtSigned(tot.f)}</th>
              <th class="num">${fmtSigned(tot.du)}</th>
              <th class="num">${fmtSigned(tot.dv, 2)}</th>
            </tr>
            <tr>
              <th>BODEGA</th>
              <th class="num">TEORICO</th>
              <th class="num">FISICO1</th>
              <th class="num">DIF UND</th>
              <th class="num">VARIACION COSTO USD</th>
            </tr>
          </thead>
          <tbody>
            ${rows
              .map(
                (r) => `
              <tr class="drill-row" data-drill-bodega="${escapeHtml(r.Bodega || '')}">
                <td>${escapeHtml(`${r.BodegaNombre || ''} ${r.Bodega || ''}`.trim())}</td>
                <td class="num">${fmtSigned(r.TeoricoUnd)}</td>
                <td class="num">${fmtSigned(r.FisicoUnd)}</td>
                <td class="num">${fmtSigned(r.DifUnd)}</td>
                <td class="num">${fmtSigned(r.VariacionCostoUsd, 2)}</td>
              </tr>
            `
              )
              .join('') || '<tr><td colspan="5" class="muted">Sin datos.</td></tr>'}
          </tbody>
        </table>
      </div>
    `;

    host.querySelectorAll('[data-drill-bodega]').forEach((tr) => {
      tr.onclick = () => {
        stateRes.bodega = String(tr.dataset.drillBodega || '').toUpperCase();
        stateRes.vista = 'detallado';
        syncVistaSelect();
        const selB = document.getElementById('fBodega');
        if (selB) selB.value = stateRes.bodega;
        cargarResultados();
      };
    });
    return;
  }

  if (stateRes.vista === 'proveedor') {
    const rows = d.por_proveedor || [];
    const tot = rows.reduce(
      (a, r) => ({
        t: a.t + Number(r.TeoricoUnd || 0),
        f: a.f + Number(r.FisicoUnd || 0),
        du: a.du + Number(r.DifUnd || 0),
        dv: a.dv + Number(r.VariacionCostoUsd || 0)
      }),
      { t: 0, f: 0, du: 0, dv: 0 }
    );

    host.innerHTML = `
      <div class="res-table-wrap">
        <table class="res-table">
          <thead>
            <tr class="total-row">
              <th>TOTAL (clic en fila para drill-down)</th>
              <th class="num">${fmtSigned(tot.t)}</th>
              <th class="num">${fmtSigned(tot.f)}</th>
              <th class="num">${fmtSigned(tot.du)}</th>
              <th class="num">${fmtSigned(tot.dv, 2)}</th>
            </tr>
            <tr>
              <th>PROVEEDOR</th>
              <th class="num">TEORICO</th>
              <th class="num">FISICO1</th>
              <th class="num">DIF UND</th>
              <th class="num">VARIACION COSTO USD</th>
            </tr>
          </thead>
          <tbody>
            ${rows
              .map(
                (r) => `
              <tr class="drill-row" data-drill-prov="${escapeHtml(r.Proveedor || '')}">
                <td>${escapeHtml(r.Proveedor || 'SIN PROVEEDOR')}</td>
                <td class="num">${fmtSigned(r.TeoricoUnd)}</td>
                <td class="num">${fmtSigned(r.FisicoUnd)}</td>
                <td class="num">${fmtSigned(r.DifUnd)}</td>
                <td class="num">${fmtSigned(r.VariacionCostoUsd, 2)}</td>
              </tr>
            `
              )
              .join('') || '<tr><td colspan="5" class="muted">Sin datos.</td></tr>'}
          </tbody>
        </table>
      </div>
    `;

    host.querySelectorAll('[data-drill-prov]').forEach((tr) => {
      tr.onclick = () => {
        stateRes.proveedor = String(tr.dataset.drillProv || '').toUpperCase();
        stateRes.vista = 'detallado';
        syncVistaSelect();
        const selP = document.getElementById('fProveedor');
        if (selP) selP.value = stateRes.proveedor;
        cargarResultados();
      };
    });
    return;
  }

  const det = d.detallado || [];
  const groups = new Map();
  for (const r of det) {
    const prov = String(r.Proveedor || 'SIN PROVEEDOR');
    const bod = String(r.Bodega || '');
    if (!groups.has(prov)) groups.set(prov, new Map());
    const bodMap = groups.get(prov);
    if (!bodMap.has(bod)) bodMap.set(bod, []);
    bodMap.get(bod).push(r);
  }

  const sum = (arr, k) => arr.reduce((s, x) => s + Number(x[k] || 0), 0);

  let html = `
    <div class="res-table-wrap">
      <table class="res-table">
        <thead>
          <tr>
            <th>ARTICULO</th>
            <th>DESCRIPCION</th>
            <th class="num">COSTO UND U$</th>
            <th class="num">TEORICO UND</th>
            <th class="num">FISICO UND</th>
            <th class="num">DIF UND</th>
            <th class="num">COSTO TOTAL U$</th>
            <th class="num">DIF COSTO U$</th>
          </tr>
        </thead>
        <tbody>
  `;

  for (const [prov, bodMap] of groups.entries()) {
    const items = [...bodMap.values()].flat();
    const pKey = `P:${prov}`;
    const pClosed = stateRes.collapsed.has(pKey);

    html += `
      <tr class="grp-prov" data-toggle="${escapeHtml(pKey)}">
        <td colspan="3">${pClosed ? '▸' : '▾'} ${escapeHtml(prov)}</td>
        <td class="num">${fmtSigned(sum(items, 'TeoricoUnd'))}</td>
        <td class="num">${fmtSigned(sum(items, 'FisicoUnd'))}</td>
        <td class="num">${fmtSigned(sum(items, 'DifUnd'))}</td>
        <td class="num">${fmtSigned(sum(items, 'CostoTotalUsd'), 2)}</td>
        <td class="num">${fmtSigned(sum(items, 'DifCostoUsd'), 2)}</td>
      </tr>
    `;
    if (pClosed) continue;

    for (const [bod, arts] of bodMap.entries()) {
      const bKey = `B:${prov}|${bod}`;
      const bClosed = stateRes.collapsed.has(bKey);
      html += `
        <tr class="grp-bod" data-toggle="${escapeHtml(bKey)}">
          <td colspan="3">&nbsp;&nbsp;${bClosed ? '▸' : '▾'} ${escapeHtml(bod)}</td>
          <td class="num">${fmtSigned(sum(arts, 'TeoricoUnd'))}</td>
          <td class="num">${fmtSigned(sum(arts, 'FisicoUnd'))}</td>
          <td class="num">${fmtSigned(sum(arts, 'DifUnd'))}</td>
          <td class="num">${fmtSigned(sum(arts, 'CostoTotalUsd'), 2)}</td>
          <td class="num">${fmtSigned(sum(arts, 'DifCostoUsd'), 2)}</td>
        </tr>
      `;
      if (bClosed) continue;

      for (const a of arts) {
        html += `
          <tr>
            <td>${escapeHtml(a.Articulo)}</td>
            <td>${escapeHtml(a.Descripcion)}</td>
            <td class="num">${Number(a.CostoUndUsd || 0).toFixed(4)}</td>
            <td class="num">${fmtSigned(a.TeoricoUnd)}</td>
            <td class="num">${fmtSigned(a.FisicoUnd)}</td>
            <td class="num">${fmtSigned(a.DifUnd)}</td>
            <td class="num">${fmtSigned(a.CostoTotalUsd, 2)}</td>
            <td class="num">${fmtSigned(a.DifCostoUsd, 2)}</td>
          </tr>
        `;
      }
    }
  }

  html += '</tbody></table></div>';
  host.innerHTML = html;

  host.querySelectorAll('[data-toggle]').forEach((tr) => {
    tr.onclick = () => {
      const k = tr.dataset.toggle;
      if (stateRes.collapsed.has(k)) stateRes.collapsed.delete(k);
      else stateRes.collapsed.add(k);
      renderResultados();
    };
  });
}

async function descargarSoftlandCsv(tipo) {
  if (stateRes.descargandoSoftland) return;

  const p = getPlantillaActiva();
  const b = getBodegaActiva();
  if (!p || !b) {
    alert('Selecciona una bodega (en el selector o en los chips) para descargar el CSV de Softland.');
    return;
  }

  stateRes.descargandoSoftland = true;
  const qs = new URLSearchParams({ plantilla: String(p), bodega: b, tipo });
  const url = `/api/conteo_boleta_softland.php?${qs.toString()}`;

  try {
    const res = await fetch(url, { credentials: 'same-origin' });
    if (!res.ok) {
      const txt = await res.text();
      alert(`Error ${res.status} al generar ${tipo}: ${txt.slice(0, 220)}`);
      return;
    }

    const blob = await res.blob();
    const disp = res.headers.get('Content-Disposition') || '';
    const match = disp.match(/filename="?([^"]+)"?/i);
    const filename = match ? match[1] : `softland_${tipo}_p${p}_${b}.csv`;

    const blobUrl = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = blobUrl;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    URL.revokeObjectURL(blobUrl);
  } catch (err) {
    alert(`No se pudo descargar ${tipo}: ${err?.message || 'error de red'}`);
  } finally {
    stateRes.descargandoSoftland = false;
  }
}

function exportarCsvActual() {
  const d = stateRes.data;
  if (!d) return;

  let headers = [];
  let rows = [];

  if (stateRes.vista === 'bodega') {
    headers = ['Bodega', 'Nombre', 'Teorico', 'Fisico1', 'DifUnd', 'VariacionCostoUsd'];
    rows = (d.por_bodega || []).map((r) => [r.Bodega, r.BodegaNombre, r.TeoricoUnd, r.FisicoUnd, r.DifUnd, r.VariacionCostoUsd]);
  } else if (stateRes.vista === 'proveedor') {
    headers = ['Proveedor', 'Teorico', 'Fisico1', 'DifUnd', 'VariacionCostoUsd'];
    rows = (d.por_proveedor || []).map((r) => [r.Proveedor, r.TeoricoUnd, r.FisicoUnd, r.DifUnd, r.VariacionCostoUsd]);
  } else {
    headers = ['Proveedor', 'Bodega', 'Articulo', 'Descripcion', 'CostoUndUsd', 'TeoricoUnd', 'FisicoUnd', 'DifUnd', 'CostoTotalUsd', 'DifCostoUsd'];
    rows = (d.detallado || []).map((r) => [r.Proveedor, r.Bodega, r.Articulo, r.Descripcion, r.CostoUndUsd, r.TeoricoUnd, r.FisicoUnd, r.DifUnd, r.CostoTotalUsd, r.DifCostoUsd]);
  }

  const csv = [headers, ...rows]
    .map((line) => line.map((v) => `"${String(v ?? '').replaceAll('"', '""')}"`).join(','))
    .join('\n');

  const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = `resultados_${stateRes.vista}_plantilla_${stateRes.plantilla}.csv`;
  a.click();
  URL.revokeObjectURL(url);
}