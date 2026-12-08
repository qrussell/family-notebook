<?php
/**
 * Plugin Name: Family Notebook
 * Description: A decoupled React SPA for family note-taking and organization.
 * Version: 1.1.11
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: Cielocloud.org
 * Text Domain: family-notebook
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

define( 'FN_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'FN_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * 1. Hide the Admin Bar for non-administrators
 */
add_action('after_setup_theme', 'fn_hide_admin_bar');
function fn_hide_admin_bar() {
    if ( ! current_user_can('administrator') && ! is_admin() ) {
        show_admin_bar(false);
    }
}

/**
 * 2. Register Custom Post Type for Note Pages
 */
add_action( 'init', 'fn_register_cpts' );
function fn_register_cpts() {
    register_post_type( 'fn_note_page', [
        'labels'      => [
            'name'          => __('Note Pages', 'family-notebook'),
            'singular_name' => __('Note Page', 'family-notebook'),
        ],
        // Notes are private family data. They are only served through the
        // family-notebook/v1 endpoints, which check workspace membership.
        'public'              => false,
        'publicly_queryable'  => false,
        'exclude_from_search' => true,
        'show_ui'             => true,
        'show_in_nav_menus'   => false,
        'has_archive'         => false,
        'show_in_rest'        => false,
        'supports'            => [ 'title', 'editor', 'page-attributes' ],
    ]);
    // Register the Global Template Library Post Type
    register_post_type( 'fn_template', [
        'public'      => false,
        'show_ui'     => true,
        'label'       => __('Templates', 'family-notebook'),
        'supports'    => [ 'title', 'editor' ]
    ]);
}

/**
 * 3. Security Helper
 */
function fn_is_user_authorized_for_workspace( $workspace_id ) {
    global $wpdb;
    $current_user_id = get_current_user_id();
    if ( ! $current_user_id ) return false;

    $table_members = $wpdb->prefix . 'fn_workspace_members';
    $is_member = $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM $table_members WHERE workspace_id = %d AND user_id = %d",
        $workspace_id,
        $current_user_id
    ));
    return (int)$is_member > 0;
}

/**
 * Role helpers. Roles: owner > organizer > user > viewer.
 */
function fn_allowed_roles() {
    return [ 'owner', 'organizer', 'user', 'viewer' ];
}

function fn_get_workspace_role( $workspace_id, $user_id = null ) {
    global $wpdb;
    $user_id = $user_id ?: get_current_user_id();
    if ( ! $user_id || ! $workspace_id ) return null;
    $role = $wpdb->get_var( $wpdb->prepare(
        "SELECT app_role FROM {$wpdb->prefix}fn_workspace_members WHERE workspace_id = %d AND user_id = %d",
        $workspace_id,
        $user_id
    ) );
    return $role ?: null;
}

/** Owners, organizers and users can change notes. Viewers are read-only. */
function fn_user_can_edit_workspace( $workspace_id ) {
    return in_array( fn_get_workspace_role( $workspace_id ), [ 'owner', 'organizer', 'user' ], true );
}

/** Owners and organizers can manage members. */
function fn_user_can_manage_workspace( $workspace_id ) {
    return in_array( fn_get_workspace_role( $workspace_id ), [ 'owner', 'organizer' ], true );
}

function fn_count_workspace_owners( $workspace_id ) {
    global $wpdb;
    return (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}fn_workspace_members WHERE workspace_id = %d AND app_role = 'owner'",
        $workspace_id
    ) );
}

/** Workspace id of a note, or 0 if the id isn't a Family Notebook note. */
function fn_get_note_workspace_id( $note_id ) {
    $post = get_post( $note_id );
    if ( ! $post || 'fn_note_page' !== $post->post_type ) return 0;
    return intval( get_post_meta( $note_id, '_fn_workspace_id', true ) );
}

/** A parent must be 0 (top level) or a note in the same workspace. */
function fn_is_valid_parent( $parent_id, $workspace_id ) {
    $parent_id = intval( $parent_id );
    return 0 === $parent_id || fn_get_note_workspace_id( $parent_id ) === intval( $workspace_id );
}

function fn_generate_join_code() {
    return strtoupper( wp_generate_password( 10, false, false ) );
}

function fn_forbidden( $message = '' ) {
    return new WP_Error( 'forbidden', $message ?: __( 'Unauthorized', 'family-notebook' ), [ 'status' => 403 ] );
}

/**
 * Clean the HTML fields inside note content (rich text and recipe instructions) so a
 * member can't store script that runs for other members. Everything else is kept as-is.
 */
function fn_sanitize_note_content( $content, $depth = 0 ) {
    if ( ! is_array( $content ) || $depth > 10 ) return $content;
    foreach ( $content as $key => $value ) {
        if ( is_array( $value ) ) {
            $content[ $key ] = fn_sanitize_note_content( $value, $depth + 1 );
        } elseif ( is_string( $value ) && in_array( $key, [ 'content', 'instructions' ], true ) ) {
            $content[ $key ] = wp_kses_post( $value );
        }
    }
    return $content;
}

/**
 * Note content as stored JSON: sanitize, encode, slash for wp_insert_post.
 *
 * The JSON_HEX_* flags store < > & ' " as \u003C-style escapes. Without them,
 * wp_insert_post runs kses over post_content for users without unfiltered_html
 * (every non-admin) and mangles the HTML inside the JSON, corrupting the note.
 */
function fn_encode_note_content( $content ) {
    if ( is_string( $content ) && '' === trim( $content ) ) {
        $content = [];
    } elseif ( is_string( $content ) ) {
        $decoded = json_decode( $content, true );
        $content = ( JSON_ERROR_NONE === json_last_error() ) ? $decoded : [ [ 'id' => uniqid( 'blk_' ), 'type' => 'rich-text', 'content' => $content ] ];
    }
    $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
    return wp_slash( wp_json_encode( fn_sanitize_note_content( $content ), $flags ) );
}

function fn_set_html_mail_content_type() {
    return 'text/html';
}

/**
 * 4. Enqueue React App Scripts
 */
add_action( 'wp_enqueue_scripts', 'fn_enqueue_react_app' );
function fn_enqueue_react_app() {
    global $post;
    if ( is_a( $post, 'WP_Post' ) && has_shortcode( $post->post_content, 'family_notebook_app' ) && is_user_logged_in() ) {
        $script_path = FN_PLUGIN_DIR . 'build/index.js';
        $asset_file  = FN_PLUGIN_DIR . 'build/index.asset.php';
        if ( file_exists( $script_path ) && file_exists( $asset_file ) ) {
            $asset = require( $asset_file );
            wp_enqueue_script( 'family-notebook-app', FN_PLUGIN_URL . 'build/index.js', $asset['dependencies'], $asset['version'], true );
            wp_set_script_translations( 'family-notebook-app', 'family-notebook', FN_PLUGIN_DIR . 'languages' );
            wp_localize_script( 'family-notebook-app', 'fnAppConfig', [
                'rootUrl'   => esc_url_raw( rest_url() ),
                'nonce'     => wp_create_nonce( 'wp_rest' ),
                'siteUrl'   => site_url(),
                'pluginUrl' => FN_PLUGIN_URL, 
                'offline'   => [
                    'enabled' => fn_offline_enabled(),
                    'notice'  => fn_offline_notice(),
                    'scope'   => get_current_blog_id() . '-' . get_current_user_id(),
                ],
            ]);
        }
    }
}

/**
 * 5. Register REST API Endpoints
 */
add_action( 'rest_api_init', 'fn_register_api_endpoints' );
function fn_register_api_endpoints() {
    register_rest_route( 'family-notebook/v1', '/workspaces', ['methods' => 'GET', 'callback' => 'fn_api_get_workspaces', 'permission_callback' => 'is_user_logged_in']);
    register_rest_route( 'family-notebook/v1', '/workspaces/create', ['methods' => 'POST', 'callback' => 'fn_api_create_workspace', 'permission_callback' => 'is_user_logged_in']);
    register_rest_route( 'family-notebook/v1', '/notes', ['methods' => 'GET', 'callback' => 'fn_api_get_notes', 'permission_callback' => 'is_user_logged_in']);
    register_rest_route( 'family-notebook/v1', '/notes/create', ['methods' => 'POST', 'callback' => 'fn_api_create_note', 'permission_callback' => 'is_user_logged_in']);
    register_rest_route( 'family-notebook/v1', '/notes/(?P<id>\d+)', [
        ['methods' => 'GET', 'callback' => 'fn_api_get_single_note', 'permission_callback' => 'is_user_logged_in'],
        ['methods' => 'PUT', 'callback' => 'fn_api_update_note', 'permission_callback' => 'is_user_logged_in'],
        ['methods' => 'DELETE', 'callback' => 'fn_api_delete_note', 'permission_callback' => 'is_user_logged_in']
    ]);
    register_rest_route( 'family-notebook/v1', '/export/(?P<id>\d+)', ['methods' => 'GET', 'callback' => 'fn_api_export_template', 'permission_callback' => 'is_user_logged_in']);
    register_rest_route( 'family-notebook/v1', '/import', ['methods' => 'POST', 'callback' => 'fn_api_import_template', 'permission_callback' => 'is_user_logged_in']);
    register_rest_route( 'family-notebook/v1', '/templates', [['methods' => 'GET', 'callback' => 'fn_api_get_templates', 'permission_callback' => 'is_user_logged_in'], ['methods' => 'POST', 'callback' => 'fn_api_save_template', 'permission_callback' => 'is_user_logged_in']]);
    register_rest_route( 'family-notebook/v1', '/templates/(?P<id>\d+)', ['methods' => 'DELETE', 'callback' => 'fn_api_delete_template', 'permission_callback' => 'is_user_logged_in']);
    register_rest_route( 'family-notebook/v1', '/workspaces/(?P<id>\d+)/users', [['methods' => 'GET', 'callback' => 'fn_api_get_workspace_users', 'permission_callback' => 'is_user_logged_in'], ['methods' => 'POST', 'callback' => 'fn_api_add_workspace_user', 'permission_callback' => 'is_user_logged_in']]);
    register_rest_route( 'family-notebook/v1', '/workspaces/(?P<id>\d+)/users/(?P<user_id>\d+)', [
        ['methods' => 'DELETE', 'callback' => 'fn_api_remove_workspace_user', 'permission_callback' => 'is_user_logged_in'],
        ['methods' => 'PUT', 'callback' => 'fn_api_update_workspace_user_role', 'permission_callback' => 'is_user_logged_in'] 
    ]);
	register_rest_route( 'family-notebook/v1', '/workspaces/(?P<id>\d+)', [
		['methods' => 'PUT', 'callback' => 'fn_api_update_workspace', 'permission_callback' => 'is_user_logged_in'],
		['methods' => 'DELETE', 'callback' => 'fn_api_delete_workspace', 'permission_callback' => 'is_user_logged_in']
	]);
    register_rest_route( 'family-notebook/v1', '/notes/(?P<id>\d+)/copy', [
        'methods' => 'POST', 
        'callback' => 'fn_api_copy_note', 
        'permission_callback' => 'is_user_logged_in'
    ]);
    register_rest_route( 'family-notebook/v1', '/scrape-recipe', [
        'methods' => 'POST', 
        'callback' => 'fn_api_scrape_recipe', 
        'permission_callback' => 'is_user_logged_in'
    ]);
}

