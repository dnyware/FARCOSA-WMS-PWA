/* ============================================================================
   AJUSTES INCREMENTALES + SP AUDITORIA ANULACION + VISTAS (DASHBOARD/OPER/RES)
   MOTOR : MS SQL Server 2019 (sobre esquema real dbo.*)
   ============================================================================ */

SET NOCOUNT ON;
GO

/* ----------------------------------------------------------------------------
   1. COLUMNAS FALTANTES EN TABLAS EXISTENTES
   ---------------------------------------------------------------------------- */
IF COL_LENGTH('dbo.PlantillaReferencia', 'Division') IS NULL
    ALTER TABLE dbo.PlantillaReferencia
        ADD Division varchar(20) NOT NULL
            CONSTRAINT DF_PlantillaRef_Division DEFAULT ('CONSUMO');
GO

IF COL_LENGTH('dbo.PlantillaReferencia', 'RequiereSerieTeorica') IS NULL
    ALTER TABLE dbo.PlantillaReferencia
        ADD RequiereSerieTeorica bit NOT NULL
            CONSTRAINT DF_PlantillaRef_ReqSerieTeo DEFAULT ((0));
GO

IF COL_LENGTH('dbo.InventarioConteo', 'Vence') IS NULL
    ALTER TABLE dbo.InventarioConteo
        ADD Vence date NULL;
GO

IF COL_LENGTH('dbo.InventarioConteo', 'Origen') IS NULL
    ALTER TABLE dbo.InventarioConteo
        ADD Origen varchar(15) NOT NULL
            CONSTRAINT DF_InvConteo_Origen DEFAULT ('PWA');
GO

/* ----------------------------------------------------------------------------
   2. INDICES RECOMENDADOS (EVITAR ESCANEOS EN MONITOR Y RESULTADO)
   ---------------------------------------------------------------------------- */
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_InvConteo_Ref_Estado' AND object_id = OBJECT_ID('dbo.InventarioConteo'))
    CREATE INDEX IX_InvConteo_Ref_Estado
        ON dbo.InventarioConteo (idNo_Referencia, EstadoRegistro, Bodega, Articulo)
        INCLUDE (LocalizacionNombre, Lote, Cantidad, Conteo, FechaHora);
GO

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_Teorico_Ref_Art' AND object_id = OBJECT_ID('dbo.Teorico'))
    CREATE INDEX IX_Teorico_Ref_Art
        ON dbo.Teorico (idNo_Referencia, Bodega, Articulo)
        INCLUDE (Localizacion, Lote, CantDisponible, CantVencida, CostoDol);
GO

/* ----------------------------------------------------------------------------
   3. SP: ANULAR CONTEO CON AUDITORIA JSON TRANSACCIONAL
   ---------------------------------------------------------------------------- */
IF OBJECT_ID('dbo.sp_AnularInventarioConteo', 'P') IS NOT NULL
    DROP PROCEDURE dbo.sp_AnularInventarioConteo;
GO

CREATE PROCEDURE dbo.sp_AnularInventarioConteo
    @idNo_general     int,
    @Usuario          varchar(20),
    @RolCodigo        varchar(20),
    @MotivoAnulacion  nvarchar(200)
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    IF LTRIM(RTRIM(COALESCE(@MotivoAnulacion, ''))) = ''
    BEGIN
        RAISERROR('Debe indicar un motivo de anulacion.', 16, 1);
        RETURN;
    END

    DECLARE @DatosAnteriores nvarchar(max);
    DECLARE @DatosNuevos    nvarchar(max);
    DECLARE @EstadoActual   varchar(10);

    SELECT
        @EstadoActual = EstadoRegistro,
        @DatosAnteriores = (
            SELECT
                ic.idNo_general,
                ic.idNo_Referencia,
                ic.Bodega,
                ic.LocalizacionNombre,
                ic.Rack,
                ic.Articulo,
                ic.Lote,
                ic.Vence,
                ic.Cantidad,
                ic.Conteo,
                ic.EstadoRegistro,
                ic.Origen,
                ic.Nota
            FROM dbo.InventarioConteo ic
            WHERE ic.idNo_general = @idNo_general
            FOR JSON PATH, WITHOUT_ARRAY_WRAPPER
        )
    FROM dbo.InventarioConteo
    WHERE idNo_general = @idNo_general;

    IF @EstadoActual IS NULL
    BEGIN
        RAISERROR('El registro de conteo no existe.', 16, 1);
        RETURN;
    END

    IF @EstadoActual <> 'ACTIVO'
    BEGIN
        RAISERROR('Solo se pueden anular registros en estado ACTIVO.', 16, 1);
        RETURN;
    END

    BEGIN TRAN;

    UPDATE dbo.InventarioConteo
    SET
        EstadoRegistro  = 'ANULADO',
        AnuladoPor      = @Usuario,
        FechaAnulacion  = SYSUTCDATETIME(),
        MotivoAnulacion = LTRIM(RTRIM(@MotivoAnulacion))
    WHERE idNo_general = @idNo_general
      AND EstadoRegistro = 'ACTIVO';

    SET @DatosNuevos = (
        SELECT
            ic.idNo_general,
            ic.EstadoRegistro,
            ic.AnuladoPor,
            ic.FechaAnulacion,
            ic.MotivoAnulacion
        FROM dbo.InventarioConteo ic
        WHERE ic.idNo_general = @idNo_general
        FOR JSON PATH, WITHOUT_ARRAY_WRAPPER
    );

    INSERT INTO dbo.InventarioConteoAudit (
        idNo_general, Accion, Usuario, RolCodigo, Motivo, DatosAnteriores, DatosNuevos
    )
    VALUES (
        @idNo_general, 'ANULAR', @Usuario, @RolCodigo, LTRIM(RTRIM(@MotivoAnulacion)),
        @DatosAnteriores, @DatosNuevos
    );

    COMMIT TRAN;
