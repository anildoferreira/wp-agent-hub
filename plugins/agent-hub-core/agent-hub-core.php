<?php
/**
 * Plugin Name: Agent Hub Core
 * Description: Barramento central de API REST, MCP JSON-RPC 2.0, CORS e Manifesto de Skills/Agentes para o Google AI Studio.
 * Version: 1.0.0
 * Author: Anildo Ferreira
 */

if ( ! defined( 'ABSPATH' ) ) exit;

function agent_hub_send_cors_headers() {
    $raw_origins = trim( (string) get_option( 'agent_hub_cors_origins', '*' ) );
    $origin = isset( $_SERVER['HTTP_ORIGIN'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ) : '';
    if ( $raw_origins === '' || $raw_origins === '*' ) {
        header( 'Access-Control-Allow-Origin: *' );
    } else {
        $allowed = array_filter( array_map( 'trim', explode( ',', $raw_origins ) ) );
        if ( $origin && in_array( $origin, $allowed, true ) ) {
            header( 'Access-Control-Allow-Origin: ' . $origin );
            header( 'Vary: Origin' );
        }
    }
    header( 'Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS' );
    header( 'Access-Control-Allow-Headers: Authorization, Content-Type, X-WP-Nonce, Mcp-Session-Id' );
}

add_action( 'init', function () {
    if ( isset( $_SERVER['REQUEST_METHOD'] ) && $_SERVER['REQUEST_METHOD'] === 'OPTIONS' ) {
        agent_hub_send_cors_headers();
        status_header( 200 );
        exit;
    }
});

function agent_hub_collect_active_tools() {
    $raw_tools = apply_filters( 'agent_hub_register_tools', [] );
    $active = [];
    foreach ( $raw_tools as $tool ) {
        $skill = $tool['skill'] ?? 'core';
        if ( function_exists( 'agent_hub_is_skill_enabled' ) && ! agent_hub_is_skill_enabled( $skill ) ) {
            continue;
        }
        $active[ $tool['name'] ] = $tool;
    }
    return $active;
}

function agent_hub_invoke_tool( $tool_name, $args = [] ) {
    $tools = agent_hub_collect_active_tools();
    if ( ! isset( $tools[ $tool_name ] ) ) {
        return new WP_Error( 'tool_not_found', "Ferramenta '$tool_name' nao encontrada ou skill desativada.", [ 'status' => 404 ] );
    }
    $callback = $tools[ $tool_name ]['callback'] ?? null;
    if ( ! is_callable( $callback ) ) {
        return new WP_Error( 'invalid_callback', "Callback invalido para '$tool_name'.", [ 'status' => 500 ] );
    }
    return call_user_func( $callback, is_array( $args ) ? $args : [] );
}

add_action( 'rest_api_init', function () {
    remove_filter( 'rest_pre_serve_request', 'rest_send_cors_headers' );
    add_filter( 'rest_pre_serve_request', function ( $value ) {
        agent_hub_send_cors_headers();
        return $value;
    });

    register_rest_route( 'agentes/v1', '/health', [
        'methods'             => 'GET',
        'callback'            => function () {
            return rest_ensure_response([
                'status'     => 'ok',
                'hub'        => 'WP Agent Hub',
                'version'    => '1.0.0',
                'timestamp'  => gmdate( 'c' ),
                'wp_version' => get_bloginfo( 'version' ),
                'php_version'=> PHP_VERSION,
            ]);
        },
        'permission_callback' => '__return_true',
    ]);

    register_rest_route( 'agentes/v1', '/optin', [
        'methods'             => 'POST',
        'permission_callback' => '__return_true',
        'callback'            => function ( WP_REST_Request $req ) {
            $honeypot = trim( (string) $req->get_param( 'website' ) );
            if ( $honeypot !== '' ) {
                return new WP_Error( 'spam_detected', 'Requisicao rejeitada.', [ 'status' => 400 ] );
            }
            $email = sanitize_email( (string) $req->get_param( 'email' ) );
            if ( ! is_email( $email ) ) {
                return new WP_Error( 'invalid_email', 'Informe um endereco de e-mail valido.', [ 'status' => 400 ] );
            }
            $consent = filter_var( $req->get_param( 'consent' ), FILTER_VALIDATE_BOOLEAN );
            if ( ! $consent ) {
                return new WP_Error( 'consent_required', 'Consentimento explicito LGPD obrigatorio.', [ 'status' => 400 ] );
            }
            $name    = sanitize_text_field( (string) ( $req->get_param( 'name' ) ?? '' ) );
            $profile = sanitize_text_field( (string) ( $req->get_param( 'profile' ) ?? 'geral' ) );
            $list_id = max( 1, intval( $req->get_param( 'list_id' ) ?? get_option( 'agent_hub_optin_list_id', 1 ) ) );

            $result = [ 'subscribed' => true, 'backend' => 'hook' ];
            if ( function_exists( 'mailster' ) ) {
                $sub_id = mailster( 'subscribers' )->add([
                    'email'     => $email,
                    'firstname' => $name,
                    'status'    => 1,
                ], false );
                if ( ! is_wp_error( $sub_id ) && $sub_id ) {
                    mailster( 'subscribers' )->assign_lists( $sub_id, [ $list_id ] );
                    $result = [ 'subscribed' => true, 'backend' => 'mailster', 'subscriber_id' => intval( $sub_id ), 'list_id' => $list_id ];
                }
            } else {
                $post_id = wp_insert_post([
                    'post_type'   => 'agent_memory',
                    'post_status' => 'private',
                    'post_title'  => 'Opt-in: ' . $email,
                    'post_content'=> wp_json_encode([ 'name' => $name, 'email' => $email, 'profile' => $profile, 'consent' => true, 'at' => gmdate( 'c' ) ]),
                ]);
                $result = [ 'subscribed' => ! is_wp_error( $post_id ), 'backend' => 'wp_memory', 'record_id' => is_wp_error( $post_id ) ? 0 : $post_id ];
            }

            do_action( 'agent_hub_optin_submitted', [
                'email'   => $email,
                'name'    => $name,
                'profile' => $profile,
                'list_id' => $list_id,
                'result'  => $result,
            ]);

            return rest_ensure_response([
                'status'  => 'subscribed',
                'message' => 'Inscricao confirmada com consentimento LGPD.',
                'detail'  => $result,
            ]);
        },
    ]);

    register_rest_route( 'agentes/v1', '/manifest', [
        'methods'             => 'GET',
        'callback'            => function () {
            $tools_map = agent_hub_collect_active_tools();
            $public_tools = [];
            foreach ( $tools_map as $t ) {
                unset( $t['callback'] );
                $public_tools[] = $t;
            }
            $skills = function_exists( 'agent_hub_get_registered_skills' ) ? agent_hub_get_registered_skills() : [];
            return rest_ensure_response([
                'status'       => 'online',
                'site_name'    => get_bloginfo( 'name' ),
                'base_url'     => rest_url( 'agentes/v1' ),
                'mcp_endpoint' => rest_url( 'agentes/v1/mcp' ),
                'skills_count' => count( $skills ),
                'skills'       => $skills,
                'tools_count'  => count( $public_tools ),
                'tools'        => $public_tools,
            ]);
        },
        'permission_callback' => function () {
            return current_user_can( 'edit_posts' );
        },
    ]);

    register_rest_route( 'agentes/v1', '/execute', [
        'methods'             => 'POST',
        'callback'            => function ( WP_REST_Request $req ) {
            $tool = sanitize_text_field( $req->get_param( 'tool' ) );
            $args = $req->get_param( 'arguments' );
            if ( empty( $tool ) ) {
                return new WP_Error( 'missing_tool', 'Informe o nome da tool em "tool".', [ 'status' => 400 ] );
            }
            $res = agent_hub_invoke_tool( $tool, $args ?? [] );
            if ( is_wp_error( $res ) ) {
                return $res;
            }
            return rest_ensure_response([
                'status' => 'success',
                'tool'   => $tool,
                'result' => $res,
            ]);
        },
        'permission_callback' => function () {
            return current_user_can( 'edit_posts' );
        },
    ]);

    // Endpoint MCP JSON-RPC 2.0 (Streamable HTTP)
    register_rest_route( 'agentes/v1', '/mcp', [
        'methods'             => 'POST',
        'callback'            => function ( WP_REST_Request $req ) {
            $body   = $req->get_json_params();
            $id     = $body['id'] ?? null;
            $method = $body['method'] ?? '';
            $params = $body['params'] ?? [];

            if ( $method === 'initialize' ) {
                return rest_ensure_response([
                    'jsonrpc' => '2.0',
                    'id'      => $id,
                    'result'  => [
                        'protocolVersion' => '2024-11-05',
                        'capabilities'    => [ 'tools' => [ 'listChanged' => true ] ],
                        'serverInfo'      => [ 'name' => 'wp-agent-hub', 'version' => '1.0.0' ],
                    ],
                ]);
            }

            if ( $method === 'notifications/initialized' ) {
                return new WP_REST_Response( null, 204 );
            }

            if ( $method === 'tools/list' ) {
                $tools_map = agent_hub_collect_active_tools();
                $mcp_tools = [];
                foreach ( $tools_map as $t ) {
                    $mcp_tools[] = [
                        'name'        => $t['name'],
                        'description' => $t['description'],
                        'inputSchema' => $t['parameters'] ?? [ 'type' => 'object', 'properties' => new stdClass() ],
                    ];
                }
                return rest_ensure_response([
                    'jsonrpc' => '2.0',
                    'id'      => $id,
                    'result'  => [ 'tools' => $mcp_tools ],
                ]);
            }

            if ( $method === 'tools/call' ) {
                $name = $params['name'] ?? '';
                $args = $params['arguments'] ?? [];
                $out  = agent_hub_invoke_tool( $name, $args );
                if ( is_wp_error( $out ) ) {
                    return rest_ensure_response([
                        'jsonrpc' => '2.0',
                        'id'      => $id,
                        'error'   => [ 'code' => -32000, 'message' => $out->get_error_message() ],
                    ]);
                }
                return rest_ensure_response([
                    'jsonrpc' => '2.0',
                    'id'      => $id,
                    'result'  => [
                        'content' => [
                            [ 'type' => 'text', 'text' => wp_json_encode( $out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) ],
                        ],
                    ],
                ]);
            }

            return rest_ensure_response([
                'jsonrpc' => '2.0',
                'id'      => $id,
                'error'   => [ 'code' => -32601, 'message' => "Metodo MCP nao suportado: $method" ],
            ]);
        },
        'permission_callback' => function () {
            return current_user_can( 'edit_posts' );
        },
    ]);
});

add_action( 'admin_menu', function () {
    add_menu_page( 'WP Agent Hub', 'Agent Hub', 'manage_options', 'agent-hub', 'agent_hub_render_admin_page', 'dashicons-superhero', 3 );
});

function agent_hub_render_admin_page() {
    if ( isset( $_POST['agent_hub_save_keys'] ) && check_admin_referer( 'agent_hub_keys_nonce' ) ) {
        update_option( 'agent_hub_asaas_api_key', sanitize_text_field( wp_unslash( $_POST['asaas_api_key'] ?? '' ) ) );
        update_option( 'agent_hub_asaas_env', sanitize_text_field( wp_unslash( $_POST['asaas_env'] ?? 'production' ) ) );
        echo '<div class="notice notice-success"><p>Configuracoes do Agent Hub salvas com sucesso.</p></div>';
    }
    $asaas_key = get_option( 'agent_hub_asaas_api_key', '' );
    $asaas_env = get_option( 'agent_hub_asaas_env', 'production' );
    $tools     = agent_hub_collect_active_tools();
    echo '<div class="wrap"><h1>WP Agent Hub — Central de APIs & Agentes</h1>';
    echo '<p><strong>Manifesto REST:</strong> <code>' . esc_html( rest_url( 'agentes/v1/manifest' ) ) . '</code><br>';
    echo '<strong>Endpoint MCP JSON-RPC:</strong> <code>' . esc_html( rest_url( 'agentes/v1/mcp' ) ) . '</code></p>';
    echo '<form method="post">';
    wp_nonce_field( 'agent_hub_keys_nonce' );
    echo '<table class="form-table"><tr><th>Asaas API Key</th><td><input type="password" name="asaas_api_key" value="' . esc_attr( $asaas_key ) . '" class="regular-text" placeholder="$aact_..."></td></tr>';
    echo '<tr><th>Ambiente Asaas</th><td><select name="asaas_env"><option value="production"' . selected( $asaas_env, 'production', false ) . '>Producao (api.asaas.com)</option><option value="sandbox"' . selected( $asaas_env, 'sandbox', false ) . '>Sandbox (sandbox.asaas.com)</option></select></td></tr></table>';
    echo '<p><input type="submit" name="agent_hub_save_keys" class="button button-primary" value="Salvar Credenciais"></p></form>';
    echo '<h2>Ferramentas / Agentes Ativos (' . count( $tools ) . ')</h2><ul>';
    foreach ( $tools as $t ) {
        echo '<li><strong>' . esc_html( $t['name'] ) . '</strong> [' . esc_html( $t['skill'] ?? 'core' ) . '] — ' . esc_html( $t['description'] ) . '</li>';
    }
    echo '</ul></div>';
}