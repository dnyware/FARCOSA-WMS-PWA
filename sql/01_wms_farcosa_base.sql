IF DB_ID(N'WMSApp_FARCOSA') IS NULL
BEGIN
    CREATE DATABASE [WMSApp_FARCOSA];
END
GO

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

-- Migracion segura si dbo.Roles ya existia sin Descripcion/Activo/auditoria
IF COL_LENGTH(N'dbo.Roles', N'Descripcion') IS NULL
    ALTER TABLE dbo.Roles ADD Descripcion NVARCHAR(250) NULL;
IF COL_LENGTH(N'dbo.Roles', N'Activo') IS NULL
    ALTER TABLE dbo.Roles ADD Activo BIT NOT NULL CONSTRAINT DF_Roles_Activo DEFAULT (1);
IF COL_LENGTH(N'dbo.Roles', N'FechaCreacion') IS NULL
    ALTER TABLE dbo.Roles ADD FechaCreacion DATETIME2(0) NOT NULL CONSTRAINT DF_Roles_FechaCreacion DEFAULT (SYSDATETIME());
IF COL_LENGTH(N'dbo.Roles', N'FechaModifica') IS NULL
    ALTER TABLE dbo.Roles ADD FechaModifica DATETIME2(0) NULL;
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

-- Migracion segura si dbo.UsuariosApp ya existia sin Correo/BodegaDefault/auditoria
IF COL_LENGTH(N'dbo.UsuariosApp', N'Correo') IS NULL
    ALTER TABLE dbo.UsuariosApp ADD Correo NVARCHAR(150) NULL;
IF COL_LENGTH(N'dbo.UsuariosApp', N'BodegaDefault') IS NULL
    ALTER TABLE dbo.UsuariosApp ADD BodegaDefault VARCHAR(20) NULL;
IF COL_LENGTH(N'dbo.UsuariosApp', N'UltimoAcceso') IS NULL
    ALTER TABLE dbo.UsuariosApp ADD UltimoAcceso DATETIME2(0) NULL;
IF COL_LENGTH(N'dbo.UsuariosApp', N'FechaCreacion') IS NULL
    ALTER TABLE dbo.UsuariosApp ADD FechaCreacion DATETIME2(0) NOT NULL CONSTRAINT DF_UsuariosApp_FechaCreacion DEFAULT (SYSDATETIME());
IF COL_LENGTH(N'dbo.UsuariosApp', N'FechaModifica') IS NULL
    ALTER TABLE dbo.UsuariosApp ADD FechaModifica DATETIME2(0) NULL;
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
        (N'ADMIN',      N'Administrador',           N'Acceso total al sistema, roles, usuarios y parametros'),
        (N'SUPERVISOR', N'Supervisor de Bodega',    N'Gestion de conteos, ajustes y consulta de reportes'),
        (N'PICKER',     N'Operador / Conteo Movil', N'Ejecucion de levantamiento de inventario en PWA'),
        (N'AUDITOR',    N'Auditor Interno',         N'Solo lectura y revision de conteos')
) AS src (Codigo, Nombre, Descripcion)
ON target.Codigo = src.Codigo
WHEN MATCHED THEN
    UPDATE SET
        target.Nombre        = src.Nombre,
        target.Descripcion   = src.Descripcion,
        target.FechaModifica = SYSDATETIME()
WHEN NOT MATCHED BY TARGET THEN
    INSERT (Codigo, Nombre, Descripcion)
    VALUES (src.Codigo, src.Nombre, src.Descripcion);
GO

/* =========================================================
   4. Descripciones extendidas (MS_Description)
   ========================================================= */
IF NOT EXISTS (
    SELECT 1 FROM sys.extended_properties
    WHERE major_id = OBJECT_ID(N'dbo.Roles') AND minor_id = 0 AND name = N'MS_Description'
)
    EXEC sys.sp_addextendedproperty @name = N'MS_Description',
        @value = N'Catalogo de roles funcionales del WMS PWA de FARCOSA.',
        @level0type = N'SCHEMA', @level0name = N'dbo',
        @level1type = N'TABLE',  @level1name = N'Roles';

IF NOT EXISTS (
    SELECT 1 FROM sys.extended_properties
    WHERE major_id = OBJECT_ID(N'dbo.UsuariosApp') AND minor_id = 0 AND name = N'MS_Description'
)
    EXEC sys.sp_addextendedproperty @name = N'MS_Description',
        @value = N'Usuarios de aplicacion para autenticacion (bcrypt) y asignacion de rol/bodega.',
        @level0type = N'SCHEMA', @level0name = N'dbo',
        @level1type = N'TABLE',  @level1name = N'UsuariosApp';
GO