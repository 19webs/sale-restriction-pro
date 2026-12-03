<?php
/**
 * Tabla de Listado de Reglas de Restricción.
 *
 * @package SaleRestrictionPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SRP_Rules_Table {

	/**
	 * Renderiza la tabla de listado de reglas.
	 */
	public static function render() {
		$rules = SRP_Rule::get_all_rules();

		$total_rules           = count( $rules );
		$active_rules          = 0;
		$inactive_rules        = 0;
		$all_countries_covered = array();

		foreach ( $rules as $r ) {
			if ( $r['is_active'] ) {
				$active_rules++;
				$all_countries_covered = array_merge( $all_countries_covered, $r['countries'] );
			} else {
				$inactive_rules++;
			}
		}
		$unique_countries_count = count( array_unique( $all_countries_covered ) );
		?>
		<!-- ESTADÍSTICAS: 4 CARDS ALINEADAS EN LA MISMA FILA -->
		<div class="srp-metrics-row srp-metrics-4cols" style="margin-bottom: 20px;">
			<div class="srp-metric-card" style="padding: 14px 18px;">
				<div class="srp-metric-number" style="font-size: 26px; color: #2271b1;"><?php echo esc_html( $total_rules ); ?></div>
				<div class="srp-metric-label"><?php esc_html_e( 'Reglas Totales', 'sale-restriction-pro' ); ?></div>
			</div>

			<div class="srp-metric-card" style="padding: 14px 18px;">
				<div class="srp-metric-number" style="font-size: 26px; color: #1a7f37;"><?php echo esc_html( $active_rules ); ?></div>
				<div class="srp-metric-label"><?php esc_html_e( 'Reglas Activas', 'sale-restriction-pro' ); ?></div>
			</div>

			<div class="srp-metric-card" style="padding: 14px 18px;">
				<div class="srp-metric-number" style="font-size: 26px; color: #646970;"><?php echo esc_html( $inactive_rules ); ?></div>
				<div class="srp-metric-label"><?php esc_html_e( 'Inactivas (Borrador)', 'sale-restriction-pro' ); ?></div>
			</div>

			<div class="srp-metric-card" style="padding: 14px 18px;">
				<div class="srp-metric-number" style="font-size: 26px; color: #0073aa;"><?php echo esc_html( $unique_countries_count ); ?></div>
				<div class="srp-metric-label"><?php esc_html_e( 'Países con Reglas', 'sale-restriction-pro' ); ?></div>
			</div>
		</div>

		<!-- TABLA DE REGLAS -->
		<div class="srp-card" style="padding: 0; overflow: hidden;">
			<table class="wp-list-table widefat fixed striped table-view-list" id="srp_rules_list_table">
				<thead>
					<tr>
						<th style="width: 70px; text-align: center;"><?php esc_html_e( 'Estado', 'sale-restriction-pro' ); ?></th>
						<th style="width: 25%;"><?php esc_html_e( 'Nombre de la Regla', 'sale-restriction-pro' ); ?></th>
						<th style="width: 22%;"><?php esc_html_e( 'Países Afectados', 'sale-restriction-pro' ); ?></th>
						<th style="width: 20%;"><?php esc_html_e( 'Aplica a', 'sale-restriction-pro' ); ?></th>
						<th style="width: 15%;"><?php esc_html_e( 'Comportamiento', 'sale-restriction-pro' ); ?></th>
						<th style="width: 15%; text-align: center;"><?php esc_html_e( 'Conflictos', 'sale-restriction-pro' ); ?></th>
						<th style="width: 130px; text-align: right;"><?php esc_html_e( 'Acciones', 'sale-restriction-pro' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $rules ) ) : ?>
						<tr>
							<td colspan="7" style="text-align: center; padding: 35px 20px;">
								<h3 style="margin: 0 0 5px; color: #1d2327;"><?php esc_html_e( 'Aún no has creado ninguna regla de restricción', 'sale-restriction-pro' ); ?></h3>
								<p style="color: #646970; margin-bottom: 15px;">
									<?php esc_html_e( 'Crea tu primera regla para definir restricciones por país (ej: "Restricción Portugal e Italia").', 'sale-restriction-pro' ); ?>
								</p>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=sale-restriction-pro&action=new' ) ); ?>" class="button button-primary">
									<?php esc_html_e( 'Crear Primera Regla', 'sale-restriction-pro' ); ?>
								</a>
							</td>
						</tr>
					<?php else : ?>
						<?php foreach ( $rules as $rule ) : ?>
							<?php
							$edit_url   = admin_url( 'admin.php?page=sale-restriction-pro&action=edit&rule_id=' . $rule['id'] );
							$toggle_url = wp_nonce_url( admin_url( 'admin.php?page=sale-restriction-pro&srp_action=toggle_rule&rule_id=' . $rule['id'] ), 'srp_rule_action' );
							$dup_url    = wp_nonce_url( admin_url( 'admin.php?page=sale-restriction-pro&srp_action=duplicate_rule&rule_id=' . $rule['id'] ), 'srp_rule_action' );
							$del_url    = wp_nonce_url( admin_url( 'admin.php?page=sale-restriction-pro&srp_action=delete_rule&rule_id=' . $rule['id'] ), 'srp_rule_action' );

							$conflicts = $rule['is_active'] ? SRP_Rule::detect_conflicts( $rule['id'] ) : array();
							?>
							<tr>
								<!-- ESTADO -->
								<td style="text-align: center; vertical-align: middle;">
									<a href="<?php echo esc_url( $toggle_url ); ?>" title="<?php esc_attr_e( 'Clic para activar o desactivar', 'sale-restriction-pro' ); ?>">
										<?php if ( $rule['is_active'] ) : ?>
											<span style="display: inline-block; width: 12px; height: 12px; background: #1a7f37; border-radius: 50%; border: 2px solid #fff; box-shadow: 0 0 0 1px #1a7f37;" title="<?php esc_attr_e( 'Activa', 'sale-restriction-pro' ); ?>"></span>
										<?php else : ?>
											<span style="display: inline-block; width: 12px; height: 12px; background: #dcdcde; border-radius: 50%; border: 2px solid #fff; box-shadow: 0 0 0 1px #8c8f94;" title="<?php esc_attr_e( 'Inactiva (Borrador)', 'sale-restriction-pro' ); ?>"></span>
										<?php endif; ?>
									</a>
								</td>

								<!-- NOMBRE DE LA REGLA -->
								<td style="vertical-align: middle;">
									<strong>
										<a href="<?php echo esc_url( $edit_url ); ?>" style="font-size: 14px;">
											<?php echo esc_html( $rule['title'] ); ?>
										</a>
									</strong>
									<div class="row-actions" style="margin-top: 4px;">
										<span class="edit"><a href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Editar', 'sale-restriction-pro' ); ?></a> | </span>
										<span class="inline"><a href="<?php echo esc_url( $toggle_url ); ?>"><?php echo $rule['is_active'] ? esc_html__( 'Desactivar', 'sale-restriction-pro' ) : esc_html__( 'Activar', 'sale-restriction-pro' ); ?></a> | </span>
										<span class="duplicate"><a href="<?php echo esc_url( $dup_url ); ?>"><?php esc_html_e( 'Clonar', 'sale-restriction-pro' ); ?></a> | </span>
										<span class="trash"><a href="<?php echo esc_url( $del_url ); ?>" style="color: #b32d2e;" onclick="return confirm('<?php echo esc_js( __( '¿Seguro que deseas eliminar esta regla?', 'sale-restriction-pro' ) ); ?>')"><?php esc_html_e( 'Eliminar', 'sale-restriction-pro' ); ?></a></span>
									</div>
								</td>

								<!-- PAÍSES AFECTADOS -->
								<td style="vertical-align: middle;">
									<?php
									$country_badges = array();
									foreach ( array_slice( $rule['countries'], 0, 5 ) as $c_code ) {
										$country_badges[] = '<code style="background: #eef2f6; padding: 2px 5px; border-radius: 3px; font-size: 11px; font-weight: 600;">' . esc_html( $c_code ) . '</code>';
									}
									echo implode( ' ', $country_badges ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
									if ( count( $rule['countries'] ) > 5 ) {
										echo ' <small style="color: #646970;">(+' . ( count( $rule['countries'] ) - 5 ) . ' más)</small>';
									}
									?>
								</td>

								<!-- A QUÉ APLICA -->
								<td style="vertical-align: middle; font-size: 12px;">
									<?php
									$scope = array();
									if ( ! empty( $rule['categories'] ) ) {
										$scope[] = count( $rule['categories'] ) . ' ' . __( 'categorías', 'sale-restriction-pro' );
									}
									if ( ! empty( $rule['brands'] ) ) {
										$scope[] = count( $rule['brands'] ) . ' ' . __( 'marcas', 'sale-restriction-pro' );
									}
									if ( ! empty( $rule['tags'] ) ) {
										$scope[] = count( $rule['tags'] ) . ' ' . __( 'etiquetas', 'sale-restriction-pro' );
									}
									if ( ! empty( $rule['products'] ) ) {
										$scope[] = count( $rule['products'] ) . ' ' . __( 'productos individuales', 'sale-restriction-pro' );
									}

									if ( empty( $scope ) ) {
										echo '<em>' . esc_html__( 'Todo el catálogo', 'sale-restriction-pro' ) . '</em>';
									} else {
										echo esc_html( implode( ' | ', $scope ) );
									}

									if ( ! empty( $rule['exclude_products'] ) ) {
										echo '<div style="color: #1a7f37; font-size: 11px; margin-top: 2px;">' . count( $rule['exclude_products'] ) . ' ' . esc_html__( 'excepciones', 'sale-restriction-pro' ) . '</div>';
									}
									?>
								</td>

								<!-- COMPORTAMIENTO -->
								<td style="vertical-align: middle;">
									<?php if ( 'block' === $rule['mode'] ) : ?>
										<span class="srp-badge srp-badge-global" style="margin-bottom: 4px;"><?php esc_html_e( 'Bloquear', 'sale-restriction-pro' ); ?></span>
									<?php else : ?>
										<span class="srp-badge srp-badge-default" style="margin-bottom: 4px;"><?php esc_html_e( 'Solo Permitir', 'sale-restriction-pro' ); ?></span>
									<?php endif; ?>
									<div style="font-size: 11px; color: #646970;">
										<?php
										if ( 'hide_complete' === $rule['action'] ) {
											esc_html_e( 'Ocultar producto', 'sale-restriction-pro' );
										} elseif ( 'hide_price_cart' === $rule['action'] ) {
											esc_html_e( 'Ocultar precio/botón', 'sale-restriction-pro' );
										} else {
											esc_html_e( 'Bloqueo en checkout', 'sale-restriction-pro' );
										}
										?>
									</div>
								</td>

								<!-- CONFLICTOS -->
								<td style="text-align: center; vertical-align: middle;">
									<?php if ( empty( $conflicts ) ) : ?>
										<span style="color: #1a7f37; font-size: 12px; font-weight: 600;"><?php esc_html_e( 'Sin conflictos', 'sale-restriction-pro' ); ?></span>
									<?php else : ?>
										<span class="srp-status-pill srp-status-warning" title="<?php echo esc_attr( $conflicts[0]['message'] ); ?>">
											<?php printf( esc_html__( '%d conflicto(s)', 'sale-restriction-pro' ), count( $conflicts ) ); ?>
										</span>
									<?php endif; ?>
								</td>

								<!-- ACCIONES -->
								<td style="text-align: right; vertical-align: middle;">
									<a href="<?php echo esc_url( $edit_url ); ?>" class="button button-small">
										<?php esc_html_e( 'Editar', 'sale-restriction-pro' ); ?>
									</a>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
