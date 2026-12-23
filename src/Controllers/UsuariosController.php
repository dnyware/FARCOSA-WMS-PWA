<?php
declare(strict_types=1);

require_once __DIR__ . '/../Config/db.php';
require_once __DIR__ . '/../Auth/Auth.php';

final class UsuariosController
{
    public static function handle(): void
    {
        Auth::requireLogin();
        $uActual = Auth::user();
        $rolActual = strtoupper((string) ($uActual['Rol'] ?? ''));

        if ($rolActual !== 'ADMIN' && !Auth::can('USUARIOS.VER') && !Auth::can('USUARIOS.GESTIONAR')) {
            http_response_code(403);
            exit('Acceso denegado.');
        }

        $puedeGestionar = ($rolActual === 'ADMIN') || Auth::can('USUARIOS.GESTIONAR');

        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        $pdo = db();
        $mensaje = null;
        $error = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!$puedeGestionar) {
                $error = 'No tienes permiso para modificar usuarios.';
            } else {
                $token = $_POST['csrf_token'] ?? '';
                if (!hash_equals($_SESSION['csrf_token'], $token)) {
                    $error = 'Token CSRF inválido. Recarga la página e intenta de nuevo.';
                } else {
                    $accion = $_POST['accion'] ?? '';

                    try {
                        if ($accion === 'guardar') {
                            $usuarioId      = isset($_POST['usuario_id']) && $_POST['usuario_id'] !== '' ? (int) $_POST['usuario_id'] : 0;
                            $roleId         = (int) ($_POST['role_id'] ?? 0);
                            $usuario        = strtoupper(trim($_POST['usuario'] ?? ''));
                            $nombreCompleto = trim($_POST['nombre_completo'] ?? '');
                            $correo         = trim($_POST['correo'] ?? '');
                            $bodegaDefault  = strtoupper(trim($_POST['bodega_default'] ?? ''));
                            $password       = (string) ($_POST['password'] ?? '');
                            $activo         = isset($_POST['activo']) ? 1 : 0;

                            if ($usuario === '' || $nombreCompleto === '' || $roleId <= 0) {
                                throw new RuntimeException('Usuario, nombre completo y rol son obligatorios.');
                            }

                            if (!preg_match('/^[A-Z0-9._-]{3,50}$/', $usuario)) {
                                throw new RuntimeException('El usuario solo puede contener mayúsculas, números, punto, guion o guion bajo (3-50).');
                            }

                            if ($correo !== '' && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
                                throw new RuntimeException('El correo electrónico no tiene un formato válido.');
                            }

                            $stmtRol = $pdo->prepare("SELECT RoleId FROM dbo.Roles WHERE RoleId = :role_id");
                            $stmtRol->execute([':role_id' => $roleId]);
                            if (!$stmtRol->fetchColumn()) {
                                throw new RuntimeException('El rol seleccionado no existe.');
                            }

                            if ($usuarioId > 0) {
                                if ($password !== '') {
                                    if (strlen($password) < 6) {
                                        throw new RuntimeException('La contraseña debe tener al menos 6 caracteres.');
                                    }
                                    $hash = password_hash($password, PASSWORD_BCRYPT);
                                    $sql = "UPDATE dbo.UsuariosApp
                                            SET RoleId = :role_id,
                                                Usuario = :usuario,
                                                NombreCompleto = :nombre,
                                                Correo = :correo,
                                                BodegaDefault = :bodega,
                                                PasswordHash = :hash,
                                                Activo = :activo,
                                                FechaModifica = SYSDATETIME()
                                            WHERE UsuarioId = :usuario_id";
                                    $params = [
                                        ':role_id'    => $roleId,
                                        ':usuario'    => $usuario,
                                        ':nombre'     => $nombreCompleto,
                                        ':correo'     => $correo !== '' ? $correo : null,
                                        ':bodega'     => $bodegaDefault !== '' ? $bodegaDefault : null,
                                        ':hash'       => $hash,
                                        ':activo'     => $activo,
                                        ':usuario_id' => $usuarioId,
                                    ];
                                } else {
                                    $sql = "UPDATE dbo.UsuariosApp
                                            SET RoleId = :role_id,
                                                Usuario = :usuario,
                                                NombreCompleto = :nombre,
                                                Correo = :correo,
                                                BodegaDefault = :bodega,
                                                Activo = :activo,
                                                FechaModifica = SYSDATETIME()
                                            WHERE UsuarioId = :usuario_id";
                                    $params = [
                                        ':role_id'    => $roleId,
                                        ':usuario'    => $usuario,
                                        ':nombre'     => $nombreCompleto,
                                        ':correo'     => $correo !== '' ? $correo : null,
                                        ':bodega'     => $bodegaDefault !== '' ? $bodegaDefault : null,
                                        ':activo'     => $activo,
                                        ':usuario_id' => $usuarioId,
                                    ];
                                }
                                $pdo->prepare($sql)->execute($params);
                                $mensaje = 'Usuario actualizado correctamente.';
                            } else {
                                if (strlen($password) < 6) {
                                    throw new RuntimeException('Debes asignar una contraseña inicial de al menos 6 caracteres.');
                                }
                                $hash = password_hash($password, PASSWORD_BCRYPT);
                                $sql = "INSERT INTO dbo.UsuariosApp
                                            (RoleId, Usuario, NombreCompleto, Correo, PasswordHash, BodegaDefault, Activo)
                                        VALUES
                                            (:role_id, :usuario, :nombre, :correo, :hash, :bodega, :activo)";
                                $pdo->prepare($sql)->execute([
                                    ':role_id' => $roleId,
                                    ':usuario' => $usuario,
                                    ':nombre'  => $nombreCompleto,
                                    ':correo'  => $correo !== '' ? $correo : null,
                                    ':hash'    => $hash,
                                    ':bodega'  => $bodegaDefault !== '' ? $bodegaDefault : null,
                                    ':activo'  => $activo,
                                ]);
                                $mensaje = 'Usuario creado correctamente.';
                            }
                        } elseif ($accion === 'toggle') {
                            $usuarioId   = (int) ($_POST['usuario_id'] ?? 0);
                            $nuevoEstado = (int) ($_POST['nuevo_estado'] ?? 0) === 1 ? 1 : 0;

                            if ($usuarioId <= 0) {
                                throw new RuntimeException('ID de usuario no válido.');
                            }

                            $stmtTarget = $pdo->prepare("SELECT Usuario FROM dbo.UsuariosApp WHERE UsuarioId = :id");
                            $stmtTarget->execute([':id' => $usuarioId]);
                            $usuarioTarget = strtoupper((string) $stmtTarget->fetchColumn());

                            if ($usuarioTarget !== '' && $usuarioTarget === strtoupper((string) ($uActual['Usuario'] ?? '')) && $nuevoEstado === 0) {
                                throw new RuntimeException('No puedes desactivar tu propia sesión activa.');
                            }

                            $pdo->prepare("UPDATE dbo.UsuariosApp SET Activo = :activo, FechaModifica = SYSDATETIME() WHERE UsuarioId = :id")
                                ->execute([':activo' => $nuevoEstado, ':id' => $usuarioId]);

                            $mensaje = $nuevoEstado === 1 ? 'Usuario activado.' : 'Usuario desactivado.';
                        }
                    } catch (PDOException $e) {
                        if ($e->getCode() === '23000') {
                            $error = 'Ya existe un usuario con ese nombre de acceso.';
                        } else {
                            $error = 'Error de base de datos: ' . $e->getMessage();
                        }
                    } catch (Throwable $e) {
                        $error = $e->getMessage();
                    }
                }
            }
        }

        $roles = $pdo->query("
            SELECT RoleId, Codigo, Nombre, Activo
            FROM dbo.Roles
            ORDER BY CASE WHEN Codigo = 'ADMIN' THEN 0 ELSE 1 END, Nombre ASC
        ")->fetchAll();

        $usuarios = $pdo->query("
            SELECT u.UsuarioId, u.RoleId, u.Usuario, u.NombreCompleto, u.Correo,
                   u.BodegaDefault, u.Activo, u.UltimoAcceso,
                   r.Codigo AS RolCodigo, r.Nombre AS RolNombre
            FROM dbo.UsuariosApp u
            INNER JOIN dbo.Roles r ON r.RoleId = u.RoleId
            ORDER BY u.UsuarioId ASC
        ")->fetchAll();

        $csrfToken = $_SESSION['csrf_token'];
        $title = 'Usuarios del Sistema — FARCOSA WMS';
        require __DIR__ . '/../Views/usuarios.php';
    }
}