// 6. Callback Functions
function fn_api_get_workspaces() {
    global $wpdb;
    $user_id = get_current_user_id();
    $rows = $wpdb->get_results($wpdb->prepare("SELECT w.id, w.workspace_name as name, w.theme_color as color, w.join_code, m.app_role as role FROM {$wpdb->prefix}fn_workspaces w INNER JOIN {$wpdb->prefix}fn_workspace_members m ON w.id = m.workspace_id WHERE m.user_id = %d", $user_id), ARRAY_A) ?: [];
    // The join code grants access, so only owners and organizers get it.
    foreach ( $rows as &$row ) {
        if ( ! in_array( $row['role'], [ 'owner', 'organizer' ], true ) ) unset( $row['join_code'] );
    }
    return rest_ensure_response( $rows );
}

function fn_api_create_workspace($request) {
    global $wpdb;
    $user_id = get_current_user_id();
    $params = $request->get_json_params();
    
    $wpdb->insert($wpdb->prefix . 'fn_workspaces', [
        'workspace_name' => sanitize_text_field($params['name']), 
        'theme_color'    => sanitize_hex_color($params['color']), 
        'join_code'      => fn_generate_join_code(), 
        'created_by'     => $user_id
    ]);
    $workspace_id = $wpdb->insert_id;
    
    $wpdb->insert($wpdb->prefix . 'fn_workspace_members', [
        'workspace_id' => $workspace_id, 
        'user_id'      => $user_id, 
        'app_role'     => 'owner'
    ]);

    $starter_id = intval(get_option('fn_starter_workspace_id', 0));
    
    if ($starter_id > 0 && $starter_id !== $workspace_id) {
        $folders = get_posts([
            'post_type'      => 'fn_note_page',
            'post_parent'    => 0,
            'posts_per_page' => -1,
            'meta_query'     => [['key' => '_fn_workspace_id', 'value' => $starter_id, 'compare' => '=']]
        ]);

        foreach ($folders as $folder) {
            $new_folder_id = wp_insert_post([
                'post_title'   => $folder->post_title,
                'post_content' => fn_encode_note_content($folder->post_content),
                'post_type'    => 'fn_note_page',
                'post_status'  => 'publish'
            ]);
            update_post_meta($new_folder_id, '_fn_workspace_id', $workspace_id);

            $notes = get_posts([
                'post_type'      => 'fn_note_page',
                'post_parent'    => $folder->ID,
                'posts_per_page' => -1
            ]);

            foreach ($notes as $note) {
                $new_note_id = wp_insert_post([
                    'post_title'   => $note->post_title,
                    'post_content' => fn_encode_note_content($note->post_content),
                    'post_type'    => 'fn_note_page',
                    'post_parent'  => $new_folder_id,
                    'post_status'  => 'publish'
                ]);
                update_post_meta($new_note_id, '_fn_workspace_id', $workspace_id);
            }
        }
    }

    return rest_ensure_response([
        'id' => $workspace_id, 
        'name' => $params['name'], 
        'color' => $params['color'], 
        'role' => 'owner'
    ]);
}

function fn_api_remove_workspace_user($request) {
    global $wpdb;
    $ws = intval($request['id']);
    $target_user_id = intval($request['user_id']);
    $current_user_id = get_current_user_id();
    
    $table_members = $wpdb->prefix . 'fn_workspace_members';
    $current_user_role = $wpdb->get_var($wpdb->prepare("SELECT app_role FROM $table_members WHERE workspace_id = %d AND user_id = %d", $ws, $current_user_id));

    if (!in_array($current_user_role, ['owner', 'organizer']) && $current_user_id !== $target_user_id) {
        return new WP_Error('forbidden', __('You do not have permission to remove users.', 'family-notebook'), ['status' => 403]);
    }

    $target_role = fn_get_workspace_role($ws, $target_user_id);
    if (!$target_role) return new WP_Error('not_found', __('That user is not a member of this workspace.', 'family-notebook'), ['status' => 404]);
    // Only an owner can remove an owner, and a workspace must keep at least one owner.
    if ('owner' === $target_role && 'owner' !== $current_user_role) {
        return new WP_Error('forbidden', __('Only an owner can remove an owner.', 'family-notebook'), ['status' => 403]);
    }
    if ('owner' === $target_role && fn_count_workspace_owners($ws) <= 1) {
        return new WP_Error('last_owner', __('A workspace must keep at least one owner.', 'family-notebook'), ['status' => 400]);
    }

    $wpdb->delete($table_members, ['workspace_id' => $ws, 'user_id' => $target_user_id]);
    return rest_ensure_response(['success' => true]);
}

function fn_api_get_notes($request) {
    $ws = intval($request->get_param('workspace_id'));
    if ( ! fn_is_user_authorized_for_workspace( $ws ) ) return fn_forbidden( __('Unauthorized', 'family-notebook') );
    $query = new WP_Query(['post_type' => 'fn_note_page', 'posts_per_page' => -1, 'post_status' => 'publish', 'meta_query' => [['key' => '_fn_workspace_id', 'value' => $ws]]]);
    $items = [];
    foreach($query->posts as $p) $items[] = ['id' => $p->ID, 'title' => $p->post_title, 'parent_id' => $p->post_parent];
    return rest_ensure_response($items);
}

function fn_api_create_note($request) {
    $params = $request->get_json_params();
    $ws = intval($params['workspace_id'] ?? 0);
    if ( ! fn_user_can_edit_workspace( $ws ) ) return fn_forbidden();
    $parent_id = intval($params['parent_id'] ?? 0);
    if ( ! fn_is_valid_parent( $parent_id, $ws ) ) return new WP_Error( 'invalid_parent', __('Invalid folder.', 'family-notebook'), ['status' => 400] );
    $content = [];
    if (!empty($params['template_id'])) {
        $tpl = get_post(intval($params['template_id']));
        // Only templates that are global or belong to this workspace.
        if ($tpl && 'fn_template' === $tpl->post_type && in_array(intval(get_post_meta($tpl->ID, '_fn_workspace_id', true)), [0, $ws], true)) {
            $content = json_decode($tpl->post_content, true) ?: [];
        }
    }
    
    $id = wp_insert_post([
        'post_title' => sanitize_text_field($params['title']), 
        'post_type' => 'fn_note_page', 
        'post_status' => 'publish', 
        'post_parent' => $parent_id, 
        'post_content' => fn_encode_note_content($content)
    ]);
    
    update_post_meta($id, '_fn_workspace_id', $ws);
    $new_post = get_post($id); // Get fresh object to grab modified date

    return rest_ensure_response([
        'id' => $id, 
        'title' => $params['title'], 
        'parent_id' => $parent_id, 
        'content' => fn_sanitize_note_content($content),
        'last_modified' => $new_post->post_modified
    ]);
}

/**
 * Version token a client sends back to detect concurrent edits. post_modified alone only
 * has one-second resolution, which text that saves as you type can easily hit, so every
 * save also bumps a counter. Notes not saved since this was added keep the old token.
 */
function fn_note_version( $post ) {
    $rev = (int) get_post_meta( $post->ID, '_fn_rev', true );
    return $rev ? $post->post_modified . '#' . $rev : $post->post_modified;
}

function fn_api_update_note($request) {
    $id = intval($request['id']);
    $ws = fn_get_note_workspace_id($id);
    if ( ! fn_user_can_edit_workspace( $ws ) ) return fn_forbidden();
    $p = $request->get_json_params();

    $current_post = get_post($id);

    // DEEP MERGE CONFLICT DETECTION
    if (isset($p['last_modified']) && !empty($p['last_modified'])) {
        if (fn_note_version($current_post) !== $p['last_modified']) {
            return new WP_Error('conflict', __('Another user has updated this note since you opened it.', 'family-notebook'), [
                'status' => 409,
                'db_modified' => fn_note_version($current_post),
                'server_blocks' => json_decode($current_post->post_content, true)
            ]);
        }
    }

    $update_data = ['ID' => $id];
    
    if ( isset($p['title']) ) $update_data['post_title'] = sanitize_text_field($p['title']);
    if ( isset($p['content']) ) $update_data['post_content'] = fn_encode_note_content($p['content']);
    if ( isset($p['parent_id']) ) {
        if ( ! fn_is_valid_parent( $p['parent_id'], $ws ) || intval($p['parent_id']) === $id ) return new WP_Error( 'invalid_parent', __('Invalid folder.', 'family-notebook'), ['status' => 400] );
        $update_data['post_parent'] = intval($p['parent_id']);
    }

    wp_update_post($update_data);
    update_post_meta( $id, '_fn_rev', (int) get_post_meta( $id, '_fn_rev', true ) + 1 );
    clean_post_cache( $id );
    $updated_post = get_post($id);

    $response = [
        'message' => __('Success', 'family-notebook'),
        'last_modified' => fn_note_version($updated_post)
    ];
    // The content as stored (after HTML cleaning), so the app merges against what the
    // server really holds rather than what it sent.
    if ( isset($p['content']) ) $response['content'] = json_decode($updated_post->post_content, true);
    return rest_ensure_response($response);
}

function fn_api_copy_note($request) {
    $original_id = intval($request['id']);
    $ws = fn_get_note_workspace_id($original_id);
    if ( ! fn_user_can_edit_workspace( $ws ) ) return fn_forbidden();
    
    $p = $request->get_json_params();
    $new_parent_id = isset($p['parent_id']) ? intval($p['parent_id']) : 0;
    if ( ! fn_is_valid_parent( $new_parent_id, $ws ) ) return new WP_Error( 'invalid_parent', __('Invalid folder.', 'family-notebook'), ['status' => 400] );
    
    $original_post = get_post($original_id);
    if (!$original_post) return new WP_Error('404', __('Note not found', 'family-notebook'));
    
    $new_post_id = wp_insert_post([
        'post_title'   => $original_post->post_title . ' ' . __('(Copy)', 'family-notebook'),
        'post_content' => fn_encode_note_content($original_post->post_content),
        'post_status'  => 'publish',
        'post_type'    => 'fn_note_page',
        'post_parent'  => $new_parent_id,
    ]);
    
    update_post_meta($new_post_id, '_fn_workspace_id', $ws);
    $new_post = get_post($new_post_id);
    $content = json_decode($original_post->post_content, true) ?: [];
    
    return rest_ensure_response([
        'id' => $new_post_id, 
        'title' => $original_post->post_title . ' ' . __('(Copy)', 'family-notebook'), 
        'parent_id' => $new_parent_id, 
        'content' => $content,
        'last_modified' => $new_post->post_modified
    ]);
}

function fn_api_get_single_note($request) {
    $id = intval($request['id']);
    $ws = fn_get_note_workspace_id($id);
    if ( ! $ws || ! fn_is_user_authorized_for_workspace( $ws ) ) return fn_forbidden();
    $p = get_post($id);
    $content = json_decode($p->post_content, true);
    if (json_last_error() !== JSON_ERROR_NONE) $content = [[ 'id' => uniqid('blk_'), 'type' => 'rich-text', 'content' => $p->post_content ]];
    
    return rest_ensure_response([
        'id' => $p->ID, 
        'title' => $p->post_title, 
        'content' => $content ?: [],
        'last_modified' => fn_note_version($p) // Tracked for conflict resolution
    ]);
}

