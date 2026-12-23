import { aplicarSesionUI, renderLoginView } from './auth.js';
import { guardarSesion, state } from './state.js';
import { initPlantilla, cargarPlantillas, actualizarHeaderConteo } from './plantilla.js';
import { initConteo } from './conteo.js';
import { initRegistros, renderRegistros, cargarRegistrosSQL, sincronizarCola } from './registros.js';

const ICON_ONLINE_SVG = `
  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <circle cx="12" cy="12" r="9"></circle>
    <path d="m8.5 12.5 2.3 2.3 4.7-5.1"></path>
  </svg>
`;

const ICON_OFFLINE_SVG = `
  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <circle cx="12" cy="12" r="9"></circle>
    <path d="m15 9-6 6"></path>
    <path d="m9 9 6 6"></path>
  </svg>
`;

function sincronizarEstadoSesionUI() {
  const autenticado = Boolean(state.sesion?.usuario);
  document.body.classList.toggle('is-auth', autenticado);

  const loginEl = document.getElementById('view-login');
  const wsEl = document.getElementById('appWorkspace');

  if (autenticado) {
    if (loginEl) loginEl.style.display = 'none';
    if (wsEl) wsEl.style.display = 'block';
  } else {
    if (wsEl) wsEl.style.display = 'none';
    if (loginEl) loginEl.style.display = 'block';
  }
}

function setView(v) {
  sincronizarEstadoSesionUI();
  if (!state.sesion?.usuario) return;

  ['plantilla', 'conteo', 'registros'].forEach((k) => {
    const el = document.getElementById(`view-${k}`);
    if (el) el.style.display = k === v ? 'block' : 'none';
  });
  document.querySelectorAll('.top-nav button').forEach((b) => {
    b.classList.toggle('active', b.dataset.view === v);
  });
  if (v === 'registros') {
    renderRegistros();
    cargarRegistrosSQL(true).catch(() => {});
  }
}

export function actualizarEstadoRed() {
  sincronizarEstadoSesionUI();
  const online = navigator.onLine;
  const pill = document.getElementById('netStatus');
  const pendientes = (state.registros || []).filter((r) => !r.synced).length;
  const syncBtn = document.getElementById('btnSync');

  if (pill) {
    pill.innerHTML = online ? ICON_ONLINE_SVG : ICON_OFFLINE_SVG;
    pill.className = `status-icon ${online ? 'online' : 'offline'}`;
    pill.title = online ? 'Estado de red: Online' : 'Estado de red: Offline';
    pill.setAttribute('aria-label', pill.title);
  }

  const pendingEl = document.getElementById('pendingCount');
  if (pendingEl) pendingEl.textContent = String(pendientes);
  if (syncBtn) {
    syncBtn.classList.toggle('has-pending', pendientes > 0);
    syncBtn.title = `Sincronizar pendientes (${pendientes})`;
  }
}

async function arrancarAutenticado() {
  try {
    aplicarSesionUI(() => setView('plantilla'));
  } catch (err) {
    console.warn('aplicarSesionUI warning:', err);
  }
  sincronizarEstadoSesionUI();
  setView('plantilla');

  try {
    await cargarPlantillas();
    actualizarHeaderConteo();
    await cargarRegistrosSQL(true);
  } catch (err) {
    console.warn('Error cargando datos iniciales:', err);
  }
}

initPlantilla(
  () => {
    actualizarHeaderConteo();
    setView('conteo');
  },
  () => cargarRegistrosSQL(true).catch(() => {})
);
initConteo(actualizarEstadoRed);
initRegistros({
  onEditar: () => setView('conteo'),
  onEstadoChange: actualizarEstadoRed
});

renderLoginView(arrancarAutenticado);

document.querySelectorAll('.top-nav button').forEach((b) => {
  b.addEventListener('click', () => setView(b.dataset.view));
});
document.getElementById('btnSync')?.addEventListener('click', sincronizarCola);
document.getElementById('btnLogout')?.addEventListener('click', () => {
  if (!confirm('¿Cerrar sesión del operador en este equipo?')) return;
  guardarSesion(null);
  try {
    aplicarSesionUI();
  } catch {}
  sincronizarEstadoSesionUI();
});

window.addEventListener('online', () => {
  actualizarEstadoRed();
  if (state.sesion?.usuario) cargarRegistrosSQL(true).catch(() => {});
});
window.addEventListener('offline', actualizarEstadoRed);

try {
  aplicarSesionUI(() => setView('plantilla'));
} catch {}
sincronizarEstadoSesionUI();

if (state.sesion?.usuario) {
  setView('plantilla');
  cargarPlantillas()
    .then(async () => {
      actualizarHeaderConteo();
      await cargarRegistrosSQL(true);
    })
    .catch(() => {});
}
actualizarEstadoRed();

if ('serviceWorker' in navigator) {
  navigator.serviceWorker.register('./sw.js').catch(() => {});
}