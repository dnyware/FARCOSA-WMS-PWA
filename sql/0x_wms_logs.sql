USE [master];
GO

IF DB_ID(N'WMSApp_FARCOSA') IS NULL
BEGIN
    CREATE DATABASE [WMSApp_FARCOSA];
END
GO

USE [WMSApp_FARCOSA];
GO

SET ANSI_NULLS ON;
SET QUOTED_IDENTIFIER ON;
GO

/* 1. Seguridad y RBAC */
CREATE TABLE dbo.Roles (
    RoleId          TINYINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_Roles PRIMARY KEY,
    Codigo          VARCHAR(20) NOT NULL CONSTRAINT UQ_Roles_Codigo UNIQUE, -- ADMIN, SUPERVISOR, USER
    Nombre          VARCHAR(50) NOT NULL,
    Activo          BIT NOT NULL CONSTRAINT DF_Roles_Activo DEFAULT (1)
);

INSERT INTO dbo.Roles (Codigo, Nombre)
VALUES ('ADMIN', 'Administrador'), ('SUPERVISOR', 'Supervisor'), ('USER', 'Usuario');

CREATE TABLE dbo.UsuariosApp (
    UsuarioId       INT IDENTITY(1,1) NOT NULL CONSTRAINT PK_UsuariosApp PRIMARY KEY,
    Usuario         VARCHAR(20) NOT NULL CONSTRAINT UQ_UsuariosApp_Usuario UNIQUE,
    NombreCompleto  VARCHAR(120) NOT NULL,
    PasswordHash    VARCHAR(255) NOT NULL,
    PinHash         VARCHAR(255) NULL,
    RoleId          TINYINT NOT NULL CONSTRAINT FK_UsuariosApp_Roles FOREIGN KEY REFERENCES dbo.Roles(RoleId),
    Activo          BIT NOT NULL CONSTRAINT DF_UsuariosApp_Activo DEFAULT (1),
    CreadoEn        DATETIME2(0) NOT NULL CONSTRAINT DF_UsuariosApp_CreadoEn DEFAULT (SYSUTCDATETIME())
);

/* 2. Catálogos maestros (Bodegas, Ubicaciones/Racks, Artículos, Lotes, Series) */
CREATE TABLE dbo.Bodegas (
    Bodega          VARCHAR(4) NOT NULL CONSTRAINT PK_Bodegas PRIMARY KEY,
    Nombre          VARCHAR(80) NOT NULL,
    TipoBodega      VARCHAR(15) NOT NULL CONSTRAINT DF_Bodegas_Tipo DEFAULT ('MIXTA'), -- FARMA | CONSUMO | MIXTA
    Activo          BIT NOT NULL CONSTRAINT DF_Bodegas_Activo DEFAULT (1)
);

CREATE TABLE dbo.Localizaciones (
    Bodega              VARCHAR(4) NOT NULL,
    LocalizacionNombre  VARCHAR(12) NOT NULL,
    Rack                VARCHAR(15) NULL,
    Activa              BIT NOT NULL CONSTRAINT DF_Localizaciones_Activa DEFAULT (1),
    CONSTRAINT PK_Localizaciones PRIMARY KEY CLUSTERED (Bodega, LocalizacionNombre),
    CONSTRAINT FK_Localizaciones_Bodegas FOREIGN KEY (Bodega) REFERENCES dbo.Bodegas(Bodega)
);

CREATE TABLE dbo.Articulos (
    Articulo        VARCHAR(20) NOT NULL CONSTRAINT PK_Articulos PRIMARY KEY,
    Descripcion     VARCHAR(254) NOT NULL,
    UM              VARCHAR(6) NOT NULL CONSTRAINT DF_Articulos_UM DEFAULT ('UND'),
    TipoProducto    VARCHAR(10) NOT NULL CONSTRAINT DF_Articulos_Tipo DEFAULT ('FARMA'), -- FARMA | CONSUMO
    RequiereLote    BIT NOT NULL CONSTRAINT DF_Articulos_ReqLote DEFAULT (1),
    RequiereSerie   BIT NOT NULL CONSTRAINT DF_Articulos_ReqSerie DEFAULT (0),
    Activo          BIT NOT NULL CONSTRAINT DF_Articulos_Activo DEFAULT (1)
);

