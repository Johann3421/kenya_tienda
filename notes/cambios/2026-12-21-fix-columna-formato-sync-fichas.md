# Fix Columna Inexistente `formato` y Paginación API en `sync:fichas`

- **Fecha:** 2026-12-21
- **Tipo:** Bugfix / Sync / Base de Datos
- **Estado:** Completado
- **Rama:** `feature/dokploy-postgres-sync`

---

## 1. Contexto / Objetivo
1. Al ejecutar `php artisan sync:fichas --crear --suspender-sin-ficha` en Dokploy (PostgreSQL), el comando falló al actualizar el producto `2704`:
```
SQLSTATE[42703]: Undefined column: 7 ERROR: column "formato" of relation "productos" does not exist
```
2. El API `/fichas/catalog` devolvía exactamente `2000` fichas. Al probar valores mayores (`limit=5000`, `limit=10000`), el servidor respondió **HTTP 422** (`"Input should be less than or equal to 2000"`). El catálogo real reporta `total: 3729`, y pagina mediante el query param `skip` (`page.skip` / `page.limit`).

---

## 2. Causa Raíz
1. El commit `3b37069f` agregó `'formato' => 'formato'` en `SyncFichasCommand::mergeSpecs()` junto a `chipset`, `sonido`, `fuente_poder` y `slot_expansion`. Esas 4 columnas sí existen en `2026_07_17_180000_add_pc_fields_to_productos_table.php` y `Producto::$fillable`; `formato` no existe en ninguna migración ni se lee desde `productos.formato`.
2. `SyncFichasCommand` y `HideMissingFichasCommand` realizaban una sola petición con `limit=2000` sin iterar `skip`, omitiendo 1,729 fichas del catálogo (`3729 - 2000`).

---

## 3. Cambios Realizados
- `app/Console/Commands/SyncFichasCommand.php`:
  - Eliminado `'formato' => 'formato'` de `$fieldMap` en `mergeSpecs()`. `formato` continúa guardándose en `especificaciones` (`campo = 'Formato'`) y `producto_ficha_apis.datos_crudos`.
  - Agregado `fetchCatalogPaginated(array $params, string $label)` usando `limit=2000` y paginación por `skip` hasta cubrir `total` (usado por catálogo principal y tóneres).
- `app/Console/Commands/HideMissingFichasCommand.php`:
  - Actualizado para paginar con `skip` + `limit=2000` y abortar (`return 1`) si falla cualquier página, evitando ocultar erróneamente fichas más allá del registro 2000.
- `notes/INDEX.md`: Indexación de esta nota.

---

## 4. Decisiones de Arquitectura
- **Ponytail Ultra (diff mínimo):** No crear migración ni columna `productos.formato` sin uso en la app; eliminar solo el mapeo erróneo.
- **Respetar contrato real del API:** No subir `limit` por encima de `2000` (el API rechaza con 422); paginar con `skip` hasta `total`.

---

## 5. Verificación y Próximos Pasos
- Validado con `php -l` en `SyncFichasCommand.php` y `HideMissingFichasCommand.php`.
- Commit y push a `origin/feature/dokploy-postgres-sync`.
- Redesplegar en Dokploy y ejecutar `php artisan migrate --force` seguido de `php artisan sync:fichas --crear --suspender-sin-ficha`.
