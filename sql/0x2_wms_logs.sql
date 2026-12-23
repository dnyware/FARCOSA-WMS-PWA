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


SELECT u.Usuario, u.NombreCompleto, r.Codigo AS Rol, u.Activo,*
FROM dbo.UsuariosApp u
INNER JOIN dbo.Roles r ON r.RoleId = u.RoleId;

select * from dbo.UsuariosApp

update p set passwordhash='$2y$10$0KJ4..NQjwc9RqLEfp1sY.9QLg5zfYQ28hEZ/tUriyIAAE9Y6Vqbu' from dbo.UsuariosApp p where Usuario = N'ADMIN';


UPDATE dbo.UsuariosApp
SET PasswordHash = N'$2y$10$yjDqY9VHqLwuLlYmTOvOV.j1v7DIkno20CnejdOK0k705IuInJGle',
    Activo = 1,
    FechaModifica = SYSDATETIME()
WHERE Usuario = N'ADMIN';


USE [WMSApp_FARCOSA];
GO

SELECT
    UsuarioId,
    Usuario,
    RoleId,
    Activo,
    LEN(PasswordHash) AS LenHash,
    DATALENGTH(PasswordHash) AS BytesHash,
    LEFT(PasswordHash, 60) AS Hash60
FROM dbo.UsuariosApp
WHERE UPPER(LTRIM(RTRIM(Usuario))) = N'ADMIN';


--Sprint 1: Roles y Usuarios:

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


--Alta ordenada

USE [WMSApp_FARCOSA];
GO

-- Paso A: Insertar rol (si no existe)
IF NOT EXISTS (SELECT 1 FROM dbo.Roles WHERE Codigo = 'AUDITOR')
BEGIN
    INSERT INTO dbo.Roles (Codigo, Nombre, Descripcion, Activo)
    VALUES ('AUDITOR', N'Auditor Interno', N'Solo lectura y revision de conteos', 1);
END
GO

-- Paso B: Insertar usuario asignando RoleId por Codigo
-- Genera el hash con: php -r "echo password_hash('ClaveTemporal!', PASSWORD_BCRYPT);"
DECLARE @RoleId INT = (SELECT RoleId FROM dbo.Roles WHERE Codigo = 'PICKER');

IF @RoleId IS NOT NULL AND NOT EXISTS (SELECT 1 FROM dbo.UsuariosApp WHERE Usuario = 'BODEGA01')
BEGIN
    INSERT INTO dbo.UsuariosApp (RoleId, Usuario, NombreCompleto, Correo, PasswordHash, BodegaDefault, Activo)
    VALUES (
        @RoleId,
        'BODEGA01',
        N'Operador Bodega 01',
        NULL,
        '$2y$10$REEMPLAZAR_CON_HASH_BCRYPT_VALIDO',
        'F01',
        1
    );
END
GO

---wms_farcosa_base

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


--Permisos de roles


USE [WMSApp_FARCOSA];
GO

SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, IS_NULLABLE
FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA = N'dbo'
  AND (
      (TABLE_NAME = N'Roles' AND COLUMN_NAME = N'RoleId')
      OR (TABLE_NAME = N'UsuariosApp' AND COLUMN_NAME = N'UsuarioId')
  );
GO



USE [WMSApp_FARCOSA];
GO

SET ANSI_NULLS ON;
GO
SET QUOTED_IDENTIFIER ON;
GO

IF OBJECT_ID(N'dbo.Permisos', N'U') IS NULL
BEGIN
    CREATE TABLE dbo.Permisos (
        PermisoId   INT IDENTITY(1,1) NOT NULL CONSTRAINT PK_Permisos PRIMARY KEY,
        Clave       VARCHAR(60)       NOT NULL CONSTRAINT UQ_Permisos_Clave UNIQUE,
        Modulo      VARCHAR(40)       NOT NULL,
        Descripcion NVARCHAR(200)     NULL
    );
END
GO

DECLARE @RoleIdType NVARCHAR(128) = (
    SELECT TYPE_NAME(c.user_type_id)
    FROM sys.columns c
    WHERE c.object_id = OBJECT_ID(N'dbo.Roles')
      AND c.name = N'RoleId'
);

