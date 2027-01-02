<?php
declare(strict_types=1);

namespace WMS\Security;

use PDO;
use RuntimeException;

final class ConteoGuard
{
    public static function normalizarRol(?string $rol): string
    {
        $r = strtoupper(trim((string)$rol));
        return match ($r) {
            'ADMIN', 'ADMINISTRADOR', 'SUPERADMIN' => 'ADMINISTRADOR',
            'SUPERVISOR', 'SUP', 'AUDITOR_LIDER' => 'SUPERVISOR',
            default => $r !== '' ? $r : 'OPERADOR',
        };
    }

    public static function esAdmin(string $rol): bool
    {
        return self::normalizarRol($rol) === 'ADMINISTRADOR';
    }

    public static function esSupervisorOAdmin(string $rol): bool
    {
        $r = self::normalizarRol($rol);
        return $r === 'ADMINISTRADOR' || $r === 'SUPERVISOR';
    }

    public static function normalizarTipoInventario(?string $divisionOrTipo): ?string
    {
        $v = strtoupper(trim((string)$divisionOrTipo));
        return match ($v) {
            'C', 'CONSUMO' => 'C',
            'F', 'FARMACO', 'FÁRMACO', 'FARMA' => 'F',
            default => null,
        };
    }

    public static function normalizarEstadoPlantilla(?string $estado): string
    {
        $e = strtoupper(trim((string)$estado));
        return match ($e) {
            'P', 'PROCESO', 'ABIERTO', 'ACTIVO' => 'PROCESO',
            'C', 'CERRADO', 'CERRADA' => 'CERRADO',
            default => $e,
        };
    }

    /**
     * @return array{id:int, tipo:?string, estado:string, raw_division:string, raw_estado:string}
     */
    public static function obtenerPlantilla(PDO $pdo, int $plantillaId): array
    {
        if ($plantillaId <= 0) {
            throw new RuntimeException('Plantilla inválida.');
        }

        $stmt = $pdo->prepare("
            SELECT TOP (1)
                   idNo_Referencia,
                   UPPER(LTRIM(RTRIM(COALESCE(Division, '')))) AS Division,
                   UPPER(LTRIM(RTRIM(COALESCE(Estado, '')))) AS Estado
            FROM dbo.PlantillaReferencia
            WHERE idNo_Referencia = ?
        ");
        $stmt->execute([$plantillaId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            throw new RuntimeException("La plantilla #{$plantillaId} no existe.");
        }

        $rawDiv = (string)($row['Division'] ?? '');
        $rawEst = (string)($row['Estado'] ?? '');

        return [
            'id'           => (int)$row['idNo_Referencia'],
            'tipo'         => self::normalizarTipoInventario($rawDiv),
            'estado'       => self::normalizarEstadoPlantilla($rawEst),
            'raw_division' => $rawDiv,
            'raw_estado'   => $rawEst,
        ];
    }

    /**
     * Permite carga SOLO si el tipo es C (Consumo) o F (Fármaco) y el estado es PROCESO.
     */
    public static function assertPuedeCargar(PDO $pdo, int $plantillaId): array
    {
        $p = self::obtenerPlantilla($pdo, $plantillaId);

        if ($p['tipo'] === null) {
            throw new RuntimeException(
                "Tipo de inventario '{$p['raw_division']}' no permitido para carga. Solo C (Consumo) o F (Fármaco)."
            );
        }

        if ($p['estado'] !== 'PROCESO') {
            throw new RuntimeException(
                "La plantilla #{$p['id']} está '{$p['raw_estado']}'. Solo se permiten cargas mientras esté en PROCESO."
            );
        }

        return $p;
    }

    /**
     * Permite EDITAR o ANULAR SOLO si la plantilla está en PROCESO.
     * Si está CERRADO (u otro estado distinto a PROCESO), NADIE (ni ADMINISTRADOR) puede modificar.
     */
    public static function assertPuedeModificarRegistro(PDO $pdo, int $noReg): array
    {
        if ($noReg <= 0) {
            throw new RuntimeException('Número de registro inválido.');
        }

        $stmt = $pdo->prepare("
            SELECT TOP (1)
                   ic.idNo_general,
                   ic.idNo_Referencia,
                   UPPER(LTRIM(RTRIM(COALESCE(ic.EstadoRegistro, '')))) AS EstadoRegistro,
                   UPPER(LTRIM(RTRIM(COALESCE(pr.Division, '')))) AS Division,
                   UPPER(LTRIM(RTRIM(COALESCE(pr.Estado, '')))) AS EstadoPlantilla
            FROM dbo.InventarioConteo AS ic
            INNER JOIN dbo.PlantillaReferencia AS pr
                    ON pr.idNo_Referencia = ic.idNo_Referencia
            WHERE ic.idNo_general = ?
        ");
        $stmt->execute([$noReg]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            throw new RuntimeException("Registro de conteo #{$noReg} no encontrado.");
        }

        $tipo = self::normalizarTipoInventario((string)($row['Division'] ?? ''));
        if ($tipo === null) {
            throw new RuntimeException('Tipo de inventario de plantilla no permitido (solo C o F).');
        }

        $estadoPlantilla = self::normalizarEstadoPlantilla((string)($row['EstadoPlantilla'] ?? ''));
        if ($estadoPlantilla !== 'PROCESO') {
            throw new RuntimeException(
                "Plantilla en estado '{$row['EstadoPlantilla']}': el conteo es histórico y no puede editarse ni anularse (ni por Administrador)."
            );
        }

        return $row;
    }

    /**
     * Cambio de estado de plantilla:
     * - SUPERVISOR o ADMINISTRADOR para pasar a PROCESO/CERRADO.
     * - Solo ADMINISTRADOR para reabrir una plantilla CERRADO.
     */
    public static function assertTransicionEstadoPlantilla(PDO $pdo, int $plantillaId, string $nuevoEstadoRaw, string $rolRaw): array
    {
        $rol = self::normalizarRol($rolRaw);
        if (!self::esSupervisorOAdmin($rol)) {
            throw new RuntimeException('Solo SUPERVISOR o ADMINISTRADOR pueden cambiar el estado de la plantilla.');
        }

        $p = self::obtenerPlantilla($pdo, $plantillaId);
        if ($p['tipo'] === null) {
            throw new RuntimeException('La plantilla no tiene tipo de inventario válido (C o F).');
        }

        $nuevoEstado = self::normalizarEstadoPlantilla($nuevoEstadoRaw);
        if (!in_array($nuevoEstado, ['PROCESO', 'CERRADO'], true)) {
            throw new RuntimeException('Estado destino inválido. Use PROCESO o CERRADO.');
        }

        if ($p['estado'] === 'CERRADO' && $nuevoEstado !== 'CERRADO' && !self::esAdmin($rol)) {
            throw new RuntimeException('La plantilla está CERRADO: solo un ADMINISTRADOR puede reabrirla.');
        }

        return ['plantilla' => $p, 'nuevo_estado' => $nuevoEstado, 'rol' => $rol];
    }
}