CREATE TABLE dbo.Lotes (
    Lote            VARCHAR(20) NOT NULL,
    Articulo        VARCHAR(20) NOT NULL,
    FechaVence      DATE NULL,
    Activo          BIT NOT NULL CONSTRAINT DF_Lotes_Activo DEFAULT (1),
    CONSTRAINT PK_Lotes PRIMARY KEY CLUSTERED (Lote, Articulo),
    CONSTRAINT FK_Lotes_Articulos FOREIGN KEY (Articulo) REFERENCES dbo.Articulos(Articulo)
);

CREATE TABLE dbo.Series (
    SerieId         BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_Series PRIMARY KEY,
    Articulo        VARCHAR(20) NOT NULL,
    SerieNumero     VARCHAR(50) NOT NULL,
    Bodega          VARCHAR(4) NULL,
    Localizacion    VARCHAR(12) NULL,
    EstadoSerie     VARCHAR(15) NOT NULL CONSTRAINT DF_Series_Estado DEFAULT ('DISPONIBLE'), -- DISPONIBLE | CONTADO | DESPACHADO | ANULADO
    FechaRegistro   DATETIME2(0) NOT NULL CONSTRAINT DF_Series_Fecha DEFAULT (SYSUTCDATETIME()),
    CONSTRAINT UQ_Series_Articulo_Serie UNIQUE (Articulo, SerieNumero),
    CONSTRAINT FK_Series_Articulos FOREIGN KEY (Articulo) REFERENCES dbo.Articulos(Articulo),
    CONSTRAINT FK_Series_Bodegas FOREIGN KEY (Bodega) REFERENCES dbo.Bodegas(Bodega)
);

/* 3. Costos y Plantillas */
CREATE TABLE dbo.PlantillaCosto (
    PlantillaCostoId INT IDENTITY(1,1) NOT NULL CONSTRAINT PK_PlantillaCosto PRIMARY KEY,
    Nombre           VARCHAR(80) NOT NULL,
    Moneda           VARCHAR(3) NOT NULL CONSTRAINT DF_PlantillaCosto_Moneda DEFAULT ('USD'),
    Estado           CHAR(1) NOT NULL CONSTRAINT DF_PlantillaCosto_Estado DEFAULT ('A'), -- A=Activa, I=Inactiva
    CreadoPor        VARCHAR(20) NOT NULL,
    FechaCreacion    DATETIME2(0) NOT NULL CONSTRAINT DF_PlantillaCosto_Fecha DEFAULT (SYSUTCDATETIME())
);

CREATE TABLE dbo.ArticuloCosto (
    CostoId          BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_ArticuloCosto PRIMARY KEY,
    PlantillaCostoId INT NULL,
    Articulo         VARCHAR(20) NOT NULL,
    Bodega           VARCHAR(4) NOT NULL,
    CostoLocal       DECIMAL(12,4) NOT NULL CONSTRAINT DF_ArticuloCosto_Local DEFAULT (0),
    CostoDolar       DECIMAL(12,4) NOT NULL CONSTRAINT DF_ArticuloCosto_Dolar DEFAULT (0),
    ActualizadoEn    DATETIME2(0) NOT NULL CONSTRAINT DF_ArticuloCosto_Fecha DEFAULT (SYSUTCDATETIME()),
    CONSTRAINT FK_ArticuloCosto_Plantilla FOREIGN KEY (PlantillaCostoId) REFERENCES dbo.PlantillaCosto(PlantillaCostoId),
    CONSTRAINT FK_ArticuloCosto_Articulo FOREIGN KEY (Articulo) REFERENCES dbo.Articulos(Articulo),
    CONSTRAINT FK_ArticuloCosto_Bodega FOREIGN KEY (Bodega) REFERENCES dbo.Bodegas(Bodega)
);

