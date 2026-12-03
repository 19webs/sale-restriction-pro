<?php
/**
 * Explorador y Filtro de Restricciones por País.
 * Permite auditar qué países tienen restricciones y ver en detalle qué reglas, productos y pasarelas aplican a cada país.
 *
 * @package SaleRestrictionPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SRP_Country_Explorer {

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
	}

	/**
	 * Renderiza la interfaz del Explorador de Restricciones por País.
	 *
	 * @param string $selected_country Código ISO2 seleccionado.
	 */
	public function render( $selected_country = 'ES' ) {
		$all_countries = SRP_Helper::get_countries();
		$selected_country = strtoupper( sanitize_text_field( $selected_country ) );

		if ( ! isset( $all_countries[ $selected_country ] ) ) {
			$selected_country = 'ES';
		}

		$country_name = $all_countries[ $selected_country ];

		// 1. Obtener todas las reglas activas
		$all_active_rules = SRP_Rule::get_all_rules( array( 'post_status' => 'publish' ) );

		// 2. Mapear qué países tienen reglas configuradas explícitamente en su lista
		$countries_with_rules = array();
		foreach ( $all_active_rules as $r ) {
			if ( ! empty( $r['countries'] ) && is_array( $r['countries'] ) ) {
				foreach ( $r['countries'] as $c ) {
					$c_code = strtoupper( $c );
					$countries_with_rules[ $c_code ] = isset( $countries_with_rules[ $c_code ] ) ? $countries_with_rules[ $c_code ] + 1 : 1;
				}
			}
		}

		// 3. Reglas asignadas directamente al país seleccionado
		$rules_for_country = array();
		foreach ( $all_active_rules as $r ) {
			if ( in_array( $selected_country, $r['countries'], true ) ) {
				$reason = ( 'block' === $r['mode'] )
					? __( 'Regla asignada para bloquear la venta en este país.', 'sale-restriction-pro' )
					: __( 'Regla asignada para permitir venta exclusivamente en este país.', 'sale-restriction-pro' );
				$rules_for_country[] = array_merge( $r, array( 'match_reason' => $reason ) );
			}
		}

		// 4. Pasarelas de pago configuradas con reglas específicas
		$payment_rules   = get_option( 'srp_payment_gateway_rules', array() );
		$gateways        = WC()->payment_gateways ? WC()->payment_gateways->payment_gateways() : array();
		$gateway_status  = array();

		foreach ( $gateways as $gid => $gw ) {
			if ( ! isset( $payment_rules[ $gid ] ) ) {
				continue;
			}
			$rule   = $payment_rules[ $gid ];
			$mode   = isset( $rule['mode'] ) ? $rule['mode'] : 'all';
			$c_list = isset( $rule['countries'] ) && is_array( $rule['countries'] ) ? array_map( 'strtoupper', $rule['countries'] ) : array();

			// Solo incluimos pasarelas que tengan una regla activa configurada (no 'all' o vacías)
			if ( 'all' !== $mode && ! empty( $c_list ) ) {
				$is_blocked = false;
				if ( 'block' === $mode && in_array( $selected_country, $c_list, true ) ) {
					$is_blocked = true;
				} elseif ( 'allow_only' === $mode && ! in_array( $selected_country, $c_list, true ) ) {
					$is_blocked = true;
				}

				$gateway_status[] = array(
					'id'         => $gid,
					'title'      => $gw->get_title(),
					'mode'       => $mode,
					'is_blocked' => $is_blocked,
					'countries'  => $c_list,
				);
			}
		}

		// 5. Límites físicos para este país
		$limits_enabled = 'yes' === get_option( 'srp_enable_physical_limits', 'no' );
		$country_limits = get_option( 'srp_country_physical_limits', array() );
		$country_weight_limit = '';
		$country_volume_limit = '';

		if ( $limits_enabled && is_array( $country_limits ) ) {
			foreach ( $country_limits as $lim ) {
				if ( isset( $lim['country'] ) && $lim['country'] === $selected_country ) {
					$country_weight_limit = isset( $lim['max_weight'] ) ? $lim['max_weight'] : '';
					$country_volume_limit = isset( $lim['max_volume'] ) ? $lim['max_volume'] : '';
					break;
				}
			}
			if ( '' === $country_weight_limit ) {
				$country_weight_limit = get_option( 'srp_default_max_weight', '' );
			}
			if ( '' === $country_volume_limit ) {
				$country_volume_limit = get_option( 'srp_default_max_volume', '' );
			}
		}

		// Total de países con alguna restricción
		$count_restricted_countries = count( $countries_with_rules );
		?>
		<div class="srp-explorer-container">
			<!-- BARRA SUPERIOR DE FILTRO Y SELECCIÓN -->
			<div class="srp-card" style="margin-bottom: 20px;">
				<div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 15px;">
					<div style="flex: 1; min-width: 280px;">
						<label for="srp_explorer_country_select" style="display: block; font-weight: 700; margin-bottom: 8px; font-size: 15px; color: #1d2327;">
							<?php esc_html_e( 'Selecciona un país para auditar sus reglas activas:', 'sale-restriction-pro' ); ?>
						</label>
						<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="display: flex; gap: 10px; align-items: center;">
							<input type="hidden" name="page" value="sale-restriction-pro" />
							<input type="hidden" name="tab" value="explorer" />
							<select name="country" id="srp_explorer_country_select" class="wc-enhanced-select srp-select2" style="width: 100%; max-width: 500px;" onchange="this.form.submit()">
								<?php foreach ( $all_countries as $code => $name ) : ?>
									<?php $has_r = isset( $countries_with_rules[ $code ] ); ?>
									<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $selected_country, $code ); ?>>
										<?php echo esc_html( $name . ' (' . $code . ')' . ( $has_r ? ' — ' . sprintf( __( '[%d regla(s)]', 'sale-restriction-pro' ), $countries_with_rules[ $code ] ) : '' ) ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<button type="submit" class="button button-secondary"><?php esc_html_e( 'Consultar', 'sale-restriction-pro' ); ?></button>
						</form>
					</div>
				</div>
			</div>

			<!-- RESUMEN DEL PAÍS SELECCIONADO -->
			<div class="srp-metrics-row">
				<div class="srp-metric-card">
					<div class="srp-metric-number" style="font-size: 24px; color: #1d2327;">
						<?php echo esc_html( $country_name . ' (' . $selected_country . ')' ); ?>
					</div>
					<div class="srp-metric-label"><?php esc_html_e( 'País Inspeccionado', 'sale-restriction-pro' ); ?></div>
				</div>

				<div class="srp-metric-card">
					<div class="srp-metric-number" style="font-size: 24px; color: <?php echo empty( $rules_for_country ) ? '#1a7f37' : '#b32d2e'; ?>;">
						<?php echo esc_html( count( $rules_for_country ) ); ?>
					</div>
					<div class="srp-metric-label"><?php esc_html_e( 'Reglas Asignadas a este País', 'sale-restriction-pro' ); ?></div>
				</div>

				<div class="srp-metric-card">
					<div class="srp-metric-number" style="font-size: 20px; line-height: 1.3; color: <?php echo empty( $gateway_status ) ? '#1a7f37' : '#2271b1'; ?>;">
						<?php
						if ( empty( $gateway_status ) ) {
							esc_html_e( 'Sin restricciones', 'sale-restriction-pro' );
						} else {
							$blocked_gw = 0;
							foreach ( $gateway_status as $gw ) {
								if ( $gw['is_blocked'] ) {
									$blocked_gw++;
								}
							}
							if ( $blocked_gw > 0 ) {
								echo '<span style="color: #b32d2e;">' . esc_html( $blocked_gw ) . ' ' . esc_html__( 'bloqueada(s)', 'sale-restriction-pro' ) . '</span>';
							} else {
								echo '<span style="color: #1a7f37;">' . esc_html__( 'Todas permitidas', 'sale-restriction-pro' ) . '</span>';
							}
						}
						?>
					</div>
					<div class="srp-metric-label"><?php esc_html_e( 'Pasarelas de Pago', 'sale-restriction-pro' ); ?></div>
				</div>

				<div class="srp-metric-card" style="background: #f8fafc;">
					<div class="srp-metric-label" style="text-transform: uppercase; margin-bottom: 4px; font-weight: 700; color: #50575e;">
						<?php esc_html_e( 'Límites Físicos', 'sale-restriction-pro' ); ?>
					</div>
					<div style="font-size: 13px; color: #1d2327; line-height: 1.4;">
						<?php if ( ! $limits_enabled ) : ?>
							<span style="color: #646970;"><?php esc_html_e( 'Desactivados globalmente', 'sale-restriction-pro' ); ?></span>
						<?php else : ?>
							<div><strong><?php esc_html_e( 'Peso:', 'sale-restriction-pro' ); ?></strong> <?php echo ! empty( $country_weight_limit ) ? esc_html( $country_weight_limit . ' ' . SRP_Helper::get_weight_unit() ) : esc_html__( 'Sin límite', 'sale-restriction-pro' ); ?></div>
							<div><strong><?php esc_html_e( 'Volumen:', 'sale-restriction-pro' ); ?></strong> <?php echo ! empty( $country_volume_limit ) ? esc_html( $country_volume_limit . ' ' . SRP_Helper::get_dimension_unit() . '³' ) : esc_html__( 'Sin límite', 'sale-restriction-pro' ); ?></div>
						<?php endif; ?>
					</div>
				</div>
			</div>

			<!-- DETALLE DE LAS REGLAS DEL PAÍS -->
			<div class="srp-card" style="margin-top: 20px;">
				<h2 style="margin-top: 0; font-size: 17px; border-bottom: 1px solid #dcdcde; padding-bottom: 12px;">
					<?php printf( esc_html__( 'Reglas de Restricción asignadas a %s (%s)', 'sale-restriction-pro' ), esc_html( $country_name ), esc_html( $selected_country ) ); ?>
				</h2>

				<?php if ( empty( $rules_for_country ) ) : ?>
					<div style="padding: 30px 20px; text-align: center; background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 6px; margin: 15px 0;">
						<h3 style="margin: 0 0 8px; color: #166534; font-size: 18px;">
							<?php printf( esc_html__( 'No hay reglas de restricción para %s', 'sale-restriction-pro' ), esc_html( $country_name ) ); ?>
						</h3>
						<p style="margin: 0; color: #15803d; font-size: 14px;">
							<?php printf( esc_html__( 'No hay ninguna regla activa asignada a este país. Todo el catálogo se puede ver y comprar con normalidad en %s.', 'sale-restriction-pro' ), esc_html( $country_name ) ); ?>
						</p>
					</div>
				<?php else : ?>
					<table class="wp-list-table widefat fixed striped" style="margin-top: 15px; border-radius: 6px; overflow: hidden;">
						<thead>
							<tr>
								<th style="width: 25%;"><?php esc_html_e( 'Regla Activa', 'sale-restriction-pro' ); ?></th>
								<th style="width: 20%;"><?php esc_html_e( 'Efecto de la Restricción', 'sale-restriction-pro' ); ?></th>
								<th style="width: 30%;"><?php esc_html_e( 'Productos / Categorías Afectados', 'sale-restriction-pro' ); ?></th>
								<th style="width: 15%;"><?php esc_html_e( 'Contacto Activo', 'sale-restriction-pro' ); ?></th>
								<th style="width: 100px; text-align: right;"><?php esc_html_e( 'Acción', 'sale-restriction-pro' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $rules_for_country as $rule ) : ?>
								<?php
								$edit_url = admin_url( 'admin.php?page=sale-restriction-pro&action=edit&rule_id=' . $rule['id'] );
								?>
								<tr>
									<td>
										<strong>
											<a href="<?php echo esc_url( $edit_url ); ?>" style="font-size: 14px;">
												<?php echo esc_html( $rule['title'] ); ?>
											</a>
										</strong>
										<div style="font-size: 11px; color: #646970; margin-top: 4px;">
											<?php echo esc_html( $rule['match_reason'] ); ?>
										</div>
									</td>

									<td>
										<?php if ( 'hide_complete' === $rule['action'] ) : ?>
											<span class="srp-status-pill srp-status-blocked"><?php esc_html_e( 'Ocultar producto completo', 'sale-restriction-pro' ); ?></span>
											<div style="font-size: 11px; color: #646970; margin-top: 4px;"><?php esc_html_e( 'No aparece en catálogo ni búsquedas', 'sale-restriction-pro' ); ?></div>
										<?php elseif ( 'hide_price_cart' === $rule['action'] ) : ?>
											<span class="srp-status-pill srp-status-warning"><?php esc_html_e( 'Ocultar precio y botón', 'sale-restriction-pro' ); ?></span>
											<div style="font-size: 11px; color: #646970; margin-top: 4px;"><?php esc_html_e( 'Visible en tienda, compra deshabilitada', 'sale-restriction-pro' ); ?></div>
										<?php else : ?>
											<span class="srp-status-pill srp-status-warning"><?php esc_html_e( 'Bloquear solo en Checkout', 'sale-restriction-pro' ); ?></span>
											<div style="font-size: 11px; color: #646970; margin-top: 4px;"><?php esc_html_e( 'Visible en tienda con aviso', 'sale-restriction-pro' ); ?></div>
										<?php endif; ?>
									</td>

									<td style="font-size: 12px;">
										<?php
										$scope_items = array();
										if ( ! empty( $rule['categories'] ) ) {
											$cat_names = array();
											foreach ( $rule['categories'] as $cid ) {
												$t = get_term( $cid, 'product_cat' );
												if ( $t && ! is_wp_error( $t ) ) {
													$cat_names[] = $t->name;
												}
											}
											if ( ! empty( $cat_names ) ) {
												$scope_items[] = '<strong>' . esc_html__( 'Categorías:', 'sale-restriction-pro' ) . '</strong> ' . esc_html( implode( ', ', $cat_names ) );
											}
										}

										if ( ! empty( $rule['brands'] ) ) {
											$brand_names = array();
											foreach ( SRP_Helper::get_brand_taxonomies() as $btax ) {
												foreach ( $rule['brands'] as $bid ) {
													$b = get_term( $bid, $btax );
													if ( $b && ! is_wp_error( $b ) ) {
														$brand_names[] = $b->name;
													}
												}
											}
											if ( ! empty( $brand_names ) ) {
												$scope_items[] = '<strong>' . esc_html__( 'Marcas:', 'sale-restriction-pro' ) . '</strong> ' . esc_html( implode( ', ', array_unique( $brand_names ) ) );
											}
										}

										if ( ! empty( $rule['tags'] ) ) {
											$tag_names = array();
											foreach ( $rule['tags'] as $tid ) {
												$tag_term = get_term( $tid, 'product_tag' );
												if ( $tag_term && ! is_wp_error( $tag_term ) ) {
													$tag_names[] = $tag_term->name;
												}
											}
											if ( ! empty( $tag_names ) ) {
												$scope_items[] = '<strong>' . esc_html__( 'Etiquetas:', 'sale-restriction-pro' ) . '</strong> ' . esc_html( implode( ', ', $tag_names ) );
											}
										}

										if ( ! empty( $rule['products'] ) ) {
											$p_names = array();
											foreach ( $rule['products'] as $pid ) {
												$p = wc_get_product( $pid );
												if ( $p ) {
													$p_names[] = $p->get_name();
												}
											}
											if ( ! empty( $p_names ) ) {
												$scope_items[] = '<strong>' . esc_html__( 'Productos:', 'sale-restriction-pro' ) . '</strong> ' . esc_html( implode( ', ', $p_names ) );
											}
										}

										if ( empty( $scope_items ) ) {
											echo '<em>' . esc_html__( 'Todo el catálogo de la tienda', 'sale-restriction-pro' ) . '</em>';
										} else {
											echo implode( '<br>', $scope_items ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
										}

										if ( ! empty( $rule['exclude_products'] ) ) {
											$ex_names = array();
											foreach ( $rule['exclude_products'] as $epid ) {
												$ep = wc_get_product( $epid );
												if ( $ep ) {
													$ex_names[] = $ep->get_name();
												}
											}
											if ( ! empty( $ex_names ) ) {
												echo '<div style="color: #1a7f37; margin-top: 4px;"><strong>' . esc_html__( 'Excepciones (Permitidos):', 'sale-restriction-pro' ) . '</strong> ' . esc_html( implode( ', ', $ex_names ) ) . '</div>';
											}
										}
										?>
									</td>

									<td>
										<?php
										$contact_badges = array();
										if ( ! empty( $rule['enable_contact_email'] ) ) {
											$contact_badges[] = '<span class="srp-badge" style="background: #e0f2fe; color: #0369a1;">' . esc_html__( 'Email', 'sale-restriction-pro' ) . '</span>';
										}
										if ( ! empty( $rule['enable_contact_whatsapp'] ) ) {
											$contact_badges[] = '<span class="srp-badge" style="background: #dcfce7; color: #15803d;">' . esc_html__( 'WhatsApp', 'sale-restriction-pro' ) . '</span>';
										}
										if ( empty( $contact_badges ) ) {
											echo '<span style="color: #646970; font-size: 12px;">' . esc_html__( 'Ninguno', 'sale-restriction-pro' ) . '</span>';
										} else {
											echo implode( ' ', $contact_badges ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
										}
										?>
									</td>

									<td style="text-align: right;">
										<a href="<?php echo esc_url( $edit_url ); ?>" class="button button-small">
											<?php esc_html_e( 'Editar Regla', 'sale-restriction-pro' ); ?>
										</a>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>

			<!-- PASARELAS DE PAGO DISPONIBLES EN ESTE PAÍS -->
			<div class="srp-card" style="margin-top: 20px;">
				<div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #dcdcde; padding-bottom: 10px; margin-bottom: 15px;">
					<h2 style="margin: 0; font-size: 16px;">
						<?php printf( esc_html__( 'Disponibilidad de Pasarelas de Pago en %s', 'sale-restriction-pro' ), esc_html( $country_name ) ); ?>
					</h2>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=sale-restriction-pro&tab=payments' ) ); ?>" class="button button-secondary button-small">
						<?php esc_html_e( 'Configurar Pasarelas', 'sale-restriction-pro' ); ?>
					</a>
				</div>

				<?php if ( empty( $gateway_status ) ) : ?>
					<div style="padding: 18px 20px; background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 6px;">
						<p style="margin: 0; color: #166534; font-size: 13px;">
							<strong><?php esc_html_e( 'No hay restricciones de pasarelas de pago configuradas.', 'sale-restriction-pro' ); ?></strong>
							<?php printf( esc_html__( 'Todas las pasarelas activas de la tienda están disponibles y operan con normalidad para los clientes de %s.', 'sale-restriction-pro' ), esc_html( $country_name ) ); ?>
						</p>
					</div>
				<?php else : ?>
					<table class="wp-list-table widefat fixed striped" style="margin-top: 10px; border-radius: 6px; overflow: hidden;">
						<thead>
							<tr>
								<th style="width: 40%;"><?php esc_html_e( 'Pasarela de Pago con Regla', 'sale-restriction-pro' ); ?></th>
								<th style="width: 35%;"><?php esc_html_e( 'Configuración de la Pasarela', 'sale-restriction-pro' ); ?></th>
								<th style="width: 25%; text-align: center;"><?php esc_html_e( 'Estado en este País', 'sale-restriction-pro' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $gateway_status as $gw ) : ?>
								<tr>
									<td>
										<strong><?php echo esc_html( $gw['title'] ); ?></strong>
										<span style="font-size: 11px; color: #646970;">(ID: <?php echo esc_html( $gw['id'] ); ?>)</span>
									</td>
									<td style="font-size: 12px;">
										<?php if ( 'allow_only' === $gw['mode'] ) : ?>
											<span style="color: #1a7f37;"><?php esc_html_e( 'Permitida solo en países específicos', 'sale-restriction-pro' ); ?></span>
										<?php elseif ( 'block' === $gw['mode'] ) : ?>
											<span style="color: #cf222e;"><?php esc_html_e( 'Bloqueada en países específicos', 'sale-restriction-pro' ); ?></span>
										<?php endif; ?>
									</td>
									<td style="text-align: center;">
										<?php if ( $gw['is_blocked'] ) : ?>
											<span class="srp-status-pill srp-status-blocked"><?php esc_html_e( 'Bloqueada en este país', 'sale-restriction-pro' ); ?></span>
										<?php else : ?>
											<span class="srp-status-pill srp-status-allowed"><?php esc_html_e( 'Disponible', 'sale-restriction-pro' ); ?></span>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}
