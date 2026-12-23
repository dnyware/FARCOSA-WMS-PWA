<?php
declare(strict_types=1);

require_once __DIR__ . '/../Config/db.php';
require_once __DIR__ . '/../Auth/Auth.php';

final class ArticulosController
{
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

    private static function parseBool(string $val): int
    {
        $v = strtoupper(trim($val));
        return in_array($v, ['1', 'SI', 'SÍ', 'TRUE', 'YES', 'Y', 'ACTIVO'], true) ? 1 : 0;
    }

    public static function handle(): void
    {
        Auth::requireLogin();
        Auth::requirePermission('ARTICULOS.VER');

        $pdo = db();

        $flashOk = null;
        $flashErr = null;
        $importReport = null;
        $openBulk = isset($_GET['bulk']) && $_GET['bulk'] === '1';

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!self::verifyCsrf()) {
                $flashErr = 'Token CSRF inválido o expirado. Recarga la página e intenta de nuevo.';
            } else {
                $action = (string) ($_POST['action'] ?? '');

                try {
                    if ($action === 'guardar_articulo') {
                        Auth::requirePermission('ARTICULOS.CREAR');

                        $modoEdicion   = (string) ($_POST['ModoEdicion'] ?? '0') === '1';
                        $articulo      = strtoupper(trim((string) ($_POST['Articulo'] ?? '')));
                        $descripcion   = trim((string) ($_POST['Descripcion'] ?? ''));
                        $um            = strtoupper(trim((string) ($_POST['UM'] ?? 'UND')));
                        $tipoProducto  = strtoupper(trim((string) ($_POST['TipoProducto'] ?? 'ESTANDAR')));
                        $proveedor     = trim((string) ($_POST['Proveedor'] ?? ''));
                        $categoria     = trim((string) ($_POST['Categoria'] ?? ''));
                        $division      = trim((string) ($_POST['Division'] ?? ''));
                        $requiereLote  = isset($_POST['RequiereLote']) ? 1 : 0;
                        $requiereSerie = isset($_POST['RequiereSerie']) ? 1 : 0;
                        $activo        = isset($_POST['Activo']) ? 1 : 0;

                        if ($articulo === '' || $descripcion === '') {
                            $flashErr = 'Artículo y Descripción son obligatorios.';
                        } else {
                            $umFinal   = $um !== '' ? $um : 'UND';
                            $tipoFinal = $tipoProducto !== '' ? $tipoProducto : 'ESTANDAR';

                            if ($modoEdicion) {
                                $stmt = $pdo->prepare("
                                    UPDATE dbo.Articulos
                                    SET Descripcion = :desc,
                                        UM = :um,
                                        TipoProducto = :tipo,
                                        RequiereLote = :lote,
                                        RequiereSerie = :serie,
                                        Activo = :activo,
                                        Division = :division,
                                        Categoria = :categoria,
                                        Proveedor = :proveedor
                                    WHERE Articulo = :articulo
                                ");
                                $stmt->execute([
                                    ':desc'      => $descripcion,
                                    ':um'        => $umFinal,
                                    ':tipo'      => $tipoFinal,
                                    ':lote'      => $requiereLote,
                                    ':serie'     => $requiereSerie,
                                    ':activo'    => $activo,
                                    ':division'  => $division !== '' ? $division : null,
                                    ':categoria' => $categoria !== '' ? $categoria : null,
                                    ':proveedor' => $proveedor !== '' ? $proveedor : null,
                                    ':articulo'  => $articulo,
                                ]);
                                $flashOk = "Artículo {$articulo} actualizado correctamente.";
                            } else {
                                $chk = $pdo->prepare("SELECT 1 FROM dbo.Articulos WHERE Articulo = :articulo");
                                $chk->execute([':articulo' => $articulo]);
                                if ($chk->fetchColumn() !== false) {
                                    $flashErr = "El artículo {$articulo} ya existe.";
                                } else {
                                    $stmt = $pdo->prepare("
                                        INSERT INTO dbo.Articulos
                                            (Articulo, Descripcion, UM, TipoProducto, RequiereLote, RequiereSerie, Activo, Division, Categoria, Proveedor)
                                        VALUES
                                            (:articulo, :desc, :um, :tipo, :lote, :serie, :activo, :division, :categoria, :proveedor)
                                    ");
                                    $stmt->execute([
                                        ':articulo'  => $articulo,
                                        ':desc'      => $descripcion,
                                        ':um'        => $umFinal,
                                        ':tipo'      => $tipoFinal,
                                        ':lote'      => $requiereLote,
                                        ':serie'     => $requiereSerie,
                                        ':activo'    => $activo,
                                        ':division'  => $division !== '' ? $division : null,
                                        ':categoria' => $categoria !== '' ? $categoria : null,
                                        ':proveedor' => $proveedor !== '' ? $proveedor : null,
                                    ]);
                                    $flashOk = "Artículo {$articulo} guardado correctamente.";
                                }
                            }
                        }
                    } elseif ($action === 'toggle_estado') {
                        Auth::requirePermission('ARTICULOS.ESTADO');
                        $articulo    = strtoupper(trim((string) ($_POST['Articulo'] ?? '')));
                        $nuevoEstado = (int) ($_POST['Activo'] ?? 0) === 1 ? 1 : 0;
                        if ($articulo !== '') {
                            $pdo->prepare("
                                UPDATE dbo.Articulos
                                SET Activo = :activo
                                WHERE Articulo = :articulo
                            ")->execute([
                                ':activo'   => $nuevoEstado,
                                ':articulo' => $articulo,
                            ]);
                            $flashOk = $nuevoEstado === 1
                                ? "Artículo {$articulo} activado."
                                : "Artículo {$articulo} inactivado.";
                        }
                    } elseif ($action === 'carga_masiva_csv') {
                        Auth::requirePermission('ARTICULOS.IMPORTAR');
                        $openBulk = true;

                        $umDef        = strtoupper(trim((string) ($_POST['UMDefault'] ?? 'UND')));
                        $tipoDef      = strtoupper(trim((string) ($_POST['TipoProductoDefault'] ?? 'ESTANDAR')));
                        $modoUpdate   = isset($_POST['ActualizarExistentes']);

                        $file = $_FILES['archivo_csv'] ?? null;
                        if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                            $flashErr = 'Selecciona un archivo CSV válido para procesar la carga masiva.';
                        } elseif (!is_uploaded_file((string) $file['tmp_name'])) {
                            $flashErr = 'Archivo subido no válido.';
                        } else {
                            $handle = fopen((string) $file['tmp_name'], 'rb');
                            if ($handle === false) {
                                $flashErr = 'No se pudo leer el archivo CSV.';
                            } else {
                                $firstLine = fgets($handle);
                                if ($firstLine === false) {
                                    $flashErr = 'El archivo CSV está vacío.';
                                } else {
                                    $cleanFirst = preg_replace('/^\xEF\xBB\xBF/', '', $firstLine) ?? $firstLine;
                                    $delimiter = self::detectDelimiter($cleanFirst);
                                    rewind($handle);

                                    $rowNum = 0;
                                    $insertados = 0;
                                    $actualizados = 0;
                                    $omitidos = 0;
                                    $errores = [];

                                    $pdo->beginTransaction();
                                    try {
                                        while (($cols = fgetcsv($handle, 0, $delimiter)) !== false) {
                                            $rowNum++;
                                            if ($rowNum === 1) {
                                                $cols[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) ($cols[0] ?? '')) ?? '';
                                                $hdr = strtoupper(trim((string) ($cols[0] ?? '')));
                                                if (in_array($hdr, ['ARTICULO', 'ARTÍCULO', 'CODIGO', 'SKU'], true)) {
                                                    continue;
                                                }
                                            }

                                            if (count(array_filter($cols, static fn($v) => trim((string) $v) !== '')) === 0) {
                                                continue;
                                            }

                                            // Orden: ARTICULO | DESCRIPCION | UM | TIPOPRODUCTO | PROVEEDOR | CATEGORIA | DIVISION | LOTE | SERIE | ACTIVO
                                            $articulo    = strtoupper(trim((string) ($cols[0] ?? '')));
                                            $descripcion = trim((string) ($cols[1] ?? ''));
                                            $umFila      = strtoupper(trim((string) ($cols[2] ?? '')));
                                            $tipoFila    = strtoupper(trim((string) ($cols[3] ?? '')));
                                            $proveedor   = trim((string) ($cols[4] ?? ''));
                                            $categoria   = trim((string) ($cols[5] ?? ''));
                                            $division    = trim((string) ($cols[6] ?? ''));
                                            $loteFila    = isset($cols[7]) && trim((string) $cols[7]) !== '' ? self::parseBool((string) $cols[7]) : 0;
                                            $serieFila   = isset($cols[8]) && trim((string) $cols[8]) !== '' ? self::parseBool((string) $cols[8]) : 0;
                                            $activoFila  = isset($cols[9]) && trim((string) $cols[9]) !== '' ? self::parseBool((string) $cols[9]) : 1;

                                            if ($articulo === '' || $descripcion === '') {
                                                $omitidos++;
                                                $errores[] = "Fila {$rowNum}: Articulo o Descripcion vacíos.";
                                                continue;
                                            }

                                            $umFinal   = $umFila !== '' ? $umFila : ($umDef !== '' ? $umDef : 'UND');
                                            $tipoFinal = $tipoFila !== '' ? $tipoFila : ($tipoDef !== '' ? $tipoDef : 'ESTANDAR');

                                            $chk = $pdo->prepare("SELECT 1 FROM dbo.Articulos WHERE Articulo = :articulo");
                                            $chk->execute([':articulo' => $articulo]);
                                            $existe = $chk->fetchColumn() !== false;

                                            if ($existe) {
                                                if ($modoUpdate) {
                                                    $pdo->prepare("
                                                        UPDATE dbo.Articulos
                                                        SET Descripcion = :desc,
                                                            UM = :um,
                                                            TipoProducto = :tipo,
                                                            RequiereLote = :lote,
                                                            RequiereSerie = :serie,
                                                            Activo = :activo,
                                                            Division = COALESCE(:division, Division),
                                                            Categoria = COALESCE(:categoria, Categoria),
                                                            Proveedor = COALESCE(:proveedor, Proveedor)
                                                        WHERE Articulo = :articulo
                                                    ")->execute([
                                                        ':desc'      => $descripcion,
                                                        ':um'        => $umFinal,
                                                        ':tipo'      => $tipoFinal,
                                                        ':lote'      => $loteFila,
                                                        ':serie'     => $serieFila,
                                                        ':activo'    => $activoFila,
                                                        ':division'  => $division !== '' ? $division : null,
                                                        ':categoria' => $categoria !== '' ? $categoria : null,
                                                        ':proveedor' => $proveedor !== '' ? $proveedor : null,
                                                        ':articulo'  => $articulo,
                                                    ]);
                                                    $actualizados++;
                                                } else {
                                                    $omitidos++;
                                                }
                                            } else {
                                                $pdo->prepare("
                                                    INSERT INTO dbo.Articulos
                                                        (Articulo, Descripcion, UM, TipoProducto, RequiereLote, RequiereSerie, Activo, Division, Categoria, Proveedor)
                                                    VALUES
                                                        (:articulo, :desc, :um, :tipo, :lote, :serie, :activo, :division, :categoria, :proveedor)
                                                ")->execute([
                                                    ':articulo'  => $articulo,
                                                    ':desc'      => $descripcion,
                                                    ':um'        => $umFinal,
                                                    ':tipo'      => $tipoFinal,
                                                    ':lote'      => $loteFila,
                                                    ':serie'     => $serieFila,
                                                    ':activo'    => $activoFila,
                                                    ':division'  => $division !== '' ? $division : null,
                                                    ':categoria' => $categoria !== '' ? $categoria : null,
                                                    ':proveedor' => $proveedor !== '' ? $proveedor : null,
                                                ]);
                                                $insertados++;
                                            }
                                        }
                                        $pdo->commit();
                                        $importReport = [
                                            'insertados'   => $insertados,
                                            'actualizados' => $actualizados,
                                            'omitidos'     => $omitidos,
                                            'errores'      => array_slice($errores, 0, 15),
                                        ];
                                        $flashOk = "Carga masiva procesada: {$insertados} insertados, {$actualizados} actualizados, {$omitidos} omitidos.";
                                    } catch (Throwable $txEx) {
                                        $pdo->rollBack();
                                        $flashErr = 'Error al importar CSV: ' . $txEx->getMessage();
                                    }
                                }
                                fclose($handle);
                            }
                        }
                    }
                } catch (Throwable $e) {
                    $flashErr = 'Error en operación: ' . $e->getMessage();
                }
            }
        }

        if (isset($_GET['template']) && $_GET['template'] === 'csv') {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="plantilla_articulos.csv"');
            echo "\xEF\xBB\xBF";
            $out = fopen('php://output', 'wb');
            fputcsv($out, ['ARTICULO', 'DESCRIPCION', 'UM', 'TIPOPRODUCTO', 'PROVEEDOR', 'CATEGORIA', 'DIVISION', 'LOTE', 'SERIE', 'ACTIVO']);
            fputcsv($out, ['ART-001', 'Ejemplo Complejo B 500mg', 'CJ', 'FARMA', 'SAGA', 'Vitaminas', 'Farmaco', '1', '0', '1']);
            fputcsv($out, ['ART-002', 'Ejemplo Estufa Gas 20"', 'UND', 'CONSUMO', 'Makita', 'Cocinas', 'Consumo', '0', '1', '1']);
            fclose($out);
            exit;
        }

        $filtroEstado    = (string) ($_GET['estado'] ?? 'todos');
        $filtroBuscar    = trim((string) ($_GET['q'] ?? ''));
        $filtroTipo      = trim((string) ($_GET['tipo'] ?? ''));
        $filtroProveedor = trim((string) ($_GET['proveedor'] ?? ''));
        $filtroCategoria = trim((string) ($_GET['categoria'] ?? ''));
        $filtroDivision  = trim((string) ($_GET['division'] ?? ''));
        $limit           = (int) ($_GET['limit'] ?? 25);
        if (!in_array($limit, [10, 25, 50, 100, 250], true)) {
            $limit = 25;
        }

        $where = [];
        $params = [];

        if ($filtroEstado === 'activos') {
            $where[] = 'Activo = 1';
        } elseif ($filtroEstado === 'inactivos') {
            $where[] = 'Activo = 0';
        }
        if ($filtroTipo !== '') {
            $where[] = 'TipoProducto LIKE :tipo';
            $params[':tipo'] = '%' . $filtroTipo . '%';
        }
        if ($filtroProveedor !== '') {
            $where[] = 'Proveedor LIKE :proveedor';
            $params[':proveedor'] = '%' . $filtroProveedor . '%';
        }
        if ($filtroCategoria !== '') {
            $where[] = 'Categoria LIKE :categoria';
            $params[':categoria'] = '%' . $filtroCategoria . '%';
        }
        if ($filtroDivision !== '') {
            $where[] = 'Division LIKE :division';
            $params[':division'] = '%' . $filtroDivision . '%';
        }
        if ($filtroBuscar !== '') {
            $where[] = '(Articulo LIKE :q OR Descripcion LIKE :q)';
            $params[':q'] = '%' . $filtroBuscar . '%';
        }

        $sqlWhere = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

        $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM dbo.Articulos {$sqlWhere}");
        $stmtCount->execute($params);
        $totalRegistros = (int) $stmtCount->fetchColumn();

        $sqlList = "
            SELECT TOP ({$limit})
                Articulo, Descripcion, UM, TipoProducto,
                RequiereLote, RequiereSerie, Activo,
                Division, Categoria, Proveedor
            FROM dbo.Articulos
            {$sqlWhere}
            ORDER BY Articulo ASC
        ";
        $stmtList = $pdo->prepare($sqlList);
        $stmtList->execute($params);
        /** @var list<array<string, mixed>> $articulos */
        $articulos = $stmtList->fetchAll();

        $csrfToken = self::csrfToken();
        $title = 'Artículos — FARCOSA WMS';

        $viewData = [
            'csrfToken'       => $csrfToken,
            'flashOk'         => $flashOk,
            'flashErr'        => $flashErr,
            'importReport'    => $importReport,
            'openBulk'        => $openBulk,
            'filtroEstado'    => $filtroEstado,
            'filtroBuscar'    => $filtroBuscar,
            'filtroTipo'      => $filtroTipo,
            'filtroProveedor' => $filtroProveedor,
            'filtroCategoria' => $filtroCategoria,
            'filtroDivision'  => $filtroDivision,
            'limit'           => $limit,
            'totalRegistros'  => $totalRegistros,
            'articulos'       => $articulos,
        ];

        ob_start();
        extract($viewData, EXTR_SKIP);
        require __DIR__ . '/../Views/articulos.php';
        $contenido = ob_get_clean();
        $content = $contenido;
        require __DIR__ . '/../Views/layout.php';
    }
}