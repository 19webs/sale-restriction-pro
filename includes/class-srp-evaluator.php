<?php
/**
 * Motor de evaluación y lógica de resolución basado en Reglas y Jerarquía.
 *
 * @package SaleRestrictionPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SRP_Evaluator {

	/**
	 * Evalúa si un producto está restringido para un país específico.
	 *
	 * @param int    $product_id ID del producto o variación.
	 * @param string $country    Código ISO2 del país destino (ej: ES).
	 * @return bool              True si está restringido, false si está permitido.
	 */
	public function is_product_restricted( $product_id, $country ) {
		$details = $this->get_restriction_details( $product_id, $country );
		return $details['is_restricted'];
	}

	/**
	 * Retorna la evaluación detallada con trazabilidad paso a paso para diagnóstico y simulación.
	 *
	 * @param int    $product_id ID del producto o de la variación.
	 * @param string $country    Código ISO2 del país destino (ej: ES).
	 * @return array             Detalles de evaluación [is_restricted, level, rule_id, rule_title, action, reason, trace]
	 */
	public function get_restriction_details( $product_id, $country ) {
		$result = array(
			'is_restricted'      => false,
			'level'              => 'none',
			'rule_id'            => 0,
			'rule_title'         => '',
			'action'                  => 'none',
			'custom_notice_text'      => '',
			'custom_price_text'       => '',
			'custom_button_text'      => '',
			'enable_contact_email'    => false,
			'enable_contact_whatsapp' => false,
			'contact_email'           => '',
			'contact_whatsapp'        => '',
			'reason'                  => __( 'El producto está permitido para este país.', 'sale-restriction-pro' ),
			'trace'              => array(),
		);

		if ( empty( $country ) || empty( $product_id ) ) {
			return $result;
		}

		$country      = strtoupper( trim( $country ) );
		$country_name = SRP_Helper::get_country_name( $country );
		$product      = wc_get_product( $product_id );

		if ( ! $product ) {
			return $result;
		}

		// Si es variación, el padre contiene las taxonomías
		$is_variation = $product->is_type( 'variation' );
		$parent_id    = $is_variation ? $product->get_parent_id() : $product_id;

		// =========================================================================
		// NIVEL 0: Bloqueo Global de País (Toda la tienda)
		// =========================================================================
		$global_blocked = get_option( 'srp_global_blocked_countries', array() );
		if ( is_array( $global_blocked ) && in_array( $country, array_map( 'strtoupper', $global_blocked ), true ) ) {
			$result['is_restricted']      = true;
			$result['level']              = 'global';
			$result['action']             = get_option( 'srp_global_restriction_action', 'hide_complete' );
			$result['custom_notice_text'] = get_option( 'srp_custom_notice_text', __( 'Producto no disponible para tu país', 'sale-restriction-pro' ) );
			$result['custom_price_text']  = get_option( 'srp_custom_price_text', __( 'No disponible para tu país', 'sale-restriction-pro' ) );
			$result['custom_button_text'] = get_option( 'srp_custom_button_text', __( 'No disponible', 'sale-restriction-pro' ) );
			$result['reason']             = sprintf( __( 'El país %s está bloqueado globalmente para toda la tienda.', 'sale-restriction-pro' ), $country_name );
			$result['trace'][]            = array(
				'step'    => 'Nivel 0 (Global)',
				'status'  => 'BLOCKED',
				'message' => $result['reason'],
			);
			return $result;
		} else {
			$result['trace'][] = array(
				'step'    => 'Nivel 0 (Global)',
				'status'  => 'PASSED',
				'message' => sprintf( __( 'El país %s no tiene bloqueo global en la tienda.', 'sale-restriction-pro' ), $country_name ),
			);
		}

		// =========================================================================
		// NIVEL 0B: Alcance de Países de WooCommerce (si está activo el modo ceñirse a WooCommerce)
		// =========================================================================
		$countries_scope = get_option( 'srp_countries_scope', 'all' );
		if ( 'wc_allowed' === $countries_scope && function_exists( 'WC' ) && WC() && isset( WC()->countries ) && WC()->countries && method_exists( WC()->countries, 'get_allowed_countries' ) ) {
			$allowed_countries = WC()->countries->get_allowed_countries();
			if ( is_array( $allowed_countries ) && ! empty( $allowed_countries ) && ! in_array( $country, array_keys( $allowed_countries ), true ) ) {
				$result['is_restricted']      = true;
				$result['level']              = 'wc_scope';
				$result['action']             = 'hide_complete';
				$result['custom_notice_text'] = get_option( 'srp_custom_notice_text', __( 'No realizamos envíos a tu país', 'sale-restriction-pro' ) );
				$result['custom_price_text']  = get_option( 'srp_custom_price_text', __( 'No disponible para tu país', 'sale-restriction-pro' ) );
				$result['custom_button_text'] = get_option( 'srp_custom_button_text', __( 'No disponible', 'sale-restriction-pro' ) );
				$result['reason']             = sprintf( __( 'Tu país (%s) no está entre las ubicaciones de venta configuradas en WooCommerce.', 'sale-restriction-pro' ), $country_name );
				$result['trace'][]            = array(
					'step'    => 'Alcance WooCommerce',
					'status'  => 'BLOCKED',
					'message' => $result['reason'],
				);
				return $result;
			}
		}

		// =========================================================================
		// NIVEL 1: Excepción manual directa en el Producto
		// =========================================================================
		$override = get_post_meta( $product_id, '_srp_override_rules', true );
		$target_product_id = $product_id;

		if ( $is_variation && 'yes' !== $override ) {
			$parent_override = get_post_meta( $parent_id, '_srp_override_rules', true );
			if ( 'yes' === $parent_override ) {
				$override          = 'yes';
				$target_product_id = $parent_id;
			}
		}

		if ( 'yes' === $override ) {
			$mode      = get_post_meta( $target_product_id, '_srp_restriction_mode', true );
			$countries = (array) get_post_meta( $target_product_id, '_srp_restricted_countries', true );
			$countries = array_map( 'strtoupper', $countries );

			$is_blocked = $this->evaluate_rule( $mode, $countries, $country );

			if ( $is_blocked ) {
				$result['is_restricted']      = true;
				$result['level']              = 'product';
				$result['action']             = get_post_meta( $target_product_id, '_srp_product_action', true ) ? get_post_meta( $target_product_id, '_srp_product_action', true ) : 'hide_complete';
				$result['custom_notice_text'] = get_option( 'srp_custom_notice_text', __( 'Producto no disponible para tu país', 'sale-restriction-pro' ) );
				$result['custom_price_text']  = get_option( 'srp_custom_price_text', __( 'No disponible para tu país', 'sale-restriction-pro' ) );
				$result['custom_button_text'] = get_option( 'srp_custom_button_text', __( 'No disponible', 'sale-restriction-pro' ) );
				$result['reason']             = sprintf(
					__( 'Bloqueado en Nivel 1 (Excepción de Producto): La regla individual de este producto prohíbe la venta a %s.', 'sale-restriction-pro' ),
					$country_name
				);
				$result['trace'][] = array(
					'step'    => 'Nivel 1 (Producto)',
					'status'  => 'BLOCKED',
					'message' => $result['reason'],
				);
				return $result;
			} else {
				$result['is_restricted'] = false;
				$result['level']         = 'product_allowed';
				$result['reason']        = sprintf(
					__( 'Permitido en Nivel 1 (Excepción de Producto): El producto sobrescribe y autoriza explícitamente la venta a %s.', 'sale-restriction-pro' ),
					$country_name
				);
				$result['trace'][] = array(
					'step'    => 'Nivel 1 (Producto)',
					'status'  => 'PASSED',
					'message' => $result['reason'],
				);
				return $result;
			}
		}

		// =========================================================================
		// NIVEL 2: MOTOR DE REGLAS CENTRALIZADO (srp_rule)
		// =========================================================================
		$active_rules = SRP_Rule::get_all_rules( array( 'post_status' => 'publish' ) );
		$rules_checked = 0;

		foreach ( $active_rules as $rule ) {
			$rules_checked++;
			$rule_countries = $rule['countries'];

			// 1. ¿Afecta esta regla al país del cliente?
			// Si el modo es 'block', afecta si el país está en la lista.
			// Si el modo es 'allow_only', afecta si el país NO está en la lista.
			$country_matches = in_array( $country, $rule_countries, true );

			// 2. ¿Está el producto excluido explícitamente en la regla?
			if ( ! empty( $rule['exclude_products'] ) && ( in_array( $product_id, $rule['exclude_products'], true ) || in_array( $parent_id, $rule['exclude_products'], true ) ) ) {
				$result['trace'][] = array(
					'step'    => 'Regla: ' . $rule['title'],
					'status'  => 'EXCLUDED',
					'message' => sprintf( __( 'El producto está en la lista de excepciones de la regla "%s".', 'sale-restriction-pro' ), $rule['title'] ),
				);
				continue;
			}

			// 3. ¿El producto coincide con los criterios de la regla (Producto, Categoría, Marca o Etiqueta)?
			$product_matches_rule = $this->product_matches_rule_criteria( $product_id, $parent_id, $rule );

			if ( ! $product_matches_rule ) {
				continue;
			}

			// 4. Evaluar según el modo de la regla
			$default_notice = get_option( 'srp_custom_notice_text', __( 'Producto no disponible para tu país', 'sale-restriction-pro' ) );
			$default_price  = get_option( 'srp_custom_price_text', __( 'No disponible para tu país', 'sale-restriction-pro' ) );
			$default_btn    = get_option( 'srp_custom_button_text', __( 'No disponible', 'sale-restriction-pro' ) );
			$default_url    = get_option( 'srp_custom_button_url', '' );

			$rule_notice   = ! empty( $rule['custom_notice_text'] ) ? $rule['custom_notice_text'] : $default_notice;
			$rule_price    = ! empty( $rule['custom_price_text'] ) ? $rule['custom_price_text'] : $default_price;
			$rule_btn      = ! empty( $rule['custom_button_text'] ) ? $rule['custom_button_text'] : $default_btn;
			$has_email     = ! empty( $rule['enable_contact_email'] ) && '1' === (string) $rule['enable_contact_email'];
			$has_whatsapp  = ! empty( $rule['enable_contact_whatsapp'] ) && '1' === (string) $rule['enable_contact_whatsapp'];
			$target_email  = ! empty( $rule['rule_contact_email'] ) ? $rule['rule_contact_email'] : get_option( 'srp_contact_email', get_option( 'admin_email' ) );
			$target_wa     = ! empty( $rule['rule_contact_whatsapp'] ) ? $rule['rule_contact_whatsapp'] : get_option( 'srp_contact_whatsapp', '' );

			if ( 'block' === $rule['mode'] && $country_matches ) {
				// Bloqueado por esta regla
				$result['is_restricted']          = true;
				$result['level']                  = 'rule';
				$result['rule_id']                = $rule['id'];
				$result['rule_title']             = $rule['title'];
				$result['action']                 = ! empty( $rule['action'] ) ? $rule['action'] : 'hide_complete';
				$result['custom_notice_text']     = $rule_notice;
				$result['custom_price_text']      = $rule_price;
				$result['custom_button_text']     = $rule_btn;
				$result['enable_contact_email']    = $has_email;
				$result['enable_contact_whatsapp'] = $has_whatsapp;
				$result['contact_email']           = $target_email;
				$result['contact_whatsapp']        = $target_wa;
				$result['reason']                 = sprintf(
					__( 'Bloqueado por la Regla "%1$s": Esta regla restringe los envíos a %2$s.', 'sale-restriction-pro' ),
					$rule['title'],
					$country_name
				);
				$result['trace'][] = array(
					'step'    => 'Regla: ' . $rule['title'],
					'status'  => 'BLOCKED',
					'message' => $result['reason'],
				);
				return $result;
			} elseif ( 'allow_only' === $rule['mode'] && ! $country_matches ) {
				// Bloqueado porque la regla solo lo permite en ciertos países y este no es uno de ellos
				$result['is_restricted']          = true;
				$result['level']                  = 'rule';
				$result['rule_id']                = $rule['id'];
				$result['rule_title']             = $rule['title'];
				$result['action']                 = ! empty( $rule['action'] ) ? $rule['action'] : 'hide_complete';
				$result['custom_notice_text']     = $rule_notice;
				$result['custom_price_text']      = $rule_price;
				$result['custom_button_text']     = $rule_btn;
				$result['enable_contact_email']    = $has_email;
				$result['enable_contact_whatsapp'] = $has_whatsapp;
				$result['contact_email']           = $target_email;
				$result['contact_whatsapp']        = $target_wa;
				$result['reason']                 = sprintf(
					__( 'Bloqueado por la Regla "%1$s": Solo permite envíos a (%2$s), excluyendo a %3$s.', 'sale-restriction-pro' ),
					$rule['title'],
					implode( ', ', $rule_countries ),
					$country_name
				);
				$result['trace'][] = array(
					'step'    => 'Regla: ' . $rule['title'],
					'status'  => 'BLOCKED',
					'message' => $result['reason'],
				);
				return $result;
			} else {
				$result['trace'][] = array(
					'step'    => 'Regla: ' . $rule['title'],
					'status'  => 'PASSED',
					'message' => sprintf( __( 'El producto coincide con la regla "%s" y el país %s está autorizado.', 'sale-restriction-pro' ), $rule['title'], $country_name ),
				);
			}
		}

		if ( 0 === $rules_checked ) {
			$result['trace'][] = array(
				'step'    => 'Reglas de Restricción',
				'status'  => 'SKIPPED',
				'message' => __( 'No hay reglas activas configuradas.', 'sale-restriction-pro' ),
			);
		}

		// Si ninguna regla bloqueó el producto para este país, está permitido.
		$result['is_restricted'] = false;
		$result['level']         = 'allowed';
		$result['reason']        = sprintf( __( 'Venta permitida: Ninguna regla activa bloquea este producto para %s.', 'sale-restriction-pro' ), $country_name );
		$result['trace'][]       = array(
			'step'    => 'Resultado Final',
			'status'  => 'ALLOWED',
			'message' => $result['reason'],
		);

		return $result;
	}

	/**
	 * Comprueba si un producto cumple con los criterios de aplicación de una regla.
	 *
	 * @param int   $product_id
	 * @param int   $parent_id
	 * @param array $rule
	 * @return bool
	 */
	private function product_matches_rule_criteria( $product_id, $parent_id, $rule ) {
		// 1. Coincidencia directa por producto
		if ( ! empty( $rule['products'] ) ) {
			if ( in_array( (int) $product_id, array_map( 'absint', $rule['products'] ), true ) || in_array( (int) $parent_id, array_map( 'absint', $rule['products'] ), true ) ) {
				return true;
			}
		}

		global $wpdb;

		// 2. Coincidencia por categoría (incluyendo categorías hijas)
		if ( ! empty( $rule['categories'] ) ) {
			$rule_cat_ids = array();
			foreach ( $rule['categories'] as $cat_id ) {
				$rule_cat_ids[] = (int) $cat_id;
				if ( function_exists( 'get_term_children' ) ) {
					$children = get_term_children( (int) $cat_id, 'product_cat' );
					if ( ! is_wp_error( $children ) && ! empty( $children ) ) {
						$rule_cat_ids = array_merge( $rule_cat_ids, $children );
					}
				}
			}
			$rule_cat_ids = array_filter( array_unique( array_map( 'absint', $rule_cat_ids ) ) );

			$cat_terms = wp_get_post_terms( $parent_id, 'product_cat', array( 'fields' => 'ids' ) );
			if ( ! is_wp_error( $cat_terms ) && ! empty( $cat_terms ) ) {
				$cat_terms = array_map( 'absint', (array) $cat_terms );
				if ( array_intersect( $cat_terms, $rule_cat_ids ) ) {
					return true;
				}
			}

			// Respaldo directo en BD
			if ( isset( $wpdb ) && is_object( $wpdb ) && ! empty( $wpdb->term_relationships ) ) {
				$matched = $wpdb->get_var( "
					SELECT COUNT(*) 
					FROM {$wpdb->term_relationships} tr
					INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
					WHERE tr.object_id IN (" . (int) $product_id . ", " . (int) $parent_id . ") 
					AND tt.term_id IN (" . implode( ',', $rule_cat_ids ) . ")
				" );
				if ( $matched && (int) $matched > 0 ) {
					return true;
				}
			}
		}

		// 3. Coincidencia por marca
		if ( ! empty( $rule['brands'] ) ) {
			$brand_ids = array_filter( array_unique( array_map( 'absint', $rule['brands'] ) ) );

			foreach ( SRP_Helper::get_brand_taxonomies() as $btax ) {
				if ( taxonomy_exists( $btax ) ) {
					$brand_terms = wp_get_post_terms( $parent_id, $btax, array( 'fields' => 'ids' ) );
					if ( ! is_wp_error( $brand_terms ) && ! empty( $brand_terms ) ) {
						$brand_terms = array_map( 'absint', (array) $brand_terms );
						if ( array_intersect( $brand_terms, $brand_ids ) ) {
							return true;
						}
					}
				}
			}

			// Respaldo universal en BD para cualquier taxonomía o atributo personalizado de marca
			if ( isset( $wpdb ) && is_object( $wpdb ) && ! empty( $wpdb->term_relationships ) ) {
				$matched_brand = $wpdb->get_var( "
					SELECT COUNT(*) 
					FROM {$wpdb->term_relationships} tr
					INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
					WHERE tr.object_id IN (" . (int) $product_id . ", " . (int) $parent_id . ") 
					AND tt.term_id IN (" . implode( ',', $brand_ids ) . ")
				" );
				if ( $matched_brand && (int) $matched_brand > 0 ) {
					return true;
				}
			}
		}

		// 4. Coincidencia por etiqueta
		if ( ! empty( $rule['tags'] ) ) {
			$tag_ids   = array_filter( array_unique( array_map( 'absint', $rule['tags'] ) ) );
			$tag_terms = wp_get_post_terms( $parent_id, 'product_tag', array( 'fields' => 'ids' ) );
			if ( ! is_wp_error( $tag_terms ) && ! empty( $tag_terms ) ) {
				$tag_terms = array_map( 'absint', (array) $tag_terms );
				if ( array_intersect( $tag_terms, $tag_ids ) ) {
					return true;
				}
			}

			if ( isset( $wpdb ) && is_object( $wpdb ) && ! empty( $wpdb->term_relationships ) ) {
				$matched_tag = $wpdb->get_var( "
					SELECT COUNT(*) 
					FROM {$wpdb->term_relationships} tr
					INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
					WHERE tr.object_id IN (" . (int) $product_id . ", " . (int) $parent_id . ") 
					AND tt.term_id IN (" . implode( ',', $tag_ids ) . ")
				" );
				if ( $matched_tag && (int) $matched_tag > 0 ) {
					return true;
				}
			}
		}

		// Si la regla no tiene ni productos, ni categorías, ni marcas ni etiquetas, aplica a todo el catálogo
		if ( empty( $rule['products'] ) && empty( $rule['categories'] ) && empty( $rule['brands'] ) && empty( $rule['tags'] ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Evalúa una regla unitaria en base al modo y la lista de países configurados.
	 *
	 * @param string $mode      'none', 'block' o 'allow_only'.
	 * @param array  $countries Lista de países asociados a la regla.
	 * @param string $country   País del cliente a comprobar.
	 * @return bool             True si bloquea, false si permite.
	 */
	public function evaluate_rule( $mode, $countries, $country ) {
		if ( empty( $mode ) || 'none' === $mode ) {
			return false;
		}

		$country = strtoupper( $country );

		if ( 'block' === $mode ) {
			return in_array( $country, $countries, true );
		}

		if ( 'allow_only' === $mode ) {
			if ( empty( $countries ) ) {
				return false;
			}
			return ! in_array( $country, $countries, true );
		}

		return false;
	}

	/**
	 * Valida los límites físicos globales o de reglas para un país dado.
	 *
	 * @param string        $country
	 * @param float         $weight
	 * @param float         $volume
	 * @param WP_Error|null $errors_object
	 * @return bool
	 */
	public function validate_physical_limits( $country, $weight, $volume, $errors_object = null ) {
		$enabled = get_option( 'srp_enable_physical_limits', 'no' );
		if ( 'yes' !== $enabled ) {
			return false;
		}

		$country = strtoupper( trim( $country ) );
		$limits  = get_option( 'srp_country_physical_limits', array() );

		$max_weight = null;
		$max_volume = null;

		// 1. Buscar regla en tabla específica
		if ( ! empty( $limits ) && is_array( $limits ) ) {
			foreach ( $limits as $limit_row ) {
				if ( ! empty( $limit_row['country'] ) && strtoupper( $limit_row['country'] ) === $country ) {
					$max_weight = isset( $limit_row['max_weight'] ) && '' !== $limit_row['max_weight'] ? (float) $limit_row['max_weight'] : null;
					$max_volume = isset( $limit_row['max_volume'] ) && '' !== $limit_row['max_volume'] ? (float) $limit_row['max_volume'] : null;
					break;
				}
			}
		}

		// 2. Fallback a límites globales por defecto
		if ( null === $max_weight && null === $max_volume ) {
			$default_weight = get_option( 'srp_default_max_weight', '' );
			$default_volume = get_option( 'srp_default_max_volume', '' );

			if ( '' !== $default_weight ) {
				$max_weight = (float) $default_weight;
			}
			if ( '' !== $default_volume ) {
				$max_volume = (float) $default_volume;
			}
		}

		$country_name = SRP_Helper::get_country_name( $country );
		$weight_unit  = SRP_Helper::get_weight_unit();
		$dim_unit     = SRP_Helper::get_dimension_unit();
		$has_error    = false;

		// Validación de Peso
		if ( null !== $max_weight && $max_weight > 0 && $weight > $max_weight ) {
			$has_error = true;
			$msg_weight = sprintf(
				/* translators: 1: Peso actual, 2: Unidad, 3: País, 4: Peso máx */
				__( 'El peso total del pedido (%1$s %2$s) supera el límite máximo permitido para %3$s (%4$s %2$s).', 'sale-restriction-pro' ),
				wc_format_localized_decimal( round( $weight, 2 ) ),
				esc_html( $weight_unit ),
				esc_html( $country_name ),
				wc_format_localized_decimal( round( $max_weight, 2 ) )
			);
			$this->add_notice_or_error( $msg_weight, 'physical_weight_error', $errors_object );
		}

		// Validación de Volumen
		if ( null !== $max_volume && $max_volume > 0 && $volume > $max_volume ) {
			$has_error = true;
			$msg_volume = sprintf(
				/* translators: 1: Volumen actual, 2: Unidad, 3: País, 4: Volumen máx */
				__( 'El volumen total del pedido (%1$s %2$s³) supera el límite máximo permitido para %3$s (%4$s %2$s³).', 'sale-restriction-pro' ),
				wc_format_localized_decimal( round( $volume, 2 ) ),
				esc_html( $dim_unit ),
				esc_html( $country_name ),
				wc_format_localized_decimal( round( $max_volume, 2 ) )
			);
			$this->add_notice_or_error( $msg_volume, 'physical_volume_error', $errors_object );
		}

		return $has_error;
	}

	/**
	 * Emite el error en el contexto adecuado.
	 */
	private function add_notice_or_error( $message, $error_code, $errors_object = null ) {
		if ( $errors_object instanceof WP_Error ) {
			$errors_object->add( $error_code, $message );
		} else {
			if ( function_exists( 'wc_has_notice' ) && ! wc_has_notice( $message, 'error' ) ) {
				wc_add_notice( $message, 'error' );
			}
		}
	}
}
