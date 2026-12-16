<?php
/**
 * Plugin Name: Agent Hub Core
 * Description: Barramento central de API REST, MCP JSON-RPC 2.0, CORS e Manifesto de Skills/Agentes para o Google AI Studio.
 * Version: 1.0.0
 * Author: Anildo Ferreira
 */

if ( ! defined( 'ABSPATH' ) ) exit;

function agent_hub_normalize_origin( $origin ) {
    $origin = trim( (string) $origin );
    if ( $origin === '' ) {
        return '';
    }
    $parts = wp_parse_url( $origin );
    if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
        return '';
    }
    $scheme = strtolower( $parts['scheme'] );
    if ( ! in_array( $scheme, [ 'http', 'https' ], true ) ) {
        return '';
    }
    $normalized = $scheme . '://' . strtolower( $parts['host'] );
    if ( ! empty( $parts['port'] ) ) {
        $normalized .= ':' . intval( $parts['port'] );
    }
    return $normalized;
}

function agent_hub_is_hub_rest_request() {
    $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
    if ( strpos( $request_uri, '/wp-json/agentes/v1' ) !== false ) {
        return true;
    }
    $rest_route = isset( $_GET['rest_route'] ) ? (string) wp_unslash( $_GET['rest_route'] ) : '';
    return strpos( $rest_route, '/agentes/v1' ) === 0;
}

function agent_hub_send_cors_headers() {
    $raw_origins = trim( (string) get_option( 'agent_hub_cors_origins', '*' ) );
    $origin      = isset( $_SERVER['HTTP_ORIGIN'] ) ? agent_hub_normalize_origin( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ) : '';
    if ( $raw_origins === '' || $raw_origins === '*' ) {
        header( 'Access-Control-Allow-Origin: *' );
    } else {
        $allowed = array_values( array_filter( array_map( 'agent_hub_normalize_origin', explode( ',', $raw_origins ) ) ) );
        if ( $origin !== '' && in_array( $origin, $allowed, true ) ) {
            header( 'Access-Control-Allow-Origin: ' . $origin );
            header( 'Vary: Origin' );
        }
    }
    header( 'Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS' );
    header( 'Access-Control-Allow-Headers: Authorization, Content-Type, X-WP-Nonce, Mcp-Session-Id' );
}

add_action( 'init', function () {
    if ( isset( $_SERVER['REQUEST_METHOD'] ) && $_SERVER['REQUEST_METHOD'] === 'OPTIONS' && agent_hub_is_hub_rest_request() ) {
        agent_hub_send_cors_headers();
        status_header( 200 );
        exit;
    }
});

function agent_hub_collect_active_tools( $enforce_capability = false ) {
    $raw_tools = apply_filters( 'agent_hub_register_tools', [] );
    if ( ! is_array( $raw_tools ) ) {
        return [];
    }
    $active = [];
    foreach ( $raw_tools as $tool ) {
        if ( ! is_array( $tool ) || empty( $tool['name'] ) || ! is_string( $tool['name'] ) ) {
            continue;
        }
        $skill = $tool['skill'] ?? 'core';
        if ( function_exists( 'agent_hub_is_skill_enabled' ) && ! agent_hub_is_skill_enabled( $skill ) ) {
            continue;
        }
        if ( $enforce_capability && ! empty( $tool['capability'] ) && ! current_user_can( $tool['capability'] ) ) {
            continue;
        }
        $active[ $tool['name'] ] = $tool;
    }
    return $active;
}

