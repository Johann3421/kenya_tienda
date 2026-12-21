# Optimización de Despliegue Dokploy, Limpieza de Basura y Fix PSR-4

- **Fecha:** 2026-12-21
- **Tipo:** Infraestructura / Docker / Limpieza / Bugfix
- **Estado:** Completado
- **Rama:** `feature/dokploy-postgres-sync`

---

## 1. Contexto / Objetivo
El despliegue analizado en `logs_kenya.txt` tardó ~15 min y generó 4,925 líneas de log (582 KB) sin caché:
- `#9` PHP apt + compilación desde C: 355.2s (1,851 líneas)
- `#10` + `#11` Python + pip (`requests`, `anthropic`, `psycopg2-binary`, `python-dotenv`): 66.9s
- `#12` + `#18` Node.js 20 + Chromium + `scraper/npm install`: 369.7s (1,831 líneas)
- `#8` + `#19` + `#23` + `#27` contexto Docker de 290.44 MB (`storage/app/public` duplicado dentro de la imagen)

---

## 2. Cambios Realizados
### Docker y Build Context
- `Dockerfile`:
  - Eliminado Python + `pip3` (`enriquecer_endpoint.py` no existe en el repo).
  - Eliminado Node.js 20 + Chromium + `scraper/npm install` de la imagen web principal.
  - Reemplazada compilación manual de extensiones PHP y paquetes `-dev` por `mlocati/php-extension-installer:2` (mismas 9 extensiones: `bcmath`, `exif`, `gd`, `intl`, `opcache`, `pcntl`, `pdo_mysql`, `pdo_pgsql`, `zip`).
  - Eliminado `git` (Composer usa `--prefer-dist` con `unzip`).
  - Eliminado `cp -r storage/app/public /var/www/initial_storage_public` (evita duplicar ~159 MB en la imagen; prod ya persiste todo en el volumen `app_storage`).
- `scraper/Dockerfile`: Nuevo Dockerfile aislado para poder correr el scraper de Nanoreview aparte si se vuelve a necesitar.
- `docker/entrypoint.sh`: Eliminado arranque en background de `scraper/npm start` dentro del contenedor Apache.
- `.dockerignore`: Excluidos `storage/app/public`, `scraper`, `scratch`, `.agents`, `notes`, `obsidian_vault`, `docs`, `tests`, `public/candidates`, `public/banner-mundial*.png`, `*.md`, `*.log`, `error.txt`, `logs_kenya.txt`, `update_fonts.py`, `restaurar_bd.sh`, `docker-compose*.yml`, `Dockerfile*`, textos internos; eliminadas excepciones muertas (`!RESPALDO_KENYA_DESPLEGADO_2-01-2026.sql`, `!import_data.sql`).
- `.gitignore`: Agregados `logs_kenya.txt`, `error.txt` y `/scratch`.

### Limpieza del Repositorio (~60 MB eliminados sin afectar código vivo)
- Eliminados con `git rm`:
  - `scratch/` (24.67 MB)
  - `public/candidates/` (16.43 MB)
  - `public/banner-mundial.png`, `public/banner-mundial1.png`, `public/banner-mundial2.png`, `public/banner-mundial3.png` (17.15 MB, duplicados de `storage/app/public/BANNERS/`)
  - `public/kenyacom_kenya (7).sql` (1.87 MB, dump SQL expuesto en `public/`)
  - `public/COMO GENERAR NUMERO DE CASO DE KENYA.txt`
  - `error.txt`
  - `update_fonts.py`
- Conservados intactos: `storage/app/public/` en Git (solo excluido de Docker), `public/GARANTIA_KENYA_SIN_HORARIO.pdf` (usado en vistas de garantía) y `scraper/`.

### Fixes PSR-4 (`composer dump-autoload`)
- `app/Http/Controllers/ManualController.php`: `class manualController` → `class ManualController`.
- `app/Mail/ReclamacionMailable.php`: Agregado `namespace App\Mail;`.

---

## 3. Verificación y Próximos Pasos
- Validado con `php -l` en `ManualController.php` y `ReclamacionMailable.php`.
- Confirmado `mlocati/php-extension-installer:2` disponible en Docker Hub.
- Pendiente: si se desea bajar aún más el tiempo de build en frío (sin caché), publicar una imagen base propia precompilada en GHCR.
- Nota operativa: al quedar `storage/app/public` fuera de `.dockerignore`, los archivos estáticos nuevos deben subirse desde el Panel Admin (al volumen persistente `app_storage`) o colocarse en `public/`.
