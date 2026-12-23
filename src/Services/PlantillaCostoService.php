<?php
declare(strict_types=1);

final class PlantillaCostoService
{
    public static function tableExists(PDO $pdo, string $table = 'dbo.PlantillaExistenciaCosto'): bool
    {
        $stmt = $pdo->prepare('SELECT OBJECT_ID(:tbl, N\'U\')');
        $stmt->execute([':tbl' => $table]);
        return $stmt->fetchColumn() !== null;
    }

    public static function hasColumn(PDO $pdo, string $table, string $column): bool
    {
        $stmt = $pdo->prepare('SELECT COL_LENGTH(:tbl, :col)');
        $stmt->execute([':tbl' => $table, ':col' => $column]);
        return $stmt->fetchColumn() !== null;
    }

    /**
     * Devuelve fragmentos SQL seguros para el listado de Plantillas.
     * Si la tabla o columnas aún no existen, evita el SQLSTATE[42S22].
     *
     * @return array{join: string, select: string}
     */
    public static function resumenSelectParts(PDO $pdo): array
    {
        $table = 'dbo.PlantillaExistenciaCosto';
        if (!self::tableExists($pdo, $table)) {
            return [
                'join'   => '',
                'select' => 'CAST(0 AS int) AS TotalCargados, CAST(0 AS decimal(18,4)) AS TotalLocal, CAST(0 AS decimal(18,4)) AS TotalDolar',
            ];
        }

        $hasId    = self::hasColumn($pdo, $table, 'IdCarga');
        $hasLocal = self::hasColumn($pdo, $table, 'CostoTotalLocal');
        $hasUsd   = self::hasColumn($pdo, $table, 'CostoTotalDolar');

        $cntExpr   = $hasId ? 'COUNT(pec.IdCarga)' : 'COUNT(1)';
        $localExpr = $hasLocal ? 'COALESCE(SUM(pec.CostoTotalLocal), 0)' : 'CAST(0 AS decimal(18,4))';
        $usdExpr   = $hasUsd ? 'COALESCE(SUM(pec.CostoTotalDolar), 0)' : 'CAST(0 AS decimal(18,4))';

        return [
            'join'   => 'LEFT JOIN dbo.PlantillaExistenciaCosto pec ON pec.idNo_Referencia = p.idNo_Referencia',
            'select' => "{$cntExpr} AS TotalCargados, {$localExpr} AS TotalLocal, {$usdExpr} AS TotalDolar",
        ];
    }
}