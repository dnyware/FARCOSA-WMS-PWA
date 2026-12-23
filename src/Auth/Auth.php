<?php
declare(strict_types=1);

require_once __DIR__ . '/../Config/db.php';

final class Auth
{
    public static function start(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
    }

    public static function user(): ?array
    {
        self::start();
        return isset($_SESSION['user']) && is_array($_SESSION['user']) ? $_SESSION['user'] : null;
    }

    public static function login(array $userRow): void
    {
        self::start();
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'UsuarioId'      => (int) ($userRow['UsuarioId'] ?? 0),
            'RoleId'         => (int) ($userRow['RoleId'] ?? 0),
            'Usuario'        => (string) ($userRow['Usuario'] ?? ''),
            'NombreCompleto' => (string) ($userRow['NombreCompleto'] ?? ''),
            'Rol'            => strtoupper((string) ($userRow['Rol'] ?? $userRow['RolCodigo'] ?? '')),
            'BodegaDefault'  => (string) ($userRow['BodegaDefault'] ?? ''),
        ];
    }

    public static function logout(): void
    {
        self::start();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }
        session_destroy();
    }

    public static function requireLogin(): void
    {
        if (self::user() === null) {
            header('Location: /?r=login');
            exit;
        }
    }

    public static function requireRole(array $roles): void
    {
        self::requireLogin();
        $u = self::user();
        $rol = strtoupper((string) ($u['Rol'] ?? ''));
        $permitidos = array_map('strtoupper', $roles);
        if (!in_array($rol, $permitidos, true)) {
            http_response_code(403);
            exit('Acceso denegado.');
        }
    }

    public static function can(string $clavePermiso): bool
    {
        self::requireLogin();
        $u = self::user();
        $rol = strtoupper((string) ($u['Rol'] ?? ''));
        if ($rol === 'ADMIN') {
            return true;
        }

        $usuarioId = (int) ($u['UsuarioId'] ?? 0);
        $roleId    = (int) ($u['RoleId'] ?? 0);
        $pdo       = db();

        if ($usuarioId > 0) {
            $stmtOverride = $pdo->prepare("
                SELECT TOP 1 up.Permitido
                FROM dbo.UsuarioPermisos up
                INNER JOIN dbo.Permisos p ON p.PermisoId = up.PermisoId
                WHERE up.UsuarioId = :usuario_id AND p.Clave = :clave
            ");
            $stmtOverride->execute([
                ':usuario_id' => $usuarioId,
                ':clave'      => $clavePermiso,
            ]);
            $override = $stmtOverride->fetchColumn();
            if ($override !== false && $override !== null) {
                return (int) $override === 1;
            }
        }

        if ($roleId <= 0) {
            return false;
        }

        $stmtRol = $pdo->prepare("
            SELECT TOP 1 1
            FROM dbo.RolPermisos rp
            INNER JOIN dbo.Permisos p ON p.PermisoId = rp.PermisoId
            WHERE rp.RoleId = :role_id AND p.Clave = :clave
        ");
        $stmtRol->execute([
            ':role_id' => $roleId,
            ':clave'   => $clavePermiso,
        ]);

        return (bool) $stmtRol->fetchColumn();
    }

    public static function requirePermission(string $clavePermiso): void
    {
        if (!self::can($clavePermiso)) {
            http_response_code(403);
            exit('Sin permiso requerido: ' . htmlspecialchars($clavePermiso, ENT_QUOTES, 'UTF-8'));
        }
    }
}