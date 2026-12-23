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
            $headers = ['Articulo', 'Bodega', 'LocalizacionNombre', 'Lote', 'Cantidad'];
            $stmt = $pdo->prepare("
                SELECT Articulo, Bodega, LocalizacionNombre, Lote, Cantidad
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
                fputcsv($out, [
                    (string) ($r['Articulo'] ?? ''),
                    (string) ($r['Bodega'] ?? ''),
                    (string) ($r['LocalizacionNombre'] ?? ''),
                    (string) ($r['Lote'] ?? ''),
                    (string) ($r['Cantidad'] ?? '0'),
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
        $handle = fopen($tmpPath, 'rb');
        if ($handle === false) {
            throw new RuntimeException('No se pudo leer el archivo CSV.');
        }

        $rowNum = 0;
        $procesadas = 0;
        $omitidas = 0;

        $pdo->beginTransaction();
        try {
            if ($tipo === 'lotes') {
                $stmtUpd = $pdo->prepare("
                    UPDATE dbo.Ex_Lote
                    SET idNo_Referencia = COALESCE(:ref, idNo_Referencia),
                        Cantidad = :cant
                    WHERE Articulo = :art
                      AND Bodega = :bod
                      AND LocalizacionNombre = :loc
                      AND Lote = :lote
                ");
                $stmtIns = $pdo->prepare("
                    INSERT INTO dbo.Ex_Lote
                        (idNo_Referencia, Articulo, Bodega, LocalizacionNombre, Lote, Cantidad)
                    VALUES
                        (:ref, :art, :bod, :loc, :lote, :cant)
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

                    $art  = strtoupper($strSub(trim((string) ($cols[0] ?? '')), 0, 20));
                    $bod  = strtoupper($strSub(trim((string) ($cols[1] ?? '')), 0, 4));
                    $loc  = strtoupper($strSub(trim((string) ($cols[2] ?? '')), 0, 12));
                    $lote = strtoupper($strSub(trim((string) ($cols[3] ?? '')), 0, 15));
                    $cant = $parseDecimal((string) ($cols[4] ?? '0'));

                    if ($art === '' || $bod === '' || $loc === '' || $lote === '') {
                        $omitidas++;
                        continue;
                    }

                    $params = [
                        ':ref'  => $idRef,
                        ':art'  => $art,
                        ':bod'  => $bod,
                        ':loc'  => $loc,
                        ':lote' => $lote,
                        ':cant' => $cant,
                    ];
                    $stmtUpd->execute($params);
                    if ($stmtUpd->rowCount() === 0) {
                        $stmtIns->execute($params);
                    }
                    $procesadas++;
                }
            } else {
                $stmtUpd = $pdo->prepare("
                    UPDATE dbo.Ex_Serie
                    SET idNo_Referencia = COALESCE(:ref, idNo_Referencia),
                        LocalizacionNombre = COALESCE(:loc, LocalizacionNombre),
                        Cantidad = :cant
                    WHERE Articulo = :art
                      AND Bodega = :bod
                      AND Serie = :serie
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

                    $art   = strtoupper($strSub(trim((string) ($cols[0] ?? '')), 0, 20));
                    $bod   = strtoupper($strSub(trim((string) ($cols[1] ?? '')), 0, 4));
                    $locRaw = trim((string) ($cols[2] ?? ''));
                    $loc   = $locRaw !== '' ? strtoupper($strSub($locRaw, 0, 12)) : null;
                    $serie = strtoupper($strSub(trim((string) ($cols[3] ?? '')), 0, 50));
                    $cantRaw = trim((string) ($cols[4] ?? ''));
                    $cant  = $cantRaw !== '' ? $parseDecimal($cantRaw) : 1.0;

                    if ($art === '' || $bod === '' || $serie === '') {
                        $omitidas++;
                        continue;
                    }

                    $params = [
                        ':ref'   => $idRef,
                        ':art'   => $art,
                        ':bod'   => $bod,
                        ':loc'   => $loc,
                        ':serie' => $serie,
                        ':cant'  => $cant,
                    ];
                    $stmtUpd->execute($params);
                    if ($stmtUpd->rowCount() === 0) {
                        $stmtIns->execute($params);
                    }
                    $procesadas++;
                }
            }

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            fclose($handle);
            throw $e;
        }

        fclose($handle);
        return ['procesadas' => $procesadas, 'omitidas' => $omitidas];
    }
}