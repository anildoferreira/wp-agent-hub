<?php
/**
 * Suite leve de testes unitarios em PHP CLI com stubs minimos do WordPress.
 * FinOps R$ 0,00 — zero banco de dados, zero Docker, zero dependencias externas.
 */

define( 'ABSPATH', __DIR__ . '/../' );

// --- Stubs leves de runtime WordPress ---
$GLOBALS['__wp_options']        = [];
$GLOBALS['__wp_transients']     = [];
$GLOBALS['__wp_filters']        = [];
$GLOBALS['__wp_actions']        = [];
$GLOBALS['__wp_rest_routes']    = [];
$GLOBALS['__wp_post_types']     = [];
$GLOBALS['__wp_posts']          = [];
$GLOBALS['__wp_post_meta']      = [];
$GLOBALS['__wp_next_post_id']   = 100;
$GLOBALS['__wp_caps']           = [ 'edit_posts' => true, 'manage_options' => true ];
$GLOBALS['__wp_force_insert_err'] = false;
$GLOBALS['__wp_http_mock']      = null;
$GLOBALS['__wp_last_http_req']  = null;
$GLOBALS['__wp_optin_hook']     = null;

class WP_Error {
    private $code;
    private $message;
    private $data;
    public function __construct( $code = '', $message = '', $data = '' ) {
        $this->code    = $code;
        $this->message = $message;
        $this->data    = $data;
    }
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
    public function get_error_data() { return $this->data; }
}

class WP_REST_Request {
    private $params;
    private $json_params;
    public function __construct( $params = [], $json_params = null ) {
        $this->params      = $params;
        $this->json_params = $json_params;
    }
    public function get_param( $key ) {
        return array_key_exists( $key, $this->params ) ? $this->params[ $key ] : null;
    }
    public function get_json_params() {
        return $this->json_params;
    }
}

class WP_REST_Response {
    public $data;
    public $status;
    public function __construct( $data = null, $status = 200 ) {
        $this->data   = $data;
        $this->status = $status;
    }
}

