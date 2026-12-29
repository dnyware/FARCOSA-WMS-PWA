SET ANSI_NULLS ON;
GO
SET QUOTED_IDENTIFIER ON;
GO

CREATE OR ALTER PROCEDURE dbo.sp_AnularInventarioConteo
    @idNo_general    INT,
    @Usuario         VARCHAR(20),
    @RolCodigo       VARCHAR(20),
    @MotivoAnulacion NVARCHAR(200)
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    IF LTRIM(RTRIM(COALESCE(@MotivoAnulacion, ''))) = ''
    BEGIN
        RAISERROR('Debe indicar un motivo de anulacion.', 16, 1);
        RETURN;
    END

    DECLARE @DatosAnteriores NVARCHAR(MAX);
    DECLARE @DatosNuevos    NVARCHAR(MAX);
    DECLARE @EstadoActual   VARCHAR(10);

    SELECT
        @EstadoActual = ic.EstadoRegistro,
        @DatosAnteriores =
            N'{"idNo_general":' + CAST(ic.idNo_general AS NVARCHAR(20)) +
            N',"ClientUuid":' + COALESCE(N'"' + CAST(ic.ClientUuid AS NVARCHAR(36)) + N'"', N'null') +
            N',"idNo_Referencia":' + CAST(ic.idNo_Referencia AS NVARCHAR(20)) +
            N',"Bodega":"' + REPLACE(REPLACE(COALESCE(ic.Bodega, N''), N'\', N'\\'), N'"', N'\"') +
            N'","LocalizacionNombre":"' + REPLACE(REPLACE(COALESCE(ic.LocalizacionNombre, N''), N'\', N'\\'), N'"', N'\"') +
            N'","Rack":' + COALESCE(N'"' + REPLACE(REPLACE(ic.Rack, N'\', N'\\'), N'"', N'\"') + N'"', N'null') +
            N',"Articulo":"' + REPLACE(REPLACE(COALESCE(ic.Articulo, N''), N'\', N'\\'), N'"', N'\"') +
            N'","Lote":' + COALESCE(N'"' + REPLACE(REPLACE(ic.Lote, N'\', N'\\'), N'"', N'\"') + N'"', N'null') +
            N',"Vence":' + COALESCE(N'"' + CONVERT(NVARCHAR(10), ic.Vence, 23) + N'"', N'null') +
            N',"Cantidad":' + CAST(ic.Cantidad AS NVARCHAR(40)) +
            N',"Conteo":' + CAST(ic.Conteo AS NVARCHAR(10)) +
            N',"EstadoRegistro":"' + REPLACE(REPLACE(COALESCE(ic.EstadoRegistro, N''), N'\', N'\\'), N'"', N'\"') +
            N'","Origen":"' + REPLACE(REPLACE(COALESCE(ic.Origen, N''), N'\', N'\\'), N'"', N'\"') +
            N'","Nota":' + COALESCE(N'"' + REPLACE(REPLACE(ic.Nota, N'\', N'\\'), N'"', N'\"') + N'"', N'null') + N'}'
    FROM dbo.InventarioConteo ic
    WHERE ic.idNo_general = @idNo_general;

    IF @EstadoActual IS NULL
    BEGIN
        RAISERROR('Registro de conteo no encontrado.', 16, 1);
        RETURN;
    END

    IF @EstadoActual = 'ANULADO'
    BEGIN
        RAISERROR('El registro ya se encuentra ANULADO.', 16, 1);
        RETURN;
    END

    UPDATE dbo.InventarioConteo
       SET EstadoRegistro  = 'ANULADO',
           AnuladoPor      = @Usuario,
           FechaAnulacion  = SYSUTCDATETIME(),
           MotivoAnulacion = LTRIM(RTRIM(@MotivoAnulacion))
     WHERE idNo_general = @idNo_general;

    SELECT
        @DatosNuevos =
            N'{"idNo_general":' + CAST(ic.idNo_general AS NVARCHAR(20)) +
            N',"ClientUuid":' + COALESCE(N'"' + CAST(ic.ClientUuid AS NVARCHAR(36)) + N'"', N'null') +
            N',"idNo_Referencia":' + CAST(ic.idNo_Referencia AS NVARCHAR(20)) +
            N',"Bodega":"' + REPLACE(REPLACE(COALESCE(ic.Bodega, N''), N'\', N'\\'), N'"', N'\"') +
            N'","LocalizacionNombre":"' + REPLACE(REPLACE(COALESCE(ic.LocalizacionNombre, N''), N'\', N'\\'), N'"', N'\"') +
            N'","Rack":' + COALESCE(N'"' + REPLACE(REPLACE(ic.Rack, N'\', N'\\'), N'"', N'\"') + N'"', N'null') +
            N',"Articulo":"' + REPLACE(REPLACE(COALESCE(ic.Articulo, N''), N'\', N'\\'), N'"', N'\"') +
            N'","Lote":' + COALESCE(N'"' + REPLACE(REPLACE(ic.Lote, N'\', N'\\'), N'"', N'\"') + N'"', N'null') +
            N',"Vence":' + COALESCE(N'"' + CONVERT(NVARCHAR(10), ic.Vence, 23) + N'"', N'null') +
            N',"Cantidad":' + CAST(ic.Cantidad AS NVARCHAR(40)) +
            N',"Conteo":' + CAST(ic.Conteo AS NVARCHAR(10)) +
            N',"EstadoRegistro":"' + REPLACE(REPLACE(COALESCE(ic.EstadoRegistro, N''), N'\', N'\\'), N'"', N'\"') +
            N'","AnuladoPor":' + COALESCE(N'"' + REPLACE(REPLACE(ic.AnuladoPor, N'\', N'\\'), N'"', N'\"') + N'"', N'null') +
            N',"FechaAnulacion":' + COALESCE(N'"' + CONVERT(NVARCHAR(27), ic.FechaAnulacion, 126) + N'"', N'null') +
            N',"MotivoAnulacion":' + COALESCE(N'"' + REPLACE(REPLACE(ic.MotivoAnulacion, N'\', N'\\'), N'"', N'\"') + N'"', N'null') + N'}'
    FROM dbo.InventarioConteo ic
    WHERE ic.idNo_general = @idNo_general;

    INSERT INTO dbo.InventarioConteoAudit (
        idNo_general, Accion, Usuario, RolCodigo, Motivo, DatosAnteriores, DatosNuevos
    )
    VALUES (
        @idNo_general, 'ANULAR', @Usuario, @RolCodigo, LTRIM(RTRIM(@MotivoAnulacion)),
        @DatosAnteriores, @DatosNuevos
    );
END;
GO

CREATE OR ALTER PROCEDURE dbo.sp_EditarInventarioConteo
    @idNo_general       INT,
    @Usuario            VARCHAR(20),
    @RolCodigo          VARCHAR(20),
    @Rack               VARCHAR(15),
    @LocalizacionNombre VARCHAR(12),
    @Lote               VARCHAR(20),
    @Conteo             TINYINT,
    @Cantidad           DECIMAL(18,4),
    @Nota               NVARCHAR(250)
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    IF LTRIM(RTRIM(COALESCE(@Nota, ''))) = ''
    BEGIN
        RAISERROR('Debe indicar una nota o motivo para editar.', 16, 1);
        RETURN;
    END

    IF @Conteo NOT IN (1, 2, 3)
    BEGIN
        RAISERROR('El numero de conteo debe ser 1, 2 o 3.', 16, 1);
        RETURN;
    END

    IF NOT EXISTS (
        SELECT 1
        FROM dbo.Localizaciones l
        WHERE UPPER(LTRIM(RTRIM(l.Bodega))) = (
            SELECT UPPER(LTRIM(RTRIM(ic.Bodega)))
            FROM dbo.InventarioConteo ic
            WHERE ic.idNo_general = @idNo_general
        )
          AND UPPER(LTRIM(RTRIM(l.LocalizacionNombre))) = UPPER(LTRIM(RTRIM(@LocalizacionNombre)))
    )
    BEGIN
        RAISERROR('La localizacion indicada no existe para la bodega del registro.', 16, 1);
        RETURN;
    END

    DECLARE @DatosAnteriores NVARCHAR(MAX);
    DECLARE @DatosNuevos    NVARCHAR(MAX);
    DECLARE @EstadoActual   VARCHAR(10);

    SELECT
        @EstadoActual = ic.EstadoRegistro,
        @DatosAnteriores =
            N'{"idNo_general":' + CAST(ic.idNo_general AS NVARCHAR(20)) +
            N',"ClientUuid":' + COALESCE(N'"' + CAST(ic.ClientUuid AS NVARCHAR(36)) + N'"', N'null') +
            N',"idNo_Referencia":' + CAST(ic.idNo_Referencia AS NVARCHAR(20)) +
            N',"Bodega":"' + REPLACE(REPLACE(COALESCE(ic.Bodega, N''), N'\', N'\\'), N'"', N'\"') +
            N'","LocalizacionNombre":"' + REPLACE(REPLACE(COALESCE(ic.LocalizacionNombre, N''), N'\', N'\\'), N'"', N'\"') +
            N'","Rack":' + COALESCE(N'"' + REPLACE(REPLACE(ic.Rack, N'\', N'\\'), N'"', N'\"') + N'"', N'null') +
            N',"Articulo":"' + REPLACE(REPLACE(COALESCE(ic.Articulo, N''), N'\', N'\\'), N'"', N'\"') +
            N'","Lote":' + COALESCE(N'"' + REPLACE(REPLACE(ic.Lote, N'\', N'\\'), N'"', N'\"') + N'"', N'null') +
            N',"Vence":' + COALESCE(N'"' + CONVERT(NVARCHAR(10), ic.Vence, 23) + N'"', N'null') +
            N',"Cantidad":' + CAST(ic.Cantidad AS NVARCHAR(40)) +
            N',"Conteo":' + CAST(ic.Conteo AS NVARCHAR(10)) +
            N',"EstadoRegistro":"' + REPLACE(REPLACE(COALESCE(ic.EstadoRegistro, N''), N'\', N'\\'), N'"', N'\"') +
            N'","Nota":' + COALESCE(N'"' + REPLACE(REPLACE(ic.Nota, N'\', N'\\'), N'"', N'\"') + N'"', N'null') + N'}'
    FROM dbo.InventarioConteo ic
    WHERE ic.idNo_general = @idNo_general;

    IF @EstadoActual IS NULL
    BEGIN
        RAISERROR('Registro de conteo no encontrado.', 16, 1);
        RETURN;
    END

    IF @EstadoActual = 'ANULADO'
    BEGIN
        RAISERROR('No se puede editar un registro ANULADO.', 16, 1);
        RETURN;
    END

    UPDATE dbo.InventarioConteo
       SET Rack               = NULLIF(UPPER(LTRIM(RTRIM(@Rack))), ''),
           LocalizacionNombre = UPPER(LTRIM(RTRIM(@LocalizacionNombre))),
           Lote               = COALESCE(NULLIF(UPPER(LTRIM(RTRIM(@Lote))), ''), 'ND'),
           Conteo             = @Conteo,
           Cantidad           = @Cantidad,
           Nota               = LTRIM(RTRIM(@Nota))
     WHERE idNo_general = @idNo_general;

    SELECT
        @DatosNuevos =
            N'{"idNo_general":' + CAST(ic.idNo_general AS NVARCHAR(20)) +
            N',"ClientUuid":' + COALESCE(N'"' + CAST(ic.ClientUuid AS NVARCHAR(36)) + N'"', N'null') +
            N',"idNo_Referencia":' + CAST(ic.idNo_Referencia AS NVARCHAR(20)) +
            N',"Bodega":"' + REPLACE(REPLACE(COALESCE(ic.Bodega, N''), N'\', N'\\'), N'"', N'\"') +
            N'","LocalizacionNombre":"' + REPLACE(REPLACE(COALESCE(ic.LocalizacionNombre, N''), N'\', N'\\'), N'"', N'\"') +
            N'","Rack":' + COALESCE(N'"' + REPLACE(REPLACE(ic.Rack, N'\', N'\\'), N'"', N'\"') + N'"', N'null') +
            N',"Articulo":"' + REPLACE(REPLACE(COALESCE(ic.Articulo, N''), N'\', N'\\'), N'"', N'\"') +
            N'","Lote":' + COALESCE(N'"' + REPLACE(REPLACE(ic.Lote, N'\', N'\\'), N'"', N'\"') + N'"', N'null') +
            N',"Vence":' + COALESCE(N'"' + CONVERT(NVARCHAR(10), ic.Vence, 23) + N'"', N'null') +
            N',"Cantidad":' + CAST(ic.Cantidad AS NVARCHAR(40)) +
            N',"Conteo":' + CAST(ic.Conteo AS NVARCHAR(10)) +
            N',"EstadoRegistro":"' + REPLACE(REPLACE(COALESCE(ic.EstadoRegistro, N''), N'\', N'\\'), N'"', N'\"') +
            N'","Nota":' + COALESCE(N'"' + REPLACE(REPLACE(ic.Nota, N'\', N'\\'), N'"', N'\"') + N'"', N'null') + N'}'
    FROM dbo.InventarioConteo ic
    WHERE ic.idNo_general = @idNo_general;

    INSERT INTO dbo.InventarioConteoAudit (
        idNo_general, Accion, Usuario, RolCodigo, Motivo, DatosAnteriores, DatosNuevos
    )
    VALUES (
        @idNo_general, 'EDITAR', @Usuario, @RolCodigo, LTRIM(RTRIM(@Nota)),
        @DatosAnteriores, @DatosNuevos
    );
END;
GO

CREATE OR ALTER VIEW dbo.vw_wms_cobertura_rack_real
AS
WITH TeoRack AS (
    SELECT
        t.idNo_Referencia,
        UPPER(LTRIM(RTRIM(t.Bodega)))                                    AS Bodega,
        UPPER(LTRIM(RTRIM(COALESCE(l.Rack, t.Localizacion, 'SIN_RACK')))) AS Rack,
        UPPER(REPLACE(LTRIM(RTRIM(t.Articulo)), ' ', ''))                 AS Articulo,
        SUM(t.CantDisponible)                                             AS TeoricoUnd,
        MAX(t.CostoDol)                                                   AS CostoDol
    FROM dbo.Teorico t
    LEFT JOIN dbo.Localizaciones l
        ON UPPER(LTRIM(RTRIM(l.Bodega))) = UPPER(LTRIM(RTRIM(t.Bodega)))
       AND UPPER(LTRIM(RTRIM(l.LocalizacionNombre))) = UPPER(LTRIM(RTRIM(COALESCE(t.Localizacion, ''))))
    GROUP BY
        t.idNo_Referencia,
        UPPER(LTRIM(RTRIM(t.Bodega))),
        UPPER(LTRIM(RTRIM(COALESCE(l.Rack, t.Localizacion, 'SIN_RACK')))),
        UPPER(REPLACE(LTRIM(RTRIM(t.Articulo)), ' ', ''))
),
ConRack AS (
    SELECT
        ic.idNo_Referencia,
        UPPER(LTRIM(RTRIM(ic.Bodega)))                                    AS Bodega,
        UPPER(LTRIM(RTRIM(COALESCE(ic.Rack, l.Rack, 'SIN_RACK'))))        AS Rack,
        UPPER(REPLACE(LTRIM(RTRIM(ic.Articulo)), ' ', ''))                 AS Articulo,
        SUM(CASE WHEN ic.Conteo = 1 THEN ic.Cantidad ELSE 0 END)         AS Conteo1,
        SUM(CASE WHEN ic.Conteo = 2 THEN ic.Cantidad ELSE 0 END)         AS Conteo2,
        SUM(CASE WHEN ic.Conteo = 3 THEN ic.Cantidad ELSE 0 END)         AS Conteo3,
        CASE
            WHEN SUM(CASE WHEN ic.Conteo = 3 THEN ic.Cantidad ELSE 0 END) > 0
                THEN SUM(CASE WHEN ic.Conteo = 3 THEN ic.Cantidad ELSE 0 END)
            WHEN SUM(CASE WHEN ic.Conteo = 2 THEN ic.Cantidad ELSE 0 END) > 0
                THEN SUM(CASE WHEN ic.Conteo = 2 THEN ic.Cantidad ELSE 0 END)
            ELSE SUM(CASE WHEN ic.Conteo = 1 THEN ic.Cantidad ELSE 0 END)
        END                                                              AS FisicoUnd
    FROM dbo.InventarioConteo ic
    LEFT JOIN dbo.Localizaciones l
        ON UPPER(LTRIM(RTRIM(l.Bodega))) = UPPER(LTRIM(RTRIM(ic.Bodega)))
       AND UPPER(LTRIM(RTRIM(l.LocalizacionNombre))) = UPPER(LTRIM(RTRIM(ic.LocalizacionNombre)))
    WHERE ic.EstadoRegistro = 'ACTIVO'
    GROUP BY
        ic.idNo_Referencia,
        UPPER(LTRIM(RTRIM(ic.Bodega))),
        UPPER(LTRIM(RTRIM(COALESCE(ic.Rack, l.Rack, 'SIN_RACK')))),
        UPPER(REPLACE(LTRIM(RTRIM(ic.Articulo)), ' ', ''))
)
SELECT
    COALESCE(tr.idNo_Referencia, cr.idNo_Referencia) AS idNo_Referencia,
    COALESCE(tr.Bodega, cr.Bodega)                   AS Bodega,
    COALESCE(tr.Rack, cr.Rack, 'SIN_RACK')           AS Rack,
    COUNT(DISTINCT tr.Articulo)                      AS N_Teoricos,
    COUNT(DISTINCT CASE WHEN tr.Articulo IS NOT NULL AND cr.Articulo IS NOT NULL THEN cr.Articulo END) AS n_Contados,
    COUNT(DISTINCT CASE WHEN tr.Articulo IS NULL AND cr.Articulo IS NOT NULL THEN cr.Articulo END)     AS FueraCorte_Arts,
    SUM(COALESCE(tr.TeoricoUnd, 0))                  AS TeoricoUnd,
    SUM(COALESCE(cr.Conteo1, 0))                     AS Conteo1,
    SUM(COALESCE(cr.Conteo2, 0))                     AS Conteo2,
    SUM(COALESCE(cr.Conteo3, 0))                     AS Conteo3,
    SUM(COALESCE(cr.FisicoUnd, 0))                   AS FisicoUnd,
    SUM(COALESCE(cr.FisicoUnd, 0) - COALESCE(tr.TeoricoUnd, 0)) AS DifUnd,
    SUM((COALESCE(cr.FisicoUnd, 0) - COALESCE(tr.TeoricoUnd, 0)) * COALESCE(ac.CostoDolar, tr.CostoDol, 0)) AS DifCostoUSD,
    SUM(COALESCE(cr.Conteo2, 0) - COALESCE(cr.Conteo1, 0)) AS DeltaC2_C1
FROM TeoRack tr
FULL OUTER JOIN ConRack cr
    ON cr.idNo_Referencia = tr.idNo_Referencia
   AND cr.Bodega = tr.Bodega
   AND cr.Rack = tr.Rack
   AND cr.Articulo = tr.Articulo
OUTER APPLY (
    SELECT TOP (1) c.CostoDolar
    FROM dbo.ArticuloCosto c
    WHERE UPPER(REPLACE(LTRIM(RTRIM(c.Articulo)), ' ', '')) = COALESCE(tr.Articulo, cr.Articulo)
      AND UPPER(LTRIM(RTRIM(c.Bodega))) = COALESCE(tr.Bodega, cr.Bodega)
    ORDER BY c.ActualizadoEn DESC, c.CostoId DESC
) ac
GROUP BY
    COALESCE(tr.idNo_Referencia, cr.idNo_Referencia),
    COALESCE(tr.Bodega, cr.Bodega),
    COALESCE(tr.Rack, cr.Rack, 'SIN_RACK');
GO