CREATE TABLE dbo.PlantillaReferencia (
    idNo_Referencia  INT IDENTITY(1,1) NOT NULL CONSTRAINT PK_PlantillaReferencia PRIMARY KEY,
    Descripcion      VARCHAR(60) NOT NULL,
    Tipo             CHAR(1) NOT NULL CONSTRAINT DF_PlantillaRef_Tipo DEFAULT ('A'), -- A=Mixta, F=Farma, C=Consumo
    Estado           CHAR(1) NOT NULL CONSTRAINT DF_PlantillaRef_Estado DEFAULT ('P'), -- P=Planeada, A=Abierta, C=Cerrada
    FechaInicio      DATE NOT NULL,
    FechaFinal       DATE NOT NULL,
    Nota             NVARCHAR(200) NULL,
    CONSTRAINT CK_PlantillaRef_Estado CHECK (Estado IN ('P', 'A', 'C'))
);

/* 4. Teórico (carga CSV físico/costo por plantilla) */
CREATE TABLE dbo.Teorico (
    TeoricoId        BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_Teorico PRIMARY KEY,
    idNo_Referencia  INT NOT NULL,
    Linea            INT NULL,
    Bodega           VARCHAR(4) NOT NULL,
    Articulo         VARCHAR(20) NOT NULL,
    Descripcion      VARCHAR(254) NOT NULL,
    Lote             VARCHAR(20) NULL,
    Localizacion     VARCHAR(12) NULL,
    CantDisponible   DECIMAL(18,4) NOT NULL CONSTRAINT DF_Teorico_Disp DEFAULT (0),
    CantVencida      DECIMAL(18,4) NOT NULL CONSTRAINT DF_Teorico_Venc DEFAULT (0),
    CostoDol         DECIMAL(12,4) NOT NULL CONSTRAINT DF_Teorico_Costo DEFAULT (0),
    Unidad           VARCHAR(10) NULL,
    CONSTRAINT FK_Teorico_Plantilla FOREIGN KEY (idNo_Referencia) REFERENCES dbo.PlantillaReferencia(idNo_Referencia),
    CONSTRAINT FK_Teorico_Articulo FOREIGN KEY (Articulo) REFERENCES dbo.Articulos(Articulo),
    CONSTRAINT FK_Teorico_Bodega FOREIGN KEY (Bodega) REFERENCES dbo.Bodegas(Bodega)
);

/* 5. Conteo Físico (con idempotencia offline, anulación y alerta de series) */
CREATE TABLE dbo.InventarioConteo (
    idNo_general        INT IDENTITY(1,1) NOT NULL CONSTRAINT PK_InventarioConteo PRIMARY KEY,
    ClientUuid          UNIQUEIDENTIFIER NULL,
    idNo_Referencia     INT NOT NULL,
    Bodega              VARCHAR(4) NOT NULL,
    LocalizacionNombre  VARCHAR(12) NOT NULL,
    Rack                VARCHAR(15) NULL,
    Articulo            VARCHAR(20) NOT NULL,
    Lote                VARCHAR(20) NULL,
    Cantidad            DECIMAL(18,4) NOT NULL,
    Conteo              TINYINT NOT NULL, -- 1, 2, 3
    Createby            VARCHAR(20) NOT NULL,
    FechaHora           DATETIME2(0) NOT NULL CONSTRAINT DF_InvConteo_Fecha DEFAULT (SYSUTCDATETIME()),
    Nota                NVARCHAR(250) NULL,
    EstadoRegistro      VARCHAR(10) NOT NULL CONSTRAINT DF_InvConteo_Estado DEFAULT ('ACTIVO'), -- ACTIVO | ANULADO
    AnuladoPor          VARCHAR(20) NULL,
    FechaAnulacion      DATETIME2(0) NULL,
    MotivoAnulacion     NVARCHAR(200) NULL,
    AlertaSerie         BIT NOT NULL CONSTRAINT DF_InvConteo_AlertaSerie DEFAULT (0),
    DetalleAlertaSerie  NVARCHAR(250) NULL,
    CONSTRAINT FK_InvConteo_Plantilla FOREIGN KEY (idNo_Referencia) REFERENCES dbo.PlantillaReferencia(idNo_Referencia),
    CONSTRAINT FK_InvConteo_Loc FOREIGN KEY (Bodega, LocalizacionNombre) REFERENCES dbo.Localizaciones(Bodega, LocalizacionNombre),
    CONSTRAINT FK_InvConteo_Articulo FOREIGN KEY (Articulo) REFERENCES dbo.Articulos(Articulo),
    CONSTRAINT FK_InvConteo_Usuario FOREIGN KEY (Createby) REFERENCES dbo.UsuariosApp(Usuario),
    CONSTRAINT CK_InvConteo_Estado CHECK (EstadoRegistro IN ('ACTIVO', 'ANULADO'))
);

