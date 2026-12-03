<?php
/**
 * Test unitario para validar el motor de reglas y lógica del embudo de Sale Restriction Pro.
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/../' );
}

$GLOBALS['mock_post_meta']  = array();
$GLOBALS['mock_term_meta']  = array();
$GLOBALS['mock_post_terms'] = array();
$GLOBALS['mock_options']    = array();
$GLOBALS['mock_notices']    = array();
$GLOBALS['mock_posts']      = array();

function get_post_meta( $post_id, $key, $single = false ) {
	return isset( $GLOBALS['mock_post_meta'][ $post_id ][ $key ] ) ? $GLOBALS['mock_post_meta'][ $post_id ][ $key ] : '';
}

function update_post_meta( $post_id, $key, $value ) {
	$GLOBALS['mock_post_meta'][ $post_id ][ $key ] = $value;
}

function delete_post_meta( $post_id, $key ) {
	unset( $GLOBALS['mock_post_meta'][ $post_id ][ $key ] );
}

function get_term_meta( $term_id, $key, $single = false ) {
	return isset( $GLOBALS['mock_term_meta'][ $term_id ][ $key ] ) ? $GLOBALS['mock_term_meta'][ $term_id ][ $key ] : '';
}

function wp_get_post_terms( $post_id, $taxonomy, $args = array() ) {
	$terms = isset( $GLOBALS['mock_post_terms'][ $post_id ][ $taxonomy ] ) ? $GLOBALS['mock_post_terms'][ $post_id ][ $taxonomy ] : array();
	if ( isset( $args['fields'] ) && 'ids' === $args['fields'] ) {
		$ids = array();
		foreach ( $terms as $t ) {
			$ids[] = is_object( $t ) ? $t->term_id : (int) $t;
		}
		return $ids;
	}
	return $terms;
}

function taxonomy_exists( $tax ) {
	return true;
}

function is_wp_error( $thing ) {
	return false;
}

function apply_filters( $tag, $value ) {
	return $value;
}

function get_option( $name, $default = false ) {
	return isset( $GLOBALS['mock_options'][ $name ] ) ? $GLOBALS['mock_options'][ $name ] : $default;
}

function __( $text, $domain = 'default' ) {
	return $text;
}

function esc_html( $text ) {
	return $text;
}

function esc_attr( $text ) {
	return $text;
}

function absint( $maybeint ) {
	return abs( (int) $maybeint );
}

function wc_format_localized_decimal( $num ) {
	return (string) $num;
}

function wc_add_notice( $msg, $type = 'error' ) {
	$GLOBALS['mock_notices'][] = array( 'type' => $type, 'message' => $msg );
}

function wc_has_notice( $msg, $type = 'error' ) {
	foreach ( $GLOBALS['mock_notices'] as $n ) {
		if ( $n['message'] === $msg ) return true;
	}
	return false;
}

function register_post_type( $post_type, $args ) {}

function wp_parse_args( $args, $defaults = array() ) {
	if ( is_object( $args ) ) {
		$parsed_args = get_object_vars( $args );
	} elseif ( is_array( $args ) ) {
		$parsed_args = &$args;
	} else {
		parse_str( (string) $args, $parsed_args );
	}

	if ( is_array( $defaults ) && $defaults ) {
		return array_merge( $defaults, $parsed_args );
	}
	return $parsed_args;
}

class MockProduct {
	private $id;
	private $is_var;
	private $parent_id;

	public function __construct( $id, $is_var = false, $parent_id = 0 ) {
		$this->id = $id;
		$this->is_var = $is_var;
		$this->parent_id = $parent_id;
	}

	public function get_id() { return $this->id; }
	public function is_type( $type ) { return $type === 'variation' && $this->is_var; }
	public function get_parent_id() { return $this->parent_id; }
	public function get_name() { return 'Producto Demo ' . $this->id; }
	public function get_sku() { return 'SKU-' . $this->id; }
}

$GLOBALS['mock_products'] = array();
function wc_get_product( $id ) {
	return isset( $GLOBALS['mock_products'][ $id ] ) ? $GLOBALS['mock_products'][ $id ] : new MockProduct( $id );
}

class MockTerm {
	public $term_id;
	public $name;
	public function __construct( $id, $name ) {
		$this->term_id = $id;
		$this->name = $name;
	}
}

function get_posts( $args = array() ) {
	if ( isset( $args['post_type'] ) && 'srp_rule' === $args['post_type'] ) {
		$results = array();
		foreach ( $GLOBALS['mock_posts'] as $p ) {
			if ( 'srp_rule' === $p->post_type ) {
				if ( ! empty( $args['post_status'] ) ) {
					$st = (array) $args['post_status'];
					if ( in_array( $p->post_status, $st, true ) ) {
						$results[] = $p;
					}
				} else {
					$results[] = $p;
				}
			}
		}
		return $results;
	}

	if ( isset( $args['post_type'] ) && 'product' === $args['post_type'] ) {
		if ( isset( $args['tax_query'] ) ) {
			$term_ids = $args['tax_query'][0]['terms'];
			$pids = array();
			foreach ( $GLOBALS['mock_post_terms'] as $pid => $taxes ) {
				if ( isset( $taxes['product_cat'] ) ) {
					foreach ( $taxes['product_cat'] as $t ) {
						if ( in_array( $t->term_id, $term_ids, true ) ) {
							$pids[] = $pid;
						}
					}
				}
			}
			return $pids;
		}
	}
	return array();
}

function get_post( $id ) {
	return isset( $GLOBALS['mock_posts'][ $id ] ) ? $GLOBALS['mock_posts'][ $id ] : null;
}

function get_the_title( $id ) {
	$p = get_post( $id );
	return $p ? $p->post_title : 'Item #' . $id;
}

class MockWPPost {
	public $ID;
	public $post_title;
	public $post_type;
	public $post_status;
	public $post_date;

	public function __construct( $id, $title, $type = 'srp_rule', $status = 'publish' ) {
		$this->ID          = $id;
		$this->post_title  = $title;
		$this->post_type   = $type;
		$this->post_status = $status;
		$this->post_date   = '2026-11-18 20:00:00';
	}
}

// Cargar clases
require_once __DIR__ . '/../includes/class-srp-helper.php';
require_once __DIR__ . '/../includes/class-srp-rule.php';
require_once __DIR__ . '/../includes/class-srp-catalog-visibility.php';
require_once __DIR__ . '/../includes/class-srp-evaluator.php';

$evaluator = new SRP_Evaluator();
$tests_passed = 0;
$tests_total = 0;

function assert_test( $name, $condition ) {
	global $tests_passed, $tests_total;
	$tests_total++;
	if ( $condition ) {
		echo "[PASS] " . $name . "\n";
		$tests_passed++;
	} else {
		echo "[FAIL] " . $name . "\n";
	}
}

echo "=== TEST SUITE: Sale Restriction Pro - Motor de Reglas ===\n\n";

// 1. Tests unitarios de evaluate_rule
assert_test( 'Regla modo none siempre devuelve false', $evaluator->evaluate_rule( 'none', array( 'ES' ), 'ES' ) === false );
assert_test( 'Regla block restringe país en lista', $evaluator->evaluate_rule( 'block', array( 'ES', 'FR' ), 'ES' ) === true );
assert_test( 'Regla block permite país fuera de lista', $evaluator->evaluate_rule( 'block', array( 'ES', 'FR' ), 'IT' ) === false );
assert_test( 'Regla allow_only permite país en lista', $evaluator->evaluate_rule( 'allow_only', array( 'ES', 'FR' ), 'ES' ) === false );
assert_test( 'Regla allow_only restringe país fuera de lista', $evaluator->evaluate_rule( 'allow_only', array( 'ES', 'FR' ), 'DE' ) === true );

// 2. Nivel 0: Bloqueo Global
$GLOBALS['mock_options']['srp_global_blocked_countries'] = array( 'RU', 'KP' );
assert_test( 'Nivel 0: Bloqueo global de país (RU)', $evaluator->is_product_restricted( 50, 'RU' ) === true );
assert_test( 'Nivel 0: País no bloqueado globalmente pasa (PT)', $evaluator->is_product_restricted( 50, 'PT' ) === false );

// 3. Nivel 1: Excepción directa en Producto
$GLOBALS['mock_products'][101] = new MockProduct( 101 );
$GLOBALS['mock_post_meta'][101] = array(
	'_srp_override_rules'       => 'yes',
	'_srp_restriction_mode'     => 'block',
	'_srp_restricted_countries' => array( 'ES' ),
);
assert_test( 'Nivel 1: Producto con excepción directa bloquea ES', $evaluator->is_product_restricted( 101, 'ES' ) === true );
assert_test( 'Nivel 1: Producto con excepción directa permite FR', $evaluator->is_product_restricted( 101, 'FR' ) === false );

// 4. Nivel 2: Regla Centralizada (srp_rule)
// Crear Regla: "Restricción Portugal e Italia para Categoría 10 (Líquidos)"
$rule_post = new MockWPPost( 1, 'Restricción en Portugal e Italia', 'srp_rule', 'publish' );
$GLOBALS['mock_posts'][1] = $rule_post;
$GLOBALS['mock_post_meta'][1] = array(
	'_srp_mode'             => 'block',
	'_srp_action'           => 'hide_complete',
	'_srp_countries'        => array( 'PT', 'IT' ),
	'_srp_categories'       => array( 10 ),
	'_srp_exclude_products' => array( 205 ), // 205 está exento
);

// Producto 201 pertenece a Categoría 10
$GLOBALS['mock_products'][201] = new MockProduct( 201 );
$GLOBALS['mock_post_terms'][201]['product_cat'] = array( new MockTerm( 10, 'Líquidos' ) );

assert_test( 'Motor de Reglas: Bloquea Producto 201 en Portugal (PT) por coincidencia de categoría', $evaluator->is_product_restricted( 201, 'PT' ) === true );
assert_test( 'Motor de Reglas: Bloquea Producto 201 en Italia (IT)', $evaluator->is_product_restricted( 201, 'IT' ) === true );
assert_test( 'Motor de Reglas: Permite Producto 201 en España (ES) porque la regla no aplica a ES', $evaluator->is_product_restricted( 201, 'ES' ) === false );

// Producto 205 pertenece a Categoría 10 pero está en la lista de Excepciones de la regla
$GLOBALS['mock_products'][205] = new MockProduct( 205 );
$GLOBALS['mock_post_terms'][205]['product_cat'] = array( new MockTerm( 10, 'Líquidos' ) );

assert_test( 'Motor de Reglas: Producto 205 exento se PERMITE en Portugal (PT) a pesar de estar en la categoría bloqueada', $evaluator->is_product_restricted( 205, 'PT' ) === false );

// Producto 202 pertenece a Categoría 20 (sin reglas)
$GLOBALS['mock_products'][202] = new MockProduct( 202 );
$GLOBALS['mock_post_terms'][202]['product_cat'] = array( new MockTerm( 20, 'Textil' ) );

assert_test( 'Motor de Reglas: Producto de categoría no afectada (202) se PERMITE en Portugal (PT)', $evaluator->is_product_restricted( 202, 'PT' ) === false );

// 5. Test de Detección Inteligente de Conflictos
// Creamos Regla 2: Solo permite en PT para Producto 201 (Contradice Regla 1 que lo bloquea en PT)
$rule_post_2 = new MockWPPost( 2, 'Campaña Exclusiva Portugal', 'srp_rule', 'publish' );
$GLOBALS['mock_posts'][2] = $rule_post_2;
$GLOBALS['mock_post_meta'][2] = array(
	'_srp_mode'        => 'allow_only',
	'_srp_action'      => 'hide_complete',
	'_srp_countries'   => array( 'PT' ),
	'_srp_products'    => array( 201 ),
);

$rule2_data = SRP_Rule::format_rule_data( 2 );
$conflicts = SRP_Rule::detect_conflicts( 2, $rule2_data );

assert_test( 'Detector de Conflictos: Detecta contradicción entre Regla 1 y Regla 2 para Portugal y Producto 201', count( $conflicts ) > 0 );

// Desactivar regla 2 para no interferir con siguientes pruebas
$GLOBALS['mock_posts'][2]->post_status = 'draft';

// 6. Validación de Límites Físicos
$GLOBALS['mock_options']['srp_enable_physical_limits'] = 'yes';
$GLOBALS['mock_options']['srp_country_physical_limits'] = array(
	array( 'country' => 'ES', 'max_weight' => 20.0, 'max_volume' => 50000.0 ),
);
$res_ok = $evaluator->validate_physical_limits( 'ES', 15.0, 40000.0 );
assert_test( 'Límites Físicos: Pedido de 15kg cumple límite de 20kg', $res_ok === false );

$res_err = $evaluator->validate_physical_limits( 'ES', 25.0, 40000.0 );
assert_test( 'Límites Físicos: Pedido de 25kg supera límite de 20kg', $res_err === true );

// 7. Test de Acciones de Restricción y Mensajes Predefinidos
$rule_post_3 = new MockWPPost( 3, 'Regla Aviso Checkout Francia', 'srp_rule', 'publish' );
$GLOBALS['mock_posts'][3] = $rule_post_3;
$GLOBALS['mock_post_meta'][3] = array(
	'_srp_mode'               => 'block',
	'_srp_action'             => 'block_checkout',
	'_srp_countries'          => array( 'FR' ),
	'_srp_products'           => array( 201 ),
	'_srp_custom_notice_text' => 'Producto no disponible para tu país',
);

$details_fr = $evaluator->get_restriction_details( 201, 'FR' );
assert_test( 'Acción block_checkout: Retorna action block_checkout', $details_fr['action'] === 'block_checkout' );
assert_test( 'Acción block_checkout: Retorna custom_notice_text personalizado', $details_fr['custom_notice_text'] === 'Producto no disponible para tu país' );

$rule_post_4 = new MockWPPost( 4, 'Regla Ocultar Precio Alemania', 'srp_rule', 'publish' );
$GLOBALS['mock_posts'][4] = $rule_post_4;
$GLOBALS['mock_post_meta'][4] = array(
	'_srp_mode'              => 'block',
	'_srp_action'            => 'hide_price_cart',
	'_srp_countries'         => array( 'DE' ),
	'_srp_products'          => array( 201 ),
	'_srp_custom_price_text' => 'Consultar precio',
);

$details_de = $evaluator->get_restriction_details( 201, 'DE' );
assert_test( 'Acción hide_price_cart: Retorna action hide_price_cart', $details_de['action'] === 'hide_price_cart' );
assert_test( 'Acción hide_price_cart: Retorna custom_price_text personalizado', $details_de['custom_price_text'] === 'Consultar precio' );

// 8. Test de Opciones de Contacto (Email y WhatsApp)
require_once __DIR__ . '/../includes/class-srp-contact.php';

$rule_post_5 = new MockWPPost( 5, 'Regla Contacto Reino Unido', 'srp_rule', 'publish' );
$GLOBALS['mock_posts'][5] = $rule_post_5;
$GLOBALS['mock_post_meta'][5] = array(
	'_srp_mode'                   => 'block',
	'_srp_action'                 => 'hide_price_cart',
	'_srp_countries'              => array( 'GB' ),
	'_srp_products'               => array( 201 ),
	'_srp_enable_contact_email'    => '1',
	'_srp_enable_contact_whatsapp' => '1',
	'_srp_rule_contact_email'     => 'ventas@ejemplo.com',
	'_srp_rule_contact_whatsapp'  => '34612345678',
);

$details_gb = $evaluator->get_restriction_details( 201, 'GB' );
assert_test( 'Opciones de Contacto: enable_contact_email activado', $details_gb['enable_contact_email'] === true );
assert_test( 'Opciones de Contacto: enable_contact_whatsapp activado', $details_gb['enable_contact_whatsapp'] === true );
assert_test( 'Opciones de Contacto: contact_email asignado correctamente', $details_gb['contact_email'] === 'ventas@ejemplo.com' );
assert_test( 'Opciones de Contacto: contact_whatsapp asignado correctamente', $details_gb['contact_whatsapp'] === '34612345678' );

$mock_prod = new MockProduct( 201 );
$wa_url = SRP_Contact::get_whatsapp_url( $mock_prod, 'GB', '34612345678' );
assert_test( 'WhatsApp URL: Enlace generado con teléfono correcto', strpos( $wa_url, 'phone=34612345678' ) !== false );
assert_test( 'WhatsApp URL: Enlace contiene prefijo de api.whatsapp.com', strpos( $wa_url, 'https://api.whatsapp.com/send' ) === 0 );

echo "\n============================================\n";
echo "RESULTADO: {$tests_passed} / {$tests_total} pruebas superadas con éxito.\n";

if ( $tests_passed === $tests_total ) {
	exit( 0 );
} else {
	exit( 1 );
}
