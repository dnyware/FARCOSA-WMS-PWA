<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
api_require_method('POST');

$pdo = db();

$payload    = api_body_json();
$usuario    = strtoupper(trim((string)($payload['usuario'] ?? '')));
$credencial = trim((string)($payload['pin'] ?? ''));

if ($usuario === '' || $credencial === '') {
    api_json(400, ['ok' => false, 'error' => 'Ingrese usuario y PIN (o contraseña).']);
}

try {
    $stmt = $pdo->prepare(
        'SELECT TOP (1)
                u.UsuarioId,
                UPPER(LTRIM(RTRIM(u.Usuario))) AS Usuario,
                u.NombreCompleto,
                u.PasswordHash,
                u.PinHash,
                u.RoleId,
                UPPER(LTRIM(RTRIM(COALESCE(r.Codigo, \'\')))) AS RolCodigo,
                COALESCE(r.Nombre, \'Operador\') AS RolNombre,
                UPPER(LTRIM(RTRIM(COALESCE(u.BodegaDefault, \'\')))) AS BodegaDefault,
                u.Activo
           FROM dbo.UsuariosApp u
           LEFT JOIN dbo.Roles r ON r.RoleId = u.RoleId
          WHERE UPPER(LTRIM(RTRIM(u.Usuario))) = :usuario'
    );
    $stmt->execute([':usuario' => $usuario]);
    $user = $stmt->fetch();

    if (!$user || (int)$user['Activo'] !== 1) {
        api_json(401, ['ok' => false, 'error' => 'Usuario no encontrado o inactivo.']);
    }

    $pinHash = (string)($user['PinHash'] ?? '');
    $pwdHash = (string)($user['PasswordHash'] ?? '');

    $valido = ($pinHash !== '' && password_verify($credencial, $pinHash))
        || ($pwdHash !== '' && password_verify($credencial, $pwdHash))
        || ($pinHash !== '' && hash_equals($pinHash, $credencial));

    if (!$valido) {
        api_json(401, ['ok' => false, 'error' => 'PIN o contraseña incorrectos.']);
    }

    $pdo->prepare('UPDATE dbo.UsuariosApp SET UltimoAcceso = SYSUTCDATETIME() WHERE UsuarioId = :id')
        ->execute([':id' => (int)$user['UsuarioId']]);

    api_json(200, [
        'ok' => true,
        'user' => [
            'usuarioId'      => (int)$user['UsuarioId'],
            'usuario'        => (string)$user['Usuario'],
            'nombreCompleto' => (string)$user['NombreCompleto'],
            'rolCodigo'      => (string)($user['RolCodigo'] !== '' ? $user['RolCodigo'] : 'OPERADOR'),
            'rolNombre'      => (string)$user['RolNombre'],
            'bodegaDefault'  => substr((string)$user['BodegaDefault'], 0, 4),
            'loginAt'        => gmdate('c'),
        ],
    ]);
} catch (Throwable $e) {
    api_json(500, ['ok' => false, 'error' => $e->getMessage()]);
}