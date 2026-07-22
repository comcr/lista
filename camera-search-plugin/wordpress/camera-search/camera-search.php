<?php
/**
 * Plugin Name:       Camera Search para WooCommerce
 * Plugin URI:        https://github.com/comcr/lista
 * Description:        Botón para buscar productos apuntando la cámara del celular. Lee códigos de barras/QR (busca por SKU) y, opcionalmente, reconoce productos por imagen con IA.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Camera Search
 * License:           MIT
 * Text Domain:       camera-search
 *
 * @package CameraSearch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Sin acceso directo.
}

define( 'CAMERA_SEARCH_VERSION', '1.0.0' );
define( 'CAMERA_SEARCH_URL', plugin_dir_url( __FILE__ ) );
define( 'CAMERA_SEARCH_PATH', plugin_dir_path( __FILE__ ) );

/**
 * Valores de configuración con sus predeterminados.
 */
function camera_search_get_options() {
	$defaults = array(
		'mode'          => 'auto',   // auto | barcode | vision
		'enable_vision' => 0,
		'sku_lookup'    => 1,        // resolver códigos a producto por SKU
		'api_key'       => '',
		'facing_mode'   => 'environment',
	);
	$saved = get_option( 'camera_search_options', array() );
	return wp_parse_args( $saved, $defaults );
}

/* -------------------------------------------------------------------------
 * Frontend: cargar assets e inyectar la configuración.
 * ---------------------------------------------------------------------- */

add_action( 'wp_enqueue_scripts', 'camera_search_enqueue_assets' );
function camera_search_enqueue_assets() {
	$opt = camera_search_get_options();

	wp_enqueue_style(
		'camera-search',
		CAMERA_SEARCH_URL . 'assets/camera-search.css',
		array(),
		CAMERA_SEARCH_VERSION
	);

	wp_enqueue_script(
		'camera-search',
		CAMERA_SEARCH_URL . 'assets/camera-search.js',
		array(),
		CAMERA_SEARCH_VERSION,
		true
	);

	// Búsqueda de productos de WooCommerce (si no está activo, búsqueda normal).
	$search_base = home_url( '/?s={query}' );
	if ( class_exists( 'WooCommerce' ) ) {
		$search_base = home_url( '/?s={query}&post_type=product' );
	}

	$config = array(
		'mode'          => $opt['mode'],
		'facingMode'    => $opt['facing_mode'],
		'searchUrl'     => $search_base,
		'skuLookup'     => (bool) $opt['sku_lookup'] && class_exists( 'WooCommerce' ),
		'visionEnabled' => (bool) $opt['enable_vision'] && ! empty( $opt['api_key'] ),
		'restVision'    => esc_url_raw( rest_url( 'camera-search/v1/vision' ) ),
		'restLookup'    => esc_url_raw( rest_url( 'camera-search/v1/lookup' ) ),
	);

	// El endpoint de visión solo se pasa si está habilitado.
	$vision_endpoint = $config['visionEnabled'] ? $config['restVision'] : '';

	$inline = 'document.addEventListener("DOMContentLoaded", function () {'
		. 'var CS_CFG = ' . wp_json_encode( $config ) . ';'
		. 'CameraSearch.init({'
		. '  mode: CS_CFG.mode,'
		. '  facingMode: CS_CFG.facingMode,'
		. '  visionEndpoint: ' . wp_json_encode( $vision_endpoint ) . ','
		. '  onResult: function (query, meta) {'
		. '    if (meta.source === "barcode" && CS_CFG.skuLookup) {'
		. '      fetch(CS_CFG.restLookup + "?code=" + encodeURIComponent(query))'
		. '        .then(function (r) { return r.json(); })'
		. '        .then(function (d) {'
		. '          if (d && d.url) { window.location.href = d.url; }'
		. '          else { window.location.href = CS_CFG.searchUrl.replace("{query}", encodeURIComponent(query)); }'
		. '        })'
		. '        .catch(function () {'
		. '          window.location.href = CS_CFG.searchUrl.replace("{query}", encodeURIComponent(query));'
		. '        });'
		. '      return;'
		. '    }'
		. '    window.location.href = CS_CFG.searchUrl.replace("{query}", encodeURIComponent(query));'
		. '  }'
		. '});'
		. '});';

	wp_add_inline_script( 'camera-search', $inline );
}