function fn_api_delete_note($request) {
    $id = intval($request['id']);
    $ws = fn_get_note_workspace_id($id);
    if ( ! fn_user_can_edit_workspace( $ws ) ) return fn_forbidden();
    // Delete the notes inside a folder too (get_posts defaults to post_type 'post', so name it).
    foreach(get_posts(['post_type' => 'fn_note_page', 'post_parent' => $id, 'post_status' => 'any', 'posts_per_page' => -1]) as $c) wp_delete_post($c->ID, true);
    wp_delete_post($id, true);
    return rest_ensure_response(['deleted' => true]);
}

function fn_api_get_templates($request) {
    $ws_id = intval($request->get_param('workspace_id'));
    if ( $ws_id > 0 && ! fn_is_user_authorized_for_workspace( $ws_id ) ) return fn_forbidden();
    
    $args = [
        'post_type'      => 'fn_template',
        'posts_per_page' => -1,
        'meta_query'     => [
            'relation' => 'OR',
            [ 'key' => '_fn_workspace_id', 'value' => [0, ''], 'compare' => 'IN' ],
            [ 'key' => '_fn_workspace_id', 'compare' => 'NOT EXISTS' ]
        ]
    ];

    if ($ws_id > 0) {
        $args['meta_query'][] = [
            'key'     => '_fn_workspace_id',
            'value'   => $ws_id,
            'compare' => '='
        ];
    }

    $posts = get_posts($args);
    return rest_ensure_response(array_map(fn($p) => ['id' => $p->ID, 'title' => $p->post_title, 'content' => json_decode($p->post_content, true)], $posts));
}

function fn_api_save_template( $request ) {
    $params = $request->get_json_params();
    $clean_content = $params['content'];
    $ws_id = isset($params['workspace_id']) ? intval($params['workspace_id']) : 0; 
    // Workspace templates need edit rights there; global templates are for site admins.
    if ( $ws_id > 0 ? ! fn_user_can_edit_workspace( $ws_id ) : ! current_user_can( 'manage_options' ) ) return fn_forbidden();
    if ( ! is_array( $clean_content ) ) $clean_content = [];

    $clean_blocks = function(&$blocks) {
        foreach ($blocks as &$block) {
            if (isset($block['items'])) {
                foreach ($block['items'] as &$item) $item['completed'] = false;
            }
            if (isset($block['rows'])) {
                foreach ($block['rows'] as &$row) $row['days'] = array_fill(0, 7, false);
            }
        }
    };

    if ( isset($clean_content['tabs']) && is_array($clean_content['tabs']) ) {
        foreach ( $clean_content['tabs'] as &$tab ) {
            if ( isset($tab['blocks']) && is_array($tab['blocks']) ) $clean_blocks($tab['blocks']);
        }
    } else if ( is_array($clean_content) ) {
        $clean_blocks($clean_content); 
    }

    $id = wp_insert_post([
        'post_title'   => sanitize_text_field( $params['title'] ),
        'post_content' => fn_encode_note_content( $clean_content ),
        'post_type'    => 'fn_template',
        'post_status'  => 'publish'
    ]);
    
    update_post_meta($id, '_fn_workspace_id', $ws_id);
    return rest_ensure_response([ 'id' => $id, 'message' => __('Template saved.', 'family-notebook') ]);
}

function fn_api_delete_template($request) {
    $id   = intval($request['id']);
    $post = get_post($id);
    // Only Family Notebook templates, and only by someone who can edit their workspace.
    if ( ! $post || 'fn_template' !== $post->post_type ) return new WP_Error('not_found', __('Template not found.', 'family-notebook'), ['status' => 404]);
    $ws_id = intval(get_post_meta($id, '_fn_workspace_id', true));
    if ( $ws_id > 0 ? ! fn_user_can_edit_workspace( $ws_id ) : ! current_user_can( 'manage_options' ) ) return fn_forbidden();
    wp_delete_post($id, true);
    return rest_ensure_response(['deleted' => true]);
}

function fn_api_export_template($request) {
    $f_id = intval($request['id']);
    
    $ws = fn_get_note_workspace_id($f_id);
    if ( ! $ws || ! fn_is_user_authorized_for_workspace( $ws ) ) return fn_forbidden();

    $notes = get_posts(['post_type' => 'fn_note_page', 'post_parent' => $f_id, 'posts_per_page' => -1]);
    $data = ['template_name' => get_the_title($f_id), 'type' => 'fn_folder_template', 'notes' => []];
    foreach($notes as $n) $data['notes'][] = ['title' => $n->post_title, 'content' => json_decode($n->post_content, true)];
    return rest_ensure_response($data);
}

function fn_api_import_template($request) {
    $p = $request->get_json_params();
    $ws = intval($p['workspace_id'] ?? 0);
    
    if ( ! fn_user_can_edit_workspace( $ws ) ) return fn_forbidden();
    
    $tpl = $p['template_data'] ?? null;
    if ( ! is_array( $tpl ) || empty( $tpl['template_name'] ) ) return new WP_Error('invalid', __('Invalid template file.', 'family-notebook'), ['status' => 400]);
    $tpl['notes'] = is_array( $tpl['notes'] ?? null ) ? $tpl['notes'] : [];
    $f_id = wp_insert_post(['post_title' => sanitize_text_field($tpl['template_name']).' ' . __('(Imported)', 'family-notebook'), 'post_type' => 'fn_note_page', 'post_status' => 'publish']);
    update_post_meta($f_id, '_fn_workspace_id', $ws);
    $items = [['id' => $f_id, 'title' => sanitize_text_field($tpl['template_name']).' ' . __('(Imported)', 'family-notebook'), 'parent_id' => 0]];
    foreach($tpl['notes'] as $n) {
        $nid = wp_insert_post(['post_title' => sanitize_text_field($n['title']), 'post_type' => 'fn_note_page', 'post_status' => 'publish', 'post_parent' => $f_id, 'post_content' => fn_encode_note_content($n['content'] ?? [])]); 
        update_post_meta($nid, '_fn_workspace_id', $ws);
        $items[] = ['id' => $nid, 'title' => sanitize_text_field($n['title']), 'parent_id' => $f_id];
    }
    return rest_ensure_response(['new_items' => $items]);
}