END;
GO

/* ----------------------------------------------------------------------------
   4. VISTA: CONTEOS ACTIVOS CONSOLIDados (C1, C2, C3, VALIDO)
   ---------------------------------------------------------------------------- */
IF OBJECT_ID('dbo.vw_wms_conteo_activo_resumen', 'V') IS NOT NULL
    DROP VIEW dbo.vw_wms_conteo_activo_resumen;
GO

CREATE VIEW dbo.vw_wms_conteo_activo_resumen
AS
SELECT
    ic.idNo_Referencia,
    UPPER(LTRIM(RTRIM(ic.Bodega)))                                 AS Bodega,
    UPPER(REPLACE(LTRIM(RTRIM(ic.Articulo)), ' ', ''))              AS Articulo,
    UPPER(LTRIM(RTRIM(COALESCE(ic.LocalizacionNombre, ''))))        AS LocalizacionNombre,
    UPPER(LTRIM(RTRIM(COALESCE(ic.Lote, 'ND'))))                    AS Lote,
    SUM(CASE WHEN ic.Conteo = 1 THEN ic.Cantidad ELSE 0 END)        AS Conteo1,
    SUM(CASE WHEN ic.Conteo = 2 THEN ic.Cantidad ELSE 0 END)        AS Conteo2,
    SUM(CASE WHEN ic.Conteo = 3 THEN ic.Cantidad ELSE 0 END)        AS Conteo3,
    CASE
        WHEN SUM(CASE WHEN ic.Conteo = 3 THEN ic.Cantidad ELSE 0 END) > 0
            THEN SUM(CASE WHEN ic.Conteo = 3 THEN ic.Cantidad ELSE 0 END)
        WHEN SUM(CASE WHEN ic.Conteo = 2 THEN ic.Cantidad ELSE 0 END) > 0
            THEN SUM(CASE WHEN ic.Conteo = 2 THEN ic.Cantidad ELSE 0 END)
        ELSE SUM(CASE WHEN ic.Conteo = 1 THEN ic.Cantidad ELSE 0 END)
    END                                                             AS FisicoValido,
    COUNT(*)                                                        AS CantCapturas,
    MAX(ic.FechaHora)                                               AS UltimaFechaHora
FROM dbo.InventarioConteo ic
WHERE ic.EstadoRegistro = 'ACTIVO'
GROUP BY
    ic.idNo_Referencia,
    UPPER(LTRIM(RTRIM(ic.Bodega))),
    UPPER(REPLACE(LTRIM(RTRIM(ic.Articulo)), ' ', '')),
    UPPER(LTRIM(RTRIM(COALESCE(ic.LocalizacionNombre, '')))),
    UPPER(LTRIM(RTRIM(COALESCE(ic.Lote, 'ND'))));
GO

/* ----------------------------------------------------------------------------
   5. VISTA: COMPARACION / RESULTADO (FILTROS DIVISION, BODEGA, CATEGORIA)
   ---------------------------------------------------------------------------- */
IF OBJECT_ID('dbo.vw_wms_resultado_comparacion', 'V') IS NOT NULL
    DROP VIEW dbo.vw_wms_resultado_comparacion;
GO