function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function get_option( $name, $default = false ) { return array_key_exists( $name, $GLOBALS['__wp_options'] ) ? $GLOBALS['__wp_options'][ $name ] : $default; }
function update_option( $name, $value ) { $GLOBALS['__wp_options'][ $name ] = $value; return true; }
function get_transient( $name ) { return array_key_exists( $name, $GLOBALS['__wp_transients'] ) ? $GLOBALS['__wp_transients'][ $name ] : false; }
function set_transient( $name, $value, $expiration = 0 ) { $GLOBALS['__wp_transients'][ $name ] = $value; return true; }
function add_filter( $tag, $cb ) { $GLOBALS['__wp_filters'][ $tag ][] = $cb; }
function remove_filter( $tag, $cb ) { return true; }
function apply_filters( $tag, $value ) {
    foreach ( $GLOBALS['__wp_filters'][ $tag ] ?? [] as $cb ) {
        $value = $cb( $value );
    }
    return $value;
}
function add_action( $tag, $cb ) { $GLOBALS['__wp_actions'][ $tag ][] = $cb; }
function do_action( $tag, ...$args ) {
    foreach ( $GLOBALS['__wp_actions'][ $tag ] ?? [] as $cb ) {
        $cb( ...$args );
    }
}
function register_rest_route( $ns, $route, $args ) { $GLOBALS['__wp_rest_routes'][ $ns . $route ] = $args; }
function register_post_type( $type, $args ) { $GLOBALS['__wp_post_types'][ $type ] = $args; }
function current_user_can( $cap ) { return ! empty( $GLOBALS['__wp_caps'][ $cap ] ); }
function rest_ensure_response( $data ) { return new WP_REST_Response( $data, 200 ); }
function rest_url( $path = '' ) { return 'https://example.test/wp-json/' . ltrim( $path, '/' ); }
function get_bloginfo( $show = '' ) { return $show === 'version' ? '6.7.1' : 'WP Agent Hub Test'; }
function wp_unslash( $val ) { return is_string( $val ) ? stripslashes( $val ) : $val; }
function wp_parse_url( $url ) { return parse_url( $url ); }
function sanitize_text_field( $str ) { return trim( strip_tags( (string) $str ) ); }
function sanitize_key( $key ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) ); }
function sanitize_email( $email ) { return filter_var( trim( (string) $email ), FILTER_SANITIZE_EMAIL ); }
function is_email( $email ) { return (bool) filter_var( (string) $email, FILTER_VALIDATE_EMAIL ); }
function wp_kses_post( $data ) { return strip_tags( (string) $data, '<p><br><strong><em><ul><ol><li><code><a>' ); }
function wp_json_encode( $data, $opts = 0 ) { return json_encode( $data, $opts ); }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function selected( $selected, $current = true, $display = true ) {
    $res = ( (string) $selected === (string) $current ) ? ' selected="selected"' : '';
    if ( $display ) echo $res;
    return $res;
}
function wp_nonce_field( $action ) { echo '<input type="hidden" name="_wpnonce" value="test_nonce">'; }
function check_admin_referer( $action ) { return true; }
function add_menu_page() {}
function status_header( $code ) {}
function wp_die( $msg ) { throw new RuntimeException( 'wp_die: ' . $msg ); }
function wp_insert_post( $postarr, $wp_error = false ) {
    if ( ! empty( $GLOBALS['__wp_force_insert_err'] ) ) {
        return $wp_error ? new WP_Error( 'db_error', 'Simulated insert failure' ) : 0;
    }
    $id = ++$GLOBALS['__wp_next_post_id'];
    $post = (object) [
        'ID'            => $id,
        'post_type'     => $postarr['post_type'] ?? 'post',
        'post_status'   => $postarr['post_status'] ?? 'publish',
        'post_title'    => $postarr['post_title'] ?? '',
        'post_content'  => $postarr['post_content'] ?? '',
        'post_date_gmt' => gmdate( 'Y-m-d H:i:s' ),
    ];
    $GLOBALS['__wp_posts'][ $id ] = $post;
    return $id;
}
function get_the_title( $post_id ) { return $GLOBALS['__wp_posts'][ $post_id ]->post_title ?? ''; }
function update_post_meta( $post_id, $key, $value ) { $GLOBALS['__wp_post_meta'][ $post_id ][ $key ] = $value; return true; }
function get_post_meta( $post_id, $key, $single = false ) { return $GLOBALS['__wp_post_meta'][ $post_id ][ $key ] ?? ''; }
function get_posts( $args = [] ) {
    $out = [];
    foreach ( $GLOBALS['__wp_posts'] as $p ) {
        if ( ! empty( $args['post_type'] ) && $p->post_type !== $args['post_type'] ) continue;
        if ( ! empty( $args['post_status'] ) && $p->post_status !== $args['post_status'] ) continue;
        if ( ! empty( $args['s'] ) && stripos( $p->post_title . ' ' . $p->post_content, $args['s'] ) === false ) continue;
        if ( ! empty( $args['meta_query'] ) ) {
            $mq = $args['meta_query'][0];
            if ( get_post_meta( $p->ID, $mq['key'], true ) !== $mq['value'] ) continue;
        }
        $out[] = $p;
    }
    return array_slice( $out, 0, intval( $args['posts_per_page'] ?? 10 ) );
}
function wp_remote_request( $url, $args = [] ) {
    $GLOBALS['__wp_last_http_req'] = [ 'url' => $url, 'args' => $args ];
    if ( is_callable( $GLOBALS['__wp_http_mock'] ) ) {
        return ( $GLOBALS['__wp_http_mock'] )( $url, $args );
    }
    return [ 'response' => [ 'code' => 200 ], 'body' => '{"ok":true}' ];
}
function wp_remote_retrieve_response_code( $res ) { return $res['response']['code'] ?? 0; }
function wp_remote_retrieve_body( $res ) { return $res['body'] ?? ''; }

// --- Carregar MU-plugin e plugins reais ---
require_once __DIR__ . '/../mu-plugins/agent-skill-collections.php';
require_once __DIR__ . '/../plugins/agent-hub-core/agent-hub-core.php';
require_once __DIR__ . '/../plugins/agent-asaas-financeiro/agent-asaas-financeiro.php';
require_once __DIR__ . '/../plugins/agent-memoria-tarefas/agent-memoria-tarefas.php';

do_action( 'init' );
do_action( 'rest_api_init' );

// --- Mini runner de assercoes ---
$passed = 0;
$failed = 0;

function assert_true( $cond, $label ) {
    global $passed, $failed;
    if ( $cond ) {
        $passed++;
        echo "[OK]   $label\n";
    } else {
        $failed++;
        echo "[FAIL] $label\n";
    }
}

// 1. CPTs registrados
assert_true( isset( $GLOBALS['__wp_post_types']['agent_memory'] ) && isset( $GLOBALS['__wp_post_types']['agent_task'] ), 'CPTs agent_memory e agent_task registrados' );

