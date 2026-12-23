import { apiAuth } from './api.js';
import { guardarSesion, state } from './state.js';

export function renderLoginView(onLoginSuccess) {
  const el = document.getElementById('view-login');
  el.innerHTML = `
    <div class="login-brand">
      <img src="./icons/Logo_Farcosa.png" alt="FARCOSA" class="login-logo" />
      <div class="meta" style="margin:6px 0 0;">Inicio de sesión — Operador WMS</div>
    </div>

    <label for="loginUsuario">Usuario</label>
    <input id="loginUsuario" placeholder="Ej: DHERNANDEZ" autocomplete="username" />

    <label for="loginPin">PIN o Contraseña</label>
    <input id="loginPin" type="password" inputmode="numeric" placeholder="Ingrese su PIN" autocomplete="current-password" />

    <div id="loginError" class="error-msg"></div>
    <button id="btnLogin" class="btn-primary full-btn" type="button">INGRESAR</button>
  `;

  const submit = async () => {
    const usuario = document.getElementById('loginUsuario').value.trim().toUpperCase();
    const pin = document.getElementById('loginPin').value.trim();
    const errEl = document.getElementById('loginError');
    errEl.textContent = '';

    if (!usuario || !pin) {
      errEl.textContent = 'Ingrese usuario y PIN.';
      return;
    }

    try {
      const out = await apiAuth(usuario, pin);
      if (!out.ok) {
        errEl.textContent = out.error || 'Credenciales inválidas.';
        return;
      }
      guardarSesion(out.user);
      document.getElementById('loginPin').value = '';
      await onLoginSuccess();
    } catch (err) {
      errEl.textContent = err?.message || 'No se pudo conectar con api/auth_pwa.php.';
    }
  };

  document.getElementById('btnLogin').onclick = submit;
  document.getElementById('loginPin').addEventListener('keydown', (e) => {
    if (e.key === 'Enter') submit();
  });
}

export function aplicarSesionUI(onLogoutReset) {
  const logueado = !!state.sesion?.usuario;
  document.body.classList.toggle('is-auth', logueado);

  const loginEl = document.getElementById('view-login');
  const wsEl = document.getElementById('appWorkspace');
  const navEl = document.querySelector('.nav-tabs');
  const logoutEl = document.getElementById('btnLogout');

  if (loginEl) loginEl.style.display = logueado ? 'none' : 'block';
  if (wsEl) wsEl.style.display = logueado ? 'block' : 'none';
  if (navEl) navEl.style.display = logueado ? 'flex' : 'none';
  if (logoutEl) logoutEl.style.display = logueado ? 'inline-flex' : 'none';

  if (!logueado) {
    ['plantilla', 'conteo', 'registros'].forEach((k) => {
      const viewEl = document.getElementById(`view-${k}`);
      if (viewEl) viewEl.style.display = 'none';
    });
    return;
  }

  const cfgUsuario = document.getElementById('cfgUsuario');
  if (cfgUsuario) {
    cfgUsuario.value = state.sesion.usuario;
    cfgUsuario.readOnly = true;
  }
  if (onLogoutReset) onLogoutReset();
}