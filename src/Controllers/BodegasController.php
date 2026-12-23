<?php
declare(strict_types=1);

require_once __DIR__ . '/../Config/db.php';
require_once __DIR__ . '/../Auth/Auth.php';

final class BodegasController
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
        return in_array($v, ['1', 'SI', 'SÍ', 'TRUE', 'YES', 'Y', 'ACTIVO', 'ACTIVA'], true) ? 1 : 0;
    }

    public static function handle(): void
    {
        Auth::requireLogin();
        $route = (string) ($_GET['r'] ?? 'bodegas');

        if ($route === 'ubicaciones') {
            if (!Auth::can('UBICACIONES.VER') && !Auth::can('BODEGAS.VER')) {
                Auth::requirePermission('UBICACIONES.VER');
            }
        } else {
            Auth::requirePermission('BODEGAS.VER');
        }

        $pdo = db();
        $flashOk = null;
        $flashErr = null;
        $openModalUbicaciones = ($route === 'ubicaciones') || (isset($_GET['modal_ubic']) && $_GET['modal_ubic'] === '1');

        $bodegaActivaModal = strtoupper(trim((string) ($_GET['bodega_modal'] ?? ($_POST['BodegaModal'] ?? ''))));

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!self::verifyCsrf()) {
                $flashErr = 'Token CSRF inválido o expirado. Recarga la página e intenta de nuevo.';
            } else {
                $action = (string) ($_POST['action'] ?? '');

                try {
                    if ($action === 'guardar_bodega') {
                        Auth::requirePermission('BODEGAS.CREAR');

                        $modoEdicion = (string) ($_POST['ModoEdicion'] ?? '0') === '1';
                        $bodega      = strtoupper(trim((string) ($_POST['Bodega'] ?? '')));
                        $nombre      = trim((string) ($_POST['Nombre'] ?? ''));
                        $tipoBodega  = strtoupper(trim((string) ($_POST['TipoBodega'] ?? 'GENERAL')));
                        $activo      = isset($_POST['Activo']) ? 1 : 0;

                        if ($bodega === '' || strlen($bodega) > 4 || $nombre === '') {
                            $flashErr = 'Código de bodega (máx. 4 caracteres) y Nombre son obligatorios.';
                        } else {
                            $tipoFinal = $tipoBodega !== '' ? substr($tipoBodega, 0, 15) : 'GENERAL';

                            if ($modoEdicion) {
                                $stmt = $pdo->prepare("
                                    UPDATE dbo.Bodegas
                                    SET Nombre = :nombre,
                                        TipoBodega = :tipo,
                                        Activo = :activo
                                    WHERE Bodega = :bodega
                                ");
                                $stmt->execute([
                                    ':nombre' => $nombre,
                                    ':tipo'   => $tipoFinal,
                                    ':activo' => $activo,
                                    ':bodega' => $bodega,
                                ]);
                                $flashOk = "Bodega {$bodega} actualizada correctamente.";
                            } else {
                                $chk = $pdo->prepare("SELECT 1 FROM dbo.Bodegas WHERE Bodega = :bodega");
                                $chk->execute([':bodega' => $bodega]);
                                if ($chk->fetchColumn() !== false) {
                                    $flashErr = "La bodega {$bodega} ya existe.";
                                } else {
                                    $stmt = $pdo->prepare("
                                        INSERT INTO dbo.Bodegas (Bodega, Nombre, TipoBodega, Activo)
                                        VALUES (:bodega, :nombre, :tipo, :activo)
                                    ");
                                    $stmt->execute([
                                        ':bodega' => $bodega,
                                        ':nombre' => $nombre,
                                        ':tipo'   => $tipoFinal,
                                        ':activo' => $activo,
                                    ]);
                                    $flashOk = "Bodega {$bodega} guardada correctamente.";
                                }
                            }
                        }
                    } elseif ($action === 'toggle_bodega') {
                        Auth::requirePermission('BODEGAS.ESTADO');
                        $bodega      = strtoupper(trim((string) ($_POST['Bodega'] ?? '')));
                        $nuevoEstado = (int) ($_POST['Activo'] ?? 0) === 1 ? 1 : 0;
                        if ($bodega !== '') {
                            $pdo->prepare("UPDATE dbo.Bodegas SET Activo = :activo WHERE Bodega = :bodega")
                                ->execute([':activo' => $nuevoEstado, ':bodega' => $bodega]);
                            $flashOk = $nuevoEstado === 1 ? "Bodega {$bodega} activada." : "Bodega {$bodega} inactivada.";
                        }
                    } elseif ($action === 'guardar_ubicacion') {
                        Auth::requirePermission('UBICACIONES.CREAR');

                        $modoEdicion   = (string) ($_POST['ModoEdicionUbic'] ?? '0') === '1';
                        $bodega        = strtoupper(trim((string) ($_POST['Bodega'] ?? '')));
                        $locOriginal   = strtoupper(trim((string) ($_POST['LocalizacionOriginal'] ?? '')));
                        $localizacion  = strtoupper(trim((string) ($_POST['LocalizacionNombre'] ?? '')));
                        $rack          = strtoupper(trim((string) ($_POST['Rack'] ?? '')));
                        $activa        = isset($_POST['Activa']) ? 1 : 0;
                        $bodegaActivaModal = $bodega;
                        $openModalUbicaciones = true;

                        if ($bodega === '' || $localizacion === '' || strlen($localizacion) > 12) {
                            $flashErr = 'Bodega y Ubicación (máx. 12 caracteres) son obligatorios.';
                        } else {
                            $rackFinal = $rack !== '' ? substr($rack, 0, 15) : null;

                            if ($modoEdicion) {
                                $claveBase = $locOriginal !== '' ? $locOriginal : $localizacion;

                                if ($claveBase !== $localizacion) {
                                    $dup = $pdo->prepare("
                                        SELECT 1 FROM dbo.Localizaciones
                                        WHERE Bodega = :bodega AND LocalizacionNombre = :locNueva
                                    ");
                                    $dup->execute([':bodega' => $bodega, ':locNueva' => $localizacion]);
                                    if ($dup->fetchColumn() !== false) {
                                        $flashErr = "Ya existe la ubicación {$localizacion} en la bodega {$bodega}.";
                                    }
                                }

                                if ($flashErr === null) {
                                    $stmt = $pdo->prepare("
                                        UPDATE dbo.Localizaciones
                                        SET LocalizacionNombre = :locNueva,
                                            Rack = :rack,
                                            Activa = :activa
                                        WHERE Bodega = :bodega AND LocalizacionNombre = :locBase
                                    ");
                                    $stmt->execute([
                                        ':locNueva' => $localizacion,
                                        ':rack'     => $rackFinal,
                                        ':activa'   => $activa,
                                        ':bodega'   => $bodega,
                                        ':locBase'  => $claveBase,
                                    ]);
                                    $flashOk = $claveBase !== $localizacion
                                        ? "Ubicación renombrada de {$claveBase} a {$localizacion} en bodega {$bodega}."
                                        : "Ubicación {$localizacion} en bodega {$bodega} actualizada.";
                                }
                            } else {
                                $chk = $pdo->prepare("
                                    SELECT 1 FROM dbo.Localizaciones
                                    WHERE Bodega = :bodega AND LocalizacionNombre = :loc
                                ");
                                $chk->execute([':bodega' => $bodega, ':loc' => $localizacion]);
                                if ($chk->fetchColumn() !== false) {
                                    $flashErr = "La ubicación {$localizacion} ya existe en la bodega {$bodega}.";
                                } else {
                                    $stmt = $pdo->prepare("
                                        INSERT INTO dbo.Localizaciones (Bodega, LocalizacionNombre, Rack, Activa)
                                        VALUES (:bodega, :loc, :rack, :activa)
                                    ");
                                    $stmt->execute([
                                        ':bodega' => $bodega,
                                        ':loc'    => $localizacion,
                                        ':rack'   => $rackFinal,
                                        ':activa' => $activa,
                                    ]);
                                    $flashOk = "Ubicación {$localizacion} agregada a bodega {$bodega}.";
                                }
                            }
                        }
                    } elseif ($action === 'toggle_ubicacion') {
                        Auth::requirePermission('UBICACIONES.ESTADO');
                        $bodega       = strtoupper(trim((string) ($_POST['Bodega'] ?? '')));
                        $localizacion = strtoupper(trim((string) ($_POST['LocalizacionNombre'] ?? '')));
                        $nuevoEstado  = (int) ($_POST['Activa'] ?? 0) === 1 ? 1 : 0;
                        $bodegaActivaModal = strtoupper(trim((string) ($_POST['BodegaModal'] ?? $bodega)));
                        $openModalUbicaciones = true;

                        if ($bodega !== '' && $localizacion !== '') {
                            $pdo->prepare("
                                UPDATE dbo.Localizaciones
                                SET Activa = :activa
                                WHERE Bodega = :bodega AND LocalizacionNombre = :loc
                            ")->execute([
                                ':activa' => $nuevoEstado,
                                ':bodega' => $bodega,
                                ':loc'    => $localizacion,
                            ]);
                            $flashOk = $nuevoEstado === 1
                                ? "Ubicación {$localizacion} activada."
                                : "Ubicación {$localizacion} inactivada.";
                        }
                    } elseif ($action === 'carga_masiva_ubicaciones') {
                        Auth::requirePermission('UBICACIONES.IMPORTAR');
                        $bodegaDef = strtoupper(trim((string) ($_POST['BodegaDefault'] ?? '')));
                        $modoUpdate = isset($_POST['ActualizarExistentes']);
                        $bodegaActivaModal = $bodegaDef;
                        $openModalUbicaciones = true;

                        $file = $_FILES['archivo_csv_ubic'] ?? null;
                        if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                            $flashErr = 'Selecciona un archivo CSV válido para importar ubicaciones.';
                        } elseif (!is_uploaded_file((string) $file['tmp_name'])) {
                            $flashErr = 'Archivo CSV no válido.';
                        } else {
                            $handle = fopen((string) $file['tmp_name'], 'rb');
                            if ($handle === false) {
                                $flashErr = 'No se pudo leer el archivo CSV de ubicaciones.';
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

                                    $pdo->beginTransaction();
                                    try {
                                        while (($cols = fgetcsv($handle, 0, $delimiter)) !== false) {
                                            $rowNum++;
                                            if ($rowNum === 1) {
                                                $cols[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) ($cols[0] ?? '')) ?? '';
                                                $hdr = strtoupper(trim((string) ($cols[0] ?? '')));
                                                if (in_array($hdr, ['BODEGA', 'LOCALIZACION', 'LOCALIZACIONNOMBRE'], true)) {
                                                    continue;
                                                }
                                            }
                                            if (count(array_filter($cols, static fn($v) => trim((string) $v) !== '')) === 0) {
                                                continue;
                                            }

                                            $bodFila = strtoupper(trim((string) ($cols[0] ?? '')));
                                            $locFila = strtoupper(trim((string) ($cols[1] ?? '')));
                                            $rackFila = strtoupper(trim((string) ($cols[2] ?? '')));
                                            $actFila = isset($cols[3]) && trim((string) $cols[3]) !== '' ? self::parseBool((string) $cols[3]) : 1;

                                            $bodFinal = $bodFila !== '' ? $bodFila : $bodegaDef;
                                            if ($bodFinal === '' || $locFila === '') {
                                                $omitidos++;
                                                continue;
                                            }

                                            $chk = $pdo->prepare("
                                                SELECT 1 FROM dbo.Localizaciones
                                                WHERE Bodega = :bodega AND LocalizacionNombre = :loc
                                            ");
                                            $chk->execute([':bodega' => $bodFinal, ':loc' => $locFila]);
                                            $existe = $chk->fetchColumn() !== false;

                                            if ($existe) {
                                                if ($modoUpdate) {
                                                    $pdo->prepare("
                                                        UPDATE dbo.Localizaciones
                                                        SET Rack = :rack, Activa = :activa
                                                        WHERE Bodega = :bodega AND LocalizacionNombre = :loc
                                                    ")->execute([
                                                        ':rack'   => $rackFila !== '' ? substr($rackFila, 0, 15) : null,
                                                        ':activa' => $actFila,
                                                        ':bodega' => $bodFinal,
                                                        ':loc'    => $locFila,
                                                    ]);
                                                    $actualizados++;
                                                } else {
                                                    $omitidos++;
                                                }
                                            } else {
                                                $pdo->prepare("
                                                    INSERT INTO dbo.Localizaciones (Bodega, LocalizacionNombre, Rack, Activa)
                                                    VALUES (:bodega, :loc, :rack, :activa)
                                                ")->execute([
                                                    ':bodega' => $bodFinal,
                                                    ':loc'    => $locFila,
                                                    ':rack'   => $rackFila !== '' ? substr($rackFila, 0, 15) : null,
                                                    ':activa' => $actFila,
                                                ]);
                                                $insertados++;
                                            }
                                        }
                                        $pdo->commit();
                                        $flashOk = "Ubicaciones CSV: {$insertados} insertadas, {$actualizados} actualizadas, {$omitidos} omitidas.";
                                    } catch (Throwable $txEx) {
                                        $pdo->rollBack();
                                        $flashErr = 'Error importando ubicaciones: ' . $txEx->getMessage();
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

        if (isset($_GET['template']) && $_GET['template'] === 'ubicaciones_csv') {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="plantilla_localizaciones.csv"');
            echo "\xEF\xBB\xBF";
            $out = fopen('php://output', 'wb');
            fputcsv($out, ['BODEGA', 'LOCALIZACIONNOMBRE', 'RACK', 'ACTIVA']);
            fputcsv($out, ['C01', 'PAME', 'RACK-A1', '1']);
            fputcsv($out, ['F01', 'FAR01', 'RACK-F1', '1']);
            fclose($out);
            exit;
        }

        $filtroBuscar = trim((string) ($_GET['q'] ?? ''));
        $filtroTipo   = strtoupper(trim((string) ($_GET['tipo'] ?? '')));
        $filtroEstado = (string) ($_GET['estado'] ?? 'todos');

        $whereBod = [];
        $paramsBod = [];

        if ($filtroBuscar !== '') {
            $whereBod[] = '(b.Bodega LIKE :q OR b.Nombre LIKE :q)';
            $paramsBod[':q'] = '%' . $filtroBuscar . '%';
        }
        if ($filtroTipo !== '') {
            $whereBod[] = 'b.TipoBodega LIKE :tipo';
            $paramsBod[':tipo'] = '%' . $filtroTipo . '%';
        }
        if ($filtroEstado === 'activos') {
            $whereBod[] = 'b.Activo = 1';
        } elseif ($filtroEstado === 'inactivos') {
            $whereBod[] = 'b.Activo = 0';
        }
        $sqlWhereBod = $whereBod ? ('WHERE ' . implode(' AND ', $whereBod)) : '';

        $stmtBod = $pdo->prepare("
            SELECT
                b.Bodega,
                b.Nombre,
                b.TipoBodega,
                b.Activo,
                COUNT(l.LocalizacionNombre) AS TotalUbicaciones,
                SUM(CASE WHEN l.Activa = 1 THEN 1 ELSE 0 END) AS UbicacionesActivas
            FROM dbo.Bodegas b
            LEFT JOIN dbo.Localizaciones l ON l.Bodega = b.Bodega
            {$sqlWhereBod}
            GROUP BY b.Bodega, b.Nombre, b.TipoBodega, b.Activo
            ORDER BY b.Bodega ASC
        ");
        $stmtBod->execute($paramsBod);
        /** @var list<array<string, mixed>> $bodegas */
        $bodegas = $stmtBod->fetchAll();

        $filtroBodUbic = strtoupper(trim((string) ($_GET['bod_ubic'] ?? $bodegaActivaModal)));
        $filtroRack    = strtoupper(trim((string) ($_GET['rack'] ?? '')));

        $whereUbic = [];
        $paramsUbic = [];
        if ($filtroBodUbic !== '') {
            $whereUbic[] = 'l.Bodega = :bod';
            $paramsUbic[':bod'] = $filtroBodUbic;
        }
        if ($filtroRack !== '') {
            $whereUbic[] = 'l.Rack LIKE :rack';
            $paramsUbic[':rack'] = '%' . $filtroRack . '%';
        }
        $sqlWhereUbic = $whereUbic ? ('WHERE ' . implode(' AND ', $whereUbic)) : '';

        $stmtUbic = $pdo->prepare("
            SELECT TOP (250)
                l.Bodega,
                l.LocalizacionNombre,
                l.Rack,
                l.Activa,
                b.Nombre AS NombreBodega
            FROM dbo.Localizaciones l
            INNER JOIN dbo.Bodegas b ON b.Bodega = l.Bodega
            {$sqlWhereUbic}
            ORDER BY l.Bodega ASC, l.Rack ASC, l.LocalizacionNombre ASC
        ");
        $stmtUbic->execute($paramsUbic);
        /** @var list<array<string, mixed>> $ubicaciones */
        $ubicaciones = $stmtUbic->fetchAll();

        $todasBodegas = $pdo->query("SELECT Bodega, Nombre FROM dbo.Bodegas ORDER BY Bodega ASC")->fetchAll();

        $csrfToken = self::csrfToken();
        $title = 'Bodegas y Ubicaciones — FARCOSA WMS';

        $viewData = [
            'csrfToken'            => $csrfToken,
            'flashOk'              => $flashOk,
            'flashErr'             => $flashErr,
            'filtroBuscar'         => $filtroBuscar,
            'filtroTipo'           => $filtroTipo,
            'filtroEstado'         => $filtroEstado,
            'filtroBodUbic'        => $filtroBodUbic,
            'filtroRack'           => $filtroRack,
            'bodegas'              => $bodegas,
            'ubicaciones'          => $ubicaciones,
            'todasBodegas'         => $todasBodegas,
            'openModalUbicaciones' => $openModalUbicaciones,
            'bodegaActivaModal'    => $bodegaActivaModal !== '' ? $bodegaActivaModal : $filtroBodUbic,
        ];

        ob_start();
        extract($viewData, EXTR_SKIP);
        require __DIR__ . '/../Views/bodegas.php';
        $contenido = ob_get_clean();
        $content = $contenido;
        require __DIR__ . '/../Views/layout.php';
    }
}