function fn_api_get_workspace_users($request) {
    global $wpdb;
    $ws = intval($request['id']);
    
    if ( ! fn_is_user_authorized_for_workspace( $ws ) ) return fn_forbidden( __('Unauthorized', 'family-notebook') );

    $query = $wpdb->prepare("
        SELECT u.ID as id, u.display_name as name, u.user_email as email, m.app_role
        FROM {$wpdb->prefix}fn_workspace_members m
        INNER JOIN {$wpdb->users} u ON m.user_id = u.ID
        WHERE m.workspace_id = %d
    ", $ws);

    $results = $wpdb->get_results($query, ARRAY_A);
    $data = [];

    if ($results) {
        foreach ($results as $row) {
            $data[] = [
                'id' => (int)$row['id'],
                'name' => $row['name'],
                'email' => $row['email'],
                'is_owner' => ($row['app_role'] === 'owner'),
                'role' => $row['app_role'] 
            ];
        }
    }
    
    return rest_ensure_response($data);
}

function fn_api_add_workspace_user($request) {
    global $wpdb;
    $ws = intval($request['id']);
    
    if ( ! fn_user_can_manage_workspace( $ws ) ) return fn_forbidden( __('Only owners and organizers can invite people.', 'family-notebook') );

    $params = $request->get_json_params();
    $requested_role = isset($params['role']) ? sanitize_text_field($params['role']) : 'viewer';
    if ( ! in_array( $requested_role, fn_allowed_roles(), true ) ) return new WP_Error('invalid', __('Invalid role', 'family-notebook'), ['status' => 400]);
    if ( 'owner' === $requested_role && 'owner' !== fn_get_workspace_role( $ws ) ) return fn_forbidden( __('Only an owner can add another owner.', 'family-notebook') );
    
    $email = sanitize_email($params['email'] ?? '');
    if ( ! is_email( $email ) ) return new WP_Error('invalid', __('Please enter a valid email address.', 'family-notebook'), ['status' => 400]);
    $u = get_user_by('email', $email);
    
    $workspace = $wpdb->get_row($wpdb->prepare("SELECT workspace_name, join_code FROM {$wpdb->prefix}fn_workspaces WHERE id = %d", $ws));
    if (!$workspace) return new WP_Error('404', __('Workspace not found.', 'family-notebook'));
    
    $workspace_name = $workspace->workspace_name;
    $login_url = get_option('fn_app_login_url', site_url());

    add_filter( 'wp_mail_content_type', 'fn_set_html_mail_content_type' );

    if (!$u) {
        $invite_link = add_query_arg('fn_join', $workspace->join_code, $login_url);
        
        $message = "
            <html>
            <body style='font-family: sans-serif; color: #334155;'>
                <h2>" . esc_html__("You've been invited to Family Notebook!", 'family-notebook') . "</h2>
                <p>" . sprintf(esc_html__("Someone has invited you to join the workspace %s.", 'family-notebook'), "<strong>" . esc_html($workspace_name) . "</strong>") . "</p>
                <p>" . esc_html__("To accept this invitation, please create a free account by clicking the link below:", 'family-notebook') . "</p>
                <p><br><a href='" . esc_url($invite_link) . "' style='background:#10b981; color:#fff; padding:10px 20px; text-decoration:none; border-radius:4px; display:inline-block;'>" . esc_html__("Create Account & Join", 'family-notebook') . "</a><br><br></p>
                <p>" . esc_html__("Best regards,", 'family-notebook') . "<br>" . esc_html__("The Family Notebook Team", 'family-notebook') . "</p>
            </body>
            </html>
        ";
        wp_mail($email, sprintf(__("Invitation: Join %s", 'family-notebook'), $workspace_name), $message);
        remove_filter( 'wp_mail_content_type', 'fn_set_html_mail_content_type' );
        
        return rest_ensure_response(['success' => true, 'status' => 'invite_sent_to_new_user']);
    }

    $table_members = $wpdb->prefix . 'fn_workspace_members';
    $existing = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table_members WHERE workspace_id = %d AND user_id = %d", $ws, $u->ID));

    if ($existing == 0) {
        $wpdb->insert($table_members, [
            'workspace_id' => $ws,
            'user_id'      => $u->ID,
            'app_role'     => $requested_role 
        ]);
        
        $message = "
            <html>
            <body style='font-family: sans-serif; color: #334155;'>
                <h2>" . esc_html__("You've been added to a new workspace!", 'family-notebook') . "</h2>
                <p>" . sprintf(esc_html__("Hi %s,", 'family-notebook'), esc_html($u->display_name)) . "</p>
                <p>" . sprintf(esc_html__("You have been granted access to the workspace %s.", 'family-notebook'), "<strong>" . esc_html($workspace_name) . "</strong>") . "</p>
                <p><br><a href='" . esc_url($login_url) . "' style='background:#0284c7; color:#fff; padding:10px 20px; text-decoration:none; border-radius:4px; display:inline-block;'>" . esc_html__("Access Your Workspace", 'family-notebook') . "</a><br><br></p>
            </body>
            </html>
        ";
        wp_mail($email, sprintf(__("Update: Access granted to %s", 'family-notebook'), $workspace_name), $message);
    }
    remove_filter( 'wp_mail_content_type', 'fn_set_html_mail_content_type' );

    return rest_ensure_response(['success' => true, 'status' => 'added_existing_user']);
}

function fn_api_update_workspace_user_role($request) {
    global $wpdb;
    $ws = intval($request['id']);
    $target_user_id = intval($request['user_id']);
    $current_user_id = get_current_user_id();
    
    $params = $request->get_json_params();
    $new_role = sanitize_text_field($params['role']);

    $allowed_roles = ['owner', 'organizer', 'user', 'viewer'];
    if (!in_array($new_role, $allowed_roles)) return new WP_Error('invalid', __('Invalid role', 'family-notebook'), ['status' => 400]);

    $table_members = $wpdb->prefix . 'fn_workspace_members';
    $current_user_role = $wpdb->get_var($wpdb->prepare("SELECT app_role FROM $table_members WHERE workspace_id = %d AND user_id = %d", $ws, $current_user_id));

    if (!in_array($current_user_role, ['owner', 'organizer'])) {
        return new WP_Error('forbidden', __('You do not have permission to change roles.', 'family-notebook'), ['status' => 403]);
    }

    $target_role = fn_get_workspace_role($ws, $target_user_id);
    if (!$target_role) return new WP_Error('not_found', __('That user is not a member of this workspace.', 'family-notebook'), ['status' => 404]);
    // Only owners can grant or take away the owner role.
    if (('owner' === $new_role || 'owner' === $target_role) && 'owner' !== $current_user_role) {
        return new WP_Error('forbidden', __('Only an owner can change owner access.', 'family-notebook'), ['status' => 403]);
    }
    if ('owner' === $target_role && 'owner' !== $new_role && fn_count_workspace_owners($ws) <= 1) {
        return new WP_Error('last_owner', __('A workspace must keep at least one owner.', 'family-notebook'), ['status' => 400]);
    }

    $wpdb->update(
        $table_members,
        ['app_role' => $new_role],
        ['workspace_id' => $ws, 'user_id' => $target_user_id]
    );

    return rest_ensure_response(['success' => true]);
}

function fn_api_update_workspace($request) {
    global $wpdb;
    $ws = intval($request['id']);
    $params = $request->get_json_params();
    
    $current_user_id = get_current_user_id();
    $role = $wpdb->get_var($wpdb->prepare("SELECT app_role FROM {$wpdb->prefix}fn_workspace_members WHERE workspace_id = %d AND user_id = %d", $ws, $current_user_id));
    if ($role !== 'owner') return fn_forbidden( __('Only owners can edit workspaces.', 'family-notebook') );

    $update = [];
    if(isset($params['name'])) $update['workspace_name'] = sanitize_text_field($params['name']);
    if(isset($params['color'])) $update['theme_color'] = sanitize_hex_color($params['color']);

    if(!empty($update)) {
        $wpdb->update($wpdb->prefix . 'fn_workspaces', $update, ['id' => $ws]);
    }
    return rest_ensure_response(['success' => true]);
}

function fn_api_delete_workspace($request) {
    global $wpdb;
    $ws = intval($request['id']);
    
    $current_user_id = get_current_user_id();
    $role = $wpdb->get_var($wpdb->prepare("SELECT app_role FROM {$wpdb->prefix}fn_workspace_members WHERE workspace_id = %d AND user_id = %d", $ws, $current_user_id));
    if ($role !== 'owner') return fn_forbidden( __('Only owners can delete workspaces.', 'family-notebook') );

    $wpdb->delete($wpdb->prefix . 'fn_workspaces', ['id' => $ws]);
    $wpdb->delete($wpdb->prefix . 'fn_workspace_members', ['workspace_id' => $ws]);
    
    $notes = get_posts(['post_type' => ['fn_note_page', 'fn_template'], 'post_status' => 'any', 'meta_key' => '_fn_workspace_id', 'meta_value' => $ws, 'posts_per_page' => -1]);
    foreach($notes as $n) wp_delete_post($n->ID, true);

    return rest_ensure_response(['deleted' => true]);
}

// 7. Admin Panel
add_action( 'admin_menu', 'fn_register_admin_menu' );
function fn_register_admin_menu() {
    add_menu_page(__('Family Notebook Settings', 'family-notebook'), __('Family Notebook', 'family-notebook'), 'manage_options', 'family-notebook', 'fn_render_admin_settings', 'dashicons-book', 30);
}

add_action( 'admin_init', 'fn_register_plugin_settings' );
function fn_register_plugin_settings() {
    register_setting( 'fn_settings_group', 'fn_app_login_url' );
    register_setting( 'fn_settings_group', 'fn_starter_workspace_id' ); 
    register_setting( 'fn_settings_group', 'fn_offline_mode', [ 'type' => 'string', 'sanitize_callback' => function ( $v ) { return $v ? '1' : '0'; }, 'default' => '0' ] );
    register_setting( 'fn_settings_group', 'fn_offline_notice', [ 'type' => 'string', 'sanitize_callback' => 'sanitize_textarea_field', 'default' => '' ] );
}

function fn_render_admin_settings() {
    if ( ! current_user_can( 'manage_options' ) ) return;
    
    global $wpdb;
    $workspaces = $wpdb->get_results("SELECT id, workspace_name FROM {$wpdb->prefix}fn_workspaces ORDER BY workspace_name ASC");
    $starter_ws = get_option('fn_starter_workspace_id', 0);
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('Family Notebook Administration', 'family-notebook'); ?></h1>
        <p><?php esc_html_e('Global settings management for the Family Notebook application.', 'family-notebook'); ?></p>
        
        <form method="post" action="options.php">
            <?php 
                settings_fields( 'fn_settings_group' ); 
                do_settings_sections( 'fn_settings_group' ); 
            ?>
            <table class="form-table">
                <tr valign="top">
                    <th scope="row"><?php esc_html_e('App Login URL', 'family-notebook'); ?></th>
                    <td>
                        <input type="url" name="fn_app_login_url" value="<?php echo esc_attr( get_option('fn_app_login_url', site_url()) ); ?>" style="width: 100%; max-width: 400px;" />
                        <p class="description"><?php echo sprintf(esc_html__('The URL where your %s shortcode is located.', 'family-notebook'), '<code>[family_notebook_app]</code>'); ?></p>
                    </td>
                </tr>
                <tr valign="top">
                    <th scope="row"><?php esc_html_e('Starter Kit Workspace', 'family-notebook'); ?></th>
                    <td>
                        <select name="fn_starter_workspace_id" style="width: 100%; max-width: 400px;">
                            <option value="0"><?php esc_html_e('-- None (Start Empty) --', 'family-notebook'); ?></option>
                            <?php foreach($workspaces as $ws): ?>
                                <option value="<?php echo esc_attr($ws->id); ?>" <?php selected($starter_ws, $ws->id); ?>>
                                    <?php echo esc_html($ws->workspace_name); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <p class="description"><?php esc_html_e('Select a master workspace. Whenever a new workspace is created, it will automatically clone all folders and notes from this workspace as a starter kit.', 'family-notebook'); ?></p>
                    </td>
                </tr>
                <tr valign="top">
                    <th scope="row"><?php esc_html_e('Offline Use', 'family-notebook'); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="fn_offline_mode" value="1" <?php checked( fn_offline_enabled() ); ?> />
                            <?php esc_html_e('Let people use the app without a connection', 'family-notebook'); ?>
                        </label>
                        <p class="description"><?php esc_html_e('Each person can then turn on offline use per device. The app and their notebooks are stored on that device, so it opens quickly on a weak signal and keeps working with none. Edits made offline sync when the connection returns, combined with any changes made meanwhile. The local copy is deleted when they log out or turn it off. Turning this setting off removes the local copy from each device the next time the app opens.', 'family-notebook'); ?></p>
                    </td>
                </tr>
                <tr valign="top">
                    <th scope="row"><?php esc_html_e('Offline Notice', 'family-notebook'); ?></th>
                    <td>
                        <textarea name="fn_offline_notice" rows="3" style="width: 100%; max-width: 400px;" placeholder="<?php echo esc_attr( fn_offline_default_notice() ); ?>"><?php echo esc_textarea( get_option( 'fn_offline_notice', '' ) ); ?></textarea>
                        <p class="description"><?php esc_html_e('Shown before someone turns on offline use, telling them their data will be stored locally on the device. Leave empty for the default text shown above.', 'family-notebook'); ?></p>
                    </td>
                </tr>
            </table>
            
            <?php submit_button(); ?>
        </form>
        <hr style="margin: 40px 0;">

        <h2><?php esc_html_e('Data Management & Backups', 'family-notebook'); ?></h2>
        <p><?php echo sprintf(esc_html__('Use these tools to backup your Family Notebook data or migrate it to a completely different WordPress website. %s', 'family-notebook'), '<em>' . esc_html__('Note: Standard WordPress migration plugins (like UpdraftPlus) will already include this data automatically.', 'family-notebook') . '</em>'); ?></p>
        
        <?php if (isset($_GET['import']) && $_GET['import'] === 'success'): ?>
            <div class="notice notice-success is-dismissible"><p><strong><?php esc_html_e('Success!', 'family-notebook'); ?></strong> <?php esc_html_e('App data successfully imported. You are now the Owner of all imported workspaces.', 'family-notebook'); ?></p></div>
        <?php endif; ?>

        <table class="form-table">
            <tr valign="top">
                <th scope="row"><?php esc_html_e('Export Backup', 'family-notebook'); ?></th>
                <td>
                    <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
                        <input type="hidden" name="action" value="fn_export_app_data">
                        <?php wp_nonce_field('fn_export_nonce'); ?>
                        
                        <p style="margin-bottom: 10px;"><strong><?php esc_html_e('Select Workspaces to Export:', 'family-notebook'); ?></strong></p>
                        
                        <label style="display:block; margin-bottom:5px;">
                            <input type="checkbox" id="fn_export_all" checked> 
                            <em><?php esc_html_e('Select All', 'family-notebook'); ?></em>
                        </label>
                        
                        <div id="fn_export_checklist" style="margin-left: 20px; margin-bottom: 15px; max-height: 150px; overflow-y: auto; border: 1px solid #e2e8f0; padding: 10px; border-radius: 4px; background: #fff; max-width: 400px;">
                            <?php foreach($workspaces as $ws): ?>
                                <label style="display:block; margin-bottom: 4px;">
                                    <input type="checkbox" name="fn_export_workspaces[]" value="<?php echo esc_attr($ws->id); ?>" class="fn-ws-checkbox" checked>
                                    <?php echo esc_html($ws->workspace_name); ?>
                                </label>
                            <?php endforeach; ?>
                        </div>

                        <script>
                            document.getElementById('fn_export_all').addEventListener('change', function(e) {
                                const checkboxes = document.querySelectorAll('.fn-ws-checkbox');
                                checkboxes.forEach(cb => cb.checked = e.target.checked);
                            });
                            document.querySelectorAll('.fn-ws-checkbox').forEach(cb => {
                                cb.addEventListener('change', function() {
                                    const allChecked = document.querySelectorAll('.fn-ws-checkbox:checked').length === document.querySelectorAll('.fn-ws-checkbox').length;
                                    document.getElementById('fn_export_all').checked = allChecked;
                                });
                            });
                        </script>

                        <button type="submit" class="button button-primary" style="background: #10b981; border-color: #059669;">
                            <?php esc_html_e('Download Backup (.json)', 'family-notebook'); ?>
                        </button>
                        <p class="description"><?php esc_html_e('Downloads a backup of the selected Workspaces, including their Folders, Notes, and Templates.', 'family-notebook'); ?></p>
                    </form>
                    </td>
            </tr>
            <tr valign="top">
                <th scope="row"><?php esc_html_e('Import Data', 'family-notebook'); ?></th>
                <td>
                    <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" enctype="multipart/form-data" onsubmit="return confirm('<?php echo esc_js(__('WARNING: Are you sure you want to import this data? It will add new workspaces to your database.', 'family-notebook')); ?>');">
                        <input type="hidden" name="action" value="fn_import_app_data">
                        <?php wp_nonce_field('fn_import_nonce'); ?>
                        
                        <input type="file" name="fn_import_file" accept=".json" required />
                        <button type="submit" class="button button-secondary"><?php esc_html_e('Upload & Import', 'family-notebook'); ?></button>
                        <p class="description"><?php echo sprintf(esc_html__('Select a .json file previously generated by the Export tool. %s Because user accounts cannot be safely migrated between different websites, you (the current Administrator) will be assigned as the Owner of all imported workspaces. You will need to re-invite your members.', 'family-notebook'), '<strong>' . esc_html__('Important:', 'family-notebook') . '</strong>'); ?></p>
                    </form>
                    </td>
            </tr>
        </table>
        <hr style="margin: 40px 0;">
        <h2><?php esc_html_e('Emergency Workspace Reassignment', 'family-notebook'); ?></h2>
        <p><?php esc_html_e('If an owner is deleted from your WordPress site, use this tool to assign a workspace to a new user account.', 'family-notebook'); ?></p>
        
        <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
            <input type="hidden" name="action" value="fn_reassign_workspace">
            <?php wp_nonce_field('fn_reassign_nonce'); ?>
            <table class="form-table">
                <tr valign="top">
                    <th scope="row"><?php esc_html_e('Select Workspace', 'family-notebook'); ?></th>
                    <td>
                        <select name="fn_workspace_id" style="width: 100%; max-width: 400px;" required>
                            <?php foreach($workspaces as $ws): ?>
                                <option value="<?php echo esc_attr($ws->id); ?>"><?php echo esc_html($ws->workspace_name); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                </tr>
                <tr valign="top">
                    <th scope="row"><?php esc_html_e('New Owner Email', 'family-notebook'); ?></th>
                    <td>
                        <input type="email" name="fn_new_owner_email" required style="width: 100%; max-width: 400px;" placeholder="user@domain.com" />
                    </td>
                </tr>
            </table>
            <?php submit_button(__('Assign New Owner', 'family-notebook'), 'secondary'); ?>
        </form>
        </div>
    <?php
}

add_action('init', 'fn_capture_join_code');
function fn_capture_join_code() {
    if (isset($_GET['fn_join']) && !empty($_GET['fn_join'])) {
        setcookie('fn_pending_join_code', sanitize_text_field($_GET['fn_join']), time() + 3600, COOKIEPATH, COOKIE_DOMAIN);
    }
}

add_action('wp_login', 'fn_process_pending_join_code', 10, 2);
function fn_process_pending_join_code($user_login, $user) {
    if (isset($_COOKIE['fn_pending_join_code'])) {
        global $wpdb;
        $join_code = sanitize_text_field($_COOKIE['fn_pending_join_code']);
        $workspace_id = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}fn_workspaces WHERE join_code = %s", $join_code));
        
        if ($workspace_id) {
            $table_members = $wpdb->prefix . 'fn_workspace_members';
            $existing = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table_members WHERE workspace_id = %d AND user_id = %d", $workspace_id, $user->ID));
            
            if ($existing == 0) {
                $wpdb->insert($table_members, [
                    'workspace_id' => $workspace_id,
                    'user_id'      => $user->ID,
                    'app_role'     => 'viewer'
                ]);
            }
        }
        setcookie('fn_pending_join_code', '', time() - 3600, COOKIEPATH, COOKIE_DOMAIN);
    }
}

