<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Config/db.php';
require_once __DIR__ . '/../src/Auth/Auth.php';
require_once __DIR__ . '/../src/Controllers/BodegasController.php';

Auth::start();

$route = $_GET['r'] ?? (Auth::user() ? 'home' : 'login');

switch ($route) {
    case 'login':
        if (Auth::user() !== null) {
            header('Location: /?r=home');
            exit;
        }

        $error = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $usuario  = strtoupper(trim((string) ($_POST['usuario'] ?? '')));
            $password = (string) ($_POST['password'] ?? '');

            if ($usuario === '' || $password === '') {
                $error = 'Ingresa usuario y contraseña.';
            } else {
                try {
                    $pdo = db();
                    $stmt = $pdo->prepare("
                        SELECT u.UsuarioId, u.RoleId, u.Usuario, u.NombreCompleto,
                               u.PasswordHash, u.BodegaDefault, u.Activo,
                               r.Codigo AS Rol
                        FROM dbo.UsuariosApp u
                        INNER JOIN dbo.Roles r ON r.RoleId = u.RoleId
                        WHERE u.Usuario = :usuario
                    ");
                    $stmt->execute([':usuario' => $usuario]);
                    $row = $stmt->fetch();

                    if (!$row || (int) $row['Activo'] !== 1) {
                        $error = 'Usuario no encontrado o inactivo.';
                    } elseif (!password_verify($password, (string) $row['PasswordHash'])) {
                        $error = 'Contraseña incorrecta.';
                    } else {
                        $pdo->prepare("UPDATE dbo.UsuariosApp SET UltimoAcceso = SYSDATETIME() WHERE UsuarioId = :id")
                            ->execute([':id' => $row['UsuarioId']]);

                        Auth::login($row);
                        header('Location: /?r=home');
                        exit;
                    }
                } catch (Throwable $e) {
                    $error = 'Error de conexión: ' . $e->getMessage();
                }
            }
        }

        require __DIR__ . '/../src/Views/login.php';
        break;

    case 'logout':
        Auth::logout();
        header('Location: /?r=login');
        exit;

    case 'roles':
        require_once __DIR__ . '/../src/Controllers/RolesController.php';
        RolesController::handle();
        break;

    case 'usuarios':
        require_once __DIR__ . '/../src/Controllers/UsuariosController.php';
        UsuariosController::handle();
        break;

    case 'permisos':
        require_once __DIR__ . '/../src/Controllers/PermisosController.php';
        PermisosController::handle();
        break;

    case 'articulos':
        require_once __DIR__ . '/../src/Controllers/ArticulosController.php';
        ArticulosController::handle();
        break;

    case 'bodegas':
    case 'ubicaciones':
        BodegasController::handle();
        break;

    case 'plantillas':
        require_once __DIR__ . '/../src/Controllers/PlantillasController.php';
        PlantillasController::handle();
        break;

    case 'conteo':
        Auth::requireLogin();
        $title = 'Monitor de Conteo Físico — FARCOSA WMS';
        ob_start();
        require __DIR__ . '/../src/Views/conteo_monitor.php';
        $contenido = ob_get_clean();
        $content = $contenido;
        require __DIR__ . '/../src/Views/layout.php';
        break;

    case 'conteo_resultados':
        Auth::requireLogin();
        $title = 'Resultados de Toma Física — FARCOSA WMS';
        ob_start();
        require __DIR__ . '/../src/Views/conteo_resultados.php';
        $contenido = ob_get_clean();
        $content = $contenido;
        require __DIR__ . '/../src/Views/layout.php';
        break;

    case 'conteo_boleta':
        Auth::requireLogin();
        $title = 'Boleta de Conteo Físico — FARCOSA WMS';
        $boletaView = __DIR__ . '/../src/Views/conteo_boleta.php';
        if (is_file($boletaView)) {
            require $boletaView;
        } else {
            ob_start();
            ?>
            <div class="wms-card p-4">
              <h4 class="fw-bold mb-1">Boleta Softland ERP en preparación</h4>
              <div class="text-muted small mb-3">
                La vista imprimible <code>src/Views/conteo_boleta.php</code> aún no está creada.
              </div>
              <a href="/?r=conteo" class="btn btn-primary btn-sm">Volver al Monitor de Conteo</a>
            </div>
            <?php
            $contenido = ob_get_clean();
            $content = $contenido;
            require __DIR__ . '/../src/Views/layout.php';
        }
        break;

        case 'conteo_acta':
        Auth::requireLogin();
        $title = 'Acta de Levantamiento Físico — FARCOSA WMS';
        $actaView = __DIR__ . '/../src/Views/conteo_acta.php';
        if (is_file($actaView)) {
            require $actaView;
        } else {
            ob_start();
            ?>
            <div class="wms-card p-4">
              <h4 class="fw-bold mb-1">Acta de Levantamiento Físico en preparación</h4>
              <div class="text-muted small mb-3">
                La vista imprimible <code>src/Views/conteo_acta.php</code> aún no está creada.
              </div>
              <a href="/?r=conteo" class="btn btn-primary btn-sm">Volver al Monitor de Conteo</a>
            </div>
            <?php
            $contenido = ob_get_clean();
            $content = $contenido;
            require __DIR__ . '/../src/Views/layout.php';
        }
        break;
    case 'dashboard':
    case 'home':
        Auth::requireLogin();
        Auth::requirePermission('HOME.VER');
        $title = 'Inicio — FARCOSA WMS';
        ob_start();
        require __DIR__ . '/../src/Views/home.php';
        $contenido = ob_get_clean();
        $content = $contenido;
        require __DIR__ . '/../src/Views/layout.php';
        break;

    default:
        Auth::requireLogin();
        $title = 'Módulo en desarrollo — FARCOSA WMS';
        ob_start();
        ?>
        <div class="wms-card p-4">
          <h4 class="fw-bold mb-1">Módulo en construcción</h4>
          <div class="text-muted small mb-3">
            La ruta <code><?= htmlspecialchars((string) $route, ENT_QUOTES, 'UTF-8') ?></code> aún no tiene controlador asignado.
          </div>
          <a href="/?r=home" class="btn btn-primary btn-sm">
            <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Volver a Inicio
          </a>
        </div>
        <?php
        $contenido = ob_get_clean();
        $content = $contenido;
        require __DIR__ . '/../src/Views/layout.php';
        break;
}