// 2. /health oculta versoes para visitantes e exibe para manage_options
$health_cb = $GLOBALS['__wp_rest_routes']['agentes/v1/health']['callback'];
$GLOBALS['__wp_caps'] = [];
$h_pub = $health_cb()->data;
assert_true( $h_pub['status'] === 'ok' && ! isset( $h_pub['wp_version'] ) && ! isset( $h_pub['php_version'] ), '/health publico omite wp_version e php_version' );
$GLOBALS['__wp_caps'] = [ 'manage_options' => true, 'edit_posts' => true ];
$h_adm = $health_cb()->data;
assert_true( isset( $h_adm['wp_version'] ) && isset( $h_adm['php_version'] ), '/health autenticado (manage_options) inclui versoes' );

// 3. CORS origin normalization e filtro de escopo REST no OPTIONS
assert_true( agent_hub_normalize_origin( 'HTTPS://AIStudio.Google.com/' ) === 'https://aistudio.google.com', 'Normalizacao de origem CORS remove trailing slash e normaliza caixa' );
assert_true( agent_hub_normalize_origin( 'javascript:alert(1)' ) === '', 'Normalizacao de origem CORS rejeita esquemas nao http/https' );
$_SERVER['REQUEST_URI'] = '/wp-json/agentes/v1/manifest';
assert_true( agent_hub_is_hub_rest_request() === true, 'OPTIONS intercepta rotas /wp-json/agentes/v1/*' );
$_SERVER['REQUEST_URI'] = '/wp-json/wp/v2/posts';
$_GET = [];
assert_true( agent_hub_is_hub_rest_request() === false, 'OPTIONS nao intercepta rotas fora de /wp-json/agentes/v1' );

// 4. /skills/toggle trata string "false" corretamente (regressao bug B1)
$toggle_cb = $GLOBALS['__wp_rest_routes']['agentes/v1/skills/toggle']['callback'];
$res_off = $toggle_cb( new WP_REST_Request([ 'slug' => 'financeiro-asaas', 'enabled' => 'false' ]) );
assert_true( ! is_wp_error( $res_off ) && $res_off->data['enabled'] === false && ! agent_hub_is_skill_enabled( 'financeiro-asaas' ), '/skills/toggle desativa skill com string "false"' );
$res_bad = $toggle_cb( new WP_REST_Request([ 'slug' => 'financeiro-asaas', 'enabled' => 'talvez' ]) );
assert_true( is_wp_error( $res_bad ) && $res_bad->get_error_code() === 'invalid_enabled', '/skills/toggle rejeita booleano invalido com 400' );
$res_on = $toggle_cb( new WP_REST_Request([ 'slug' => 'financeiro-asaas', 'enabled' => 'true' ]) );
assert_true( ! is_wp_error( $res_on ) && $res_on->data['enabled'] === true && agent_hub_is_skill_enabled( 'financeiro-asaas' ), '/skills/toggle reativa skill com string "true"' );

// 5. Restricao de capability manage_options nas tools Asaas
$manifest_cb = $GLOBALS['__wp_rest_routes']['agentes/v1/manifest']['callback'];
$execute_cb  = $GLOBALS['__wp_rest_routes']['agentes/v1/execute']['callback'];
$mcp_cb      = $GLOBALS['__wp_rest_routes']['agentes/v1/mcp']['callback'];

$GLOBALS['__wp_caps'] = [ 'edit_posts' => true, 'manage_options' => false ];
$man_editor = $manifest_cb()->data;
$editor_tool_names = array_column( $man_editor['tools'], 'name' );
assert_true( ! in_array( 'asaas_criar_cobranca_pix', $editor_tool_names, true ) && in_array( 'memoria_salvar', $editor_tool_names, true ), '/manifest oculta tools Asaas para edit_posts sem manage_options' );

$exec_forbidden = $execute_cb( new WP_REST_Request([ 'tool' => 'asaas_criar_cobranca_pix', 'arguments' => [] ]) );
assert_true( is_wp_error( $exec_forbidden ) && $exec_forbidden->get_error_code() === 'forbidden_tool', '/execute bloqueia tool Asaas (403) para usuario sem manage_options' );

$mcp_forbidden = $mcp_cb( new WP_REST_Request( [], [ 'jsonrpc' => '2.0', 'id' => 9, 'method' => 'tools/call', 'params' => [ 'name' => 'asaas_criar_cobranca_pix', 'arguments' => [] ] ] ) );
assert_true( ( $mcp_forbidden->data['error']['code'] ?? 0 ) === -32001, '/mcp tools/call retorna -32001 para tool financeira sem manage_options' );