CREATE UNIQUE INDEX UX_InventarioConteo_ClientUuid
    ON dbo.InventarioConteo (ClientUuid)
    WHERE ClientUuid IS NOT NULL;

CREATE INDEX IX_InventarioConteo_Plantilla_Estado
    ON dbo.InventarioConteo (idNo_Referencia, EstadoRegistro, Bodega, LocalizacionNombre);

CREATE TABLE dbo.InventarioConteoSerie (
    ConteoSerieId   BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_InvConteoSerie PRIMARY KEY,
    idNo_general    INT NOT NULL,
    Articulo        VARCHAR(20) NOT NULL,
    SerieNumero     VARCHAR(50) NOT NULL,
    EstadoSerie     VARCHAR(12) NOT NULL CONSTRAINT DF_InvConteoSerie_Estado DEFAULT ('ACTIVO'), -- ACTIVO | ANULADO
    CreadoPor       VARCHAR(20) NOT NULL,
    FechaHora       DATETIME2(0) NOT NULL CONSTRAINT DF_InvConteoSerie_Fecha DEFAULT (SYSUTCDATETIME()),
    CONSTRAINT FK_InvConteoSerie_Conteo FOREIGN KEY (idNo_general) REFERENCES dbo.InventarioConteo(idNo_general),
    CONSTRAINT FK_InvConteoSerie_Articulo FOREIGN KEY (Articulo) REFERENCES dbo.Articulos(Articulo)
);

CREATE TABLE dbo.InventarioConteoAudit (
    AuditId         BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_InvConteoAudit PRIMARY KEY,
    idNo_general    INT NOT NULL,
    Accion          VARCHAR(15) NOT NULL, -- INSERT | UPDATE | ANULAR | SYNC_DUP
    Usuario         VARCHAR(20) NOT NULL,
    RolCodigo       VARCHAR(20) NOT NULL,
    Motivo          NVARCHAR(200) NULL,
    DatosAnteriores NVARCHAR(MAX) NULL,
    DatosNuevos     NVARCHAR(MAX) NULL,
    FechaHora       DATETIME2(0) NOT NULL CONSTRAINT DF_InvConteoAudit_Fecha DEFAULT (SYSUTCDATETIME())
);

/* 6. Base WMS (relleno pedidos, traslados, recepción OC, solicitudes de salida) */
CREATE TABLE dbo.WmsMovimientoCab (
    MovimientoId    BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_WmsMovCab PRIMARY KEY,
    TipoMovimiento  VARCHAR(15) NOT NULL, -- PICK_PEDIDO | TRASLADO | REC_OC | SOL_SALIDA
    ReferenciaExt   VARCHAR(50) NULL,
    BodegaOrigen    VARCHAR(4) NULL,
    BodegaDestino   VARCHAR(4) NULL,
    Estado          VARCHAR(15) NOT NULL CONSTRAINT DF_WmsMovCab_Estado DEFAULT ('BORRADOR'),
    CreadoPor       VARCHAR(20) NOT NULL,
    FechaCreacion   DATETIME2(0) NOT NULL CONSTRAINT DF_WmsMovCab_Fecha DEFAULT (SYSUTCDATETIME())
);