DECLARE @UsuarioIdType NVARCHAR(128) = (
    SELECT TYPE_NAME(c.user_type_id)
    FROM sys.columns c
    WHERE c.object_id = OBJECT_ID(N'dbo.UsuariosApp')
      AND c.name = N'UsuarioId'
);

IF @RoleIdType IS NULL
    THROW 50001, 'No se encontro la columna dbo.Roles.RoleId.', 1;

IF @UsuarioIdType IS NULL
    THROW 50002, 'No se encontro la columna dbo.UsuariosApp.UsuarioId.', 1;

IF OBJECT_ID(N'dbo.RolPermisos', N'U') IS NULL
BEGIN
    DECLARE @SqlRolPermisos NVARCHAR(MAX) = N'
        CREATE TABLE dbo.RolPermisos (
            RoleId    ' + QUOTENAME(@RoleIdType) + N' NOT NULL CONSTRAINT FK_RolPermisos_Roles FOREIGN KEY REFERENCES dbo.Roles(RoleId),
            PermisoId INT NOT NULL CONSTRAINT FK_RolPermisos_Permisos FOREIGN KEY REFERENCES dbo.Permisos(PermisoId),
            CONSTRAINT PK_RolPermisos PRIMARY KEY (RoleId, PermisoId)
        );';
    EXEC sys.sp_executesql @SqlRolPermisos;
END

IF OBJECT_ID(N'dbo.UsuarioPermisos', N'U') IS NULL
BEGIN
    DECLARE @SqlUsuarioPermisos NVARCHAR(MAX) = N'
        CREATE TABLE dbo.UsuarioPermisos (
            UsuarioId ' + QUOTENAME(@UsuarioIdType) + N' NOT NULL CONSTRAINT FK_UsuarioPermisos_Usuarios FOREIGN KEY REFERENCES dbo.UsuariosApp(UsuarioId),
            PermisoId INT NOT NULL CONSTRAINT FK_UsuarioPermisos_Permisos FOREIGN KEY REFERENCES dbo.Permisos(PermisoId),
            Permitido BIT NOT NULL CONSTRAINT DF_UsuarioPermisos_Permitido DEFAULT (1),
            CONSTRAINT PK_UsuarioPermisos PRIMARY KEY (UsuarioId, PermisoId)
        );';
    EXEC sys.sp_executesql @SqlUsuarioPermisos;
END
GO

SELECT t.name AS Tabla, c.name AS Columna, TYPE_NAME(c.user_type_id) AS Tipo
FROM sys.tables t
JOIN sys.columns c ON c.object_id = t.object_id
WHERE t.name IN (N'Roles', N'UsuariosApp', N'Permisos', N'RolPermisos', N'UsuarioPermisos')
  AND c.name IN (N'RoleId', N'UsuarioId', N'PermisoId')
ORDER BY t.name, c.column_id;



---Roles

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

USE [WMSApp_FARCOSA];
GO

INSERT INTO dbo.RolPermisos (RoleId, PermisoId)
SELECT r.RoleId, p.PermisoId
FROM dbo.Roles r
INNER JOIN dbo.Permisos p ON p.Clave = N'HOME.VER'
WHERE r.Codigo = N'PICKER'
  AND NOT EXISTS (
      SELECT 1
      FROM dbo.RolPermisos rp
      WHERE rp.RoleId = r.RoleId
        AND rp.PermisoId = p.PermisoId
  );
GO



-- Solo si confirmas que no existen ya en dbo.Articulos:
ALTER TABLE dbo.Articulos
ADD
    Division  NVARCHAR(60)  NULL,
    Categoria NVARCHAR(80)  NULL,
    Proveedor NVARCHAR(100) NULL;
GO


USE [WMSApp_FARCOSA];
GO

SELECT
    c.COLUMN_NAME,
    c.DATA_TYPE,
    c.IS_NULLABLE
FROM INFORMATION_SCHEMA.COLUMNS c
WHERE c.TABLE_SCHEMA = N'dbo'
  AND c.TABLE_NAME = N'Articulos'