add_action('parse_request', 'fn_serve_pwa_assets');
function fn_serve_pwa_assets() {
    $request_uri = $_SERVER['REQUEST_URI'] ?? '';

    if (strpos($request_uri, 'fn-manifest.json') !== false) {
        header('Content-Type: application/json');
        $app_url = get_option('fn_app_login_url', site_url());
        $app_path = parse_url($app_url, PHP_URL_PATH);
        if (!$app_path) $app_path = '/';

        echo wp_json_encode([
            "id" => "family-notebook-app-v1", 
            "name" => "Family Notebook",
            "short_name" => "Notebook",
            "start_url" => $app_url,         
            "scope" => $app_path,            
            "display" => "standalone",
            "background_color" => "#f1f5f9",
            "theme_color" => "#0f172a",
            "icons" => [
                [ "src" => FN_PLUGIN_URL . "assets/icon-192.png", "sizes" => "192x192", "type" => "image/png" ],
                [ "src" => FN_PLUGIN_URL . "assets/icon-512.png", "sizes" => "512x512", "type" => "image/png" ]
            ]
        ]);
        exit;
    }

    if (strpos($request_uri, 'fn-sw.js') !== false) {
        header('Content-Type: application/javascript');
        header('Service-Worker-Allowed: /'); 
        header('Cache-Control: no-cache');
        echo fn_service_worker_js();
        exit;
    }
}

/**
 * Offline use (admin setting fn_offline_mode; each person opts in per device).
 */
function fn_offline_enabled() {
    return '1' === get_option( 'fn_offline_mode', '0' );
}

function fn_offline_default_notice() {
    return __( 'Your notebooks will be stored locally on this device so they open quickly and keep working without a connection. Changes you make offline sync when you are back online. Only turn this on for a device you trust.', 'family-notebook' );
}

function fn_offline_notice() {
    $notice = trim( (string) get_option( 'fn_offline_notice', '' ) );
    return '' !== $notice ? $notice : fn_offline_default_notice();
}

/**
 * The service worker. With offline use on, it answers the app page and its
 * scripts/styles from the copy the app stored on the device (fn-shell-* cache)
 * when the network is down or slow. With it off, it deletes any stored copy.
 */
function fn_service_worker_js() {
    $offline = fn_offline_enabled() ? 'true' : 'false';
    return <<<JS
const FN_OFFLINE = {$offline};
const NAV_WAIT_MS = 4000;

async function fnShellCaches() {
    return (await caches.keys()).filter((n) => n.indexOf('fn-shell-') === 0);
}

async function fnWipe() {
    await Promise.all((await fnShellCaches()).map((n) => caches.delete(n)));
    if (self.indexedDB && indexedDB.databases) {
        const dbs = await indexedDB.databases();
        dbs.filter((d) => d.name && d.name.indexOf('fn-offline-') === 0).forEach((d) => indexedDB.deleteDatabase(d.name));
    }
}

// Put into a stored copy only while it still exists (a logout may have just wiped it).
async function fnRefresh(name, key, res) {
    if (await caches.has(name)) await (await caches.open(name)).put(key, res);
}

async function fnFromShell(request) {
    for (const name of await fnShellCaches()) {
        const hit = await (await caches.open(name)).match(request, { ignoreVary: true });
        if (hit) return { hit, name };
    }
    return null;
}

self.addEventListener('install', () => { self.skipWaiting(); });
self.addEventListener('activate', (e) => {
    e.waitUntil((FN_OFFLINE ? Promise.resolve() : fnWipe()).then(() => clients.claim()));
});

self.addEventListener('fetch', (e) => {
    if (!FN_OFFLINE) return;
    const req = e.request;
    if (req.method !== 'GET') return;
    const url = new URL(req.url);
    if (url.origin !== self.location.origin) return;

    if (req.mode === 'navigate') {
        e.respondWith((async () => {
            const network = fetch(req);
            const stored = await fnFromShell(req);
            if (!stored) return network;
            // Network first; a missing or slow network gets the stored copy.
            const timeout = new Promise((resolve) => setTimeout(() => resolve(null), NAV_WAIT_MS));
            try {
                const res = await Promise.race([network, timeout]);
                if (res) {
                    if (res.headers.get('X-FN-Offline') === 'wipe') await fnWipe();
                    else if (res.ok && !res.redirected && res.type === 'basic') fnRefresh(stored.name, req.url, res.clone());
                    return res;
                }
                network.then((r) => {
                    if (r.ok && !r.redirected && r.type === 'basic' && r.headers.get('X-FN-Offline') !== 'wipe') return fnRefresh(stored.name, req.url, r);
                }).catch(() => {});
            } catch (err) { /* offline */ }
            return stored.hit;
        })());
        return;
    }

    if (url.pathname.indexOf('/wp-content/') !== -1 || url.pathname.indexOf('/wp-includes/') !== -1) {
        e.respondWith((async () => {
            const stored = await fnFromShell(req);
            if (!stored) return fetch(req);
            // Versioned files: the stored copy is good. Refresh it in the background.
            e.waitUntil(fetch(req).then((r) => { if (r.ok) return fnRefresh(stored.name, req, r); }).catch(() => {}));
            return stored.hit;
        })());
    }
});
JS;
}

// The app page tells the service worker to drop the stored copy when nobody is signed in.
add_action( 'template_redirect', 'fn_offline_page_header' );
function fn_offline_page_header() {
    global $post;
    if ( is_singular() && is_a( $post, 'WP_Post' ) && has_shortcode( $post->post_content, 'family_notebook_app' ) ) {
        header( 'X-FN-Offline: ' . ( is_user_logged_in() ? 'ok' : 'wipe' ) );
    }
}

// Logging out wipes this browser's offline copy on the next page it shows.
add_action( 'wp_logout', 'fn_offline_flag_logout' );
function fn_offline_flag_logout() {
    if ( ! headers_sent() ) {
        setcookie( 'fn_offline_wipe', '1', time() + DAY_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), false );
    }
}

add_action( 'wp_footer', 'fn_offline_wipe_script', 1 );
add_action( 'login_footer', 'fn_offline_wipe_script', 1 );
add_action( 'admin_footer', 'fn_offline_wipe_script', 1 );
function fn_offline_wipe_script() {
    if ( empty( $_COOKIE['fn_offline_wipe'] ) || is_user_logged_in() ) return;
    $path = wp_json_encode( COOKIEPATH ? COOKIEPATH : '/' );
    ?>
    <script>
    (function () {
        function wipe() { try {
            if (window.caches) caches.keys().then(function (names) { names.forEach(function (n) { if (n.indexOf('fn-shell-') === 0) caches.delete(n); }); });
            if (window.indexedDB && indexedDB.databases) indexedDB.databases().then(function (dbs) { dbs.forEach(function (d) { if (d.name && d.name.indexOf('fn-offline-') === 0) indexedDB.deleteDatabase(d.name); }); });
            Object.keys(localStorage).forEach(function (k) { if (k.indexOf('fn-offline-prefetched-') === 0) localStorage.removeItem(k); });
        } catch (e) {} }
        wipe();
        setTimeout(wipe, 3000); // again, after any background refresh still in flight
        document.cookie = 'fn_offline_wipe=; Max-Age=0; path=' + <?php echo $path; ?>;
    })();
    </script>
    <?php
}
add_action('admin_post_fn_reassign_workspace', 'fn_reassign_workspace');
function fn_reassign_workspace() {
    if (!current_user_can('manage_options')) wp_die(__('Unauthorized', 'family-notebook'));
    check_admin_referer('fn_reassign_nonce');

    global $wpdb;
    $ws_id = intval($_POST['fn_workspace_id']);
    $email = sanitize_email($_POST['fn_new_owner_email']);
    $user = get_user_by('email', $email);

    if (!$user) wp_die(__('User not found with that email.', 'family-notebook'));

    $table = $wpdb->prefix . 'fn_workspace_members';
    $existing = $wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE workspace_id = %d AND user_id = %d", $ws_id, $user->ID));

    if ($existing) {
        $wpdb->update($table, ['app_role' => 'owner'], ['id' => $existing]);
    } else {
        $wpdb->insert($table, ['workspace_id' => $ws_id, 'user_id' => $user->ID, 'app_role' => 'owner']);
    }

    wp_redirect(admin_url('admin.php?page=family-notebook&message=reassigned')); exit;
}

