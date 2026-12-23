<?php
declare(strict_types=1);

require_once __DIR__ . '/../Config/db.php';
require_once __DIR__ . '/../Auth/Auth.php';

final class RolesController
{
    public static function handle(): void
    {
        Auth::requireRole(['ADMIN']);

        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        $pdo = db();
        $mensaje = null;
        $error = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $token = $_POST['csrf_token'] ?? '';
            if (!hash_equals($_SESSION['csrf_token'], $token)) {
                $error = 'Token CSRF invalido. Recarga la pagina e intenta de nuevo.';
            } else {
                $accion = $_POST['accion'] ?? '';

                try {
                    if ($accion === 'guardar') {
                        $roleId = isset($_POST['role_id']) && $_POST['role_id'] !== '' ? (int) $_POST['role_id'] : 0;
                        $codigo = strtoupper(trim($_POST['codigo'] ?? ''));
                        $nombre = trim($_POST['nombre'] ?? '');
                        $descripcion = trim($_POST['descripcion'] ?? '');
                        $activo = isset($_POST['activo']) ? 1 : 0;

                        if ($codigo === '' || $nombre === '') {
                            throw new RuntimeException('El codigo y el nombre del rol son obligatorios.');
                        }

                        if (!preg_match('/^[A-Z0-9_]{2,30}$/', $codigo)) {
                            throw new RuntimeException('El codigo solo puede contener letras mayusculas, numeros y guion bajo (2-30 chars).');
                        }

                        if ($roleId > 0) {
                            $sql = "UPDATE dbo.Roles
                                    SET Codigo = :codigo,
                                        Nombre = :nombre,
                                        Descripcion = :descripcion,
                                        Activo = :activo,
                                        FechaModifica = SYSDATETIME()
                                    WHERE RoleId = :role_id";
                            $stmt = $pdo->prepare($sql);
                            $stmt->execute([
                                ':codigo' => $codigo,
                                ':nombre' => $nombre,
                                ':descripcion' => $descripcion !== '' ? $descripcion : null,
                                ':activo' => $activo,
                                ':role_id' => $roleId,
                            ]);
                            $mensaje = 'Rol actualizado correctamente.';
                        } else {
                            $sql = "INSERT INTO dbo.Roles (Codigo, Nombre, Descripcion, Activo)
                                    VALUES (:codigo, :nombre, :descripcion, :activo)";
                            $stmt = $pdo->prepare($sql);
                            $stmt->execute([
                                ':codigo' => $codigo,
                                ':nombre' => $nombre,
                                ':descripcion' => $descripcion !== '' ? $descripcion : null,
                                ':activo' => $activo,
                            ]);
                            $mensaje = 'Rol creado correctamente.';
                        }
                    } elseif ($accion === 'toggle') {
                        $roleId = (int) ($_POST['role_id'] ?? 0);
                        $nuevoEstado = (int) ($_POST['nuevo_estado'] ?? 0) === 1 ? 1 : 0;

                        if ($roleId <= 0) {
                            throw new RuntimeException('ID de rol no valido.');
                        }

                        $stmtCheck = $pdo->prepare("SELECT Codigo FROM dbo.Roles WHERE RoleId = :role_id");
                        $stmtCheck->execute([':role_id' => $roleId]);
                        $codigoActual = (string) $stmtCheck->fetchColumn();

                        if ($codigoActual === 'ADMIN' && $nuevoEstado === 0) {
                            throw new RuntimeException('No se puede desactivar el rol ADMIN.');
                        }

                        $stmt = $pdo->prepare("UPDATE dbo.Roles SET Activo = :activo, FechaModifica = SYSDATETIME() WHERE RoleId = :role_id");
                        $stmt->execute([
                            ':activo' => $nuevoEstado,
                            ':role_id' => $roleId,
                        ]);
                        $mensaje = $nuevoEstado === 1 ? 'Rol activado.' : 'Rol desactivado.';
                    }
                } catch (PDOException $e) {
                    if ($e->getCode() === '23000') {
                        $error = 'Ya existe un rol con ese codigo.';
                    } else {
                        $error = 'Error de base de datos: ' . $e->getMessage();
                    }
                } catch (Throwable $e) {
                    $error = $e->getMessage();
                }
            }
        }

        $roles = $pdo->query("
            SELECT r.RoleId, r.Codigo, r.Nombre, r.Descripcion, r.Activo,
                   COUNT(u.UsuarioId) AS TotalUsuarios
            FROM dbo.Roles r
            LEFT JOIN dbo.UsuariosApp u ON u.RoleId = r.RoleId
            GROUP BY r.RoleId, r.Codigo, r.Nombre, r.Descripcion, r.Activo
            ORDER BY r.RoleId ASC
        ")->fetchAll();

        $csrfToken = $_SESSION['csrf_token'];
        $title = 'Catalogo de Roles — FARCOSA WMS';
        require __DIR__ . '/../Views/roles.php';
    }
}