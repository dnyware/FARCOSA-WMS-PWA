USE [WMSApp_FARCOSA];
GO

SET ANSI_NULLS ON;
GO
SET QUOTED_IDENTIFIER ON;
GO

/* =========================================================
   1. Tabla dbo.Roles
   ========================================================= */
IF OBJECT_ID(N'dbo.Roles', N'U') IS NULL
BEGIN
    CREATE TABLE dbo.Roles (
        RoleId          INT IDENTITY(1,1) NOT NULL CONSTRAINT PK_Roles PRIMARY KEY,
        Codigo          VARCHAR(30)       NOT NULL,
        Nombre          NVARCHAR(100)     NOT NULL,
        Descripcion     NVARCHAR(250)     NULL,
        Activo          BIT               NOT NULL CONSTRAINT DF_Roles_Activo DEFAULT (1),
        FechaCreacion   DATETIME2(0)      NOT NULL CONSTRAINT DF_Roles_FechaCreacion DEFAULT (SYSDATETIME()),
        FechaModifica   DATETIME2(0)      NULL,
        CONSTRAINT UQ_Roles_Codigo UNIQUE (Codigo)
    );
END
GO

/* =========================================================
   2. Tabla dbo.UsuariosApp
   ========================================================= */
IF OBJECT_ID(N'dbo.UsuariosApp', N'U') IS NULL
BEGIN
    CREATE TABLE dbo.UsuariosApp (
        UsuarioId       INT IDENTITY(1,1) NOT NULL CONSTRAINT PK_UsuariosApp PRIMARY KEY,
        RoleId          INT               NOT NULL,
        Usuario         VARCHAR(50)       NOT NULL,
        NombreCompleto  NVARCHAR(150)     NOT NULL,
        Correo          NVARCHAR(150)     NULL,
        PasswordHash    VARCHAR(255)      NOT NULL,
        BodegaDefault   VARCHAR(20)       NULL,
        Activo          BIT               NOT NULL CONSTRAINT DF_UsuariosApp_Activo DEFAULT (1),
        UltimoAcceso    DATETIME2(0)      NULL,
        FechaCreacion   DATETIME2(0)      NOT NULL CONSTRAINT DF_UsuariosApp_FechaCreacion DEFAULT (SYSDATETIME()),
        FechaModifica   DATETIME2(0)      NULL,
        CONSTRAINT UQ_UsuariosApp_Usuario UNIQUE (Usuario),
        CONSTRAINT FK_UsuariosApp_Roles FOREIGN KEY (RoleId) REFERENCES dbo.Roles (RoleId)
    );
END
GO

IF NOT EXISTS (
    SELECT 1
    FROM sys.indexes
    WHERE name = N'IX_UsuariosApp_RoleId_Activo'
      AND object_id = OBJECT_ID(N'dbo.UsuariosApp')
)
BEGIN
    CREATE INDEX IX_UsuariosApp_RoleId_Activo
        ON dbo.UsuariosApp (RoleId, Activo)
        INCLUDE (Usuario, NombreCompleto);
END
GO

/* =========================================================
   3. Catalogo inicial de roles (idempotente)
   ========================================================= */
MERGE dbo.Roles AS target
USING (
    VALUES
        (N'ADMIN',      N'Administrador',          N'Acceso total al sistema, roles, usuarios y parametros'),
        (N'SUPERVISOR', N'Supervisor de Bodega',   N'Gestion de conteos, ajustes y consulta de reportes'),
        (N'PICKER',     N'Operador / Conteo Movil',N'Ejecucion de levantamiento de inventario en PWA')
) AS src (Codigo, Nombre, Descripcion)
ON target.Codigo = src.Codigo
WHEN MATCHED THEN
    UPDATE SET
        target.Nombre       = src.Nombre,
        target.Descripcion  = src.Descripcion,
        target.FechaModifica = SYSDATETIME()
WHEN NOT MATCHED BY TARGET THEN
    INSERT (Codigo, Nombre, Descripcion)
    VALUES (src.Codigo, src.Nombre, src.Descripcion);
GO

/* =========================================================
   4. Verificacion rapida
   ========================================================= */
SELECT RoleId, Codigo, Nombre, Activo
FROM dbo.Roles
ORDER BY RoleId;

SELECT u.UsuarioId, u.Usuario, u.NombreCompleto, r.Codigo AS Rol, u.BodegaDefault, u.Activo
FROM dbo.UsuariosApp u
INNER JOIN dbo.Roles r ON r.RoleId = u.RoleId
ORDER BY u.UsuarioId;
GO