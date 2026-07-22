# Instalación en WordPress + WooCommerce

## 1. Instalar el plugin

1. En tu WordPress, ve a **Plugins → Añadir nuevo → Subir plugin**.
2. Sube el archivo `camera-search.zip` (está en esta carpeta).
3. Pulsa **Instalar ahora** y luego **Activar**.

> Si prefieres, también puedes copiar la carpeta `camera-search/` dentro de
> `wp-content/plugins/` por FTP y activarla desde el panel.

## 2. Configurar

Ve a **Ajustes → Camera Search** y elige:

- **Modo**
  - *Automático* — lee códigos de barras/QR en vivo y además permite buscar por foto.
  - *Solo códigos* — lector de códigos de barras / QR.
  - *Solo imagen (IA)* — reconoce el producto por foto.
- **Buscar por SKU** — al escanear un código, va directo al producto cuyo SKU
  coincide. Si no existe, cae en la búsqueda normal de la tienda.
- **Búsqueda por imagen (IA)** — actívala e ingresa tu **clave de API de Anthropic**
  (`console.anthropic.com`). La clave se guarda en tu servidor y nunca llega al
  navegador del cliente.

## 3. Cómo funciona

- Aparece un **botón flotante con ícono de cámara** abajo a la derecha en todo el sitio.
- El cliente lo toca, apunta al producto o a su código de barras:
  - **Código de barras / QR** → busca el producto por SKU y abre su ficha.
  - **Foto (IA)** → detecta el producto y ejecuta la búsqueda de WooCommerce
    (`?s=...&post_type=product`).

## Requisitos importantes

- **HTTPS obligatorio.** La cámara solo funciona en sitios seguros. Casi todo
  WooCommerce ya usa HTTPS; si no, actívalo (Let's Encrypt es gratis).
- **Lectura de códigos**: usa la API nativa `BarcodeDetector` (Chrome/Android).
  En **iPhone/Safari** aún no existe, así que en iOS conviene el modo *imagen (IA)*
  para reconocer productos.
- **Los productos deben tener SKU** para que la búsqueda por código lleve directo
  a la ficha. Si tu SKU no es el código de barras impreso (EAN/UPC), puedes usar
  un plugin de "código de barras" o guardar el EAN como SKU.

## Costo de la búsqueda por imagen

Cada foto analizada hace una llamada a la API de visión de Claude (se paga por uso).
Los códigos de barras/QR y la búsqueda normal **no** tienen ningún costo.