add_action('wp_head', 'fn_inject_pwa_meta_tags');
function fn_inject_pwa_meta_tags() {
    global $post;
    if ( is_a( $post, 'WP_Post' ) && has_shortcode( $post->post_content, 'family_notebook_app' ) ) {
        $icon_url = FN_PLUGIN_URL . 'assets/icon-192.png';
        echo "\n";
        echo '<link rel="apple-touch-icon" href="' . esc_url($icon_url) . '">' . "\n";
        echo '<meta name="apple-mobile-web-app-capable" content="yes">' . "\n";
        echo '<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">' . "\n";
        echo '<meta name="apple-mobile-web-app-title" content="Notebook">' . "\n";
    }
}

/**
 * ==============================================================================
 * GITHUB AUTOMATIC UPDATER
 * ==============================================================================
 */

// Define your GitHub repository (Format: username/repository-name)
define( 'FN_GITHUB_REPO', 'qrussell/family-notebook' );

/**
 * 1. Check GitHub for new releases
 */
add_filter( 'pre_set_site_transient_update_plugins', 'fn_check_for_github_updates' );
function fn_check_for_github_updates( $transient ) {
    if ( ! is_object( $transient ) ) {
        return $transient;
    }

    $plugin_slug = plugin_basename( __FILE__ );
    // WordPress only fills "checked" after wordpress.org answers. If that
    // request fails (firewall, outage), still check GitHub using our own header.
    if ( ! empty( $transient->checked[ $plugin_slug ] ) ) {
        $current_version = $transient->checked[ $plugin_slug ];
    } else {
        $header = get_file_data( __FILE__, array( 'Version' => 'Version' ) );
        $current_version = $header['Version'];
    }

    // Query the GitHub API for the latest release
    $github_api_url = 'https://api.github.com/repos/' . FN_GITHUB_REPO . '/releases/latest';
    $response = wp_remote_get( $github_api_url, array(
        'headers' => array(
            'Accept' => 'application/vnd.github.v3+json',
            'User-Agent' => 'WordPress/' . get_bloginfo( 'version' ) . '; ' . home_url()
        )
    ) );

    if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
        $GLOBALS['fn_github_update_check_failed'] = true;
        return $transient;
    }

    $release_data = json_decode( wp_remote_retrieve_body( $response ) );

    if ( ! empty( $release_data ) && ! empty( $release_data->tag_name ) ) {
        // Remove the 'v' from the tag name if present (e.g., 'v1.1.2' becomes '1.1.2')
        $latest_version = ltrim( $release_data->tag_name, 'v' );

        // If the GitHub version is higher than our current installed version...
        if ( version_compare( $current_version, $latest_version, '<' ) ) {
            $plugin_info = new stdClass();
            $plugin_info->slug = current( explode( '/', $plugin_slug ) );
            $plugin_info->plugin = $plugin_slug;
            $plugin_info->new_version = $latest_version;
            $plugin_info->url = $release_data->html_url;

            // CRITICAL: Look for an attached .zip file in the release assets
            if ( ! empty( $release_data->assets ) && isset( $release_data->assets[0]->browser_download_url ) ) {
                $plugin_info->package = $release_data->assets[0]->browser_download_url;
            } else {
                // Fallback to the raw source code zip (Not recommended if you use React/build folders)
                $plugin_info->package = $release_data->zipball_url;
            }

            $transient->response[$plugin_slug] = $plugin_info;
        }
    }

    return $transient;
}

/**
 * 2. Populate the "View version details" modal with GitHub Release Notes
 */
add_filter( 'plugins_api', 'fn_github_plugin_info', 20, 3 );
function fn_github_plugin_info( $res, $action, $args ) {
    // Leave every other plugins_api request (and other plugins' answers) untouched.
    if ( 'plugin_information' !== $action ) {
        return $res;
    }

    $plugin_slug = current( explode( '/', plugin_basename( __FILE__ ) ) );

    if ( $plugin_slug !== $args->slug ) {
        return $res;
    }

    $github_api_url = 'https://api.github.com/repos/' . FN_GITHUB_REPO . '/releases/latest';
    $response = wp_remote_get( $github_api_url, array(
        'headers' => array(
            'Accept' => 'application/vnd.github.v3+json',
            'User-Agent' => 'WordPress/' . get_bloginfo( 'version' ) . '; ' . home_url()
        )
    ) );

    if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
        return $res;
    }

    $release_data = json_decode( wp_remote_retrieve_body( $response ) );

    $res = new stdClass();
    $res->name = 'Family Notebook';
    $res->slug = $plugin_slug;
    $res->version = ltrim( $release_data->tag_name, 'v' );
    $res->author = 'qrussell';
    $res->homepage = $release_data->html_url;
    
    // Use the markdown text from your GitHub Release as the changelog!
    $res->sections = array(
        'description' => 'The private, centralized notebook for your family.',
        'changelog' => '<h3>Release Notes (' . $res->version . ')</h3><p>' . nl2br( esc_html( $release_data->body ) ) . '</p>'
    );

    return $res;
}

/**
 * 3. "Check for updates" link on the Plugins page row.
 *
 * WordPress only asks GitHub every 12 hours, so this link lets an admin ask
 * right away. It clears WordPress's cached update data, runs the check, and
 * comes back to the Plugins page with a notice saying what it found.
 */
add_filter( 'plugin_row_meta', 'fn_plugin_row_check_link', 10, 2 );
function fn_plugin_row_check_link( $links, $file ) {
    if ( plugin_basename( __FILE__ ) !== $file || ! current_user_can( 'update_plugins' ) ) {
        return $links;
    }
    $url = wp_nonce_url( self_admin_url( 'plugins.php?fn_check_for_updates=1' ), 'fn_check_for_updates' );
    $links[] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Check for updates', 'family-notebook' ) . '</a>';
    return $links;
}

add_action( 'admin_init', 'fn_handle_check_for_updates' );
function fn_handle_check_for_updates() {
    if ( empty( $_GET['fn_check_for_updates'] ) ) {
        return;
    }
    if ( ! current_user_can( 'update_plugins' ) ) {
        wp_die( esc_html__( 'Sorry, you are not allowed to update plugins.', 'family-notebook' ), 403 );
    }
    check_admin_referer( 'fn_check_for_updates' );

    $GLOBALS['fn_github_update_check_failed'] = false;
    delete_site_transient( 'update_plugins' );
    wp_update_plugins();

    $basename = plugin_basename( __FILE__ );
    $updates  = get_site_transient( 'update_plugins' );
    if ( ! empty( $GLOBALS['fn_github_update_check_failed'] ) ) {
        $result = 'error';
    } elseif ( is_object( $updates ) && isset( $updates->response[ $basename ] ) ) {
        $result = 'update';
    } else {
        $result = 'none';
    }

    wp_safe_redirect( add_query_arg( 'fn_update_check', $result, self_admin_url( 'plugins.php' ) ) );
    exit;
}

add_action( 'admin_notices', 'fn_check_for_updates_notice' );
add_action( 'network_admin_notices', 'fn_check_for_updates_notice' );
function fn_check_for_updates_notice() {
    if ( empty( $_GET['fn_update_check'] ) || ! current_user_can( 'update_plugins' ) ) {
        return;
    }
    $result = sanitize_key( wp_unslash( $_GET['fn_update_check'] ) );
    if ( 'update' === $result ) {
        $updates = get_site_transient( 'update_plugins' );
        $basename = plugin_basename( __FILE__ );
        $version = isset( $updates->response[ $basename ]->new_version ) ? $updates->response[ $basename ]->new_version : '';
        /* translators: %s: new version number */
        $message = sprintf( __( 'Family Notebook %s is available. Use "update now" below.', 'family-notebook' ), $version );
        $class = 'notice-warning';
    } elseif ( 'none' === $result ) {
        $data = get_file_data( __FILE__, array( 'Version' => 'Version' ) );
        /* translators: %s: installed version number */
        $message = sprintf( __( 'Family Notebook is up to date (version %s).', 'family-notebook' ), $data['Version'] );
        $class = 'notice-success';
    } elseif ( 'error' === $result ) {
        $message = __( 'Family Notebook could not reach GitHub to check for updates. Please try again later.', 'family-notebook' );
        $class = 'notice-error';
    } else {
        return;
    }
    echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
}

