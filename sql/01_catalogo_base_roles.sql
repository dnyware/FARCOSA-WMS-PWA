USE [WMSApp_FARCOSA];
GO

SET NOCOUNT ON;

MERGE dbo.Permisos AS target
USING (VALUES
    (N'HOME.VER',           N'OPERACION', N'Ver panel principal / resumen'),
    (N'CONTEO.VER',         N'OPERACION', N'Consultar conteos físicos'),
    (N'CONTEO.EJECUTAR',    N'OPERACION', N'Registrar conteos en PWA'),
    (N'STOCK.VER',          N'OPERACION', N'Consultar stock y existencias'),
    (N'MOVIMIENTOS.VER',    N'OPERACION', N'Consultar movimientos'),
    (N'ROLES.VER',          N'SEGURIDAD', N'Ver catálogo de roles'),
    (N'ROLES.GESTIONAR',    N'SEGURIDAD', N'Crear, editar y activar/desactivar roles'),
    (N'USUARIOS.VER',       N'SEGURIDAD', N'Ver catálogo de usuarios'),
    (N'USUARIOS.GESTIONAR', N'SEGURIDAD', N'Crear, editar, resetear clave y activar/desactivar usuarios'),
    (N'PERMISOS.GESTIONAR', N'SEGURIDAD', N'Asignar permisos a roles y excepciones por usuario'),
    (N'PARAMETROS.VER',     N'PARAMETROS', N'Ver parámetros del sistema'),
    (N'PARAMETROS.EDITAR',  N'PARAMETROS', N'Modificar parámetros del sistema')
) AS src (Clave, Modulo, Descripcion)
ON target.Clave = src.Clave
WHEN NOT MATCHED BY TARGET THEN
    INSERT (Clave, Modulo, Descripcion)
    VALUES (src.Clave, src.Modulo, src.Descripcion);
GO

-- Asignación base a ADMIN (todos los permisos)
INSERT INTO dbo.RolPermisos (RoleId, PermisoId)
SELECT r.RoleId, p.PermisoId
FROM dbo.Roles r
CROSS JOIN dbo.Permisos p
WHERE r.Codigo = N'ADMIN'
  AND NOT EXISTS (
      SELECT 1 FROM dbo.RolPermisos rp
      WHERE rp.RoleId = r.RoleId AND rp.PermisoId = p.PermisoId
  );
GO

-- Asignación base a SUPERVISOR
INSERT INTO dbo.RolPermisos (RoleId, PermisoId)
SELECT r.RoleId, p.PermisoId
FROM dbo.Roles r
INNER JOIN dbo.Permisos p ON p.Clave IN (
    N'HOME.VER', N'CONTEO.VER', N'CONTEO.EJECUTAR', N'STOCK.VER', N'MOVIMIENTOS.VER', N'PARAMETROS.VER'
)
WHERE r.Codigo = N'SUPERVISOR'
  AND NOT EXISTS (
      SELECT 1 FROM dbo.RolPermisos rp
      WHERE rp.RoleId = r.RoleId AND rp.PermisoId = p.PermisoId
  );
GO

-- Asignación base a PICKER
INSERT INTO dbo.RolPermisos (RoleId, PermisoId)
SELECT r.RoleId, p.PermisoId
FROM dbo.Roles r
INNER JOIN dbo.Permisos p ON p.Clave IN (
    N'HOME.VER', N'CONTEO.VER', N'CONTEO.EJECUTAR', N'STOCK.VER'
)
WHERE r.Codigo = N'PICKER'
  AND NOT EXISTS (
      SELECT 1 FROM dbo.RolPermisos rp
      WHERE rp.RoleId = r.RoleId AND rp.PermisoId = p.PermisoId
  );
GO