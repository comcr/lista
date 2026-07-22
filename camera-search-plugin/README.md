# CameraSearch — Búsqueda visual con la cámara del celular

Plugin embebible, **sin dependencias**, que agrega a tu sitio web un botón para
buscar apuntando la cámara del teléfono. Detecta **códigos de barras / QR** de
forma nativa y, opcionalmente, busca **por imagen usando IA** (visión).

## Instalación

Copia la carpeta `src/` a tu sitio e incluye los dos archivos:

```html
<link rel="stylesheet" href="/ruta/camera-search.css" />
<script src="/ruta/camera-search.js"></script>
```

## Uso básico

```html
<script>
  CameraSearch.init({
    // Redirige a tu página de resultados. {query} se reemplaza por lo detectado.
    searchUrl: 'https://tusitio.com/buscar?q={query}'
  });
</script>
```

O maneja el resultado tú mismo:

```html
<script>
  CameraSearch.init({
    onResult: function (query, meta) {
      // meta.source = 'barcode' | 'vision'
      console.log('Buscar:', query, meta);
    }
  });
</script>
```

Si no configuras `searchUrl` ni `onResult`, el plugin emite un evento:

```js
document.addEventListener('camerasearch:result', function (e) {
  console.log(e.detail.query, e.detail.meta);
});
```

## Opciones

| Opción           | Tipo                | Descripción                                                        |
|------------------|---------------------|--------------------------------------------------------------------|
| `searchUrl`      | string              | Plantilla de URL. `{query}` se reemplaza (URL-encoded).            |
| `onResult`       | function            | `(query, meta) => {}`. Tiene prioridad sobre `searchUrl`.         |
| `trigger`        | string \| Element   | Selector o elemento que abre la cámara. Si es `null`, crea un botón flotante. |
| `mode`           | `'auto'`\|`'barcode'`\|`'vision'` | Estrategia de reconocimiento. Por defecto `'auto'`.  |
| `visionEndpoint` | string              | URL de tu backend de visión (para `mode: 'vision'` o `'auto'`).   |
| `facingMode`     | `'environment'`\|`'user'` | Cámara trasera (por defecto) o frontal.                     |
| `labels`         | object              | Textos de la interfaz (personalizables / traducibles).            |

## Modos

- **`barcode`** — Solo lee códigos de barras / QR. Usa la API nativa
  [`BarcodeDetector`](https://developer.mozilla.org/docs/Web/API/BarcodeDetector)
  (disponible en Chrome/Edge/Android). Ideal para catálogos de productos.
- **`vision`** — Toma una foto y la envía a `visionEndpoint`, que debe responder
  `{ "query": "..." }`. Reconoce objetos, no solo códigos.
- **`auto`** (por defecto) — Intenta leer códigos en vivo; además muestra el botón
  "Buscar lo que veo" para análisis por imagen si configuraste `visionEndpoint`.

## Búsqueda por imagen (IA)

El reconocimiento de objetos requiere un backend (la clave de API **nunca** debe
estar en el navegador). En `server/vision-endpoint.example.js` tienes un ejemplo
completo con Node.js + Express que usa la API de visión de Claude y devuelve un
término de búsqueda. Luego:

```js
CameraSearch.init({
  mode: 'auto',
  visionEndpoint: '/api/vision-search',
  searchUrl: '/buscar?q={query}'
});
```

## Requisitos

- **HTTPS obligatorio** (o `localhost`). Los navegadores bloquean la cámara en HTTP.
- `BarcodeDetector` no está en todos los navegadores; si falta, el modo `barcode`
  no lee códigos, pero el modo por imagen sigue funcionando.
- iOS Safari soporta cámara (`getUserMedia`); para códigos de barras conviene el
  modo `vision`, ya que Safari aún no trae `BarcodeDetector`.

## Demo

Abre `example/index.html` desde un servidor con HTTPS en tu celular.

## Licencia

MIT