add_shortcode( 'family_notebook_app', 'fn_render_app_shortcode' );
function fn_render_app_shortcode() {
    
    $standalone_css = '
    <style>
        .fn-native-app-header { display: none; }

        @media (display-mode: standalone) {
            header:not(.fn-appbar), footer, #main-header, #top-header, #main-footer, 
            .et-l-header, .et-l-footer, .site-header, .site-footer {
                display: none !important;
            }
            html, body, #page-container, #et-main-area, #main-content, 
            .et_pb_section, .et_pb_row, .et_pb_column, .entry-content {
                padding: 0 !important; margin: 0 !important; max-width: 100% !important; width: 100% !important; background-color: #f1f5f9 !important;
            }
            .fn-native-app-header {
                display: flex !important; align-items: center; justify-content: center; background-color: #0f172a; color: #ffffff;
                padding: 15px 20px; padding-top: max(15px, env(safe-area-inset-top)); box-shadow: 0 2px 4px rgba(0,0,0,0.1);
                position: sticky; top: 0; z-index: 999999;
            }
        }

        body.fn-is-standalone header:not(.fn-appbar), body.fn-is-standalone footer, 
        body.fn-is-standalone #main-header, body.fn-is-standalone #top-header, 
        body.fn-is-standalone #main-footer, body.fn-is-standalone .et-l-header, 
        body.fn-is-standalone .et-l-footer, body.fn-is-standalone .site-header, 
        body.fn-is-standalone .site-footer {
            display: none !important;
        }
        
        body.fn-is-standalone #page-container, body.fn-is-standalone #et-main-area, 
        body.fn-is-standalone #main-content, body.fn-is-standalone .et_pb_section, 
        body.fn-is-standalone .et_pb_row, body.fn-is-standalone .et_pb_column, 
        body.fn-is-standalone .entry-content {
            padding: 0 !important; margin: 0 !important; max-width: 100% !important; width: 100% !important; background-color: #f1f5f9 !important;
        }

        body.fn-is-standalone .fn-native-app-header {
            display: flex !important; align-items: center; justify-content: center; background-color: #0f172a; color: #ffffff;
            padding: 15px 20px; padding-top: max(15px, env(safe-area-inset-top)); box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            position: sticky; top: 0; z-index: 999999;
        }
        
        .fn-native-app-header h1 {
            margin: 0 !important; font-size: 20px !important; font-weight: bold !important; color: #ffffff !important; letter-spacing: 0.5px; padding: 0 !important; line-height: 1 !important;
        }
    </style>';

    if ( ! is_user_logged_in() ) {
        ob_start();
        echo $standalone_css; 
        ?>
        <div style="max-width: 400px; margin: 40px auto; padding: 30px; background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.1); font-family: sans-serif;">
            <h2 style="text-align: center; color: #1e293b; margin-top: 0; margin-bottom: 25px;"><?php esc_html_e('Family Notebook', 'family-notebook'); ?></h2>
            
            <?php 
            if ( shortcode_exists( 'nextend_social_login' ) ) {
                echo '<div style="display: flex; justify-content: center; margin-bottom: 25px;">' . do_shortcode( '[nextend_social_login provider="google"]' ) . '</div>';
                echo '<div style="display: flex; align-items: center; text-align: center; color: #94a3b8; font-size: 14px; margin-bottom: 20px;">
                        <div style="flex: 1; border-bottom: 1px solid #e2e8f0;"></div>
                        <span style="padding: 0 10px;">' . esc_html__('or login with email', 'family-notebook') . '</span>
                        <div style="flex: 1; border-bottom: 1px solid #e2e8f0;"></div>
                      </div>';
            }
            ?>

            <form name="loginform" id="loginform" action="<?php echo esc_url( site_url( 'wp-login.php', 'login_post' ) ); ?>" method="post">
                <p style="margin-bottom: 15px;">
                    <label for="user_login" style="display: block; font-size: 14px; color: #475569; margin-bottom: 5px; font-weight: bold;"><?php esc_html_e('Email or Username', 'family-notebook'); ?></label>
                    <input type="text" name="log" id="user_login" value="" style="width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 4px; box-sizing: border-box; font-size: 16px;" required />
                </p>
                <p style="margin-bottom: 20px;">
                    <label for="user_pass" style="display: block; font-size: 14px; color: #475569; margin-bottom: 5px; font-weight: bold;"><?php esc_html_e('Password', 'family-notebook'); ?></label>
                    <input type="password" name="pwd" id="user_pass" value="" style="width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 4px; box-sizing: border-box; font-size: 16px;" required />
                </p>
                <p style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                    <label style="font-size: 14px; color: #475569; cursor: pointer;">
                        <input name="rememberme" type="checkbox" id="rememberme" value="forever" style="margin-right: 5px;" /> <?php esc_html_e('Remember Me', 'family-notebook'); ?>
                    </label>
                    <a href="<?php echo esc_url( wp_lostpassword_url() ); ?>" style="font-size: 14px; color: #0284c7; text-decoration: none;"><?php esc_html_e('Forgot Password?', 'family-notebook'); ?></a>
                </p>
                <p style="margin: 0;">
                    <input type="submit" name="wp-submit" id="wp-submit" value="<?php esc_attr_e('Log In', 'family-notebook'); ?>" style="width: 100%; background-color: #0f172a; color: white; border: none; padding: 12px; border-radius: 4px; font-weight: bold; cursor: pointer; font-size: 16px;" />
                    <input type="hidden" name="redirect_to" value="<?php echo esc_url( get_permalink() ); ?>" />
                </p>
            </form>
        </div>
        <?php
        return ob_get_clean();
    }
    
    return $standalone_css . '
        <div class="fn-native-app-header">
            <h1>' . esc_html__('Family Notebook', 'family-notebook') . '</h1>
        </div>
        <div id="family-notebook-root">' . esc_html__('Loading...', 'family-notebook') . '</div>
    ';
}

register_activation_hook( __FILE__, 'fn_plugin_activation' );
function fn_plugin_activation() {
    fn_create_custom_tables();
    fn_install_bundled_starter_kit();
}

function fn_install_bundled_starter_kit() {
    global $wpdb;
    $existing_starter = get_option('fn_starter_workspace_id', 0);
    if ($existing_starter > 0) return;

    $json_path = FN_PLUGIN_DIR . 'starter-kit.json';
    if (!file_exists($json_path)) $json_path = FN_PLUGIN_DIR . 'assets/starter-kit.json';
    if (!file_exists($json_path)) return;

    $json_data = file_get_contents($json_path);
    $data = json_decode($json_data, true);

    if (!$data || empty($data['workspaces'])) return;

    $admin_users = get_users(['role' => 'administrator', 'number' => 1]);
    $owner_id = !empty($admin_users) ? $admin_users[0]->ID : 1;

    $workspace_map = []; 
    $note_map = []; 
    $notes_to_relink = [];

    $ws = $data['workspaces'][0];
    
    $wpdb->insert($wpdb->prefix . 'fn_workspaces', [
        'workspace_name' => sanitize_text_field($ws['workspace_name']),
        'theme_color'    => sanitize_text_field($ws['theme_color']),
        'join_code'      => fn_generate_join_code(),
        'created_by'     => $owner_id
    ]);
    
    $new_ws_id = $wpdb->insert_id;
    $workspace_map[$ws['id']] = $new_ws_id;

    $wpdb->insert($wpdb->prefix . 'fn_workspace_members', [
        'workspace_id' => $new_ws_id, 
        'user_id'      => $owner_id, 
        'app_role'     => 'owner'
    ]);

    update_option('fn_starter_workspace_id', $new_ws_id);

    if (!empty($data['templates'])) {
        foreach ($data['templates'] as $t) {
            if ($t['workspace_id'] == $ws['id'] || $t['workspace_id'] == 0) {
                $new_template_id = wp_insert_post([
                    'post_title'   => sanitize_text_field($t['title']), 
                    'post_content' => fn_encode_note_content($t['content']), 
                    'post_type'    => 'fn_template', 
                    'post_status'  => 'publish'
                ]);
                update_post_meta($new_template_id, '_fn_workspace_id', $new_ws_id);
            }
        }
    }

    if (!empty($data['notes'])) {
        foreach ($data['notes'] as $n) {
            if ($n['workspace_id'] == $ws['id']) {
                $new_note_id = wp_insert_post([
                    'post_title'   => sanitize_text_field($n['title']), 
                    'post_content' => fn_encode_note_content($n['content']), 
                    'post_type'    => 'fn_note_page', 
                    'post_status'  => 'publish', 
                    'post_parent'  => 0 
                ]);
                $note_map[$n['old_id']] = $new_note_id;
                update_post_meta($new_note_id, '_fn_workspace_id', $new_ws_id);
                
                if ($n['parent_id'] > 0) {
                    $notes_to_relink[$new_note_id] = $n['parent_id'];
                }
            }
        }
    }

    foreach ($notes_to_relink as $new_child_id => $old_parent_id) {
        if (isset($note_map[$old_parent_id])) {
            wp_update_post(['ID' => $new_child_id, 'post_parent' => $note_map[$old_parent_id]]);
        }
    }
}
function fn_create_custom_tables() {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    
    $charset_collate = $wpdb->get_charset_collate();

    dbDelta("CREATE TABLE {$wpdb->prefix}fn_workspaces (id bigint(20) NOT NULL AUTO_INCREMENT, workspace_name varchar(255) NOT NULL, theme_color varchar(7) NOT NULL, join_code varchar(12) NOT NULL, created_by bigint(20) NOT NULL, PRIMARY KEY (id)) $charset_collate;");
    dbDelta("CREATE TABLE {$wpdb->prefix}fn_workspace_members (id bigint(20) NOT NULL AUTO_INCREMENT, workspace_id bigint(20) NOT NULL, user_id bigint(20) NOT NULL, app_role varchar(50) NOT NULL, PRIMARY KEY (id)) $charset_collate;");
}

add_action('admin_post_fn_export_app_data', 'fn_export_app_data');
function fn_export_app_data() {
    if (!current_user_can('manage_options')) wp_die(__('Unauthorized', 'family-notebook'));
    check_admin_referer('fn_export_nonce'); 

    global $wpdb;

    $selected_ws = isset($_POST['fn_export_workspaces']) ? array_map('intval', $_POST['fn_export_workspaces']) : [];
    
    if (empty($selected_ws)) wp_die(__('Please select at least one workspace to export.', 'family-notebook'));

    $ws_placeholders = implode(',', array_fill(0, count($selected_ws), '%d'));

    $data = [
        'version' => '1.0.0',
        'export_date' => current_time('mysql'),
        'workspaces' => $wpdb->get_results($wpdb->prepare("SELECT id, workspace_name, theme_color, join_code FROM {$wpdb->prefix}fn_workspaces WHERE id IN ($ws_placeholders)", ...$selected_ws), ARRAY_A),
        'members' => $wpdb->get_results($wpdb->prepare("SELECT m.workspace_id, m.app_role, u.user_email FROM {$wpdb->prefix}fn_workspace_members m INNER JOIN {$wpdb->users} u ON m.user_id = u.ID WHERE m.workspace_id IN ($ws_placeholders)", ...$selected_ws), ARRAY_A),
        'notes' => [],
        'templates' => []
    ];

    $notes = get_posts([
        'post_type' => 'fn_note_page', 
        'posts_per_page' => -1, 
        'post_status' => 'any',
        'meta_query' => [['key' => '_fn_workspace_id', 'value' => $selected_ws, 'compare' => 'IN']]
    ]);
    
    foreach($notes as $n) {
        $data['notes'][] = ['old_id' => $n->ID, 'title' => $n->post_title, 'content' => $n->post_content, 'parent_id' => $n->post_parent, 'workspace_id' => get_post_meta($n->ID, '_fn_workspace_id', true)];
    }

    $templates = get_posts([
        'post_type' => 'fn_template', 
        'posts_per_page' => -1, 
        'post_status' => 'any',
        'meta_query' => [
            'relation' => 'OR',
            [ 'key' => '_fn_workspace_id', 'value' => [0, ''], 'compare' => 'IN' ], 
            [ 'key' => '_fn_workspace_id', 'compare' => 'NOT EXISTS' ],              
            [ 'key' => '_fn_workspace_id', 'value' => $selected_ws, 'compare' => 'IN' ] 
        ]
    ]);
    
    foreach($templates as $t) {
        $data['templates'][] = ['title' => $t->post_title, 'content' => $t->post_content, 'workspace_id' => get_post_meta($t->ID, '_fn_workspace_id', true)];
    }

    header('Content-Type: application/json');
    header('Content-Disposition: attachment; filename="family-notebook-backup-' . date('Y-m-d') . '.json"');
    echo wp_json_encode($data);
    exit;
}