CREATE VIEW dbo.vw_wms_resultado_comparacion
AS
WITH TeoricoArt AS (
    SELECT
        t.idNo_Referencia,
        UPPER(LTRIM(RTRIM(t.Bodega)))                     AS Bodega,
        UPPER(REPLACE(LTRIM(RTRIM(t.Articulo)), ' ', ''))  AS Articulo,
        SUM(t.CantDisponible)                             AS TeoricoDisp,
        SUM(t.CantVencida)                                AS TeoricoVenc,
        MAX(t.CostoDol)                                   AS CostoDolTeorico
    FROM dbo.Teorico t
    GROUP BY
        t.idNo_Referencia,
        UPPER(LTRIM(RTRIM(t.Bodega))),
        UPPER(REPLACE(LTRIM(RTRIM(t.Articulo)), ' ', ''))
),
FisicoArt AS (
    SELECT
        r.idNo_Referencia,
        r.Bodega,
        r.Articulo,
        SUM(r.Conteo1)                                      AS Conteo1,
        SUM(r.Conteo2)                                      AS Conteo2,
        SUM(r.Conteo3)                                      AS Conteo3,
        SUM(r.FisicoValido)                                 AS FisicoUnidades,
        COUNT(DISTINCT r.LocalizacionNombre)                AS UbicacionesContadas,
        MAX(r.UltimaFechaHora)                              AS UltimaFechaHora
    FROM dbo.vw_wms_conteo_activo_resumen r
    GROUP BY
        r.idNo_Referencia,
        r.Bodega,
        r.Articulo
)
SELECT
    COALESCE(ta.idNo_Referencia, fa.idNo_Referencia)        AS idNo_Referencia,
    pr.Descripcion                                          AS PlantillaNombre,
    pr.Estado                                               AS EstadoPlantilla,
    CASE WHEN pr.FechaFinal < pr.FechaInicio THEN 1 ELSE 0 END AS AlertaFechasInvertidas,
    COALESCE(NULLIF(LTRIM(RTRIM(a.Division)), ''), pr.Division) AS Division,
    COALESCE(ta.Bodega, fa.Bodega)                          AS Bodega,
    COALESCE(b.Nombre, '')                                  AS BodegaNombre,
    COALESCE(NULLIF(LTRIM(RTRIM(a.Categoria)), ''), 'SIN_CATEGORIA') AS Categoria,
    COALESCE(NULLIF(LTRIM(RTRIM(a.Proveedor)), ''), 'SIN_PROVEEDOR') AS Proveedor,
    COALESCE(ta.Articulo, fa.Articulo)                      AS Articulo,
    COALESCE(a.Descripcion, '')                             AS Descripcion,
    COALESCE(a.UM, 'UND')                                   AS UM,
    COALESCE(ac.CostoDolar, ta.CostoDolTeorico, 0)          AS CostoDolar,
    COALESCE(ta.TeoricoDisp, 0)                             AS TeoricoUnidades,
    COALESCE(ta.TeoricoVenc, 0)                             AS TeoricoVencida,
    COALESCE(fa.Conteo1, 0)                                 AS Conteo1,
    COALESCE(fa.Conteo2, 0)                                 AS Conteo2,
    COALESCE(fa.Conteo3, 0)                                 AS Conteo3,
    COALESCE(fa.FisicoUnidades, 0)                          AS FisicoUnidades,
    COALESCE(fa.FisicoUnidades, 0) - COALESCE(ta.TeoricoDisp, 0) AS DifUnidades,
    (COALESCE(fa.FisicoUnidades, 0) - COALESCE(ta.TeoricoDisp, 0))
        * COALESCE(ac.CostoDolar, ta.CostoDolTeorico, 0)    AS DifCostoUSD,
    COALESCE(fa.UbicacionesContadas, 0)                     AS UbicacionesContadas,
    CASE
        WHEN pr.RequiereSerieTeorica = 0 AND COALESCE(a.RequiereSerie, 0) = 0
            THEN 'NO_APLICA_SERIE_TEORICA'
        ELSE 'CON_SERIE_TEORICA'
    END                                                     AS EstadoSerie,
    CASE
        WHEN fa.FisicoUnidades IS NULL AND COALESCE(ta.TeoricoDisp, 0) > 0 THEN 'PENDIENTE'
        WHEN COALESCE(fa.FisicoUnidades, 0) = COALESCE(ta.TeoricoDisp, 0) THEN 'CUADRADO'
        WHEN COALESCE(fa.FisicoUnidades, 0) < COALESCE(ta.TeoricoDisp, 0) THEN 'FALTANTE'
        ELSE 'SOBRANTE'
    END                                                     AS EstadoCuadre,
    fa.UltimaFechaHora
FROM TeoricoArt ta
FULL OUTER JOIN FisicoArt fa
    ON fa.idNo_Referencia = ta.idNo_Referencia
   AND fa.Bodega = ta.Bodega
   AND fa.Articulo = ta.Articulo