// 6. Admin ve todas as 7 tools
$GLOBALS['__wp_caps'] = [ 'edit_posts' => true, 'manage_options' => true ];
$man_admin = $manifest_cb()->data;
assert_true( $man_admin['tools_count'] === 7, '/manifest lista todas as 7 tools para manage_options' );

// 7. /mcp robustez (payload invalido, initialize, notifications/initialized, metodo invalido)
$mcp_bad = $mcp_cb( new WP_REST_Request( [], null ) );
assert_true( $mcp_bad->status === 400 && ( $mcp_bad->data['error']['code'] ?? 0 ) === -32600, '/mcp rejeita payload JSON invalido com -32600' );
$mcp_init = $mcp_cb( new WP_REST_Request( [], [ 'jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize' ] ) );
assert_true( ( $mcp_init->data['result']['serverInfo']['name'] ?? '' ) === 'wp-agent-hub', '/mcp initialize retorna serverInfo valido' );
$mcp_notif = $mcp_cb( new WP_REST_Request( [], [ 'jsonrpc' => '2.0', 'method' => 'notifications/initialized' ] ) );
assert_true( $mcp_notif->status === 204, '/mcp notifications/initialized retorna HTTP 204' );

// 8. /optin (honeypot, email, consentimento, sucesso, falha de persistencia e rate limit)
$optin_cb = $GLOBALS['__wp_rest_routes']['agentes/v1/optin']['callback'];
$_SERVER['REMOTE_ADDR'] = '192.0.2.10';
$o_spam = $optin_cb( new WP_REST_Request([ 'website' => 'http://bot.test', 'email' => 'a@example.com', 'consent' => true ]) );
assert_true( is_wp_error( $o_spam ) && $o_spam->get_error_code() === 'spam_detected', '/optin bloqueia honeypot preenchido' );
$o_no_lgpd = $optin_cb( new WP_REST_Request([ 'email' => 'a@example.com', 'consent' => false ]) );
assert_true( is_wp_error( $o_no_lgpd ) && $o_no_lgpd->get_error_code() === 'consent_required', '/optin exige consentimento LGPD explicito' );

$GLOBALS['__wp_force_insert_err'] = true;
$o_err = $optin_cb( new WP_REST_Request([ 'email' => 'falha@example.com', 'consent' => true ]) );
assert_true( is_wp_error( $o_err ) && $o_err->get_error_code() === 'optin_storage_failed', '/optin retorna erro real quando wp_insert_post falha' );
$GLOBALS['__wp_force_insert_err'] = false;

$GLOBALS['__wp_transients'] = [];
$o_ok = $optin_cb( new WP_REST_Request([ 'email' => 'ok@example.com', 'name' => 'Teste', 'consent' => true ]) );
assert_true( ! is_wp_error( $o_ok ) && ( $o_ok->data['detail']['subscribed'] ?? false ) === true, '/optin registra inscricao valida em wp_memory' );

for ( $i = 0; $i < 4; $i++ ) {
    $optin_cb( new WP_REST_Request([ 'email' => "u$i@example.com", 'consent' => true ]) );
}
$o_rl = $optin_cb( new WP_REST_Request([ 'email' => 'u5@example.com', 'consent' => true ]) );
assert_true( is_wp_error( $o_rl ) && $o_rl->get_error_code() === 'rate_limited', '/optin aplica rate limit apos 5 tentativas por IP' );

// 9. Validacoes das tools Asaas
update_option( 'agent_hub_asaas_api_key', 'dummy_test_token_only' );
update_option( 'agent_hub_asaas_env', 'sandbox' );

$pix_no_val = agent_hub_invoke_tool( 'asaas_criar_cobranca_pix', [ 'customer' => 'cus_1', 'value' => -10, 'dueDate' => '2026-12-20' ] );
assert_true( is_wp_error( $pix_no_val ) && $pix_no_val->get_error_code() === 'invalid_value', 'asaas_criar_cobranca_pix rejeita valor <= 0' );

$pix_bad_date = agent_hub_invoke_tool( 'asaas_criar_cobranca_pix', [ 'customer' => 'cus_1', 'value' => 100, 'dueDate' => '2026-02-30' ] );
assert_true( is_wp_error( $pix_bad_date ) && $pix_bad_date->get_error_code() === 'invalid_due_date', 'asaas_criar_cobranca_pix rejeita data calendario invalida' );

