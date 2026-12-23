<?php
declare(strict_types=1);

require_once __DIR__ . '/../Config/db.php';
require_once __DIR__ . '/../Auth/Auth.php';

final class PermisosController
{
    public static function handle(): void
    {
        Auth::requirePermission('PERMISOS.GESTIONAR');

        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        $pdo = db();
        $mensaje = null;
        $error = null;

        $roles = $pdo->query("
            SELECT RoleId, Codigo, Nombre, Activo
            FROM dbo.Roles
            ORDER BY CASE WHEN Codigo = 'ADMIN' THEN 0 ELSE 1 END, Nombre ASC
        ")->fetchAll();

        $usuarios = $pdo->query("
            SELECT UsuarioId, Usuario, NombreCompleto, Activo
            FROM dbo.UsuariosApp
            ORDER BY Usuario ASC
        ")->fetchAll();

        $permisos = $pdo->query("
            SELECT PermisoId, Clave, Modulo, Descripcion
            FROM dbo.Permisos
            ORDER BY Modulo ASC, Clave ASC
        ")->fetchAll();

        $selectedRoleId    = isset($_REQUEST['role_id']) && (int) $_REQUEST['role_id'] > 0 ? (int) $_REQUEST['role_id'] : (int) ($roles[0]['RoleId'] ?? 0);
        $selectedUsuarioId = isset($_REQUEST['usuario_id']) && (int) $_REQUEST['usuario_id'] > 0 ? (int) $_REQUEST['usuario_id'] : (int) ($usuarios[0]['UsuarioId'] ?? 0);
        $tabActiva         = ($_REQUEST['tab'] ?? 'rol') === 'usuario' ? 'usuario' : 'rol';

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $token = $_POST['csrf_token'] ?? '';
            if (!hash_equals($_SESSION['csrf_token'], $token)) {
                $error = 'Token CSRF inválido. Recarga la página e intenta de nuevo.';
            } else {
                $accion = $_POST['accion'] ?? '';
                try {
                    $pdo->beginTransaction();

                    if ($accion === 'guardar_rol') {
                        $roleId = (int) ($_POST['role_id'] ?? 0);
                        $selectedRoleId = $roleId;
                        $tabActiva = 'rol';
                        $ids = array_map('intval', $_POST['permisos'] ?? []);

                        $pdo->prepare("DELETE FROM dbo.RolPermisos WHERE RoleId = :role_id")
                            ->execute([':role_id' => $roleId]);

                        if ($ids !== []) {
                            $stmtIns = $pdo->prepare("INSERT INTO dbo.RolPermisos (RoleId, PermisoId) VALUES (:role_id, :permiso_id)");
                            foreach (array_unique($ids) as $pid) {
                                if ($pid > 0) {
                                    $stmtIns->execute([':role_id' => $roleId, ':permiso_id' => $pid]);
                                }
                            }
                        }
                        $mensaje = 'Permisos del rol guardados correctamente.';
                    } elseif ($accion === 'guardar_usuario') {
                        $usuarioId = (int) ($_POST['usuario_id'] ?? 0);
                        $selectedUsuarioId = $usuarioId;
                        $tabActiva = 'usuario';
                        $overrides = $_POST['override'] ?? [];

                        $pdo->prepare("DELETE FROM dbo.UsuarioPermisos WHERE UsuarioId = :usuario_id")
                            ->execute([':usuario_id' => $usuarioId]);

                        if (is_array($overrides)) {
                            $stmtIns = $pdo->prepare("
                                INSERT INTO dbo.UsuarioPermisos (UsuarioId, PermisoId, Permitido)
                                VALUES (:usuario_id, :permiso_id, :permitido)
                            ");
                            foreach ($overrides as $pidRaw => $val) {
                                $pid = (int) $pidRaw;
                                if ($pid <= 0) {
                                    continue;
                                }
                                if ($val === '1' || $val === '0') {
                                    $stmtIns->execute([
                                        ':usuario_id' => $usuarioId,
                                        ':permiso_id' => $pid,
                                        ':permitido'  => (int) $val,
                                    ]);
                                }
                            }
                        }
                        $mensaje = 'Excepciones de usuario guardadas correctamente.';
                    }

                    $pdo->commit();
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $error = 'Error al guardar permisos: ' . $e->getMessage();
                }
            }
        }

        $stmtRolPerm = $pdo->prepare("SELECT PermisoId FROM dbo.RolPermisos WHERE RoleId = :role_id");
        $stmtRolPerm->execute([':role_id' => $selectedRoleId]);
        $rolPermisosIds = array_map('intval', $stmtRolPerm->fetchAll(PDO::FETCH_COLUMN));

        $stmtUsrPerm = $pdo->prepare("SELECT PermisoId, Permitido FROM dbo.UsuarioPermisos WHERE UsuarioId = :usuario_id");
        $stmtUsrPerm->execute([':usuario_id' => $selectedUsuarioId]);
        $usuarioOverrides = [];
        foreach ($stmtUsrPerm->fetchAll() as $row) {
            $usuarioOverrides[(int) $row['PermisoId']] = (int) $row['Permitido'];
        }

        $csrfToken = $_SESSION['csrf_token'];
        $title = 'Permisos y Accesos — FARCOSA WMS';
        require __DIR__ . '/../Views/permisos.php';
    }
}