ORDER BY c.ORDINAL_POSITION;
GO

SELECT
    cc.name AS ConstraintName,
    OBJECT_NAME(cc.parent_object_id) AS TableName,
    c.name AS ColumnName,
    cc.definition
FROM sys.check_constraints cc
INNER JOIN sys.columns c
    ON c.object_id = cc.parent_object_id
   AND c.column_id = cc.parent_column_id
WHERE cc.name = 'CK_PlantillaRef_Estado';



---///plantillas de costos y existencias


-- 1) Snapshot unificado de Existencia + Costo por Plantilla / Ejercicio de Conteo
IF OBJECT_ID('dbo.PlantillaExistenciaCosto', 'U') IS NULL
BEGIN
    CREATE TABLE dbo.PlantillaExistenciaCosto (
        IdCarga           bigint IDENTITY(1,1) NOT NULL CONSTRAINT PK_PlantillaExistenciaCosto PRIMARY KEY,
        idNo_Referencia   int NOT NULL,
        Bodega            varchar(4) NOT NULL,
        Articulo          varchar(20) NOT NULL,
        Descripcion       varchar(120) NULL,
        Cantidad          decimal(18,4) NOT NULL CONSTRAINT DF_PEC_Cantidad DEFAULT (0),
        CostoUnitario     decimal(12,4) NOT NULL CONSTRAINT DF_PEC_CostoUnit DEFAULT (0),
        CostoTotal        decimal(18,4) NOT NULL CONSTRAINT DF_PEC_CostoTotal DEFAULT (0),
        Moneda            varchar(3) NOT NULL CONSTRAINT DF_PEC_Moneda DEFAULT ('NIO'),
        ActualizadoEn     datetime2(0) NOT NULL CONSTRAINT DF_PEC_Actualizado DEFAULT (SYSUTCDATETIME()),
        CONSTRAINT FK_PEC_Plantilla FOREIGN KEY (idNo_Referencia)
            REFERENCES dbo.PlantillaReferencia (idNo_Referencia),
        CONSTRAINT UQ_PEC_Ref_Bod_Art UNIQUE (idNo_Referencia, Bodega, Articulo)
    );
END;

-- 2) Detalle por Lote / Ubicación (alineado con tabla-campos Ex_Lote)
IF OBJECT_ID('dbo.Ex_Lote', 'U') IS NULL
BEGIN
    CREATE TABLE dbo.Ex_Lote (
        idNo_Referencia      int NULL,
        Articulo             varchar(20) NOT NULL,
        Bodega               varchar(4) NOT NULL,
        LocalizacionNombre   varchar(12) NOT NULL,
        Lote                 varchar(15) NOT NULL,
        Cantidad             decimal(18,4) NOT NULL CONSTRAINT DF_ExLote_Cant DEFAULT (0),
        CONSTRAINT PK_Ex_Lote PRIMARY KEY (Articulo, Bodega, LocalizacionNombre, Lote)
    );
END;

-- 3) Detalle por Serie (opcional / solo si aplica a artículos serializados)
IF OBJECT_ID('dbo.Ex_Serie', 'U') IS NULL
BEGIN
    CREATE TABLE dbo.Ex_Serie (
        idNo_Referencia      int NULL,
        Articulo             varchar(20) NOT NULL,
        Bodega               varchar(4) NOT NULL,
        LocalizacionNombre   varchar(12) NULL,
        Serie                varchar(50) NOT NULL,
        Cantidad             decimal(18,4) NOT NULL CONSTRAINT DF_ExSerie_Cant DEFAULT (1),
        CONSTRAINT PK_Ex_Serie PRIMARY KEY (Articulo, Bodega, Serie)
    );
END;


