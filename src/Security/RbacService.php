<?php
declare(strict_types=1);

namespace WMS\Security;

use PDO;

final class RbacService
{
    /** @var array<string, bool> */
    private static array $cache = [];

    public static function tienePermiso(PDO $pdo, int $usuarioId, string $clavePermiso, ?string $rolCodigo = null): bool
    {
        $clave = strtoupper(trim($clavePermiso));
        if ($clave === '') {
            return false;
        }

        if (session_status() !== PHP_SESSION_ACTIVE && !headers_sent()) {
            @session_start();
        }

        $sesionUser = is_array($_SESSION['user'] ?? null) ? $_SESSION['user'] : [];
        $uidEfectivo = $usuarioId > 0
            ? $usuarioId
            : (int)($_SESSION['usuario_id'] ?? $_SESSION['UsuarioId'] ?? $sesionUser['UsuarioId'] ?? $sesionUser['usuarioId'] ?? 0);

        $rolEfectivo = strtoupper(trim((string)(
            $rolCodigo
            ?: ($_SESSION['rol'] ?? $_SESSION['role_code'] ?? $sesionUser['RolCodigo'] ?? $sesionUser['rolCodigo'] ?? '')
        )));

        if (isset($_SESSION['permisos']) && is_array($_SESSION['permisos'])) {
            $sesion = array_map(static fn($p) => strtoupper(trim((string)$p)), $_SESSION['permisos']);
            if (in_array($clave, $sesion, true)) {
                return true;
            }
        }

        $cacheKey = $uidEfectivo . '|' . $rolEfectivo . '|' . $clave;
        if (array_key_exists($cacheKey, self::$cache)) {
            return self::$cache[$cacheKey];
        }

        if ($uidEfectivo > 0) {
            $stmtExc = $pdo->prepare("
                SELECT TOP (1) up.Permitido
                  FROM dbo.UsuarioPermisos up
                  INNER JOIN dbo.Permisos p ON p.PermisoId = up.PermisoId
                 WHERE up.UsuarioId = :uid
                   AND UPPER(LTRIM(RTRIM(p.Clave))) = :clave
            ");
            $stmtExc->execute([':uid' => $uidEfectivo, ':clave' => $clave]);
            $exc = $stmtExc->fetchColumn();
            if ($exc !== false && $exc !== null) {
                return self::$cache[$cacheKey] = ((int)$exc === 1);
            }

            $stmtRol = $pdo->prepare("
                SELECT TOP (1) 1
                  FROM dbo.UsuariosApp u
                  INNER JOIN dbo.Roles r ON r.RoleId = u.RoleId
                  INNER JOIN dbo.RolPermisos rp ON rp.RoleId = r.RoleId
                  INNER JOIN dbo.Permisos p ON p.PermisoId = rp.PermisoId
                 WHERE u.UsuarioId = :uid
                   AND u.Activo = 1
                   AND r.Activo = 1
                   AND UPPER(LTRIM(RTRIM(p.Clave))) = :clave
            ");
            $stmtRol->execute([':uid' => $uidEfectivo, ':clave' => $clave]);
            if ($stmtRol->fetchColumn() !== false) {
                return self::$cache[$cacheKey] = true;
            }

            $stmtCodigoRol = $pdo->prepare("
                SELECT TOP (1) UPPER(LTRIM(RTRIM(r.Codigo)))
                  FROM dbo.UsuariosApp u
                  INNER JOIN dbo.Roles r ON r.RoleId = u.RoleId
                 WHERE u.UsuarioId = :uid
                   AND u.Activo = 1
                   AND r.Activo = 1
            ");
            $stmtCodigoRol->execute([':uid' => $uidEfectivo]);
            $rolDb = (string)($stmtCodigoRol->fetchColumn() ?: '');
            if ($rolDb !== '') {
                $rolEfectivo = $rolDb;
            }
        }

        $fallback = match ($clave) {
            'CONTEO.EJECUTAR'   => in_array($rolEfectivo, ['ADMIN', 'ADMINISTRADOR', 'SUPERVISOR', 'PICKER', 'CONTADOR'], true),
            'CONTEO.EDITAR',
            'CONTEO.ANULAR',
            'PLANTILLA.ESTADO'  => in_array($rolEfectivo, ['ADMIN', 'ADMINISTRADOR', 'SUPERVISOR'], true),
            'PLANTILLA.REABRIR' => in_array($rolEfectivo, ['ADMIN', 'ADMINISTRADOR'], true),
            default             => false,
        };

        return self::$cache[$cacheKey] = $fallback;
    }
}