<?php
declare(strict_types=1);

final class PlantillaDetalleService
{
    public static function resumenConteos(PDO $pdo): array
    {
        $lotes = [];
        $series = [];

        if (self::tableExists($pdo, 'dbo.Ex_Lote')) {
            $stmt = $pdo->query("
                SELECT idNo_Referencia, COUNT(1) AS TotalLotes
                FROM dbo.Ex_Lote
                WHERE idNo_Referencia IS NOT NULL
                GROUP BY idNo_Referencia
            ");
            foreach ($stmt->fetchAll() as $row) {
                $lotes[(int) $row['idNo_Referencia']] = (int) $row['TotalLotes'];
            }
        }

        if (self::tableExists($pdo, 'dbo.Ex_Serie')) {
            $stmt = $pdo->query("
                SELECT idNo_Referencia, COUNT(1) AS TotalSeries
                FROM dbo.Ex_Serie
                WHERE idNo_Referencia IS NOT NULL
                GROUP BY idNo_Referencia
            ");
            foreach ($stmt->fetchAll() as $row) {
                $series[(int) $row['idNo_Referencia']] = (int) $row['TotalSeries'];
            }
        }

        return ['lotes' => $lotes, 'series' => $series];
    }

    public static function tableExists(PDO $pdo, string $table): bool
    {
        $stmt = $pdo->prepare('SELECT OBJECT_ID(:tbl, N\'U\')');
        $stmt->execute([':tbl' => $table]);
        return $stmt->fetchColumn() !== null;
    }

    public static function exportarCsv(PDO $pdo, string $tipo, int $idRef): void
    {
        if ($tipo === 'lotes') {
            $headers = ['Articulo', 'Bodega', 'LocalizacionNombre', 'Lote', 'Cantidad', 'FechaVencimiento'];
            $stmt = $pdo->prepare("
                SELECT Articulo, Bodega, LocalizacionNombre, Lote, Cantidad, FechaVencimiento
                FROM dbo.Ex_Lote
                WHERE idNo_Referencia = :id
                ORDER BY Bodega, Articulo, LocalizacionNombre, Lote
            ");
            $filename = "plantilla_{$idRef}_ex_lote.csv";
        } else {
            $headers = ['Articulo', 'Bodega', 'LocalizacionNombre', 'Serie', 'Cantidad'];
            $stmt = $pdo->prepare("
                SELECT Articulo, Bodega, LocalizacionNombre, Serie, Cantidad
                FROM dbo.Ex_Serie
                WHERE idNo_Referencia = :id
                ORDER BY Bodega, Articulo, Serie
            ");
            $filename = "plantilla_{$idRef}_ex_serie.csv";
        }

        $stmt->execute([':id' => $idRef]);
        $rows = $stmt->fetchAll();

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo "\xEF\xBB\xBF";
        $out = fopen('php://output', 'wb');
        fputcsv($out, $headers);

        foreach ($rows as $r) {
            if ($tipo === 'lotes') {
                $vence = $r['FechaVencimiento'] ?? '';
                if ($vence instanceof DateTimeInterface) {
                    $vence = $vence->format('Y-m-d');
                } else {
                    $vence = substr((string) $vence, 0, 10);
                }
                fputcsv($out, [
                    (string) ($r['Articulo'] ?? ''),
                    (string) ($r['Bodega'] ?? ''),
                    (string) ($r['LocalizacionNombre'] ?? ''),
                    (string) ($r['Lote'] ?? ''),
                    (string) ($r['Cantidad'] ?? '0'),
                    $vence,
                ]);
            } else {
                fputcsv($out, [
                    (string) ($r['Articulo'] ?? ''),
                    (string) ($r['Bodega'] ?? ''),
                    (string) ($r['LocalizacionNombre'] ?? ''),
                    (string) ($r['Serie'] ?? ''),
                    (string) ($r['Cantidad'] ?? '1'),
                ]);
            }
        }
        fclose($out);
        exit;
    }

    public static function importarCsv(PDO $pdo, string $tipo, int $idRef, string $tmpPath, string $delimiter, callable $strSub, callable $parseDecimal): array
    {
        if ($idRef <= 0) {
            throw new RuntimeException('Plantilla de referencia inválida.');
        }

        $plantilla = self::assertPlantillaPermiteCarga($pdo, $idRef, $tipo);

        $handle = fopen($tmpPath, 'rb');
        if ($handle === false) {
            throw new RuntimeException('No se pudo leer el archivo CSV.');
        }

        $rowNum = 0;
        $procesadas = 0;
        $omitidas = 0;

        $pdo->beginTransaction();
        try {
            self::assertPlantillaPermiteCarga($pdo, $idRef, $tipo);

            if ($tipo === 'lotes') {
                $stmtUpd = $pdo->prepare("
                    UPDATE ex
                       SET ex.Cantidad = :cant,
                           ex.FechaVencimiento = COALESCE(:vence, ex.FechaVencimiento)
                      FROM dbo.Ex_Lote ex
                     INNER JOIN dbo.PlantillaReferencia pr
                             ON pr.idNo_Referencia = ex.idNo_Referencia
                     WHERE ex.idNo_Referencia = :ref
                       AND pr.idNo_Referencia = :ref_chk
                       AND UPPER(LTRIM(RTRIM(COALESCE(pr.Estado, '')))) <> 'C'
                       AND ex.Articulo = :art
                       AND ex.Bodega = :bod
                       AND ex.LocalizacionNombre = :loc
                       AND ex.Lote = :lote
                ");
                $stmtIns = $pdo->prepare("
                    INSERT INTO dbo.Ex_Lote
                        (idNo_Referencia, Articulo, Bodega, LocalizacionNombre, Lote, Cantidad, FechaVencimiento)
                    VALUES
                        (:ref, :art, :bod, :loc, :lote, :cant, :vence)
                ");

                while (($cols = fgetcsv($handle, 0, $delimiter)) !== false) {
                    $rowNum++;
                    if ($rowNum === 1) {
                        $hdr = strtoupper(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) ($cols[0] ?? ''))));
                        if (in_array($hdr, ['ARTICULO', 'ARTICLE'], true)) {
                            continue;
                        }
                    }
                    if (count(array_filter($cols, static fn($v) => trim((string) $v) !== '')) === 0) {
                        continue;
                    }

                    $art   = strtoupper($strSub(trim((string) ($cols[0] ?? '')), 0, 20));
                    $bod   = strtoupper($strSub(trim((string) ($cols[1] ?? '')), 0, 4));
                    $loc   = strtoupper($strSub(trim((string) ($cols[2] ?? '')), 0, 12));
                    $lote  = strtoupper($strSub(trim((string) ($cols[3] ?? '')), 0, 15));
                    $cant  = $parseDecimal((string) ($cols[4] ?? '0'));
                    $vence = self::parseFechaVencimiento((string) ($cols[5] ?? ''));

                    if ($art === '' || $bod === '' || $loc === '' || $lote === '') {
                        $omitidas++;
                        continue;
                    }

                    if ($plantilla['division'] === 'F' && $vence === null) {
                        throw new RuntimeException("Fila {$rowNum}: FechaVencimiento inválida o vacía para plantilla Fármaco ({$art} / {$lote}). Use YYYY-MM-DD.");
                    }

                    $stmtUpd->execute([
                        ':ref'     => $idRef,
                        ':ref_chk' => $idRef,
                        ':cant'    => $cant,
                        ':vence'   => $vence,
                        ':art'     => $art,
                        ':bod'     => $bod,
                        ':loc'     => $loc,
                        ':lote'    => $lote,
                    ]);

                    if ($stmtUpd->rowCount() === 0) {
                        $stmtIns->execute([
                            ':ref'   => $idRef,
                            ':art'   => $art,
                            ':bod'   => $bod,
                            ':loc'   => $loc,
                            ':lote'  => $lote,
                            ':cant'  => $cant,
                            ':vence' => $vence,
                        ]);
                    }
                    $procesadas++;
                }
            } else {
                $stmtUpd = $pdo->prepare("
                    UPDATE ex
                       SET ex.LocalizacionNombre = COALESCE(:loc, ex.LocalizacionNombre),
                           ex.Cantidad = :cant
                      FROM dbo.Ex_Serie ex
                     INNER JOIN dbo.PlantillaReferencia pr
                             ON pr.idNo_Referencia = ex.idNo_Referencia
                     WHERE ex.idNo_Referencia = :ref
                       AND pr.idNo_Referencia = :ref_chk
                       AND UPPER(LTRIM(RTRIM(COALESCE(pr.Estado, '')))) <> 'C'
                       AND ex.Articulo = :art
                       AND ex.Bodega = :bod
                       AND ex.Serie = :serie
                ");
                $stmtIns = $pdo->prepare("
                    INSERT INTO dbo.Ex_Serie
                        (idNo_Referencia, Articulo, Bodega, LocalizacionNombre, Serie, Cantidad)
                    VALUES
                        (:ref, :art, :bod, :loc, :serie, :cant)
                ");

                while (($cols = fgetcsv($handle, 0, $delimiter)) !== false) {
                    $rowNum++;
                    if ($rowNum === 1) {
                        $hdr = strtoupper(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) ($cols[0] ?? ''))));
                        if (in_array($hdr, ['ARTICULO', 'ARTICLE'], true)) {
                            continue;
                        }
                    }
                    if (count(array_filter($cols, static fn($v) => trim((string) $v) !== '')) === 0) {
                        continue;
                    }

                    $art     = strtoupper($strSub(trim((string) ($cols[0] ?? '')), 0, 20));
                    $bod     = strtoupper($strSub(trim((string) ($cols[1] ?? '')), 0, 4));
                    $locRaw  = trim((string) ($cols[2] ?? ''));
                    $loc     = $locRaw !== '' ? strtoupper($strSub($locRaw, 0, 12)) : null;
                    $serie   = strtoupper($strSub(trim((string) ($cols[3] ?? '')), 0, 50));
                    $cantRaw = trim((string) ($cols[4] ?? ''));
                    $cant    = $cantRaw !== '' ? $parseDecimal($cantRaw) : 1.0;

                    if ($art === '' || $bod === '' || $serie === '') {
                        $omitidas++;
                        continue;
                    }

                    $stmtUpd->execute([
                        ':ref'     => $idRef,
                        ':ref_chk' => $idRef,
                        ':loc'     => $loc,
                        ':cant'    => $cant,
                        ':art'     => $art,
                        ':bod'     => $bod,
                        ':serie'   => $serie,
                    ]);
                    if ($stmtUpd->rowCount() === 0) {
                        $stmtIns->execute([
                            ':ref'   => $idRef,
                            ':art'   => $art,
                            ':bod'   => $bod,
                            ':loc'   => $loc,
                            ':serie' => $serie,
                            ':cant'  => $cant,
                        ]);
                    }
                    $procesadas++;
                }
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            fclose($handle);
            throw $e;
        }

        fclose($handle);
        return ['procesadas' => $procesadas, 'omitidas' => $omitidas];
    }

    /**
     * @return array{estado:string, tipo:string, division:string}
     */
    private static function assertPlantillaPermiteCarga(PDO $pdo, int $idRef, string $tipoCarga): array
    {
        $stmt = $pdo->prepare("
            SELECT TOP (1)
                   UPPER(LTRIM(RTRIM(COALESCE(Estado, ''))))   AS Estado,
                   UPPER(LTRIM(RTRIM(COALESCE(Tipo, ''))))     AS Tipo,
                   UPPER(LTRIM(RTRIM(COALESCE(Division, '')))) AS Division
            FROM dbo.PlantillaReferencia
            WHERE idNo_Referencia = :id
        ");
        $stmt->execute([':id' => $idRef]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            throw new RuntimeException("La plantilla #{$idRef} no existe.");
        }

        $estado = (string) ($row['Estado'] ?? '');
        if ($estado === 'C') {
            throw new RuntimeException("La plantilla #{$idRef} está CERRADA (C) y no permite cargas masivas.");
        }
        if (!in_array($estado, ['P', 'A'], true)) {
            throw new RuntimeException("La plantilla #{$idRef} está en estado '{$estado}' y no permite cargas.");
        }

        $tipo = (string) ($row['Tipo'] ?? '');
        $divRaw = (string) ($row['Division'] ?? '');
        $division = match (true) {
            str_starts_with($divRaw, 'F') || $tipo === 'F' => 'F',
            str_starts_with($divRaw, 'C') || $tipo === 'C' => 'C',
            default => $tipo,
        };

        if (!in_array($division, ['C', 'F'], true)) {
            throw new RuntimeException("Tipo/División de plantilla no permitido para {$tipoCarga}.");
        }

        return ['estado' => $estado, 'tipo' => $tipo, 'division' => $division];
    }

    private static function parseFechaVencimiento(string $raw): ?string
    {
        $val = trim($raw);
        if ($val === '') {
            return null;
        }

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'Y/m/d'] as $fmt) {
            $dt = DateTimeImmutable::createFromFormat('!' . $fmt, $val);
            if ($dt !== false && $dt->format($fmt) === $val) {
                return $dt->format('Y-m-d');
            }
        }

        return null;
    }
}