---Permisos pendientes
-- Revisar nombres reales de tablas de permisos/roles antes de ejecutar si difieren
-- Ejemplo asumiendo dbo.Permisos(Codigo, Modulo, Descripcion) y dbo.RolPermisos(RolId, PermisoCodigo)
DECLARE @Permisos TABLE (Codigo varchar(50), Modulo varchar(30), Descripcion varchar(120));
INSERT INTO @Permisos VALUES
    ('PLANTILLAS.VER',      'PLANTILLAS', 'Ver plantillas de referencia y ejercicios de conteo'),
    ('PLANTILLAS.CREAR',    'PLANTILLAS', 'Crear y editar plantillas de referencia'),
    ('PLANTILLAS.ESTADO',   'PLANTILLAS', 'Cambiar estado de plantillas (A/P/C)'),
    ('PLANTILLAS.IMPORTAR', 'PLANTILLAS', 'Carga masiva CSV de existencia y costos en 2 monedas'),
    ('BODEGAS.VER',         'CATALOGOS',  'Ver catálogo de bodegas'),
    ('BODEGAS.CREAR',       'CATALOGOS',  'Crear y editar bodegas'),
    ('BODEGAS.ESTADO',      'CATALOGOS',  'Activar o inactivar bodegas'),
    ('UBICACIONES.CREAR',   'CATALOGOS',  'Crear y editar ubicaciones por rack'),
    ('UBICACIONES.ESTADO',  'CATALOGOS',  'Activar o inactivar ubicaciones'),
    ('UBICACIONES.IMPORTAR','CATALOGOS',  'Importar ubicaciones vía CSV'),
    ('ARTICULOS.VER',       'CATALOGOS',  'Ver catálogo de artículos');


	SELECT
    fk.name AS FK_Nombre,
    OBJECT_SCHEMA_NAME(fk.parent_object_id) + '.' + OBJECT_NAME(fk.parent_object_id) AS Tabla_Hija,
    COL_NAME(fkc.parent_object_id, fkc.parent_column_id) AS Columna_Hija
FROM sys.foreign_keys fk
INNER JOIN sys.foreign_key_columns fkc
    ON fk.object_id = fkc.constraint_object_id
WHERE fk.referenced_object_id = OBJECT_ID('dbo.PlantillaCosto');

ALTER TABLE dbo.ArticuloCosto DROP CONSTRAINT FK_ArticuloCosto_Plantilla;
DROP TABLE dbo.PlantillaCosto;



---UNIFICAR TABLAS

USE WMSApp_FARCOSA;
GO

IF OBJECT_ID(N'dbo.PlantillaExistenciaCosto', N'U') IS NULL
BEGIN
    CREATE TABLE dbo.PlantillaExistenciaCosto (
        IdCarga             bigint IDENTITY(1,1) NOT NULL CONSTRAINT PK_PlantillaExistenciaCosto PRIMARY KEY,
        idNo_Referencia     int NOT NULL,
        Bodega              varchar(4) NOT NULL,
        Articulo            varchar(20) NOT NULL,
        Descripcion         varchar(120) NULL,
        Cantidad            decimal(18,4) NOT NULL CONSTRAINT DF_PEC_Cant DEFAULT (0),
        CostoUnitarioLocal  decimal(12,4) NOT NULL CONSTRAINT DF_PEC_CUL DEFAULT (0),
        CostoTotalLocal     decimal(18,4) NOT NULL CONSTRAINT DF_PEC_CTL DEFAULT (0),
        CostoUnitarioDolar  decimal(12,4) NOT NULL CONSTRAINT DF_PEC_CUD DEFAULT (0),
        CostoTotalDolar     decimal(18,4) NOT NULL CONSTRAINT DF_PEC_CTD DEFAULT (0),
        ActualizadoEn       datetime2(0) NOT NULL CONSTRAINT DF_PEC_Act DEFAULT (SYSUTCDATETIME()),
        CONSTRAINT FK_PEC_Plantilla FOREIGN KEY (idNo_Referencia)
            REFERENCES dbo.PlantillaReferencia (idNo_Referencia),
        CONSTRAINT UQ_PEC_Ref_Bod_Art UNIQUE (idNo_Referencia, Bodega, Articulo)
    );
END;
GO

