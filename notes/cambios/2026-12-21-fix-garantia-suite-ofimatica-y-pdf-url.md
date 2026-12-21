# Fix `NO INCLUYE` y Enlace PDF de Ficha Técnica en Consulta de Garantía

- **Fecha:** 2026-12-21
- **Tipo:** Bugfix / Garantía / Backend / Frontend
- **Estado:** Completado
- **Rama:** `feature/dokploy-postgres-sync`

---

## 1. Contexto / Objetivo
Al consultar la garantía `PLC00002601653` (producto `3295` — `KENYA PROWORK WS70`) en `/consultar/garantia`:
1. Mostraba `NO INCLUYE` en la lista de especificaciones.
2. El botón **Ficha Técnica** apuntaba a una URL rota (`/storage/https://prod-pc-cdn.azureedge.net/...`), aunque desde el detalle del producto sí abría el PDF.

---

## 2. Causa Raíz
1. **`NO INCLUYE` (Ofimática):**
   - La tabla `especificaciones` almacena el campo como `Suite Ofimática` (`MICROSOFT OFFICE HOME & BUSINESS 2024`).
   - `ConsultarController` solo tenía `'Ofimatica'` y `'Ofimática'` en `$campoMapping` y usaba `strtolower()` (no multibyte). Por ello `'Suite Ofimática'` se convertía en la clave `'suite_ofimÁtica'`, dejando intacto el valor por defecto `'suite_ofimatica' => 'NO INCLUYE'`.
   - Además, `$valoresDefault` sobrescribía `$productoArray['suite_ofimatica']` incluso si la columna de `productos` ya traía valor.
2. **Enlace PDF roto:**
   - `garantia.blade.php` anteponía `'../storage/'` y `garantiaQR.blade.php` anteponía `'/storage/'` directamente a `ficha_tecnica` sin validar si ya era una URL `http(s)://` (a diferencia de `detalle.blade.php`).

---

## 3. Cambios Realizados
- `app/Http/Controllers/ConsultarController.php`:
  - Extraído helper privado `procesarProductosGarantia()` reutilizado por `garantia_buscar()` y `buscar_serie()` (elimina duplicación).
  - Normalización con `mb_strtolower(..., 'UTF-8')` y mapeo agregado para `suite ofimática` / `suite ofimatica` / `ram` / `unidad optica` / `perifericos`.
  - Valores por defecto solo se aplican si el campo está vacío (`empty(trim(...))`).
  - Cálculo en backend de `ficha_tecnica_url` (Ley de Tesler): devuelve la URL directa si inicia con `http(s)://`, o `asset('storage/...')` para archivos locales.
- `resources/views/consultar/garantia.blade.php` y `resources/views/consultar/garantiaQR.blade.php`:
  - Botón **Ficha Técnica** enlazado a `garantia.get_productos[0].ficha_tecnica_url` con `rel="noopener noreferrer"`.
- `notes/INDEX.md`: Indexación de esta nota.

---

## 4. Verificación
- Inspeccionado JSON real de `https://www.kenya.com.pe/consultar/garantia/PLC00002601653`: confirmó `suite_ofimÁtica: 'MICROSOFT OFFICE HOME & BUSINESS 2024'` y `ficha_tecnica: 'https://prod-pc-cdn.azureedge.net/contproveedor/Documentos/Productos/1990214-20250301-184501.pdf'`.
- Validado `php -l` en los 3 archivos PHP/Blade modificados.
