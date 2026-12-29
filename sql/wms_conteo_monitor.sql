-- Vistas y bitácora para Conteo Físico (Consumo: sin seriales ni vencimiento bloqueante)
-- No modifica tablas nativas de Softland ERP.

IF OBJECT_ID('dbo.WMS_Conteo_Auditoria', 'U') IS NULL
BEGIN
    CREATE TABLE dbo.WMS_Conteo_Auditoria (
        AuditId        INT IDENTITY(1,1) PRIMARY KEY,
        NoReg          INT NOT NULL,
        clientUuid     VARCHAR(64) NULL,
        Accion         VARCHAR(20) NOT NULL, -- EDITAR | ANULAR
        Usuario        VARCHAR(60) NOT NULL,
        Motivo         NVARCHAR(500) NOT NULL,
        SnapshotAntes  NVARCHAR(MAX) NULL,
        FechaHora      DATETIME NOT NULL DEFAULT GETDATE()
    );
    CREATE INDEX IX_WMS_Conteo_Auditoria_NoReg ON dbo.WMS_Conteo_Auditoria (NoReg, FechaHora DESC);
END
GO

CREATE OR ALTER VIEW dbo.vw_wms_conteo_consolidado
AS
WITH ConteosActivos AS (
    SELECT
        c.No_Plantilla,
        UPPER(LTRIM(RTRIM(c.Bodega)))                       AS Bodega,
        UPPER(LTRIM(RTRIM(ISNULL(c.Rack, 'SIN_RACK'))))      AS Rack,
        UPPER(LTRIM(RTRIM(ISNULL(c.Ubicacion, ''))))         AS Ubicacion,
        UPPER(LTRIM(RTRIM(c.Articulo)))                      AS Articulo,
        UPPER(LTRIM(RTRIM(ISNULL(c.Lote, 'DC'))))            AS Lote,
        c.NoReg,
        c.clientUuid,
        c.Conteo1,
        c.Conteo2,
        c.Conteo3,
        c.Nota,
        c.FechaHora,
        COALESCE(c.Conteo3, c.Conteo2, c.Conteo1, c.Cantidad, 0) AS CantidadEfectiva
    FROM dbo.WMS_Conteo_Detalle c
    WHERE ISNULL(c.Estado, 'ACTIVO') <> 'ANULADO'
)
SELECT
    No_Plantilla,
    Bodega,
    Rack,
    Ubicacion,
    Articulo,
    Lote,
    COUNT(*)                                           AS RegistrosActivos,
    SUM(ISNULL(Conteo1, 0))                            AS Conteo1,
    SUM(ISNULL(Conteo2, 0))                            AS Conteo2,
    SUM(ISNULL(Conteo3, 0))                            AS Conteo3,
    SUM(CantidadEfectiva)                              AS FisicoConsolidado,
    SUM(ISNULL(Conteo2, 0) - ISNULL(Conteo1, 0))        AS DeltaC2_C1,
    MAX(FechaHora)                                     AS UltimaFechaHora,
    STRING_AGG(NULLIF(LTRIM(RTRIM(Nota)), ''), ' | ') AS Notas
FROM ConteosActivos
GROUP BY No_Plantilla, Bodega, Rack, Ubicacion, Articulo, Lote;
GO

CREATE OR ALTER VIEW dbo.vw_wms_cobertura_rack
AS
WITH Teo AS (
    SELECT
        UPPER(LTRIM(RTRIM(BODEGA)))                         AS Bodega,
        UPPER(LTRIM(RTRIM(ISNULL(LOCALIZACION, 'SIN_RACK')))) AS RackKey,
        UPPER(LTRIM(RTRIM(ARTICULO)))                       AS Articulo,
        SUM(ISNULL(CANT_DISPONIBLE, 0))                     AS TeoricoUnd,
        MAX(ISNULL(COSTO_DOL, 0))                           AS CostoDol
    FROM dbo.WMS_Teorico_Snapshot
    GROUP BY
        UPPER(LTRIM(RTRIM(BODEGA))),
        UPPER(LTRIM(RTRIM(ISNULL(LOCALIZACION, 'SIN_RACK')))),
        UPPER(LTRIM(RTRIM(ARTICULO)))
),
Con AS (
    SELECT
        No_Plantilla,
        Bodega,
        Rack,
        Articulo,
        SUM(FisicoConsolidado) AS FisicoUnd,
        SUM(DeltaC2_C1)      AS DeltaC2_C1,
        COUNT(*)             AS FilasConteo
    FROM dbo.vw_wms_conteo_consolidado
    GROUP BY No_Plantilla, Bodega, Rack, Articulo
)
SELECT
    COALESCE(c.No_Plantilla, 6)                        AS idNo_Referencia,
    COALESCE(c.Bodega, t.Bodega)                       AS Bodega,
    COALESCE(c.Rack, t.RackKey, 'SIN_RACK')            AS Rack,
    COUNT(DISTINCT t.Articulo)                         AS N_Teoricos,
    COUNT(DISTINCT CASE WHEN c.Articulo IS NOT NULL AND t.Articulo IS NOT NULL THEN c.Articulo END) AS n_Contados,
    COUNT(DISTINCT CASE WHEN c.Articulo IS NOT NULL AND t.Articulo IS NULL THEN c.Articulo END)     AS FueraCorte_Arts,
    SUM(ISNULL(t.TeoricoUnd, 0))                       AS TeoricoUnd,
    SUM(ISNULL(c.FisicoUnd, 0))                        AS FisicoUnd,
    SUM(ISNULL(c.FisicoUnd, 0) - ISNULL(t.TeoricoUnd, 0)) AS DifUnd,
    SUM((ISNULL(c.FisicoUnd, 0) - ISNULL(t.TeoricoUnd, 0)) * ISNULL(t.CostoDol, 0)) AS DifCostoUSD,
    SUM(ISNULL(c.DeltaC2_C1, 0))                       AS DeltaC2_C1
FROM Teo t
FULL OUTER JOIN Con c
    ON c.Bodega = t.Bodega AND c.Articulo = t.Articulo
GROUP BY
    COALESCE(c.No_Plantilla, 6),
    COALESCE(c.Bodega, t.Bodega),
    COALESCE(c.Rack, t.RackKey, 'SIN_RACK');
GO