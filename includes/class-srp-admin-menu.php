<?php
/**
 * Menú Principal en la barra lateral de WordPress (Top-Level Menu).
 * Panel de Control de Reglas, Explorador por País, Métodos de Pago y Límites Físicos.
 *
 * @package SaleRestrictionPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SRP_Admin_Menu {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_admin_menu' ), 50 );
		add_action( 'admin_init', array( $this, 'handle_admin_actions' ) );
		add_action( 'wp_ajax_srp_force_update_check', array( $this, 'ajax_force_update_check' ) );
		add_action( 'wp_ajax_srp_search_products', array( $this, 'ajax_search_products' ) );
	}

	/**
	 * Registra el menú principal de WordPress.
	 */
	public function register_admin_menu() {
		$capability = current_user_can( 'manage_woocommerce' ) ? 'manage_woocommerce' : 'manage_options';

		// Menú Principal
		add_menu_page(
			__( 'Restricciones de Venta', 'sale-restriction-pro' ),
			__( 'Restricciones Venta', 'sale-restriction-pro' ),
			$capability,
			'sale-restriction-pro',
			array( $this, 'render_admin_dashboard' ),
			'dashicons-location-alt',
			56
		);

		// Submenús
		add_submenu_page(
			'sale-restriction-pro',
			__( 'Reglas de Restricción', 'sale-restriction-pro' ),
			__( 'Reglas de Restricción', 'sale-restriction-pro' ),
			$capability,
			'sale-restriction-pro',
			array( $this, 'render_admin_dashboard' )
		);

		add_submenu_page(
			'sale-restriction-pro',
			__( 'Añadir Nueva Regla', 'sale-restriction-pro' ),
			__( 'Añadir Regla', 'sale-restriction-pro' ),
			$capability,
			'sale-restriction-pro&action=new',
			array( $this, 'render_admin_dashboard' )
		);

		add_submenu_page(
			'sale-restriction-pro',
			__( 'Explorador por País', 'sale-restriction-pro' ),
			__( 'Explorador por País', 'sale-restriction-pro' ),
			$capability,
			'sale-restriction-pro&tab=explorer',
			array( $this, 'render_admin_dashboard' )
		);

		add_submenu_page(
			'sale-restriction-pro',
			__( 'Visibilidad y Textos', 'sale-restriction-pro' ),
			__( 'Visibilidad y Textos', 'sale-restriction-pro' ),
			$capability,
			'sale-restriction-pro&tab=texts',
			array( $this, 'render_admin_dashboard' )
		);

		add_submenu_page(
			'sale-restriction-pro',
			__( 'Métodos de Pago', 'sale-restriction-pro' ),
			__( 'Métodos de Pago', 'sale-restriction-pro' ),
			$capability,
			'sale-restriction-pro&tab=payments',
			array( $this, 'render_admin_dashboard' )
		);

		add_submenu_page(
			'sale-restriction-pro',
			__( 'Límites Físicos (Peso/Volumen)', 'sale-restriction-pro' ),
			__( 'Límites Peso y Volumen', 'sale-restriction-pro' ),
			$capability,
			'sale-restriction-pro&tab=physical',
			array( $this, 'render_admin_dashboard' )
		);

		add_submenu_page(
			'sale-restriction-pro',
			__( 'Simulador en Vivo', 'sale-restriction-pro' ),
			__( 'Simulador en Vivo', 'sale-restriction-pro' ),
			$capability,
			'sale-restriction-pro&tab=simulator',
			array( $this, 'render_admin_dashboard' )
		);
	}

	/**
	 * Verifica si el usuario actual tiene permisos administrativos suficientes.
	 *
	 * @return bool
	 */
	private function check_admin_caps() {
		return current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' );
	}

	/**
	 * Manejador centralizado de acciones (POST y GET) dentro de admin_init.
	 * Evita pantallas en blanco y errores de redirección.
	 */
	public function handle_admin_actions() {
		$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : ( isset( $_POST['page'] ) ? sanitize_text_field( wp_unslash( $_POST['page'] ) ) : '' );
		if ( ! is_admin() || 'sale-restriction-pro' !== $page ) {
			return;
		}

		// 0. Comprobación forzada de actualizaciones desde GitHub (GET fallback)
		if ( isset( $_GET['srp_force_update_check'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( ! $this->check_admin_caps() ) {
				wp_die( esc_html__( 'No tienes permisos suficientes.', 'sale-restriction-pro' ) );
			}

			delete_transient( 'srp_github_update_check' );
			delete_site_transient( 'update_plugins' );

			if ( class_exists( 'SRP_Updater' ) ) {
				SRP_Updater::get_instance()->get_latest_github_release( true );
			}

			$tab_arg = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'rules';
			wp_safe_redirect( add_query_arg( array( 'page' => 'sale-restriction-pro', 'tab' => $tab_arg, 'srp_update_checked' => '1' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 1. Guardar o Actualizar Regla (POST)
		if ( isset( $_POST['srp_action'] ) && 'save_rule' === $_POST['srp_action'] ) {
			if ( ! $this->check_admin_caps() ) {
				wp_die( esc_html__( 'No tienes permisos suficientes.', 'sale-restriction-pro' ) );
			}

			if ( ! isset( $_POST['srp_rule_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['srp_rule_nonce'] ) ), 'srp_save_rule_nonce' ) ) {
				add_settings_error( 'srp_notices', 'srp_nonce_error', __( 'Error de seguridad al enviar el formulario. Por favor, inténtalo de nuevo.', 'sale-restriction-pro' ), 'error' );
				return;
			}

			$result = SRP_Rule::save_rule( $_POST );

			if ( is_wp_error( $result ) || ! $result ) {
				$msg = is_wp_error( $result ) ? $result->get_error_message() : __( 'No se pudo guardar la regla de restricción.', 'sale-restriction-pro' );
				add_settings_error( 'srp_notices', 'srp_save_error', $msg, 'error' );
				return;
			}

			wp_safe_redirect( add_query_arg( array( 'page' => 'sale-restriction-pro', 'srp_saved' => '1' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 2. Alternar Estado Activa/Inactiva (GET)
		if ( isset( $_GET['srp_action'] ) && 'toggle_rule' === $_GET['srp_action'] ) {
			if ( ! $this->check_admin_caps() ) {
				return;
			}
			check_admin_referer( 'srp_rule_action' );
			$rule_id = isset( $_GET['rule_id'] ) ? absint( $_GET['rule_id'] ) : 0;
			if ( $rule_id > 0 ) {
				SRP_Rule::toggle_status( $rule_id );
			}
			wp_safe_redirect( add_query_arg( array( 'page' => 'sale-restriction-pro' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 3. Duplicar Regla (GET)
		if ( isset( $_GET['srp_action'] ) && 'duplicate_rule' === $_GET['srp_action'] ) {
			if ( ! $this->check_admin_caps() ) {
				return;
			}
			check_admin_referer( 'srp_rule_action' );
			$rule_id = isset( $_GET['rule_id'] ) ? absint( $_GET['rule_id'] ) : 0;
			if ( $rule_id > 0 ) {
				SRP_Rule::duplicate_rule( $rule_id );
			}
			wp_safe_redirect( add_query_arg( array( 'page' => 'sale-restriction-pro', 'srp_duplicated' => '1' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 4. Eliminar Regla (GET)
		if ( isset( $_GET['srp_action'] ) && 'delete_rule' === $_GET['srp_action'] ) {
			if ( ! $this->check_admin_caps() ) {
				return;
			}
			check_admin_referer( 'srp_rule_action' );
			$rule_id = isset( $_GET['rule_id'] ) ? absint( $_GET['rule_id'] ) : 0;
			if ( $rule_id > 0 ) {
				SRP_Rule::delete_rule( $rule_id );
			}
			wp_safe_redirect( add_query_arg( array( 'page' => 'sale-restriction-pro', 'srp_deleted' => '1' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 5. Guardar Ajustes Generales (Pagos y Físicos)
		if ( isset( $_POST['srp_save_dashboard_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['srp_save_dashboard_nonce'] ) ), 'srp_save_dashboard' ) ) {
			if ( ! $this->check_admin_caps() ) {
				return;
			}

			$current_tab = isset( $_POST['srp_active_tab'] ) ? sanitize_text_field( wp_unslash( $_POST['srp_active_tab'] ) ) : '';

			// Visibilidad y Textos
			if ( 'texts' === $current_tab ) {
				$notice_text = isset( $_POST['srp_custom_notice_text'] ) ? sanitize_text_field( wp_unslash( $_POST['srp_custom_notice_text'] ) ) : '';
				$price_text  = isset( $_POST['srp_custom_price_text'] ) ? sanitize_text_field( wp_unslash( $_POST['srp_custom_price_text'] ) ) : '';
				$button_text = isset( $_POST['srp_custom_button_text'] ) ? sanitize_text_field( wp_unslash( $_POST['srp_custom_button_text'] ) ) : '';
				$direct_act  = isset( $_POST['srp_direct_access_action'] ) ? sanitize_text_field( wp_unslash( $_POST['srp_direct_access_action'] ) ) : 'redirect_shop';
				$direct_url  = isset( $_POST['srp_direct_access_redirect_url'] ) ? esc_url_raw( wp_unslash( $_POST['srp_direct_access_redirect_url'] ) ) : '';
				$contact_email = isset( $_POST['srp_contact_email'] ) ? sanitize_email( wp_unslash( $_POST['srp_contact_email'] ) ) : '';
				$contact_wa      = isset( $_POST['srp_contact_whatsapp'] ) ? sanitize_text_field( wp_unslash( $_POST['srp_contact_whatsapp'] ) ) : '';
				$contact_wamsg   = isset( $_POST['srp_contact_whatsapp_msg'] ) ? sanitize_textarea_field( wp_unslash( $_POST['srp_contact_whatsapp_msg'] ) ) : '';
				$countries_scope = isset( $_POST['srp_countries_scope'] ) && in_array( $_POST['srp_countries_scope'], array( 'all', 'wc_allowed' ), true ) ? sanitize_text_field( wp_unslash( $_POST['srp_countries_scope'] ) ) : 'all';

				update_option( 'srp_custom_notice_text', $notice_text );
				update_option( 'srp_custom_price_text', $price_text );
				update_option( 'srp_custom_button_text', $button_text );
				update_option( 'srp_direct_access_action', $direct_act );
				update_option( 'srp_direct_access_redirect_url', $direct_url );
				update_option( 'srp_contact_email', $contact_email );
				update_option( 'srp_contact_whatsapp', $contact_wa );
				update_option( 'srp_contact_whatsapp_msg', $contact_wamsg );
				update_option( 'srp_countries_scope', $countries_scope );
			}

			// Métodos de Pago
			if ( 'payments' === $current_tab ) {
				$gateway_modes     = isset( $_POST['srp_gateway_mode'] ) ? (array) wp_unslash( $_POST['srp_gateway_mode'] ) : array();
				$gateway_countries = isset( $_POST['srp_gateway_countries'] ) ? (array) wp_unslash( $_POST['srp_gateway_countries'] ) : array();

				$payment_rules = array();
				foreach ( $gateway_modes as $gid => $mode ) {
					$clean_gid = sanitize_text_field( $gid );
					$countries = isset( $gateway_countries[ $clean_gid ] ) && is_array( $gateway_countries[ $clean_gid ] ) ? SRP_Helper::sanitize_country_array( $gateway_countries[ $clean_gid ] ) : array();

					$payment_rules[ $clean_gid ] = array(
						'mode'      => sanitize_text_field( $mode ),
						'countries' => $countries,
					);
				}
				update_option( 'srp_payment_gateway_rules', $payment_rules );
			}

			// Límites Físicos
			if ( 'physical' === $current_tab ) {
				$enable_physical = isset( $_POST['srp_enable_physical_limits'] ) ? 'yes' : 'no';
				update_option( 'srp_enable_physical_limits', $enable_physical );

				$default_weight = isset( $_POST['srp_default_max_weight'] ) ? sanitize_text_field( wp_unslash( $_POST['srp_default_max_weight'] ) ) : '';
				$default_volume = isset( $_POST['srp_default_max_volume'] ) ? sanitize_text_field( wp_unslash( $_POST['srp_default_max_volume'] ) ) : '';
				update_option( 'srp_default_max_weight', $default_weight );
				update_option( 'srp_default_max_volume', $default_volume );

				$countries   = isset( $_POST['srp_limit_country'] ) ? (array) wp_unslash( $_POST['srp_limit_country'] ) : array();
				$max_weights = isset( $_POST['srp_limit_max_weight'] ) ? (array) wp_unslash( $_POST['srp_limit_max_weight'] ) : array();
				$max_volumes = isset( $_POST['srp_limit_max_volume'] ) ? (array) wp_unslash( $_POST['srp_limit_max_volume'] ) : array();

				$processed_limits = array();
				$seen_countries   = array();

				for ( $i = 0; $i < count( $countries ); $i++ ) {
					$country = isset( $countries[ $i ] ) ? strtoupper( sanitize_text_field( $countries[ $i ] ) ) : '';
					if ( empty( $country ) || in_array( $country, $seen_countries, true ) ) {
						continue;
					}

					$weight = isset( $max_weights[ $i ] ) && '' !== trim( $max_weights[ $i ] ) ? (float) $max_weights[ $i ] : '';
					$volume = isset( $max_volumes[ $i ] ) && '' !== trim( $max_volumes[ $i ] ) ? (float) $max_volumes[ $i ] : '';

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

			wp_safe_redirect( add_query_arg( array( 'page' => 'sale-restriction-pro', 'tab' => $current_tab, 'srp_saved' => '1' ), admin_url( 'admin.php' ) ) );
			exit;
		}
	}

	/**
	 * Renderiza la pantalla principal.
	 */
	public function render_admin_dashboard() {
		$action  = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : '';
		$rule_id = isset( $_GET['rule_id'] ) ? absint( $_GET['rule_id'] ) : 0;

		// Si se solicita crear o editar regla: mostrar formulario
		if ( 'new' === $action || ( 'edit' === $action && $rule_id > 0 ) ) {
			SRP_Rule_Form::render( $rule_id );
			return;
		}

		$active_tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'rules';

		// Avisos de error y éxito
		settings_errors( 'srp_notices' );

		if ( isset( $_GET['srp_saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible" style="margin-top: 15px;"><p><strong>' . esc_html__( 'Cambios guardados correctamente.', 'sale-restriction-pro' ) . '</strong></p></div>';
		}
		if ( isset( $_GET['srp_duplicated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible" style="margin-top: 15px;"><p><strong>' . esc_html__( 'Regla duplicada con éxito.', 'sale-restriction-pro' ) . '</strong></p></div>';
		}
		if ( isset( $_GET['srp_deleted'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-info is-dismissible" style="margin-top: 15px;"><p><strong>' . esc_html__( 'Regla eliminada.', 'sale-restriction-pro' ) . '</strong></p></div>';
		}

		// Datos del actualizador remoto (GitHub)
		$new_version = '';
		$release     = false;
		$update_err  = '';
		$plugin_slug = 'sale-restriction-pro/sale-restriction-pro.php';
		if ( class_exists( 'SRP_Updater' ) ) {
			$updater     = SRP_Updater::get_instance();
			$plugin_slug = $updater->get_plugin_slug();
			$release     = $updater->get_latest_github_release();
			if ( $release && isset( $release['version'] ) ) {
				$new_version = $release['version'];
			} else {
				$update_err = $updater->get_last_error();
			}
		}
		$has_update      = ! empty( $new_version ) && version_compare( SRP_VERSION, $new_version, '<' );
		$force_check_url = add_query_arg( array( 'page' => 'sale-restriction-pro', 'tab' => $active_tab, 'srp_force_update_check' => '1' ), admin_url( 'admin.php' ) );
		$upgrade_url     = wp_nonce_url( self_admin_url( 'update.php?action=upgrade-plugin&plugin=' . rawurlencode( $plugin_slug ) ), 'upgrade-plugin_' . $plugin_slug );

		if ( isset( $_GET['srp_update_checked'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( $has_update ) {
				echo '<div class="notice notice-warning is-dismissible" style="margin-top: 15px;"><p><strong>' . sprintf( esc_html__( 'Nueva versión disponible en GitHub: v%s. Pulsa "Actualizar ahora" para instalarla.', 'sale-restriction-pro' ), esc_html( $new_version ) ) . '</strong></p></div>';
			} elseif ( $release ) {
				echo '<div class="notice notice-success is-dismissible" style="margin-top: 15px;"><p><strong>' . sprintf( esc_html__( 'Sale Restriction Pro está actualizado a la última versión (v%s).', 'sale-restriction-pro' ), esc_html( SRP_VERSION ) ) . '</strong></p></div>';
			} else {
				$err_txt = ! empty( $update_err ) ? $update_err : __( 'No se pudo consultar GitHub en este momento.', 'sale-restriction-pro' );
				echo '<div class="notice notice-warning is-dismissible" style="margin-top: 15px;"><p><strong>' . esc_html( $err_txt ) . '</strong></p></div>';
			}
		}
		?>
		<div class="wrap srp-dashboard-wrap">
			<!-- CABECERA -->
			<div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 20px; border-bottom: 1px solid #c3c4c7; padding-bottom: 15px; flex-wrap: wrap; gap: 15px;">
				<div>
					<h1 style="margin: 0; font-size: 24px; display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
						<?php esc_html_e( 'Sale Restriction Pro', 'sale-restriction-pro' ); ?>
						<span style="font-size: 12px; font-weight: 600; background: #e8f4fd; color: #135e96; border: 1px solid #bfe1f8; padding: 2px 8px; border-radius: 12px;">
							v<?php echo esc_html( SRP_VERSION ); ?>
						</span>
					</h1>
					<p style="margin: 5px 0 0; color: #50575e; font-size: 14px;">
						<?php esc_html_e( 'Gestión de reglas de restricción de venta por país, catálogo y métodos de pago.', 'sale-restriction-pro' ); ?>
					</p>
				</div>
				<div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
					<!-- WIDGET COMPROBACIÓN / ACTUALIZACIÓN DE VERSIÓN -->
					<div id="srp_updater_header_container" style="display: flex; align-items: center; gap: 12px; background: #f8fafc; padding: 7px 14px; border-radius: 6px; border: 1px solid #dcdcde;">
						<div id="srp_updater_widget_status" style="font-size: 12px; color: #3c434a; text-align: right; line-height: 1.35;">
							<?php if ( $has_update ) : ?>
								<span style="display: block; font-weight: 700; color: #c2410c;">
									<?php esc_html_e( '¡Nueva versión disponible!', 'sale-restriction-pro' ); ?>
								</span>
								<?php printf( esc_html__( 'Última versión: %s', 'sale-restriction-pro' ), '<strong>v' . esc_html( $new_version ) . '</strong>' ); ?>
							<?php elseif ( $release ) : ?>
								<span style="color: #116329; font-weight: 600; display: inline-flex; align-items: center; gap: 5px;">
									<span style="width: 7px; height: 7px; background: #16a34a; border-radius: 50%; display: inline-block;"></span>
									<?php esc_html_e( 'Plugin actualizado', 'sale-restriction-pro' ); ?>
								</span>
							<?php else : ?>
								<span style="color: #646970; font-weight: 600;">
									<?php printf( esc_html__( 'Versión actual: v%s', 'sale-restriction-pro' ), esc_html( SRP_VERSION ) ); ?>
								</span>
							<?php endif; ?>
						</div>
						<div id="srp_updater_widget_action">
							<?php if ( $has_update ) : ?>
								<a href="<?php echo esc_url( $upgrade_url ); ?>" class="button button-primary" style="background: #ea580c; border-color: #c2410c; color: #fff; font-weight: 700;">
									<?php esc_html_e( 'Actualizar ahora', 'sale-restriction-pro' ); ?>
								</a>
							<?php else : ?>
								<a href="<?php echo esc_url( $force_check_url ); ?>" id="srp_force_update_check_btn" class="button button-secondary" style="font-weight: 600;">
									<?php esc_html_e( 'Comprobar versión', 'sale-restriction-pro' ); ?>
								</a>
							<?php endif; ?>
						</div>
					</div>

					<a href="<?php echo esc_url( admin_url( 'admin.php?page=sale-restriction-pro&action=new' ) ); ?>" class="button button-primary button-large" style="font-weight: 700;">
						<?php esc_html_e( 'Crear Nueva Regla', 'sale-restriction-pro' ); ?>
					</a>
				</div>
			</div>

			<!-- NAVEGACIÓN POR PESTAÑAS -->
			<nav class="nav-tab-wrapper woo-nav-tab-wrapper" style="margin-bottom: 20px;">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=sale-restriction-pro&tab=rules' ) ); ?>" class="nav-tab <?php echo 'rules' === $active_tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Listado de Reglas', 'sale-restriction-pro' ); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=sale-restriction-pro&tab=explorer' ) ); ?>" class="nav-tab <?php echo 'explorer' === $active_tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Explorador por País', 'sale-restriction-pro' ); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=sale-restriction-pro&tab=texts' ) ); ?>" class="nav-tab <?php echo 'texts' === $active_tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Visibilidad y Textos', 'sale-restriction-pro' ); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=sale-restriction-pro&tab=payments' ) ); ?>" class="nav-tab <?php echo 'payments' === $active_tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Métodos de Pago', 'sale-restriction-pro' ); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=sale-restriction-pro&tab=physical' ) ); ?>" class="nav-tab <?php echo 'physical' === $active_tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Límites Peso y Volumen', 'sale-restriction-pro' ); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=sale-restriction-pro&tab=simulator' ) ); ?>" class="nav-tab <?php echo 'simulator' === $active_tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Simulador en Vivo', 'sale-restriction-pro' ); ?>
				</a>
			</nav>

			<!-- CONTENIDO DE PESTAÑAS -->
			<?php if ( 'rules' === $active_tab ) : ?>
				<?php SRP_Rules_Table::render(); ?>

			<?php elseif ( 'explorer' === $active_tab ) : ?>
				<?php
				$selected_country = isset( $_GET['country'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_GET['country'] ) ) ) : 'ES';
				$explorer = new SRP_Country_Explorer( new SRP_Evaluator() );
				$explorer->render( $selected_country );
				?>

			<?php elseif ( 'texts' === $active_tab ) : ?>
				<?php $this->render_texts_tab(); ?>

			<?php elseif ( 'payments' === $active_tab ) : ?>
				<?php $this->render_payments_tab(); ?>

			<?php elseif ( 'physical' === $active_tab ) : ?>
				<?php $this->render_physical_tab(); ?>

			<?php elseif ( 'simulator' === $active_tab ) : ?>
				<?php $this->render_simulator_tab(); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Pestaña de Visibilidad y Textos Predefinidos.
	 */
	private function render_texts_tab() {
		$notice_text     = get_option( 'srp_custom_notice_text', __( 'Producto no disponible para tu país', 'sale-restriction-pro' ) );
		$price_text      = get_option( 'srp_custom_price_text', __( 'No disponible para tu país', 'sale-restriction-pro' ) );
		$button_text     = get_option( 'srp_custom_button_text', __( 'No disponible', 'sale-restriction-pro' ) );
		$direct_act      = get_option( 'srp_direct_access_action', 'redirect_shop' );
		$direct_url      = get_option( 'srp_direct_access_redirect_url', '' );
		$contact_email   = get_option( 'srp_contact_email', '' );
		$contact_wa      = get_option( 'srp_contact_whatsapp', '' );
		$contact_wamsg   = get_option( 'srp_contact_whatsapp_msg', '' );
		$countries_scope = get_option( 'srp_countries_scope', 'all' );
		$wc_allowed_count = function_exists( 'WC' ) && WC()->countries && method_exists( WC()->countries, 'get_allowed_countries' ) ? count( (array) WC()->countries->get_allowed_countries() ) : 0;
		?>
		<form method="post" action="">
			<?php wp_nonce_field( 'srp_save_dashboard', 'srp_save_dashboard_nonce' ); ?>
			<input type="hidden" name="srp_active_tab" value="texts" />

			<!-- ALCANCE DE PAÍSES E INTEGRACIÓN CON WOOCOMMERCE -->
			<div class="srp-card" style="border-left: 4px solid #2271b1;">
				<h2 style="margin-top: 0; font-size: 17px; border-bottom: 1px solid #dcdcde; padding-bottom: 10px;">
					<?php esc_html_e( 'Alcance de Países e Integración con WooCommerce', 'sale-restriction-pro' ); ?>
				</h2>
				<p style="color: #646970;">
					<?php esc_html_e( 'Define cómo se comporta el plugin frente a las ubicaciones de venta configuradas en WooCommerce (Ajustes -> General -> Ubicación de venta).', 'sale-restriction-pro' ); ?>
				</p>

				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Lista de países en el plugin:', 'sale-restriction-pro' ); ?></th>
						<td>
							<label style="display: block; margin-bottom: 14px; cursor: pointer;">
								<input type="radio" name="srp_countries_scope" value="all" <?php checked( $countries_scope, 'all' ); ?> />
								<strong><?php esc_html_e( 'Todos los países del mundo (~250 países)', 'sale-restriction-pro' ); ?></strong>
								<span class="description" style="display: block; margin-top: 4px; margin-left: 24px; color: #50575e;">
									<?php esc_html_e( 'Control total e independiente. Podrás crear reglas para cualquier país del mundo en los selectores, independientemente de los ajustes de WooCommerce.', 'sale-restriction-pro' ); ?>
								</span>
							</label>

							<label style="display: block; cursor: pointer;">
								<input type="radio" name="srp_countries_scope" value="wc_allowed" <?php checked( $countries_scope, 'wc_allowed' ); ?> />
								<strong>
									<?php
									printf(
										/* translators: %d: Número de países de venta */
										esc_html__( 'Ceñirse a los países de venta configurados en WooCommerce (%d países detectados)', 'sale-restriction-pro' ),
										(int) $wc_allowed_count
									);
									?>
								</strong>
								<span class="description" style="display: block; margin-top: 4px; margin-left: 24px; color: #50575e;">
									<?php esc_html_e( 'Optimiza todos los desplegables de reglas, pasarelas de pago y explorador para que muestren únicamente tus países de venta activos en WooCommerce. Además, bloquea automáticamente el catálogo a visitantes de países fuera de esa lista.', 'sale-restriction-pro' ); ?>
								</span>
							</label>
						</td>
					</tr>
				</table>
			</div>

			<div class="srp-card">
				<h2 style="margin-top: 0; font-size: 17px; border-bottom: 1px solid #dcdcde; padding-bottom: 10px;">
					<?php esc_html_e( 'Mensajes Predefinidos y Avisos por Defecto', 'sale-restriction-pro' ); ?>
				</h2>
				<p style="color: #646970;">
					<?php esc_html_e( 'Configura los textos generales que se mostrarán en la tienda. Cualquier regla que no defina su propio mensaje usará estos valores por defecto.', 'sale-restriction-pro' ); ?>
				</p>

				<table class="form-table">
					<tr>
						<th scope="row">
							<label for="srp_custom_notice_text"><?php esc_html_e( 'Mensaje de no disponibilidad en ficha / checkout:', 'sale-restriction-pro' ); ?></label>
						</th>
						<td>
							<input type="text" name="srp_custom_notice_text" id="srp_custom_notice_text" value="<?php echo esc_attr( $notice_text ); ?>" class="regular-text" style="width: 100%; max-width: 550px;" />
							<p class="description">
								<?php esc_html_e( 'Aviso que se muestra en la página del producto y en el checkout cuando se aplica una restricción (por ejemplo: "Producto no disponible para tu país").', 'sale-restriction-pro' ); ?>
							</p>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="srp_custom_price_text"><?php esc_html_e( 'Texto sustitutivo del precio:', 'sale-restriction-pro' ); ?></label>
						</th>
						<td>
							<input type="text" name="srp_custom_price_text" id="srp_custom_price_text" value="<?php echo esc_attr( $price_text ); ?>" class="regular-text" style="width: 100%; max-width: 400px;" />
							<p class="description">
								<?php esc_html_e( 'Texto que se muestra en lugar del precio cuando la regla activa tiene la acción "Ocultar precio y botón Añadir al carrito".', 'sale-restriction-pro' ); ?>
							</p>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="srp_custom_button_text"><?php esc_html_e( 'Texto sustitutivo del botón en catálogo:', 'sale-restriction-pro' ); ?></label>
						</th>
						<td>
							<input type="text" name="srp_custom_button_text" id="srp_custom_button_text" value="<?php echo esc_attr( $button_text ); ?>" class="regular-text" style="width: 100%; max-width: 400px;" />
							<p class="description">
								<?php esc_html_e( 'Texto para el botón deshabilitado en los listados de catálogo cuando se oculta el botón de compra.', 'sale-restriction-pro' ); ?>
							</p>
						</td>
					</tr>
				</table>
			</div>

			<div class="srp-card">
				<h2 style="margin-top: 0; font-size: 17px; border-bottom: 1px solid #dcdcde; padding-bottom: 10px;">
					<?php esc_html_e( 'Utilidades de Contacto con la Tienda (Email y WhatsApp)', 'sale-restriction-pro' ); ?>
				</h2>
				<p style="color: #646970;">
					<?php esc_html_e( 'Canales generales de contacto para que los clientes consulten la disponibilidad de productos restringidos desde la ficha de producto.', 'sale-restriction-pro' ); ?>
				</p>

				<table class="form-table">
					<tr>
						<th scope="row">
							<label for="srp_contact_email"><?php esc_html_e( 'Email para recibir consultas:', 'sale-restriction-pro' ); ?></label>
						</th>
						<td>
							<input type="email" name="srp_contact_email" id="srp_contact_email" value="<?php echo esc_attr( $contact_email ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" class="regular-text" style="width: 100%; max-width: 450px;" />
							<p class="description">
								<?php esc_html_e( 'Correo electrónico donde se enviarán las consultas del formulario web. Si se deja vacío, se enviará al email de administración de WordPress.', 'sale-restriction-pro' ); ?>
							</p>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="srp_contact_whatsapp"><?php esc_html_e( 'Teléfono para WhatsApp:', 'sale-restriction-pro' ); ?></label>
						</th>
						<td>
							<input type="text" name="srp_contact_whatsapp" id="srp_contact_whatsapp" value="<?php echo esc_attr( $contact_wa ); ?>" placeholder="Ej: 34612345678" class="regular-text" style="width: 100%; max-width: 350px;" />
							<p class="description">
								<?php esc_html_e( 'Introduce el número con el código de país sin espacios ni símbolos (ej: 34612345678 para España, 351912345678 para Portugal).', 'sale-restriction-pro' ); ?>
							</p>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="srp_contact_whatsapp_msg"><?php esc_html_e( 'Mensaje inicial de WhatsApp:', 'sale-restriction-pro' ); ?></label>
						</th>
						<td>
							<textarea name="srp_contact_whatsapp_msg" id="srp_contact_whatsapp_msg" rows="3" class="large-text" style="max-width: 600px;" placeholder="<?php esc_attr_e( 'Hola, me interesa el producto &quot;{producto}&quot; (SKU: {sku}) pero no está disponible para envíos a {pais}. ¿Podrían informarme?', 'sale-restriction-pro' ); ?>"><?php echo esc_textarea( $contact_wamsg ); ?></textarea>
							<p class="description">
								<?php esc_html_e( 'Texto inicial que aparecerá en el chat de WhatsApp al hacer clic. Etiquetas disponibles: {producto}, {sku}, {pais}.', 'sale-restriction-pro' ); ?>
							</p>
						</td>
					</tr>
				</table>
			</div>

			<div class="srp-card">
				<h2 style="margin-top: 0; font-size: 17px; border-bottom: 1px solid #dcdcde; padding-bottom: 10px;">
					<?php esc_html_e( 'Comportamiento de Enlaces Directos (Productos Ocultos)', 'sale-restriction-pro' ); ?>
				</h2>
				<p style="color: #646970;">
					<?php esc_html_e( '¿Qué debe ocurrir cuando un usuario de un país restringido accede por URL directa a un producto con la opción "Ocultar producto completo"?', 'sale-restriction-pro' ); ?>
				</p>

				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Acción ante acceso directo:', 'sale-restriction-pro' ); ?></th>
						<td>
							<label style="display: block; margin-bottom: 8px;">
								<input type="radio" name="srp_direct_access_action" value="redirect_shop" <?php checked( $direct_act, 'redirect_shop' ); ?> />
								<strong><?php esc_html_e( 'Redirigir a la tienda principal con un aviso informativo', 'sale-restriction-pro' ); ?></strong>
							</label>
							<label style="display: block; margin-bottom: 8px;">
								<input type="radio" name="srp_direct_access_action" value="custom_url" <?php checked( $direct_act, 'custom_url' ); ?> />
								<strong><?php esc_html_e( 'Redirigir a una URL personalizada', 'sale-restriction-pro' ); ?></strong>
							</label>
							<label style="display: block;">
								<input type="radio" name="srp_direct_access_action" value="404" <?php checked( $direct_act, '404' ); ?> />
								<strong><?php esc_html_e( 'Mostrar página de Error 404 (No encontrado)', 'sale-restriction-pro' ); ?></strong>
							</label>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="srp_direct_access_redirect_url"><?php esc_html_e( 'URL de redirección personalizada:', 'sale-restriction-pro' ); ?></label>
						</th>
						<td>
							<input type="url" name="srp_direct_access_redirect_url" id="srp_direct_access_redirect_url" value="<?php echo esc_attr( $direct_url ); ?>" placeholder="https://..." class="regular-text" style="width: 100%; max-width: 550px;" />
							<p class="description">
								<?php esc_html_e( 'Solo aplica si seleccionaste la opción de redirigir a una URL personalizada.', 'sale-restriction-pro' ); ?>
							</p>
						</td>
					</tr>
				</table>
			</div>

			<p class="submit">
				<button type="submit" class="button button-primary button-large">
					<?php esc_html_e( 'Guardar Ajustes de Visibilidad y Textos', 'sale-restriction-pro' ); ?>
				</button>
			</p>
		</form>
		<?php
	}

	/**
	 * Métodos de pago por país.
	 */
	private function render_payments_tab() {
		$gateways      = WC()->payment_gateways ? WC()->payment_gateways->payment_gateways() : array();
		$rules         = get_option( 'srp_payment_gateway_rules', array() );
		$all_countries = SRP_Helper::get_countries();
		?>
		<form method="post" action="">
			<?php wp_nonce_field( 'srp_save_dashboard', 'srp_save_dashboard_nonce' ); ?>
			<input type="hidden" name="srp_active_tab" value="payments" />

			<div class="srp-card">
				<h2 style="margin-top: 0; font-size: 17px;">
					<?php esc_html_e( 'Restricción de Métodos y Pasarelas de Pago por País', 'sale-restriction-pro' ); ?>
				</h2>
				<p style="color: #646970;">
					<?php esc_html_e( 'Oculta o muestra pasarelas de pago específicas según el país de envío o facturación del cliente en el Checkout.', 'sale-restriction-pro' ); ?>
				</p>

				<?php if ( empty( $gateways ) ) : ?>
					<p style="color: #646970;"><?php esc_html_e( 'No hay pasarelas de pago instaladas o activas en WooCommerce.', 'sale-restriction-pro' ); ?></p>
				<?php else : ?>
					<table class="widefat striped" style="border: 1px solid #c3c4c7; border-radius: 6px; overflow: hidden;">
						<thead>
							<tr>
								<th style="width: 25%;"><?php esc_html_e( 'Pasarela de Pago', 'sale-restriction-pro' ); ?></th>
								<th style="width: 25%;"><?php esc_html_e( 'Comportamiento', 'sale-restriction-pro' ); ?></th>
								<th style="width: 50%;"><?php esc_html_e( 'Países Seleccionados', 'sale-restriction-pro' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $gateways as $gid => $gateway ) : ?>
								<?php
								$rule             = isset( $rules[ $gid ] ) ? $rules[ $gid ] : array();
								$current_mode     = isset( $rule['mode'] ) ? $rule['mode'] : 'all';
								$target_countries = isset( $rule['countries'] ) && is_array( $rule['countries'] ) ? $rule['countries'] : array();
								?>
								<tr>
									<td>
										<strong><?php echo esc_html( $gateway->get_title() ); ?></strong>
										<div style="font-size: 11px; color: #646970;">ID: <code><?php echo esc_html( $gid ); ?></code></div>
									</td>
									<td>
										<select name="srp_gateway_mode[<?php echo esc_attr( $gid ); ?>]" class="srp-gw-mode-select" data-gid="<?php echo esc_attr( $gid ); ?>" style="width: 100%;">
											<option value="all" <?php selected( $current_mode, 'all' ); ?>>
												<?php esc_html_e( 'Disponible en todos los países', 'sale-restriction-pro' ); ?>
											</option>
											<option value="allow_only" <?php selected( $current_mode, 'allow_only' ); ?>>
												<?php esc_html_e( 'Permitir solo en estos países', 'sale-restriction-pro' ); ?>
											</option>
											<option value="block" <?php selected( $current_mode, 'block' ); ?>>
												<?php esc_html_e( 'Bloquear en estos países', 'sale-restriction-pro' ); ?>
											</option>
										</select>
									</td>
									<td>
										<div class="srp-gw-all-note" id="srp_gw_note_<?php echo esc_attr( $gid ); ?>" style="<?php echo ( 'all' === $current_mode ) ? 'display: block;' : 'display: none;'; ?> padding: 6px 0; color: #646970; font-style: italic; font-size: 13px;">
											<?php esc_html_e( 'Disponible en todo el mundo (sin restricciones)', 'sale-restriction-pro' ); ?>
										</div>
										<div class="srp-gw-select-wrap" id="srp_gw_wrap_<?php echo esc_attr( $gid ); ?>" style="<?php echo ( 'all' !== $current_mode ) ? 'display: block;' : 'display: none;'; ?>">
											<select name="srp_gateway_countries[<?php echo esc_attr( $gid ); ?>][]" id="srp_gw_select_<?php echo esc_attr( $gid ); ?>" class="wc-enhanced-select srp-select2" multiple="multiple" style="width: 100%;" data-placeholder="<?php esc_attr_e( 'Seleccionar países...', 'sale-restriction-pro' ); ?>">
												<?php foreach ( $all_countries as $code => $name ) : ?>
													<option value="<?php echo esc_attr( $code ); ?>" <?php echo in_array( $code, $target_countries, true ) ? 'selected="selected"' : ''; ?>>
														<?php echo esc_html( $name . ' (' . $code . ')' ); ?>
													</option>
												<?php endforeach; ?>
											</select>
										</div>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>

					<script>
					jQuery(function($){
						$('.srp-gw-mode-select').on('change', function(){
							var gid = $(this).data('gid');
							var mode = $(this).val();
							if(mode === 'all'){
								$('#srp_gw_note_' + gid).show();
								$('#srp_gw_wrap_' + gid).hide();
							} else {
								$('#srp_gw_note_' + gid).hide();
								$('#srp_gw_wrap_' + gid).show();
								if ( $.fn.select2 ) {
									$('#srp_gw_select_' + gid).select2({ width: '100%' });
								}
							}
						});
					});
					</script>
				<?php endif; ?>
			</div>

			<p class="submit">
				<button type="submit" class="button button-primary button-large">
					<?php esc_html_e( 'Guardar Reglas de Métodos de Pago', 'sale-restriction-pro' ); ?>
				</button>
			</p>
		</form>
		<?php
	}

	/**
	 * Límites físicos de peso y volumen.
	 */
	private function render_physical_tab() {
		$weight_unit   = SRP_Helper::get_weight_unit();
		$dim_unit      = SRP_Helper::get_dimension_unit() . '³';
		$all_countries = SRP_Helper::get_countries();
		$limits        = get_option( 'srp_country_physical_limits', array() );
		?>
		<form method="post" action="">
			<?php wp_nonce_field( 'srp_save_dashboard', 'srp_save_dashboard_nonce' ); ?>
			<input type="hidden" name="srp_active_tab" value="physical" />

			<div class="srp-card">
				<h2 style="margin-top: 0; font-size: 17px;">
					<?php esc_html_e( 'Control Físico en Carrito (Peso y Volumen por País)', 'sale-restriction-pro' ); ?>
				</h2>
				<p style="color: #646970;">
					<?php esc_html_e( 'Configura umbrales máximos de masa y volumen acumulados en el carrito para cada país. Si el pedido supera el límite, se bloquea la orden en carrito y checkout.', 'sale-restriction-pro' ); ?>
				</p>

				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Validación física', 'sale-restriction-pro' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="srp_enable_physical_limits" value="yes" <?php checked( get_option( 'srp_enable_physical_limits', 'no' ), 'yes' ); ?> />
								<strong><?php esc_html_e( 'Activar comprobación de peso y volumen acumulado', 'sale-restriction-pro' ); ?></strong>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php printf( esc_html__( 'Límite de Peso Global (%s)', 'sale-restriction-pro' ), esc_html( $weight_unit ) ); ?></th>
						<td>
							<input type="number" step="0.01" min="0" name="srp_default_max_weight" value="<?php echo esc_attr( get_option( 'srp_default_max_weight', '' ) ); ?>" placeholder="<?php esc_attr_e( 'Sin límite', 'sale-restriction-pro' ); ?>" class="regular-text" style="width: 130px;" />
							<span class="description"><?php esc_html_e( 'Aplica por defecto a países sin regla explícita.', 'sale-restriction-pro' ); ?></span>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php printf( esc_html__( 'Límite de Volumen Global (%s)', 'sale-restriction-pro' ), esc_html( $dim_unit ) ); ?></th>
						<td>
							<input type="number" step="0.01" min="0" name="srp_default_max_volume" value="<?php echo esc_attr( get_option( 'srp_default_max_volume', '' ) ); ?>" placeholder="<?php esc_attr_e( 'Sin límite', 'sale-restriction-pro' ); ?>" class="regular-text" style="width: 130px;" />
							<span class="description"><?php esc_html_e( 'Aplica por defecto a países sin regla explícita.', 'sale-restriction-pro' ); ?></span>
						</td>
					</tr>
				</table>

				<hr style="margin: 20px 0; border: 0; border-top: 1px solid #dcdcde;">

				<h3><?php esc_html_e( 'Reglas Específicas por País', 'sale-restriction-pro' ); ?></h3>

				<table class="widefat wc_input_table" id="srp_country_limits_table" style="max-width: 850px; margin-bottom: 15px;">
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
							foreach ( $limits as $row ) :
								$country    = isset( $row['country'] ) ? strtoupper( $row['country'] ) : '';
								$max_weight = isset( $row['max_weight'] ) ? $row['max_weight'] : '';
								$max_volume = isset( $row['max_volume'] ) ? $row['max_volume'] : '';
								?>
								<tr class="srp-limit-row">
									<td>
										<select name="srp_limit_country[]" class="wc-enhanced-select srp-country-select" style="width: 100%;">
											<option value=""><?php esc_html_e( '-- Selecciona un país --', 'sale-restriction-pro' ); ?></option>
											<?php foreach ( $all_countries as $code => $name ) : ?>
												<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $country, $code ); ?>>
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
										<button type="button" class="button button-secondary srp-remove-row-btn">&times;</button>
									</td>
								</tr>
								<?php
							endforeach;
						endif;
						?>
					</tbody>
				</table>

				<button type="button" class="button button-secondary" id="srp_add_limit_row_btn">
					+ <?php esc_html_e( 'Añadir Límite de País', 'sale-restriction-pro' ); ?>
				</button>
			</div>

			<p class="submit">
				<button type="submit" class="button button-primary button-large">
					<?php esc_html_e( 'Guardar Límites Físicos', 'sale-restriction-pro' ); ?>
				</button>
			</p>
		</form>
		<?php
	}

	/**
	 * Simulador del embudo en vivo.
	 */
	private function render_simulator_tab() {
		$all_countries = SRP_Helper::get_countries();

		$selected_product_id = isset( $_POST['srp_sim_product_id'] ) ? absint( $_POST['srp_sim_product_id'] ) : 0;
		$selected_country    = isset( $_POST['srp_sim_country'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['srp_sim_country'] ) ) ) : '';

		$simulation_result = null;
		if ( $selected_product_id > 0 && ! empty( $selected_country ) ) {
			check_admin_referer( 'srp_run_simulation', 'srp_sim_nonce' );
			$evaluator = new SRP_Evaluator();
			$simulation_result = $evaluator->get_restriction_details( $selected_product_id, $selected_country );
		}
		?>
		<div class="srp-card" style="max-width: 850px;">
			<h2 style="margin-top: 0; font-size: 17px;">
				<?php esc_html_e( 'Simulador y Diagnóstico del Embudo en Vivo', 'sale-restriction-pro' ); ?>
			</h2>
			<p style="color: #646970;">
				<?php esc_html_e( 'Comprueba en tiempo real cómo responderá la tienda ante un cliente de cualquier país y cualquier producto específico.', 'sale-restriction-pro' ); ?>
			</p>

			<form method="post" action="">
				<?php wp_nonce_field( 'srp_run_simulation', 'srp_sim_nonce' ); ?>

				<table class="form-table">
					<tr>
						<th scope="row">
							<label for="srp_sim_product_id"><?php esc_html_e( 'Producto:', 'sale-restriction-pro' ); ?></label>
						</th>
						<td>
							<select name="srp_sim_product_id" id="srp_sim_product_id" class="srp-product-ajax-search" style="width: 100%; max-width: 480px;" data-placeholder="<?php esc_attr_e( 'Buscar producto por nombre o SKU...', 'sale-restriction-pro' ); ?>">
								<option value=""><?php esc_html_e( '-- Buscar producto por nombre o SKU --', 'sale-restriction-pro' ); ?></option>
								<?php if ( $selected_product_id > 0 ) : ?>
									<?php $sel_label = SRP_Helper::format_product_label( $selected_product_id ); ?>
									<?php if ( $sel_label ) : ?>
										<option value="<?php echo esc_attr( $selected_product_id ); ?>" selected="selected">
											<?php echo esc_html( $sel_label ); ?>
										</option>
									<?php endif; ?>
								<?php endif; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="srp_sim_country"><?php esc_html_e( 'País a Probar:', 'sale-restriction-pro' ); ?></label>
						</th>
						<td>
							<select name="srp_sim_country" id="srp_sim_country" class="wc-enhanced-select srp-select2" style="width: 100%; max-width: 480px;">
								<option value=""><?php esc_html_e( '-- Selecciona un país --', 'sale-restriction-pro' ); ?></option>
								<?php foreach ( $all_countries as $code => $name ) : ?>
									<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $selected_country, $code ); ?>>
										<?php echo esc_html( $name . ' (' . $code . ')' ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
				</table>

				<p class="submit">
					<button type="submit" class="button button-primary button-large">
						<?php esc_html_e( 'Simular y Diagnosticar', 'sale-restriction-pro' ); ?>
					</button>
				</p>
			</form>

			<?php if ( null !== $simulation_result ) : ?>
				<?php
				$is_blocked  = $simulation_result['is_restricted'];
				$card_bg     = $is_blocked ? '#ffebe9' : '#dafbe1';
				$card_border = $is_blocked ? '#cf222e' : '#116329';
				$status_text = $is_blocked ? __( 'VENTA RESTRINGIDA / BLOQUEADA', 'sale-restriction-pro' ) : __( 'VENTA PERMITIDA', 'sale-restriction-pro' );
				?>
				<div style="background: <?php echo esc_attr( $card_bg ); ?>; border: 2px solid <?php echo esc_attr( $card_border ); ?>; border-radius: 8px; padding: 20px; margin-top: 20px;">
					<h3 style="margin-top: 0; color: <?php echo esc_attr( $card_border ); ?>; font-size: 18px;">
						<?php echo esc_html( $status_text ); ?>
					</h3>
					<p style="font-size: 14px; font-weight: 600; margin-bottom: 15px;">
						<?php echo esc_html( $simulation_result['reason'] ); ?>
					</p>

					<h4 style="margin: 15px 0 8px; text-transform: uppercase; font-size: 12px; color: #50575e;">
						<?php esc_html_e( 'Trazabilidad del Embudo Paso a Paso:', 'sale-restriction-pro' ); ?>
					</h4>
					<ul style="background: #fff; border: 1px solid #dcdcde; border-radius: 6px; padding: 12px 18px; margin: 0;">
						<?php foreach ( $simulation_result['trace'] as $step ) : ?>
							<li style="margin: 8px 0; font-size: 13px;">
								<strong><?php echo esc_html( $step['step'] ); ?>:</strong>
								<span style="font-weight: 700; color: <?php echo 'BLOCKED' === $step['status'] ? '#cf222e' : ( 'ALLOWED' === $step['status'] ? '#116329' : '#646970' ); ?>;">
									[<?php echo esc_html( $step['status'] ); ?>]
								</span>
								<?php echo esc_html( $step['message'] ); ?>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * AJAX: Fuerza la comprobación de actualizaciones en GitHub en tiempo real.
	 */
	public function ajax_force_update_check() {
		if ( ! check_ajax_referer( 'srp_updater_nonce', 'security', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Error de seguridad al comprobar versión.', 'sale-restriction-pro' ) ) );
		}

		if ( ! $this->check_admin_caps() ) {
			wp_send_json_error( array( 'message' => __( 'No tienes permisos suficientes.', 'sale-restriction-pro' ) ) );
		}

		delete_transient( 'srp_github_update_check' );
		delete_site_transient( 'update_plugins' );

		$new_version = '';
		$error_msg   = '';
		$plugin_slug = 'sale-restriction-pro/sale-restriction-pro.php';
		$release     = false;

		if ( class_exists( 'SRP_Updater' ) ) {
			$updater     = SRP_Updater::get_instance();
			$plugin_slug = $updater->get_plugin_slug();
			$release     = $updater->get_latest_github_release( true );
			if ( $release && ! empty( $release['version'] ) ) {
				$new_version = $release['version'];
			} else {
				$error_msg = $updater->get_last_error();
			}
		}

		if ( ! $release ) {
			wp_send_json_error( array(
				'current_version' => SRP_VERSION,
				'message'         => ! empty( $error_msg ) ? $error_msg : __( 'No se pudo obtener la última versión desde GitHub.', 'sale-restriction-pro' ),
			) );
		}

		$has_update = ! empty( $new_version ) && version_compare( SRP_VERSION, $new_version, '<' );
		$update_url = wp_nonce_url( self_admin_url( 'update.php?action=upgrade-plugin&plugin=' . rawurlencode( $plugin_slug ) ), 'upgrade-plugin_' . $plugin_slug );

		wp_send_json_success( array(
			'has_update'      => $has_update,
			'current_version' => SRP_VERSION,
			'new_version'     => $new_version,
			'update_url'      => $update_url,
		) );
	}

	/**
	 * AJAX: Busca productos publicados por nombre, SKU (incluyendo SKU de variaciones) o ID.
	 */
	public function ajax_search_products() {
		if ( ! check_ajax_referer( 'srp_search_products_nonce', 'security', false ) ) {
			wp_send_json( array( 'results' => array() ) );
		}

		if ( ! $this->check_admin_caps() ) {
			wp_send_json( array( 'results' => array() ) );
		}

		global $wpdb;

		$term = '';
		if ( isset( $_REQUEST['q'] ) ) {
			$term = trim( sanitize_text_field( wp_unslash( $_REQUEST['q'] ) ) );
		} elseif ( isset( $_REQUEST['term'] ) ) {
			$term = trim( sanitize_text_field( wp_unslash( $_REQUEST['term'] ) ) );
		}

		$product_ids = array();

		if ( '' === $term ) {
			$product_ids = $wpdb->get_col(
				"SELECT ID FROM {$wpdb->posts}
				WHERE post_type = 'product' AND post_status = 'publish'
				ORDER BY post_title ASC
				LIMIT 30"
			);
		} else {
			$like       = '%' . $wpdb->esc_like( $term ) . '%';
			$numeric_id = ctype_digit( $term ) ? absint( $term ) : 0;

			$product_ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT p.ID
					FROM {$wpdb->posts} p
					LEFT JOIN {$wpdb->postmeta} pm ON (p.ID = pm.post_id AND pm.meta_key = '_sku')
					LEFT JOIN {$wpdb->posts} vp ON (vp.post_parent = p.ID AND vp.post_type = 'product_variation' AND vp.post_status = 'publish')
					LEFT JOIN {$wpdb->postmeta} vpm ON (vp.ID = vpm.post_id AND vpm.meta_key = '_sku')
					WHERE p.post_type = 'product'
					AND p.post_status = 'publish'
					AND (
						p.post_title LIKE %s
						OR pm.meta_value LIKE %s
						OR vpm.meta_value LIKE %s
						OR (%d > 0 AND p.ID = %d)
					)
					ORDER BY
						CASE WHEN pm.meta_value = %s OR vpm.meta_value = %s THEN 0 ELSE 1 END,
						p.post_title ASC
					LIMIT 40",
					$like,
					$like,
					$like,
					$numeric_id,
					$numeric_id,
					$term,
					$term
				)
			);
		}

		$results = array();
		if ( ! empty( $product_ids ) ) {
			foreach ( $product_ids as $pid ) {
				$label = SRP_Helper::format_product_label( (int) $pid );
				if ( '' !== $label ) {
					$results[] = array(
						'id'   => (int) $pid,
						'text' => $label,
					);
				}
			}
		}

		wp_send_json( array( 'results' => $results ) );
	}
}