add_action('admin_post_fn_import_app_data', 'fn_import_app_data');
function fn_import_app_data() {
    if (!current_user_can('manage_options')) wp_die(__('Unauthorized', 'family-notebook'));
    check_admin_referer('fn_import_nonce');

    if (empty($_FILES['fn_import_file']['tmp_name'])) wp_die(__('No file uploaded.', 'family-notebook'));
    $json_data = file_get_contents($_FILES['fn_import_file']['tmp_name']);
    $data = json_decode($json_data, true);

    if (!$data || !isset($data['version']) || !isset($data['workspaces'])) wp_die(__('Invalid Backup File.', 'family-notebook'));

    global $wpdb;
    $current_user_id = get_current_user_id();
    $workspace_map = []; $note_map = []; $notes_to_relink = [];

    if (!empty($data['workspaces'])) {
        foreach ($data['workspaces'] as $ws) {
            $wpdb->insert($wpdb->prefix . 'fn_workspaces', [
                'workspace_name' => sanitize_text_field($ws['workspace_name']),
                'theme_color'    => sanitize_text_field($ws['theme_color']),
                'join_code'      => fn_generate_join_code(),
                'created_by'     => $current_user_id
            ]);
            $workspace_map[$ws['id']] = $wpdb->insert_id;
        }
    }

    if (!empty($data['members'])) {
        foreach ($data['members'] as $mem) {
            if(!isset($workspace_map[$mem['workspace_id']])) continue;
            
            $user = get_user_by('email', sanitize_email($mem['user_email']));
            if($user) {
                $wpdb->insert($wpdb->prefix . 'fn_workspace_members', [
                    'workspace_id' => $workspace_map[$mem['workspace_id']],
                    'user_id'      => $user->ID,
                    'app_role'     => in_array($mem['app_role'] ?? '', fn_allowed_roles(), true) ? $mem['app_role'] : 'viewer'
                ]);
            }
        }
    }

    foreach($workspace_map as $old_id => $new_id) {
        $has_owner = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}fn_workspace_members WHERE workspace_id = %d AND app_role = 'owner'", $new_id));
        if ($has_owner == 0) {
            $wpdb->insert($wpdb->prefix . 'fn_workspace_members', ['workspace_id' => $new_id, 'user_id' => $current_user_id, 'app_role' => 'owner']);
        }
    }

    if (!empty($data['templates'])) {
        foreach ($data['templates'] as $t) {
            $new_template_id = wp_insert_post(['post_title' => sanitize_text_field($t['title']), 'post_content' => fn_encode_note_content($t['content']), 'post_type' => 'fn_template', 'post_status' => 'publish']);
            $new_ws_id = isset($workspace_map[$t['workspace_id']]) ? $workspace_map[$t['workspace_id']] : 0;
            update_post_meta($new_template_id, '_fn_workspace_id', $new_ws_id);
        }
    }

    if (!empty($data['notes'])) {
        foreach ($data['notes'] as $n) {
            $new_note_id = wp_insert_post(['post_title' => sanitize_text_field($n['title']), 'post_content' => fn_encode_note_content($n['content']), 'post_type' => 'fn_note_page', 'post_status' => 'publish', 'post_parent' => 0]);
            $note_map[$n['old_id']] = $new_note_id;
            $new_ws_id = isset($workspace_map[$n['workspace_id']]) ? $workspace_map[$n['workspace_id']] : 0;
            update_post_meta($new_note_id, '_fn_workspace_id', $new_ws_id);
            if ($n['parent_id'] > 0) $notes_to_relink[$new_note_id] = $n['parent_id'];
        }
    }
    foreach ($notes_to_relink as $new_child_id => $old_parent_id) {
        if (isset($note_map[$old_parent_id])) wp_update_post(['ID' => $new_child_id, 'post_parent' => $note_map[$old_parent_id]]);
    }

    wp_redirect(admin_url('admin.php?page=family-notebook&import=success')); exit;
}


add_action('add_meta_boxes', 'fn_template_meta_box');
function fn_template_meta_box() {
    add_meta_box('fn_template_workspace', __('Template Scope', 'family-notebook'), 'fn_template_meta_box_html', 'fn_template', 'side', 'default');
}

function fn_template_meta_box_html($post) {
    global $wpdb;
    $current_ws = get_post_meta($post->ID, '_fn_workspace_id', true);
    if ($current_ws === '') $current_ws = 0; 
    
    $workspaces = $wpdb->get_results("SELECT id, workspace_name FROM {$wpdb->prefix}fn_workspaces ORDER BY workspace_name ASC");

    echo '<label for="fn_workspace_id" style="font-weight:bold;">' . esc_html__('Assign to Workspace:', 'family-notebook') . '</label>';
    echo '<select name="fn_workspace_id" id="fn_workspace_id" style="width:100%; margin-top:10px;">';
    echo '<option value="0" ' . selected($current_ws, 0, false) . '>🌎 ' . esc_html__('Global (All Workspaces)', 'family-notebook') . '</option>';
    
    foreach($workspaces as $ws) {
        echo '<option value="' . esc_attr($ws->id) . '" ' . selected($current_ws, $ws->id, false) . '>📁 ' . esc_html($ws->workspace_name) . '</option>';
    }
    echo '</select>';
    echo '<p class="description">' . esc_html__('Global templates are available to everyone. Workspace templates are only visible inside the selected family/group.', 'family-notebook') . '</p>';
    wp_nonce_field('fn_save_template_scope', 'fn_template_scope_nonce');
}

add_action('save_post_fn_template', 'fn_save_template_meta');
function fn_save_template_meta($post_id) {
    if (!isset($_POST['fn_template_scope_nonce']) || !wp_verify_nonce($_POST['fn_template_scope_nonce'], 'fn_save_template_scope')) return;
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (!current_user_can('edit_post', $post_id)) return;

    if (isset($_POST['fn_workspace_id'])) {
        update_post_meta($post_id, '_fn_workspace_id', intval($_POST['fn_workspace_id']));
    }
}

add_filter('manage_fn_template_posts_columns', 'fn_template_columns');
function fn_template_columns($columns) {
    $columns['workspace_scope'] = __('Workspace Scope', 'family-notebook');
    return $columns;
}

add_action('manage_fn_template_posts_custom_column', 'fn_template_column_content', 10, 2);
function fn_template_column_content($column, $post_id) {
    if ($column === 'workspace_scope') {
        $ws_id = get_post_meta($post_id, '_fn_workspace_id', true);
        if (!$ws_id || $ws_id == 0) {
            echo '<span style="color:#0284c7; font-weight:bold;">🌎 ' . esc_html__('Global', 'family-notebook') . '</span>';
        } else {
            global $wpdb;
            $name = $wpdb->get_var($wpdb->prepare("SELECT workspace_name FROM {$wpdb->prefix}fn_workspaces WHERE id = %d", $ws_id));
            echo esc_html($name ? "📁 " . $name : __('Unknown Workspace', 'family-notebook'));
        }
    }
}
/**
 * Recipe importer: fetch a public recipe page and pull out its schema.org Recipe data (JSON-LD).
 */
function fn_api_scrape_recipe( $request ) {
    $params = $request->get_json_params();
    $ws     = intval( $params['workspace_id'] ?? 0 );

    // Only workspace members may use the importer, so the endpoint can't be used as an open URL fetcher.
    if ( ! fn_user_can_edit_workspace( $ws ) ) {
        return fn_forbidden();
    }

    $url = esc_url_raw( trim( (string) ( $params['url'] ?? '' ) ), [ 'http', 'https' ] );
    if ( empty( $url ) || ! wp_http_validate_url( $url ) ) {
        return new WP_Error( 'invalid_url', __( 'Please enter a valid http or https URL.', 'family-notebook' ), [ 'status' => 400 ] );
    }

    // wp_safe_remote_get refuses private/loopback hosts and unsafe ports (SSRF protection).
    $response = wp_safe_remote_get( $url, [
        'timeout'             => 15,
        'redirection'         => 3,
        'limit_response_size' => 3 * MB_IN_BYTES,
        'user-agent'          => 'Mozilla/5.0 (compatible; FamilyNotebook recipe importer)',
    ] );
    if ( is_wp_error( $response ) ) {
        return new WP_Error( 'fetch_failed', __( 'Could not reach that page.', 'family-notebook' ), [ 'status' => 502 ] );
    }
    $code = (int) wp_remote_retrieve_response_code( $response );
    if ( $code < 200 || $code >= 300 ) {
        /* translators: %d: HTTP status code */
        return new WP_Error( 'fetch_failed', sprintf( __( 'The page returned an error (HTTP %d).', 'family-notebook' ), $code ), [ 'status' => 502 ] );
    }

    $html = wp_remote_retrieve_body( $response );
    preg_match_all( '#<script[^>]+type\s*=\s*["\']?application/ld\+json["\']?[^>]*>(.*?)</script>#is', $html, $matches );

    $recipes = [];
    foreach ( $matches[1] as $json_string ) {
        $data = json_decode( trim( html_entity_decode( $json_string, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ), true );
        if ( ! is_array( $data ) ) {
            $data = json_decode( trim( $json_string ), true );
        }
        if ( ! is_array( $data ) ) continue;

        foreach ( fn_find_recipe_nodes( $data ) as $item ) {
            $ingredients = array_values( array_filter( array_map( 'fn_recipe_clean_text', (array) ( $item['recipeIngredient'] ?? $item['ingredients'] ?? [] ) ) ) );
            $recipes[] = [
                'name'         => fn_recipe_clean_text( $item['name'] ?? '' ) ?: __( 'Imported Recipe', 'family-notebook' ),
                'servings'     => fn_recipe_parse_servings( $item['recipeYield'] ?? null ),
                'ingredients'  => $ingredients,
                'instructions' => fn_recipe_flatten_instructions( $item['recipeInstructions'] ?? [] ),
            ];
        }
    }

    return rest_ensure_response( $recipes );
}

/** Walk a JSON-LD document (arrays, @graph, nested nodes) and return every Recipe node. */
function fn_find_recipe_nodes( $node, $depth = 0 ) {
    if ( ! is_array( $node ) || $depth > 6 ) return [];
    $found = [];
    $type  = $node['@type'] ?? '';
    if ( ( is_array( $type ) && in_array( 'Recipe', $type, true ) ) || 'Recipe' === $type ) {
        $found[] = $node;
        return $found;
    }
    foreach ( $node as $child ) {
        if ( is_array( $child ) ) {
            $found = array_merge( $found, fn_find_recipe_nodes( $child, $depth + 1 ) );
        }
    }
    return $found;
}

/** Strip tags and entities from imported text so only plain text reaches the app. */
function fn_recipe_clean_text( $value ) {
    if ( ! is_scalar( $value ) ) return '';
    $text = html_entity_decode( (string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
    return trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $text ) ) );
}

/** Turn recipeInstructions (string, HowToStep list or HowToSection list) into a flat list of strings. */
function fn_recipe_flatten_instructions( $instructions, $depth = 0 ) {
    if ( $depth > 4 ) return [];
    if ( is_string( $instructions ) ) {
        $parts = preg_split( '#(?:</p>|<br\s*/?>|\r?\n)+#i', $instructions );
        return array_values( array_filter( array_map( 'fn_recipe_clean_text', $parts ) ) );
    }
    if ( ! is_array( $instructions ) ) return [];

    // A single HowToStep / HowToSection object rather than a list.
    if ( isset( $instructions['@type'] ) || isset( $instructions['text'] ) || isset( $instructions['itemListElement'] ) ) {
        $instructions = [ $instructions ];
    }

    $steps = [];
    foreach ( $instructions as $step ) {
        if ( is_string( $step ) ) {
            $steps = array_merge( $steps, fn_recipe_flatten_instructions( $step, $depth + 1 ) );
        } elseif ( is_array( $step ) ) {
            if ( isset( $step['itemListElement'] ) ) {
                $section = fn_recipe_clean_text( $step['name'] ?? '' );
                if ( $section ) $steps[] = $section . ':';
                $steps = array_merge( $steps, fn_recipe_flatten_instructions( $step['itemListElement'], $depth + 1 ) );
            } else {
                $text = fn_recipe_clean_text( $step['text'] ?? $step['name'] ?? '' );
                if ( $text ) $steps[] = $text;
            }
        }
    }
    return $steps;
}

/** recipeYield can be "4", "4 servings", ["4", "4 servings"] or a number. Return an int or null. */
function fn_recipe_parse_servings( $yield ) {
    foreach ( (array) $yield as $value ) {
        if ( is_scalar( $value ) && preg_match( '/\d+/', (string) $value, $m ) ) {
            return max( 1, (int) $m[0] );
        }
    }
    return null;
}
