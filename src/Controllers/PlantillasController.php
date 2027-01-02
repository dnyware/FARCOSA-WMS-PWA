<?php
declare(strict_types=1);

require_once __DIR__ . '/../Config/db.php';
require_once __DIR__ . '/../Auth/Auth.php';
require_once __DIR__ . '/../Services/PlantillaCostoService.php';
require_once __DIR__ . '/../Services/PlantillaDetalleService.php';

final class PlantillasController
{
    private static function strLen(string $value): int
    {
        if (function_exists('mb_strlen')) {
            return (int) mb_strlen($value, 'UTF-8');
        }
        return strlen($value);
    }

    private static function strSub(string $value, int $start, ?int $length = null): string
    {
        if (function_exists('mb_substr')) {
            return $length === null
                ? (string) mb_substr($value, $start, null, 'UTF-8')
                : (string) mb_substr($value, $start, $length, 'UTF-8');
        }
        return $length === null
            ? substr($value, $start)
            : substr($value, $start, $length);
    }

    private static function csrfToken(): string
    {
        Auth::start();
        if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    private static function verifyCsrf(): bool
    {
        Auth::start();
        $token = (string) ($_POST['csrf_token'] ?? '');
        $expected = (string) ($_SESSION['csrf_token'] ?? '');
        return $token !== '' && $expected !== '' && hash_equals($expected, $token);
    }

    private static function normalizeDate(string $value): ?string
    {
        $v = trim($value);
        if ($v === '') {
            return null;
        }
        $dt = DateTimeImmutable::createFromFormat('Y-m-d', $v);
        if ($dt === false || $dt->format('Y-m-d') !== $v) {
            return null;
        }
        return $v;
    }

    private static function detectDelimiter(string $line): string
    {
        $commaCount = substr_count($line, ',');
        $semiCount  = substr_count($line, ';');
        $tabCount   = substr_count($line, "\t");
        if ($semiCount > $commaCount && $semiCount >= $tabCount) {
            return ';';
        }
        if ($tabCount > $commaCount && $tabCount > $semiCount) {
            return "\t";
        }
        return ',';
    }

    private static function parseDecimal(string $raw): float
    {
        $clean = trim(str_replace(["\xC2\xA0", ' ', ','], ['', '', ''], $raw));
        if ($clean === '' || !is_numeric($clean)) {
            return 0.0;
        }
        return (float) $clean;
    }

    private static function parseNullableDecimal(string $raw): ?float
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }
        return self::parseDecimal($trimmed);
    }

    private static function canImportPlantillas(): bool
    {
        return Auth::can('PLANTILLAS.IMPORTAR') || Auth::can('PLANTILLAS.CREAR');
    }

    private static function readUploadedCsvDelimiter(array $file): string
    {
        $tmpName = (string) ($file['tmp_name'] ?? '');
        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            throw new RuntimeException('Archivo CSV no válido.');
        }
        $handle = fopen($tmpName, 'rb');
        if ($handle === false) {
            throw new RuntimeException('No se pudo leer el archivo CSV.');
        }
        $firstLine = fgets($handle);
        fclose($handle);
        if ($firstLine === false) {
            throw new RuntimeException('El archivo CSV está vacío.');
        }
        $cleanFirst = preg_replace('/^\xEF\xBB\xBF/', '', $firstLine) ?? $firstLine;
        return self::detectDelimiter($cleanFirst);
    }

    public static function handle(): void
    {
        Auth::requireLogin();
        Auth::requirePermission('PLANTILLAS.VER');

        $pdo = db();
        $flashOk = null;
        $flashErr = null;
        $estadosValidos    = ['A', 'P', 'C'];
        $tiposValidos      = ['A', 'C']; // A: Anual, C: Cíclico
        $divisionesValidas = ['FARMACO', 'CONSUMO'];

        // Exportaciones CSV por plantilla (solo encabezados si no hay registros)
        if (isset($_GET['export'])) {
            $exportType = (string) $_GET['export'];
            $idRef = (int) ($_GET['id'] ?? 0);
            $chk = $pdo->prepare("SELECT idNo_Referencia FROM dbo.PlantillaReferencia WHERE idNo_Referencia = :id");
            $chk->execute([':id' => $idRef]);
            if ($idRef <= 0 || $chk->fetchColumn() === false) {
                http_response_code(404);
                exit('Plantilla no encontrada.');
            }

            if ($exportType === 'ex_lote_csv') {
                PlantillaDetalleService::exportarCsv($pdo, 'lotes', $idRef);
            } elseif ($exportType === 'ex_serie_csv') {
                PlantillaDetalleService::exportarCsv($pdo, 'series', $idRef);
            } elseif ($exportType === 'existencia_costos_csv') {
                $headers = [
                    'Bodega',
                    'Articulo',
                    'Descripcion',
                    'Cantidad',
                    'CostoUnitario',
                    'CostoTotal',
                    'Moneda',
                    'CostoUnitarioLocal',
                    'CostoTotalLocal',
                    'CostoUnitarioDolar',
                    'CostoTotalDolar',
                ];

                $rows = [];
                if (PlantillaCostoService::tableExists($pdo, 'dbo.PlantillaExistenciaCosto')) {
                    $stmtExp = $pdo->prepare("
                        SELECT
                            Bodega,
                            Articulo,
                            Descripcion,
                            Cantidad,
                            CostoUnitario,
                            CostoTotal,
                            Moneda,
                            CostoUnitarioLocal,
                            CostoTotalLocal,
                            CostoUnitarioDolar,
                            CostoTotalDolar
                        FROM dbo.PlantillaExistenciaCosto
                        WHERE idNo_Referencia = :id
                        ORDER BY Bodega, Articulo, Moneda
                    ");
                    $stmtExp->execute([':id' => $idRef]);
                    $rows = $stmtExp->fetchAll();
                }

                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="plantilla_' . $idRef . '_existencia_costos.csv"');
                echo "\xEF\xBB\xBF";
                $out = fopen('php://output', 'wb');
                fputcsv($out, $headers);
                foreach ($rows as $r) {
                    fputcsv($out, [
                        (string) ($r['Bodega'] ?? ''),
                        (string) ($r['Articulo'] ?? ''),
                        (string) ($r['Descripcion'] ?? ''),
                        (string) ($r['Cantidad'] ?? '0'),
                        (string) ($r['CostoUnitario'] ?? '0'),
                        (string) ($r['CostoTotal'] ?? '0'),
                        (string) ($r['Moneda'] ?? 'NIO'),
                        (string) ($r['CostoUnitarioLocal'] ?? '0'),
                        (string) ($r['CostoTotalLocal'] ?? '0'),
                        (string) ($r['CostoUnitarioDolar'] ?? '0'),
                        (string) ($r['CostoTotalDolar'] ?? '0'),
                    ]);
                }
                fclose($out);
                exit;
            }
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!self::verifyCsrf()) {
                $flashErr = 'Token CSRF inválido o expirado. Recarga la página e intenta de nuevo.';
            } else {
                $action = (string) ($_POST['action'] ?? '');

                try {
                    if ($action === 'guardar_plantilla') {
                        Auth::requirePermission('PLANTILLAS.CREAR');

                        $modoEdicion = (string) ($_POST['ModoEdicion'] ?? '0') === '1';
                        $idRef       = (int) ($_POST['idNo_Referencia'] ?? 0);
                        $descripcion = trim((string) ($_POST['Descripcion'] ?? ''));
                        $tipo        = strtoupper(self::strSub(trim((string) ($_POST['Tipo'] ?? '')), 0, 1));
                        $division    = strtoupper(trim((string) ($_POST['Division'] ?? '')));
                        $estado      = strtoupper(self::strSub(trim((string) ($_POST['Estado'] ?? 'P')), 0, 1));
                        $fechaInicio = self::normalizeDate((string) ($_POST['FechaInicio'] ?? ''));
                        $fechaFinal  = self::normalizeDate((string) ($_POST['FechaFinal'] ?? ''));
                        $notaRaw     = trim((string) ($_POST['Nota'] ?? ''));
                        $nota        = $notaRaw !== '' ? self::strSub($notaRaw, 0, 200) : null;

                        if ($descripcion === '' || self::strLen($descripcion) > 60) {
                            $flashErr = 'La descripción es obligatoria (máx. 60 caracteres).';
                        } elseif (!in_array($tipo, $tiposValidos, true)) {
                            $flashErr = 'Tipo no válido. Valores permitidos: A (Anual) o C (Cíclico).';
                        } elseif (!in_array($division, $divisionesValidas, true)) {
                            $flashErr = 'División no válida. Valores permitidos: FARMACO o CONSUMO.';
                        } elseif (!in_array($estado, $estadosValidos, true)) {
                            $flashErr = 'Estado no válido. Valores permitidos: A, P o C.';
                        } elseif ($fechaInicio === null || $fechaFinal === null) {
                            $flashErr = 'Fecha de inicio y fecha final deben tener formato válido (YYYY-MM-DD).';
                        } elseif ($fechaFinal < $fechaInicio) {
                            $flashErr = 'La fecha final no puede ser menor que la fecha de inicio.';
                        } else {
                            if ($modoEdicion && $idRef > 0) {
                                $stmt = $pdo->prepare("
                                    UPDATE dbo.PlantillaReferencia
                                    SET Descripcion = :desc,
                                        Tipo = :tipo,
                                        Division = :division,
                                        Estado = :estado,
                                        FechaInicio = :fini,
                                        FechaFinal = :ffin,
                                        Nota = :nota
                                    WHERE idNo_Referencia = :id
                                ");
                                $stmt->execute([
                                    ':desc'     => $descripcion,
                                    ':tipo'     => $tipo,
                                    ':division' => $division,
                                    ':estado'   => $estado,
                                    ':fini'     => $fechaInicio,
                                    ':ffin'     => $fechaFinal,
                                    ':nota'     => $nota,
                                    ':id'       => $idRef,
                                ]);
                                $flashOk = "Plantilla #{$idRef} actualizada correctamente.";
                            } else {
                                $stmt = $pdo->prepare("
                                    INSERT INTO dbo.PlantillaReferencia
                                        (Descripcion, Tipo, Division, Estado, FechaInicio, FechaFinal, Nota)
                                    VALUES
                                        (:desc, :tipo, :division, :estado, :fini, :ffin, :nota)
                                ");
                                $stmt->execute([
                                    ':desc'     => $descripcion,
                                    ':tipo'     => $tipo,
                                    ':division' => $division,
                                    ':estado'   => $estado,
                                    ':fini'     => $fechaInicio,
                                    ':ffin'     => $fechaFinal,
                                    ':nota'     => $nota,
                                ]);
                                $flashOk = 'Plantilla de referencia registrada correctamente.';
                            }
                        }
                    } elseif ($action === 'toggle_estado_plantilla') {
                        Auth::requirePermission('PLANTILLAS.ESTADO');
                        $idRef = (int) ($_POST['idNo_Referencia'] ?? 0);
                        $nuevoEstado = strtoupper(self::strSub(trim((string) ($_POST['Estado'] ?? 'P')), 0, 1));
                        if ($idRef > 0 && in_array($nuevoEstado, $estadosValidos, true)) {
                            $pdo->prepare("
                                UPDATE dbo.PlantillaReferencia
                                SET Estado = :estado
                                WHERE idNo_Referencia = :id
                            ")->execute([':estado' => $nuevoEstado, ':id' => $idRef]);
                            $flashOk = "Estado de plantilla #{$idRef} actualizado a {$nuevoEstado}.";
                        }
                    } elseif ($action === 'carga_masiva_existencia_costos') {
                        if (!self::canImportPlantillas()) {
                            Auth::requirePermission('PLANTILLAS.IMPORTAR');
                        }

                        $idRef = (int) ($_POST['idNo_Referencia'] ?? 0);
                        $bodDefault = strtoupper(self::strSub(trim((string) ($_POST['BodegaDefault'] ?? '')), 0, 4));
                        $monedaDefault = strtoupper(self::strSub(trim((string) ($_POST['MonedaDefault'] ?? 'NIO')), 0, 3));
                        if ($monedaDefault === '') {
                            $monedaDefault = 'NIO';
                        }

                        $tasaCambio = PlantillaCostoService::normalizarTasaCambio($_POST['tasa_cambio'] ?? null);

                        $chkRef = $pdo->prepare("
                            SELECT UPPER(LTRIM(RTRIM(COALESCE(Estado, ''))))   AS Estado,
                                   UPPER(LTRIM(RTRIM(COALESCE(Division, '')))) AS Division
                            FROM dbo.PlantillaReferencia
                            WHERE idNo_Referencia = :id
                        ");
                        $chkRef->execute([':id' => $idRef]);
                        $refRow = $chkRef->fetch(PDO::FETCH_ASSOC);

                        if ($idRef <= 0 || !$refRow) {
                            $flashErr = 'Selecciona una plantilla válida antes de importar el CSV.';
                        } elseif ((string) ($refRow['Estado'] ?? '') === 'C') {
                            $flashErr = "La plantilla #{$idRef} está CERRADA (C) y no permite cargas masivas.";
                        } elseif (!in_array((string) ($refRow['Division'] ?? ''), $divisionesValidas, true)) {
                            $flashErr = "La plantilla #{$idRef} no tiene una División válida (FARMACO o CONSUMO).";
                        } else {
                            $file = $_FILES['archivo_csv_costos'] ?? null;
                            if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                                $flashErr = 'Selecciona un archivo CSV válido.';
                            } else {
                                $delimiter = self::readUploadedCsvDelimiter($file);
                                $handle = fopen((string) $file['tmp_name'], 'rb');
                                if ($handle === false) {
                                    $flashErr = 'No se pudo leer el archivo CSV.';
                                } else {
                                    $rowNum = 0;
                                    $procesadas = 0;
                                    $omitidas = 0;

                                    $stmtUpd = $pdo->prepare("
                                        UPDATE pec
                                           SET pec.Descripcion = COALESCE(:desc, pec.Descripcion),
                                               pec.Cantidad = :cant,
                                               pec.CostoUnitario = :cu,
                                               pec.CostoTotal = :ct,
                                               pec.CostoUnitarioLocal = :cul,
                                               pec.CostoTotalLocal = :ctl,
                                               pec.CostoUnitarioDolar = :cud,
                                               pec.CostoTotalDolar = :ctd,
                                               pec.ActualizadoEn = SYSUTCDATETIME()
                                          FROM dbo.PlantillaExistenciaCosto pec
                                         INNER JOIN dbo.PlantillaReferencia pr
                                                 ON pr.idNo_Referencia = pec.idNo_Referencia
                                         WHERE pec.idNo_Referencia = :ref
                                           AND UPPER(LTRIM(RTRIM(COALESCE(pr.Estado, '')))) <> 'C'
                                           AND pec.Bodega = :bod
                                           AND pec.Articulo = :art
                                           AND pec.Moneda = :mon
                                    ");

                                    $stmtIns = $pdo->prepare("
                                        INSERT INTO dbo.PlantillaExistenciaCosto
                                            (idNo_Referencia, Bodega, Articulo, Descripcion, Cantidad,
                                             CostoUnitario, CostoTotal, Moneda,
                                             CostoUnitarioLocal, CostoTotalLocal, CostoUnitarioDolar, CostoTotalDolar)
                                        VALUES
                                            (:ref, :bod, :art, :desc, :cant,
                                             :cu, :ct, :mon,
                                             :cul, :ctl, :cud, :ctd)
                                    ");

                                    $pdo->beginTransaction();
                                    try {
                                        while (($cols = fgetcsv($handle, 0, $delimiter)) !== false) {
                                            $rowNum++;
                                            if ($rowNum === 1) {
                                                $hdr = strtoupper(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) ($cols[0] ?? ''))));
                                                if (in_array($hdr, ['BODEGA', 'WAREHOUSE'], true)) {
                                                    continue;
                                                }
                                            }
                                            if (count(array_filter($cols, static fn($v) => trim((string) $v) !== '')) === 0) {
                                                continue;
                                            }

                                            $bod = strtoupper(self::strSub(trim((string) ($cols[0] ?? '')), 0, 4));
                                            if ($bod === '') {
                                                $bod = $bodDefault;
                                            }
                                            $art = strtoupper(self::strSub(trim((string) ($cols[1] ?? '')), 0, 20));
                                            $descRaw = trim((string) ($cols[2] ?? ''));
                                            $desc = $descRaw !== '' ? self::strSub($descRaw, 0, 120) : null;

                                            $cant = self::parseDecimal((string) ($cols[3] ?? '0'));
                                            $cu   = self::parseDecimal((string) ($cols[4] ?? '0'));
                                            $ct   = self::parseNullableDecimal((string) ($cols[5] ?? ''));
                                            $monRaw = strtoupper(self::strSub(trim((string) ($cols[6] ?? '')), 0, 3));
                                            $mon  = $monRaw !== '' ? $monRaw : $monedaDefault;

                                            $culCsv = isset($cols[7]) ? self::parseNullableDecimal((string) $cols[7]) : null;
                                            $ctlCsv = isset($cols[8]) ? self::parseNullableDecimal((string) $cols[8]) : null;
                                            $cudCsv = isset($cols[9]) ? self::parseNullableDecimal((string) $cols[9]) : null;
                                            $ctdCsv = isset($cols[10]) ? self::parseNullableDecimal((string) $cols[10]) : null;

                                            if ($bod === '' || $art === '') {
                                                $omitidas++;
                                                continue;
                                            }

                                            $calc = PlantillaCostoService::calcularCostosConvertidos(
                                                $mon,
                                                $cant,
                                                $cu,
                                                $ct,
                                                $tasaCambio,
                                                $culCsv,
                                                $ctlCsv,
                                                $cudCsv,
                                                $ctdCsv
                                            );

                                            $paramsRow = [
                                                ':ref'  => $idRef,
                                                ':bod'  => $bod,
                                                ':art'  => $art,
                                                ':desc' => $desc,
                                                ':cant' => $cant,
                                                ':cu'   => $calc['costo_unitario'],
                                                ':ct'   => $calc['costo_total'],
                                                ':mon'  => $calc['moneda'],
                                                ':cul'  => $calc['costo_unitario_local'],
                                                ':ctl'  => $calc['costo_total_local'],
                                                ':cud'  => $calc['costo_unitario_dolar'],
                                                ':ctd'  => $calc['costo_total_dolar'],
                                            ];

                                            $stmtUpd->execute($paramsRow);
                                            if ($stmtUpd->rowCount() === 0) {
                                                $stmtIns->execute($paramsRow);
                                            }
                                            $procesadas++;
                                        }
                                        $pdo->commit();
                                        $flashOk = "Plantilla #{$idRef} (Costos, TC {$tasaCambio}): {$procesadas} registros cargados/actualizados, {$omitidas} omitidos.";
                                    } catch (Throwable $txEx) {
                                        $pdo->rollBack();
                                        $flashErr = 'Error en carga masiva: ' . $txEx->getMessage();
                                    }
                                    fclose($handle);
                                }
                            }
                        }
                    } elseif ($action === 'carga_masiva_ex_lote' || $action === 'carga_masiva_ex_serie') {
                        if (!self::canImportPlantillas()) {
                            Auth::requirePermission('PLANTILLAS.IMPORTAR');
                        }

                        $tipoDetalle = $action === 'carga_masiva_ex_lote' ? 'lotes' : 'series';
                        $idRef = (int) ($_POST['idNo_Referencia'] ?? 0);
                        $chkRef = $pdo->prepare("SELECT 1 FROM dbo.PlantillaReferencia WHERE idNo_Referencia = :id");
                        $chkRef->execute([':id' => $idRef]);

                        if ($idRef <= 0 || $chkRef->fetchColumn() === false) {
                            $flashErr = 'Selecciona una plantilla válida antes de importar el CSV.';
                        } else {
                            $fileKey = $tipoDetalle === 'lotes' ? 'archivo_csv_lotes' : 'archivo_csv_series';
                            $file = $_FILES[$fileKey] ?? null;
                            if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                                $flashErr = 'Selecciona un archivo CSV válido.';
                            } else {
                                $delimiter = self::readUploadedCsvDelimiter($file);
                                $res = PlantillaDetalleService::importarCsv(
                                    $pdo,
                                    $tipoDetalle,
                                    $idRef,
                                    (string) $file['tmp_name'],
                                    $delimiter,
                                    static fn(string $v, int $s, ?int $l = null): string => self::strSub($v, $s, $l),
                                    static fn(string $v): float => self::parseDecimal($v)
                                );
                                $etiqueta = $tipoDetalle === 'lotes' ? 'Lotes' : 'Series';
                                $flashOk = "Plantilla #{$idRef} ({$etiqueta}): {$res['procesadas']} registros cargados/actualizados, {$res['omitidas']} omitidos.";
                            }
                        }
                    }
                } catch (Throwable $e) {
                    $flashErr = 'Error en operación: ' . $e->getMessage();
                }
            }
        }

        $filtroBuscar   = trim((string) ($_GET['q'] ?? ''));
        $filtroTipo     = strtoupper(self::strSub(trim((string) ($_GET['tipo'] ?? '')), 0, 1));
        $filtroDivision = strtoupper(trim((string) ($_GET['division'] ?? '')));
        $filtroEstado   = strtoupper(self::strSub(trim((string) ($_GET['estado'] ?? '')), 0, 1));

        if ($filtroTipo !== '' && !in_array($filtroTipo, $tiposValidos, true)) {
            $filtroTipo = '';
        }
        if ($filtroDivision !== '' && !in_array($filtroDivision, $divisionesValidas, true)) {
            $filtroDivision = '';
        }
        if ($filtroEstado !== '' && !in_array($filtroEstado, $estadosValidos, true)) {
            $filtroEstado = '';
        }

        $where = [];
        $params = [];

        if ($filtroBuscar !== '') {
            $where[] = '(CAST(p.idNo_Referencia AS varchar(20)) LIKE :q OR p.Descripcion LIKE :q OR p.Nota LIKE :q)';
            $params[':q'] = '%' . $filtroBuscar . '%';
        }
        if ($filtroTipo !== '') {
            $where[] = 'UPPER(LTRIM(RTRIM(COALESCE(p.Tipo, \'\')))) = :tipo';
            $params[':tipo'] = $filtroTipo;
        }
        if ($filtroDivision !== '') {
            $where[] = 'UPPER(LTRIM(RTRIM(COALESCE(p.Division, \'\')))) = :division';
            $params[':division'] = $filtroDivision;
        }
        if ($filtroEstado !== '') {
            $where[] = 'UPPER(LTRIM(RTRIM(COALESCE(p.Estado, \'\')))) = :estado';
            $params[':estado'] = $filtroEstado;
        }

        $sqlWhere = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

        $pecParts  = PlantillaCostoService::resumenSelectParts($pdo);
        $pecJoin   = $pecParts['join'];
        $pecSelect = $pecParts['select'];

        $stmt = $pdo->prepare("
            SELECT TOP (250)
                p.idNo_Referencia,
                p.Descripcion,
                p.Tipo,
                p.Division,
                p.Estado,
                p.FechaInicio,
                p.FechaFinal,
                p.Nota,
                {$pecSelect}
            FROM dbo.PlantillaReferencia p
            {$pecJoin}
            {$sqlWhere}
            GROUP BY
                p.idNo_Referencia,
                p.Descripcion,
                p.Tipo,
                p.Division,
                p.Estado,
                p.FechaInicio,
                p.FechaFinal,
                p.Nota
            ORDER BY p.idNo_Referencia DESC
        ");
        $stmt->execute($params);
        /** @var list<array<string, mixed>> $plantillas */
        $plantillas = $stmt->fetchAll();

        $conteosDetalle = PlantillaDetalleService::resumenConteos($pdo);

        $csrfToken = self::csrfToken();
        $title = 'Plantillas — FARCOSA WMS';

        $viewData = [
            'csrfToken'      => $csrfToken,
            'flashOk'        => $flashOk,
            'flashErr'       => $flashErr,
            'filtroBuscar'   => $filtroBuscar,
            'filtroTipo'     => $filtroTipo,
            'filtroDivision' => $filtroDivision,
            'filtroEstado'   => $filtroEstado,
            'plantillas'     => $plantillas,
            'conteosLotes'   => $conteosDetalle['lotes'],
            'conteosSeries'  => $conteosDetalle['series'],
            'canImport'      => self::canImportPlantillas(),
        ];

        ob_start();
        extract($viewData, EXTR_SKIP);
        require __DIR__ . '/../Views/plantillas.php';
        $contenido = ob_get_clean();
        $content = $contenido;
        require __DIR__ . '/../Views/layout.php';
    }
}