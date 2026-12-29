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
  tree: (params) => fetchJsonSafe(`/api/conteo_tree.php?${new URLSearchParams(params)}`),
  detalle: (params) => fetchJsonSafe(`/api/conteo_detalle.php?${new URLSearchParams(params)}`),
  guardar: (payload) =>
    fetchJsonSafe('/api/conteo_editar.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    })
};

const stateMonitor = {
  plantilla: 0,
  bodega: '',
  rack: '',
  cruce: 'TODOS',
  q: '',
  soloDif: false,
  rol: 'SUPERVISOR',
  catalogosCargados: false,
  expandidos: new Set(),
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

function badgeCruce(dif, tieneTeorico, tieneConteo) {
  const d = Number(dif || 0);
  if (tieneConteo && !tieneTeorico) return '<span class="badge warn">NO_EN_TEORICO</span>';
  if (tieneTeorico && !tieneConteo) return '<span class="badge danger">NO_CONTADO</span>';
  if (d > 0) return `<span class="badge ok">+${fmtNum(d)}</span>`;
  if (d < 0) return `<span class="badge danger">${fmtNum(d)}</span>`;
  return '<span class="badge">CUADRADO</span>';
}

export async function initConteoMonitor(containerId = 'conteo-monitor-app', opts = {}) {
  const host = document.getElementById(containerId);
  if (!host) return;

  stateMonitor.plantilla = Number(opts.plantilla || 0);
  stateMonitor.bodega = String(opts.bodega || '').toUpperCase();
  stateMonitor.rol = String(opts.rol || 'SUPERVISOR').toUpperCase();

  ['fPlantilla', 'fBodega', 'fCruce'].forEach((id) => {
    const el = document.getElementById(id);
    if (el) {
      el.onchange = () => {
        stateMonitor.expandidos.clear();
        cargarNivel1();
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
      el.oninput = () => {
        clearTimeout(stateMonitor.debounceTimer);
        stateMonitor.debounceTimer = setTimeout(() => cargarNivel1(), 220);
      };
    }
  });

  document.getElementById('btnRefrescar')?.addEventListener('click', () => cargarNivel1());
  document.getElementById('btnExportCsv')?.addEventListener('click', () => exportarCsvBodega());
  document.getElementById('btnBoleta')?.addEventListener('click', abrirBoletaImprimible);

  host.innerHTML = '';
  await cargarNivel1();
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
    if (plantillaActiva > 0) {
      selPlantilla.value = String(plantillaActiva);
    }
  }

  const selBodega = document.getElementById('fBodega');
  if (selBodega && Array.isArray(catalogos?.bodegas) && !stateMonitor.catalogosCargados) {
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
  }

  stateMonitor.catalogosCargados = true;
}

function leerFiltros() {
  const pVal = document.getElementById('fPlantilla')?.value;
  stateMonitor.plantilla = pVal ? Number(pVal) : stateMonitor.plantilla;
  stateMonitor.bodega = String(document.getElementById('fBodega')?.value || '').trim().toUpperCase();
  stateMonitor.rack = String(document.getElementById('fRack')?.value || '').trim().toUpperCase();
  stateMonitor.cruce = String(document.getElementById('fCruce')?.value || 'TODOS');
  stateMonitor.q = String(document.getElementById('fBuscar')?.value || '').trim();
  stateMonitor.soloDif = Boolean(document.getElementById('fSoloDif')?.checked);

  return {
    plantilla: stateMonitor.plantilla,
    bodega: stateMonitor.bodega,
    rack: stateMonitor.rack,
    cruce: stateMonitor.cruce,
    q: stateMonitor.q,
    soloDif: stateMonitor.soloDif
  };
}

async function cargarNivel1() {
  const filtros = leerFiltros();
  const metaEl = document.getElementById('monitorMeta');
  if (metaEl) metaEl.textContent = 'Consultando SQL Server...';

  const queryParams = {
    bodega: filtros.bodega,
    rack: filtros.rack,
    cruce: filtros.cruce,
    q: filtros.q,
    level: 'bodega',
    include_analytics: '1'
  };
  if (filtros.plantilla > 0) {
    queryParams.plantilla = String(filtros.plantilla);
  }

  const data = await API.tree(queryParams);
  const body = document.getElementById('monitorBody');

  if (!data?.ok) {
    if (metaEl) metaEl.textContent = 'Error al cargar datos';
    if (body) {
      body.innerHTML = `<tr><td colspan="11" class="error-msg">${escapeHtml(data?.error || 'Error al cargar bodegas.')}</td></tr>`;
    }
    return;
  }

  const plantillaResuelta = Number(data.meta?.idNo_Referencia || filtros.plantilla || 0);
  stateMonitor.plantilla = plantillaResuelta;
  poblarCatalogos(data.catalogos || {}, plantillaResuelta);

  renderMeta(data.meta || {});
  renderKpis(data.kpis || {});
  renderAnalytics(data.kpis || {}, data.analytics || {});

  const bodegas = data.rows || [];
  body.innerHTML =
    bodegas
      .map((b) => {
        const key = `L1:${b.Bodega}`;
        const nTeor = Number(b.N_Teoricos || 0);
        const nCont = Number(b.n_Contados || 0);
        const pct = nTeor > 0 ? Math.round((nCont / nTeor) * 100) : 0;
        const open = stateMonitor.expandidos.has(key);
        return `
          <tr class="lvl-1" data-key="${escapeHtml(key)}" data-level="bodega" data-bodega="${escapeHtml(b.Bodega)}">
            <td>
              <button class="tgl" type="button">${open ? '▾' : '▸'}</button>
              <strong>${escapeHtml(b.Bodega)}</strong>
              <span class="muted">${escapeHtml(b.BodegaNombre || '')} · Fuera corte: ${Number(b.FueraCorte_Arts || 0)}</span>
            </td>
            <td>${nCont}/${nTeor} (${pct}%)</td>
            <td>${fmtNum(b.TeoricoUnd)}</td>
            <td>${fmtNum(b.Conteo1)}</td>
            <td>${fmtNum(b.Conteo2)}</td>
            <td>${fmtNum(b.Conteo3)}</td>
            <td><strong>${fmtNum(b.FisicoUnd)}</strong></td>
            <td>${badgeCruce(b.DifUnd, nTeor > 0, Number(b.FisicoUnd || 0) > 0)}</td>
            <td>$${fmtUsd(b.DifCostoUSD)}</td>
            <td>${fmtNum(b.DeltaC2_C1)}</td>
            <td><button class="btn-mini" type="button" data-export-bod="${escapeHtml(b.Bodega)}">CSV</button></td>
          </tr>
          <tr class="children-row ${open ? '' : 'hidden'}" id="children-${escapeHtml(key)}">
            <td colspan="11"><div class="nested-box" id="box-${escapeHtml(key)}">Cargando racks...</div></td>
          </tr>
        `;
      })
      .join('') || '<tr><td colspan="11" class="muted">Sin datos para el filtro actual.</td></tr>';

  bindExpandEvents();
  for (const key of stateMonitor.expandidos) {
    const tr = body.querySelector(`tr[data-key="${CSS.escape(key)}"]`);
    if (tr) await expandirFila(tr, true);
  }
}

function renderMeta(meta) {
  const el = document.getElementById('monitorMeta');
  if (!el) return;
  const serieTxt = meta.track_series ? 'Series: ACTIVO' : 'Series: OMITIDO (Consumo)';
  const venceTxt = meta.track_vence ? 'Vence: VALIDADO' : 'Vence: NO BLOQUEANTE';
  el.textContent = `#${Number(meta.idNo_Referencia || 0)} · ${meta.descripcion || 'Plantilla'} · División ${meta.division || 'CONSUMO'} · ${serieTxt} · ${venceTxt}`;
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

function bindExpandEvents() {
  document.querySelectorAll('#monitorBody tr[data-key] .tgl').forEach((btn) => {
    btn.onclick = (e) => {
      e.stopPropagation();
      expandirFila(btn.closest('tr'));
    };
  });
  document.querySelectorAll('[data-export-bod]').forEach((btn) => {
    btn.onclick = (e) => {
      e.stopPropagation();
      exportarCsvBodega(btn.dataset.exportBod);
    };
  });
}

async function expandirFila(tr, forceReload = false) {
  const key = tr.dataset.key;
  const level = tr.dataset.level;
  const childTr = document.getElementById(`children-${key}`);
  const box = document.getElementById(`box-${key}`);
  const tgl = tr.querySelector('.tgl');
  if (!childTr || !box) return;

  if (!forceReload && stateMonitor.expandidos.has(key)) {
    stateMonitor.expandidos.delete(key);
    childTr.classList.add('hidden');
    if (tgl) tgl.textContent = '▸';
    return;
  }

  stateMonitor.expandidos.add(key);
  childTr.classList.remove('hidden');
  if (tgl) tgl.textContent = '▾';
  box.innerHTML = '<div class="muted">Cargando...</div>';

  const base = leerFiltros();
  if (level === 'bodega') {
    const res = await API.tree({
      plantilla: base.plantilla,
      bodega: tr.dataset.bodega,
      rack: base.rack,
      cruce: base.cruce,
      q: base.q,
      level: 'rack'
    });
    if (!res?.ok) {
      box.innerHTML = `<div class="error-msg">${escapeHtml(res?.error || 'Error al cargar racks.')}</div>`;
      return;
    }
    box.innerHTML = renderSubTabla(res.rows || [], 'rack', tr.dataset.bodega);
  } else if (level === 'rack') {
    const res = await API.tree({
      plantilla: base.plantilla,
      bodega: tr.dataset.bodega,
      rack: tr.dataset.rack,
      ubicacion: tr.dataset.ubicacion || '',
      cruce: base.cruce,
      q: base.q,
      level: 'articulo'
    });
    if (!res?.ok) {
      box.innerHTML = `<div class="error-msg">${escapeHtml(res?.error || 'Error al cargar artículos.')}</div>`;
      return;
    }
    box.innerHTML = renderSubTabla(res.rows || [], 'articulo', tr.dataset.bodega, tr.dataset.rack);
  } else if (level === 'articulo') {
    const res = await API.detalle({
      plantilla: base.plantilla,
      bodega: tr.dataset.bodega,
      rack: tr.dataset.rack,
      ubicacion: tr.dataset.ubicacion,
      articulo: tr.dataset.articulo,
      lote: tr.dataset.lote
    });
    if (!res?.ok) {
      box.innerHTML = `<div class="error-msg">${escapeHtml(res?.error || 'Error al cargar registros atómicos.')}</div>`;
      return;
    }
    box.innerHTML = renderDetalleAtomico(res.rows || []);
    bindAccionesAtomicas(box);
  }

  box.querySelectorAll('tr[data-key] .tgl').forEach((btn) => {
    btn.onclick = (e) => {
      e.stopPropagation();
      expandirFila(btn.closest('tr'));
    };
  });
}

function renderSubTabla(rows, nextLevel, bodega, rack = '') {
  if (!Array.isArray(rows) || rows.length === 0) {
    return '<div class="muted">Sin registros en este nivel.</div>';
  }
  return `
    <table class="sub-table">
      <tbody>
        ${rows
          .map((r) => {
            const bod = String(r.Bodega || bodega || '').toUpperCase();
            const rck = String(r.Rack || rack || 'SIN_RACK').toUpperCase();
            const ubi = String(r.Ubicacion || 'SIN_UBIC').toUpperCase();
            const rutaBru = `${bod}-${rck}-${ubi}`;
            const label =
              nextLevel === 'rack'
                ? `Rack: <strong>${escapeHtml(rck)}</strong>`
                : `<strong>${escapeHtml(r.Articulo)}</strong> · ${escapeHtml(r.NArticulo || '')} <span class="muted">[${escapeHtml(rutaBru)} · Lote ${escapeHtml(r.Lote || 'ND')}]</span>`;
            const key =
              nextLevel === 'rack'
                ? `L2:${bod}-${rck}`
                : `L3:${rutaBru}:${r.Articulo}:${r.Lote || 'ND'}`;
            const open = stateMonitor.expandidos.has(key);
            const nTeor = Number(r.N_Teoricos ?? r.TeoricoUnd ?? 0);
            const nCont = Number(r.n_Contados ?? 0);
            return `
              <tr class="lvl-${nextLevel === 'rack' ? 2 : 3}" data-key="${escapeHtml(key)}" data-level="${nextLevel}"
                  data-bodega="${escapeHtml(bod)}" data-rack="${escapeHtml(rck)}" data-ubicacion="${escapeHtml(ubi)}"
                  data-articulo="${escapeHtml(r.Articulo || '')}" data-lote="${escapeHtml(r.Lote || 'ND')}">
                <td><button class="tgl" type="button">${open ? '▾' : '▸'}</button> ${label}</td>
                <td>${nextLevel === 'rack' ? `${nCont}/${nTeor}` : badgeCruce(r.DifUnd, Number(r.TeoricoUnd || 0) > 0, Number(r.FisicoUnd || 0) > 0)}</td>
                <td>${fmtNum(r.TeoricoUnd)}</td>
                <td>${fmtNum(r.Conteo1)}</td>
                <td>${fmtNum(r.Conteo2)}</td>
                <td>${fmtNum(r.Conteo3)}</td>
                <td><strong>${fmtNum(r.FisicoUnd)}</strong></td>
                <td>${fmtNum(r.DifUnd)}</td>
                <td>$${fmtUsd(r.DifCostoUSD)}</td>
                <td>${fmtNum(r.DeltaC2_C1)}</td>
                <td>—</td>
              </tr>
              <tr class="children-row ${open ? '' : 'hidden'}" id="children-${escapeHtml(key)}">
                <td colspan="11"><div class="nested-box" id="box-${escapeHtml(key)}">Cargando...</div></td>
              </tr>
            `;
          })
          .join('')}
      </tbody>
    </table>
  `;
}

function renderDetalleAtomico(rows) {
  if (!Array.isArray(rows) || rows.length === 0) {
    return '<div class="muted">Sin registros atómicos para este artículo.</div>';
  }
  return `
    <table class="atom-table">
      <thead>
        <tr>
          <th>#NoReg</th><th>UUID</th><th>Usuario</th><th>FechaHora</th>
          <th>Bodega-Rack-Ubicación</th><th>Lote</th><th>Ronda</th>
          <th>Cantidad</th><th>Estado</th><th>Nota</th><th>Acciones</th>
        </tr>
      </thead>
      <tbody>
        ${rows
          .map((d) => {
            const payload = encodeURIComponent(JSON.stringify(d));
            const noReg = Number(d.NoReg ?? d.idNo_general ?? 0);
            const uuid = String(d.clientUuid ?? d.ClientUuid ?? '');
            const usr = String(d.Usuario1 ?? d.Createby ?? '-');
            const estado = String(d.Estado ?? d.EstadoRegistro ?? 'ACTIVO');
            const ruta = `${d.Bodega || ''}-${d.Rack || 'SIN_RACK'}-${d.Ubicacion || d.LocalizacionNombre || 'SIN_UBIC'}`;
            return `
              <tr class="${estado === 'ANULADO' ? 'row-void' : ''}">
                <td>#${noReg}</td>
                <td class="mono">${escapeHtml(uuid.slice(0, 8))}</td>
                <td>${escapeHtml(usr)}</td>
                <td>${escapeHtml(d.FechaHora || '-')}</td>
                <td>${escapeHtml(ruta)}</td>
                <td>${escapeHtml(d.Lote || 'ND')}</td>
                <td>C${Number(d.Conteo || 1)}</td>
                <td><strong>${fmtNum(d.Cantidad)}</strong></td>
                <td>${escapeHtml(estado)}</td>
                <td>${escapeHtml(d.Nota || d.MotivoAnulacion || '')}</td>
                <td>
                  ${
                    estado !== 'ANULADO'
                      ? `<button class="btn-mini" type="button" data-edit="${payload}">Editar</button>
                         <button class="btn-mini danger" type="button" data-void="${noReg}">Anular</button>`
                      : '<span class="muted">Anulado</span>'
                  }
                </td>
              </tr>
            `;
          })
          .join('')}
      </tbody>
    </table>
  `;
}

function bindAccionesAtomicas(box) {
  box.querySelectorAll('[data-edit]').forEach((btn) => {
    btn.onclick = () => abrirEditor(JSON.parse(decodeURIComponent(btn.dataset.edit)));
  });
  box.querySelectorAll('[data-void]').forEach((btn) => {
    btn.onclick = async () => {
      const motivo = prompt('Motivo de anulación (obligatorio):');
      if (!motivo || !motivo.trim()) return;
      const out = await API.guardar({
        modo: 'ANULAR',
        noReg: Number(btn.dataset.void),
        rol: stateMonitor.rol,
        motivo: motivo.trim()
      });
      if (!out?.ok) return alert(out?.error || 'No se pudo anular.');
      await cargarNivel1();
    };
  });
}

function abrirEditor(d) {
  const drawer = document.getElementById('editorDrawer');
  const noReg = Number(d.NoReg ?? d.idNo_general ?? 0);
  const ubic = String(d.Ubicacion ?? d.LocalizacionNombre ?? '');
  drawer.classList.remove('hidden');
  drawer.innerHTML = `
    <div class="drawer-card">
      <h3>Editar registro #${noReg} (${escapeHtml(d.Articulo)})</h3>
      <label>Rack <input id="edRack" value="${escapeHtml(d.Rack || '')}" /></label>
      <label>Ubicación (LocalizacionNombre) <input id="edUbic" value="${escapeHtml(ubic)}" required /></label>
      <label>Lote <input id="edLote" value="${escapeHtml(d.Lote || 'ND')}" /></label>
      <div class="grid-3">
        <label>Ronda (Conteo)
          <select id="edConteo">
            <option value="1" ${Number(d.Conteo) === 1 ? 'selected' : ''}>Conteo 1</option>
            <option value="2" ${Number(d.Conteo) === 2 ? 'selected' : ''}>Conteo 2</option>
            <option value="3" ${Number(d.Conteo) === 3 ? 'selected' : ''}>Conteo 3</option>
          </select>
        </label>
        <label style="grid-column: span 2;">Cantidad
          <input id="edCant" type="number" step="any" value="${d.Cantidad ?? 0}" />
        </label>
      </div>
      <label>Nota / Motivo (obligatorio) <textarea id="edNota" required>${escapeHtml(d.Nota || '')}</textarea></label>
      <div class="drawer-actions">
        <button id="btnGuardarEd" class="btn" type="button">Guardar en SQL</button>
        <button id="btnCerrarEd" class="btn-outline" type="button">Cancelar</button>
      </div>
    </div>
  `;

  document.getElementById('btnCerrarEd').onclick = () => drawer.classList.add('hidden');
  document.getElementById('btnGuardarEd').onclick = async () => {
    const nota = document.getElementById('edNota').value.trim();
    const ubicacion = document.getElementById('edUbic').value.trim().toUpperCase();
    if (!ubicacion) return alert('La ubicación es obligatoria.');
    if (!nota) return alert('La nota o motivo es obligatoria.');

    const out = await API.guardar({
      modo: 'EDITAR',
      noReg,
      rol: stateMonitor.rol,
      rack: document.getElementById('edRack').value.trim().toUpperCase(),
      ubicacion,
      lote: (document.getElementById('edLote').value.trim() || 'ND').toUpperCase(),
      conteo: Number(document.getElementById('edConteo').value || 1),
      cantidad: Number(document.getElementById('edCant').value || 0),
      nota
    });

    if (!out?.ok) return alert(out?.error || 'Error al guardar.');
    drawer.classList.add('hidden');
    await cargarNivel1();
  };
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

function abrirBoletaImprimible() {
  const f = leerFiltros();
  const qs = new URLSearchParams({
    r: 'conteo_boleta',
    plantilla: String(f.plantilla),
    bodega: f.bodega || ''
  });
  window.open(`/?${qs.toString()}`, '_blank');
}