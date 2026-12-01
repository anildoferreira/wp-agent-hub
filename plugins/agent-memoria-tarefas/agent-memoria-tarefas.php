<?php
/**
 * Plugin Name: Agent Memoria & Tarefas
 * Description: Plugin-Agente de memoria persistente (CPTs) e fila de tarefas assincronas para agentes Gemini.
 * Version: 1.0.0
 * Author: Anildo Ferreira
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'init', function () {
    register_post_type( 'agent_memory', [
        'labels'       => [ 'name' => 'Memorias Agentes', 'singular_name' => 'Memoria Agente' ],
        'public'       => false,
        'show_ui'      => true,
        'menu_icon'    => 'dashicons-brain',
        'supports'     => [ 'title', 'editor', 'custom-fields' ],
    ]);
    register_post_type( 'agent_task', [
        'labels'       => [ 'name' => 'Tarefas Agentes', 'singular_name' => 'Tarefa Agente' ],
        'public'       => false,
        'show_ui'      => true,
        'menu_icon'    => 'dashicons-list-view',
        'supports'     => [ 'title', 'editor', 'custom-fields' ],
    ]);
});

add_filter( 'agent_hub_register_skills', function ( $skills ) {
    $skills['memoria-e-tarefas'] = [
        'slug'        => 'memoria-e-tarefas',
        'name'        => 'Memoria Persistente & Fila de Tarefas',
        'description' => 'Armazena fatos, decisoes e orquestra tarefas P0/P1/P2 diretamente no banco do WordPress.',
        'category'    => 'core-ops',
        'tools'       => [ 'memoria_salvar', 'memoria_buscar', 'tarefa_criar', 'tarefa_listar' ],
    ];
    return $skills;
});

add_filter( 'agent_hub_register_tools', function ( $tools ) {
    $tools[] = [
        'name'        => 'memoria_salvar',
        'skill'       => 'memoria-e-tarefas',
        'description' => 'Salva um registro de memoria persistente no WordPress com titulo, conteudo, dominio e tags.',
        'parameters'  => [
            'type'       => 'object',
            'properties' => [
                'titulo'   => [ 'type' => 'string', 'description' => 'Titulo curto da memoria ou decisao.' ],
                'conteudo' => [ 'type' => 'string', 'description' => 'Detalhes completos a serem armazenados.' ],
                'dominio'  => [ 'type' => 'string', 'description' => 'Dominio: trabalho, estudos, pessoal ou sistema.' ],
                'tags'     => [ 'type' => 'string', 'description' => 'Tags separadas por virgula.' ],
            ],
            'required'   => [ 'titulo', 'conteudo' ],
        ],
        'callback'    => function ( $args ) {
            $post_id = wp_insert_post([
                'post_type'    => 'agent_memory',
                'post_status'  => 'publish',
                'post_title'   => sanitize_text_field( $args['titulo'] ?? 'Memoria sem titulo' ),
                'post_content' => wp_kses_post( $args['conteudo'] ?? '' ),
            ]);
            if ( is_wp_error( $post_id ) ) return $post_id;
            update_post_meta( $post_id, '_agent_dominio', sanitize_text_field( $args['dominio'] ?? 'sistema' ) );
            update_post_meta( $post_id, '_agent_tags', sanitize_text_field( $args['tags'] ?? '' ) );
            return [ 'memory_id' => $post_id, 'titulo' => get_the_title( $post_id ), 'saved' => true ];
        },
    ];

    $tools[] = [
        'name'        => 'memoria_buscar',
        'skill'       => 'memoria-e-tarefas',
        'description' => 'Busca memorias persistentes salvas pelos agentes no WordPress por palavra-chave ou dominio.',
        'parameters'  => [
            'type'       => 'object',
            'properties' => [
                'query'   => [ 'type' => 'string', 'description' => 'Termo de busca textual.' ],
                'dominio' => [ 'type' => 'string', 'description' => 'Filtro opcional de dominio.' ],
                'limit'   => [ 'type' => 'integer', 'description' => 'Maximo de registros (padrao 10).' ],
            ],
        ],
        'callback'    => function ( $args ) {
            $q_args = [
                'post_type'      => 'agent_memory',
                'post_status'    => 'publish',
                'posts_per_page' => max( 1, min( 50, intval( $args['limit'] ?? 10 ) ) ),
                's'              => sanitize_text_field( $args['query'] ?? '' ),
            ];
            if ( ! empty( $args['dominio'] ) ) {
                $q_args['meta_query'] = [[ 'key' => '_agent_dominio', 'value' => sanitize_text_field( $args['dominio'] ) ]];
            }
            $posts = get_posts( $q_args );
            $items = [];
            foreach ( $posts as $p ) {
                $items[] = [
                    'id'       => $p->ID,
                    'titulo'   => $p->post_title,
                    'conteudo' => $p->post_content,
                    'dominio'  => get_post_meta( $p->ID, '_agent_dominio', true ),
                    'tags'     => get_post_meta( $p->ID, '_agent_tags', true ),
                    'data'     => $p->post_date_gmt,
                ];
            }
            return [ 'count' => count( $items ), 'memories' => $items ];
        },
    ];

    $tools[] = [
        'name'        => 'tarefa_criar',
        'skill'       => 'memoria-e-tarefas',
        'description' => 'Cria uma nova tarefa na fila do WP Agent Hub com prioridade (P0, P1, P2) e agente destino.',
        'parameters'  => [
            'type'       => 'object',
            'properties' => [
                'titulo'     => [ 'type' => 'string', 'description' => 'Descricao objetiva da tarefa.' ],
                'instrucoes' => [ 'type' => 'string', 'description' => 'Payload ou instrucoes detalhadas.' ],
                'prioridade' => [ 'type' => 'string', 'description' => 'P0, P1 ou P2.' ],
                'agente'     => [ 'type' => 'string', 'description' => 'Agente responsavel pela execucao.' ],
            ],
            'required'   => [ 'titulo' ],
        ],
        'callback'    => function ( $args ) {
            $post_id = wp_insert_post([
                'post_type'    => 'agent_task',
                'post_status'  => 'publish',
                'post_title'   => sanitize_text_field( $args['titulo'] ?? 'Nova Tarefa' ),
                'post_content' => wp_kses_post( $args['instrucoes'] ?? '' ),
            ]);
            if ( is_wp_error( $post_id ) ) return $post_id;
            update_post_meta( $post_id, '_task_priority', sanitize_text_field( $args['prioridade'] ?? 'P1' ) );
            update_post_meta( $post_id, '_task_agent', sanitize_text_field( $args['agente'] ?? 'geral' ) );
            update_post_meta( $post_id, '_task_status', 'PENDENTE' );
            return [ 'task_id' => $post_id, 'status' => 'PENDENTE', 'prioridade' => get_post_meta( $post_id, '_task_priority', true ) ];
        },
    ];

    $tools[] = [
        'name'        => 'tarefa_listar',
        'skill'       => 'memoria-e-tarefas',
        'description' => 'Lista as tarefas cadastradas na fila do WP Agent Hub.',
        'parameters'  => [
            'type'       => 'object',
            'properties' => [
                'status' => [ 'type' => 'string', 'description' => 'PENDENTE, EM_ANDAMENTO ou CONCLUIDO.' ],
                'limit'  => [ 'type' => 'integer', 'description' => 'Quantidade maxima (padrao 15).' ],
            ],
        ],
        'callback'    => function ( $args ) {
            $q_args = [
                'post_type'      => 'agent_task',
                'post_status'    => 'publish',
                'posts_per_page' => max( 1, min( 50, intval( $args['limit'] ?? 15 ) ) ),
            ];
            if ( ! empty( $args['status'] ) ) {
                $q_args['meta_query'] = [[ 'key' => '_task_status', 'value' => sanitize_text_field( $args['status'] ) ]];
            }
            $posts = get_posts( $q_args );
            $tasks = [];
            foreach ( $posts as $p ) {
                $tasks[] = [
                    'id'         => $p->ID,
                    'titulo'     => $p->post_title,
                    'instrucoes' => $p->post_content,
                    'prioridade' => get_post_meta( $p->ID, '_task_priority', true ),
                    'agente'     => get_post_meta( $p->ID, '_task_agent', true ),
                    'status'     => get_post_meta( $p->ID, '_task_status', true ),
                    'criado_em'  => $p->post_date_gmt,
                ];
            }
            return [ 'count' => count( $tasks ), 'tasks' => $tasks ];
        },
    ];

    return $tools;
});