<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido. Use POST.']);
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

$payload = json_decode(file_get_contents('php://input') ?: '', true);
$usuario = strtoupper(trim((string)($payload['usuario'] ?? '')));
$credencial = trim((string)($payload['pin'] ?? ''));

if ($usuario === '' || $credencial === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Ingrese usuario y PIN (o contraseña).']);
    exit;
}

try {
    $stmt = $pdo->prepare(
        "SELECT u.UsuarioId,
                UPPER(LTRIM(RTRIM(u.Usuario))) AS Usuario,
                u.NombreCompleto,
                u.PasswordHash,
                u.PinHash,
                u.RoleId,
                UPPER(LTRIM(RTRIM(r.Codigo))) AS RolCodigo,
                r.Nombre AS RolNombre,
                UPPER(LTRIM(RTRIM(COALESCE(u.BodegaDefault, '')))) AS BodegaDefault,
                u.Activo
           FROM dbo.UsuariosApp u
           LEFT JOIN dbo.Roles r ON r.RoleId = u.RoleId
          WHERE UPPER(LTRIM(RTRIM(u.Usuario))) = :usuario"
    );
    $stmt->execute([':usuario' => $usuario]);
    $user = $stmt->fetch();

    if (!$user || (int)$user['Activo'] !== 1) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Usuario no encontrado o inactivo.']);
        exit;
    }

    $valido = false;
    $pinHash = (string)($user['PinHash'] ?? '');
    $pwdHash = (string)($user['PasswordHash'] ?? '');

    if ($pinHash !== '' && password_verify($credencial, $pinHash)) {
        $valido = true;
    } elseif ($pwdHash !== '' && password_verify($credencial, $pwdHash)) {
        $valido = true;
    } elseif ($pinHash !== '' && hash_equals($pinHash, $credencial)) {
        // Fallback temporal si en pruebas guardaste PIN en texto plano
        $valido = true;
    }

    if (!$valido) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'PIN o contraseña incorrectos.']);
        exit;
    }

    $pdo->prepare('UPDATE dbo.UsuariosApp SET UltimoAcceso = SYSUTCDATETIME() WHERE UsuarioId = :id')
        ->execute([':id' => (int)$user['UsuarioId']]);

    echo json_encode([
        'ok' => true,
        'user' => [
            'usuarioId'      => (int)$user['UsuarioId'],
            'usuario'        => $user['Usuario'],
            'nombreCompleto' => $user['NombreCompleto'],
            'rolCodigo'      => $user['RolCodigo'] ?: 'OPERADOR',
            'rolNombre'      => $user['RolNombre'] ?: 'Operador',
            'bodegaDefault'  => substr((string)$user['BodegaDefault'], 0, 4),
            'token'          => bin2hex(random_bytes(24)),
            'loginAt'        => gmdate('c'),
        ],
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}