IF OBJECT_ID(N'dbo.Ex_Lote', N'U') IS NULL
BEGIN
    CREATE TABLE dbo.Ex_Lote (
        idNo_Referencia     int NULL,
        Articulo            varchar(20) NOT NULL,
        Bodega              varchar(4) NOT NULL,
        LocalizacionNombre  varchar(12) NOT NULL,
        Lote                varchar(15) NOT NULL,
        Cantidad            decimal(18,4) NOT NULL CONSTRAINT DF_ExLote_Cant DEFAULT (0),
        CONSTRAINT PK_Ex_Lote PRIMARY KEY (Articulo, Bodega, LocalizacionNombre, Lote),
        CONSTRAINT FK_ExLote_Plantilla FOREIGN KEY (idNo_Referencia)
            REFERENCES dbo.PlantillaReferencia (idNo_Referencia)
    );
END;
GO

IF OBJECT_ID(N'dbo.Ex_Serie', N'U') IS NULL
BEGIN
    CREATE TABLE dbo.Ex_Serie (
        idNo_Referencia     int NULL,
        Articulo            varchar(20) NOT NULL,
        Bodega              varchar(4) NOT NULL,
        LocalizacionNombre  varchar(12) NULL,
        Serie               varchar(50) NOT NULL,
        Cantidad            decimal(18,4) NOT NULL CONSTRAINT DF_ExSerie_Cant DEFAULT (1),
        CONSTRAINT PK_Ex_Serie PRIMARY KEY (Articulo, Bodega, Serie),
        CONSTRAINT FK_ExSerie_Plantilla FOREIGN KEY (idNo_Referencia)
            REFERENCES dbo.PlantillaReferencia (idNo_Referencia)
    );
END;
GO


SELECT name
FROM sys.columns
WHERE object_id = OBJECT_ID(N'dbo.PlantillaExistenciaCosto')
ORDER BY column_id;


---CORRECCION DE TABLA DE EXISTENCIA Y COSTOS

USE WMSApp_FARCOSA;
GO

IF COL_LENGTH(N'dbo.PlantillaExistenciaCosto', N'CostoUnitarioLocal') IS NULL
    ALTER TABLE dbo.PlantillaExistenciaCosto ADD CostoUnitarioLocal decimal(12,4) NOT NULL CONSTRAINT DF_PEC_CUL DEFAULT (0);
IF COL_LENGTH(N'dbo.PlantillaExistenciaCosto', N'CostoTotalLocal') IS NULL
    ALTER TABLE dbo.PlantillaExistenciaCosto ADD CostoTotalLocal decimal(18,4) NOT NULL CONSTRAINT DF_PEC_CTL DEFAULT (0);
IF COL_LENGTH(N'dbo.PlantillaExistenciaCosto', N'CostoUnitarioDolar') IS NULL
    ALTER TABLE dbo.PlantillaExistenciaCosto ADD CostoUnitarioDolar decimal(12,4) NOT NULL CONSTRAINT DF_PEC_CUD DEFAULT (0);
IF COL_LENGTH(N'dbo.PlantillaExistenciaCosto', N'CostoTotalDolar') IS NULL
    ALTER TABLE dbo.PlantillaExistenciaCosto ADD CostoTotalDolar decimal(18,4) NOT NULL CONSTRAINT DF_PEC_CTD DEFAULT (0);
GO

USE WMSApp_FARCOSA;
GO

UPDATE dbo.PlantillaExistenciaCosto
SET
    CostoUnitarioLocal = CASE WHEN UPPER(LTRIM(RTRIM(Moneda))) IN ('NIO','C$','COR') AND CostoUnitarioLocal = 0 THEN CostoUnitario ELSE CostoUnitarioLocal END,
    CostoTotalLocal    = CASE WHEN UPPER(LTRIM(RTRIM(Moneda))) IN ('NIO','C$','COR') AND CostoTotalLocal = 0    THEN CostoTotal    ELSE CostoTotalLocal END,
    CostoUnitarioDolar = CASE WHEN UPPER(LTRIM(RTRIM(Moneda))) IN ('USD','US$')      AND CostoUnitarioDolar = 0 THEN CostoUnitario ELSE CostoUnitarioDolar END,
    CostoTotalDolar    = CASE WHEN UPPER(LTRIM(RTRIM(Moneda))) IN ('USD','US$')      AND CostoTotalDolar = 0    THEN CostoTotal    ELSE CostoTotalDolar END;