/* -------------------------------------------------------------------------
 * REST API: resolver un código de barras/SKU a un producto de WooCommerce.
 * ---------------------------------------------------------------------- */

add_action( 'rest_api_init', 'camera_search_register_routes' );
function camera_search_register_routes() {
	register_rest_route( 'camera-search/v1', '/lookup', array(
		'methods'             => 'GET',
		'callback'            => 'camera_search_lookup',
		'permission_callback' => '__return_true',
		'args'                => array(
			'code' => array( 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ),
		),
	) );

	register_rest_route( 'camera-search/v1', '/vision', array(
		'methods'             => 'POST',
		'callback'            => 'camera_search_vision',
		'permission_callback' => '__return_true',
	) );
}

/**
 * Busca un producto por SKU y devuelve su URL.
 */
function camera_search_lookup( WP_REST_Request $request ) {
	$code = trim( $request->get_param( 'code' ) );
	if ( '' === $code || ! function_exists( 'wc_get_product_id_by_sku' ) ) {
		return new WP_REST_Response( array( 'url' => null ), 200 );
	}

	$product_id = wc_get_product_id_by_sku( $code );
	if ( ! $product_id ) {
		return new WP_REST_Response( array( 'url' => null ), 200 );
	}

	return new WP_REST_Response( array( 'url' => get_permalink( $product_id ) ), 200 );
}

/**
 * Recibe una imagen, la envía a la API de visión de Claude y devuelve un
 * término de búsqueda. La clave de API vive solo en el servidor.
 */
function camera_search_vision( WP_REST_Request $request ) {
	$opt = camera_search_get_options();

	if ( empty( $opt['enable_vision'] ) || empty( $opt['api_key'] ) ) {
		return new WP_REST_Response( array( 'error' => 'Visión no habilitada' ), 400 );
	}

	$files = $request->get_file_params();
	if ( empty( $files['image']['tmp_name'] ) ) {
		return new WP_REST_Response( array( 'error' => 'Falta la imagen' ), 400 );
	}

	$bytes = file_get_contents( $files['image']['tmp_name'] );
	if ( false === $bytes ) {
		return new WP_REST_Response( array( 'error' => 'No se pudo leer la imagen' ), 400 );
	}

	$media_type = ! empty( $files['image']['type'] ) ? $files['image']['type'] : 'image/jpeg';
	$base64     = base64_encode( $bytes );

	$body = array(
		'model'      => 'claude-opus-4-8',
		'max_tokens' => 60,
		'messages'   => array(
			array(
				'role'    => 'user',
				'content' => array(
					array(
						'type'   => 'image',
						'source' => array(
							'type'       => 'base64',
							'media_type' => $media_type,
							'data'       => $base64,
						),
					),
					array(
						'type' => 'text',
						'text' => 'Identifica el producto principal de la imagen y responde ÚNICAMENTE '
							. 'con un término de búsqueda corto (2 a 5 palabras) para buscarlo en una tienda, '
							. 'sin explicaciones ni comillas.',
					),
				),
			),
		),
	);

	$response = wp_remote_post( 'https://api.anthropic.com/v1/messages', array(
		'timeout' => 30,
		'headers' => array(
			'content-type'      => 'application/json',
			'x-api-key'         => $opt['api_key'],
			'anthropic-version' => '2023-06-01',
		),
		'body'    => wp_json_encode( $body ),
	) );

	if ( is_wp_error( $response ) ) {
		return new WP_REST_Response( array( 'error' => 'Error de conexión con la IA' ), 502 );
	}

	$data  = json_decode( wp_remote_retrieve_body( $response ), true );
	$query = '';
	if ( ! empty( $data['content'][0]['text'] ) ) {
		$query = trim( $data['content'][0]['text'] );
	}

	if ( '' === $query ) {
		return new WP_REST_Response( array( 'error' => 'No se detectó nada' ), 200 );
	}

	return new WP_REST_Response( array( 'query' => $query ), 200 );
}

