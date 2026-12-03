<?php
/**
 * Gestor de Contacto (Formulario por Email y enlace a WhatsApp para productos restringidos).
 *
 * @package SaleRestrictionPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SRP_Contact {

	/**
	 * Constructor.
	 */
	public function __construct() {
		// Hooks AJAX para el envío del formulario de contacto
		add_action( 'wp_ajax_srp_submit_contact_form', array( $this, 'handle_contact_form_submission' ) );
		add_action( 'wp_ajax_nopriv_srp_submit_contact_form', array( $this, 'handle_contact_form_submission' ) );
	}

	/**
	 * Procesa la recepción del formulario de contacto por AJAX.
	 */
	public function handle_contact_form_submission() {
		// 1. Verificación de seguridad Nonce
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'srp_contact_nonce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Error de seguridad al enviar la solicitud. Por favor, recarga la página.', 'sale-restriction-pro' ) ) );
			exit;
		}

		// 2. Honeypot antispam
		if ( ! empty( $_POST['srp_hp_check'] ) ) {
			// Los bots rellenan este campo oculto; responder éxito simulado
			wp_send_json_success( array( 'message' => __( 'Mensaje enviado correctamente.', 'sale-restriction-pro' ) ) );
			exit;
		}

		// 3. Sanitización de campos obligatorios
		$name    = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$company = isset( $_POST['company'] ) ? sanitize_text_field( wp_unslash( $_POST['company'] ) ) : '';
		$email   = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$phone   = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';
		$message = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';
		$pid     = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$country = isset( $_POST['country'] ) ? sanitize_text_field( wp_unslash( $_POST['country'] ) ) : '';

		// Validación de campos requeridos
		if ( empty( $name ) || empty( $email ) || empty( $phone ) || empty( $message ) ) {
			wp_send_json_error( array( 'message' => __( 'Por favor, completa todos los campos requeridos (Nombre, Email, Teléfono y Mensaje).', 'sale-restriction-pro' ) ) );
			exit;
		}

		if ( ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Por favor, introduce una dirección de correo electrónico válida.', 'sale-restriction-pro' ) ) );
			exit;
		}

		// 4. Datos del producto consultado
		$product_name = __( 'Producto no identificado', 'sale-restriction-pro' );
		$product_sku  = '—';
		$product_url  = home_url();

		if ( $pid > 0 ) {
			$product = wc_get_product( $pid );
			if ( $product ) {
				$product_name = $product->get_name();
				$product_sku  = $product->get_sku() ? $product->get_sku() : '—';
				$product_url  = get_permalink( $pid );
			}
		}

		$country_name = ! empty( $country ) ? SRP_Helper::get_country_name( $country ) : __( 'No detectado', 'sale-restriction-pro' );

		// 5. Determinación del destinatario
		$recipient = get_option( 'srp_contact_email', '' );
		if ( empty( $recipient ) || ! is_email( $recipient ) ) {
			$recipient = get_option( 'admin_email' );
		}

		// 6. Construcción del correo electrónico
		$site_name = get_bloginfo( 'name' );
		$subject   = sprintf(
			/* translators: 1: Nombre de la tienda, 2: Producto, 3: Nombre del cliente */
			__( '[%1$s] Consulta sobre disponibilidad: %2$s - %3$s', 'sale-restriction-pro' ),
			$site_name,
			$product_name,
			$name
		);

		$body_lines = array(
			sprintf( __( 'Has recibido una nueva consulta desde la tienda %s sobre un producto restringido en el país del cliente:', 'sale-restriction-pro' ), $site_name ),
			'',
			'==================================================',
			__( 'DATOS DEL CLIENTE', 'sale-restriction-pro' ),
			'==================================================',
			sprintf( __( 'Nombre: %s', 'sale-restriction-pro' ), $name ),
			sprintf( __( 'Empresa: %s', 'sale-restriction-pro' ), ! empty( $company ) ? $company : __( 'No indicada', 'sale-restriction-pro' ) ),
			sprintf( __( 'Email: %s', 'sale-restriction-pro' ), $email ),
			sprintf( __( 'Teléfono de contacto: %s', 'sale-restriction-pro' ), $phone ),
			sprintf( __( 'País del cliente: %s (%s)', 'sale-restriction-pro' ), $country_name, $country ),
			'',
			'==================================================',
			__( 'PRODUCTO CONSULTADO', 'sale-restriction-pro' ),
			'==================================================',
			sprintf( __( 'Producto: %s (ID: %d)', 'sale-restriction-pro' ), $product_name, $pid ),
			sprintf( __( 'SKU: %s', 'sale-restriction-pro' ), $product_sku ),
			sprintf( __( 'Enlace: %s', 'sale-restriction-pro' ), $product_url ),
			'',
			'==================================================',
			__( 'MENSAJE / CONSULTA', 'sale-restriction-pro' ),
			'==================================================',
			$message,
			'',
			'--------------------------------------------------',
			sprintf( __( 'Enviado automáticamente por el plugin Sale Restriction Pro desde %s', 'sale-restriction-pro' ), home_url() ),
		);

		$body = implode( "\n", $body_lines );

		$headers = array(
			'From: ' . $site_name . ' <' . get_option( 'admin_email' ) . '>',
			'Reply-To: ' . $name . ' <' . $email . '>',
			'Content-Type: text/plain; charset=UTF-8',
		);

		$sent = wp_mail( $recipient, $subject, $body, $headers );

		if ( $sent ) {
			wp_send_json_success( array(
				'message' => __( '¡Muchas gracias por tu mensaje! Hemos recibido tu consulta y nos pondremos en contacto contigo lo antes posible.', 'sale-restriction-pro' ),
			) );
		} else {
			wp_send_json_error( array(
				'message' => __( 'No se pudo enviar el correo en este momento. Por favor, inténtalo más tarde o contáctanos por WhatsApp.', 'sale-restriction-pro' ),
			) );
		}
		exit;
	}

	/**
	 * Genera el enlace de WhatsApp limpio y codificado para un producto y país.
	 *
	 * @param WC_Product $product
	 * @param string     $country Código ISO2
	 * @param string     $custom_phone Teléfono específico (opcional)
	 * @return string URL de WhatsApp o cadena vacía si no hay teléfono
	 */
	public static function get_whatsapp_url( $product, $country, $custom_phone = '' ) {
		$phone = ! empty( $custom_phone ) ? $custom_phone : get_option( 'srp_contact_whatsapp', '' );
		$phone = preg_replace( '/[^0-9]/', '', $phone );

		if ( empty( $phone ) ) {
			return '';
		}

		$product_name = $product ? $product->get_name() : '';
		$product_sku  = ( $product && $product->get_sku() ) ? $product->get_sku() : '';
		$country_name = SRP_Helper::get_country_name( $country );

		$template = get_option( 'srp_contact_whatsapp_msg', '' );
		if ( empty( $template ) ) {
			$template = __( 'Hola, me interesa el producto "{producto}" (SKU: {sku}), pero no está disponible para envíos a {pais}. ¿Podrían informarme sobre opciones de compra o disponibilidad?', 'sale-restriction-pro' );
		}

		$msg = str_replace(
			array( '{producto}', '{sku}', '{pais}' ),
			array( $product_name, $product_sku ? $product_sku : 'N/A', $country_name ),
			$template
		);

		return 'https://api.whatsapp.com/send?phone=' . $phone . '&text=' . rawurlencode( $msg );
	}
}
