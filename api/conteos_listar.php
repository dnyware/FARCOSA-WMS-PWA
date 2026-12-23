<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido. Use GET.']);
    exit;
}

$serverName = getenv('DB_HOST') ?: '127.0.0.1';
$database   = getenv('DB_NAME') ?: 'WMSApp_FARCOSA';
$username   = getenv('DB_USER') ?: 'sa';
$password   = getenv('DB_PASS') ?: 'Farcosa1.*';

try {
    $pdo = new PDO(
        "sqlsrv:Server={$serverName};Database={$database};TrustServerCertificate=true",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Error de conexión a SQL Server.']);
    exit;
}

$idRef      = (int)($_GET['idNo_Referencia'] ?? 0);
$bodega     = strtoupper(substr(trim((string)($_GET['bodega'] ?? '')), 0, 4));
$rack       = strtoupper(substr(trim((string)($_GET['rack'] ?? '')), 0, 15));
$conteo     = (int)($_GET['conteo'] ?? 0);
$usuario    = strtoupper(substr(trim((string)($_GET['usuario'] ?? '')), 0, 20));
$includeAll = (string)($_GET['includeAll'] ?? '0') === '1';
$top        = min(500, max(1, (int)($_GET['limit'] ?? 200)));

try {
    $where  = [];
    $params = [];

    if ($idRef > 0) {
        $where[] = 'ic.idNo_Referencia = :idRef';
        $params[':idRef'] = $idRef;
    }
    if ($bodega !== '') {
        $where[] = 'UPPER(LTRIM(RTRIM(ic.Bodega))) = :bodega';
        $params[':bodega'] = $bodega;
    }
    if ($rack !== '') {
        $where[] = 'UPPER(LTRIM(RTRIM(COALESCE(ic.Rack, \'\')))) = :rack';
        $params[':rack'] = $rack;
    }
    if ($conteo > 0) {
        $where[] = 'ic.Conteo = :conteo';
        $params[':conteo'] = $conteo;
    }
    if ($usuario !== '' && !$includeAll) {
        $where[] = 'UPPER(LTRIM(RTRIM(COALESCE(ic.Createby, \'\')))) = :usuario';
        $params[':usuario'] = $usuario;
    }

    $sqlWhere = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $sql = "
        SELECT TOP ({$top})
            ic.idNo_general,
            ic.ClientUuid,
            ic.idNo_Referencia,
            UPPER(LTRIM(RTRIM(ic.Bodega))) AS Bodega,
            COALESCE(ic.LocalizacionNombre, '') AS LocalizacionNombre,
            COALESCE(ic.Rack, '') AS Rack,
            UPPER(LTRIM(RTRIM(ic.Articulo))) AS Articulo,
            COALESCE(ic.Lote, 'ND') AS Lote,
            CONVERT(varchar(10), ic.Vence, 23) AS Vence,
            ic.Cantidad,
            ic.Conteo,
            UPPER(LTRIM(RTRIM(COALESCE(ic.Createby, '')))) AS Createby,
            COALESCE(ic.Nota, '') AS Nota,
            UPPER(LTRIM(RTRIM(COALESCE(ic.EstadoRegistro, 'ACTIVO')))) AS EstadoRegistro,
            COALESCE(ic.Origen, 'PWA') AS Origen,
            COALESCE(ic.AlertaSerie, 0) AS AlertaSerie,
            ic.DetalleAlertaSerie,
            COALESCE(ic.SeriesEsperadas, 0) AS SeriesEsperadas,
            COALESCE(ic.SeriesCapturadas, 0) AS SeriesCapturadas
        FROM dbo.InventarioConteo ic
        {$sqlWhere}
        ORDER BY ic.idNo_general DESC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $ids = array_values(array_filter(array_map(
        static fn(array $r): int => (int)$r['idNo_general'],
        $rows
    )));

    $seriesById = [];
    if ($ids) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stSeries = $pdo->prepare("
            SELECT idNo_general, SerieNumero
              FROM dbo.InventarioConteoSerie
             WHERE idNo_general IN ({$placeholders})
               AND EstadoSerie = 'ACTIVO'
             ORDER BY idNo_general ASC, SerieNumero ASC
        ");
        $stSeries->execute($ids);

        foreach ($stSeries->fetchAll() as $s) {
            $idG = (int)$s['idNo_general'];
            $serie = trim((string)$s['SerieNumero']);
            if ($serie !== '' && !in_array($serie, $seriesById[$idG] ?? [], true)) {
                $seriesById[$idG][] = $serie;
            }
        }
    }

    $data = array_map(static function (array $r) use ($seriesById): array {
        $idG = (int)$r['idNo_general'];
        $series = $seriesById[$idG] ?? [];
        $lote = (string)$r['Lote'];
        $seriesEsp = (int)$r['SeriesEsperadas'];

        return [
            'idNo_general'       => $idG,
            'clientUuid'         => (string)($r['ClientUuid'] ?: ('sql-' . $idG)),
            'modo'               => 'SYNCED',
            'idNo_Referencia'    => (int)$r['idNo_Referencia'],
            'bodega'             => (string)$r['Bodega'],
            'rack'               => (string)$r['Rack'],
            'ubicacion'          => (string)$r['LocalizacionNombre'],
            'conteo'             => (int)$r['Conteo'],
            'usuario'            => (string)$r['Createby'],
            'articulo'           => (string)$r['Articulo'],
            'descripcion'        => '',
            'reqLote'            => $lote !== 'ND',
            'reqSerie'           => $seriesEsp > 0 || count($series) > 0,
            'lote'               => $lote,
            'vence'              => $r['Vence'],
            'cantidad'           => (float)$r['Cantidad'],
            'series'             => $series,
            'nota'               => (string)$r['Nota'],
            'estado'             => (string)$r['EstadoRegistro'],
            'origen'             => (string)$r['Origen'],
            'alertaSerie'        => (int)$r['AlertaSerie'],
            'detalleAlertaSerie' => $r['DetalleAlertaSerie'],
            'seriesEsperadas'    => $seriesEsp,
            'seriesCapturadas'   => (int)$r['SeriesCapturadas'],
            'motivoAnulacion'    => null,
            'synced'             => true,
            'source'             => 'SQL',
        ];
    }, $rows);

    echo json_encode(['ok' => true, 'data' => $data]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}