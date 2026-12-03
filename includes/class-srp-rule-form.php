<?php
/**
 * Formulario de Creación y Edición de Reglas de Restricción.
 *
 * @package SaleRestrictionPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SRP_Rule_Form {

	/**
	 * Renderiza el formulario de alta/edición de una regla.
	 *
	 * @param int $rule_id 0 para nueva regla, o ID existente.
	 */
	public static function render( $rule_id = 0 ) {
		$is_edit = ( $rule_id > 0 );
		$rule    = $is_edit ? SRP_Rule::get_rule( $rule_id ) : array();

		// Valores por defecto
		$title            = isset( $rule['title'] ) ? $rule['title'] : '';
		$is_active        = isset( $rule['is_active'] ) ? $rule['is_active'] : true;
		$mode             = isset( $rule['mode'] ) ? $rule['mode'] : 'block';
		$action           = isset( $rule['action'] ) ? $rule['action'] : 'hide_complete';
		$countries        = isset( $rule['countries'] ) ? (array) $rule['countries'] : array();
		$categories       = isset( $rule['categories'] ) ? (array) $rule['categories'] : array();
		$brands           = isset( $rule['brands'] ) ? (array) $rule['brands'] : array();
		$tags             = isset( $rule['tags'] ) ? (array) $rule['tags'] : array();
		$products         = isset( $rule['products'] ) ? (array) $rule['products'] : array();
		$exclude_products   = isset( $rule['exclude_products'] ) ? (array) $rule['exclude_products'] : array();
		$max_weight         = isset( $rule['max_weight'] ) ? $rule['max_weight'] : '';
		$max_volume         = isset( $rule['max_volume'] ) ? $rule['max_volume'] : '';
		$custom_notice_text      = isset( $rule['custom_notice_text'] ) ? $rule['custom_notice_text'] : '';
		$custom_price_text       = isset( $rule['custom_price_text'] ) ? $rule['custom_price_text'] : '';
		$custom_button_text      = isset( $rule['custom_button_text'] ) ? $rule['custom_button_text'] : '';
		$enable_contact_email    = isset( $rule['enable_contact_email'] ) ? $rule['enable_contact_email'] : '0';
		$enable_contact_whatsapp = isset( $rule['enable_contact_whatsapp'] ) ? $rule['enable_contact_whatsapp'] : '0';
		$rule_contact_email      = isset( $rule['rule_contact_email'] ) ? $rule['rule_contact_email'] : '';
		$rule_contact_whatsapp   = isset( $rule['rule_contact_whatsapp'] ) ? $rule['rule_contact_whatsapp'] : '';

		// Opciones para selectores
		$all_countries = SRP_Helper::get_countries();
		$all_cats      = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
		$all_tags      = get_terms( array( 'taxonomy' => 'product_tag', 'hide_empty' => false ) );

		// Marcas disponibles
		$all_brands = array();
		foreach ( SRP_Helper::get_brand_taxonomies() as $btax ) {
			if ( taxonomy_exists( $btax ) ) {
				$bterms = get_terms( array( 'taxonomy' => $btax, 'hide_empty' => false ) );
				if ( ! is_wp_error( $bterms ) ) {
					$all_brands = array_merge( $all_brands, $bterms );
				}
			}
		}

		// Comprobar conflictos inteligentes
		$conflicts = $is_edit ? SRP_Rule::detect_conflicts( $rule_id ) : array();
		?>
		<div class="wrap srp-dashboard-wrap">
			<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; border-bottom: 1px solid #c3c4c7; padding-bottom: 15px;">
				<div>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=sale-restriction-pro' ) ); ?>" class="button button-secondary" style="margin-bottom: 8px;">
						&larr; <?php esc_html_e( 'Volver al listado de reglas', 'sale-restriction-pro' ); ?>
					</a>
					<h1 style="margin: 0; font-size: 22px;">
						<?php echo $is_edit ? sprintf( esc_html__( 'Editar Regla: %s', 'sale-restriction-pro' ), esc_html( $title ) ) : esc_html__( 'Añadir Nueva Regla de Restricción', 'sale-restriction-pro' ); ?>
					</h1>
				</div>
			</div>

			<!-- ALERTA DE CONFLICTOS -->
			<?php if ( ! empty( $conflicts ) ) : ?>
				<div class="notice notice-warning" style="border-left-color: #d63638; padding: 15px; margin-bottom: 20px; background: #fff8f8;">
					<h3 style="margin: 0 0 8px; color: #d63638;">
						<?php esc_html_e( 'Atención: Conflictos detectados con otras reglas activas', 'sale-restriction-pro' ); ?>
					</h3>
					<ul style="margin: 0; padding-left: 20px;">
						<?php foreach ( $conflicts as $c ) : ?>
							<li style="margin-bottom: 6px;">
								<strong><?php echo esc_html( $c['message'] ); ?></strong>
								<?php if ( ! empty( $c['sample_products'] ) ) : ?>
									<br><small style="color: #646970;"><?php printf( esc_html__( 'Productos afectados: %s', 'sale-restriction-pro' ), esc_html( implode( ', ', $c['sample_products'] ) ) ); ?></small>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=sale-restriction-pro' ) ); ?>">
				<input type="hidden" name="page" value="sale-restriction-pro" />
				<input type="hidden" name="srp_action" value="save_rule" />
				<input type="hidden" name="rule_id" value="<?php echo esc_attr( $rule_id ); ?>" />
				<?php wp_nonce_field( 'srp_save_rule_nonce', 'srp_rule_nonce' ); ?>

				<!-- BLOQUE 1: NOMBRE Y ESTADO -->
				<div class="srp-card">
					<div style="display: flex; gap: 20px; align-items: center; flex-wrap: wrap;">
						<div style="flex: 1; min-width: 300px;">
							<label for="rule_title" style="display: block; font-weight: 700; margin-bottom: 6px; font-size: 14px;">
								<?php esc_html_e( 'Nombre de la regla:', 'sale-restriction-pro' ); ?>
							</label>
							<input type="text" name="title" id="rule_title" value="<?php echo esc_attr( $title ); ?>" placeholder="<?php esc_attr_e( 'Ejemplo: Restricción Portugal e Italia', 'sale-restriction-pro' ); ?>" required class="large-text" style="font-size: 15px; padding: 8px 12px; height: auto;" />
						</div>

						<div style="width: 220px; background: #f8fafc; border: 1px solid #dcdcde; border-radius: 6px; padding: 12px 15px;">
							<label style="display: flex; align-items: center; gap: 8px; font-weight: 700; cursor: pointer;">
								<input type="checkbox" name="is_active" value="1" <?php checked( $is_active, true ); ?> style="transform: scale(1.3);" />
								<span style="font-size: 14px;"><?php esc_html_e( 'Regla Activa', 'sale-restriction-pro' ); ?></span>
							</label>
							<span style="display: block; font-size: 11px; color: #646970; margin-top: 4px;">
								<?php esc_html_e( 'Si está inactiva, sus restricciones no se aplicarán en la tienda.', 'sale-restriction-pro' ); ?>
							</span>
						</div>
					</div>
				</div>

				<!-- BLOQUE 2: PAÍSES Y MODO -->
				<div class="srp-card">
					<h2 style="margin-top: 0; font-size: 16px; border-bottom: 1px solid #dcdcde; padding-bottom: 10px;">
						<?php esc_html_e( 'Paso 1: Países y Comportamiento', 'sale-restriction-pro' ); ?>
					</h2>

					<table class="form-table">
						<tr>
							<th scope="row">
								<label for="rule_countries"><?php esc_html_e( 'Países asignados:', 'sale-restriction-pro' ); ?></label>
							</th>
							<td>
								<select name="countries[]" id="rule_countries" class="wc-enhanced-select srp-select2" multiple="multiple" style="width: 100%; max-width: 600px;" data-placeholder="<?php esc_attr_e( 'Selecciona uno o más países...', 'sale-restriction-pro' ); ?>">
									<?php foreach ( $all_countries as $code => $name ) : ?>
										<option value="<?php echo esc_attr( $code ); ?>" <?php echo in_array( $code, $countries, true ) ? 'selected="selected"' : ''; ?>>
											<?php echo esc_html( $name . ' (' . $code . ')' ); ?>
										</option>
									<?php endforeach; ?>
								</select>
								<p class="description"><?php esc_html_e( 'Selecciona los países sobre los que actuará esta regla.', 'sale-restriction-pro' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Modo de la regla:', 'sale-restriction-pro' ); ?></th>
							<td>
								<label style="display: block; margin-bottom: 8px;">
									<input type="radio" name="mode" value="block" <?php checked( $mode, 'block' ); ?> />
									<strong><?php esc_html_e( 'Bloquear en estos países (Permitir en el resto del mundo)', 'sale-restriction-pro' ); ?></strong>
								</label>
								<label style="display: block;">
									<input type="radio" name="mode" value="allow_only" <?php checked( $mode, 'allow_only' ); ?> />
									<strong><?php esc_html_e( 'Permitir solo en estos países (Bloquear en todo el resto del mundo)', 'sale-restriction-pro' ); ?></strong>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Efecto de la restricción:', 'sale-restriction-pro' ); ?></th>
							<td>
								<select name="action" id="srp_rule_action_select" style="min-width: 380px;">
									<option value="hide_complete" <?php selected( $action, 'hide_complete' ); ?>>
										<?php esc_html_e( 'Ocultar producto completo del catálogo y búsquedas', 'sale-restriction-pro' ); ?>
									</option>
									<option value="hide_price_cart" <?php selected( $action, 'hide_price_cart' ); ?>>
										<?php esc_html_e( 'Ocultar precio y botón Añadir al carrito (Visible en tienda)', 'sale-restriction-pro' ); ?>
									</option>
									<option value="block_checkout" <?php selected( $action, 'block_checkout' ); ?>>
										<?php esc_html_e( 'Permitir ver en tienda y bloquear solo en Checkout', 'sale-restriction-pro' ); ?>
									</option>
								</select>
								<div id="srp_action_hint" style="margin-top: 8px; font-size: 12px; color: #50575e; line-height: 1.4;">
									<?php if ( 'hide_complete' === $action ) : ?>
										<?php esc_html_e( 'El producto desaparecerá completamente del catálogo, categorías y búsquedas. Si se accede por enlace directo se redirigirá o mostrará 404.', 'sale-restriction-pro' ); ?>
									<?php elseif ( 'hide_price_cart' === $action ) : ?>
										<?php esc_html_e( 'El producto se mostrará en la tienda y en su página de detalle, pero su precio y botón de compra se sustituirán por el mensaje configurado.', 'sale-restriction-pro' ); ?>
									<?php else : ?>
										<?php esc_html_e( 'El producto se mostrará normalmente en tienda y en su página con un aviso informativo, y se bloqueará la compra al tramitar el pedido en el checkout.', 'sale-restriction-pro' ); ?>
									<?php endif; ?>
								</div>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="custom_notice_text"><?php esc_html_e( 'Mensaje de aviso / no disponibilidad:', 'sale-restriction-pro' ); ?></label>
							</th>
							<td>
								<input type="text" name="custom_notice_text" id="custom_notice_text" value="<?php echo esc_attr( $custom_notice_text ); ?>" placeholder="<?php esc_attr_e( 'Producto no disponible para tu país', 'sale-restriction-pro' ); ?>" class="regular-text" style="width: 100%; max-width: 550px;" />
								<p class="description">
									<?php esc_html_e( 'Mensaje predefinido que verá el cliente en la ficha del producto y en el checkout cuando su país esté restringido. Si se deja vacío, se usará el mensaje general.', 'sale-restriction-pro' ); ?>
								</p>
							</td>
						</tr>
						<tr class="srp-hide-price-options" style="<?php echo ( 'hide_price_cart' === $action ) ? '' : 'display:none;'; ?>">
							<th scope="row">
								<label for="custom_price_text"><?php esc_html_e( 'Texto sustitutivo del precio:', 'sale-restriction-pro' ); ?></label>
							</th>
							<td>
								<input type="text" name="custom_price_text" id="custom_price_text" value="<?php echo esc_attr( $custom_price_text ); ?>" placeholder="<?php esc_attr_e( 'No disponible para tu país', 'sale-restriction-pro' ); ?>" class="regular-text" style="width: 100%; max-width: 350px;" />
								<p class="description"><?php esc_html_e( 'Texto que se mostrará en lugar del importe cuando se oculte el precio.', 'sale-restriction-pro' ); ?></p>
							</td>
						</tr>
						<tr class="srp-hide-price-options" style="<?php echo ( 'hide_price_cart' === $action ) ? '' : 'display:none;'; ?>">
							<th scope="row">
								<label for="custom_button_text"><?php esc_html_e( 'Texto del botón en catálogo:', 'sale-restriction-pro' ); ?></label>
							</th>
							<td>
								<input type="text" name="custom_button_text" id="custom_button_text" value="<?php echo esc_attr( $custom_button_text ); ?>" placeholder="<?php esc_attr_e( 'No disponible', 'sale-restriction-pro' ); ?>" class="regular-text" style="width: 100%; max-width: 350px;" />
								<p class="description"><?php esc_html_e( 'Texto alternativo para el botón de compra en listados de productos.', 'sale-restriction-pro' ); ?></p>
							</td>
						</tr>
						<tr class="srp-contact-options-row">
							<th scope="row">
								<?php esc_html_e( 'Contactar con la tienda:', 'sale-restriction-pro' ); ?>
							</th>
							<td>
								<div style="background: #f8fafc; border: 1px solid #dcdcde; border-radius: 6px; padding: 14px 18px; max-width: 650px;">
									<label style="display: block; font-weight: 600; margin-bottom: 10px; cursor: pointer;">
										<input type="checkbox" name="enable_contact_email" id="srp_chk_contact_email" value="1" <?php checked( $enable_contact_email, '1' ); ?> style="margin-right: 8px;" />
										<?php esc_html_e( 'Contactar por Email (Formulario de consulta)', 'sale-restriction-pro' ); ?>
									</label>
									<label style="display: block; font-weight: 600; margin-bottom: 12px; cursor: pointer;">
										<input type="checkbox" name="enable_contact_whatsapp" id="srp_chk_contact_whatsapp" value="1" <?php checked( $enable_contact_whatsapp, '1' ); ?> style="margin-right: 8px;" />
										<?php esc_html_e( 'Contactar por WhatsApp', 'sale-restriction-pro' ); ?>
									</label>
									<p class="description" style="margin: 0; color: #646970; font-size: 12px;">
										<?php esc_html_e( 'Puedes activar una opción, ambas o ninguna. Si activas Email, aparecerá un botón con un formulario emergente (Nombre, Empresa, Email, Teléfono y Mensaje). Si activas WhatsApp, abrirá un chat directo con tu número de teléfono configurado.', 'sale-restriction-pro' ); ?>
									</p>
								</div>
							</td>
						</tr>
						<!-- DESTINO ESPECÍFICO DE EMAIL (SOLO SI SE ACTIVA EMAIL) -->
						<tr id="srp_row_contact_email" style="<?php echo ( '1' === $enable_contact_email ) ? '' : 'display:none;'; ?>">
							<th scope="row">
								<label for="rule_contact_email"><?php esc_html_e( 'Email específico de contacto:', 'sale-restriction-pro' ); ?></label>
							</th>
							<td>
								<input type="email" name="rule_contact_email" id="rule_contact_email" value="<?php echo esc_attr( $rule_contact_email ); ?>" placeholder="<?php echo esc_attr( get_option( 'srp_contact_email', get_option( 'admin_email' ) ) ); ?>" class="regular-text" style="width: 100%; max-width: 450px;" />
								<p class="description"><?php esc_html_e( 'Opcional. Déjalo vacío para usar el email configurado en la pestaña Visibilidad y Textos.', 'sale-restriction-pro' ); ?></p>
							</td>
						</tr>

						<!-- DESTINO ESPECÍFICO DE WHATSAPP (SOLO SI SE ACTIVA WHATSAPP) -->
						<tr id="srp_row_contact_whatsapp" style="<?php echo ( '1' === $enable_contact_whatsapp ) ? '' : 'display:none;'; ?>">
							<th scope="row">
								<label for="rule_contact_whatsapp"><?php esc_html_e( 'WhatsApp específico de contacto:', 'sale-restriction-pro' ); ?></label>
							</th>
							<td>
								<input type="text" name="rule_contact_whatsapp" id="rule_contact_whatsapp" value="<?php echo esc_attr( $rule_contact_whatsapp ); ?>" placeholder="<?php echo esc_attr( get_option( 'srp_contact_whatsapp', '' ) ); ?>" class="regular-text" style="width: 100%; max-width: 450px;" />
								<p class="description"><?php esc_html_e( 'Opcional (con prefijo internacional, ej: +34600000000). Déjalo vacío para usar el WhatsApp general.', 'sale-restriction-pro' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<!-- BLOQUE 3: A QUÉ APLICA (CATÁLOGO) -->
				<div class="srp-card">
					<h2 style="margin-top: 0; font-size: 16px; border-bottom: 1px solid #dcdcde; padding-bottom: 10px;">
						<?php esc_html_e( 'Paso 2: ¿A qué productos aplica esta regla?', 'sale-restriction-pro' ); ?>
					</h2>
					<p style="color: #646970;">
						<?php esc_html_e( 'Puedes seleccionar categorías completas, marcas, etiquetas o productos individuales. Si dejas todo vacío, aplicará a todo el catálogo de la tienda.', 'sale-restriction-pro' ); ?>
					</p>

					<table class="form-table">
						<tr>
							<th scope="row"><?php esc_html_e( 'Por Categorías:', 'sale-restriction-pro' ); ?></th>
							<td>
								<select name="categories[]" class="wc-enhanced-select srp-select2" multiple="multiple" style="width: 100%; max-width: 600px;" data-placeholder="<?php esc_attr_e( 'Seleccionar categorías...', 'sale-restriction-pro' ); ?>">
									<?php if ( ! is_wp_error( $all_cats ) ) : ?>
										<?php foreach ( $all_cats as $c ) : ?>
											<option value="<?php echo esc_attr( $c->term_id ); ?>" <?php echo in_array( $c->term_id, $categories, true ) ? 'selected="selected"' : ''; ?>>
												<?php echo esc_html( $c->name ); ?>
											</option>
										<?php endforeach; ?>
									<?php endif; ?>
								</select>
							</td>
						</tr>

						<?php if ( ! empty( $all_brands ) ) : ?>
							<tr>
								<th scope="row"><?php esc_html_e( 'Por Marcas:', 'sale-restriction-pro' ); ?></th>
								<td>
									<select name="brands[]" class="wc-enhanced-select srp-select2" multiple="multiple" style="width: 100%; max-width: 600px;" data-placeholder="<?php esc_attr_e( 'Seleccionar marcas...', 'sale-restriction-pro' ); ?>">
										<?php foreach ( $all_brands as $b ) : ?>
											<option value="<?php echo esc_attr( $b->term_id ); ?>" <?php echo in_array( $b->term_id, $brands, true ) ? 'selected="selected"' : ''; ?>>
												<?php echo esc_html( $b->name ); ?>
											</option>
										<?php endforeach; ?>
									</select>
								</td>
							</tr>
						<?php endif; ?>

						<?php if ( ! is_wp_error( $all_tags ) && ! empty( $all_tags ) ) : ?>
							<tr>
								<th scope="row"><?php esc_html_e( 'Por Etiquetas:', 'sale-restriction-pro' ); ?></th>
								<td>
									<select name="tags[]" class="wc-enhanced-select srp-select2" multiple="multiple" style="width: 100%; max-width: 600px;" data-placeholder="<?php esc_attr_e( 'Seleccionar etiquetas de producto...', 'sale-restriction-pro' ); ?>">
										<?php foreach ( $all_tags as $t ) : ?>
											<option value="<?php echo esc_attr( $t->term_id ); ?>" <?php echo in_array( $t->term_id, $tags, true ) ? 'selected="selected"' : ''; ?>>
												<?php echo esc_html( $t->name ); ?>
											</option>
										<?php endforeach; ?>
									</select>
								</td>
							</tr>
						<?php endif; ?>

						<tr>
							<th scope="row">
								<label for="rule_products"><?php esc_html_e( 'Productos Específicos:', 'sale-restriction-pro' ); ?></label>
							</th>
							<td>
								<select name="products[]" id="rule_products" class="srp-product-ajax-search" multiple="multiple" style="width: 100%; max-width: 600px;" data-placeholder="<?php esc_attr_e( 'Buscar por nombre, SKU o ID...', 'sale-restriction-pro' ); ?>">
									<?php foreach ( $products as $pid ) : ?>
										<?php $label = SRP_Helper::format_product_label( $pid ); ?>
										<?php if ( '' !== $label ) : ?>
											<option value="<?php echo esc_attr( $pid ); ?>" selected="selected">
												<?php echo esc_html( $label ); ?>
											</option>
										<?php endif; ?>
									<?php endforeach; ?>
								</select>
								<p class="description"><?php esc_html_e( 'Puedes buscar escribiendo el nombre del producto, su SKU (referencia) o ID en todo el catálogo.', 'sale-restriction-pro' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<!-- BLOQUE 4: EXCEPCIONES DENTRO DE LA REGLA -->
				<div class="srp-card" style="background: #fdfdfe; border-left: 4px solid #1a7f37;">
					<h2 style="margin-top: 0; font-size: 16px; border-bottom: 1px solid #dcdcde; padding-bottom: 10px; color: #1a7f37;">
						<?php esc_html_e( 'Paso 3: Excepciones (Productos a Excluir de esta Regla)', 'sale-restriction-pro' ); ?>
					</h2>
					<p style="color: #646970;">
						<?php esc_html_e( 'Si quieres bloquear una categoría entera pero permitir 1 o 2 productos específicos de esa categoría en estos países, selecciónalos aquí.', 'sale-restriction-pro' ); ?>
					</p>

					<table class="form-table">
						<tr>
							<th scope="row">
								<label for="rule_exclude_products"><?php esc_html_e( 'Excluir estos productos:', 'sale-restriction-pro' ); ?></label>
							</th>
							<td>
								<select name="exclude_products[]" id="rule_exclude_products" class="srp-product-ajax-search" multiple="multiple" style="width: 100%; max-width: 600px;" data-placeholder="<?php esc_attr_e( 'Buscar exentos por nombre, SKU o ID...', 'sale-restriction-pro' ); ?>">
									<?php foreach ( $exclude_products as $epid ) : ?>
										<?php $label = SRP_Helper::format_product_label( $epid ); ?>
										<?php if ( '' !== $label ) : ?>
											<option value="<?php echo esc_attr( $epid ); ?>" selected="selected">
												<?php echo esc_html( $label ); ?>
											</option>
										<?php endif; ?>
									<?php endforeach; ?>
								</select>
								<p class="description"><?php esc_html_e( 'Estos productos nunca serán bloqueados por esta regla. Puedes buscarlos por nombre, SKU o ID.', 'sale-restriction-pro' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<!-- BLOQUE 5: LÍMITES FÍSICOS OPCIONALES -->
				<div class="srp-card">
					<h2 style="margin-top: 0; font-size: 16px; border-bottom: 1px solid #dcdcde; padding-bottom: 10px;">
						<?php esc_html_e( 'Paso 4: Límites Físicos para estos Países (Opcional)', 'sale-restriction-pro' ); ?>
					</h2>
					<p style="color: #646970;">
						<?php esc_html_e( 'Si estos países tienen límites de peso o volumen para envíos, puedes definirlos aquí:', 'sale-restriction-pro' ); ?>
					</p>

					<table class="form-table">
						<tr>
							<th scope="row"><?php printf( esc_html__( 'Peso Máximo Acumulado (%s):', 'sale-restriction-pro' ), esc_html( SRP_Helper::get_weight_unit() ) ); ?></th>
							<td>
								<input type="number" step="0.01" min="0" name="max_weight" value="<?php echo esc_attr( $max_weight ); ?>" placeholder="<?php esc_attr_e( 'Sin límite de peso', 'sale-restriction-pro' ); ?>" style="width: 140px;" />
							</td>
						</tr>
						<tr>
							<th scope="row"><?php printf( esc_html__( 'Volumen Máximo Acumulado (%s):', 'sale-restriction-pro' ), esc_html( SRP_Helper::get_dimension_unit() . '³' ) ); ?></th>
							<td>
								<input type="number" step="0.01" min="0" name="max_volume" value="<?php echo esc_attr( $max_volume ); ?>" placeholder="<?php esc_attr_e( 'Sin límite de volumen', 'sale-restriction-pro' ); ?>" style="width: 140px;" />
							</td>
						</tr>
					</table>
				</div>

				<p class="submit" style="display: flex; gap: 15px; align-items: center;">
					<button type="submit" class="button button-primary button-large" style="font-size: 15px; padding: 6px 20px; height: auto;">
						<?php echo $is_edit ? esc_html__( 'Guardar Cambios de la Regla', 'sale-restriction-pro' ) : esc_html__( 'Guardar y Activar Regla', 'sale-restriction-pro' ); ?>
					</button>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=sale-restriction-pro' ) ); ?>" class="button button-secondary">
						<?php esc_html_e( 'Cancelar', 'sale-restriction-pro' ); ?>
					</a>
				</p>
			</form>
		</div>

		<script>
		jQuery(function($){
			function updateActionVisibility() {
				var val = $('#srp_rule_action_select').val();
				if(val === 'hide_price_cart'){
					$('.srp-hide-price-options').fadeIn(200);
					$('#srp_action_hint').text('<?php echo esc_js( __( 'El producto se mostrará en la tienda y en su página de detalle, pero su precio y botón de compra se sustituirán por el mensaje configurado.', 'sale-restriction-pro' ) ); ?>');
				} else if(val === 'block_checkout'){
					$('.srp-hide-price-options').fadeOut(200);
					$('#srp_action_hint').text('<?php echo esc_js( __( 'El producto se mostrará normalmente en tienda y en su página con un aviso informativo, y se bloqueará la compra al tramitar el pedido en el checkout.', 'sale-restriction-pro' ) ); ?>');
				} else {
					$('.srp-hide-price-options').fadeOut(200);
					$('#srp_action_hint').text('<?php echo esc_js( __( 'El producto desaparecerá completamente del catálogo, categorías y búsquedas. Si se accede por enlace directo se redirigirá o mostrará 404.', 'sale-restriction-pro' ) ); ?>');
				}
			}

			function updateContactOverrides() {
				if ($('#srp_chk_contact_email').is(':checked')) {
					$('#srp_row_contact_email').fadeIn(200);
				} else {
					$('#srp_row_contact_email').fadeOut(200);
				}

				if ($('#srp_chk_contact_whatsapp').is(':checked')) {
					$('#srp_row_contact_whatsapp').fadeIn(200);
				} else {
					$('#srp_row_contact_whatsapp').fadeOut(200);
				}
			}

			$('#srp_rule_action_select').on('change', updateActionVisibility);
			$('#srp_chk_contact_email, #srp_chk_contact_whatsapp').on('change', updateContactOverrides);
		});
		</script>
		<?php
	}
}
