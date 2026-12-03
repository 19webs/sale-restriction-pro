<?php
/**
 * Servicio de Geolocalización y detección del país del cliente.
 *
 * @package SaleRestrictionPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SRP_Geolocation {

	/**
	 * Almacena el origen de la detección para auditoría y visualización.
	 *
	 * @var string
	 */
	private static $detection_source = 'Desconocido';

	/**
	 * Inicializa los hooks tempranos para gestión de cookies de prueba.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'handle_cookie_simulation' ), 1 );
	}

	/**
	 * Procesa el parámetro ?srp_country=XX antes de que se envíen las cabeceras HTTP.
	 */
	public static function handle_cookie_simulation() {
		if ( ! isset( $_GET['srp_country'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		$sim_c       = strtoupper( sanitize_text_field( wp_unslash( $_GET['srp_country'] ) ) );
		$cookie_path = ( defined( 'COOKIEPATH' ) && COOKIEPATH ) ? COOKIEPATH : '/';
		$cookie_dom  = defined( 'COOKIE_DOMAIN' ) ? COOKIE_DOMAIN : '';

		if ( 'RESET' === $sim_c || 'CLEAR' === $sim_c ) {
			if ( ! headers_sent() ) {
				setcookie( 'srp_simulated_country', '', time() - 3600, $cookie_path, $cookie_dom );
			}
			unset( $_COOKIE['srp_simulated_country'] );
			if ( function_exists( 'WC' ) && WC() && isset( WC()->session ) && WC()->session ) {
				WC()->session->__unset( 'srp_simulated_country' );
			}
		} elseif ( 2 === strlen( $sim_c ) ) {
			if ( ! headers_sent() ) {
				setcookie( 'srp_simulated_country', $sim_c, time() + ( 30 * DAY_IN_SECONDS ), $cookie_path, $cookie_dom );
			}
			$_COOKIE['srp_simulated_country'] = $sim_c;
			if ( function_exists( 'WC' ) && WC() && isset( WC()->session ) && WC()->session ) {
				WC()->session->set( 'srp_simulated_country', $sim_c );
			}
		}
	}

	/**
	 * Retorna la fuente que determinó el país actual.
	 *
	 * @return string
	 */
	public static function get_detection_source() {
		return self::$detection_source;
	}

	/**
	 * Retorna el código ISO2 del país del cliente actual.
	 *
	 * Prioridad de detección:
	 * 1. Simulación manual vía URL (?srp_country=DE) o Cookie / Sesión activa.
	 * 2. Formulario POST activo de Checkout (shipping_country o billing_country).
	 * 3. Carrito con cálculo de envío completado (customer->has_calculated_shipping()).
	 * 4. Cabeceras directas de CDN / Servidor (Cloudflare HTTP_CF_IPCOUNTRY, GEOIP_COUNTRY_CODE).
	 * 5. Detección real por IP pública del cliente mediante servicios GeoIP rápidos con caché Transient.
	 * 6. Geolocalización nativa de WooCommerce (sin fallback a base de la tienda).
	 * 7. Dirección física guardada en el perfil del cliente logueado (si no es administrador).
	 * 8. Fallback al país base de la tienda (WooCommerce base country).
	 *
	 * @return string Código ISO2 en mayúsculas (ej: DE, ES).
	 */
	public static function get_customer_country() {
		// 1. Simulación manual para pruebas (?srp_country=XX o Cookie persistente o Sesión WC)
		if ( isset( $_GET['srp_country'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$sim_c = strtoupper( sanitize_text_field( wp_unslash( $_GET['srp_country'] ) ) );
			if ( 2 === strlen( $sim_c ) && 'CLEAR' !== $sim_c && 'RESET' !== $sim_c ) {
				self::$detection_source = sprintf( __( 'Simulación URL (?srp_country=%s)', 'sale-restriction-pro' ), $sim_c );
				return $sim_c;
			}
		}

		if ( isset( $_COOKIE['srp_simulated_country'] ) && 2 === strlen( $_COOKIE['srp_simulated_country'] ) ) {
			$cookie_country = strtoupper( sanitize_text_field( wp_unslash( $_COOKIE['srp_simulated_country'] ) ) );
			self::$detection_source = sprintf( __( 'Simulación Cookie (%s)', 'sale-restriction-pro' ), $cookie_country );
			return $cookie_country;
		}

		if ( function_exists( 'WC' ) && WC() && isset( WC()->session ) && WC()->session ) {
			$session_c = WC()->session->get( 'srp_simulated_country' );
			if ( ! empty( $session_c ) && 2 === strlen( $session_c ) ) {
				$session_c = strtoupper( sanitize_text_field( $session_c ) );
				self::$detection_source = sprintf( __( 'Simulación Sesión WC (%s)', 'sale-restriction-pro' ), $session_c );
				return $session_c;
			}
		}

		// 2. Petición activa de checkout / formulario de compra (POST / AJAX)
		if ( isset( $_POST['shipping_country'] ) && ! empty( $_POST['shipping_country'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$posted_ship = strtoupper( sanitize_text_field( wp_unslash( $_POST['shipping_country'] ) ) );
			if ( 2 === strlen( $posted_ship ) ) {
				self::$detection_source = __( 'Checkout POST Envíos', 'sale-restriction-pro' );
				return $posted_ship;
			}
		}
		if ( isset( $_POST['billing_country'] ) && ! empty( $_POST['billing_country'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$posted_bill = strtoupper( sanitize_text_field( wp_unslash( $_POST['billing_country'] ) ) );
			if ( 2 === strlen( $posted_bill ) ) {
				self::$detection_source = __( 'Checkout POST Facturación', 'sale-restriction-pro' );
				return $posted_bill;
			}
		}

		// 3. Carrito con cálculo explícito de envío realizado por el cliente
		// Solo prevalece en las páginas de Carrito y Checkout, y no para administradores testeando el catálogo
		if ( function_exists( 'WC' ) && WC()->customer && method_exists( WC()->customer, 'has_calculated_shipping' ) && WC()->customer->has_calculated_shipping() ) {
			$is_cart_checkout = ( function_exists( 'is_cart' ) && is_cart() ) || ( function_exists( 'is_checkout' ) && is_checkout() );
			$is_admin_user    = current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' );

			if ( $is_cart_checkout && ! $is_admin_user ) {
				$shipping = WC()->customer->get_shipping_country();
				if ( ! empty( $shipping ) && 2 === strlen( $shipping ) ) {
					self::$detection_source = __( 'Cálculo de Envío en Carrito', 'sale-restriction-pro' );
					return strtoupper( $shipping );
				}
			}
		}

		// 4. Cabeceras directas de CDN / Servidor (Cloudflare, proxies certificados)
		$cdn_headers = array(
			'HTTP_CF_IPCOUNTRY'   => 'Cloudflare (CF-IPCountry)',
			'HTTP_X_COUNTRY_CODE' => 'Proxy Header (X-Country-Code)',
			'GEOIP_COUNTRY_CODE'  => 'Servidor GeoIP Header',
		);
		foreach ( $cdn_headers as $header => $label ) {
			if ( ! empty( $_SERVER[ $header ] ) ) {
				$val = strtoupper( sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) ) );
				if ( 2 === strlen( $val ) && 'XX' !== $val && 'T1' !== $val ) {
					self::$detection_source = $label;
					return $val;
				}
			}
		}

		// 5. Detección real por IP pública del visitante (VPN, Proxy o conexión directa)
		$ip = self::get_client_ip();
		if ( ! empty( $ip ) && '127.0.0.1' !== $ip && '::1' !== $ip ) {
			$transient_key   = 'srp_geo_' . md5( $ip );
			$cached_country = get_transient( $transient_key );

			if ( ! empty( $cached_country ) && 2 === strlen( $cached_country ) ) {
				self::$detection_source = sprintf( __( 'IP Pública Real [Caché]: %s (%s)', 'sale-restriction-pro' ), $cached_country, $ip );
				return strtoupper( $cached_country );
			}

			// Consulta en vivo al servicio GeoIP rápido
			$country_from_ip = self::lookup_ip_country( $ip );
			if ( ! empty( $country_from_ip ) && 2 === strlen( $country_from_ip ) ) {
				set_transient( $transient_key, $country_from_ip, 7 * DAY_IN_SECONDS );
				self::$detection_source = sprintf( __( 'IP Pública Real [API en vivo]: %s (%s)', 'sale-restriction-pro' ), $country_from_ip, $ip );
				return strtoupper( $country_from_ip );
			}
		}

		// 6. Geolocalización nativa de WooCommerce (sin fallback al país base)
		if ( class_exists( 'WC_Geolocation' ) ) {
			$geo = WC_Geolocation::geolocate_ip( $ip, false, false );
			if ( ! empty( $geo['country'] ) && 2 === strlen( $geo['country'] ) ) {
				self::$detection_source = __( 'WooCommerce MaxMind GeoIP', 'sale-restriction-pro' );
				return strtoupper( $geo['country'] );
			}
		}

		// 7. Si es un cliente registrado normal (no administrador testeando), usar dirección de su cuenta
		if ( is_user_logged_in() && ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			$uid = get_current_user_id();
			$user_shipping = get_user_meta( $uid, 'shipping_country', true );
			if ( ! empty( $user_shipping ) && 2 === strlen( $user_shipping ) ) {
				self::$detection_source = __( 'Perfil de Usuario (Envío)', 'sale-restriction-pro' );
				return strtoupper( sanitize_text_field( $user_shipping ) );
			}
			$user_billing = get_user_meta( $uid, 'billing_country', true );
			if ( ! empty( $user_billing ) && 2 === strlen( $user_billing ) ) {
				self::$detection_source = __( 'Perfil de Usuario (Facturación)', 'sale-restriction-pro' );
				return strtoupper( sanitize_text_field( $user_billing ) );
			}
		}

		// 8. Fallback al país base de la tienda
		if ( function_exists( 'WC' ) && WC()->countries ) {
			self::$detection_source = __( 'País Base de la Tienda (Por Defecto)', 'sale-restriction-pro' );
			return strtoupper( WC()->countries->get_base_country() );
		}

		self::$detection_source = __( 'Fallback Final (ES)', 'sale-restriction-pro' );
		return 'ES';
	}

	/**
	 * Obtiene la dirección IP real del visitante gestionando proxies y CDNs.
	 *
	 * @return string
	 */
	public static function get_client_ip() {
		// 1. Cloudflare real visitor IP
		if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			$ip = trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) );
			if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
				return $ip;
			}
		}

		// 2. Conexión directa TCP (servidor VPN, proxy o cliente directo)
		if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = trim( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) );
			// Si REMOTE_ADDR es una IP pública, es la IP del túnel VPN o conexión del cliente
			if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
				return $ip;
			}
		}

		// 3. Cabeceras de proxies inversos / balanceadores
		$headers = array(
			'HTTP_X_REAL_IP',
			'HTTP_X_FORWARDED_FOR',
			'HTTP_CLIENT_IP',
		);

		foreach ( $headers as $header ) {
			if ( ! empty( $_SERVER[ $header ] ) ) {
				$ip_list = explode( ',', sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) ) );
				foreach ( $ip_list as $candidate ) {
					$candidate = trim( $candidate );
					if ( filter_var( $candidate, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
						return $candidate;
					}
				}
			}
		}

		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '127.0.0.1';
	}

	/**
	 * Realiza una consulta rápida de geolocalización por IP mediante APIs públicas seguras HTTPS.
	 *
	 * @param string $ip Dirección IP pública del cliente.
	 * @return string Código ISO2 de 2 letras o cadena vacía.
	 */
	public static function lookup_ip_country( $ip ) {
		if ( ! function_exists( 'wp_remote_get' ) ) {
			return '';
		}

		// Validar que sea IP pública válida (ignorar IPs privadas o de loopback local)
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return '';
		}

		$user_agent = 'SaleRestrictionPro/2.0; ' . ( function_exists( 'home_url' ) ? home_url() : 'WordPress' );

		// Proveedor 1: api.country.is (ultra rápido, HTTPS, devuelve {"ip":"...","country":"DE"})
		$response1 = wp_remote_get(
			'https://api.country.is/' . rawurlencode( $ip ),
			array(
				'timeout'    => 2,
				'user-agent' => $user_agent,
			)
		);

		if ( ! is_wp_error( $response1 ) && 200 === wp_remote_retrieve_response_code( $response1 ) ) {
			$data1 = json_decode( wp_remote_retrieve_body( $response1 ), true );
			if ( ! empty( $data1['country'] ) ) {
				$code1 = strtoupper( sanitize_text_field( $data1['country'] ) );
				if ( 2 === strlen( $code1 ) ) {
					return $code1;
				}
			}
		}

		// Proveedor 2: ip-api.com (rápido, JSON, estándar)
		$response2 = wp_remote_get(
			'http://ip-api.com/json/' . rawurlencode( $ip ) . '?fields=status,countryCode',
			array(
				'timeout'    => 2,
				'user-agent' => $user_agent,
			)
		);

		if ( ! is_wp_error( $response2 ) && 200 === wp_remote_retrieve_response_code( $response2 ) ) {
			$body2 = json_decode( wp_remote_retrieve_body( $response2 ), true );
			if ( ! empty( $body2['status'] ) && 'success' === $body2['status'] && ! empty( $body2['countryCode'] ) ) {
				$code2 = strtoupper( sanitize_text_field( $body2['countryCode'] ) );
				if ( 2 === strlen( $code2 ) ) {
					return $code2;
				}
			}
		}

		// Proveedor 3: ipapi.co (HTTPS, devuelve código de país directo en texto plano)
		$response3 = wp_remote_get(
			'https://ipapi.co/' . rawurlencode( $ip ) . '/country/',
			array(
				'timeout'    => 2,
				'user-agent' => $user_agent,
			)
		);

		if ( ! is_wp_error( $response3 ) && 200 === wp_remote_retrieve_response_code( $response3 ) ) {
			$code3 = strtoupper( trim( wp_remote_retrieve_body( $response3 ) ) );
			if ( 2 === strlen( $code3 ) && preg_match( '/^[A-Z]{2}$/', $code3 ) ) {
				return $code3;
			}
		}

		return '';
	}
}

// Inicializar detector de cookies temprano
SRP_Geolocation::init();
