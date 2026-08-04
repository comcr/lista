<?php
/*
Plugin Name: CR – Buscador Rápido (v3.36.15)
Description: Buscador rápido con 10 resultados. Añade simples/variables por AJAX (endpoint propio), devuelve fragments oficiales y refresca el mini-carrito/sidecart. Caja 1200px con margen superior en desktop (60px) y 3px en móvil, imágenes grandes, botones centrados, "Mostrar todo" centrado, productos simples en una sola línea, filas alternadas azul más oscuro desde el primer producto, precios de variaciones visibles (primera variación por defecto y se actualizan dinámicamente), inputs sin flechitas, y botón “Ver carrito” aparece solo después de añadir y abre el sidecart flotante. Muestra TODOS los precios escalonados (Mayor, Caja, Cajón, …) si existe WooCommerce Tiered Price Table. v3.10.21: parser de tiers tolerante a múltiples formatos de claves (quantity/qty/min_qty/quantity_min/from/…, price/amount/value/…) y fallback al padre cuando la variación no tiene tiers propios.
Version: 3.36.15
Author: Cr
Changelog: v3.14.0: al pulsar Enter los resultados se muestran en un popup/modal sobre la misma página en lugar de redirigir. v3.15.0: el popup ahora es una rejilla de tarjetas tipo catálogo (imagen con badge "Cód:", pastillas Mayor/Caja/Cajón clicables que fijan la cantidad, stepper y botón Añadir / Seleccionar opción). Se envían SKU y tramos estructurados en la respuesta AJAX. v3.16.0: botón "Cargar más resultados" en el popup (paginación de 12 en 12, hasta 48 resultados) y el botón "Ver carrito" cierra el popup y abre el carrito flotante (sidecart). v3.36.0: corrige cantidades por grupo; un producto con step 10 comienza en 10 y avanza 10, 20, 30, con normalización también al añadir al carrito. v3.36.1: el selector de variaciones muestra únicamente el nombre de la variación, sin incluir el precio dentro de cada opción. v3.36.2: al pulsar Enter se abre la página normal de resultados de productos y ya no el popup. v3.36.3: elimina del selector las variaciones sin nombre o con atributos vacíos, mostrando solamente opciones escritas. v3.36.4: Enter abre una página propia de resultados del plugin, conserva el término buscado y muestra únicamente los productos encontrados con las mismas tarjetas de compra, evitando que el tema cargue todos los productos de la tienda. v3.36.5: oculta completamente la barra de búsqueda dentro de la página propia de resultados. v3.36.6: elimina el segundo botón duplicado “Ver carrito” en las tarjetas y centra el enlace superior que añade WooCommerce. v3.36.7: centra vertical y horizontalmente el texto del botón Añadir al carrito. v3.36.8: corrige que al añadir un producto el desplegable de resultados se movía a la izquierda y quedaba desarmado: la caja se reancla al redimensionar/desplazar y tras refrescar fragments, y el posicionamiento usa clientWidth para no provocar scroll horizontal. v3.36.9: intento previo que ocultaba el enlace "Ver carrito" del desplegable. v3.36.10: en lugar de ocultarlo, el enlace "Ver carrito" del desplegable se mantiene visible pero se fuerza al flujo normal (position:static, sin float) y se coloca centrado debajo del botón Añadir, para que no tape la foto ni los precios. v3.36.11: se oculta el enlace "Ver carrito" que inyecta WooCommerce/el tema (caía descolocado y descuadraba la fila) y se usa uno propio colocado justo al lado del botón Añadir, sin tapar imagen ni precios. v3.36.12: rendimiento — los productos variables ya no cargan get_available_variations() en la búsqueda (era lo más lento); igual que en la tienda se muestran con "Seleccionar opciones" que lleva a la ficha, sin abrir las variaciones dentro de los resultados. v3.36.13: corrige que al añadir un producto desaparecía su foto (algunos side-carts animan "volar al carrito" tomando la imagen real y la dejan fuera de la tarjeta); ahora se guarda y se restaura la imagen tras añadir, tanto en las tarjetas de la página de resultados como en la miniatura del desplegable. v3.36.14: los productos variables se muestran igual que en el catálogo de la tienda — imagen, nombre, precio en rango y botón "Seleccionar opciones" hacia la ficha, sin las pastillas de tramos (que solo se muestran en productos simples). v3.36.15: "Seleccionar opción" ya NO lleva a la ficha; abre las opciones (colores/variaciones + cantidad + Añadir) dentro del propio resultado, igual que en la tienda. Las variaciones se cargan bajo demanda al pulsar (nuevo endpoint AJAX crfs_variations), por lo que el listado sigue cargando rápido. El botón Añadir queda deshabilitado hasta elegir una opción. Los variables vuelven a mostrar sus tramos.
*/

if ( ! defined('ABSPATH') ) exit;

final class CR_Fast_Search_Final {
    private static $inst = null;
    private static $booted = false;

    public static function instance(){ if (!self::$inst) self::$inst = new self(); return self::$inst; }

    private function __construct(){
        add_shortcode('cr_fast_search', [$this,'shortcode']);
        add_action('wp_ajax_cr_fast_search',        [$this,'ajax_search']);
        add_action('wp_ajax_nopriv_cr_fast_search', [$this,'ajax_search']);
        add_action('wp_ajax_crfs_add_to_cart',        [$this,'ajax_add_to_cart']);
        add_action('wp_ajax_nopriv_crfs_add_to_cart', [$this,'ajax_add_to_cart']);
        add_action('wp_ajax_crfs_variations',        [$this,'ajax_variations']);
        add_action('wp_ajax_nopriv_crfs_variations', [$this,'ajax_variations']);
        add_action('wp_enqueue_scripts', [$this,'enqueue']);
        add_action('wp_footer',          [$this,'footer_js'], 100);
        add_action('pre_get_posts',     [$this,'maybe_correct_main_search']);
        add_action('template_redirect', [$this,'maybe_render_results_page'], 1);

        // Invalidación del índice de títulos cuando cambia el catálogo
        add_action('save_post_product',          [$this,'crfs_invalidate_titles_index']);
        add_action('woocommerce_update_product', [$this,'crfs_invalidate_titles_index']);
        add_action('woocommerce_delete_product', [$this,'crfs_invalidate_titles_index']);
        add_action('woocommerce_trash_product',  [$this,'crfs_invalidate_titles_index']);

        // Silenciar avisos post-add-to-cart
        add_filter('wc_add_to_cart_message_html', '__return_empty_string');
        add_filter('woocommerce_add_error', function($err){
            if ( stripos($err,'elige')!==false || stripos($err,'visitando')!==false ) return '';
            return $err;
        });
    }

    public function enqueue(){
        if ( class_exists('WooCommerce') ) {
            wp_enqueue_script('jquery');
            wp_enqueue_script('wc-cart-fragments');
        }
    }

