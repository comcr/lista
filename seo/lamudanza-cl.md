# Revisión SEO — lamudanza.cl

**Fecha:** 2026-07-16
**Plataforma:** WordPress + WooCommerce (con plugin SEO tipo Yoast/RankMath)
**URL:** https://lamudanza.cl/

## ✅ Bien implementado

| Elemento | Estado |
|---|---|
| `<html lang="es">` + `charset UTF-8` | ✔ |
| Canonical | ✔ `https://lamudanza.cl/` |
| Viewport (responsive) | ✔ |
| Robots meta | ✔ `max-image-preview:large` |
| Jerarquía de encabezados | ✔ 1×H1, 7×H2, 18×H3 (bien anidados) |
| Imágenes con `alt` | ✔ 13/13 con alt, 12 con `loading=lazy` |
| hreflang | ✔ `es-CL` |
| Sitemap index | ✔ 3 sub-sitemaps (page, product, product_cat) |
| JSON-LD | ✔ Organization, WebSite+SearchAction, WebPage, ImageObject, PostalAddress |
| robots.txt | ✔ permite indexación (`search=yes`), bloquea bots de IA/scrapers |

## ⚠️ Problemas a corregir

1. **Metadatos duplicados y en conflicto (prioridad alta).** Hay dos juegos de
   metadatos compitiendo, probablemente por dos plugins SEO activos a la vez:
   - 2 `meta description`: la buena (137 car.) y otra que dice solo **"Mudanza"** (7 car.)
   - `og:title` / `og:description` / `og:type` duplicados
   - `twitter:title` duplicado (uno dice "Mudanza")

   → Desactivar uno de los plugins SEO.

2. **`og:type = article`** en la home → debería ser **`website`** (aparece duplicado como `article` y `website`).

3. **Falta `FAQPage` schema.** La página tiene sección "Preguntas frecuentes" visible pero sin marcado structured data.

4. **Falta `LocalBusiness` / `MovingCompany` schema.** Crítico para negocio de servicio local en Santiago (horarios, área de servicio, teléfono, rating).

5. **Title corto (28 caracteres).** "Mudanza en Santiago de Chile" desaprovecha espacio (~60 permitidos).
   Sugerido: *"Mudanzas en Santiago de Chile | Económicas y Aseguradas – La Mudanza"*.

6. **Rendimiento.** 30 `<script>`, 16 bloques `<style>` inline, 0 `preconnect`/`preload`.
   Añadir `preconnect` a orígenes de fuentes/imágenes ayudaría al LCP.

## Prioridad recomendada

1. 🔴 Resolver los metadatos duplicados (conflicto de plugins).
2. 🟠 Añadir `LocalBusiness`/`MovingCompany` + `FAQPage` schema.
3. 🟡 Corregir `og:type`, optimizar el `<title>`, añadir `preconnect`.
