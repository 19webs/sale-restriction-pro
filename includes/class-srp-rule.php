<?php
/**
 * Modelo y Gestor de Reglas de Restricción (Motor de Reglas Centralizado).
 *
 * @package SaleRestrictionPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SRP_Rule {

	const POST_TYPE = 'srp_rule';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register_post_type' ), 5 );
	}

	/**
	 * Registra el Custom Post Type para almacenar las Reglas de Restricción.
	 */
	public function register_post_type() {
		$args = array(
			'label'               => __( 'Reglas de Restricción', 'sale-restriction-pro' ),
			'public'              => false,
			'publicly_queryable'  => false,
			'show_ui'             => false, // Usamos nuestra propia interfaz personalizada
			'show_in_menu'        => false,
			'query_var'           => false,
			'rewrite'             => false,
			'capability_type'     => 'post',
			'has_archive'         => false,
			'hierarchical'        => false,
			'supports'            => array( 'title' ),
		);

		register_post_type( self::POST_TYPE, $args );
	}

	/**
	 * Obtiene todas las reglas de restricción registradas.
	 *
	 * @param array $args Argumentos de consulta (opcional).
	 * @return array Array de objetos de regla formateados.
	 */
	public static function get_all_rules( $args = array() ) {
		$defaults = array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => array( 'publish', 'draft' ),
			'posts_per_page' => -1,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);

		$query_args = wp_parse_args( $args, $defaults );
		$posts      = get_posts( $query_args );
		$rules      = array();

		foreach ( $posts as $post ) {
			$rules[] = self::format_rule_data( $post->ID );
		}

		return $rules;
	}

	/**
	 * Obtiene una regla específica por su ID.
	 *
	 * @param int $rule_id
	 * @return array|null
	 */
	public static function get_rule( $rule_id ) {
		$post = get_post( $rule_id );
		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return null;
		}

		return self::format_rule_data( $rule_id );
	}

	/**
	 * Formatea los datos y metadatos de una regla para fácil consumo.
	 *
	 * @param int $rule_id
	 * @return array
	 */
	public static function format_rule_data( $rule_id ) {
		$post = get_post( $rule_id );
		if ( ! $post ) {
			return array();
		}

		$countries        = (array) get_post_meta( $rule_id, '_srp_countries', true );
		$categories       = (array) get_post_meta( $rule_id, '_srp_categories', true );
		$brands           = (array) get_post_meta( $rule_id, '_srp_brands', true );
		$tags             = (array) get_post_meta( $rule_id, '_srp_tags', true );
		$products         = (array) get_post_meta( $rule_id, '_srp_products', true );
		$exclude_products = (array) get_post_meta( $rule_id, '_srp_exclude_products', true );

		return array(
			'id'                  => $post->ID,
			'title'               => $post->post_title,
			'status'              => $post->post_status, // 'publish' = activa, 'draft' = inactiva
			'is_active'           => 'publish' === $post->post_status,
			'mode'                => get_post_meta( $rule_id, '_srp_mode', true ) ? get_post_meta( $rule_id, '_srp_mode', true ) : 'block', // 'block' o 'allow_only'
			'action'              => get_post_meta( $rule_id, '_srp_action', true ) ? get_post_meta( $rule_id, '_srp_action', true ) : 'hide_complete', // 'hide_complete', 'hide_price_cart', 'block_checkout'
			'countries'           => array_filter( array_map( 'strtoupper', $countries ) ),
			'categories'          => array_filter( array_map( 'absint', $categories ) ),
			'brands'              => array_filter( array_map( 'absint', $brands ) ),
			'tags'                => array_filter( array_map( 'absint', $tags ) ),
			'products'            => array_filter( array_map( 'absint', $products ) ),
			'exclude_products'    => array_filter( array_map( 'absint', $exclude_products ) ),
			'max_weight'          => get_post_meta( $rule_id, '_srp_max_weight', true ),
			'max_volume'          => get_post_meta( $rule_id, '_srp_max_volume', true ),
			'custom_notice_text'      => get_post_meta( $rule_id, '_srp_custom_notice_text', true ),
			'custom_price_text'       => get_post_meta( $rule_id, '_srp_custom_price_text', true ),
			'custom_button_text'      => get_post_meta( $rule_id, '_srp_custom_button_text', true ),
			'enable_contact_email'    => get_post_meta( $rule_id, '_srp_enable_contact_email', true ) ? get_post_meta( $rule_id, '_srp_enable_contact_email', true ) : '0',
			'enable_contact_whatsapp' => get_post_meta( $rule_id, '_srp_enable_contact_whatsapp', true ) ? get_post_meta( $rule_id, '_srp_enable_contact_whatsapp', true ) : '0',
			'rule_contact_email'      => get_post_meta( $rule_id, '_srp_rule_contact_email', true ),
			'rule_contact_whatsapp'   => get_post_meta( $rule_id, '_srp_rule_contact_whatsapp', true ),
			'date_created'        => $post->post_date,
		);
	}

	/**
	 * Guarda o actualiza una regla de restricción.
	 *
	 * @param array $data Datos del formulario.
	 * @return int|WP_Error ID de la regla creada/actualizada.
	 */
	public static function save_rule( $data ) {
		$rule_id = isset( $data['rule_id'] ) ? absint( $data['rule_id'] ) : 0;
		$title   = ! empty( $data['title'] ) ? sanitize_text_field( $data['title'] ) : __( 'Regla sin título', 'sale-restriction-pro' );
		$status  = ! empty( $data['is_active'] ) ? 'publish' : 'draft';

		$post_data = array(
			'post_title'  => $title,
			'post_type'   => self::POST_TYPE,
			'post_status' => $status,
		);

		if ( $rule_id > 0 ) {
			$post_data['ID'] = $rule_id;
			$result_id       = wp_update_post( $post_data );
		} else {
			$result_id = wp_insert_post( $post_data );
		}

		if ( is_wp_error( $result_id ) || 0 === $result_id ) {
			return $result_id;
		}

		// Guardar metadatos
		$mode   = isset( $data['mode'] ) && in_array( $data['mode'], array( 'block', 'allow_only' ), true ) ? $data['mode'] : 'block';
		$action = isset( $data['action'] ) && in_array( $data['action'], array( 'hide_complete', 'hide_price_cart', 'block_checkout' ), true ) ? $data['action'] : 'hide_complete';

		update_post_meta( $result_id, '_srp_mode', $mode );
		update_post_meta( $result_id, '_srp_action', $action );

		$countries = isset( $data['countries'] ) ? SRP_Helper::sanitize_country_array( (array) $data['countries'] ) : array();
		update_post_meta( $result_id, '_srp_countries', $countries );

		$categories = isset( $data['categories'] ) ? array_map( 'absint', (array) $data['categories'] ) : array();
		update_post_meta( $result_id, '_srp_categories', array_filter( $categories ) );

		$brands = isset( $data['brands'] ) ? array_map( 'absint', (array) $data['brands'] ) : array();
		update_post_meta( $result_id, '_srp_brands', array_filter( $brands ) );

		$tags = isset( $data['tags'] ) ? array_map( 'absint', (array) $data['tags'] ) : array();
		update_post_meta( $result_id, '_srp_tags', array_filter( $tags ) );

		$products = isset( $data['products'] ) ? array_map( 'absint', (array) $data['products'] ) : array();
		update_post_meta( $result_id, '_srp_products', array_filter( $products ) );

		$exclude_products = isset( $data['exclude_products'] ) ? array_map( 'absint', (array) $data['exclude_products'] ) : array();
		update_post_meta( $result_id, '_srp_exclude_products', array_filter( $exclude_products ) );

		$max_weight = isset( $data['max_weight'] ) && '' !== trim( $data['max_weight'] ) ? (float) $data['max_weight'] : '';
		$max_volume = isset( $data['max_volume'] ) && '' !== trim( $data['max_volume'] ) ? (float) $data['max_volume'] : '';
		update_post_meta( $result_id, '_srp_max_weight', $max_weight );
		update_post_meta( $result_id, '_srp_max_volume', $max_volume );

		$custom_notice_text      = isset( $data['custom_notice_text'] ) ? sanitize_text_field( $data['custom_notice_text'] ) : '';
		$custom_price_text       = isset( $data['custom_price_text'] ) ? sanitize_text_field( $data['custom_price_text'] ) : '';
		$custom_button_text      = isset( $data['custom_button_text'] ) ? sanitize_text_field( $data['custom_button_text'] ) : '';
		$enable_contact_email    = ! empty( $data['enable_contact_email'] ) ? '1' : '0';
		$enable_contact_whatsapp = ! empty( $data['enable_contact_whatsapp'] ) ? '1' : '0';
		$rule_contact_email      = isset( $data['rule_contact_email'] ) ? sanitize_email( $data['rule_contact_email'] ) : '';
		$rule_contact_whatsapp   = isset( $data['rule_contact_whatsapp'] ) ? sanitize_text_field( $data['rule_contact_whatsapp'] ) : '';

		update_post_meta( $result_id, '_srp_custom_notice_text', $custom_notice_text );
		update_post_meta( $result_id, '_srp_custom_price_text', $custom_price_text );
		update_post_meta( $result_id, '_srp_custom_button_text', $custom_button_text );
		update_post_meta( $result_id, '_srp_enable_contact_email', $enable_contact_email );
		update_post_meta( $result_id, '_srp_enable_contact_whatsapp', $enable_contact_whatsapp );
		update_post_meta( $result_id, '_srp_rule_contact_email', $rule_contact_email );
		update_post_meta( $result_id, '_srp_rule_contact_whatsapp', $rule_contact_whatsapp );
		delete_post_meta( $result_id, '_srp_custom_button_url' );

		return $result_id;
	}

	/**
	 * Alterna el estado activo/inactivo de una regla.
	 *
	 * @param int $rule_id
	 * @return bool
	 */
	public static function toggle_status( $rule_id ) {
		$post = get_post( $rule_id );
		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return false;
		}

		$new_status = 'publish' === $post->post_status ? 'draft' : 'publish';
		wp_update_post( array(
			'ID'          => $rule_id,
			'post_status' => $new_status,
		) );

		return true;
	}

	/**
	 * Duplica una regla existente.
	 *
	 * @param int $rule_id
	 * @return int|false Nuevo ID de la regla.
	 */
	public static function duplicate_rule( $rule_id ) {
		$rule = self::get_rule( $rule_id );
		if ( ! $rule ) {
			return false;
		}

		$rule['rule_id'] = 0;
		$rule['title']   = $rule['title'] . ' (' . __( 'Copia', 'sale-restriction-pro' ) . ')';
		$rule['is_active'] = false; // Las copias se crean inactivas por seguridad

		return self::save_rule( $rule );
	}

	/**
	 * Elimina una regla.
	 *
	 * @param int $rule_id
	 * @return bool
	 */
	public static function delete_rule( $rule_id ) {
		return (bool) wp_delete_post( $rule_id, true );
	}

	/**
	 * Obtiene los IDs de productos que son cubiertos por una regla.
	 *
	 * @param array $rule
	 * @return array Array de IDs de productos.
	 */
	public static function get_rule_product_ids( $rule ) {
		$product_ids = ! empty( $rule['products'] ) ? (array) $rule['products'] : array();

		// Por categorías
		if ( ! empty( $rule['categories'] ) ) {
			$cat_products = get_posts( array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'tax_query'      => array(
					array(
						'taxonomy' => 'product_cat',
						'field'    => 'term_id',
						'terms'    => $rule['categories'],
					),
				),
			) );
			$product_ids = array_merge( $product_ids, $cat_products );
		}

		// Por marcas
		if ( ! empty( $rule['brands'] ) ) {
			$brand_taxonomies = SRP_Helper::get_brand_taxonomies();
			foreach ( $brand_taxonomies as $btax ) {
				if ( taxonomy_exists( $btax ) ) {
					$brand_products = get_posts( array(
						'post_type'      => 'product',
						'post_status'    => 'publish',
						'posts_per_page' => -1,
						'fields'         => 'ids',
						'tax_query'      => array(
							array(
								'taxonomy' => $btax,
								'field'    => 'term_id',
								'terms'    => $rule['brands'],
							),
						),
					) );
					$product_ids = array_merge( $product_ids, $brand_products );
				}
			}
		}

		// Por etiquetas
		if ( ! empty( $rule['tags'] ) ) {
			$tag_products = get_posts( array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'tax_query'      => array(
					array(
						'taxonomy' => 'product_tag',
						'field'    => 'term_id',
						'terms'    => $rule['tags'],
					),
				),
			) );
			$product_ids = array_merge( $product_ids, $tag_products );
		}

		// Eliminar duplicados y excluir excepciones
		$product_ids = array_unique( $product_ids );
		if ( ! empty( $rule['exclude_products'] ) ) {
			$product_ids = array_diff( $product_ids, $rule['exclude_products'] );
		}

		return array_values( $product_ids );
	}

	/**
	 * Motor Inteligente Anti-Conflictos:
	 * Comprueba si la regla actual entra en contradicción con alguna otra regla ACTIVA.
	 * Un conflicto ocurre cuando dos reglas activas afectan al MISMO país y al MISMO producto,
	 * pero tienen modos opuestos (ej: una bloquea y otra permite exclusivamente).
	 *
	 * @param int        $rule_id
	 * @param array|null $candidate_rule Datos a comprobar antes de guardar (o null para la guardada).
	 * @return array     Array de conflictos encontrados.
	 */
	public static function detect_conflicts( $rule_id, $candidate_rule = null ) {
		$target_rule = $candidate_rule ? $candidate_rule : self::get_rule( $rule_id );
		if ( ! $target_rule || empty( $target_rule['countries'] ) ) {
			return array();
		}

		$all_active_rules = self::get_all_rules( array( 'post_status' => 'publish' ) );
		$conflicts        = array();

		$target_products = self::get_rule_product_ids( $target_rule );
		if ( empty( $target_products ) ) {
			return array();
		}

		foreach ( $all_active_rules as $other_rule ) {
			if ( $other_rule['id'] === $target_rule['id'] ) {
				continue; // No comparar consigo misma
			}

			// 1. ¿Comparten países?
			$overlapping_countries = array_intersect( $target_rule['countries'], $other_rule['countries'] );
			if ( empty( $overlapping_countries ) ) {
				continue;
			}

			// 2. ¿Comparten productos?
			$other_products       = self::get_rule_product_ids( $other_rule );
			$overlapping_products = array_intersect( $target_products, $other_products );
			if ( empty( $overlapping_products ) ) {
				continue;
			}

			// 3. ¿Tienen modos o acciones contradictorias?
			// Ejemplo: Una regla dice "Bloquear en Portugal" y otra dice "Permitir solo en Portugal" para el mismo producto.
			$is_conflict = ( $target_rule['mode'] !== $other_rule['mode'] ) || ( $target_rule['action'] !== $other_rule['action'] );

			if ( $is_conflict ) {
				$sample_products = array();
				foreach ( array_slice( $overlapping_products, 0, 3 ) as $pid ) {
					$sample_products[] = get_the_title( $pid );
				}

				$conflicts[] = array(
					'conflicting_rule_id'    => $other_rule['id'],
					'conflicting_rule_title' => $other_rule['title'],
					'countries'              => array_values( $overlapping_countries ),
					'product_count'          => count( $overlapping_products ),
					'sample_products'        => $sample_products,
					'message'                => sprintf(
						/* translators: 1: Título regla conflictiva, 2: Países, 3: Cantidad productos */
						__( 'Conflicto con la regla activa "%1$s" en %2$s para %3$d producto(s). Ambas reglas definen comportamientos contradictorios.', 'sale-restriction-pro' ),
						$other_rule['title'],
						implode( ', ', $overlapping_countries ),
						count( $overlapping_products )
					),
				);
			}
		}

		return $conflicts;
	}
}
