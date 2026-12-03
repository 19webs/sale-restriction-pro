<?php
/**
 * Plugin Name: Sale Restriction Pro
 * Plugin URI:  https://github.com/woocommerce/sale-restriction-pro
 * Description: Sistema centralizado de reglas de restricción de venta por país (Producto > Marca > Categoría > Etiquetas), visibilidad de catálogo, pasarelas de pago y límites físicos para WooCommerce.
 * Version:     1.2.3
 * Author:      Sale Restriction Pro Team
 * Author URI:  https://woocommerce.com
 * Text Domain: sale-restriction-pro
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * WC requires at least: 7.0
 * WC tested up to: 9.3
 *
 * @package SaleRestrictionPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Constantes del plugin.
define( 'SRP_VERSION', '1.2.3' );
define( 'SRP_PLUGIN_FILE', __FILE__ );
define( 'SRP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SRP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SRP_TEXT_DOMAIN', 'sale-restriction-pro' );

/**
 * Declaración de compatibilidad con HPOS (High-Performance Order Storage).
 */
add_action( 'before_woocommerce_init', function() {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
			'custom_order_tables',
			__FILE__,
			true
		);
	}
} );

/**
 * Clase principal del Plugin (Singleton).
 */
final class Sale_Restriction_Pro {

	/**
	 * Instancia única de la clase.
	 *
	 * @var Sale_Restriction_Pro|null
	 */
	private static $instance = null;

	/**
	 * Instancia del modelo de reglas.
	 *
	 * @var SRP_Rule|null
	 */
	public $rule_model = null;

	/**
	 * Instancia del evaluador de restricciones.
	 *
	 * @var SRP_Evaluator|null
	 */
	public $evaluator = null;

	/**
	 * Instancia del validador de carrito y checkout.
	 *
	 * @var SRP_Cart_Validator|null
	 */
	public $cart_validator = null;

	/**
	 * Instancia del gestor de visibilidad del catálogo.
	 *
	 * @var SRP_Catalog_Visibility|null
	 */
	public $catalog_visibility = null;

	/**
	 * Instancia del gestor de pasarelas de pago por país.
	 *
	 * @var SRP_Payment_Gateways|null
	 */
	public $payment_gateways = null;

	/**
	 * Instancia del gestor de contacto (email y WhatsApp).
	 *
	 * @var SRP_Contact|null
	 */
	public $contact = null;

	/**
	 * Obtener instancia Singleton.
	 *
	 * @return Sale_Restriction_Pro
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor privado.
	 */
	private function __construct() {
		add_action( 'plugins_loaded', array( $this, 'init' ), 20 );
	}

