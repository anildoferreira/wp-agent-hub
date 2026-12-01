<?php
/**
 * Plugin Name: Agent Asaas Financeiro
 * Description: Plugin-Agente para consultar cobrancas, clientes e gerar cobrancas PIX via API Asaas v3.
 * Version: 1.0.0
 * Author: Anildo Ferreira
 */

if ( ! defined( 'ABSPATH' ) ) exit;

function agent_asaas_request( $method, $endpoint, $body = null ) {
    $api_key = get_option( 'agent_hub_asaas_api_key', '' );
    if ( empty( $api_key ) ) {
        return new WP_Error( 'missing_asaas_key', 'Configure a Asaas API Key em WP Admin > Agent Hub antes de executar.' );
    }
    $env  = get_option( 'agent_hub_asaas_env', 'production' );
    $base = ( $env === 'sandbox' ) ? 'https://sandbox.asaas.com/api/v3' : 'https://api.asaas.com/v3';
    $args = [
        'method'  => $method,
        'timeout' => 20,
        'headers' => [
            'access_token' => $api_key,
            'Content-Type' => 'application/json',
            'User-Agent'   => 'WP-Agent-Hub/1.0',
        ],
    ];
    if ( $body !== null ) {
        $args['body'] = wp_json_encode( $body );
    }
    $res = wp_remote_request( $base . $endpoint, $args );
    if ( is_wp_error( $res ) ) return $res;
    $code = wp_remote_retrieve_response_code( $res );
    $data = json_decode( wp_remote_retrieve_body( $res ), true );
    if ( $code >= 400 ) {
        return new WP_Error( 'asaas_api_error', 'Erro API Asaas (' . $code . ')', [ 'status' => $code, 'response' => $data ] );
    }
    return $data;
}

add_filter( 'agent_hub_register_skills', function ( $skills ) {
    $skills['financeiro-asaas'] = [
        'slug'        => 'financeiro-asaas',
        'name'        => 'Financeiro & Cobrancas Asaas',
        'description' => 'Consulta cobrancas pendentes/recebidas, clientes e gera links PIX no Asaas.',
        'category'    => 'finance',
        'tools'       => [ 'asaas_listar_cobrancas', 'asaas_buscar_cliente', 'asaas_criar_cobranca_pix' ],
    ];
    return $skills;
});

add_filter( 'agent_hub_register_tools', function ( $tools ) {
    $tools[] = [
        'name'        => 'asaas_listar_cobrancas',
        'skill'       => 'financeiro-asaas',
        'description' => 'Lista cobrancas do Asaas filtradas por status (PENDING, RECEIVED, OVERDUE) e limite.',
        'parameters'  => [
            'type'       => 'object',
            'properties' => [
                'status' => [ 'type' => 'string', 'description' => 'PENDING, RECEIVED, CONFIRMED ou OVERDUE.' ],
                'limit'  => [ 'type' => 'integer', 'description' => 'Quantidade de registros (padrao 10).' ],
            ],
        ],
        'callback'    => function ( $args ) {
            $query = [ 'limit' => max( 1, min( 50, intval( $args['limit'] ?? 10 ) ) ) ];
            if ( ! empty( $args['status'] ) ) $query['status'] = sanitize_text_field( $args['status'] );
            return agent_asaas_request( 'GET', '/payments?' . http_build_query( $query ) );
        },
    ];

    $tools[] = [
        'name'        => 'asaas_buscar_cliente',
        'skill'       => 'financeiro-asaas',
        'description' => 'Busca cliente cadastrado no Asaas por nome, e-mail ou CPF/CNPJ.',
        'parameters'  => [
            'type'       => 'object',
            'properties' => [
                'name'    => [ 'type' => 'string', 'description' => 'Nome do cliente.' ],
                'email'   => [ 'type' => 'string', 'description' => 'E-mail do cliente.' ],
                'cpfCnpj' => [ 'type' => 'string', 'description' => 'CPF ou CNPJ sem pontuacao.' ],
            ],
        ],
        'callback'    => function ( $args ) {
            $query = array_filter([
                'name'    => $args['name'] ?? '',
                'email'   => $args['email'] ?? '',
                'cpfCnpj' => $args['cpfCnpj'] ?? '',
            ]);
            return agent_asaas_request( 'GET', '/customers?' . http_build_query( $query ) );
        },
    ];

    $tools[] = [
        'name'        => 'asaas_criar_cobranca_pix',
        'skill'       => 'financeiro-asaas',
        'description' => 'Cria uma cobranca via PIX no Asaas para um customer_id existente.',
        'parameters'  => [
            'type'       => 'object',
            'properties' => [
                'customer'    => [ 'type' => 'string', 'description' => 'ID do cliente no Asaas (ex: cus_00000...).' ],
                'value'       => [ 'type' => 'number', 'description' => 'Valor em reais (ex: 150.00).' ],
                'dueDate'     => [ 'type' => 'string', 'description' => 'Data de vencimento YYYY-MM-DD.' ],
                'description' => [ 'type' => 'string', 'description' => 'Descricao da cobranca.' ],
            ],
            'required'   => [ 'customer', 'value', 'dueDate' ],
        ],
        'callback'    => function ( $args ) {
            return agent_asaas_request( 'POST', '/payments', [
                'customer'    => sanitize_text_field( $args['customer'] ),
                'billingType' => 'PIX',
                'value'       => floatval( $args['value'] ),
                'dueDate'     => sanitize_text_field( $args['dueDate'] ),
                'description' => sanitize_text_field( $args['description'] ?? 'Cobranca gerada via WP Agent Hub' ),
            ]);
        },
    ];

    return $tools;
});