$GLOBALS['__wp_http_mock'] = function () {
    return [ 'response' => [ 'code' => 200 ], 'body' => '<html>502 Bad Gateway</html>' ];
};
$asaas_non_json = agent_hub_invoke_tool( 'asaas_listar_cobrancas', [ 'status' => 'PENDING' ] );
assert_true( is_wp_error( $asaas_non_json ) && $asaas_non_json->get_error_code() === 'asaas_invalid_json', 'agent_asaas_request trata resposta nao-JSON com erro 502' );

$asaas_bad_st = agent_hub_invoke_tool( 'asaas_listar_cobrancas', [ 'status' => 'DESCONHECIDO' ] );
assert_true( is_wp_error( $asaas_bad_st ) && $asaas_bad_st->get_error_code() === 'invalid_status', 'asaas_listar_cobrancas rejeita status fora da whitelist' );

$asaas_empty_cust = agent_hub_invoke_tool( 'asaas_buscar_cliente', [] );
assert_true( is_wp_error( $asaas_empty_cust ) && $asaas_empty_cust->get_error_code() === 'missing_filter', 'asaas_buscar_cliente rejeita busca vazia' );

$GLOBALS['__wp_http_mock'] = function () {
    return [ 'response' => [ 'code' => 200 ], 'body' => '{"id":"pay_123","status":"PENDING"}' ];
};
$pix_ok = agent_hub_invoke_tool( 'asaas_criar_cobranca_pix', [ 'customer' => 'cus_1', 'value' => 150.5, 'dueDate' => '2026-12-30' ] );
assert_true( ! is_wp_error( $pix_ok ) && ( $pix_ok['id'] ?? '' ) === 'pay_123' && strpos( $GLOBALS['__wp_last_http_req']['url'], 'https://sandbox.asaas.com/api/v3/payments' ) === 0, 'asaas_criar_cobranca_pix envia payload valido ao ambiente sandbox' );

// 10. Validacoes memoria & tarefas
$mem_bad = agent_hub_invoke_tool( 'memoria_salvar', [ 'titulo' => '', 'conteudo' => 'abc' ] );
assert_true( is_wp_error( $mem_bad ) && $mem_bad->get_error_code() === 'missing_required_fields', 'memoria_salvar rejeita titulo vazio' );

$mem_bad_dom = agent_hub_invoke_tool( 'memoria_salvar', [ 'titulo' => 'Decisao', 'conteudo' => 'Texto', 'dominio' => 'invalido' ] );
assert_true( is_wp_error( $mem_bad_dom ) && $mem_bad_dom->get_error_code() === 'invalid_dominio', 'memoria_salvar rejeita dominio fora da whitelist' );

$mem_ok = agent_hub_invoke_tool( 'memoria_salvar', [ 'titulo' => 'Decisao QA', 'conteudo' => 'Manter FinOps zero', 'dominio' => 'sistema' ] );
assert_true( ! is_wp_error( $mem_ok ) && ! empty( $mem_ok['saved'] ), 'memoria_salvar persiste registro valido' );

$task_bad_prio = agent_hub_invoke_tool( 'tarefa_criar', [ 'titulo' => 'Rodar QA', 'prioridade' => 'P9' ] );
assert_true( is_wp_error( $task_bad_prio ) && $task_bad_prio->get_error_code() === 'invalid_prioridade', 'tarefa_criar rejeita prioridade fora de P0/P1/P2' );

$task_ok = agent_hub_invoke_tool( 'tarefa_criar', [ 'titulo' => 'Rodar QA', 'prioridade' => 'P0', 'agente' => 'qa' ] );
assert_true( ! is_wp_error( $task_ok ) && ( $task_ok['prioridade'] ?? '' ) === 'P0', 'tarefa_criar persiste tarefa P0 valida' );

// 11. Painel WP Admin nao ecoa chave salva e renderiza HTML acessivel
ob_start();
agent_hub_render_admin_page();
$admin_html = ob_get_clean();
assert_true( strpos( $admin_html, 'dummy_test_token_only' ) === false, 'Painel WP Admin nao ecoa Asaas API Key no HTML' );
assert_true( strpos( $admin_html, '<label for="agent_hub_cors_origins">' ) !== false && strpos( $admin_html, 'scope="row"' ) !== false, 'Painel WP Admin renderiza labels acessiveis e campo CORS' );

echo "Total testes PHP CLI: passed=$passed failed=$failed\n";
exit( $failed > 0 ? 1 : 0 );
