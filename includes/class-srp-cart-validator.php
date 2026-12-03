<?php
/**
 * Interceptores de Carrito y Checkout de WooCommerce.
 *
 * @package SaleRestrictionPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SRP_Cart_Validator {

	/**
	 * Instancia del evaluador.
	 *
	 * @var SRP_Evaluator
	 */
	private $evaluator;

	/**
	 * Constructor.
	 *
	 * @param SRP_Evaluator $evaluator
	 */
	public function __construct( SRP_Evaluator $evaluator ) {
		$this->evaluator = $evaluator;

		// Validación al cargar/actualizar el carrito.
		add_action( 'woocommerce_check_cart_items', array( $this, 'validate_cart_items' ) );

		// Validación formal al procesar el formulario de checkout.
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate_checkout_submission' ), 10, 2 );
	}

	/**
	 * Hook: woocommerce_check_cart_items
	 * Valida ítems y límites físicos cuando el cliente visualiza el carrito.
	 */
	public function validate_cart_items() {
		// Evitar ejecución en llamadas backend no deseadas.
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}

		if ( ! function_exists( 'WC' ) || ! WC()->customer || ! WC()->cart ) {
			return;
		}

		$customer_country = WC()->customer->get_shipping_country();
		if ( empty( $customer_country ) ) {
			$customer_country = WC()->customer->get_billing_country();
		}
		if ( empty( $customer_country ) ) {
			$customer_country = WC()->countries ? WC()->countries->get_base_country() : '';
		}

		if ( ! empty( $customer_country ) ) {
			$this->evaluate_restrictions( $customer_country );
		}
	}

	/**
	 * Hook: woocommerce_after_checkout_validation
	 * Valida las restricciones con los datos exactos enviados en el checkout.
	 *
	 * @param array    $data   Datos del formulario de checkout.
	 * @param WP_Error $errors Objeto de errores de WooCommerce.
	 */
	public function validate_checkout_submission( $data, $errors ) {
		$shipping_country = ! empty( $data['shipping_country'] ) ? $data['shipping_country'] : '';
		if ( empty( $shipping_country ) && ! empty( $data['billing_country'] ) ) {
			$shipping_country = $data['billing_country'];
		}

		if ( empty( $shipping_country ) && function_exists( 'WC' ) && WC()->customer ) {
			$shipping_country = WC()->customer->get_shipping_country();
		}

		if ( ! empty( $shipping_country ) ) {
			$this->evaluate_restrictions( $shipping_country, $errors );
		}
	}

	/**
	 * Ejecuta el análisis de restricciones geográficas y físicas sobre el carrito actual.
	 *
	 * @param string        $country       Código del país del cliente (ISO2).
	 * @param WP_Error|null $errors_object Objeto de error si proviene de checkout, o null.
	 */
	public function evaluate_restrictions( $country, $errors_object = null ) {
		$cart = WC()->cart;
		if ( ! $cart || $cart->is_empty() ) {
			return;
		}

		$total_weight = 0.0;
		$total_volume = 0.0;

		$country = strtoupper( trim( $country ) );
		$country_name = SRP_Helper::get_country_name( $country );

		foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
			if ( empty( $cart_item['data'] ) || ! is_a( $cart_item['data'], 'WC_Product' ) ) {
				continue;
			}

			/** @var WC_Product $product */
			$product    = $cart_item['data'];
			$product_id = $product->get_id();
			$quantity   = (int) $cart_item['quantity'];

			// 1. Acumulación física (Peso).
			$item_weight = (float) $product->get_weight();
			if ( $item_weight > 0 ) {
				$total_weight += ( $item_weight * $quantity );
			}

			// 2. Acumulación física (Volumen: Largo x Ancho x Alto).
			$length = (float) $product->get_length();
			$width  = (float) $product->get_width();
			$height = (float) $product->get_height();

			if ( $length > 0 && $width > 0 && $height > 0 ) {
				$item_volume   = ( $length * $width * $height );
				$total_volume += ( $item_volume * $quantity );
			}

			// 3. Evaluación de restricción geográfica del producto (Embudo Jerárquico).
			$details       = $this->evaluator->get_restriction_details( $product_id, $country );
			$is_restricted = $details['is_restricted'];

			if ( $is_restricted ) {
				$custom_msg = ! empty( $details['custom_notice_text'] ) ? $details['custom_notice_text'] : get_option( 'srp_custom_notice_text', '' );

				if ( ! empty( $custom_msg ) ) {
					$message = sprintf(
						/* translators: 1: Nombre del producto, 2: Mensaje personalizado */
						__( 'El producto "%1$s" no puede ser enviado: %2$s', 'sale-restriction-pro' ),
						$product->get_name(),
						$custom_msg
					);
				} else {
					$message = sprintf(
						/* translators: 1: Nombre del producto, 2: Nombre del país */
						__( 'El producto "%1$s" no puede ser enviado al país seleccionado (%2$s).', 'sale-restriction-pro' ),
						$product->get_name(),
						$country_name
					);
				}

				if ( $errors_object instanceof WP_Error ) {
					$errors_object->add( 'srp_product_restricted_' . $product_id, $message );
				} else {
					if ( function_exists( 'wc_has_notice' ) && ! wc_has_notice( $message, 'error' ) ) {
						wc_add_notice( $message, 'error' );
					}
				}
			}
		}

		// 4. Validación de Límites Físicos globales para el país.
		$this->evaluator->validate_physical_limits( $country, $total_weight, $total_volume, $errors_object );
	}
}
