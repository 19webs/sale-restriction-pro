<?php
/**
 * Control de Visibilidad del Catálogo, Búsquedas, Precios y Avisos por País.
 *
 * @package SaleRestrictionPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SRP_Catalog_Visibility {

	/**
	 * Instancia del evaluador.
	 *
	 * @var SRP_Evaluator
	 */
	private $evaluator;

	/**
	 * Bandera para evitar recursión en pre_get_posts.
	 *
	 * @var bool
	 */
	private static $is_filtering = false;

	/**
	 * Constructor.
	 *
	 * @param SRP_Evaluator $evaluator
	 */
	public function __construct( SRP_Evaluator $evaluator ) {
		$this->evaluator = $evaluator;

		// 1. Ocultar productos en las consultas de tienda y categorías (WooCommerce Catalog Query).
		add_action( 'woocommerce_product_query', array( $this, 'filter_shop_catalog_query' ) );

		// 2. Ocultar productos en búsquedas de WordPress y WooCommerce (pre_get_posts).
		add_action( 'pre_get_posts', array( $this, 'filter_search_and_custom_queries' ), 20 );

		// 3. Ocultar productos en shortcodes de WooCommerce.
		add_filter( 'woocommerce_shortcode_products_query', array( $this, 'filter_shortcode_products_query' ), 20, 3 );

		// 4. Control de visibilidad unitaria de producto en WooCommerce / Blocks.
		add_filter( 'woocommerce_product_is_visible', array( $this, 'filter_product_is_visible' ), 20, 2 );

		// 5. Redirección o 404 al acceder por enlace directo a un producto con 'hide_complete'.
		add_action( 'template_redirect', array( $this, 'handle_direct_product_access' ) );

		// 6. Ocultar y sustituir precio cuando la acción es "hide_price_cart".
		add_filter( 'woocommerce_get_price_html', array( $this, 'filter_price_html' ), 20, 2 );

		// 7. Deshabilitar capacidad de compra si la acción es "hide_complete" o "hide_price_cart".
		add_filter( 'woocommerce_is_purchasable', array( $this, 'filter_is_purchasable' ), 20, 2 );

		// 8. Sustituir o esconder botón "Añadir al carrito" en los listados (loops) para "hide_price_cart".
		add_filter( 'woocommerce_loop_add_to_cart_link', array( $this, 'filter_loop_add_to_cart_button' ), 20, 2 );

		// 9. Mostrar aviso predefinido en la ficha de producto para "block_checkout" o "hide_price_cart".
		add_action( 'woocommerce_single_product_summary', array( $this, 'render_single_product_notice' ), 25 );

		// 10. Validar adición directa al carrito (por URL o petición rápida) para evitar evasiones.
		add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'validate_add_to_cart' ), 20, 3 );

		// 11. Ocultar términos de taxonomías restringidas (categorías, marcas, etiquetas) de listados y widgets.
		add_filter( 'get_terms_args', array( $this, 'filter_taxonomy_terms_args' ), 20, 2 );

		// 12. Ocultar enlaces a productos y categorías/marcas restringidas de los menús de navegación.
		add_filter( 'wp_get_nav_menu_items', array( $this, 'filter_nav_menu_items' ), 20, 3 );
		add_filter( 'wp_nav_menu_objects', array( $this, 'filter_nav_menu_objects' ), 20, 2 );

		// 13. Ocultar productos en la API REST de WooCommerce / WooCommerce Blocks.
		add_filter( 'woocommerce_rest_product_object_query', array( $this, 'filter_rest_product_query' ), 20, 2 );

		// 14. Integración con buscadores AJAX populares (FiboSearch, AWS, YITH, y temas con búsqueda en vivo).
		add_filter( 'dgwt/wcas/search_results/products', array( $this, 'filter_fibosearch_products' ), 20 );
		add_filter( 'dgwt/wcas/search_query/args', array( $this, 'filter_fibosearch_query_args' ), 20 );
		add_filter( 'dgwt/wcas/search_results/taxonomies', array( $this, 'filter_fibosearch_taxonomies' ), 20 );
		add_filter( 'dgwt/wcas/phrase_suggestions', array( $this, 'filter_fibosearch_taxonomies' ), 20 );
		add_filter( 'aws_search_results_products', array( $this, 'filter_aws_products' ), 20 );
		add_filter( 'aws_search_query_array', array( $this, 'filter_fibosearch_query_args' ), 20 );
		add_filter( 'yith_wcas_search_results', array( $this, 'filter_fibosearch_products' ), 20 );

		// 15. Inyectar estilos CSS para ocultar logotipos de marcas restringidas en menús y carruseles.
		add_action( 'wp_head', array( $this, 'render_restricted_terms_css' ), 100 );
	}

	/**
	 * Filtra la consulta principal del catálogo y categorías para excluir productos 'hide_complete'.
	 *
	 * @param WP_Query $q
	 */
	public function filter_shop_catalog_query( $q ) {
		if ( is_admin() || ! $q->is_main_query() || self::$is_filtering ) {
			return;
		}

		$country = SRP_Geolocation::get_customer_country();
		if ( empty( $country ) ) {
			return;
		}

		if ( $this->is_catalog_completely_hidden_for_country( $country ) ) {
			$q->set( 'post__in', array( 0 ) );
			return;
		}

		$hidden_ids = $this->get_hidden_complete_product_ids_for_country( $country );
		if ( ! empty( $hidden_ids ) ) {
			$post__not_in = (array) $q->get( 'post__not_in' );
			$q->set( 'post__not_in', array_unique( array_merge( $post__not_in, $hidden_ids ) ) );
		}
	}

	/**
	 * Filtra búsquedas y cualquier consulta de productos de WordPress/WooCommerce para ocultar 'hide_complete'.
	 * Cubre Elementor, bloques, widgets de catálogo y consultas personalizadas.
	 *
	 * @param WP_Query $query
	 */
	public function filter_search_and_custom_queries( $query ) {
		$is_admin_screen = is_admin() && ! ( defined( 'DOING_AJAX' ) && DOING_AJAX );
		if ( $is_admin_screen || self::$is_filtering ) {
			return;
		}

		if ( $query->get( 'srp_skip_filter' ) ) {
			return;
		}

		$post_type        = $query->get( 'post_type' );
		$is_product_query = false;

		if ( 'product' === $post_type || ( is_array( $post_type ) && in_array( 'product', $post_type, true ) ) ) {
			$is_product_query = true;
		} elseif ( $query->is_search() || $query->get( 's' ) ) {
			$is_product_query = true;
		} elseif ( empty( $post_type ) && ( $query->is_tax( 'product_cat' ) || $query->is_tax( 'product_tag' ) || $query->is_post_type_archive( 'product' ) ) ) {
			$is_product_query = true;
		}

		// También comprobar si alguna taxonomía de marcas está en la consulta
		if ( ! $is_product_query && empty( $post_type ) ) {
			foreach ( SRP_Helper::get_brand_taxonomies() as $btax ) {
				if ( $query->is_tax( $btax ) ) {
					$is_product_query = true;
					break;
				}
			}
		}

		if ( ! $is_product_query ) {
			return;
		}

		$country = SRP_Geolocation::get_customer_country();
		if ( empty( $country ) ) {
			return;
		}

		if ( $this->is_catalog_completely_hidden_for_country( $country ) ) {
			$query->set( 'post__in', array( 0 ) );
			return;
		}

		$hidden_ids = $this->get_hidden_complete_product_ids_for_country( $country );
		if ( ! empty( $hidden_ids ) ) {
			$post__not_in = (array) $query->get( 'post__not_in' );
			$query->set( 'post__not_in', array_unique( array_merge( $post__not_in, $hidden_ids ) ) );
		}
	}

	/**
	 * Filtra las consultas de la API REST de WooCommerce y WooCommerce Blocks (Gutenberg).
	 *
	 * @param array           $args
	 * @param WP_REST_Request $request
	 * @return array
	 */
	public function filter_rest_product_query( $args, $request ) {
		$country = SRP_Geolocation::get_customer_country();
		if ( empty( $country ) ) {
			return $args;
		}

		if ( $this->is_catalog_completely_hidden_for_country( $country ) ) {
			$args['include'] = array( 0 );
			return $args;
		}

		$hidden_ids = $this->get_hidden_complete_product_ids_for_country( $country );
		if ( ! empty( $hidden_ids ) ) {
			$exclude         = isset( $args['exclude'] ) ? (array) $args['exclude'] : array();
			$args['exclude'] = array_unique( array_merge( $exclude, $hidden_ids ) );
		}

		return $args;
	}

	/**
	 * Filtra las consultas generadas por shortcodes de productos de WooCommerce.
	 *
	 * @param array $query_args
	 * @param array $attributes
	 * @param string $type
	 * @return array
	 */
	public function filter_shortcode_products_query( $query_args, $attributes, $type ) {
		$country = SRP_Geolocation::get_customer_country();
		if ( empty( $country ) ) {
			return $query_args;
		}

		if ( $this->is_catalog_completely_hidden_for_country( $country ) ) {
			$query_args['post__in'] = array( 0 );
			return $query_args;
		}

		$hidden_ids = $this->get_hidden_complete_product_ids_for_country( $country );
		if ( ! empty( $hidden_ids ) ) {
			$post__not_in = isset( $query_args['post__not_in'] ) ? (array) $query_args['post__not_in'] : array();
			$query_args['post__not_in'] = array_unique( array_merge( $post__not_in, $hidden_ids ) );
		}

		return $query_args;
	}

	/**
	 * Filtra la visibilidad unitaria de un producto en WooCommerce.
	 * Solo retorna false si la regla activa para este producto es 'hide_complete'.
	 * Si es 'hide_price_cart' o 'block_checkout', se mantiene visible.
	 *
	 * @param bool $is_visible
	 * @param int  $product_id
	 * @return bool
	 */
	public function filter_product_is_visible( $is_visible, $product_id ) {
		if ( is_admin() ) {
			return $is_visible;
		}

		$country = SRP_Geolocation::get_customer_country();
		if ( empty( $country ) ) {
			return $is_visible;
		}

		if ( $this->is_catalog_completely_hidden_for_country( $country ) ) {
			return false;
		}

		$details = $this->evaluator->get_restriction_details( $product_id, $country );

		if ( $details['is_restricted'] && 'hide_complete' === $details['action'] ) {
			return false;
		}

		return $is_visible;
	}

	/**
	 * Gestiona el acceso por enlace directo a un producto o archivo de taxonomía (categoría/marca).
	 * Solo redirige o emite 404 si la restricción es 'hide_complete'.
	 */
	public function handle_direct_product_access() {
		if ( is_admin() ) {
			return;
		}

		$country = SRP_Geolocation::get_customer_country();
		if ( empty( $country ) ) {
			return;
		}

		// 1. Caso Ficha de Producto Individual
		if ( is_singular( 'product' ) ) {
			$product_id = get_queried_object_id();
			$details    = $this->evaluator->get_restriction_details( $product_id, $country );

			if ( $details['is_restricted'] && 'hide_complete' === $details['action'] ) {
				$notice = ! empty( $details['custom_notice_text'] ) ? $details['custom_notice_text'] : __( 'El producto solicitado no está disponible en tu país.', 'sale-restriction-pro' );
				$this->execute_direct_access_restriction( $notice );
			}
			return;
		}

		// 2. Caso Archivo de Taxonomía (Categoría, Marca, Etiqueta) completamente restringida
		$is_tax_archive = is_tax() || is_category() || is_tag();
		if ( ! $is_tax_archive && function_exists( 'is_product_category' ) && is_product_category() ) {
			$is_tax_archive = true;
		}
		if ( ! $is_tax_archive && function_exists( 'is_product_tag' ) && is_product_tag() ) {
			$is_tax_archive = true;
		}

		if ( $is_tax_archive ) {
			$queried_obj = get_queried_object();
			if ( $queried_obj && isset( $queried_obj->term_id ) ) {
				$hidden_terms = $this->get_hidden_taxonomy_term_ids_for_country( $country );
				if ( in_array( (int) $queried_obj->term_id, $hidden_terms, true ) ) {
					$notice = __( 'Esta categoría o marca no está disponible para tu país.', 'sale-restriction-pro' );
					$this->execute_direct_access_restriction( $notice );
				}
			}
		}
	}

	/**
	 * Ejecuta la acción de bloqueo por acceso directo (redirección a tienda, URL personalizada o 404).
	 *
	 * @param string $notice_text
	 */
	private function execute_direct_access_restriction( $notice_text = '' ) {
		$direct_action = get_option( 'srp_direct_access_action', 'redirect_shop' );
		$redirect_url  = get_option( 'srp_direct_access_redirect_url', '' );

		if ( 'custom_url' === $direct_action && ! empty( $redirect_url ) ) {
			wp_safe_redirect( esc_url_raw( $redirect_url ) );
			exit;
		} elseif ( 'redirect_shop' === $direct_action ) {
			$shop_url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
			$msg      = ! empty( $notice_text ) ? $notice_text : __( 'El contenido solicitado no está disponible en tu país.', 'sale-restriction-pro' );
			if ( function_exists( 'wc_add_notice' ) ) {
				wc_add_notice( $msg, 'notice' );
			}
			wp_safe_redirect( $shop_url ? $shop_url : home_url( '/' ) );
			exit;
		} else {
			global $wp_query;
			if ( isset( $wp_query ) && is_object( $wp_query ) ) {
				$wp_query->set_404();
			}
			status_header( 404 );
			nocache_headers();
			
			$template_404 = function_exists( 'get_404_template' ) ? get_404_template() : '';
			if ( ! empty( $template_404 ) && file_exists( $template_404 ) ) {
				include $template_404;
				exit;
			}
		}
	}

	/**
	 * Obtiene los IDs de términos de taxonomías (categorías, marcas, etiquetas)
	 * que deben estar completamente ocultos para un país dado.
	 *
	 * @param string $country
	 * @return array
	 */
	public function get_hidden_taxonomy_term_ids_for_country( $country ) {
		static $cache = array();
		if ( isset( $cache[ $country ] ) ) {
			return $cache[ $country ];
		}

		$rules = SRP_Rule::get_all_rules( array( 'post_status' => 'publish' ) );
		$hidden_term_ids = array();

		foreach ( $rules as $r ) {
			if ( 'hide_complete' !== $r['action'] ) {
				continue;
			}

			$applies = false;
			if ( 'block' === $r['mode'] && in_array( $country, $r['countries'], true ) ) {
				$applies = true;
			} elseif ( 'allow_only' === $r['mode'] && ! in_array( $country, $r['countries'], true ) ) {
				$applies = true;
			}

			if ( $applies ) {
				if ( ! empty( $r['categories'] ) && is_array( $r['categories'] ) ) {
					$hidden_term_ids = array_merge( $hidden_term_ids, $r['categories'] );
				}
				if ( ! empty( $r['brands'] ) && is_array( $r['brands'] ) ) {
					$hidden_term_ids = array_merge( $hidden_term_ids, $r['brands'] );
				}
				if ( ! empty( $r['tags'] ) && is_array( $r['tags'] ) ) {
					$hidden_term_ids = array_merge( $hidden_term_ids, $r['tags'] );
				}
			}
		}

		$cache[ $country ] = array_unique( array_map( 'absint', $hidden_term_ids ) );
		return $cache[ $country ];
	}

	/**
	 * Filtra los argumentos de get_terms para excluir categorías y marcas ocultas de widgets y listados.
	 *
	 * @param array $args
	 * @param array $taxonomies
	 * @return array
	 */
	public function filter_taxonomy_terms_args( $args, $taxonomies ) {
		if ( is_admin() ) {
			return $args;
		}

		$country = SRP_Geolocation::get_customer_country();
		if ( empty( $country ) ) {
			return $args;
		}

		$hidden_terms = $this->get_hidden_taxonomy_term_ids_for_country( $country );
		if ( ! empty( $hidden_terms ) ) {
			$exclude = isset( $args['exclude'] ) ? wp_parse_id_list( $args['exclude'] ) : array();
			$args['exclude'] = array_unique( array_merge( $exclude, $hidden_terms ) );
		}

		return $args;
	}

	/**
	 * Filtra los elementos de los menús de navegación para no mostrar enlaces
	 * a productos o taxonomías (marcas/categorías) completamente ocultos.
	 *
	 * @param array    $items
	 * @param WP_Term  $menu
	 * @param stdClass $args
	 * @return array
	 */
	public function filter_nav_menu_items( $items, $menu, $args ) {
		if ( is_admin() || empty( $items ) || ! is_array( $items ) ) {
			return $items;
		}

		$country = SRP_Geolocation::get_customer_country();
		if ( empty( $country ) ) {
			return $items;
		}

		$hidden_products = $this->get_hidden_complete_product_ids_for_country( $country );
		$hidden_terms    = $this->get_hidden_taxonomy_term_ids_for_country( $country );

		if ( empty( $hidden_products ) && empty( $hidden_terms ) ) {
			return $items;
		}

		$hidden_slugs = array();
		$hidden_names = array();
		foreach ( $hidden_terms as $tid ) {
			$t = get_term( (int) $tid );
			if ( $t && ! is_wp_error( $t ) ) {
				$hidden_slugs[] = $t->slug;
				$hidden_names[] = mb_strtolower( trim( $t->name ) );
			}
		}

		$removed_ids = array();

		foreach ( $items as $key => $item ) {
			$should_remove = false;

			// Coincidencia por producto
			if ( 'post_type' === $item->type && 'product' === $item->object && in_array( (int) $item->object_id, $hidden_products, true ) ) {
				$should_remove = true;
			}

			// Coincidencia por taxonomía
			if ( 'taxonomy' === $item->type && in_array( (int) $item->object_id, $hidden_terms, true ) ) {
				$should_remove = true;
			}

			// Coincidencia por URL de enlace personalizado hacia una marca/categoría oculta
			if ( ! empty( $item->url ) ) {
				foreach ( $hidden_slugs as $slug ) {
					if ( false !== strpos( $item->url, '/' . $slug . '/' ) || false !== strpos( $item->url, '/' . $slug ) || false !== strpos( $item->url, '=' . $slug ) ) {
						$should_remove = true;
						break;
					}
				}
			}

			// Coincidencia por título de la marca en el menú
			if ( ! empty( $item->title ) && in_array( mb_strtolower( trim( $item->title ) ), $hidden_names, true ) ) {
				$should_remove = true;
			}

			// Coincidencia si es un sub-elemento hijo de un elemento ya eliminado (ej: submenús)
			if ( ! empty( $item->menu_item_parent ) && in_array( (int) $item->menu_item_parent, $removed_ids, true ) ) {
				$should_remove = true;
			}

			if ( $should_remove ) {
				$removed_ids[] = (int) $item->ID;
				unset( $items[ $key ] );
			}
		}

		// Segunda pasada rápida para eliminar hijos de varios niveles
		foreach ( $items as $key => $item ) {
			if ( ! empty( $item->menu_item_parent ) && in_array( (int) $item->menu_item_parent, $removed_ids, true ) ) {
				$removed_ids[] = (int) $item->ID;
				unset( $items[ $key ] );
			}
		}

		return array_values( $items );
	}

	/**
	 * Filtra los objetos de menú ya ordenados (compatible con mega menús avanzados).
	 *
	 * @param array $items
	 * @param array $args
	 * @return array
	 */
	public function filter_nav_menu_objects( $items, $args ) {
		if ( empty( $items ) || ! is_array( $items ) ) {
			return $items;
		}
		return $this->filter_nav_menu_items( $items, null, $args );
	}

	/**
	 * Filtra los resultados de productos en buscadores AJAX (FiboSearch, YITH, etc.).
	 *
	 * @param array $products
	 * @return array
	 */
	public function filter_fibosearch_products( $products ) {
		if ( empty( $products ) || ! is_array( $products ) ) {
			return $products;
		}

		$country = SRP_Geolocation::get_customer_country();
		if ( empty( $country ) ) {
			return $products;
		}

		$hidden_ids = $this->get_hidden_complete_product_ids_for_country( $country );
		if ( empty( $hidden_ids ) ) {
			return $products;
		}

		foreach ( $products as $key => $product ) {
			$pid = 0;
			if ( is_object( $product ) ) {
				$pid = isset( $product->id ) ? (int) $product->id : ( isset( $product->ID ) ? (int) $product->ID : 0 );
			} elseif ( is_array( $product ) ) {
				$pid = isset( $product['id'] ) ? (int) $product['id'] : ( isset( $product['ID'] ) ? (int) $product['ID'] : 0 );
			}
			if ( $pid && in_array( $pid, $hidden_ids, true ) ) {
				unset( $products[ $key ] );
			}
		}

		return array_values( $products );
	}

	/**
	 * Filtra los argumentos de consulta en buscadores AJAX (FiboSearch, AWS).
	 *
	 * @param array $args
	 * @return array
	 */
	public function filter_fibosearch_query_args( $args ) {
		$country = SRP_Geolocation::get_customer_country();
		if ( empty( $country ) ) {
			return $args;
		}

		$hidden_ids = $this->get_hidden_complete_product_ids_for_country( $country );
		if ( ! empty( $hidden_ids ) ) {
			$post__not_in = isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array();
			$args['post__not_in'] = array_unique( array_merge( $post__not_in, $hidden_ids ) );
		}

		return $args;
	}

	/**
	 * Filtra sugerencias y taxonomías de marcas en buscadores AJAX.
	 *
	 * @param array $taxonomies
	 * @return array
	 */
	public function filter_fibosearch_taxonomies( $taxonomies ) {
		if ( empty( $taxonomies ) || ! is_array( $taxonomies ) ) {
			return $taxonomies;
		}

		$country = SRP_Geolocation::get_customer_country();
		if ( empty( $country ) ) {
			return $taxonomies;
		}

		$hidden_terms = $this->get_hidden_taxonomy_term_ids_for_country( $country );
		if ( empty( $hidden_terms ) ) {
			return $taxonomies;
		}

		foreach ( $taxonomies as $key => $term ) {
			$tid = 0;
			if ( is_object( $term ) ) {
				$tid = isset( $term->term_id ) ? (int) $term->term_id : ( isset( $term->id ) ? (int) $term->id : 0 );
			} elseif ( is_array( $term ) ) {
				$tid = isset( $term['term_id'] ) ? (int) $term['term_id'] : ( isset( $term['id'] ) ? (int) $term['id'] : 0 );
			}
			if ( $tid && in_array( $tid, $hidden_terms, true ) ) {
				unset( $taxonomies[ $key ] );
			}
		}

		return array_values( $taxonomies );
	}

	/**
	 * Filtra productos en Advanced Woo Search (AWS).
	 *
	 * @param array $products
	 * @return array
	 */
	public function filter_aws_products( $products ) {
		return $this->filter_fibosearch_products( $products );
	}

	/**
	 * Inyecta CSS contextual en el <head> para ocultar logotipos de marcas restringidas,
	 * bloques de mega menú o elementos visuales creados con maquetadores.
	 */
	public function render_restricted_terms_css() {
		if ( is_admin() ) {
			return;
		}

		$country = SRP_Geolocation::get_customer_country();
		if ( empty( $country ) ) {
			return;
		}

		$hidden_terms = $this->get_hidden_taxonomy_term_ids_for_country( $country );
		if ( empty( $hidden_terms ) ) {
			return;
		}

		$slugs = array();
		foreach ( $hidden_terms as $tid ) {
			$term = get_term( (int) $tid );
			if ( $term && ! is_wp_error( $term ) && ! empty( $term->slug ) ) {
				$slugs[] = sanitize_title( $term->slug );
			}
		}

		if ( empty( $slugs ) ) {
			return;
		}

		$css_selectors = array();
		foreach ( $slugs as $slug ) {
			$clean = esc_attr( $slug );
			$css_selectors[] = "a[href*='/{$clean}/']";
			$css_selectors[] = "a[href*='/{$clean}']";
			$css_selectors[] = "a[href*='={$clean}']";
			$css_selectors[] = "[data-brand*='{$clean}']";
			$css_selectors[] = ".brand-{$clean}";
			$css_selectors[] = ".menu-item-{$clean}";
			$css_selectors[] = "li:has(> a[href*='{$clean}'])";
		}

		echo "\n<!-- Sale Restriction Pro - Ocultación Visual de Marcas Restringidas -->\n";
		echo "<style id='srp-restricted-css'>\n";
		echo implode( ",\n", $css_selectors ) . " {\n";
		echo "    display: none !important;\n";
		echo "}\n";
		echo "</style>\n";
	}

	/**
	 * Sustituye el precio con un texto personalizado si la acción es "hide_price_cart".
	 *
	 * @param string     $price
	 * @param WC_Product $product
	 * @return string
	 */
	public function filter_price_html( $price, $product ) {
		if ( is_admin() || ! $product ) {
			return $price;
		}

		$country = SRP_Geolocation::get_customer_country();
		$details = $this->evaluator->get_restriction_details( $product->get_id(), $country );

		if ( $details['is_restricted'] && 'hide_price_cart' === $details['action'] ) {
			$custom_text = ! empty( $details['custom_price_text'] ) ? $details['custom_price_text'] : get_option( 'srp_custom_price_text', __( 'No disponible para tu país', 'sale-restriction-pro' ) );
			return '<span class="srp-restricted-price" style="color: #b32d2e; font-size: 14px; font-weight: 600;">' . esc_html( $custom_text ) . '</span>';
		}

		return $price;
	}

	/**
	 * Impide que un producto restringido con 'hide_complete' o 'hide_price_cart' sea comprable.
	 * Para 'block_checkout' se mantiene purchasable para mostrar la página de producto con su aviso.
	 *
	 * @param bool       $purchasable
	 * @param WC_Product $product
	 * @return bool
	 */
	public function filter_is_purchasable( $purchasable, $product ) {
		if ( ! $product || is_admin() ) {
			return $purchasable;
		}

		$country = SRP_Geolocation::get_customer_country();
		$details = $this->evaluator->get_restriction_details( $product->get_id(), $country );

		if ( $details['is_restricted'] && ( 'hide_complete' === $details['action'] || 'hide_price_cart' === $details['action'] ) ) {
			return false;
		}

		return $purchasable;
	}

	/**
	 * Sustituye o personaliza el botón de Añadir al Carrito en listados de catálogo.
	 *
	 * @param string     $button_html
	 * @param WC_Product $product
	 * @return string
	 */
	public function filter_loop_add_to_cart_button( $button_html, $product ) {
		if ( ! $product ) {
			return $button_html;
		}

		$country = SRP_Geolocation::get_customer_country();
		$details = $this->evaluator->get_restriction_details( $product->get_id(), $country );

		if ( $details['is_restricted'] && 'hide_price_cart' === $details['action'] ) {
			$btn_text = ! empty( $details['custom_button_text'] ) ? $details['custom_button_text'] : get_option( 'srp_custom_button_text', __( 'No disponible', 'sale-restriction-pro' ) );

			// Si el producto tiene habilitado contacto (email o whatsapp), el botón del catálogo dirige a la ficha del producto
			if ( ! empty( $details['enable_contact_email'] ) || ! empty( $details['enable_contact_whatsapp'] ) ) {
				return sprintf(
					'<a href="%1$s" class="button srp-custom-loop-btn" style="background: #2271b1; color: #fff;">%2$s</a>',
					esc_url( get_permalink( $product->get_id() ) ),
					esc_html( $btn_text )
				);
			} else {
				return sprintf(
					'<span class="button disabled srp-custom-loop-btn" style="opacity: 0.6; cursor: not-allowed;">%s</span>',
					esc_html( $btn_text )
				);
			}
		}

		return $button_html;
	}

	/**
	 * Muestra un aviso predefinido en la página individual de producto
	 * para las opciones 'block_checkout' o 'hide_price_cart', junto con los botones de contacto si están activos.
	 */
	public function render_single_product_notice() {
		if ( ! is_singular( 'product' ) ) {
			return;
		}

		$product_id = get_queried_object_id();
		$country    = SRP_Geolocation::get_customer_country();
		$details    = $this->evaluator->get_restriction_details( $product_id, $country );

		if ( ! $details['is_restricted'] ) {
			return;
		}

		$notice_text = ! empty( $details['custom_notice_text'] ) ? $details['custom_notice_text'] : get_option( 'srp_custom_notice_text', __( 'Producto no disponible para tu país', 'sale-restriction-pro' ) );
		$product     = wc_get_product( $product_id );

		if ( 'block_checkout' === $details['action'] ) {
			?>
			<div class="srp-single-notice srp-notice-warning" style="margin: 15px 0; padding: 12px 16px; background: #fff8e5; border-left: 4px solid #dba617; border-radius: 4px; color: #614700; font-size: 14px; line-height: 1.5;">
				<strong><?php esc_html_e( 'Aviso de envío:', 'sale-restriction-pro' ); ?></strong>
				<span><?php echo esc_html( $notice_text ); ?></span>
			</div>
			<?php
		} elseif ( 'hide_price_cart' === $details['action'] ) {
			?>
			<div class="srp-single-notice srp-notice-danger" style="margin: 15px 0; padding: 12px 16px; background: #fdf2f2; border-left: 4px solid #d63638; border-radius: 4px; color: #781c1d; font-size: 14px; line-height: 1.5;">
				<strong><?php esc_html_e( 'Disponibilidad:', 'sale-restriction-pro' ); ?></strong>
				<span><?php echo esc_html( $notice_text ); ?></span>
			</div>
			<?php
		}

		// Botones de Contacto (Email y WhatsApp)
		$has_email = ! empty( $details['enable_contact_email'] );
		$has_wa    = ! empty( $details['enable_contact_whatsapp'] );

		if ( $has_email || $has_wa ) {
			$wa_url = $has_wa ? SRP_Contact::get_whatsapp_url( $product, $country, $details['contact_whatsapp'] ) : '';
			?>
			<div class="srp-contact-actions">
				<?php if ( $has_email ) : ?>
					<button type="button" class="srp-contact-btn srp-email-btn" id="srp_btn_open_modal">
						<?php esc_html_e( 'Contactar con la tienda', 'sale-restriction-pro' ); ?>
					</button>
				<?php endif; ?>

				<?php if ( $has_wa && ! empty( $wa_url ) ) : ?>
					<a href="<?php echo esc_url( $wa_url ); ?>" target="_blank" rel="noopener noreferrer" class="srp-contact-btn srp-whatsapp-btn">
						<?php esc_html_e( 'Contactar por WhatsApp', 'sale-restriction-pro' ); ?>
					</a>
				<?php endif; ?>
			</div>

			<?php if ( $has_email ) : ?>
				<!-- MODAL DE CONTACTO POR EMAIL -->
				<div id="srp_contact_modal" class="srp-modal-backdrop" style="display:none;">
					<div class="srp-modal-window">
						<div class="srp-modal-header">
							<h3 class="srp-modal-title"><?php esc_html_e( 'Contactar con la tienda', 'sale-restriction-pro' ); ?></h3>
							<button type="button" class="srp-modal-close" id="srp_btn_close_modal" aria-label="<?php esc_attr_e( 'Cerrar', 'sale-restriction-pro' ); ?>">&times;</button>
						</div>
						<div class="srp-modal-body">
							<p class="srp-modal-subtitle">
								<?php printf( esc_html__( 'Consulta sobre: %s', 'sale-restriction-pro' ), '<strong>' . esc_html( $product ? $product->get_name() : '' ) . '</strong>' ); ?>
							</p>
							<form id="srp_contact_form" method="post">
								<input type="hidden" name="action" value="srp_submit_contact_form" />
								<input type="hidden" name="product_id" value="<?php echo esc_attr( $product_id ); ?>" />
								<input type="hidden" name="country" value="<?php echo esc_attr( $country ); ?>" />
								<input type="hidden" name="nonce" value="<?php echo esc_attr( wp_create_nonce( 'srp_contact_nonce' ) ); ?>" />
								<input type="text" name="srp_hp_check" value="" style="display:none !important;" tabindex="-1" autocomplete="off" />

								<div class="srp-field-group">
									<label for="srp_input_name"><?php esc_html_e( 'Nombre *', 'sale-restriction-pro' ); ?></label>
									<input type="text" id="srp_input_name" name="name" required class="input-text" />
								</div>

								<div class="srp-field-group">
									<label for="srp_input_company"><?php esc_html_e( 'Empresa', 'sale-restriction-pro' ); ?></label>
									<input type="text" id="srp_input_company" name="company" class="input-text" />
								</div>

								<div style="display: flex; gap: 12px; flex-wrap: wrap;">
									<div class="srp-field-group" style="flex: 1; min-width: 200px;">
										<label for="srp_input_email"><?php esc_html_e( 'Email *', 'sale-restriction-pro' ); ?></label>
										<input type="email" id="srp_input_email" name="email" required class="input-text" />
									</div>
									<div class="srp-field-group" style="flex: 1; min-width: 200px;">
										<label for="srp_input_phone"><?php esc_html_e( 'Teléfono de contacto *', 'sale-restriction-pro' ); ?></label>
										<input type="tel" id="srp_input_phone" name="phone" required class="input-text" />
									</div>
								</div>

								<div class="srp-field-group">
									<label for="srp_input_message"><?php esc_html_e( 'Mensaje *', 'sale-restriction-pro' ); ?></label>
									<textarea id="srp_input_message" name="message" rows="4" required class="input-text" placeholder="<?php esc_attr_e( 'Escribe aquí tu consulta o solicitud...', 'sale-restriction-pro' ); ?>"></textarea>
								</div>

								<div class="srp-form-alert" style="display:none; margin: 12px 0;"></div>

								<div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 15px;">
									<button type="button" class="button" id="srp_btn_cancel_modal"><?php esc_html_e( 'Cancelar', 'sale-restriction-pro' ); ?></button>
									<button type="submit" class="button button-primary" id="srp_btn_submit_contact"><?php esc_html_e( 'Enviar Consulta', 'sale-restriction-pro' ); ?></button>
								</div>
							</form>
						</div>
					</div>
				</div>
			<?php endif; ?>
		<?php
		}
	}

	/**
	 * Impide añadir al carrito mediante URL directa o llamadas AJAX para productos restringidos.
	 *
	 * @param bool $passed
	 * @param int  $product_id
	 * @param int  $quantity
	 * @return bool
	 */
	public function validate_add_to_cart( $passed, $product_id, $quantity ) {
		$country = SRP_Geolocation::get_customer_country();
		$details = $this->evaluator->get_restriction_details( $product_id, $country );

		if ( $details['is_restricted'] && ( 'hide_complete' === $details['action'] || 'hide_price_cart' === $details['action'] ) ) {
			$msg = ! empty( $details['custom_notice_text'] ) ? $details['custom_notice_text'] : get_option( 'srp_custom_notice_text', __( 'Producto no disponible para tu país', 'sale-restriction-pro' ) );
			wc_add_notice( $msg, 'error' );
			return false;
		}

		return $passed;
	}

	/**
	 * Determina si todo el catálogo de la tienda está completamente oculto para un país.
	 * Ocurre si hay bloqueo global, si el país está fuera del alcance de WooCommerce,
	 * o si existe una regla activa con hide_complete que aplica a toda la tienda.
	 *
	 * @param string $country
	 * @return bool
	 */
	public function is_catalog_completely_hidden_for_country( $country ) {
		static $cache = array();
		$country = strtoupper( trim( $country ) );
		if ( isset( $cache[ $country ] ) ) {
			return $cache[ $country ];
		}

		// Nivel 0: Bloqueo global de la tienda
		$global_blocked = get_option( 'srp_global_blocked_countries', array() );
		if ( is_array( $global_blocked ) && in_array( $country, array_map( 'strtoupper', $global_blocked ), true ) ) {
			$global_action = get_option( 'srp_global_restriction_action', 'hide_complete' );
			if ( 'hide_complete' === $global_action ) {
				$cache[ $country ] = true;
				return true;
			}
		}

		// Nivel 0B: Alcance WC
		$scope = get_option( 'srp_countries_scope', 'all' );
		if ( 'wc_allowed' === $scope && function_exists( 'WC' ) && WC() && isset( WC()->countries ) && method_exists( WC()->countries, 'get_allowed_countries' ) ) {
			$allowed = WC()->countries->get_allowed_countries();
			if ( is_array( $allowed ) && ! empty( $allowed ) && ! in_array( $country, array_keys( $allowed ), true ) ) {
				$cache[ $country ] = true;
				return true;
			}
		}

		// Nivel 2: Reglas activas con hide_complete aplicables a toda la tienda
		$rules = SRP_Rule::get_all_rules( array( 'post_status' => 'publish' ) );
		foreach ( $rules as $r ) {
			if ( 'hide_complete' !== $r['action'] ) {
				continue;
			}
			$applies = false;
			if ( 'block' === $r['mode'] && in_array( $country, $r['countries'], true ) ) {
				$applies = true;
			} elseif ( 'allow_only' === $r['mode'] && ! in_array( $country, $r['countries'], true ) ) {
				$applies = true;
			}
			if ( $applies ) {
				// Si no tiene categorías, ni marcas, ni etiquetas, ni productos -> aplica a TODA la tienda
				if ( empty( $r['categories'] ) && empty( $r['brands'] ) && empty( $r['tags'] ) && empty( $r['products'] ) ) {
					$cache[ $country ] = true;
					return true;
				}
			}
		}

		$cache[ $country ] = false;
		return false;
	}

	/**
	 * Obtiene los IDs de productos con acción 'hide_complete' para un país determinado.
	 * Optimizado para ejecutar sin consultas WP_Query ni recursión de pre_get_posts,
	 * consultando relaciones directamente en la base de datos para máxima fiabilidad.
	 *
	 * @param string $country
	 * @return array
	 */
	public function get_hidden_complete_product_ids_for_country( $country ) {
		static $cache = array();

		$country = strtoupper( trim( $country ) );
		if ( isset( $cache[ $country ] ) ) {
			return $cache[ $country ];
		}

		$rules              = SRP_Rule::get_all_rules( array( 'post_status' => 'publish' ) );
		$hidden_product_ids = array();
		global $wpdb;

		foreach ( $rules as $r ) {
			if ( 'hide_complete' !== $r['action'] ) {
				continue;
			}

			$applies = false;
			if ( 'block' === $r['mode'] && in_array( $country, $r['countries'], true ) ) {
				$applies = true;
			} elseif ( 'allow_only' === $r['mode'] && ! in_array( $country, $r['countries'], true ) ) {
				$applies = true;
			}

			if ( ! $applies ) {
				continue;
			}

			// 1. Productos directos asignados en la regla
			if ( ! empty( $r['products'] ) && is_array( $r['products'] ) ) {
				$hidden_product_ids = array_merge( $hidden_product_ids, $r['products'] );
			}

			// 2. Por Categorías (incluyendo subcategorías hijas)
			if ( ! empty( $r['categories'] ) && is_array( $r['categories'] ) ) {
				$all_cat_ids = array();
				foreach ( $r['categories'] as $cat_id ) {
					$all_cat_ids[] = (int) $cat_id;
					if ( function_exists( 'get_term_children' ) ) {
						$children = get_term_children( (int) $cat_id, 'product_cat' );
						if ( ! is_wp_error( $children ) && ! empty( $children ) ) {
							$all_cat_ids = array_merge( $all_cat_ids, $children );
						}
					}
				}
				$all_cat_ids = array_filter( array_unique( array_map( 'absint', $all_cat_ids ) ) );
				if ( ! empty( $all_cat_ids ) && isset( $wpdb ) && is_object( $wpdb ) ) {
					$cat_pids = $wpdb->get_col( "
						SELECT DISTINCT tr.object_id 
						FROM {$wpdb->term_relationships} tr
						INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
						WHERE tt.term_id IN (" . implode( ',', $all_cat_ids ) . ")
					" );
					if ( ! empty( $cat_pids ) ) {
						$hidden_product_ids = array_merge( $hidden_product_ids, array_map( 'absint', $cat_pids ) );
					}
				}
			}

			// 3. Por Marcas (busca en cualquier taxonomía donde resida el término de la marca)
			if ( ! empty( $r['brands'] ) && is_array( $r['brands'] ) ) {
				$brand_term_ids = array_filter( array_unique( array_map( 'absint', $r['brands'] ) ) );
				if ( ! empty( $brand_term_ids ) && isset( $wpdb ) && is_object( $wpdb ) ) {
					$brand_pids = $wpdb->get_col( "
						SELECT DISTINCT tr.object_id 
						FROM {$wpdb->term_relationships} tr
						INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
						WHERE tt.term_id IN (" . implode( ',', $brand_term_ids ) . ")
					" );
					if ( ! empty( $brand_pids ) ) {
						$hidden_product_ids = array_merge( $hidden_product_ids, array_map( 'absint', $brand_pids ) );
					}
				}
			}

			// 4. Por Etiquetas
			if ( ! empty( $r['tags'] ) && is_array( $r['tags'] ) ) {
				$tag_term_ids = array_filter( array_unique( array_map( 'absint', $r['tags'] ) ) );
				if ( ! empty( $tag_term_ids ) && isset( $wpdb ) && is_object( $wpdb ) ) {
					$tag_pids = $wpdb->get_col( "
						SELECT DISTINCT tr.object_id 
						FROM {$wpdb->term_relationships} tr
						INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
						WHERE tt.term_id IN (" . implode( ',', $tag_term_ids ) . ")
					" );
					if ( ! empty( $tag_pids ) ) {
						$hidden_product_ids = array_merge( $hidden_product_ids, array_map( 'absint', $tag_pids ) );
					}
				}
			}
		}

		// 5. Excepciones manuales a nivel de producto individual (_srp_override_rules = 'yes')
		if ( isset( $wpdb ) && is_object( $wpdb ) && ! empty( $wpdb->postmeta ) ) {
			$overrides = $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_srp_override_rules' AND meta_value = 'yes'" );
			if ( ! empty( $overrides ) ) {
				foreach ( $overrides as $opid ) {
					$details = $this->evaluator->get_restriction_details( (int) $opid, $country );
					if ( $details['is_restricted'] && 'hide_complete' === $details['action'] ) {
						$hidden_product_ids[] = (int) $opid;
					} else {
						// Si la excepción del producto lo autoriza o cambia el efecto a visible en tienda, removerlo de la lista de ocultos
						$hidden_product_ids = array_diff( $hidden_product_ids, array( (int) $opid ) );
					}
				}
			}
		}

		$cache[ $country ] = array_values( array_unique( array_map( 'absint', $hidden_product_ids ) ) );
		return $cache[ $country ];
	}
}