CREATE TABLE dbo.WmsMovimientoDet (
    MovimientoDetId BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_WmsMovDet PRIMARY KEY,
    MovimientoId    BIGINT NOT NULL,
    Linea           INT NOT NULL,
    Articulo        VARCHAR(20) NOT NULL,
    Lote            VARCHAR(20) NULL,
    SerieNumero     VARCHAR(50) NULL,
    LocOrigen       VARCHAR(12) NULL,
    LocDestino      VARCHAR(12) NULL,
    CantidadReq     DECIMAL(18,4) NOT NULL,
    CantidadAtend   DECIMAL(18,4) NOT NULL CONSTRAINT DF_WmsMovDet_Atend DEFAULT (0),
    CONSTRAINT FK_WmsMovDet_Cab FOREIGN KEY (MovimientoId) REFERENCES dbo.WmsMovimientoCab(MovimientoId),
    CONSTRAINT FK_WmsMovDet_Articulo FOREIGN KEY (Articulo) REFERENCES dbo.Articulos(Articulo)
);
GO


---funciones minimas estructuras pwa

SET NOCOUNT ON;
GO

/* 1. Fecha de vencimiento heredada desde carga masiva de lotes */
IF COL_LENGTH('dbo.Ex_Lote', 'FechaVencimiento') IS NULL
    ALTER TABLE dbo.Ex_Lote
        ADD FechaVencimiento date NULL;
GO

/* 2. Control explícito de series en InventarioConteo */
IF COL_LENGTH('dbo.InventarioConteo', 'SeriesEsperadas') IS NULL
    ALTER TABLE dbo.InventarioConteo
        ADD SeriesEsperadas int NOT NULL
            CONSTRAINT DF_InvConteo_SeriesEsp DEFAULT ((0));
GO

IF COL_LENGTH('dbo.InventarioConteo', 'SeriesCapturadas') IS NULL
    ALTER TABLE dbo.InventarioConteo
        ADD SeriesCapturadas int NOT NULL
            CONSTRAINT DF_InvConteo_SeriesCap DEFAULT ((0));
GO

/* 3. Evitar duplicar la misma serie activa dentro del mismo conteo */
IF NOT EXISTS (
    SELECT 1
    FROM sys.indexes
    WHERE name = 'UQ_InvConteoSerie_Activa'
      AND object_id = OBJECT_ID('dbo.InventarioConteoSerie')
)
CREATE UNIQUE INDEX UQ_InvConteoSerie_Activa
    ON dbo.InventarioConteoSerie (idNo_general, SerieNumero)
    WHERE EstadoSerie = 'ACTIVO';
GO




SET NOCOUNT ON;
GO

/* Verificar columnas clave presentes */
SELECT
    t.name AS tabla,
    c.name AS columna,
    ty.name AS tipo,
    c.max_length,
    c.is_nullable
FROM sys.tables t
JOIN sys.columns c ON c.object_id = t.object_id
JOIN sys.types ty ON ty.user_type_id = c.user_type_id
WHERE t.name IN ('PlantillaReferencia','Bodegas','Localizaciones','Articulos','Ex_Lote','Ex_Serie','InventarioConteo','InventarioConteoSerie','InventarioConteoAudit')
  AND c.name IN ('Division','RequiereSerieTeorica','TipoBodega','RequiereLote','RequiereSerie','FechaVencimiento','SeriesEsperadas','SeriesCapturadas','AlertaSerie','DetalleAlertaSerie','Origen','ClientUuid')
ORDER BY t.name, c.column_id;
GO

/* Idempotencia por ClientUuid (excluyendo NULLs) */
IF NOT EXISTS (
    SELECT 1 FROM sys.indexes
    WHERE name = 'UX_InventarioConteo_ClientUuid'
      AND object_id = OBJECT_ID('dbo.InventarioConteo')
)
CREATE UNIQUE INDEX UX_InventarioConteo_ClientUuid
    ON dbo.InventarioConteo (ClientUuid)
    WHERE ClientUuid IS NOT NULL;
GO