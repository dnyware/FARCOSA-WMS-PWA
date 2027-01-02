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

    /**
     * Valida y normaliza la tasa de cambio enviada desde la pantalla (NIO por USD).
     */
    public static function normalizarTasaCambio(mixed $raw): float
    {
        if (is_string($raw)) {
            $limpio = str_replace([' ', ','], ['', '.'], trim($raw));
        } elseif (is_int($raw) || is_float($raw)) {
            $limpio = (string) $raw;
        } else {
            throw new InvalidArgumentException('Tasa de cambio inválida.');
        }

        if ($limpio === '' || !is_numeric($limpio)) {
            throw new InvalidArgumentException('Debe ingresar una tasa de cambio numérica mayor que cero.');
        }

        $tc = (float) $limpio;
        if (!is_finite($tc) || $tc <= 0.0) {
            throw new InvalidArgumentException('La tasa de cambio debe ser mayor que cero.');
        }

        return round($tc, 4);
    }

    /**
     * Calcula CostoUnitarioLocal, CostoTotalLocal, CostoUnitarioDolar y CostoTotalDolar
     * respetando valores explícitos > 0 y convirtiendo la contraparte faltante con $tc.
     *
     * @return array{
     *   moneda: string,
     *   tasa_cambio: float,
     *   costo_unitario: float,
     *   costo_total: float,
     *   costo_unitario_local: float,
     *   costo_total_local: float,
     *   costo_unitario_dolar: float,
     *   costo_total_dolar: float
     * }
     */
    public static function calcularCostosConvertidos(
        string $moneda,
        float $cantidad,
        float $costoUnitario,
        ?float $costoTotal,
        float $tasaCambio,
        ?float $unitLocalCsv = null,
        ?float $totalLocalCsv = null,
        ?float $unitUsdCsv = null,
        ?float $totalUsdCsv = null
    ): array {
        $tc = self::normalizarTasaCambio($tasaCambio);
        $mon = strtoupper(trim($moneda)) === 'USD' ? 'USD' : 'NIO';

        $unitBase  = round($costoUnitario, 4);
        $totalBase = $costoTotal !== null ? round($costoTotal, 4) : round($cantidad * $unitBase, 4);

        if ($mon === 'NIO') {
            $unitLocal = ($unitLocalCsv !== null && $unitLocalCsv > 0.0) ? round($unitLocalCsv, 4) : $unitBase;
            $totalLocal = ($totalLocalCsv !== null && $totalLocalCsv > 0.0) ? round($totalLocalCsv, 4) : $totalBase;
            $unitUsd = ($unitUsdCsv !== null && $unitUsdCsv > 0.0) ? round($unitUsdCsv, 4) : round($unitLocal / $tc, 4);
            $totalUsd = ($totalUsdCsv !== null && $totalUsdCsv > 0.0) ? round($totalUsdCsv, 4) : round($totalLocal / $tc, 4);
        } else {
            $unitUsd = ($unitUsdCsv !== null && $unitUsdCsv > 0.0) ? round($unitUsdCsv, 4) : $unitBase;
            $totalUsd = ($totalUsdCsv !== null && $totalUsdCsv > 0.0) ? round($totalUsdCsv, 4) : $totalBase;
            $unitLocal = ($unitLocalCsv !== null && $unitLocalCsv > 0.0) ? round($unitLocalCsv, 4) : round($unitUsd * $tc, 4);
            $totalLocal = ($totalLocalCsv !== null && $totalLocalCsv > 0.0) ? round($totalLocalCsv, 4) : round($totalUsd * $tc, 4);
        }

        return [
            'moneda'               => $mon,
            'tasa_cambio'          => $tc,
            'costo_unitario'       => $unitBase,
            'costo_total'          => $totalBase,
            'costo_unitario_local' => $unitLocal,
            'costo_total_local'    => $totalLocal,
            'costo_unitario_dolar' => $unitUsd,
            'costo_total_dolar'    => $totalUsd,
        ];
    }
}