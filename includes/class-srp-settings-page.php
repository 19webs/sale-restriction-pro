<?php
/**
 * Pestaña de Ajustes dedicada: Restricciones de Venta.
 *
 * @package SaleRestrictionPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WC_Settings_Page' ) ) {
	return;
}

if ( class_exists( 'WC_Settings_Sale_Restrictions' ) ) {
	return;
}

/**
 * Pestaña de Ajustes dedicada: Restricciones de Venta.
 */
class WC_Settings_Sale_Restrictions extends WC_Settings_Page {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id    = 'sale_restrictions';
		$this->label = __( 'Restricciones de Venta', 'sale-restriction-pro' );

		parent::__construct();

		// Hook para renderizar el tipo de campo personalizado de la tabla de límites.
		add_action( 'woocommerce_admin_field_srp_country_limits_table', array( $this, 'render_country_limits_table' ) );
	}

	/**
	 * Definición de los ajustes de la pestaña.
	 *
	 * @return array
	 */
	public function get_settings() {
		$weight_unit = SRP_Helper::get_weight_unit();
		$dim_unit    = SRP_Helper::get_dimension_unit() . '³';

		$settings = array(
			array(
				'title' => __( 'Límites Físicos por País (Masa y Volumen)', 'sale-restriction-pro' ),
				'type'  => 'title',
				'desc'  => __( 'Configura los límites máximos permitidos de peso y volumen acumulados en el carrito para cada país. Los pedidos que superen estos límites serán bloqueados en el carrito y checkout.', 'sale-restriction-pro' ),
				'id'    => 'srp_physical_limits_section',
			),
			array(
				'title'   => __( 'Validación física', 'sale-restriction-pro' ),
				'desc'    => __( 'Activar control de peso y volumen acumulado en el carrito', 'sale-restriction-pro' ),
				'id'      => 'srp_enable_physical_limits',
				'default' => 'no',
				'type'    => 'checkbox',
			),
			array(
				'title'             => __( 'Límite Peso por Defecto', 'sale-restriction-pro' ),
				'desc'              => sprintf( __( 'Límite máximo general para países no listados explícitamente (%s). Déjalo vacío para sin límite.', 'sale-restriction-pro' ), $weight_unit ),
				'id'                => 'srp_default_max_weight',
				'type'              => 'number',
				'custom_attributes' => array(
					'step' => '0.01',
					'min'  => '0',
				),
				'css'               => 'width: 120px;',
				'suffix'            => ' ' . $weight_unit,
			),
			array(
				'title'             => __( 'Límite Volumen por Defecto', 'sale-restriction-pro' ),
				'desc'              => sprintf( __( 'Límite máximo general para países no listados explícitamente (%s). Déjalo vacío para sin límite.', 'sale-restriction-pro' ), $dim_unit ),
				'id'                => 'srp_default_max_volume',
				'type'              => 'number',
				'custom_attributes' => array(
					'step' => '0.01',
					'min'  => '0',
				),
				'css'               => 'width: 120px;',
				'suffix'            => ' ' . $dim_unit,
			),
			array(
				'type' => 'srp_country_limits_table',
				'id'   => 'srp_country_physical_limits',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'srp_physical_limits_section',
			),
		);

		return apply_filters( 'woocommerce_get_settings_' . $this->id, $settings );
	}

	/**
	 * Renderizar la tabla dinámica de límites por país.
	 *
	 * @param array $value Parámetros del campo.
	 */
	public function render_country_limits_table( $value ) {
		$limits        = get_option( 'srp_country_physical_limits', array() );
		$all_countries = SRP_Helper::get_countries();
		$weight_unit   = SRP_Helper::get_weight_unit();
		$dim_unit      = SRP_Helper::get_dimension_unit() . '³';
		?>
		<tr valign="top">
			<th scope="row" class="titledesc">
				<label><?php esc_html_e( 'Reglas específicas por país', 'sale-restriction-pro' ); ?></label>
			</th>
			<td class="forminp" id="srp_country_limits_wrapper">
				<table class="widefat wc_input_table sortable" id="srp_country_limits_table" style="max-width: 850px; margin-bottom: 12px;">
					<thead>
						<tr>
							<th style="width: 35%;"><?php esc_html_e( 'País', 'sale-restriction-pro' ); ?></th>
							<th style="width: 25%;"><?php printf( esc_html__( 'Peso Máx (%s)', 'sale-restriction-pro' ), esc_html( $weight_unit ) ); ?></th>
							<th style="width: 25%;"><?php printf( esc_html__( 'Volumen Máx (%s)', 'sale-restriction-pro' ), esc_html( $dim_unit ) ); ?></th>
							<th style="width: 15%; text-align: center;"><?php esc_html_e( 'Acción', 'sale-restriction-pro' ); ?></th>
						</tr>
					</thead>
					<tbody id="srp_limits_tbody">
						<?php
						if ( ! empty( $limits ) && is_array( $limits ) ) :
							foreach ( $limits as $index => $row ) :
								$selected_country = isset( $row['country'] ) ? strtoupper( $row['country'] ) : '';
								$max_weight       = isset( $row['max_weight'] ) ? $row['max_weight'] : '';
								$max_volume       = isset( $row['max_volume'] ) ? $row['max_volume'] : '';
								?>
								<tr class="srp-limit-row">
									<td>
										<select name="srp_limit_country[]" class="wc-enhanced-select srp-country-select" style="width: 100%;">
											<option value=""><?php esc_html_e( '-- Selecciona un país --', 'sale-restriction-pro' ); ?></option>
											<?php foreach ( $all_countries as $code => $name ) : ?>
												<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $selected_country, $code ); ?>>
													<?php echo esc_html( $name . ' (' . $code . ')' ); ?>
												</option>
											<?php endforeach; ?>
										</select>
									</td>
									<td>
										<input type="number" step="0.01" min="0" name="srp_limit_max_weight[]" value="<?php echo esc_attr( $max_weight ); ?>" placeholder="<?php esc_attr_e( 'Ilimitado', 'sale-restriction-pro' ); ?>" style="width: 100%;" />
									</td>
									<td>
										<input type="number" step="0.01" min="0" name="srp_limit_max_volume[]" value="<?php echo esc_attr( $max_volume ); ?>" placeholder="<?php esc_attr_e( 'Ilimitado', 'sale-restriction-pro' ); ?>" style="width: 100%;" />
									</td>
									<td style="text-align: center;">
										<button type="button" class="button button-secondary srp-remove-row-btn" title="<?php esc_attr_e( 'Eliminar regla', 'sale-restriction-pro' ); ?>">
											&times;
										</button>
									</td>
								</tr>
								<?php
							endforeach;
						endif;
						?>
					</tbody>
				</table>

				<button type="button" class="button button-primary" id="srp_add_limit_row_btn">
					+ <?php esc_html_e( 'Añadir límite por país', 'sale-restriction-pro' ); ?>
				</button>
				<p class="description" style="margin-top: 8px;">
					<?php esc_html_e( 'Puedes dejar el peso o el volumen en blanco si solo deseas restringir uno de los dos parámetros para dicho país.', 'sale-restriction-pro' ); ?>
				</p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Guardar los ajustes nativos y procesar la tabla personalizada.
	 */
	public function save() {
		parent::save();

		// Procesar la tabla dinámica de límites por país.
		$countries   = isset( $_POST['srp_limit_country'] ) ? (array) wp_unslash( $_POST['srp_limit_country'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$max_weights = isset( $_POST['srp_limit_max_weight'] ) ? (array) wp_unslash( $_POST['srp_limit_max_weight'] ) : array();
		$max_volumes = isset( $_POST['srp_limit_max_volume'] ) ? (array) wp_unslash( $_POST['srp_limit_max_volume'] ) : array();

		$processed_limits = array();
		$seen_countries   = array();

		for ( $i = 0; $i < count( $countries ); $i++ ) {
			$country = isset( $countries[ $i ] ) ? strtoupper( sanitize_text_field( $countries[ $i ] ) ) : '';
			if ( empty( $country ) || in_array( $country, $seen_countries, true ) ) {
				continue; // Ignorar países vacíos o duplicados.
			}

			$weight = isset( $max_weights[ $i ] ) && '' !== trim( $max_weights[ $i ] ) ? (float) $max_weights[ $i ] : '';
			$volume = isset( $max_volumes[ $i ] ) && '' !== trim( $max_volumes[ $i ] ) ? (float) $max_volumes[ $i ] : '';

			// Guardar solo si se definió al menos peso o volumen.
			if ( '' !== $weight || '' !== $volume ) {
				$processed_limits[] = array(
					'country'    => $country,
					'max_weight' => $weight,
					'max_volume' => $volume,
				);
				$seen_countries[] = $country;
			}
		}

		update_option( 'srp_country_physical_limits', $processed_limits );
	}
}
