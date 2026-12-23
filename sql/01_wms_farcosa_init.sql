USE [WMSApp_FARCOSA];
GO

IF NOT EXISTS (SELECT 1 FROM dbo.UsuariosApp WHERE Usuario = 'ADMIN')
BEGIN
    DECLARE @RoleAdmin TINYINT = (SELECT RoleId FROM dbo.Roles WHERE Codigo = 'ADMIN');

    INSERT INTO dbo.UsuariosApp (Usuario, NombreCompleto, PasswordHash, RoleId, Activo)
    VALUES (
        'ADMIN',
        'Administrador FARCOSA',
        '$2y$10$wH6rG6k8f9v0x1y2z3a4bO5c6d7e8f9g0h1i2j3k4l5m6n7o8p9q', -- lo actualizaremos al generar hash real con PHP en local
        @RoleAdmin,
        1
    );
END
GO

SELECT u.Usuario, u.NombreCompleto, r.Codigo AS Rol, u.Activo
FROM dbo.UsuariosApp u
INNER JOIN dbo.Roles r ON r.RoleId = u.RoleId;