    public function shortcode( $atts = array() ){
        $atts = shortcode_atts( array(
            'mode'  => 'default',
            'query' => '',
        ), is_array($atts) ? $atts : array(), 'cr_fast_search' );

        $page_mode     = ( $atts['mode'] === 'page' );
        $initial_query = sanitize_text_field( (string) $atts['query'] );
        $id = 'crfs-' . wp_generate_uuid4();
        ob_start(); ?>
<div id="<?php echo esc_attr($id); ?>" class="crfs<?php echo $page_mode ? ' crfs--page' : ''; ?>" data-initial-query="<?php echo esc_attr($initial_query); ?>">
  <div class="crfs__input-wrap">
    <input type="text" class="crfs__input" placeholder="Buscar..." autocomplete="off" value="<?php echo esc_attr($initial_query); ?>" />
    <div class="crfs__spinner" style="display:none"></div>
  </div>
  <ul class="crfs__results" data-crfs-id="<?php echo $id; ?>" style="display:none"></ul>
  <div class="crfs__modal" data-crfs-id="<?php echo $id; ?>" style="display:<?php echo $page_mode ? 'block' : 'none'; ?>">
    <div class="crfs__modal-backdrop"></div>
    <div class="crfs__modal-box">
      <button type="button" class="crfs__modal-close" aria-label="Cerrar">&times;</button>
      <div class="crfs__cgrid"></div>
    </div>
  </div>
</div>
<?php
$S  = '#' . $id;
$L  = '.crfs__results[data-crfs-id="' . $id . '"]';
$M  = '.crfs__modal[data-crfs-id="' . $id . '"]';
?>
<style>
<?php echo $S ?>.crfs{position:relative;font:inherit}
<?php echo $S ?> .crfs__input-wrap{position:relative}
<?php echo $S ?> .crfs__input{width:100%;height:42px;padding:10px 38px 10px 12px;border:1px solid #d8dee6;border-radius:12px;outline:0;background:#fff}
<?php echo $S ?> .crfs__input:focus{border-color:#05346A;box-shadow:0 0 0 3px rgba(5,52,106,.12)}
<?php echo $S ?> .crfs__spinner{position:absolute;right:10px;top:50%;width:18px;height:18px;margin-top:-9px;border-radius:50%;border:2px solid #d8dee6;border-top-color:#05346A;animation:crfs-spin 1s linear infinite}
@keyframes crfs-spin{to{transform:rotate(360deg)}}
/* ===== Caja de resultados (dropdown) ===== */
<?php echo $L ?>{
  position:fixed;box-sizing:border-box;
  min-width:320px;width:1200px;max-width:1200px;
  background:#fff;border:1px solid #e6ecf5;border-radius:14px;
  padding:6px;box-shadow:0 8px 24px rgba(5,52,106,.12);
  max-height:70vh;overflow-x:hidden;overflow-y:auto;z-index:2147483640
}
<?php echo $L ?>,<?php echo $L ?> *{box-sizing:border-box}
<?php echo $L ?> .crfs__item{display:flex;align-items:center;gap:10px;padding:8px 10px;border-radius:10px}
/* "Ver carrito": el enlace que inyecta WooCommerce/el tema cae en una posición
   impredecible dentro de la fila y la descuadraba (título cortado, todo corrido).
   Lo ocultamos y usamos uno propio (.crfs__view-cart-link) colocado justo al
   lado del botón Añadir, dentro de la columna de acciones. */
<?php echo $L ?> .added_to_cart.wc-forward,
<?php echo $L ?> .crfs__item .added_to_cart{display:none !important}
<?php echo $L ?> .crfs__view-cart-link{
  display:inline-flex;align-items:center;justify-content:center;
  height:38px;padding:0 12px;border-radius:10px;
  border:1px solid #05346A;background:#fff;color:#05346A;
  font-weight:700;font-size:13px;line-height:1;white-space:nowrap;
  text-decoration:none;cursor:pointer
}
<?php echo $L ?> .crfs__view-cart-link:hover{background:#eaf0fb}
<?php echo $L ?> .crfs__item:nth-child(odd){background:#e0ecf9;}
<?php echo $L ?> .crfs__thumb{width:120px;height:120px;border-radius:8px;overflow:hidden;flex:none;background:#f6f7f9}
<?php echo $L ?> .crfs__thumb img{width:100%;height:100%;object-fit:cover;display:block}
<?php echo $L ?> .crfs__main{
  flex:1 1 auto;min-width:0;display:flex;flex-direction:column;
  align-items:center;justify-content:center;text-align:center;
}
<?php echo $L ?> .crfs__title{font-weight:700;color:#05346A;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;text-decoration:none;font-size:20px;margin-bottom:6px}
<?php echo $L ?> .crfs__price{font-weight:700;color:#05346A;margin-top:4px;font-size:19px}
<?php echo $L ?> .crfs__tiers{margin-top:6px;font-size:14px;line-height:1.35}
<?php echo $L ?> .crfs__tier-line{display:grid;grid-template-columns:80px 1fr auto;gap:10px;align-items:center}
<?php echo $L ?> .crfs__tier-name{font-weight:700;color:#05346A}
<?php echo $L ?> .crfs__tier-qty{color:#222}
<?php echo $L ?> .crfs__tier-price{font-weight:700;color:#05346A}
<?php echo $L ?> .crfs__actions{flex:none;display:flex;align-items:center;gap:6px;justify-content:center}
<?php echo $L ?> .crfs__btn{height:38px;padding:0 14px;border-radius:10px;border:1px solid #05346A;background:#05346A;color:#fff;font-weight:700;font-size:14px;line-height:1.2;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;justify-content:center;text-align:center}
<?php echo $L ?> .crfs__btn.view-cart{background:#05346A;color:#fff;border:1px solid #05346A;display:none;}
<?php echo $L ?> .crfs__btn.view-cart:hover{background:#333;border-color:#333;}
<?php echo $L ?> .crfs__qty{display:flex;align-items:center;gap:2px;justify-content:center}
<?php echo $L ?> .crfs__qty-input{width:55px;height:38px;font-size:15px;text-align:center;border:1px solid #d8dee6;border-radius:6px}
<?php echo $L ?> .crfs__qty-input::-webkit-inner-spin-button,
<?php echo $L ?> .crfs__qty-input::-webkit-outer-spin-button{-webkit-appearance:none;margin:0}
<?php echo $L ?> .crfs__qty-input[type=number]{-moz-appearance:textfield}
<?php echo $L ?> .crfs__qty-btn{display:flex;align-items:center;justify-content:center;width:42px;height:42px;border:1px solid #05346A;border-radius:8px;background:#05346A;color:#fff;font-weight:700;font-size:20px;cursor:pointer}
<?php echo $L ?> .crfs__select{padding:4px;border:1px solid #d8dee6;border-radius:6px;height:36px;font-size:15px;font-weight:700;color:#05346A}
<?php echo $L ?> .crfs__item.show-all{display:flex;justify-content:center}
<?php echo $L ?> .crfs__btn.show-all{height:50px;padding:0 28px;font-size:16px;line-height:50px;border-radius:14px}
@media(max-width:768px){
  <?php echo $L ?>{width:90vw;max-width:90vw;}
  <?php echo $L ?> .crfs__thumb{width:80px;height:80px}
  <?php echo $L ?> .crfs__item{flex-direction:column;align-items:center;text-align:center}
  <?php echo $L ?> .crfs__actions{flex-direction:column;gap:10px;width:100%}
  <?php echo $L ?> .crfs__var-box{flex-direction:column !important;align-items:center !important;width:100%}
  <?php echo $L ?> .crfs__var-box .crfs__qty,
  <?php echo $L ?> .crfs__var-box .crfs__btn{width:100%;margin-top:8px}
  <?php echo $L ?> .crfs__var-box .crfs__select{
    width:250px;height:40px;border:1px solid #05346A;border-radius:10px;
    font-size:14px;font-weight:700;color:#05346A;text-align:center;padding:0;display:block;
  }
  <?php echo $L ?> .crfs__title{
    white-space:normal;overflow:hidden;text-overflow:ellipsis;
    display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;
    text-align:center;word-break:break-word;
  }
}
/* ===== Popup / modal de resultados (Enter) ===== */
<?php echo $M ?>{position:fixed;inset:0;z-index:2147483640}
<?php echo $M ?> .crfs__modal-backdrop{position:absolute;inset:0;background:rgba(5,52,106,.45)}
<?php echo $M ?> .crfs__modal-box{
  position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);
  width:95vw;max-width:1900px;max-height:97vh;
  background:#fff;border-radius:14px;box-shadow:0 12px 40px rgba(5,52,106,.35);
  display:flex;flex-direction:column;overflow:hidden
}
<?php echo $M ?> .crfs__modal-close{
  position:absolute;top:10px;right:16px;z-index:3;
  width:60px;height:60px;border:0;border-radius:50%;background:#fff;
  box-shadow:0 2px 10px rgba(5,52,106,.18);
  font-size:46px;line-height:1;color:#05346A;cursor:pointer;
  display:flex;align-items:center;justify-content:center
}
<?php echo $M ?> .crfs__modal-close:hover{color:#0a4a93}
/* Rejilla de tarjetas dentro del popup */
<?php echo $M ?> .crfs__cgrid{
  flex:1 1 auto;min-height:0;overflow:auto;
  display:grid;grid-template-columns:repeat(5,1fr);gap:14px;padding:80px 16px 18px
}
<?php echo $M ?> .crfs__cempty{grid-column:1/-1;text-align:center;color:#6b7280;padding:40px 10px;font-size:16px;font-weight:700}
<?php echo $M ?> .crfs__card{display:flex;flex-direction:column;background:#fff;border:1px solid #e9edf3;border-radius:12px;overflow:hidden;transition:.18s}
<?php echo $M ?> .crfs__card:hover{box-shadow:0 14px 30px rgba(14,53,120,.13);transform:translateY(-3px);border-color:#d4def0}
<?php echo $M ?> .crfs__cimg{position:relative;display:block;height:280px;background:#fff;text-decoration:none}
<?php echo $M ?> .crfs__cimg img{position:absolute;inset:0;width:100%;height:100%;object-fit:contain;padding:6px}
<?php echo $M ?> .crfs__ccode{position:absolute;left:10px;bottom:10px;background:#fff;border:1px solid #e3e8f0;color:#5a6678;font-size:10.5px;font-weight:600;padding:3px 8px;border-radius:6px}
<?php echo $M ?> .crfs__cbody{padding:14px 14px 16px;display:flex;flex-direction:column;flex:1}
<?php echo $M ?> .crfs__cnm{color:#1f2a37;font-weight:700;font-size:14px;line-height:1.3;min-height:37px;text-decoration:none}
<?php echo $M ?> .crfs__ctiers{display:flex;flex-direction:column;gap:7px;margin:10px 0 14px}
<?php echo $M ?> .crfs__ctier{cursor:pointer;display:flex;align-items:center;justify-content:space-between;gap:10px;text-align:left;font-size:13px;padding:9px 12px;border-radius:8px;border:1.5px solid #e3e8f0;background:#fff;color:#5a6678;width:100%;font-family:inherit}
<?php echo $M ?> .crfs__ctier b{font-weight:700}
<?php echo $M ?> .crfs__ctp{font-weight:700;font-size:16px;color:#0e3578}
<?php echo $M ?> .crfs__cvarprice{margin:10px 0 14px;text-align:center;font-weight:800;font-size:18px;color:#0e3578}
<?php echo $M ?> .crfs__cvarprice del{color:#9aa4b2;font-weight:600;font-size:15px;margin-right:6px}
<?php echo $M ?> .crfs__cvarprice ins{text-decoration:none}
<?php echo $M ?> .crfs__ctier.on{border-color:#0e3578;background:#eaf0fb;color:#0e3578}
<?php echo $M ?> .crfs__cbuy{margin-top:auto;display:flex;flex-direction:column;gap:8px}
<?php echo $M ?> .crfs__cstep{align-self:center;display:inline-flex;align-items:center;border:1px solid #e3e8f0;border-radius:8px;overflow:hidden}
<?php echo $M ?> .crfs__cstep button{width:34px;height:38px;border:0;background:#f4f6f9;cursor:pointer;font-size:18px;color:#0e3578;display:grid;place-items:center}
<?php echo $M ?> .crfs__cqty{width:84px;text-align:center;font-size:14px;font-weight:700;border:0;border-left:1px solid #e3e8f0;border-right:1px solid #e3e8f0;height:38px;font-family:inherit;-moz-appearance:textfield;outline:none}
<?php echo $M ?> .crfs__cqty::-webkit-outer-spin-button,<?php echo $M ?> .crfs__cqty::-webkit-inner-spin-button{-webkit-appearance:none;margin:0}
<?php echo $M ?> .crfs__cadd{width:100%;height:38px;border:0;background:#0e3578;color:#fff;font-weight:700;font-size:12.5px;border-radius:8px;cursor:pointer;text-align:center;line-height:1.2;text-decoration:none;display:flex;align-items:center;justify-content:center;padding:0}
<?php echo $M ?> .crfs__cadd:hover{background:#0a285c}
<?php echo $M ?> .crfs__cadd[disabled]{opacity:.5;cursor:not-allowed}
<?php echo $M ?> .crfs__swhint{text-align:center;color:#0e3578;font-weight:600;font-size:12.5px;margin:2px 0 4px}
<?php echo $M ?> .crfs__copts,
<?php echo $M ?> .crfs__crvcopts{width:100%;height:38px;border:0;background:#0e3578;color:#fff;font-weight:700;font-size:12.5px;border-radius:8px;cursor:pointer}
<?php echo $M ?> .crfs__copts:hover,
<?php echo $M ?> .crfs__crvcopts:hover{background:#0a285c}
<?php echo $M ?> .crfs__crvcopts[disabled]{opacity:.6;cursor:wait}
<?php echo $M ?> .crfs__cvarbox{flex-direction:column;gap:8px}
<?php echo $M ?> .crfs__cvar{width:100%;height:38px;border:1px solid #e3e8f0;border-radius:8px;padding:0 8px;font-weight:700;color:#0e3578;font-family:inherit}
<?php echo $M ?> .crfs__cview{width:100%;height:38px;border:1px solid #0e3578;background:#fff;color:#0e3578;font-weight:700;font-size:12.5px;border-radius:8px;cursor:pointer}
<?php echo $M ?> .crfs__cbuy .added_to_cart.wc-forward{display:block;width:100%;text-align:center;margin:2px 0 0;color:#0e3578;font-weight:600;font-size:13px;text-decoration:none}
<?php echo $M ?> .crfs__swwrap{display:flex;flex-wrap:wrap;justify-content:center;gap:6px;margin-bottom:4px}
<?php echo $M ?> .crfs__sw{width:28px;height:28px;border-radius:50%;cursor:pointer;border:2px solid #ccc;box-shadow:0 0 0 2px transparent;background-clip:content-box}
<?php echo $M ?> .crfs__sw.selected{border-color:#0e3578;box-shadow:0 0 0 2px #0e3578}
<?php echo $M ?> .crfs__sw--text{width:auto;height:auto;min-width:38px;padding:4px 8px;border-radius:6px;background:#f0f0f0;border:1px solid #ccc;font-size:12px;line-height:1.2;color:#333;display:inline-flex;align-items:center;justify-content:center}
<?php echo $M ?> .crfs__sw--text.selected{border-color:#0e3578;background:#e6f0ff;font-weight:700;color:#0e3578}
@media(max-width:1024px){<?php echo $M ?> .crfs__cgrid{grid-template-columns:repeat(4,1fr)}}
@media(max-width:768px){
  <?php echo $M ?> .crfs__modal-box{width:96vw;max-width:96vw;max-height:90vh}
  <?php echo $M ?> .crfs__cgrid{grid-template-columns:repeat(2,1fr);gap:12px;padding:74px 12px 12px}
}
@media(max-width:480px){<?php echo $M ?> .crfs__cgrid{grid-template-columns:1fr}}

/* crfs-fix-movil (2026-07-12): en móvil las filas del grid se repartían la altura
   del modal y recortaban las tarjetas; se apilan con altura natural. */
@media(max-width:768px){
  .crfs__cgrid{ display:block !important; }
  .crfs__card{ height:auto !important; margin-bottom:12px; }
  .crfs__cimg{ height:110px !important; flex:0 0 auto !important; }
  .crfs__cimg img{ height:100% !important; width:auto !important; max-width:100% !important; margin:0 auto; display:block; object-fit:contain; }
}

/* ===== Página propia de resultados: no es popup ===== */
.crfs--page{position:static !important;width:100%}
.crfs--page .crfs__input-wrap{display:none !important}
.crfs--page .crfs__input{height:48px;font-size:16px}
.crfs--page .crfs__results{display:none !important}
.crfs--page .crfs__modal{position:static !important;inset:auto !important;display:block !important;z-index:auto !important}
.crfs--page .crfs__modal-backdrop,
.crfs--page .crfs__modal-close{display:none !important}
.crfs--page .crfs__modal-box{
  position:static !important;left:auto !important;top:auto !important;transform:none !important;
  width:100% !important;max-width:none !important;max-height:none !important;min-height:240px;
  background:transparent !important;border-radius:0 !important;box-shadow:none !important;overflow:visible !important
}
.crfs--page .crfs__cgrid{
  overflow:visible !important;max-height:none !important;height:auto !important;
  grid-template-columns:repeat(5,minmax(0,1fr)) !important;gap:14px !important;padding:0 !important
}
.crfs--page .crfs__card{min-width:0}
@media(max-width:1280px){.crfs--page .crfs__cgrid{grid-template-columns:repeat(4,minmax(0,1fr)) !important}}
@media(max-width:980px){.crfs--page .crfs__cgrid{grid-template-columns:repeat(3,minmax(0,1fr)) !important}}
@media(max-width:768px){
  .crfs--page .crfs__cgrid{display:grid !important;grid-template-columns:repeat(2,minmax(0,1fr)) !important}
  .crfs--page .crfs__cimg{height:180px !important}
}
@media(max-width:480px){.crfs--page .crfs__cgrid{grid-template-columns:1fr !important}}
</style>
<?php
        self::$booted = true;
        return ob_get_clean();
    }

    public function maybe_render_results_page(){
        if ( empty($_GET['crfs_results']) ) return;

        $q = isset($_GET['crfs_q']) ? sanitize_text_field( wp_unslash($_GET['crfs_q']) ) : '';
        if ( $q === '' ) {
            wp_safe_redirect( home_url('/') );
            exit;
        }

        status_header(200);
        nocache_headers();

        get_header();
        ?>
        <main id="primary" class="site-main crfs-results-page" style="max-width:1500px;width:calc(100% - 32px);margin:34px auto 60px;">
          <div style="margin-bottom:22px;">
            <div style="font-size:13px;color:#7a8494;margin-bottom:8px;">Inicio / Resultados de búsqueda</div>
            <h1 style="margin:0 0 8px;color:#05346A;font-size:clamp(28px,3vw,44px);line-height:1.1;">Resultados para “<?php echo esc_html($q); ?>”</h1>
            <p style="margin:0 0 18px;color:#667085;">Mostrando solamente los productos que coinciden con tu búsqueda.</p>
            <button type="button" onclick="history.back()" style="border:0;border-radius:9px;background:#05346A;color:#fff;font-weight:700;padding:10px 18px;cursor:pointer;">← Volver</button>
          </div>
          <?php echo $this->shortcode( array('mode'=>'page','query'=>$q) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        </main>
        <?php
        get_footer();
        exit;
    }

    /* ===================== Helper min/max/step ===================== */
    private function crfs_quantity_args_for_product( $product ) {
        $args = array(
            'min_value' => 1,
            'max_value' => $product->backorders_allowed() ? '' : $product->get_stock_quantity(),
            'step'      => 1,
        );
        $args = apply_filters( 'woocommerce_quantity_input_args', $args, $product );

        $args['min_value'] = isset($args['min_value']) ? (float) $args['min_value'] : 1;
        $args['step']      = isset($args['step']) ? (float) $args['step'] : 1;
        if ($args['min_value'] < 1) $args['min_value'] = 1;
        if ($args['step'] < 1) $args['step'] = 1;

        /*
         * Venta por grupos: algunos plugins devuelven min=1 y step=10.
         * Eso hacía que el selector avanzara 1, 11, 21... En ese caso el
         * mínimo real debe comenzar en el primer múltiplo válido: 10, 20, 30...
         */
        if ( $args['step'] > 1 ) {
            $args['min_value'] = max(
                $args['step'],
                ceil( $args['min_value'] / $args['step'] ) * $args['step']
            );

            // El máximo también debe quedar en un múltiplo completo del grupo.
            if ( isset($args['max_value']) && $args['max_value'] !== '' && is_numeric($args['max_value']) ) {
                $max_value   = (float) $args['max_value'];
                $aligned_max = floor( $max_value / $args['step'] ) * $args['step'];
                if ( $aligned_max >= $args['min_value'] ) {
                    $args['max_value'] = $aligned_max;
                }
            }
        }

        return $args;
    }

    /* ========== Tiers (Mayor/Caja/Cajón) desde WooCommerce Tiered Price Table ========== */
    private function crfs_looks_like_tier_row( $arr ){
        if ( ! is_array($arr) ) return false;
        $row_keys = ['quantity','qty','min_qty','quantity_min','min_quantity','from','price','amount','value'];
        foreach ( $row_keys as $k ) {
            if ( array_key_exists($k, $arr) ) return true;
        }
        return false;
    }

    private function crfs_get_tiers_array( $product ){
        // Fallback para productos variables: si el producto (padre o variación) no tiene
        // reglas propias, tomar las de la primera variación que sí las tenga.
        if ( $product && method_exists($product,'get_id') ) {
            $own_rules = get_post_meta( $product->get_id(), '_fixed_price_rules', true );
            if ( ( ! is_array($own_rules) || empty($own_rules) ) ) {
                $parent_for_children = $product;
                if ( $product->is_type('variation') ) {
                    $par = wc_get_product( $product->get_parent_id() );
                    if ( $par ) $parent_for_children = $par;
                }
                if ( $parent_for_children && $parent_for_children->is_type('variable') ) {
                    foreach ( $parent_for_children->get_children() as $cid ) {
                        $cr = get_post_meta( $cid, '_fixed_price_rules', true );
                        if ( is_array($cr) && ! empty($cr) ) { $product = wc_get_product($cid); break; }
                    }
                }
            }
        }
        $tiers = apply_filters('crfs_get_tiers_array', null, $product);
        if ($tiers === null) {
            // U2Code "Tiered Pricing Table for WooCommerce" (slug oficial: tier-pricing-table).
            // Guarda meta asociativa [qty_int => precio_o_porcentaje]; el tipo se decide
            // por _tiered_price_rules_type ('fixed' por defecto, 'percentage' en premium).
            $u2_type = get_post_meta( $product->get_id(), '_tiered_price_rules_type', true );
            if ( ! in_array( $u2_type, array('fixed','percentage'), true ) ) $u2_type = 'fixed';
            $u2_meta  = ( 'percentage' === $u2_type ) ? '_percentage_price_rules' : '_fixed_price_rules';
            $u2_rules = get_post_meta( $product->get_id(), $u2_meta, true );
            if ( is_array($u2_rules) && ! empty($u2_rules) ) {
                $base = ( 'percentage' === $u2_type ) ? floatval( $product->get_regular_price() ) : 0;
                $out = array();
                foreach ( $u2_rules as $qty => $val ) {
                    $qty = intval($qty);
                    $val = floatval($val);
                    if ( $qty <= 1 || $val <= 0 ) continue;
                    if ( 'percentage' === $u2_type ) {
                        if ( $base <= 0 ) continue;
                        $final = $base * ( 1 - ( $val / 100 ) );
                    } else {
                        $final = $val;
                    }
                    $out[] = array('quantity' => $qty, 'price' => $final, 'label' => '');
                }
                usort($out, function($a,$b){ return $a['quantity'] <=> $b['quantity']; });
                if ( ! empty($out) ) return $out;
            }

            $tiers = get_post_meta( $product->get_id(), '_tiered_price_table', true );
            // Fallbacks: algunos plugins guardan en otras meta keys
            if ( empty($tiers) ) {
                foreach ( ['_tiered_pricing_table','_tiered_pricing_rules','_tier_pricing','_wc_tiered_pricing','_wc_price_tiers'] as $alt_key ) {
                    $maybe = get_post_meta( $product->get_id(), $alt_key, true );
                    if ( ! empty($maybe) ) { $tiers = $maybe; break; }
                }
            }
        }
        // Si el meta viene como string JSON, lo decodificamos
        if ( is_string($tiers) && $tiers !== '' ) {
            $decoded = json_decode( $tiers, true );
            if ( is_array($decoded) ) $tiers = $decoded;
        }
        // Si viene como string serializado de PHP
        if ( is_string($tiers) && $tiers !== '' ) {
            $unser = @unserialize( $tiers );
            if ( is_array($unser) ) $tiers = $unser;
        }
        if ( !is_array($tiers) || empty($tiers) ) return [];

        // Si el array está envuelto (por ejemplo ['rules'=>[...]] o ['tiers'=>[...]])
        if ( ! isset($tiers[0]) && ! $this->crfs_looks_like_tier_row($tiers) ) {
            foreach ( ['rules','tiers','rows','data','items'] as $wrap_key ) {
                if ( isset($tiers[$wrap_key]) && is_array($tiers[$wrap_key]) ) {
                    $tiers = $tiers[$wrap_key];
                    break;
                }
            }
        }

        // Listas de claves posibles para cantidad, precio y etiqueta.
        // Cubrimos los formatos de "WooCommerce Tiered Price Table" y variantes habituales.
        $qty_keys   = ['quantity','qty','min_qty','quantity_min','min_quantity','from','from_qty','min','start_qty','tieredprice_qty','tier_qty','wholesale_qty','quantity_from'];
        $price_keys = ['price','amount','value','fixed_price','tieredprice_price','tier_price','wholesale_price','sale_price'];
        $label_keys = ['label','name','title','tier_label','rule_label'];

        $out = [];
        foreach ($tiers as $t){
            if ( ! is_array($t) ) continue;

            // Cantidad: probamos cada nombre posible y nos quedamos con el primero válido (>0)
            $qty = 0;
            foreach ( $qty_keys as $k ) {
                if ( array_key_exists($k, $t) && $t[$k] !== '' && $t[$k] !== null ) {
                    $candidate = (int) $t[$k];
                    if ( $candidate > 0 ) { $qty = $candidate; break; }
                }
            }

            // Precio: probamos cada nombre posible y nos quedamos con el primero no vacío
            $price_raw = '';
            foreach ( $price_keys as $k ) {
                if ( array_key_exists($k, $t) && $t[$k] !== '' && $t[$k] !== null ) {
                    $price_raw = $t[$k];
                    break;
                }
            }

            // Etiqueta opcional
            $label = '';
            foreach ( $label_keys as $k ) {
                if ( array_key_exists($k, $t) && trim((string)$t[$k]) !== '' ) {
                    $label = trim( (string) $t[$k] );
                    break;
                }
            }

            if ( $qty <= 0 || $price_raw === '' ) continue;
            $out[] = ['quantity'=>$qty,'price'=>$price_raw,'label'=>$label];
        }
        usort($out, function($a,$b){ return $a['quantity'] <=> $b['quantity']; });
        return $out;
    }
    private function crfs_label_for_index($i,$tier){
        if ( !empty($tier['label']) ) return $tier['label'];
        $map = ['Mayor','Caja','Cajón','Pallet'];
        return $map[$i] ?? sprintf(__('Escalón %d','cr'), $i+1);
    }
    /**
     * Devuelve true si el usuario actual debe ver TODOS los escalones de precio.
     * Por defecto: usuarios con rol mayorista, admin o shop_manager.
     * Personalizable con el filtro 'crfs_wholesale_roles' (lista de slugs de roles).
     */
    private function crfs_user_sees_all_tiers(){
        if ( ! is_user_logged_in() ) return false;
        $user = wp_get_current_user();
        if ( ! $user || empty($user->roles) ) return false;

        $allowed_roles = apply_filters( 'crfs_wholesale_roles', array(
            'mayorista',
            'cliente_mayorista',
            'wholesale_customer',
            'b2b_customer',
            'wholesale',
            'administrator',
            'shop_manager',
        ) );

        foreach ( (array) $user->roles as $role ) {
            if ( in_array( $role, (array) $allowed_roles, true ) ) return true;
        }
        return false;
    }

    private function crfs_build_tiers_lines( $product ){
        $tiers = $this->crfs_get_tiers_array( $product );
        if (empty($tiers)) return '';

        // Visibilidad por rol: si el usuario NO es mayorista, solo ve el primer escalón.
        if ( ! $this->crfs_user_sees_all_tiers() ) {
            $tiers = array_slice( $tiers, 0, 1 );
        }

        $lines = '';
        $i = 0;
        foreach($tiers as $t){
            $label = $this->crfs_label_for_index($i,$t);
            $qty   = (int) $t['quantity'];
            $price_html = is_numeric($t['price']) ? wc_price($t['price']) : wp_kses_post($t['price']);
            $lines .= '<div class="crfs__tier-line">'.
                        '<span class="crfs__tier-name">'.esc_html($label).'</span>'.
                        '<span class="crfs__tier-qty">'.esc_html($qty).'</span>'.
                        '<span class="crfs__tier-price">'.$price_html.'</span>'.
                      '</div>';
            $i++;
        }
        return $lines;
    }

    /**
     * Igual que crfs_build_tiers_lines pero devuelve datos estructurados
     * (label, qty, precio HTML) para que el popup pinte las "pastillas" Mayor/Caja/Cajón.
     */
    private function crfs_build_tiers_data( $product ){
        $tiers = $this->crfs_get_tiers_array( $product );
        if (empty($tiers)) return array();

        if ( ! $this->crfs_user_sees_all_tiers() ) {
            $tiers = array_slice( $tiers, 0, 1 );
        }

        $out = array();
        $i = 0;
        foreach($tiers as $t){
            $label = $this->crfs_label_for_index($i,$t);
            $qty   = (int) $t['quantity'];
            $price_html = is_numeric($t['price']) ? wc_price($t['price']) : wp_kses_post($t['price']);
            $out[] = array('label'=>$label,'qty'=>$qty,'price_html'=>$price_html);
            $i++;
        }
        return $out;
    }

    /* ===================== Color (swatch) por variación ===================== */
    private function crfs_color_map($key){
        $map = array(
            'rojo'=>'#ff0000','azul'=>'#2b46b6','amarillo'=>'#f4f80d','verde'=>'#008000',
            'negro'=>'#000000','blanco'=>'#ffffff','gris'=>'#808080','naranjo'=>'#ffa500','naranja'=>'#ffa500',
            'beige'=>'#d7c893','cafe'=>'#8B4513','marron'=>'#8B4513','pistacho'=>'#10b40e',
            'lila'=>'#ad62d0','fucsia'=>'#811873','verde-oscuro'=>'#072a04','celeste'=>'#87ceeb',
            'morado'=>'#800080','dorado'=>'#ffd700','plateado'=>'#c0c0c0','vino'=>'#800000',
            'rosado'=>'#ff9ecb','rosa'=>'#ff9ecb','turquesa'=>'#30d5c8','calipso'=>'#00ced1',
            'violeta'=>'#7a3fb0','verde-claro'=>'#7ed957','verde-oscuro'=>'#12692b','cafe-oscuro'=>'#4a2b12','oro'=>'#d4af37','bronce'=>'#a97142','cobre'=>'#b06b3a','aqua'=>'#1abc9c','marino'=>'#0a2e73','azul-marino'=>'#0a2e73','coral'=>'#ff6f61','salmon'=>'#fa8072','mostaza'=>'#d4a017','ocre'=>'#cc7722','magenta'=>'#d0208f','menta'=>'#98e2c6','durazno'=>'#f5b183','damasco'=>'#f0b27a','burdeo'=>'#7b1e2b','crema'=>'#f5efd6','azul-oscuro'=>'#0a2e73','verde-limon'=>'#9acd32',
        );
        $key = strtolower( sanitize_title($key) );
        if ( isset($map[$key]) ) return $map[$key];
        if ( function_exists('crvc_color_map') ) { $h = crvc_color_map($key); if ($h) return $h; }
        return '';
    }

    /**
     * Construye el texto visible de una variación usando únicamente atributos
     * que realmente tengan un valor escrito. Las variaciones completamente
     * vacías (por ejemplo, "Cualquier color") no deben crear opciones en blanco.
     */
    private function crfs_variation_label( $attributes ){
        $labels = array();

        foreach ( (array) $attributes as $key => $value ) {
            $value = trim( (string) $value );
            if ( $value === '' ) continue;

            $taxonomy = preg_replace( '/^attribute_/', '', (string) $key );
            $label = $value;

            // Para atributos globales usamos el nombre visible del término
            // en lugar del slug (ej.: "celeste-claro" → "Celeste claro").
            if ( $taxonomy && taxonomy_exists( $taxonomy ) ) {
                $term = get_term_by( 'slug', $value, $taxonomy );
                if ( $term && ! is_wp_error( $term ) ) {
                    $label = $term->name;
                }
            } else {
                $label = str_replace( array('-', '_'), ' ', $label );
            }

            $label = trim( wp_strip_all_tags( (string) $label ) );
            if ( $label !== '' && ! in_array( $label, $labels, true ) ) {
                $labels[] = $label;
            }
        }

        return implode( ' / ', $labels );
    }

    private function crfs_variation_swatch( $attributes ){
        // $attributes: ['attribute_pa_color'=>'azul', ...] (slugs)
        $val=''; $taxonomy='';
        foreach ( (array)$attributes as $k=>$value ){
            if ( $value==='' || $value===null ) continue;
            if ( stripos($k,'color')!==false ){ $val=$value; $taxonomy=substr($k, strlen('attribute_')); break; }
        }
        if ( $val==='' ){
            foreach ( (array)$attributes as $k=>$value ){ if ($value!=='' && $value!==null){ $val=$value; $taxonomy=substr($k, strlen('attribute_')); break; } }
        }
        if ( $val==='' ) return '';
        $hex='';
        if ( $taxonomy && taxonomy_exists($taxonomy) ){
            $term = get_term_by('slug', $val, $taxonomy);
            if ( $term && ! is_wp_error($term) ){
                $hex = get_term_meta($term->term_id,'crvc_term_color',true);
                if ( ! $hex ) $hex = get_term_meta($term->term_id,'term-color',true);
                if ( ! $hex ) $hex = get_term_meta($term->term_id,'color',true);
            }
        }
        if ( ! $hex ) { $crfsT = get_term_by('name', $val, 'pa_color'); if(!$crfsT) $crfsT = get_term_by('slug', sanitize_title($val), 'pa_color'); if($crfsT){ $hex = get_term_meta($crfsT->term_id,'crvc_term_color',true); if(!$hex) $hex = get_term_meta($crfsT->term_id,'term-color',true); } }
        if ( ! $hex ) $hex = $this->crfs_color_map($val);
        if ( ! $hex ) { foreach ( preg_split('/\\s+/', (string)$val) as $crfsW ) { $hex = $this->crfs_color_map($crfsW); if($hex) break; } }
        return $hex;
    }

    /* ===================== Corrección de consulta antes de buscar ===================== */
    private function crfs_maybe_correct_query( $q ) {
        $q = trim( (string) $q );
        if ( $q === '' ) {
            return $q;
        }

        if ( ! function_exists( 'levenshtein' ) ) {
            return $q;
        }

        // Preparamos palabra objetivo: la más larga (mínimo 3 caracteres).
        $lower = function_exists( 'mb_strtolower' ) ? mb_strtolower( $q, 'UTF-8' ) : strtolower( $q );
        $parts = preg_split( '/\s+/', $lower );
        $target_index = -1;
        $target_word  = '';

        foreach ( $parts as $idx => $word ) {
            $word_clean = preg_replace( '/[^a-z0-9áéíóúüñ]/iu', '', $word );
            if ( strlen( $word_clean ) >= 3 && strlen( $word_clean ) > strlen( $target_word ) ) {
                $target_index = $idx;
                $target_word  = $word_clean;
            }
        }

        if ( $target_index === -1 || $target_word === '' ) {
            return $q;
        }

        global $wpdb;
        if ( ! $wpdb ) {
            return $q;
        }

        $normalize = function( $token ) {
            $token = trim( (string) $token );
            if ( $token === '' ) {
                return '';
            }
            if ( function_exists( 'remove_accents' ) ) {
                $token = remove_accents( $token );
            }
            $token = function_exists( 'mb_strtolower' ) ? mb_strtolower( $token, 'UTF-8' ) : strtolower( $token );
            $token = preg_replace( '/[^a-z0-9]/', '', $token );
            return $token;
        };

        $target_norm = $normalize( $target_word );
        if ( $target_norm === '' ) {
            return $q;
        }

        $titles = $wpdb->get_col(
            "SELECT post_title FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish' AND post_title <> '' LIMIT 800"
        );
        if ( empty( $titles ) ) {
            return $q;
        }

        // Si ya existe una palabra en los títulos que coincide exactamente (normalizada)
        // con la palabra objetivo, no corregimos nada.
        foreach ( $titles as $title_exact ) {
            $words_exact = preg_split( '/\s+/', (string) $title_exact );
            foreach ( $words_exact as $candidate_exact ) {
                $candidate_exact = preg_replace( '/[^a-zA-Z0-9áéíóúüñÁÉÍÓÚÜÑ]/u', '', $candidate_exact );
                if ( strlen( $candidate_exact ) < 3 ) {
                    continue;
                }
                $cand_norm_exact = $normalize( $candidate_exact );
                if ( $cand_norm_exact === '' ) {
                    continue;
                }
                if ( $cand_norm_exact === $target_norm ) {
                    return $q;
                }
            }
        }

        $best_word = '';
        $best_dist = null;

        foreach ( $titles as $title ) {
            $words = preg_split( '/\s+/', (string) $title );
            foreach ( $words as $candidate ) {
                $candidate = preg_replace( '/[^a-zA-Z0-9áéíóúüñÁÉÍÓÚÜÑ]/u', '', $candidate );
                if ( strlen( $candidate ) < 3 ) {
                    continue;
                }
                $cand_norm = $normalize( $candidate );
                if ( $cand_norm === '' ) {
                    continue;
                }

                // Nueva regla: solo consideramos candidatos donde una palabra contiene a la otra.
                // Esto evita correcciones agresivas como 'plato' -> 'plano' o 'cuento' -> 'cuentas'.
                if ( strpos( $cand_norm, $target_norm ) === false && strpos( $target_norm, $cand_norm ) === false ) {
                    continue;
                }

                $dist = levenshtein( $target_norm, $cand_norm );
                $len  = max( strlen( $target_norm ), strlen( $cand_norm ) );
                if ( $len === 0 ) {
                    continue;
                }

                if ( $best_dist === null || $dist < $best_dist ) {
                    $best_dist = $dist;
                    $best_word = $candidate;
                }
            }
        }

        if ( $best_word === '' || $best_dist === null ) {
            return $q;
        }

        $len = strlen( $target_norm );
        if ( $len <= 4 ) {
            $max_allowed = 1;
        } elseif ( $len <= 7 ) {
            $max_allowed = 2;
        } elseif ( $len <= 10 ) {
            $max_allowed = 3;
        } else {
            $max_allowed = 4;
        }

        if ( $best_dist > $max_allowed ) {
            return $q;
        }

        $original_parts = preg_split( '/\s+/', $q );
        $original_parts[ $target_index ] = $best_word;

        $corrected = implode( ' ', $original_parts );

        return $corrected;
    }

    public function maybe_correct_main_search( $query ) {
        if ( is_admin() || ! $query->is_main_query() ) {
            return;
        }
        if ( ! $query->is_search() ) {
            return;
        }

        $s = $query->get( 's' );
        if ( ! $s ) {
            return;
        }

        $corrected = $this->crfs_maybe_correct_query( $s );
        if ( $corrected && $corrected !== $s ) {
            $query->set( 's', $corrected );
        }
    }

    /* ===================== Helpers de búsqueda tolerante ===================== */
    private function crfs_normalize_text( $s ){
        $s = trim( (string) $s );
        if ( $s === '' ) return '';
        if ( function_exists('remove_accents') ) $s = remove_accents( $s );
        $s = function_exists('mb_strtolower') ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
        $s = preg_replace( '/[^a-z0-9]+/', ' ', $s );
        return trim( preg_replace( '/\s+/', ' ', $s ) );
    }

    public function crfs_invalidate_titles_index(){
        delete_transient( 'crfs_titles_index_v1' );
    }

    private function crfs_get_titles_index(){
        $index = get_transient( 'crfs_titles_index_v1' );
        if ( $index !== false && is_array($index) ) return $index;

        global $wpdb;
        if ( ! $wpdb ) return array();
        $rows = $wpdb->get_results(
            "SELECT ID, post_title FROM {$wpdb->posts}
             WHERE post_type = 'product' AND post_status = 'publish' AND post_title <> ''
             LIMIT 5000"
        );
        $index = array();
        foreach ( (array) $rows as $row ) {
            $norm = $this->crfs_normalize_text( $row->post_title );
            if ( $norm === '' ) continue;
            $words = array_values( array_filter( explode( ' ', $norm ), function( $w ){ return strlen($w) >= 3; } ) );
            $index[] = array(
                'id'    => (int) $row->ID,
                'norm'  => $norm,
                'words' => $words,
            );
        }
        set_transient( 'crfs_titles_index_v1', $index, 15 * MINUTE_IN_SECONDS );
        return $index;
    }

    /**
     * Corrección agresiva (Capa 2): procesa TODAS las palabras de la consulta,
     * sin exigir contención y con distancia Levenshtein dependiente de la longitud.
     */
    private function crfs_aggressive_correct( $q ){
        $q = trim( (string) $q );
        if ( $q === '' || ! function_exists('levenshtein') ) return $q;

        $index = $this->crfs_get_titles_index();
        if ( empty($index) ) return $q;

        $vocab = array();
        foreach ( $index as $row ) {
            foreach ( $row['words'] as $w ) {
                $vocab[$w] = true;
            }
        }
        if ( empty($vocab) ) return $q;
        $vocab_keys = array_keys( $vocab );

        $parts = preg_split( '/\s+/', $q );
        $changed = false;

        foreach ( $parts as $i => $word ) {
            $clean = $this->crfs_normalize_text( $word );
            $clean = str_replace( ' ', '', $clean );
            if ( $clean === '' || strlen($clean) < 3 ) continue;
            if ( isset($vocab[$clean]) ) continue; // ya existe tal cual

            $len = strlen( $clean );
            if ( $len <= 4 )      $max_allowed = 1;
            elseif ( $len <= 7 )  $max_allowed = 2;
            elseif ( $len <= 10 ) $max_allowed = 3;
            else                   $max_allowed = 4;

            $best = ''; $best_dist = PHP_INT_MAX;
            foreach ( $vocab_keys as $vw ) {
                if ( abs( strlen($vw) - $len ) > $max_allowed ) continue; // pre-filtro
                $d = levenshtein( $clean, $vw );
                if ( $d < $best_dist ) {
                    $best = $vw; $best_dist = $d;
                    if ( $d === 1 ) break;
                }
            }

            if ( $best !== '' && $best_dist <= $max_allowed ) {
                $parts[$i] = $best;
                $changed = true;
            }
        }

        return $changed ? implode( ' ', $parts ) : $q;
    }

    /**
     * Rescate por similitud (Capa 3): puntúa cada producto según cuántas
     * palabras de la consulta aparecen (contención o Levenshtein <=2) en el título.
     */
    private function crfs_like_fallback_search( $q, $limit = 20 ){
        $q_norm = $this->crfs_normalize_text( $q );
        if ( $q_norm === '' ) return array();
        $words = array_values( array_filter( explode( ' ', $q_norm ), function( $w ){ return strlen($w) >= 3; } ) );
        if ( empty($words) ) return array();

        $index = $this->crfs_get_titles_index();
        if ( empty($index) ) return array();

        $has_lev = function_exists('levenshtein');
        $scores = array();
        foreach ( $index as $row ) {
            $score = 0;
            foreach ( $words as $w ) {
                $w_len   = strlen( $w );
                $matched = false;
                foreach ( $row['words'] as $tw ) {
                    if ( strpos( $tw, $w ) !== false || strpos( $w, $tw ) !== false ) {
                        $score += 2; $matched = true; break;
                    }
                }
                if ( $matched || ! $has_lev ) continue;
                foreach ( $row['words'] as $tw ) {
                    $tw_len = strlen( $tw );
                    $maxlen = max( $w_len, $tw_len );
                    if ( $maxlen < 4 ) continue;
                    if ( abs( $tw_len - $w_len ) > 2 ) continue;
                    $dist_max = ( $maxlen <= 6 ) ? 1 : 2;
                    if ( levenshtein( $w, $tw ) <= $dist_max ) { $score += 1; break; }
                }
            }
            if ( $score > 0 ) $scores[ $row['id'] ] = $score;
        }
        if ( empty($scores) ) return array();
        arsort( $scores );
        return array_slice( array_keys( $scores ), 0, $limit );
    }

    /* ===================== AJAX search ===================== */
    public function ajax_search(){
        if ( ! class_exists('WooCommerce') ) wp_send_json(['items'=>[]]);
        $q = isset($_POST['q']) ? sanitize_text_field($_POST['q']) : '';
        if ($q==='') wp_send_json(['items'=>[]]);

        // Si parece un SKU (contiene números y no tiene espacios), no aplicamos corrección de texto (levenshtein).
        $q_trim = trim($q);
        $is_sku_like = ( $q_trim !== '' && strpos($q_trim, ' ') === false && preg_match('/\d/', $q_trim) );

        // El popup (full=1) trae más resultados para poder "Cargar más"; el desplegable se queda en 20.
        $max_results = ( ! empty($_POST['full']) ) ? 48 : 20;

        if ( ! $is_sku_like ) {
            $corrected = $this->crfs_maybe_correct_query( $q );
            if ( $corrected && $corrected !== $q ) {
                $q = $corrected;
            }
        }

        // 1) Resultados por título/nombre (búsqueda estándar)
        $title_args = [
            'post_type'      => 'product',
            'post_status'    => 'publish',
            'posts_per_page' => $max_results, // recupero N, muestro 10 (o más con "Cargar más")
            's'              => $q,
            'meta_query'     => [['key'=>'_stock_status','value'=>'instock']],
        ];
        $title_query = new WP_Query($title_args);
        $title_ids   = wp_list_pluck($title_query->posts, 'ID');

        // 2) Resultados por SKU (productos y variaciones) - incluye coincidencia parcial (LIKE)
        $sku_product_ids = [];
        if ( $q_trim !== '' && strlen($q_trim) >= 2 ) {
            global $wpdb;
            if ( $wpdb ) {
                $like = '%' . $wpdb->esc_like( $q_trim ) . '%';
                $sku_ids = $wpdb->get_col( $wpdb->prepare(
                    "SELECT pm.post_id
                     FROM {$wpdb->postmeta} pm
                     INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                     WHERE pm.meta_key = '_sku'
                       AND pm.meta_value LIKE %s
                       AND p.post_type IN ('product','product_variation')
                       AND p.post_status IN ('publish','private')
                     LIMIT 30",
                    $like
                ) );

                if ( ! empty($sku_ids) ) {
                    foreach ( $sku_ids as $pid ) {
                        $pid = (int) $pid;
                        if ( $pid <= 0 ) continue;

                        $pt = get_post_type( $pid );
                        if ( $pt === 'product_variation' ) {
                            $parent = (int) wp_get_post_parent_id( $pid );
                            if ( $parent > 0 ) $sku_product_ids[] = $parent;
                        } elseif ( $pt === 'product' ) {
                            $sku_product_ids[] = $pid;
                        }
                    }
                }
            }
        }

        // 3) Unimos SKU + título, únicos (SKU primero)
        $seen = [];
        $merged_ids = [];
        foreach ( array_merge($sku_product_ids, $title_ids) as $id ) {
            $id = (int) $id;
            if ( $id <= 0 ) continue;
            if ( isset($seen[$id]) ) continue;
            $seen[$id] = true;
            $merged_ids[] = $id;
            if ( count($merged_ids) >= $max_results ) break;
        }

        // === Capa 2: corrección agresiva si la búsqueda principal no devolvió nada ===
        if ( empty($merged_ids) && ! $is_sku_like ) {
            $aggressive_q = $this->crfs_aggressive_correct( $q_trim );
            if ( $aggressive_q !== '' && $aggressive_q !== $q && $aggressive_q !== $q_trim ) {
                $alt = new WP_Query([
                    'post_type'      => 'product',
                    'post_status'    => 'publish',
                    'posts_per_page' => $max_results,
                    's'              => $aggressive_q,
                    'meta_query'     => [['key'=>'_stock_status','value'=>'instock']],
                ]);
                foreach ( wp_list_pluck( $alt->posts, 'ID' ) as $id ) {
                    $id = (int) $id;
                    if ( $id <= 0 || isset($seen[$id]) ) continue;
                    $seen[$id] = true;
                    $merged_ids[] = $id;
                    if ( count($merged_ids) >= $max_results ) break;
                }
            }
        }

        // === Capa 3: rescate por similitud sobre índice cacheado ===
        if ( empty($merged_ids) && ! $is_sku_like ) {
            $fallback_ids = $this->crfs_like_fallback_search( $q_trim, $max_results );
            foreach ( $fallback_ids as $id ) {
                $id = (int) $id;
                if ( $id <= 0 || isset($seen[$id]) ) continue;
                $seen[$id] = true;
                $merged_ids[] = $id;
                if ( count($merged_ids) >= $max_results ) break;
            }
        }

        if ( empty($merged_ids) ) {
            wp_send_json(['items'=>[]]);
        }

        // 4) Consulta final por IDs (mantiene orden: SKU primero)
        $final_args = [
            'post_type'      => 'product',
            'post_status'    => 'publish',
            'posts_per_page' => $max_results,
            'post__in'       => $merged_ids,
            'orderby'        => 'post__in',
            'meta_query'     => [['key'=>'_stock_status','value'=>'instock']],
        ];
        $final_query = new WP_Query($final_args);

        $items = [];
        foreach($final_query->posts as $post){
            $p = wc_get_product($post->ID); if(!$p) continue;

            $qty_args = $this->crfs_quantity_args_for_product( $p );

            $base = [
                'id'    => $p->get_id(),
                'name'  => $p->get_name(),
                'sku'   => $p->get_sku(),
                'url'   => get_permalink($p->get_id()),
                'thumb' => $p->get_image_id() ? wp_get_attachment_image_url($p->get_image_id(),'woocommerce_thumbnail') : wc_placeholder_img_src(),
                'price' => $p->get_price_html(),
                'qty_args' => [
                    'min'  => $qty_args['min_value'],
                    'max'  => $qty_args['max_value'],
                    'step' => $qty_args['step'],
                ],
                'tiers_data' => $this->crfs_build_tiers_data( $p ),
            ];

            if ( $p->is_type('simple') ){
                $base['tiers'] = $this->crfs_build_tiers_lines( $p );
                $items[] = array_merge($base, ['type'=>'simple','can_add'=>$p->is_purchasable() && $p->is_in_stock()]);
            } elseif ( $p->is_type('variable') ){
                // Rendimiento: NO cargamos get_available_variations() (carga el objeto
                // completo de cada variación, imágenes, tramos y swatches → lento con
                // muchas variaciones). Igual que en la tienda, el producto variable se
                // muestra con "Seleccionar opciones" que lleva a la ficha; las
                // variaciones no vienen abiertas dentro de los resultados de búsqueda.
                $base['tiers'] = $this->crfs_build_tiers_lines( $p );
                $items[] = array_merge($base, ['type'=>'variable','can_add'=>false]);
            }
        }
        wp_send_json(['items'=>$items]);
    }

    /* ===================== Variaciones bajo demanda ===================== */
    /**
     * Construye los datos de las variaciones de un producto variable. Se usa
     * SOLO cuando el usuario pulsa "Seleccionar opción" (carga bajo demanda),
     * para que el listado de resultados siga siendo rápido.
     */
    private function crfs_build_variations_data( $p ){
        if ( ! $p || ! $p->is_type('variable') ) return array();
        $vars = array();
        foreach($p->get_available_variations() as $v){
            if ( empty($v['variation_id']) ) continue;
            if ( empty($v['is_in_stock']) || empty($v['is_purchasable']) ) continue;

            $attrs = array();
            foreach(($v['attributes'] ?? array()) as $k=>$val){
                $attrs[$k]=$val;
                if(strpos($k,'attribute_pa_')===0){$attrs['attribute_'.substr($k,12)]=$val;}
                elseif(strpos($k,'attribute_')===0){$attrs['attribute_pa_'.substr($k,10)]=$val;}
            }

            $v_prod  = wc_get_product( $v['variation_id'] );
            $qargs_v = $this->crfs_quantity_args_for_product( $v_prod );
            $tiers_v = $this->crfs_build_tiers_lines( $v_prod );
            if ( $tiers_v === '' ) { $tiers_v = $this->crfs_build_tiers_lines( $p ); }
            $tiers_v_data = $this->crfs_build_tiers_data( $v_prod );
            if ( empty($tiers_v_data) ) { $tiers_v_data = $this->crfs_build_tiers_data( $p ); }

            $variation_label = $this->crfs_variation_label( $v['attributes'] ?? array() );
            if ( $variation_label === '' ) continue;

            $vars[] = array(
                'id'    => $v['variation_id'],
                'name'  => $variation_label,
                'price' => $v['price_html'] ?: $p->get_price_html(),
                'image' => !empty($v['image']['src']) ? $v['image']['src'] : wc_placeholder_img_src(),
                'swatch'=> $this->crfs_variation_swatch( $v['attributes'] ?? array() ),
                'attrs' => $attrs,
                'qty_args' => array(
                    'min'  => $qargs_v['min_value'],
                    'max'  => $qargs_v['max_value'],
                    'step' => $qargs_v['step'],
                ),
                'tiers' => $tiers_v,
                'tiers_data' => $tiers_v_data,
            );
        }
        return $vars;
    }

    public function ajax_variations(){
        if ( ! class_exists('WooCommerce') ) wp_send_json(['variations'=>[]]);
        $pid = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;
        $p   = $pid ? wc_get_product($pid) : null;
        if ( ! $p || ! $p->is_type('variable') ) wp_send_json(['variations'=>[]]);
        wp_send_json(['variations'=>$this->crfs_build_variations_data($p)]);
    }

    /* ===================== AJAX add to cart ===================== */
    public function ajax_add_to_cart(){
        if ( ! class_exists('WooCommerce') ) wp_send_json(['error'=>true,'msg'=>'WooCommerce no disponible']);
        $product_id        = isset($_POST['product_id'])   ? absint($_POST['product_id'])   : 0;
        $requested_quantity = isset($_POST['quantity'])     ? (float) wc_clean(wp_unslash($_POST['quantity'])) : 1;
        $variation_id       = isset($_POST['variation_id']) ? absint($_POST['variation_id']) : 0;
        $attributes   = isset($_POST['attributes'])   ? (array) $_POST['attributes']   : [];

        $variation = [];
        foreach($attributes as $k=>$v){
            $k = sanitize_key($k);
            if ( strpos($k,'attribute_')===0 ) $variation[$k] = wc_clean($v);
        }

        $product = wc_get_product( $variation_id ?: $product_id );
        if ( ! $product ) wp_send_json(['error'=>true]);

        // Normalizar la cantidad en el servidor para impedir 1, 11, 21... aunque
        // el usuario escriba manualmente una cifra inválida o altere el HTML.
        $qty_args = $this->crfs_quantity_args_for_product( $product );
        $min_qty  = max( 1, (float) $qty_args['min_value'] );
        $step_qty = max( 1, (float) $qty_args['step'] );
        $quantity = max( $min_qty, $requested_quantity );

        if ( $step_qty > 1 ) {
            $quantity = ceil( $quantity / $step_qty ) * $step_qty;
        }

        if ( isset($qty_args['max_value']) && $qty_args['max_value'] !== '' && is_numeric($qty_args['max_value']) ) {
            $max_qty = (float) $qty_args['max_value'];
            if ( $max_qty > 0 && $quantity > $max_qty ) {
                wp_send_json([
                    'error' => true,
                    'msg'   => sprintf('La cantidad máxima disponible es %s.', wc_format_decimal($max_qty)),
                ]);
            }
        }

        if ( $variation_id ){
            $added = WC()->cart->add_to_cart($product_id,$quantity,$variation_id,$variation);
        } else {
            $added = WC()->cart->add_to_cart($product_id,$quantity);
        }
        if ( ! $added ) wp_send_json(['error'=>true]);

        WC_AJAX::get_refreshed_fragments();
    }

    /* ===================== Front-end JS ===================== */
    public function footer_js(){
        if (!self::$booted) return; ?>
<script>
(function($){
  function J(x){ if(typeof x==='string'){ try{return JSON.parse(x);}catch(e){return{}} } return x||{}; }
  function crfsEscHtml(value){
    return String(value==null?'':value).replace(/[&<>"']/g,function(ch){
      return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[ch];
    });
  }

  // Devuelve siempre una cantidad válida para ventas por grupo.
  // Ejemplo: min=1 y step=10 se transforma en 10, 20, 30...
  function crfsNormalizeQty($inp){
    var step=parseFloat($inp.attr('data-step')||$inp.attr('step')||1); if(!isFinite(step)||step<1) step=1;
    var min =parseFloat($inp.attr('data-min') ||$inp.attr('min') ||1); if(!isFinite(min)||min<1) min=1;
    var max =parseFloat($inp.attr('data-max') ||$inp.attr('max') ||0); if(!isFinite(max)||max<0) max=0;

    if(step>1){ min=Math.max(step,Math.ceil(min/step)*step); }

    var v=parseFloat($inp.val());
    if(!isFinite(v)) v=min;
    if(step>1){ v=Math.ceil(v/step)*step; }
    if(v<min) v=min;

    if(max>0 && v>max){
      v = step>1 ? Math.floor(max/step)*step : max;
      if(v<min) v=min;
    }

    $inp.attr({'min':min,'data-min':min,'step':step,'data-step':step}).val(v);
    return v;
  }

  var AJAX_URL='<?php echo esc_js(admin_url('admin-ajax.php')); ?>';
  var SEARCH_RESULTS_URL='<?php echo esc_js( add_query_arg('crfs_results', '1', home_url('/')) ); ?>';

  function openSearchResults(q){
    q=$.trim(q||'');
    if(!q) return;
    var separator = SEARCH_RESULTS_URL.indexOf('?') === -1 ? '?' : '&';
    window.location.assign(SEARCH_RESULTS_URL + separator + 'crfs_q=' + encodeURIComponent(q));
  }
  // ¿Está activo el plugin "CR Variaciones con Colores"? Si lo está, usamos sus swatches para variables.
  var CRVC_AVAILABLE = <?php echo function_exists('crvc_load_variaciones') ? 'true' : 'false'; ?>;

  function applyFragments(res){ if(res&&res.fragments){ $.each(res.fragments,function(sel,html){ $(sel).replaceWith(html); }); $(document.body).trigger('wc_fragments_refreshed'); } }
  function openSidecart(res,$btn){
    // Compatible con Xootix Side Cart (si está activo)
    $(document.body).trigger('added_to_cart',[ (res&&res.fragments)||{}, (res&&res.cart_hash)||'', $btn||$([]) ]);
    $(document.body).trigger('xoo_wsc_reload');
    $(document.body).trigger('xoo_wsc_cart_updated');
    $(document.body).trigger('xoo_wsc_open');
  }

  // Coloca un enlace "Ver carrito" propio justo al lado del botón Añadir. Antes
  // quita el que inyecta WooCommerce/el tema (que caía descolocado y descuadraba
  // la fila). Al pulsarlo abre el carrito flotante.
  function crfsShowViewCart($item){
    if(!$item||!$item.length) return;
    var strip=function(){ $item.find('.added_to_cart').remove(); };
    strip(); setTimeout(strip,60);

    // Proteger la miniatura ante animaciones "volar al carrito" que se llevan
    // la <img> real del producto y dejan la fila sin foto.
    var savedImg=$item.find('.crfs__thumb img').attr('src')||'';
    if(savedImg){
      var restoreImg=function(){
        var $t=$item.find('.crfs__thumb'); if(!$t.length) return;
        var $i=$t.find('img');
        if(!$i.length){ ($t.find('a').length?$t.find('a'):$t).append('<img src="'+savedImg+'" alt="">'); }
        else if(!$i.attr('src')){ $i.attr('src',savedImg); }
      };
      setTimeout(restoreImg,120); setTimeout(restoreImg,450); setTimeout(restoreImg,900);
    }

    var $act=$item.find('.crfs__actions');
    if(!$act.length || $act.find('.crfs__view-cart-link').length) return;
    $('<a class="crfs__view-cart-link" href="#">Ver carrito</a>')
      .appendTo($act)
      .on('click',function(e){
        e.preventDefault();
        var trg=document.querySelector('.xoo-wsc-basket, #xoo-wsc-basket, .xoo-wsc-cart-trigger, a.xoo-wsc-cart-trigger');
        if(trg){ trg.click(); } else { $(document.body).trigger('xoo_wsc_open'); }
      });
  }

  function addSimple($btn,productId,qty,$item){
    $.post(AJAX_URL,{action:'crfs_add_to_cart',product_id:productId,quantity:qty},function(res){
      res=J(res); if(res.error) return;
      applyFragments(res); openSidecart(res,$btn);
      crfsShowViewCart($item);
    });
  }

  function addVariable($btn,parentId,variationId,attrs,qty,$item){
    $.post(AJAX_URL,{action:'crfs_add_to_cart',product_id:parentId,variation_id:variationId,quantity:qty,attributes:attrs},function(res){
      res=J(res); if(res.error) return;
      applyFragments(res); openSidecart(res,$btn);
      crfsShowViewCart($item);
    });
  }

  $('.crfs').each(function(){
    var $root=$(this),
        isPage=$root.hasClass('crfs--page'),
        initialQuery=$.trim($root.attr('data-initial-query')||''),
        $input=$root.find('.crfs__input'),
        $list=$root.children('.crfs__results'),
        $spin=$root.find('.crfs__spinner'),
        $modal=$root.find('.crfs__modal'),
        $modalGrid=$modal.find('.crfs__cgrid');

    function render($target,items,q){
      $target.empty();
      items.slice(0,10).forEach(function(it){
        var actions='', initialPrice=it.price||'';

        var tierLines = it.tiers ? it.tiers : '';

        if(it.type==='simple'&&it.can_add){
          actions='<div class="crfs__qty">'+
                    '<button class="crfs__qty-btn crfs__minus" type="button">−</button>'+
                    '<input class="crfs__qty-input" type="number" '+
                      ' value="'+( (it.qty_args && it.qty_args.min) || 1 )+'" '+
                      ' min="'+( (it.qty_args && it.qty_args.min) || 1 )+'" '+
                      ' step="'+( (it.qty_args && it.qty_args.step) || 1 )+'" '+
                      ( (it.qty_args && it.qty_args.max) ? (' max="'+it.qty_args.max+'" ') : '' ) +
                      ' data-min="'+( (it.qty_args && it.qty_args.min) || 1 )+'" '+
                      ' data-step="'+( (it.qty_args && it.qty_args.step) || 1 )+'" '+
                      ( (it.qty_args && it.qty_args.max) ? (' data-max="'+it.qty_args.max+'" ') : '' ) +
                    '/>'+
                    '<button class="crfs__qty-btn crfs__plus" type="button">+</button>'+
                  '</div>'+
                  '<button type="button" class="crfs__btn crfs__add-simple" data-id="'+it.id+'">Añadir</button>';
        } else if(it.type==='variable'){
          // Como en la tienda: "Seleccionar opciones" no va a la ficha; abre las
          // opciones aquí mismo. Las variaciones se cargan bajo demanda al pulsar.
          actions='<button type="button" class="crfs__btn crfs__load-opts" data-id="'+it.id+'" data-url="'+it.url+'">Seleccionar opciones</button>'+
                  '<div class="crfs__var-box" style="display:none;gap:6px;align-items:center;"></div>';
        } else {
          actions='<a class="crfs__btn crfs__btn--ghost" href="'+it.url+'">Ver</a>';
        }

        var tiersBlock = tierLines ? ('<div class="crfs__tiers">'+tierLines+'</div>') : '';

        $target.append('<li class="crfs__item">'+
                      '<div class="crfs__thumb"><a href="'+it.url+'"><img src="'+it.thumb+'" alt="'+it.name+'"></a></div>'+
                      '<div class="crfs__main"><a class="crfs__title" href="'+it.url+'">'+it.name+'</a><div class="crfs__price">'+(initialPrice||'')+'</div>'+tiersBlock+'</div>'+
                      '<div class="crfs__actions">'+actions+'</div>'+
                     '</li>');
      });

      $target.append('<li class="crfs__item show-all"><a class="crfs__btn show-all" href="'+SEARCH_RESULTS_URL+'&crfs_q='+encodeURIComponent(q)+'">Mostrar todo</a></li>').show();
    }

    var listReq=0, modalOpen=false;
    function search(q){
      $spin.show();
      var my=++listReq;
      $.post(AJAX_URL,{action:'cr_fast_search',q:q},function(data){
        $spin.hide();
        if(my!==listReq || modalOpen) return; // ignoramos respuestas obsoletas o si ya se abrió el popup
        positionList();
        if(!data||!data.items||!data.items.length){ $list.html('<li class="crfs__item">Sin resultados</li>').show(); return; }
        render($list,data.items,q);
      });
    }

    // En el buscador normal movemos popup y lista al body para evitar problemas de z-index.
    // En la página de resultados deben permanecer dentro del contenido y comportarse como una rejilla normal.
    if(!isPage){
      $(document.body).append($modal.detach()).append($list.detach());
    }

    function positionList(){
      if(!$input.length || !$input[0]) return;
      var r=$input[0].getBoundingClientRect();
      // clientWidth excluye la barra de scroll vertical: usar innerWidth hacía
      // que la caja sobresaliera bajo la barra y disparara scroll horizontal.
      var vw=document.documentElement.clientWidth||window.innerWidth;
      var pad=10, top=r.bottom+4, width, left;
      if(vw<=768){
        width=Math.round(vw*0.94);
        left=Math.round((vw-width)/2);
      }else{
        width=Math.min(1200,Math.max(320,vw-pad*2));
        left=r.left;
        // La caja nunca debe cruzar el borde derecho del viewport.
        if(left+width>vw-pad) left=vw-pad-width;
        if(left<pad) left=pad;
      }
      $list.css({top:top,left:left,width:width,maxWidth:width});
    }

    // Mantener la caja alineada cuando la página se redimensiona, se desplaza o
    // WooCommerce refresca fragments al añadir al carrito. Sin esto, tras pulsar
    // "Añadir" el desplegable quedaba descolocado (se movía a la izquierda).
    function syncListPosition(){ if($list.is(':visible')) positionList(); }
    $(window).on('resize scroll', syncListPosition);
    $(document.body).on('wc_fragments_refreshed wc_fragments_loaded added_to_cart', syncListPosition);

    var modalReq=0;
    function openModal(q){
      modalOpen=true;
      listReq++;                    // invalida cualquier búsqueda del desplegable en curso
      $list.hide();
      $spin.show();                 // mostramos el spinner del buscador mientras llegan los datos
      var my=++modalReq;
      $.post(AJAX_URL,{action:'cr_fast_search',q:q,full:1},function(data){
        if(my!==modalReq) return;   // ignoramos respuestas de búsquedas anteriores
        $spin.hide();
        // Solo abrimos el popup CUANDO ya tenemos los resultados
        $list.hide();
        $modal.css('display','block');
        renderCards($modalGrid,(data&&data.items)||[],q);
      }).fail(function(){ if(my===modalReq) $spin.hide(); });
    }
    function closeModal(){
      if(isPage) return;
      modalOpen=false; $modal.css('display','none');
    }

    // La página propia carga sus resultados automáticamente sin abrir un popup.
    if(isPage && initialQuery){
      $input.val(initialQuery);
      openModal(initialQuery);
    }
    // Eleva el contenedor real del carrito de Xootix por encima del popup,
    // subiendo desde .xoo-wsc-body hasta su wrapper (sin depender del nombre exacto de la clase).
    function liftCart(){
      var anchors=document.querySelectorAll('.xoo-wsc-body, .xoo-wsc-footer, .xoo-wsc-header');
      anchors.forEach(function(p){
        var el=p;
        while(el && el!==document.body){
          var c=(el.className && el.className.toString())||'';
          if(/xoo-wsc-(container|slider|modal|side|wrap|cart)/i.test(c)){ el.style.zIndex='2147483647'; }
          el=el.parentElement;
        }
      });
      ['.xoo-wsc-container','.xoo-wsc-modal-bg','.xoo-wsc-fade','.xoo-wsc-overlay','.xoo-wsc-slider']
        .forEach(function(s){ document.querySelectorAll(s).forEach(function(o){ o.style.zIndex='2147483647'; }); });
    }

    function openFloatingCart(){
      // 1) Intentar pulsar el disparador real del carrito (lo más fiable en Xootix)
      var trg=document.querySelector('.xoo-wsc-basket, #xoo-wsc-basket, .xoo-wsc-cart-trigger, a.xoo-wsc-cart-trigger');
      if(trg){
        trg.click();
      } else {
        // 2) Fallback por eventos
        var b=$(document.body);
        b.trigger('xoo_wsc_reload');
        b.trigger('xoo_wsc_cart_updated');
        b.trigger('xoo_wsc_open');
      }
      // 3) Asegurar que quede por encima del popup
      setTimeout(liftCart, 60);
    }

    /* ---------- Render de tarjetas (popup) ---------- */
    function priceText(html){
      if(!html) return '';
      var d=document.createElement('div'); d.innerHTML=html;
      return (d.textContent||d.innerText||'').replace(/\s+/g,' ').trim();
    }
    function stepperHtml(min,step,max){
      return '<div class="crfs__cstep">'+
               '<button type="button" class="crfs__cminus">−</button>'+
               '<input class="crfs__cqty" type="number" value="'+((step>1&&step>min)?step:min)+'" min="'+min+'" step="'+step+'"'+(max?(' max="'+max+'"'):'')+
                 ' data-min="'+min+'" data-step="'+step+'"'+(max?(' data-max="'+max+'"'):'')+'>'+
               '<button type="button" class="crfs__cplus">+</button>'+
             '</div>';
    }
    function tierRows(baseQty, basePriceHtml, tiersData){
      var rows='<button type="button" class="crfs__ctier on" data-qty="'+baseQty+'">'+
                 '<b>Detalle '+baseQty+'</b><span class="crfs__ctp">'+priceText(basePriceHtml)+'</span></button>';
      (tiersData||[]).forEach(function(t){
        rows+='<button type="button" class="crfs__ctier" data-qty="'+t.qty+'">'+
                '<b>'+t.label+' '+t.qty+'</b><span class="crfs__ctp">'+priceText(t.price_html)+'</span></button>';
      });
      return rows;
    }

    // Inyecta las opciones (swatches + cantidad + Añadir) dentro de la tarjeta
    // del popup una vez cargadas las variaciones bajo demanda. Como en la tienda,
    // el botón Añadir queda deshabilitado hasta elegir una opción.
    function buildCardOptions($card, parentId, vars){
      var seen={}, list=(vars||[]).filter(function(v){
        var k=(v.name||'').trim().toLowerCase(); if(!k||seen[k]) return false; seen[k]=1; return true;
      });
      if(!list.length) return false;

      var vmap={}, anyColor=false;
      vars.forEach(function(v){
        if(v.swatch) anyColor=true;
        vmap[v.id]={price:v.price||'', tiers:v.tiers_data||[],
                    min:(v.qty_args&&v.qty_args.min)||1, step:(v.qty_args&&v.qty_args.step)||1, max:(v.qty_args&&v.qty_args.max)||0,
                    image:v.image||'', attrs:v.attrs||{}};
      });
      $card.attr('data-crfs-vars', encodeURIComponent(JSON.stringify(vmap)));

      var swatches=list.map(function(v){
        var title=(v.name||'').replace(/"/g,'&quot;');
        if(v.swatch){ return '<span class="crfs__sw" data-id="'+v.id+'" title="'+title+'" style="background:'+v.swatch+'"></span>'; }
        return '<span class="crfs__sw crfs__sw--text" data-id="'+v.id+'" title="'+title+'">'+(v.name||'')+'</span>';
      }).join('');

      var v0=list[0], v0min=(v0.qty_args&&v0.qty_args.min)||1, v0step=(v0.qty_args&&v0.qty_args.step)||1, v0max=(v0.qty_args&&v0.qty_args.max)||0;
      var html='<div class="crfs__swhint">'+(anyColor?'Elige un color':'Elige una opción')+'</div>'+
               '<div class="crfs__swwrap">'+swatches+'</div>'+
               stepperHtml(v0min,v0step,v0max)+
               '<button type="button" class="crfs__cadd crfs__cadd-sw" data-parent="'+parentId+'" disabled>Añadir</button>';
      $card.find('.crfs__cbuy').html(html);
      return true;
    }

    // "Seleccionar opción" (popup): carga variaciones bajo demanda y abre las
    // opciones dentro de la tarjeta. Si no hay opciones válidas, va a la ficha.
    $modal.on('click','.crfs__cload-opts',function(){
      var $btn=$(this), $card=$btn.closest('.crfs__card'), pid=$btn.data('id');
      if($btn.prop('disabled')) return;
      $btn.prop('disabled',true).text('Cargando…');
      $.post(AJAX_URL,{action:'crfs_variations',product_id:pid},function(res){
        res=J(res); var vars=(res&&res.variations)||[];
        if(!vars.length || !buildCardOptions($card,pid,vars)){ window.location.assign($btn.data('url')); }
      }).fail(function(){ window.location.assign($btn.data('url')); });
    });

    var CARDS_PER_PAGE = 20;
    var VISIBLE_ROWS   = 4;   // filas visibles antes de hacer scroll

    function cardHtml(it){
      var code = it.sku ? ('<span class="crfs__ccode">Cód: '+it.sku+'</span>') : '';
      var minQ = (it.qty_args && it.qty_args.min) || 1;
      var stepQ= (it.qty_args && it.qty_args.step) || 1;
      var maxQ = (it.qty_args && it.qty_args.max) || 0;
      var tiersHtml='', buy='';

      if(it.type==='simple'){
        tiersHtml = tierRows(minQ, it.price, it.tiers_data);
        if(it.can_add){
          buy = stepperHtml(minQ,stepQ,maxQ)+
                '<button type="button" class="crfs__cadd crfs__cadd-simple" data-id="'+it.id+'">Añadir</button>';
        } else {
          buy = '<a class="crfs__cadd" href="'+it.url+'">Ver</a>';
        }
      } else if(it.type==='variable'){
        // Como en la tienda: muestra los tramos y un botón "Seleccionar opción"
        // que abre las opciones (colores + cantidad + Añadir) aquí mismo. Las
        // variaciones se cargan bajo demanda al pulsar (listado rápido).
        tiersHtml = tierRows(minQ, it.price, it.tiers_data);
        buy = '<button type="button" class="crfs__cadd crfs__cload-opts" data-id="'+it.id+'" data-url="'+it.url+'">Seleccionar opción</button>';
      } else {
        buy = '<a class="crfs__cadd" href="'+it.url+'">Ver</a>';
      }

      return '<article class="crfs__card">'+
               '<a class="crfs__cimg" href="'+it.url+'"><img src="'+it.thumb+'" alt="'+it.name+'">'+code+'</a>'+
               '<div class="crfs__cbody">'+
                 '<a class="crfs__cnm" href="'+it.url+'">'+it.name+'</a>'+
                 '<div class="crfs__ctiers">'+tiersHtml+'</div>'+
                 '<div class="crfs__cbuy">'+buy+'</div>'+
               '</div>'+
             '</article>';
    }

    function appendCards($target){
      var items=$target.data('items')||[];
      var shown=$target.data('shown')||0;
      if(shown>=items.length) return;
      var next=items.slice(shown, shown+CARDS_PER_PAGE);
      var html=''; next.forEach(function(it){ html+=cardHtml(it); });
      $target.append(html);
      $target.data('shown', shown+next.length);
    }

    // Sigue cargando bloques mientras el contenido no genere scroll (para que la carga infinita arranque)
    function ensureFilled($target){
      var el=$target[0]; if(!el) return;
      var guard=0;
      while( el.scrollHeight <= el.clientHeight + 4 &&
             (($target.data('shown')||0) < (($target.data('items')||[]).length)) &&
             guard < 30 ){
        appendCards($target);
        guard++;
      }
    }

    // Limita la altura visible del popup a EXACTAMENTE VISIBLE_ROWS filas; el resto se ve con scroll.
    function fitTwoRows($target){
      var cards=$target.children('.crfs__card');
      if(!cards.length){ $target.css('max-height',''); return; }
      var firstTop=cards[0].offsetTop;
      var cols=0;
      for(var i=0;i<cards.length;i++){ if(cards[i].offsetTop===firstTop) cols++; else break; }
      if(cols<1) cols=1;
      var lastIdx=Math.min(cards.length, cols*VISIBLE_ROWS)-1; // última tarjeta de la última fila visible
      var bottom=0;
      for(var j=0;j<=lastIdx;j++){
        var b=cards[j].offsetTop + cards[j].offsetHeight;
        if(b>bottom) bottom=b;
      }
      $target.css('max-height', (bottom + 12) + 'px');
    }

    function renderCards($target,items,q){
      $target.empty();
      $target.css('max-height','');
      if(!items.length){ $target.html('<div class="crfs__cempty">No se encontraron productos para “'+crfsEscHtml(q)+'”.</div>'); return; }
      $target.data('items', items);
      $target.data('shown', 0);
      $target.scrollTop(0);
      if(isPage){
        var html=''; items.forEach(function(it){ html+=cardHtml(it); });
        $target.html(html).data('shown',items.length);
        return;
      }
      appendCards($target);
      ensureFilled($target);
      requestAnimationFrame(function(){ fitTwoRows($target); });
    }

    function cardAdd($btn,postData,$card){
      // Guardamos la imagen antes de añadir: algunos side-carts hacen una
      // animación "volar al carrito" que toma la <img> real del producto y la
      // deja fuera de la tarjeta, dejándola sin foto. La restauramos si se pierde.
      var savedImg = ($card && $card.length) ? ($card.find('.crfs__cimg img').attr('src')||'') : '';
      $.post(AJAX_URL,postData,function(res){
        res=J(res); if(res.error) return;
        applyFragments(res); openSidecart(res,$btn);
        // WooCommerce agrega su enlace estándar “Ver carrito” junto al botón.
        // No añadimos un segundo botón para evitar que aparezca duplicado.
        if(savedImg){
          var restore=function(){
            var $cimg=$card.find('.crfs__cimg');
            if(!$cimg.length) return;
            var $i=$cimg.find('img');
            if(!$i.length){ $cimg.prepend('<img src="'+savedImg+'" alt="">'); }
            else if(!$i.attr('src')){ $i.attr('src',savedImg); }
          };
          setTimeout(restore,120); setTimeout(restore,450); setTimeout(restore,900);
        }
      });
    }

    var to=null;
    $input.on('input',function(){
      var q=this.value.trim();
      if(q.length<2){ $list.hide(); return; }
      clearTimeout(to); to=setTimeout(function(){ search(q); }, 180);
    });

    $input.on('keydown',function(e){
      if(e.key==='Escape'){ $list.hide(); closeModal(); }
      if(e.key==='Enter'){
        e.preventDefault();
        clearTimeout(to); // cancela la búsqueda rápida pendiente por el debounce
        $list.hide();
        closeModal();
        // Enter: abrir la página propia del plugin con solamente los productos encontrados.
        openSearchResults($input.val());
      }
    });

    // "Mostrar todo" del desplegable → abre la página propia de resultados.
    $list.on('click','.crfs__btn.show-all',function(e){
      e.preventDefault();
      var q = $.trim($input.val());
      if(q){ openSearchResults(q); }
    });

    // Cerrar el popup: botón ×, click en el fondo, o Escape
    $modal.on('click','.crfs__modal-close, .crfs__modal-backdrop',function(){ closeModal(); });
    $(document).on('keydown',function(e){ if(e.key==='Escape'){ closeModal(); } });

    $(document).on('click',function(e){
      if(!$root[0].contains(e.target) && !$list[0].contains(e.target)) $list.hide();
    });

    // También corrige cantidades escritas manualmente en el input.
    $list.add($modal).on('change blur', '.crfs__qty-input, .crfs__cqty', function(){
      crfsNormalizeQty($(this));
    });

    // Botones ± con step/min/max (en el dropdown)
    $list.on('click','.crfs__plus, .crfs__minus',function(){
      var $inp=$(this).closest('.crfs__qty').find('.crfs__qty-input');
      var step=parseFloat($inp.attr('data-step')||$inp.attr('step')||1);
      var min =parseFloat($inp.attr('data-min') ||$inp.attr('min') ||1);
      var max =parseFloat($inp.attr('data-max') ||$inp.attr('max') ||0);
      var v=crfsNormalizeQty($inp);
      min=parseFloat($inp.attr('data-min')||min||1);
      step=parseFloat($inp.attr('data-step')||step||1);

      v += $(this).hasClass('crfs__plus') ? step : -step;
      $inp.val(v);
      crfsNormalizeQty($inp);
    });

    // Mostrar opciones de variaciones (dropdown)
    $list.on('click','.crfs__show-opts',function(){ $(this).hide().siblings('.crfs__var-box').css('display','flex'); });

    // "Seleccionar opciones" (dropdown): carga las variaciones bajo demanda y
    // abre el selector aquí mismo (no va a la ficha). Así el listado carga rápido.
    $list.on('click','.crfs__load-opts',function(){
      var $btn=$(this), $item=$btn.closest('.crfs__item'), pid=$btn.data('id');
      if($btn.prop('disabled')) return;
      $btn.prop('disabled',true).text('Cargando…');
      $.post(AJAX_URL,{action:'crfs_variations',product_id:pid},function(res){
        res=J(res); var vars=(res&&res.variations)||[];
        var visible=vars.filter(function(v){ return v && String(v.name||'').trim()!==''; });
        if(!visible.length){ window.location.assign($btn.data('url')); return; }
        var opts=visible.map(function(v,idx){
          var label=crfsEscHtml(String(v.name||'').trim());
          return '<option value="'+v.id+'" '+(idx===0?'selected':'')+
                 ' data-image="'+(v.image||'')+'"'+
                 ' data-attrs="'+encodeURIComponent(JSON.stringify(v.attrs||{}))+'"'+
                 ' data-price="'+encodeURIComponent(v.price||'')+'"'+
                 ' data-tiers="'+encodeURIComponent(v.tiers||'')+'"'+
                 ' data-min="'+((v.qty_args&&v.qty_args.min)||1)+'"'+
                 ' data-step="'+((v.qty_args&&v.qty_args.step)||1)+'"'+
                 ((v.qty_args&&v.qty_args.max)?(' data-max="'+v.qty_args.max+'"'):'')+
                 '>'+label+'</option>';
        }).join('');
        var f=visible[0], fmin=(f.qty_args&&f.qty_args.min)||1, fstep=(f.qty_args&&f.qty_args.step)||1, fmax=(f.qty_args&&f.qty_args.max)||0;
        var box='<select class="crfs__select crfs__variations">'+opts+'</select>'+
                '<div class="crfs__qty"><button class="crfs__qty-btn crfs__minus" type="button">−</button>'+
                '<input class="crfs__qty-input" type="number" value="'+fmin+'" min="'+fmin+'" step="'+fstep+'"'+(fmax?(' max="'+fmax+'"'):'')+' data-min="'+fmin+'" data-step="'+fstep+'"'+(fmax?(' data-max="'+fmax+'"'):'')+'/>'+
                '<button class="crfs__qty-btn crfs__plus" type="button">+</button></div>'+
                '<button type="button" class="crfs__btn crfs__add-variable" data-parent="'+pid+'">Añadir</button>';
        var $box=$item.find('.crfs__var-box').html(box).css('display','flex');
        $btn.remove();
        $box.find('.crfs__variations').trigger('change'); // fija precio/tramos/cantidad de la 1ª
      }).fail(function(){ window.location.assign($btn.data('url')); });
    });

    // Cambio de variación (dropdown)
    $list.on('change','.crfs__variations',function(){
      var $item=$(this).closest('.crfs__item');
      var opt=this.options[this.selectedIndex];

      // Imagen
      var img = opt.getAttribute('data-image') || '';
      if(img){ $item.find('.crfs__thumb img').attr('src',img); }

      // Precio (HTML) → bloque .crfs__price
      var priceRaw = opt.getAttribute('data-price') || '';
      var price = '';
      try { price = decodeURIComponent(priceRaw); } catch(e){ price = ''; }
      if(price){ $item.find('.crfs__price').html('<strong>'+price+'</strong>'); }

      // Tiers HTML de la variación seleccionada
      var tiersRaw = opt.getAttribute('data-tiers') || '';
      var tiersHTML = '';
      try { tiersHTML = decodeURIComponent(tiersRaw); } catch(e){ tiersHTML = ''; }
      if ($item.find('.crfs__tiers').length){
        $item.find('.crfs__tiers').html(tiersHTML);
      } else if (tiersHTML){
        $item.find('.crfs__main').append('<div class="crfs__tiers">'+tiersHTML+'</div>');
      }

      // min/step/max del input de cantidad
      var min = parseFloat(opt.getAttribute('data-min')||'1') || 1;
      var step= parseFloat(opt.getAttribute('data-step')||'1')|| 1;
      var max = parseFloat(opt.getAttribute('data-max')||'0') || 0;

      var $inp=$item.find('.crfs__var-box .crfs__qty-input');
      $inp.attr({'min':min,'step':step,'data-min':min,'data-step':step});
      if(max>0){ $inp.attr({'max':max,'data-max':max}); } else { $inp.removeAttr('max').removeAttr('data-max'); }

      $inp.val(min);
      crfsNormalizeQty($inp);
    });

    // Añadir (simple) desde dropdown
    $list.on('click','.crfs__add-simple',function(){
      var $item=$(this).closest('.crfs__item');
      var qty=crfsNormalizeQty($item.find('.crfs__qty-input'));
      var id=$(this).data('id');
      addSimple($(this),id,qty,$item);
    });

    // Añadir (variable) desde dropdown
    $list.on('click','.crfs__add-variable',function(e){
      e.preventDefault();
      var $box=$(this).closest('.crfs__var-box');
      var $item=$(this).closest('.crfs__item');
      var sel=$box.find('.crfs__variations')[0]; if(!sel||!sel.value){ return; }
      var qty=crfsNormalizeQty($box.find('.crfs__qty-input'));
      var parent=$(this).data('parent');

      var opt=sel.options[sel.selectedIndex],attrs={};
      try{ attrs=JSON.parse(decodeURIComponent(opt.getAttribute('data-attrs')||'%7B%7D')); }catch(e){ attrs={}; }

      addVariable($(this),parent,sel.value,attrs,qty,$item);
    });

    /* ===== Handlers de las tarjetas del popup (modal) ===== */

    // Stepper ± de la tarjeta
    $modal.on('click','.crfs__cplus, .crfs__cminus',function(){
      var $inp=$(this).closest('.crfs__cstep').find('.crfs__cqty');
      var step=parseFloat($inp.attr('data-step')||1);
      var min =parseFloat($inp.attr('data-min')||1);
      var max =parseFloat($inp.attr('data-max')||0);
      var v=crfsNormalizeQty($inp);
      step=parseFloat($inp.attr('data-step')||step||1);
      v += $(this).hasClass('crfs__cplus') ? step : -step;
      $inp.val(v);
      crfsNormalizeQty($inp);
    });

    $modal.on('click','.crfs__ctier',function(){
      var $card=$(this).closest('.crfs__card');
      $card.find('.crfs__ctier').removeClass('on');
      $(this).addClass('on');
      var qty=parseFloat($(this).attr('data-qty')||'0');
      if(qty>0){ var $q=$card.find('.crfs__cqty'); $q.val(qty); crfsNormalizeQty($q); }
    });

    $modal.on('click','.crfs__sw',function(){
      var $card=$(this).closest('.crfs__card');
      $card.find('.crfs__sw').removeClass('selected');
      $(this).addClass('selected');
      var map={}; try{ map=JSON.parse(decodeURIComponent($card.attr('data-crfs-vars')||'%7B%7D')); }catch(e){ map={}; }
      var info=map[$(this).data('id')];
      if(!info) return;
      // Al elegir una opción se habilita el botón Añadir (como en la tienda).
      $card.find('.crfs__cadd-sw').prop('disabled',false);
      $card.find('.crfs__ctiers').html(tierRows(info.min||1, info.price, info.tiers));
      if(info.image){ $card.find('.crfs__cimg img').attr('src',info.image); }
      var min=info.min||1, step=info.step||1, max=info.max||0;
      var $inp=$card.find('.crfs__cqty');
      $inp.attr({'min':min,'step':step,'data-min':min,'data-step':step});
      if(max>0){ $inp.attr({'max':max,'data-max':max}); } else { $inp.removeAttr('max').removeAttr('data-max'); }
      $inp.val(min); crfsNormalizeQty($inp);
    });

    $modal.on('click','.crfs__cadd-simple',function(){
      var $card=$(this).closest('.crfs__card');
      var qty=crfsNormalizeQty($card.find('.crfs__cqty'));
      cardAdd($(this),{action:'crfs_add_to_cart',product_id:$(this).data('id'),quantity:qty},$card);
    });

    $modal.on('click','.crfs__cadd-sw',function(){
      var $card=$(this).closest('.crfs__card');
      var $sel=$card.find('.crfs__sw.selected').first();
      if(!$sel.length){ return; }
      var map={}; try{ map=JSON.parse(decodeURIComponent($card.attr('data-crfs-vars')||'%7B%7D')); }catch(e){ map={}; }
      var info=map[$sel.data('id')]||{};
      var qty=crfsNormalizeQty($card.find('.crfs__cqty'));
      cardAdd($(this),{action:'crfs_add_to_cart',product_id:$(this).data('parent'),variation_id:$sel.data('id'),quantity:qty,attributes:info.attrs||{}},$card);
    });

    $modal.on('click','.crfs__cview',function(){ openFloatingCart(); });

    // Carga infinita: al acercarse al final del scroll, cargar el siguiente bloque
    $modalGrid.on('scroll', function(){
      var el=this;
      if(el.scrollTop + el.clientHeight >= el.scrollHeight - 90){ appendCards($modalGrid); }
    });

  });
})(jQuery);
</script>
<?php
    }
}
CR_Fast_Search_Final::instance();