IF EXISTS (SELECT 1 FROM sys.key_constraints WHERE parent_object_id = OBJECT_ID(N'dbo.PlantillaExistenciaCosto') AND name = N'UQ_PEC_Ref_Bod_Art')
    ALTER TABLE dbo.PlantillaExistenciaCosto DROP CONSTRAINT UQ_PEC_Ref_Bod_Art;

IF NOT EXISTS (SELECT 1 FROM sys.key_constraints WHERE parent_object_id = OBJECT_ID(N'dbo.PlantillaExistenciaCosto') AND name = N'UQ_PEC_Ref_Bod_Art_Mon')
    ALTER TABLE dbo.PlantillaExistenciaCosto ADD CONSTRAINT UQ_PEC_Ref_Bod_Art_Mon UNIQUE (idNo_Referencia, Bodega, Articulo, Moneda);
GO


---CARGA DE LOTES Y SERIES EN PLANTILLAS

USE WMSApp_FARCOSA;
GO

BEGIN TRY
    BEGIN TRANSACTION;

    -- 1) dbo.Ex_Lote alineada con Excel + idNo_Referencia + longitudes de dbo.Lotes/Localizaciones
    IF OBJECT_ID(N'dbo.Ex_Lote', N'U') IS NULL
    BEGIN
        CREATE TABLE dbo.Ex_Lote (
            idNo_Referencia     int NOT NULL,
            Articulo            varchar(20) NOT NULL,
            Bodega              varchar(4) NOT NULL,
            LocalizacionNombre  varchar(12) NOT NULL,
            Lote                varchar(20) NOT NULL,
            Cantidad            decimal(18,4) NOT NULL CONSTRAINT DF_ExLote_Cant DEFAULT (0),
            CONSTRAINT PK_Ex_Lote PRIMARY KEY (idNo_Referencia, Articulo, Bodega, LocalizacionNombre, Lote),
            CONSTRAINT FK_ExLote_Plantilla FOREIGN KEY (idNo_Referencia)
                REFERENCES dbo.PlantillaReferencia (idNo_Referencia)
        );
    END
    ELSE
    BEGIN
        IF COL_LENGTH(N'dbo.Ex_Lote', N'idNo_Referencia') IS NULL
            ALTER TABLE dbo.Ex_Lote ADD idNo_Referencia int NULL;
    END;

    -- 2) dbo.Ex_Serie alineada con dbo.Series + idNo_Referencia
    IF OBJECT_ID(N'dbo.Ex_Serie', N'U') IS NULL
    BEGIN
        CREATE TABLE dbo.Ex_Serie (
            idNo_Referencia     int NOT NULL,
            Articulo            varchar(20) NOT NULL,
            Bodega              varchar(4) NOT NULL,
            LocalizacionNombre  varchar(12) NULL,
            SerieNumero         varchar(50) NOT NULL,
            Cantidad            decimal(18,4) NOT NULL CONSTRAINT DF_ExSerie_Cant DEFAULT (1),
            CONSTRAINT PK_Ex_Serie PRIMARY KEY (idNo_Referencia, Articulo, Bodega, SerieNumero),
            CONSTRAINT FK_ExSerie_Plantilla FOREIGN KEY (idNo_Referencia)
                REFERENCES dbo.PlantillaReferencia (idNo_Referencia)
        );
    END
    ELSE
    BEGIN
        IF COL_LENGTH(N'dbo.Ex_Serie', N'idNo_Referencia') IS NULL
            ALTER TABLE dbo.Ex_Serie ADD idNo_Referencia int NULL;
    END;

    COMMIT TRANSACTION;
END TRY
BEGIN CATCH
    IF @@TRANCOUNT > 0
        ROLLBACK TRANSACTION;

    DECLARE @ErrMsg NVARCHAR(4000) = ERROR_MESSAGE();
    RAISERROR(@ErrMsg, 16, 1);
END CATCH;
GO
