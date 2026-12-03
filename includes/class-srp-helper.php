<?php
/**
 * Clase auxiliar con utilidades comunes.
 *
 * @package SaleRestrictionPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SRP_Helper {

	/**
	 * Retorna la lista de taxonomías de marcas reconocidas/soportadas.
	 *
	 * @return array
	 */
	public static function get_brand_taxonomies() {
		$taxonomies = array(
			'pwb-brand',           // Perfect Brands for WooCommerce
			'product_brand',       // WooCommerce Brands oficial
			'yith_product_brand',  // YITH WooCommerce Brands
			'brand',               // Themes (Woodmart, Flatsome, Astra, etc.)
			'marca',               // Temas en español
			'pa_marca',            // Atributo estándar de WooCommerce "Marca"
			'pa_brand',            // Atributo estándar de WooCommerce "Brand"
			'pa_marcas',
		);

		if ( function_exists( 'get_object_taxonomies' ) ) {
			$product_taxes = get_object_taxonomies( 'product' );
			if ( is_array( $product_taxes ) ) {
				foreach ( $product_taxes as $tax ) {
					if ( false !== stripos( $tax, 'brand' ) || false !== stripos( $tax, 'marca' ) ) {
						$taxonomies[] = $tax;
					}
				}
			}
		}

		return array_unique( (array) apply_filters( 'srp_brand_taxonomies', $taxonomies ) );
	}

	/**
	 * Obtener los modos de restricción disponibles.
	 *
	 * @return array
	 */
	public static function get_restriction_modes() {
		return array(
			'none'       => __( 'Sin restricciones (Heredar / Permitir todo)', 'sale-restriction-pro' ),
			'block'      => __( 'Bloquear en estos países', 'sale-restriction-pro' ),
			'allow_only' => __( 'Permitir solo en estos países', 'sale-restriction-pro' ),
		);
	}

	/**
	 * Obtener el listado de países según la configuración:
	 * 'all' => Todos los países del mundo (~250)
	 * 'wc_allowed' => Ceñirse a los países de venta configurados en WooCommerce (Ajustes -> Ubicaciones de venta)
	 *
	 * @return array
	 */
	public static function get_countries() {
		if ( ! function_exists( 'WC' ) || ! WC()->countries ) {
			return array();
		}

		$scope = get_option( 'srp_countries_scope', 'all' );

		if ( 'wc_allowed' === $scope && method_exists( WC()->countries, 'get_allowed_countries' ) ) {
			$allowed = WC()->countries->get_allowed_countries();
			if ( ! empty( $allowed ) && is_array( $allowed ) ) {
				return $allowed;
			}
		}

		return WC()->countries->get_countries();
	}

	/**
	 * Obtener el nombre legible de un país dado su código ISO2.
	 *
	 * @param string $country_code Código de 2 letras (ej: ES).
	 * @return string
	 */
	public static function get_country_name( $country_code ) {
		$country_code = strtoupper( trim( $country_code ) );
		if ( function_exists( 'WC' ) && WC()->countries ) {
			$all = WC()->countries->get_countries();
			if ( isset( $all[ $country_code ] ) ) {
				return $all[ $country_code ];
			}
		}
		return $country_code;
	}

	/**
	 * Obtener la unidad de peso configurada en WooCommerce.
	 *
	 * @return string
	 */
	public static function get_weight_unit() {
		return function_exists( 'get_option' ) ? get_option( 'woocommerce_weight_unit', 'kg' ) : 'kg';
	}

	/**
	 * Obtener la unidad de dimensión configurada en WooCommerce.
	 *
	 * @return string
	 */
	public static function get_dimension_unit() {
		return function_exists( 'get_option' ) ? get_option( 'woocommerce_dimension_unit', 'cm' ) : 'cm';
	}

	/**
	 * Sanitizar un array de códigos de países.
	 *
	 * @param mixed $countries
	 * @return array
	 */
	public static function sanitize_country_array( $countries ) {
		if ( ! is_array( $countries ) ) {
			return array();
		}

		$sanitized = array();
		foreach ( $countries as $code ) {
			$clean = strtoupper( sanitize_text_field( $code ) );
			if ( preg_match( '/^[A-Z]{2}$/', $clean ) ) {
				$sanitized[] = $clean;
			}
		}

		return array_unique( $sanitized );
	}

	/**
	 * Formatea la etiqueta legible de un producto incluyendo su SKU (si existe) e ID.
	 *
	 * @param int|WC_Product $product Objeto producto o ID.
	 * @return string
	 */
	public static function format_product_label( $product ) {
		if ( is_numeric( $product ) && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( absint( $product ) );
		}

		if ( ! $product || ! is_object( $product ) || ! method_exists( $product, 'get_name' ) ) {
			return '';
		}

		$id   = $product->get_id();
		$name = $product->get_name();
		$sku  = method_exists( $product, 'get_sku' ) ? trim( (string) $product->get_sku() ) : '';

		if ( '' !== $sku ) {
			return sprintf( '%s [SKU: %s] (ID: %d)', $name, $sku, $id );
		}

		return sprintf( '%s (ID: %d)', $name, $id );
	}
}
