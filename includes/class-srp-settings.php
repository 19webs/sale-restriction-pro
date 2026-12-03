<?php
/**
 * Registro de la Página de Ajustes de WooCommerce.
 * Interfaz de Opciones Globales (Masa y Volumen por País).
 *
 * @package SaleRestrictionPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Clase que gestiona el registro de la página de ajustes.
 */
class SRP_Settings {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_filter( 'woocommerce_get_settings_pages', array( $this, 'add_settings_page' ) );
	}

	/**
	 * Añadir la pestaña a las páginas de ajustes de WooCommerce.
	 *
	 * @param array $settings
	 * @return array
	 */
	public function add_settings_page( $settings ) {
		// Asegurar que la clase base de WooCommerce esté cargada.
		if ( ! class_exists( 'WC_Settings_Page' ) ) {
			if ( defined( 'WC_ABSPATH' ) && file_exists( WC_ABSPATH . 'includes/admin/settings/class-wc-settings-page.php' ) ) {
				include_once WC_ABSPATH . 'includes/admin/settings/class-wc-settings-page.php';
			} elseif ( defined( 'WC_PLUGIN_FILE' ) ) {
				$wc_path = plugin_dir_path( WC_PLUGIN_FILE ) . 'includes/admin/settings/class-wc-settings-page.php';
				if ( file_exists( $wc_path ) ) {
					include_once $wc_path;
				}
			}
		}

		if ( class_exists( 'WC_Settings_Page' ) ) {
			require_once SRP_PLUGIN_DIR . 'includes/class-srp-settings-page.php';
			$settings[] = new WC_Settings_Sale_Restrictions();
		}

		return $settings;
	}
}
