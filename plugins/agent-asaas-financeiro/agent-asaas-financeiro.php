<?php
/**
 * Plugin Name: Agent Asaas Financeiro
 * Description: Plugin-Agente para consultar cobrancas, clientes e gerar cobrancas PIX via API Asaas v3.
 * Version: 1.0.0
 * Author: Anildo Ferreira
 */

if ( ! defined( 'ABSPATH' ) ) exit;

function agent_asaas_request( $method, $endpoint, $body = null ) {
    $api_key = trim( (string) get_option( 'agent_hub_asaas_api_key', '' ) );
    if ( $api_key === '' ) {
        return new WP_Error( 'missing_asaas_key', 'Configure a Asaas API Key em WP Admin > Agent Hub antes de executar.', [ 'status' => 400 ] );
    }
    $env  = (string) get_option( 'agent_hub_asaas_env', 'production' );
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
    if ( is_wp_error( $res ) ) {
        return $res;
    }
    $code     = intval( wp_remote_retrieve_response_code( $res ) );
    $raw_body = (string) wp_remote_retrieve_body( $res );
    $data     = json_decode( $raw_body, true );
    $is_json  = ( $raw_body === '' || json_last_error() === JSON_ERROR_NONE );
    if ( $code >= 400 ) {
        return new WP_Error(
            'asaas_api_error',
            'Erro API Asaas (' . $code . ')',
            [
                'status'   => $code,
                'response' => $is_json ? $data : substr( $raw_body, 0, 500 ),
            ]
        );
    }
    if ( ! $is_json ) {
        return new WP_Error( 'asaas_invalid_json', 'Resposta invalida (nao-JSON) da API Asaas.', [ 'status' => 502 ] );
    }
    return $data;
}

add_filter( 'agent_hub_register_skills', function ( $skills ) {
    $skills['financeiro-asaas'] = [
        'slug'        => 'financeiro-asaas',
        'name'        => 'Financeiro & Cobrancas Asaas',
        'description' => 'Consulta cobrancas pendentes/recebidas, clientes e gera links PIX no Asaas.',
        'category'    => 'finance',
        'capability'  => 'manage_options',
        'tools'       => [ 'asaas_listar_cobrancas', 'asaas_buscar_cliente', 'asaas_criar_cobranca_pix' ],
    ];
    return $skills;
});

add_filter( 'agent_hub_register_tools', function ( $tools ) {
    $tools[] = [
        'name'        => 'asaas_listar_cobrancas',
        'skill'       => 'financeiro-asaas',
        'capability'  => 'manage_options',
        'description' => 'Lista cobrancas do Asaas filtradas por status (PENDING, RECEIVED, CONFIRMED, OVERDUE) e limite.',
        'parameters'  => [
            'type'       => 'object',
            'properties' => [
                'status' => [ 'type' => 'string', 'description' => 'PENDING, RECEIVED, CONFIRMED ou OVERDUE.' ],
                'limit'  => [ 'type' => 'integer', 'description' => 'Quantidade de registros (padrao 10).' ],
            ],
        ],
        'callback'    => function ( $args ) {
            $query = [ 'limit' => max( 1, min( 50, intval( $args['limit'] ?? 10 ) ) ) ];
            if ( isset( $args['status'] ) && trim( (string) $args['status'] ) !== '' ) {
                $status          = strtoupper( sanitize_text_field( (string) $args['status'] ) );
                $allowed_status  = [ 'PENDING', 'RECEIVED', 'CONFIRMED', 'OVERDUE' ];
                if ( ! in_array( $status, $allowed_status, true ) ) {
                    return new WP_Error( 'invalid_status', 'Status invalido. Use PENDING, RECEIVED, CONFIRMED ou OVERDUE.', [ 'status' => 400 ] );
                }
                $query['status'] = $status;
            }
            return agent_asaas_request( 'GET', '/payments?' . http_build_query( $query ) );
        },
    ];

    $tools[] = [
        'name'        => 'asaas_buscar_cliente',
        'skill'       => 'financeiro-asaas',
        'capability'  => 'manage_options',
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
            $name    = isset( $args['name'] ) ? trim( sanitize_text_field( (string) $args['name'] ) ) : '';
            $raw_em  = isset( $args['email'] ) ? trim( (string) $args['email'] ) : '';
            $email   = $raw_em !== '' ? sanitize_email( $raw_em ) : '';
            $cpfcnpj = isset( $args['cpfCnpj'] ) ? preg_replace( '/\D+/', '', (string) $args['cpfCnpj'] ) : '';

            if ( $raw_em !== '' && ! is_email( $email ) ) {
                return new WP_Error( 'invalid_email', 'E-mail informado para busca e invalido.', [ 'status' => 400 ] );
            }

            $query = array_filter([
                'name'    => $name,
                'email'   => $email,
                'cpfCnpj' => $cpfcnpj,
            ], function ( $v ) {
                return $v !== '';
            });

            if ( empty( $query ) ) {
                return new WP_Error( 'missing_filter', 'Informe ao menos um filtro: name, email ou cpfCnpj.', [ 'status' => 400 ] );
            }

            return agent_asaas_request( 'GET', '/customers?' . http_build_query( $query ) );
        },
    ];

    $tools[] = [
        'name'        => 'asaas_criar_cobranca_pix',
        'skill'       => 'financeiro-asaas',
        'capability'  => 'manage_options',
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
            $customer = isset( $args['customer'] ) ? trim( sanitize_text_field( (string) $args['customer'] ) ) : '';
            if ( $customer === '' ) {
                return new WP_Error( 'missing_customer', 'Parametro "customer" obrigatorio.', [ 'status' => 400 ] );
            }

            if ( ! isset( $args['value'] ) || ! is_numeric( $args['value'] ) || floatval( $args['value'] ) <= 0 ) {
                return new WP_Error( 'invalid_value', 'Parametro "value" deve ser um numero maior que zero.', [ 'status' => 400 ] );
            }
            $value = round( floatval( $args['value'] ), 2 );

            $due_date = isset( $args['dueDate'] ) ? trim( sanitize_text_field( (string) $args['dueDate'] ) ) : '';
            if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $due_date, $m ) || ! checkdate( intval( $m[2] ), intval( $m[3] ), intval( $m[1] ) ) ) {
                return new WP_Error( 'invalid_due_date', 'Parametro "dueDate" deve estar no formato valido YYYY-MM-DD.', [ 'status' => 400 ] );
            }

            $description = isset( $args['description'] ) && trim( (string) $args['description'] ) !== ''
                ? sanitize_text_field( (string) $args['description'] )
                : 'Cobranca gerada via WP Agent Hub';

            return agent_asaas_request( 'POST', '/payments', [
                'customer'    => $customer,
                'billingType' => 'PIX',
                'value'       => $value,
                'dueDate'     => $due_date,
                'description' => $description,
            ]);
        },
    ];

    return $tools;
});