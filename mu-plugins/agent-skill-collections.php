<?php
/**
 * Plugin Name: Agent Skill Collections (MU-Plugin)
 * Description: Gerencia colecoes de skills e ativa/desativa grupos de capacidades dos plugins-agentes.
 * Version: 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) exit;

function agent_hub_get_disabled_skills() {
    $disabled = get_option( 'agent_hub_disabled_skills', [] );
    return is_array( $disabled ) ? $disabled : [];
}

function agent_hub_is_skill_enabled( $skill_slug ) {
    return ! in_array( $skill_slug, agent_hub_get_disabled_skills(), true );
}

function agent_hub_get_registered_skills() {
    $skills = apply_filters( 'agent_hub_register_skills', [] );
    if ( ! is_array( $skills ) ) {
        return [];
    }
    $disabled = agent_hub_get_disabled_skills();
    $out = [];
    foreach ( $skills as $slug => $meta ) {
        if ( ! is_array( $meta ) ) {
            continue;
        }
        $key = is_string( $slug ) ? $slug : ( $meta['slug'] ?? 'default' );
        $out[] = [
            'slug'        => $key,
            'name'        => $meta['name'] ?? $key,
            'description' => $meta['description'] ?? '',
            'category'    => $meta['category'] ?? 'general',
            'enabled'     => ! in_array( $key, $disabled, true ),
            'tools'       => $meta['tools'] ?? [],
        ];
    }
    return $out;
}

add_action( 'rest_api_init', function () {
    register_rest_route( 'agentes/v1', '/skills', [
        'methods'             => 'GET',
        'callback'            => function () {
            return rest_ensure_response([
                'status' => 'ok',
                'skills' => agent_hub_get_registered_skills(),
            ]);
        },
        'permission_callback' => function () {
            return current_user_can( 'edit_posts' );
        },
    ]);

    register_rest_route( 'agentes/v1', '/skills/toggle', [
        'methods'             => 'POST',
        'callback'            => function ( WP_REST_Request $req ) {
            $slug = sanitize_key( (string) $req->get_param( 'slug' ) );
            if ( empty( $slug ) ) {
                return new WP_Error( 'missing_slug', 'Parametro slug obrigatorio.', [ 'status' => 400 ] );
            }
            $raw_enabled = $req->get_param( 'enabled' );
            if ( $raw_enabled === null || $raw_enabled === '' ) {
                return new WP_Error( 'missing_enabled', 'Parametro enabled obrigatorio (true/false).', [ 'status' => 400 ] );
            }
            $enabled = filter_var( $raw_enabled, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
            if ( $enabled === null ) {
                return new WP_Error( 'invalid_enabled', 'Parametro enabled deve ser booleano (true/false).', [ 'status' => 400 ] );
            }
            $disabled = agent_hub_get_disabled_skills();
            if ( $enabled ) {
                $disabled = array_values( array_diff( $disabled, [ $slug ] ) );
            } else {
                if ( ! in_array( $slug, $disabled, true ) ) {
                    $disabled[] = $slug;
                }
            }
            update_option( 'agent_hub_disabled_skills', $disabled );
            return rest_ensure_response([
                'status'  => 'updated',
                'slug'    => $slug,
                'enabled' => $enabled,
            ]);
        },
        'permission_callback' => function () {
            return current_user_can( 'manage_options' );
        },
    ]);
});