INNER JOIN dbo.PlantillaReferencia pr
    ON pr.idNo_Referencia = COALESCE(ta.idNo_Referencia, fa.idNo_Referencia)
LEFT JOIN dbo.Articulos a
    ON UPPER(REPLACE(LTRIM(RTRIM(a.Articulo)), ' ', '')) = COALESCE(ta.Articulo, fa.Articulo)
LEFT JOIN dbo.Bodegas b
    ON UPPER(LTRIM(RTRIM(b.Bodega))) = COALESCE(ta.Bodega, fa.Bodega)
OUTER APPLY (
    SELECT TOP (1) c.CostoDolar
    FROM dbo.ArticuloCosto c
    WHERE UPPER(REPLACE(LTRIM(RTRIM(c.Articulo)), ' ', '')) = COALESCE(ta.Articulo, fa.Articulo)
      AND UPPER(LTRIM(RTRIM(c.Bodega))) = COALESCE(ta.Bodega, fa.Bodega)
    ORDER BY c.ActualizadoEn DESC, c.CostoId DESC
) ac;
GO

/* ----------------------------------------------------------------------------
   6. VISTA: BOLETA DE EXPORTACION (UBICACION + LOTE + SERIES)
   ---------------------------------------------------------------------------- */
IF OBJECT_ID('dbo.vw_wms_boleta_exportacion', 'V') IS NOT NULL
    DROP VIEW dbo.vw_wms_boleta_exportacion;
GO

CREATE VIEW dbo.vw_wms_boleta_exportacion
AS
SELECT
    ic.idNo_Referencia,
    pr.Descripcion                                          AS PlantillaNombre,
    COALESCE(NULLIF(LTRIM(RTRIM(a.Division)), ''), pr.Division) AS Division,
    COALESCE(NULLIF(LTRIM(RTRIM(a.Categoria)), ''), 'SIN_CATEGORIA') AS Categoria,
    UPPER(LTRIM(RTRIM(ic.Bodega)))                          AS Bodega,
    UPPER(REPLACE(LTRIM(RTRIM(ic.Articulo)), ' ', ''))       AS Articulo,
    COALESCE(a.Descripcion, '')                             AS Descripcion,
    ic.Rack,
    UPPER(LTRIM(RTRIM(COALESCE(ic.LocalizacionNombre, '')))) AS LocalizacionNombre,
    UPPER(LTRIM(RTRIM(COALESCE(ic.Lote, 'ND'))))             AS Lote,
    ic.Vence,
    CASE
        WHEN pr.RequiereSerieTeorica = 0 AND COALESCE(a.RequiereSerie, 0) = 0
            THEN 'NO_APLICA_SERIE_TEORICA'
        ELSE COALESCE(s.SerieNumero, 'SIN_SERIE')
    END                                                     AS SerieNumero,
    COALESCE(el.Cantidad, 0)                                AS TeoricoLoteUbicacion,
    ic.Conteo                                               AS NumeroConteo,
    ic.Cantidad                                             AS CantidadContada,
    ic.Createby,
    ic.Origen,
    ic.Nota,
    ic.FechaHora
FROM dbo.InventarioConteo ic
INNER JOIN dbo.PlantillaReferencia pr
    ON pr.idNo_Referencia = ic.idNo_Referencia
LEFT JOIN dbo.Articulos a
    ON UPPER(REPLACE(LTRIM(RTRIM(a.Articulo)), ' ', '')) = UPPER(REPLACE(LTRIM(RTRIM(ic.Articulo)), ' ', ''))
LEFT JOIN dbo.Ex_Lote el
    ON el.idNo_Referencia = ic.idNo_Referencia
   AND UPPER(LTRIM(RTRIM(el.Bodega))) = UPPER(LTRIM(RTRIM(ic.Bodega)))
   AND UPPER(REPLACE(LTRIM(RTRIM(el.Articulo)), ' ', '')) = UPPER(REPLACE(LTRIM(RTRIM(ic.Articulo)), ' ', ''))
   AND UPPER(LTRIM(RTRIM(el.LocalizacionNombre))) = UPPER(LTRIM(RTRIM(COALESCE(ic.LocalizacionNombre, ''))))
   AND UPPER(LTRIM(RTRIM(el.Lote))) = UPPER(LTRIM(RTRIM(COALESCE(ic.Lote, 'ND'))))
LEFT JOIN dbo.InventarioConteoSerie s
    ON s.idNo_general = ic.idNo_general
   AND s.EstadoSerie = 'ACTIVO'
WHERE ic.EstadoRegistro = 'ACTIVO';
GO