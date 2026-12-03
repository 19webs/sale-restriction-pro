<?php
/**
 * Pestaña en la Ficha de Producto: Información de Reglas y Excepción Directa.
 *
 * @package SaleRestrictionPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SRP_Product_Meta {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_filter( 'woocommerce_product_data_tabs', array( $this, 'add_product_data_tab' ) );
		add_action( 'woocommerce_product_data_panels', array( $this, 'render_product_data_panel' ) );
		add_action( 'woocommerce_process_product_meta', array( $this, 'save_product_fields' ) );
	}

	/**
	 * Registra la pestaña en el metabox de datos del producto.
	 *
	 * @param array $tabs
	 * @return array
	 */
	public function add_product_data_tab( $tabs ) {
		$tabs['srp_country_restrictions'] = array(
			'label'    => __( 'Restricción País', 'sale-restriction-pro' ),
			'target'   => 'srp_country_restrictions_data',
			'class'    => array( 'show_if_simple', 'show_if_variable', 'show_if_grouped', 'show_if_external' ),
			'priority' => 65,
		);
		return $tabs;
	}

	/**
	 * Renderiza el panel dentro de la pestaña dedicada de Producto.
	 */
	public function render_product_data_panel() {
		global $post;

		$post_id           = $post->ID;
		$override_active   = ( 'yes' === get_post_meta( $post_id, '_srp_override_rules', true ) );
		$current_mode      = get_post_meta( $post_id, '_srp_restriction_mode', true );
		$current_action    = get_post_meta( $post_id, '_srp_product_action', true ) ? get_post_meta( $post_id, '_srp_product_action', true ) : 'hide_complete';
		$current_countries = (array) get_post_meta( $post_id, '_srp_restricted_countries', true );
		$all_countries     = SRP_Helper::get_countries();

		// Buscar qué reglas activas del motor de reglas afectan a este producto
		$active_rules     = SRP_Rule::get_all_rules( array( 'post_status' => 'publish' ) );
		$matching_rules   = array();

		foreach ( $active_rules as $r ) {
			$is_global_rule = empty( $r['products'] ) && empty( $r['categories'] ) && empty( $r['brands'] ) && empty( $r['tags'] );
			if ( $is_global_rule ) {
				if ( empty( $r['exclude_products'] ) || ! in_array( $post_id, $r['exclude_products'], true ) ) {
					$matching_rules[] = $r;
				}
				continue;
			}
			$rule_products = SRP_Rule::get_rule_product_ids( $r );
			if ( in_array( $post_id, $rule_products, true ) ) {
				$matching_rules[] = $r;
			}
		}
		?>
		<div id="srp_country_restrictions_data" class="panel woocommerce_options_panel hidden" style="padding: 16px 20px;">
			<div style="border-bottom: 2px solid #2271b1; padding-bottom: 10px; margin-bottom: 15px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
				<div>
					<h3 style="margin: 0; font-size: 16px; color: #1d2327;">
						<?php esc_html_e( 'Reglas de Venta por País para este Producto', 'sale-restriction-pro' ); ?>
					</h3>
					<p style="margin: 5px 0 0; color: #646970;">
						<?php esc_html_e( 'Consulta qué reglas centralizadas afectan a este producto o define una excepción directa exclusiva.', 'sale-restriction-pro' ); ?>
					</p>
				</div>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=sale-restriction-pro' ) ); ?>" class="button button-secondary" target="_blank">
					<?php esc_html_e( 'Gestor de Reglas', 'sale-restriction-pro' ); ?>
				</a>
			</div>

			<!-- REGLAS CENTRALIZADAS QUE AFECTAN A ESTE PRODUCTO -->
			<div class="srp-card" style="background: #f8fafc; border: 1px solid #dcdcde; margin-bottom: 20px;">
				<h4 style="margin: 0 0 10px; font-size: 13px; text-transform: uppercase; color: #50575e;">
					<?php esc_html_e( 'Reglas Activas que Aplican a este Producto:', 'sale-restriction-pro' ); ?>
				</h4>

				<?php if ( empty( $matching_rules ) ) : ?>
					<p style="margin: 0; color: #1a7f37; font-size: 13px;">
						<?php esc_html_e( 'Este producto no está bloqueado por ninguna regla activa. Está disponible para cualquier país por defecto.', 'sale-restriction-pro' ); ?>
					</p>
				<?php else : ?>
					<table class="widefat striped" style="background: #fff; border: 1px solid #c3c4c7; border-radius: 4px;">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Regla', 'sale-restriction-pro' ); ?></th>
								<th><?php esc_html_e( 'Comportamiento', 'sale-restriction-pro' ); ?></th>
								<th><?php esc_html_e( 'Países Afectados', 'sale-restriction-pro' ); ?></th>
								<th style="text-align: right;"><?php esc_html_e( 'Acción', 'sale-restriction-pro' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $matching_rules as $mr ) : ?>
								<tr>
									<td><strong><?php echo esc_html( $mr['title'] ); ?></strong></td>
									<td>
										<?php echo 'block' === $mr['mode'] ? '<span style="color: #b32d2e;">' . esc_html__( 'Bloquear', 'sale-restriction-pro' ) . '</span>' : '<span style="color: #1a7f37;">' . esc_html__( 'Solo permitir', 'sale-restriction-pro' ) . '</span>'; ?>
									</td>
									<td><code><?php echo esc_html( implode( ', ', array_slice( $mr['countries'], 0, 8 ) ) ); ?></code></td>
									<td style="text-align: right;">
										<a href="<?php echo esc_url( admin_url( 'admin.php?page=sale-restriction-pro&action=edit&rule_id=' . $mr['id'] ) ); ?>" class="button button-small" target="_blank">
											<?php esc_html_e( 'Editar Regla', 'sale-restriction-pro' ); ?>
										</a>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>

			<!-- CASILLA DE EXCEPCIÓN DIRECTA -->
			<div class="srp-card" style="background: #fff; border: 1px solid #dcdcde; border-radius: 4px; padding: 20px;">
				<h4 style="margin: 0 0 12px; font-size: 13px; text-transform: uppercase; color: #50575e; font-weight: 700; letter-spacing: 0.5px;">
					<?php esc_html_e( 'Excepción Manual Exclusiva para este Producto (Opcional):', 'sale-restriction-pro' ); ?>
				</h4>
				<div class="srp-override-checkbox-wrap" style="margin: 0 0 16px 0;">
					<label for="_srp_override_rules" class="srp-override-label" style="display: inline-flex; align-items: center; cursor: pointer; font-weight: 600; font-size: 14px; color: #1d2327; margin: 0; padding: 0;">
						<input type="checkbox" name="_srp_override_rules" id="_srp_override_rules" value="yes" <?php checked( $override_active, true ); ?> style="margin: 0 10px 0 0; width: 18px; height: 18px; cursor: pointer;" />
						<span><?php esc_html_e( 'Sobrescribir reglas generales (Tener excepción directa para este producto)', 'sale-restriction-pro' ); ?></span>
					</label>
					<p class="srp-override-desc" style="margin: 6px 0 0 28px; color: #646970; font-size: 13px; line-height: 1.5;">
						<?php esc_html_e( 'Si marcas esta casilla, este producto ignorará las reglas generales de la tienda y aplicará solo los países que elijas a continuación.', 'sale-restriction-pro' ); ?>
					</p>
				</div>

				<!-- CONTENEDOR DESPLEGABLE -->
				<div id="srp_override_fields_container" style="<?php echo $override_active ? '' : 'display: none;'; ?> padding: 18px 20px; background: #f0f6fc; border-left: 4px solid #2271b1; border-radius: 4px; margin-top: 15px;">
					<div class="srp-product-meta-row" style="margin-bottom: 16px;">
						<label for="_srp_restriction_mode" style="display: block; font-weight: 600; font-size: 13px; margin-bottom: 6px; color: #1d2327;">
							<?php esc_html_e( 'Comportamiento de la excepción:', 'sale-restriction-pro' ); ?>
						</label>
						<select name="_srp_restriction_mode" id="_srp_restriction_mode" style="width: 100%; max-width: 440px; height: 38px; border-radius: 4px; border: 1px solid #8c8f94;">
							<option value="block" <?php selected( $current_mode, 'block' ); ?>>
								<?php esc_html_e( 'Bloquear en estos países (Permitir en el resto)', 'sale-restriction-pro' ); ?>
							</option>
							<option value="allow_only" <?php selected( $current_mode, 'allow_only' ); ?>>
								<?php esc_html_e( 'Permitir solo en estos países (Bloquear en el resto)', 'sale-restriction-pro' ); ?>
							</option>
						</select>
					</div>

					<div class="srp-product-meta-row" style="margin-bottom: 16px;">
						<label for="_srp_product_action" style="display: block; font-weight: 600; font-size: 13px; margin-bottom: 6px; color: #1d2327;">
							<?php esc_html_e( 'Efecto de la restricción:', 'sale-restriction-pro' ); ?>
						</label>
						<select name="_srp_product_action" id="_srp_product_action" style="width: 100%; max-width: 440px; height: 38px; border-radius: 4px; border: 1px solid #8c8f94;">
							<option value="hide_complete" <?php selected( $current_action, 'hide_complete' ); ?>>
								<?php esc_html_e( 'Ocultar producto completo del catálogo y búsquedas', 'sale-restriction-pro' ); ?>
							</option>
							<option value="hide_price_cart" <?php selected( $current_action, 'hide_price_cart' ); ?>>
								<?php esc_html_e( 'Ocultar precio y botón Añadir al carrito (Visible en tienda)', 'sale-restriction-pro' ); ?>
							</option>
							<option value="block_checkout" <?php selected( $current_action, 'block_checkout' ); ?>>
								<?php esc_html_e( 'Permitir ver en tienda y bloquear solo en Checkout', 'sale-restriction-pro' ); ?>
							</option>
						</select>
					</div>

					<div class="srp-product-meta-row" style="margin-bottom: 0;">
						<label for="_srp_restricted_countries" style="display: block; font-weight: 600; font-size: 13px; margin-bottom: 6px; color: #1d2327;">
							<?php esc_html_e( 'Países objetivo:', 'sale-restriction-pro' ); ?>
						</label>
						<select id="_srp_restricted_countries"
								name="_srp_restricted_countries[]"
								class="wc-enhanced-select"
								multiple="multiple"
								style="width: 100%; max-width: 650px;"
								data-placeholder="<?php esc_attr_e( 'Buscar y seleccionar países...', 'sale-restriction-pro' ); ?>">
							<?php foreach ( $all_countries as $code => $name ) : ?>
								<option value="<?php echo esc_attr( $code ); ?>" <?php echo in_array( $code, $current_countries, true ) ? 'selected="selected"' : ''; ?>>
									<?php echo esc_html( $name . ' (' . $code . ')' ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Guarda los campos personalizados del producto.
	 *
	 * @param int $post_id
	 */
	public function save_product_fields( $post_id ) {
		if ( ! current_user_can( 'edit_product', $post_id ) ) {
			return;
		}

		$override = isset( $_POST['_srp_override_rules'] ) ? 'yes' : 'no';
		update_post_meta( $post_id, '_srp_override_rules', $override );

		if ( isset( $_POST['_srp_restriction_mode'] ) ) {
			$mode = sanitize_text_field( wp_unslash( $_POST['_srp_restriction_mode'] ) );
			if ( in_array( $mode, array( 'block', 'allow_only' ), true ) ) {
				update_post_meta( $post_id, '_srp_restriction_mode', $mode );
			}
		}

		if ( isset( $_POST['_srp_product_action'] ) ) {
			$action = sanitize_text_field( wp_unslash( $_POST['_srp_product_action'] ) );
			if ( in_array( $action, array( 'hide_complete', 'hide_price_cart', 'block_checkout' ), true ) ) {
				update_post_meta( $post_id, '_srp_product_action', $action );
			}
		}

		if ( isset( $_POST['_srp_restricted_countries'] ) && is_array( $_POST['_srp_restricted_countries'] ) ) {
			$countries = SRP_Helper::sanitize_country_array( wp_unslash( $_POST['_srp_restricted_countries'] ) );
			update_post_meta( $post_id, '_srp_restricted_countries', $countries );
		} else {
			delete_post_meta( $post_id, '_srp_restricted_countries' );
		}
	}
}