/* -------------------------------------------------------------------------
 * Panel de administración: página de ajustes.
 * ---------------------------------------------------------------------- */

add_action( 'admin_menu', 'camera_search_admin_menu' );
function camera_search_admin_menu() {
	add_options_page(
		'Camera Search',
		'Camera Search',
		'manage_options',
		'camera-search',
		'camera_search_settings_page'
	);
}

add_action( 'admin_init', 'camera_search_register_settings' );
function camera_search_register_settings() {
	register_setting( 'camera_search_group', 'camera_search_options', 'camera_search_sanitize' );
}

function camera_search_sanitize( $input ) {
	return array(
		'mode'          => in_array( $input['mode'] ?? '', array( 'auto', 'barcode', 'vision' ), true ) ? $input['mode'] : 'auto',
		'enable_vision' => empty( $input['enable_vision'] ) ? 0 : 1,
		'sku_lookup'    => empty( $input['sku_lookup'] ) ? 0 : 1,
		'api_key'       => sanitize_text_field( $input['api_key'] ?? '' ),
		'facing_mode'   => ( ( $input['facing_mode'] ?? '' ) === 'user' ) ? 'user' : 'environment',
	);
}

function camera_search_settings_page() {
	$opt = camera_search_get_options();
	?>
	<div class="wrap">
		<h1>Camera Search</h1>
		<p>Agrega un botón flotante para buscar productos con la cámara del celular. Requiere <strong>HTTPS</strong>.</p>
		<form method="post" action="options.php">
			<?php settings_fields( 'camera_search_group' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">Modo</th>
					<td>
						<select name="camera_search_options[mode]">
							<option value="auto" <?php selected( $opt['mode'], 'auto' ); ?>>Automático (códigos + imagen)</option>
							<option value="barcode" <?php selected( $opt['mode'], 'barcode' ); ?>>Solo códigos de barras / QR</option>
							<option value="vision" <?php selected( $opt['mode'], 'vision' ); ?>>Solo imagen (IA)</option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row">Buscar por SKU</th>
					<td>
						<label>
							<input type="checkbox" name="camera_search_options[sku_lookup]" value="1" <?php checked( $opt['sku_lookup'], 1 ); ?> />
							Al escanear un código, ir directo al producto que tenga ese SKU.
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row">Búsqueda por imagen (IA)</th>
					<td>
						<label>
							<input type="checkbox" name="camera_search_options[enable_vision]" value="1" <?php checked( $opt['enable_vision'], 1 ); ?> />
							Habilitar reconocimiento de productos por foto (requiere clave de API).
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row">Clave de API (Anthropic)</th>
					<td>
						<input type="password" class="regular-text" name="camera_search_options[api_key]" value="<?php echo esc_attr( $opt['api_key'] ); ?>" autocomplete="off" placeholder="sk-ant-..." />
						<p class="description">Solo se usa en el servidor, nunca se expone al navegador. Obtenla en console.anthropic.com.</p>
					</td>
				</tr>
				<tr>
					<th scope="row">Cámara</th>
					<td>
						<select name="camera_search_options[facing_mode]">
							<option value="environment" <?php selected( $opt['facing_mode'], 'environment' ); ?>>Trasera (recomendada)</option>
							<option value="user" <?php selected( $opt['facing_mode'], 'user' ); ?>>Frontal</option>
						</select>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}
