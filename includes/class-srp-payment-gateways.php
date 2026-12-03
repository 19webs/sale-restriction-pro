<?php
/**
 * Restricción de Pasarelas y Métodos de Pago por País.
 *
 * @package SaleRestrictionPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SRP_Payment_Gateways {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_filter( 'woocommerce_available_payment_gateways', array( $this, 'filter_available_gateways' ), 20 );
	}

	/**
	 * Filtra las pasarelas de pago disponibles en el checkout según el país del cliente.
	 *
	 * @param array $available_gateways
	 * @return array
	 */
	public function filter_available_gateways( $available_gateways ) {
		if ( is_admin() ) {
			return $available_gateways;
		}

		$country = SRP_Geolocation::get_customer_country();
		if ( empty( $country ) ) {
			return $available_gateways;
		}

		$country = strtoupper( $country );
		$rules   = get_option( 'srp_payment_gateway_rules', array() );

		if ( empty( $rules ) || ! is_array( $rules ) ) {
			return $available_gateways;
		}

		foreach ( $available_gateways as $gateway_id => $gateway ) {
			if ( ! isset( $rules[ $gateway_id ] ) ) {
				continue;
			}

			$rule = $rules[ $gateway_id ];
			$mode = isset( $rule['mode'] ) ? $rule['mode'] : 'all';
			$target_countries = isset( $rule['countries'] ) && is_array( $rule['countries'] ) ? array_map( 'strtoupper', $rule['countries'] ) : array();

			if ( 'allow_only' === $mode ) {
				// Solo disponible si el país está explícitamente permitido
				if ( ! empty( $target_countries ) && ! in_array( $country, $target_countries, true ) ) {
					unset( $available_gateways[ $gateway_id ] );
				}
			} elseif ( 'block' === $mode ) {
				// Bloqueado si el país está en la lista negra
				if ( in_array( $country, $target_countries, true ) ) {
					unset( $available_gateways[ $gateway_id ] );
				}
			}
		}

		return $available_gateways;
	}
}