function agent_hub_invoke_tool( $tool_name, $args = [] ) {
    if ( ! is_string( $tool_name ) || trim( $tool_name ) === '' ) {
        return new WP_Error( 'invalid_tool', 'Nome da ferramenta invalido.', [ 'status' => 400 ] );
    }
    $tools = agent_hub_collect_active_tools();
    if ( ! isset( $tools[ $tool_name ] ) ) {
        return new WP_Error( 'tool_not_found', "Ferramenta '$tool_name' nao encontrada ou skill desativada.", [ 'status' => 404 ] );
    }
    $required_cap = $tools[ $tool_name ]['capability'] ?? '';
    if ( ! empty( $required_cap ) && ! current_user_can( $required_cap ) ) {
        return new WP_Error( 'forbidden_tool', "Permissao insuficiente para executar '$tool_name'.", [ 'status' => 403 ] );
    }
    $callback = $tools[ $tool_name ]['callback'] ?? null;
    if ( ! is_callable( $callback ) ) {
        return new WP_Error( 'invalid_callback', "Callback invalido para '$tool_name'.", [ 'status' => 500 ] );
    }
    return call_user_func( $callback, is_array( $args ) ? $args : [] );
}

function agent_hub_check_optin_rate_limit( $email ) {
    $limit  = max( 1, intval( apply_filters( 'agent_hub_optin_rate_limit', 5 ) ) );
    $window = max( 60, intval( apply_filters( 'agent_hub_optin_rate_window', 600 ) ) );
    $ip     = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) : 'unknown';

    $keys = [
        'agent_hub_optin_ip_' . md5( $ip ),
        'agent_hub_optin_em_' . md5( strtolower( (string) $email ) ),
    ];

    foreach ( $keys as $key ) {
        $count = intval( get_transient( $key ) );
        if ( $count >= $limit ) {
            return new WP_Error( 'rate_limited', 'Muitas tentativas de inscricao. Tente novamente mais tarde.', [ 'status' => 429 ] );
        }
    }

    foreach ( $keys as $key ) {
        $count = intval( get_transient( $key ) );
        set_transient( $key, $count + 1, $window );
    }

    return true;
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
            $payload = [
                'status'    => 'ok',
                'hub'       => 'WP Agent Hub',
                'version'   => '1.0.0',
                'timestamp' => gmdate( 'c' ),
            ];
            if ( current_user_can( 'manage_options' ) ) {
                $payload['wp_version']  = get_bloginfo( 'version' );
                $payload['php_version'] = PHP_VERSION;
            }
            return rest_ensure_response( $payload );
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

            $rate_check = agent_hub_check_optin_rate_limit( $email );
            if ( is_wp_error( $rate_check ) ) {
                return $rate_check;
            }

            $name    = sanitize_text_field( (string) ( $req->get_param( 'name' ) ?? '' ) );
            $profile = sanitize_text_field( (string) ( $req->get_param( 'profile' ) ?? 'geral' ) );
            $list_id = max( 1, intval( $req->get_param( 'list_id' ) ?? get_option( 'agent_hub_optin_list_id', 1 ) ) );

            if ( function_exists( 'mailster' ) ) {
                $sub_id = mailster( 'subscribers' )->add([
                    'email'     => $email,
                    'firstname' => $name,
                    'status'    => 1,
                ], false );
                if ( is_wp_error( $sub_id ) ) {
                    return new WP_Error( 'mailster_error', $sub_id->get_error_message(), [ 'status' => 502 ] );
                }
                if ( ! $sub_id ) {
                    return new WP_Error( 'mailster_error', 'Nao foi possivel registrar inscricao no Mailster.', [ 'status' => 502 ] );
                }
                mailster( 'subscribers' )->assign_lists( $sub_id, [ $list_id ] );
                $result = [
                    'subscribed'    => true,
                    'backend'       => 'mailster',
                    'subscriber_id' => intval( $sub_id ),
                    'list_id'       => $list_id,
                ];
            } else {
                $post_id = wp_insert_post([
                    'post_type'    => 'agent_memory',
                    'post_status'  => 'private',
                    'post_title'   => 'Opt-in: ' . $email,
                    'post_content' => wp_json_encode([
                        'name'    => $name,
                        'email'   => $email,
                        'profile' => $profile,
                        'consent' => true,
                        'at'      => gmdate( 'c' ),
                    ]),
                ], true );
                if ( is_wp_error( $post_id ) || ! $post_id ) {
                    return new WP_Error( 'optin_storage_failed', 'Nao foi possivel registrar o opt-in.', [ 'status' => 500 ] );
                }
                $result = [
                    'subscribed' => true,
                    'backend'    => 'wp_memory',
                    'record_id'  => intval( $post_id ),
                ];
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
            $tools_map    = agent_hub_collect_active_tools( true );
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
            $tool = sanitize_text_field( (string) $req->get_param( 'tool' ) );
            $args = $req->get_param( 'arguments' );
            if ( empty( $tool ) ) {
                return new WP_Error( 'missing_tool', 'Informe o nome da tool em "tool".', [ 'status' => 400 ] );
            }
            $res = agent_hub_invoke_tool( $tool, is_array( $args ) ? $args : [] );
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
            $body = $req->get_json_params();
            if ( ! is_array( $body ) || empty( $body['method'] ) || ! is_string( $body['method'] ) ) {
                return new WP_REST_Response([
                    'jsonrpc' => '2.0',
                    'id'      => null,
                    'error'   => [ 'code' => -32600, 'message' => 'Requisicao JSON-RPC 2.0 invalida.' ],
                ], 400 );
            }

            $id     = $body['id'] ?? null;
            $method = $body['method'];
            $params = isset( $body['params'] ) && is_array( $body['params'] ) ? $body['params'] : [];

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
                $tools_map = agent_hub_collect_active_tools( true );
                $mcp_tools = [];
                foreach ( $tools_map as $t ) {
                    $mcp_tools[] = [
                        'name'        => $t['name'],
                        'description' => $t['description'] ?? '',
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
                $name = sanitize_text_field( (string) ( $params['name'] ?? '' ) );
                $args = isset( $params['arguments'] ) && is_array( $params['arguments'] ) ? $params['arguments'] : [];
                if ( $name === '' ) {
                    return rest_ensure_response([
                        'jsonrpc' => '2.0',
                        'id'      => $id,
                        'error'   => [ 'code' => -32602, 'message' => 'Parametro "name" obrigatorio.' ],
                    ]);
                }
                $out = agent_hub_invoke_tool( $name, $args );
                if ( is_wp_error( $out ) ) {
                    $err_code = -32000;
                    if ( $out->get_error_code() === 'tool_not_found' ) {
                        $err_code = -32602;
                    } elseif ( $out->get_error_code() === 'forbidden_tool' ) {
                        $err_code = -32001;
                    }
                    return rest_ensure_response([
                        'jsonrpc' => '2.0',
                        'id'      => $id,
                        'error'   => [ 'code' => $err_code, 'message' => $out->get_error_message() ],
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
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'Acesso negado.' );
    }

    if ( isset( $_POST['agent_hub_save_keys'] ) && check_admin_referer( 'agent_hub_keys_nonce' ) ) {
        $clear_key     = ! empty( $_POST['asaas_clear_key'] );
        $submitted_key = isset( $_POST['asaas_api_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['asaas_api_key'] ) ) ) : '';
        if ( $clear_key ) {
            update_option( 'agent_hub_asaas_api_key', '' );
        } elseif ( $submitted_key !== '' ) {
            update_option( 'agent_hub_asaas_api_key', $submitted_key );
        }

        $submitted_env = isset( $_POST['asaas_env'] ) ? sanitize_text_field( wp_unslash( $_POST['asaas_env'] ) ) : 'production';
        $allowed_envs  = [ 'production', 'sandbox' ];
        $asaas_env_val = in_array( $submitted_env, $allowed_envs, true ) ? $submitted_env : 'production';
        update_option( 'agent_hub_asaas_env', $asaas_env_val );

        $raw_cors = isset( $_POST['cors_origins'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['cors_origins'] ) ) ) : '*';
        update_option( 'agent_hub_cors_origins', $raw_cors === '' ? '*' : $raw_cors );

        $optin_list = max( 1, intval( wp_unslash( $_POST['optin_list_id'] ?? 1 ) ) );
        update_option( 'agent_hub_optin_list_id', $optin_list );

        echo '<div class="notice notice-success"><p>Configuracoes do Agent Hub salvas com sucesso.</p></div>';
    }

    $has_asaas_key = trim( (string) get_option( 'agent_hub_asaas_api_key', '' ) ) !== '';
    $asaas_env     = (string) get_option( 'agent_hub_asaas_env', 'production' );
    $cors_origins  = (string) get_option( 'agent_hub_cors_origins', '*' );
    $optin_list_id = max( 1, intval( get_option( 'agent_hub_optin_list_id', 1 ) ) );
    $tools         = agent_hub_collect_active_tools();

    echo '<div class="wrap"><h1>WP Agent Hub — Central de APIs &amp; Agentes</h1>';
    echo '<p><strong>Manifesto REST:</strong> <code>' . esc_html( rest_url( 'agentes/v1/manifest' ) ) . '</code><br>';
    echo '<strong>Endpoint MCP JSON-RPC:</strong> <code>' . esc_html( rest_url( 'agentes/v1/mcp' ) ) . '</code></p>';
    echo '<form method="post">';
    wp_nonce_field( 'agent_hub_keys_nonce' );
    echo '<table class="form-table" role="presentation">';
    echo '<tr><th scope="row"><label for="agent_hub_asaas_api_key">Asaas API Key</label></th><td>';
    echo '<input type="password" id="agent_hub_asaas_api_key" name="asaas_api_key" value="" class="regular-text" autocomplete="new-password" placeholder="Informe nova chave para atualizar">';
    echo '<p class="description">' . ( $has_asaas_key ? 'Chave configurada no banco. Deixe em branco para manter a chave atual.' : 'Nenhuma chave configurada.' ) . '</p>';
    if ( $has_asaas_key ) {
        echo '<p><label for="agent_hub_asaas_clear_key"><input type="checkbox" id="agent_hub_asaas_clear_key" name="asaas_clear_key" value="1"> Remover chave Asaas salva</label></p>';
    }
    echo '</td></tr>';
    echo '<tr><th scope="row"><label for="agent_hub_asaas_env">Ambiente Asaas</label></th><td>';
    echo '<select id="agent_hub_asaas_env" name="asaas_env"><option value="production"' . selected( $asaas_env, 'production', false ) . '>Producao (api.asaas.com)</option><option value="sandbox"' . selected( $asaas_env, 'sandbox', false ) . '>Sandbox (sandbox.asaas.com)</option></select>';
    echo '</td></tr>';
    echo '<tr><th scope="row"><label for="agent_hub_cors_origins">Origens CORS Permitidas</label></th><td>';
    echo '<input type="text" id="agent_hub_cors_origins" name="cors_origins" value="' . esc_attr( $cors_origins ) . '" class="regular-text" placeholder="https://aistudio.google.com, https://seu-portal.com">';
    echo '<p class="description">Lista separada por virgulas (ex.: <code>https://aistudio.google.com</code>) ou <code>*</code>.</p>';
    echo '</td></tr>';
    echo '<tr><th scope="row"><label for="agent_hub_optin_list_id">ID da Lista Opt-in (Mailster)</label></th><td>';
    echo '<input type="number" id="agent_hub_optin_list_id" name="optin_list_id" value="' . esc_attr( (string) $optin_list_id ) . '" min="1" class="small-text">';
    echo '</td></tr>';
    echo '</table>';
    echo '<p><input type="submit" name="agent_hub_save_keys" class="button button-primary" value="Salvar Configuracoes"></p></form>';
    echo '<h2>Ferramentas / Agentes Ativos (' . esc_html( (string) count( $tools ) ) . ')</h2><ul>';
    foreach ( $tools as $t ) {
        echo '<li><strong>' . esc_html( $t['name'] ) . '</strong> [' . esc_html( $t['skill'] ?? 'core' ) . '] — ' . esc_html( $t['description'] ?? '' ) . '</li>';
    }
    echo '</ul></div>';
}