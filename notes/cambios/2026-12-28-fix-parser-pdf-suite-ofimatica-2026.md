# Fix Deformación de `suite_ofimatica` y Nuevos Tokens PDF (2026)

- **Fecha:** 2026-12-28
- **Tipo:** Bugfix / Sync / Parser PDF / Garantía
- **Estado:** Completado
- **Rama:** `feature/dokploy-postgres-sync`

---

## 1. Contexto / Problema Reportado
En `https://www.kenya.com.pe/consultar/garantia` para la serie `PLC00137501666` (`KENYA PROWORK WS90`, PN `PC9M6V000V8`, PDF `2379033.pdf`), `suite_ofimatica` mostraba:
```
No Unidad de Proceso Neuronal (NPU)No Solución térmica del procesador Sistema de Enfriamiento Líquido Interfaces (I/O) 4 x USB 3.0; 4 x USB 2.0; 1 x RJ-45, 3 x Jacks de Audio Conectores de
```
Además, el PDF nuevo tenía colisiones en `sonido` (`Integrado, HD`), `fuente_poder` (`850 Watts con`), `certificaciones` (`80 Plus Alimentación ... Teclado ... Mouse ...`) y `accesorios` (`... Certificado de`).

---

## 2. Causa Raíz
1. Las fichas PDF nuevas de Perú Compras incorporan filas no registradas en `SyncFichasCommand`: `PROCESADOR (CPU)`, `GRÁFICOS (GPU)`, `SOCKET`, `CONECTIVIDAD LAN`, `CONECTIVIDAD WLAN`, `UNIDAD DE PROCESO NEURONAL (NPU)`, `SOLUCIÓN TÉRMICA DEL PROCESADOR`, `INTERFACES (I/O)`, `CONECTORES DE VIDEO`, `ALIMENTACIÓN`.
2. En `parseTokenizedText()`, los tokens se buscaban sin ancla de inicio de línea, coincidiendo con palabras dentro de valores (`Audio` en `HD Audio`, `Certificación` en `Certificación 80 Plus`, `Garantía` en `Certificado de Garantía`). Además, el límite `(?![A-ZÁÉÍÓÚÑ])` rechazaba `(NPU)No` por no haber espacio tras `)`.
3. En `PROWORK`, la rama `if ($hasAccesorios)` omitía `TECLADO` y `MOUSE`, provocando que `certificaciones` los absorbiera.
4. En `normalizePcSpecs()`, `Video` dentro de `Conectores de Video` activaba el split de gráficos dejando `Conectores de` pegado a `suite_ofimatica`.
5. En `enrichSpecsFromPdfIfNeeded()`, `'NO'` del API era reemplazado por el resultado deformado del PDF.

---

## 3. Cambios Realizados
- `app/Console/Commands/SyncFichasCommand.php`:
  - Agregados los nuevos tokens PDF 2026 en `PDF_SPEC_TOKENS` y `getPdfTokensForModel()`.
  - Agregados `TECLADO` y `MOUSE` a la rama `$hasAccesorios` de `PROWORK`.
  - `parseTokenizedText()` ahora ejecuta Pasada 1 (anclada al inicio de línea) y Pasada 2 (respaldo sin ancla solo si `count($anchoredKeys) < 5`, evitando falsos positivos en valores como `"Alimentacion 220V"` dentro de `Fuente de Poder`), y omite `(?![A-ZÁÉÍÓÚÑ])` cuando el token termina en `)`.
  - `normalizePcSpecs()` recorta `suite_ofimatica` antes de etiquetas de filas posteriores previas al split de `Video/Gráficos`.
- `app/Http/Controllers/ConsultarController.php`: Defensa en profundidad en `procesarProductosGarantia()` para limpiar `suite_ofimatica` en registros ya almacenados antes de re-sincronizar.
- `resources/views/sistema/productos/detalle.blade.php`: Mismo recorte defensivo en `$suiteOfimaticaRaw`.
- `notes/INDEX.md`: Indexación de esta nota.

---

## 4. Verificación
- Probado `parsePdfBinaryToSpecs` + `normalizePcSpecs` contra los PDFs reales `2379033.pdf` (nuevo WS90) y `1990214-20250301-184501.pdf` (antiguo WS70).
- Validado `php -l` en los 3 archivos modificados.
