USE [WMSApp_FARCOSA];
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

IF OBJECT_ID(N'dbo.RolPermisos', N'U') IS NULL
BEGIN
    CREATE TABLE dbo.RolPermisos (
        RoleId    INT NOT NULL CONSTRAINT FK_RolPermisos_Roles FOREIGN KEY REFERENCES dbo.Roles(RoleId),
        PermisoId INT NOT NULL CONSTRAINT FK_RolPermisos_Permisos FOREIGN KEY REFERENCES dbo.Permisos(PermisoId),
        CONSTRAINT PK_RolPermisos PRIMARY KEY (RoleId, PermisoId)
    );
END
GO

IF OBJECT_ID(N'dbo.UsuarioPermisos', N'U') IS NULL
BEGIN
    CREATE TABLE dbo.UsuarioPermisos (
        UsuarioId INT NOT NULL CONSTRAINT FK_UsuarioPermisos_Usuarios FOREIGN KEY REFERENCES dbo.UsuariosApp(UsuarioId),
        PermisoId INT NOT NULL CONSTRAINT FK_UsuarioPermisos_Permisos FOREIGN KEY REFERENCES dbo.Permisos(PermisoId),
        Permitido BIT NOT NULL CONSTRAINT DF_UsuarioPermisos_Permitido DEFAULT (1),
        CONSTRAINT PK_UsuarioPermisos PRIMARY KEY (UsuarioId, PermisoId)
    );
END
GO