Levantar servicio WMS local powershell :
 php -S localhost:8000 -t public public/router.php

 Levantar servicio PWA Local:
 $pwa = Start-Process -FilePath "php" -ArgumentList "-S 127.0.0.1:8080" -PassThru -NoNewWindow

Preparación ambiente en Linx 25 lts server:

# 1. Preparar directorio y traer el commit
cd /opt/farcosa-wms-pwa
git fetch --all
git pull --ff-only

# 2. Revisar compose y variables antes de levantar
docker compose config
ls -la .env

# 3. Construir y levantar servicios (ajusta el nombre del servicio si difiere)
docker compose up -d --build

# 4. Verificar estado y logs en vivo
docker compose ps
docker compose logs -f --tail=100
 