	/**
	 * Inicialización del plugin tras cargar dependencias.
	 */
	public function init() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'woocommerce_missing_notice' ) );
			return;
		}

		$this->load_dependencies();
		$this->init_components();
		$this->register_assets();
		add_action( 'admin_bar_menu', array( $this, 'add_admin_bar_country_switcher' ), 100 );
		add_action( 'wp_footer', array( $this, 'render_frontend_admin_test_bar' ), 999 );
	}

	/**
	 * Cargar archivos modulares.
	 */
	private function load_dependencies() {
		require_once SRP_PLUGIN_DIR . 'includes/class-srp-helper.php';
		require_once SRP_PLUGIN_DIR . 'includes/class-srp-geolocation.php';
		require_once SRP_PLUGIN_DIR . 'includes/class-srp-rule.php';
		require_once SRP_PLUGIN_DIR . 'includes/class-srp-evaluator.php';
		require_once SRP_PLUGIN_DIR . 'includes/class-srp-contact.php';
		require_once SRP_PLUGIN_DIR . 'includes/class-srp-catalog-visibility.php';
		require_once SRP_PLUGIN_DIR . 'includes/class-srp-cart-validator.php';
		require_once SRP_PLUGIN_DIR . 'includes/class-srp-payment-gateways.php';
		require_once SRP_PLUGIN_DIR . 'includes/class-srp-country-explorer.php';
		require_once SRP_PLUGIN_DIR . 'includes/class-srp-rule-form.php';
		require_once SRP_PLUGIN_DIR . 'includes/class-srp-rules-table.php';
		require_once SRP_PLUGIN_DIR . 'includes/class-srp-admin-menu.php';
		require_once SRP_PLUGIN_DIR . 'includes/class-srp-product-meta.php';
		require_once SRP_PLUGIN_DIR . 'includes/class-srp-settings.php';
		require_once SRP_PLUGIN_DIR . 'includes/class-srp-updater.php';
	}

	/**
	 * Inicializar componentes del plugin.
	 */
	private function init_components() {
		$this->rule_model         = new SRP_Rule();
		$this->evaluator          = new SRP_Evaluator();
		$this->contact            = new SRP_Contact();
		$this->cart_validator     = new SRP_Cart_Validator( $this->evaluator );
		$this->catalog_visibility = new SRP_Catalog_Visibility( $this->evaluator );
		$this->payment_gateways   = new SRP_Payment_Gateways();
		SRP_Updater::get_instance();

		if ( is_admin() ) {
			new SRP_Admin_Menu();
			new SRP_Product_Meta();
			new SRP_Settings();
		}
	}

	/**
	 * Registrar estilos y scripts del plugin (admin y frontend).
	 */
	private function register_assets() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );
	}

	/**
	 * Encolar scripts y estilos en el frontend (tienda, productos).
	 */
	public function enqueue_frontend_assets() {
		wp_enqueue_style(
			'srp-frontend-css',
			SRP_PLUGIN_URL . 'assets/css/srp-frontend.css',
			array(),
			SRP_VERSION
		);

		wp_enqueue_script(
			'srp-frontend-js',
			SRP_PLUGIN_URL . 'assets/js/srp-frontend.js',
			array( 'jquery' ),
			SRP_VERSION,
			true
		);

		wp_localize_script(
			'srp-frontend-js',
			'srp_vars',
			array(
				'ajax_url'     => admin_url( 'admin-ajax.php' ),
				'sending_text' => __( 'Enviando consulta...', 'sale-restriction-pro' ),
			)
		);
	}

	/**
	 * Encolar scripts y estilos según la pantalla de administración.
	 *
	 * @param string $hook_suffix Sufijo de la página actual.
	 */
	public function enqueue_admin_assets( $hook_suffix ) {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}

		// Estilos generales del admin para SRP.
		wp_enqueue_style(
			'srp-admin-css',
			SRP_PLUGIN_URL . 'assets/css/srp-admin.css',
			array(),
			SRP_VERSION
		);

		// Pantallas de Producto (Añadir / Editar).
		if ( 'product' === $screen->post_type && in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			wp_enqueue_script(
				'srp-admin-product',
				SRP_PLUGIN_URL . 'assets/js/srp-admin-product.js',
				array( 'jquery', 'select2' ),
				SRP_VERSION,
				true
			);
		}

		// Pantallas del Menú de Sale Restriction Pro o Pestaña de Ajustes de WooCommerce
		$is_srp_menu = ( false !== strpos( $screen->id, 'sale-restriction-pro' ) );
		$is_wc_tab   = ( 'woocommerce_page_wc-settings' === $screen->id && isset( $_GET['tab'] ) && 'sale_restrictions' === $_GET['tab'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( $is_srp_menu || $is_wc_tab ) {
			wp_enqueue_style( 'woocommerce_admin_styles' );
			wp_enqueue_script( 'wc-enhanced-select' );

			wp_enqueue_script(
				'srp-admin-settings',
				SRP_PLUGIN_URL . 'assets/js/srp-admin-settings.js',
				array( 'jquery', 'wc-enhanced-select' ),
				SRP_VERSION,
				true
			);

			wp_localize_script(
				'srp-admin-settings',
				'srpSettingsData',
				array(
					'countries'              => SRP_Helper::get_countries(),
					'ajax_url'               => admin_url( 'admin-ajax.php' ),
					'search_nonce'           => wp_create_nonce( 'srp_search_products_nonce' ),
					'updater_nonce'          => wp_create_nonce( 'srp_updater_nonce' ),
					'i18n_select'            => __( 'Selecciona un país...', 'sale-restriction-pro' ),
					'i18n_confirm'           => __( '¿Estás seguro de que deseas eliminar este límite de país?', 'sale-restriction-pro' ),
					'i18n_searching'         => __( 'Buscando por nombre, SKU o ID...', 'sale-restriction-pro' ),
					'i18n_no_results'        => __( 'No se encontraron productos', 'sale-restriction-pro' ),
					'i18n_checking_update'   => __( 'Comprobando...', 'sale-restriction-pro' ),
					'i18n_check_again'       => __( 'Comprobar versión', 'sale-restriction-pro' ),
					'i18n_update_now'        => __( 'Actualizar ahora', 'sale-restriction-pro' ),
				)
			);
		}
	}

	/**
	 * Añade un menú desplegable en la barra superior de administración de WordPress (Admin Bar)
	 * para visualizar el país detectado en tiempo real y permitir pruebas y simulaciones en 1 clic.
	 *
	 * @param WP_Admin_Bar $wp_admin_bar
	 */
	public function add_admin_bar_country_switcher( $wp_admin_bar ) {
		if ( ! is_object( $wp_admin_bar ) || ! method_exists( $wp_admin_bar, 'add_node' ) ) {
			return;
		}

		if ( function_exists( 'is_admin_bar_showing' ) && ! is_admin_bar_showing() ) {
			return;
		}

		if ( ! function_exists( 'current_user_can' ) || ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) ) {
			return;
		}

		$current_country = SRP_Geolocation::get_customer_country();
		$country_name    = SRP_Helper::get_country_name( $current_country );
		$is_simulated    = isset( $_COOKIE['srp_simulated_country'] ) || isset( $_GET['srp_country'] );
		$client_ip       = SRP_Geolocation::get_client_ip();

		$node_title = sprintf(
			'Restricción País: %s (%s)',
			esc_html( $country_name ),
			esc_html( $current_country )
		);

		if ( $is_simulated ) {
			$node_title .= ' <span style="background: #eab308; color: #000; padding: 1px 6px; border-radius: 3px; font-size: 10px; font-weight: bold; margin-left: 5px;">SIMULADO</span>';
		}

		$wp_admin_bar->add_node( array(
			'id'    => 'srp_country_switcher',
			'title' => $node_title,
			'href'  => admin_url( 'admin.php?page=sale-restriction-pro&tab=explorer&country=' . $current_country ),
		) );

		// Enlace actual limpio sin parámetro srp_country
		$current_url = function_exists( 'remove_query_arg' ) ? remove_query_arg( 'srp_country' ) : '';

		$wp_admin_bar->add_node( array(
			'parent' => 'srp_country_switcher',
			'id'     => 'srp_info_ip',
			'title'  => sprintf( __( 'IP Detectada: %s', 'sale-restriction-pro' ), esc_html( $client_ip ) ),
			'href'   => false,
		) );

		$wp_admin_bar->add_node( array(
			'parent' => 'srp_country_switcher',
			'id'     => 'srp_info_source',
			'title'  => sprintf( __( 'Detección: %s', 'sale-restriction-pro' ), esc_html( SRP_Geolocation::get_detection_source() ) ),
			'href'   => false,
		) );

		$test_countries = array(
			'DE' => __( 'Probar como Alemania (DE)', 'sale-restriction-pro' ),
			'ES' => __( 'Probar como España (ES)', 'sale-restriction-pro' ),
			'PT' => __( 'Probar como Portugal (PT)', 'sale-restriction-pro' ),
			'IT' => __( 'Probar como Italia (IT)', 'sale-restriction-pro' ),
			'FR' => __( 'Probar como Francia (FR)', 'sale-restriction-pro' ),
			'US' => __( 'Probar como EE.UU. (US)', 'sale-restriction-pro' ),
		);

		foreach ( $test_countries as $code => $label ) {
			$wp_admin_bar->add_node( array(
				'parent' => 'srp_country_switcher',
				'id'     => 'srp_sim_' . strtolower( $code ),
				'title'  => ( $code === $current_country ? '✓ ' : '' ) . $label,
				'href'   => function_exists( 'add_query_arg' ) ? add_query_arg( 'srp_country', $code, $current_url ) : '?srp_country=' . $code,
			) );
		}

		if ( $is_simulated ) {
			$wp_admin_bar->add_node( array(
				'parent' => 'srp_country_switcher',
				'id'     => 'srp_sim_clear',
				'title'  => '✕ ' . __( 'Restablecer a Detección Real por IP/VPN', 'sale-restriction-pro' ),
				'href'   => function_exists( 'add_query_arg' ) ? add_query_arg( 'srp_country', 'CLEAR', $current_url ) : '?srp_country=CLEAR',
			) );
		}
	}

	/**
	 * Muestra una barra flotante de pruebas exclusiva para administradores en el frontend.
	 */
	public function render_frontend_admin_test_bar() {
		if ( is_admin() ) {
			return;
		}

		if ( ! function_exists( 'current_user_can' ) || ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) ) {
			return;
		}

		$current_country = SRP_Geolocation::get_customer_country();
		$country_name    = SRP_Helper::get_country_name( $current_country );
		$source          = SRP_Geolocation::get_detection_source();
		$is_simulated    = isset( $_COOKIE['srp_simulated_country'] ) || isset( $_GET['srp_country'] );
		$current_url     = function_exists( 'remove_query_arg' ) ? remove_query_arg( 'srp_country' ) : '';

		$test_countries = array(
			'DE' => 'DE (Alemania)',
			'ES' => 'ES (España)',
			'PT' => 'PT (Portugal)',
			'IT' => 'IT (Italia)',
			'FR' => 'FR (Francia)',
			'US' => 'US (EE.UU.)',
		);
		?>
		<div id="srp-frontend-test-bar" style="position: fixed; bottom: 0; left: 0; right: 0; background: #0f172a; color: #f8fafc; padding: 10px 18px; z-index: 9999999; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; font-size: 13px; display: flex; align-items: center; justify-content: space-between; box-shadow: 0 -4px 15px rgba(0,0,0,0.25); border-top: 2px solid #38bdf8; flex-wrap: wrap; gap: 12px;">
			<div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
				<strong style="color: #38bdf8; font-weight: 700; font-size: 13px;">SRP MODO PRUEBAS:</strong>
				<span>País Activo: <strong style="color: #4ade80; font-size: 14px; background: rgba(74, 222, 128, 0.15); padding: 2px 8px; border-radius: 4px;"><?php echo esc_html( $country_name ); ?> (<?php echo esc_html( $current_country ); ?>)</strong></span>
				<span style="color: #38bdf8; font-size: 11px; background: rgba(56, 189, 248, 0.1); padding: 2px 6px; border-radius: 3px;">IP: <?php echo esc_html( SRP_Geolocation::get_client_ip() ); ?></span>
				<span style="color: #94a3b8; font-size: 11px;">(<?php echo esc_html( $source ); ?>)</span>
			</div>
			<div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
				<span style="font-size: 12px; color: #cbd5e1;">Simular país en esta tienda:</span>
				<?php foreach ( $test_countries as $code => $lbl ) : ?>
					<a href="<?php echo esc_url( function_exists( 'add_query_arg' ) ? add_query_arg( 'srp_country', $code, $current_url ) : '?srp_country=' . $code ); ?>" style="display: inline-block; padding: 4px 10px; font-size: 12px; font-weight: 600; text-decoration: none; border-radius: 4px; <?php echo ( $code === $current_country ) ? 'background: #38bdf8; color: #0f172a;' : 'background: #334155; color: #f8fafc;'; ?> border: 1px solid <?php echo ( $code === $current_country ) ? '#38bdf8' : '#475569'; ?>;">
						<?php echo ( $code === $current_country ) ? '✓ ' : ''; ?><?php echo esc_html( $code ); ?>
					</a>
				<?php endforeach; ?>
				<?php if ( $is_simulated ) : ?>
					<a href="<?php echo esc_url( function_exists( 'add_query_arg' ) ? add_query_arg( 'srp_country', 'CLEAR', $current_url ) : '?srp_country=CLEAR' ); ?>" style="display: inline-block; padding: 4px 10px; font-size: 12px; font-weight: 600; text-decoration: none; border-radius: 4px; background: #dc2626; color: #fff; border: 1px solid #ef4444;">
						✕ <?php esc_html_e( 'Quitar Simulación (Detección Real)', 'sale-restriction-pro' ); ?>
					</a>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Aviso de administración si WooCommerce no está activo.
	 */
	public function woocommerce_missing_notice() {
		echo '<div class="error"><p>';
		printf(
			/* translators: %s: Plugin Name */
			esc_html__( '%s requiere que WooCommerce esté instalado y activo.', 'sale-restriction-pro' ),
			'<strong>Sale Restriction Pro</strong>'
		);
		echo '</p></div>';
	}
}

/**
 * Función principal para acceder a la instancia del plugin.
 *
 * @return Sale_Restriction_Pro
 */
function srp_pro() {
	return Sale_Restriction_Pro::get_instance();
}

// Iniciar plugin.
srp_pro();
