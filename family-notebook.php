<?php
/**
 * Plugin Name:       Family Notebook
 * Plugin URI:        https://family-notebook.cielocloud.org/
 * Description:       A private, shared notebook for your family: workspaces, folders, notes, checklists, chore charts and recipes in an installable app.
 * Version:           1.3.2
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Cielo Cloud Plugins
 * Author URI:        https://cielocloud.org/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       family-notebook
 * Update URI:        https://cielocloud.org/plugins/family-notebook-plugin/
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

define( 'FAMNB_PLUGIN_FILE', __FILE__ );
define( 'FAMNB_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'FAMNB_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Licenses and updates from Cielo Cloud's license store (Cielo License SDK,
 * settings in cielo-license.json). Only in the builds published on GitHub and
 * GitLab; the WordPress.org build leaves both out and is updated by WordPress.org.
 * A license changes nothing in how the plugin works: every site, licensed or
 * not, keeps every feature, and the store decides who gets updates.
 */
if ( file_exists( FAMNB_PLUGIN_DIR . 'cielo-license/cielo-license.php' ) ) {
    require_once FAMNB_PLUGIN_DIR . 'cielo-license/cielo-license.php';
    cielo_license_register( __FILE__ );

    // Adds the readme's tabs, screenshots, banner and icon to the SDK's View details.
    // It offers no downloads; updates come only through the SDK.
    require_once FAMNB_PLUGIN_DIR . 'includes/class-famnb-update-details.php';
    FAMNB_Update_Details::init();
}

/**
 * 1. The WordPress toolbar on the Family Notebook page.
 *
 * Subscribers and anyone whose roles are all outside WordPress's editing roles
 * never see it there. For Administrators, Editors, Authors and Contributors the
 * site owner picks Show, Show on desktop only (hidden on phones) or Hide under
 * Family Notebook settings. Everywhere else WordPress decides, as usual.
 */
function famnb_toolbar_roles() {
    return array(
        'administrator' => __( 'Administrators', 'family-notebook' ),
        'editor'        => __( 'Editors', 'family-notebook' ),
        'author'        => __( 'Authors', 'family-notebook' ),
        'contributor'   => __( 'Contributors', 'family-notebook' ),
    );
}

function famnb_toolbar_choices() {
    return array(
        'show'    => __( 'Show', 'family-notebook' ),
        'desktop' => __( 'Show on desktop only (hidden on phones)', 'family-notebook' ),
        'hide'    => __( 'Hide', 'family-notebook' ),
    );
}

/** Saved choice per editing role, with "desktop" as the default. */
function famnb_toolbar_settings() {
    $saved    = get_option( 'famnb_toolbar_roles', array() );
    $saved    = is_array( $saved ) ? $saved : array();
    $settings = array();
    foreach ( array_keys( famnb_toolbar_roles() ) as $role ) {
        $settings[ $role ] = ( isset( $saved[ $role ] ) && isset( famnb_toolbar_choices()[ $saved[ $role ] ] ) ) ? $saved[ $role ] : 'desktop';
    }
    return $settings;
}

function famnb_sanitize_toolbar_roles( $value ) {
    $value = is_array( $value ) ? $value : array();
    $clean = array();
    foreach ( array_keys( famnb_toolbar_roles() ) as $role ) {
        $choice         = isset( $value[ $role ] ) ? sanitize_key( $value[ $role ] ) : 'desktop';
        $clean[ $role ] = isset( famnb_toolbar_choices()[ $choice ] ) ? $choice : 'desktop';
    }
    return $clean;
}

/**
 * How the toolbar behaves for the current user on the app page: show, desktop or hide.
 * A user with several editing roles gets the most visible of their roles' choices.
 */
function famnb_toolbar_mode() {
    $user     = wp_get_current_user();
    $settings = famnb_toolbar_settings();
    $roles    = (array) $user->roles;
    if ( is_super_admin( $user->ID ) ) {
        $roles[] = 'administrator';
    }
    $rank = array( 'hide' => 0, 'desktop' => 1, 'show' => 2 );
    $mode = 'hide';
    foreach ( $roles as $role ) {
        if ( isset( $settings[ $role ] ) && $rank[ $settings[ $role ] ] > $rank[ $mode ] ) {
            $mode = $settings[ $role ];
        }
    }
    /**
     * Filters how the toolbar behaves for this user on the Family Notebook page.
     *
     * @param string  $mode 'show', 'desktop' (hidden on phones) or 'hide'.
     * @param WP_User $user The current user.
     */
    $mode = apply_filters( 'famnb_toolbar_mode', $mode, $user );
    return isset( $rank[ $mode ] ) ? $mode : 'hide';
}

add_filter( 'show_admin_bar', 'famnb_hide_admin_bar' );
function famnb_hide_admin_bar( $show ) {
    if ( ! $show || is_admin() || ! is_user_logged_in() || ! famnb_is_app_page() ) {
        return $show;
    }
    if ( famnb_is_installed_view() ) {
        return false; // The installed app looks like an app, not a website.
    }
    return 'hide' === famnb_toolbar_mode() ? false : $show;
}

// "Show on desktop only": hide the toolbar on phone-sized screens with CSS, so
// it also works when the page is served from a cache.
add_action( 'wp_enqueue_scripts', 'famnb_toolbar_phone_css', 20 );
function famnb_toolbar_phone_css() {
    if ( ! is_user_logged_in() || ! famnb_is_app_page() || ! is_admin_bar_showing() || 'desktop' !== famnb_toolbar_mode() ) {
        return;
    }
    wp_add_inline_style( 'famnb-app-shell', '@media screen and (max-width: 600px) { #wpadminbar { display: none !important; } html { margin-top: 0 !important; } body.admin-bar { --wp-admin--admin-bar--height: 0px; } }' );
}

/**
 * Whether the current front-end request shows the Family Notebook app page.
 */
function famnb_is_app_page() {
    if ( ! is_singular() ) {
        return false;
    }
    $post = get_queried_object();
    return $post instanceof WP_Post && has_shortcode( $post->post_content, 'family_notebook_app' );
}

/**
 * 2. Register Custom Post Type for Note Pages
 */
add_action( 'init', 'famnb_register_cpts' );
function famnb_register_cpts() {
    register_post_type( 'famnb_note_page', [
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
    register_post_type( 'famnb_template', [
        'public'      => false,
        'show_ui'     => true,
        'label'       => __('Templates', 'family-notebook'),
        'supports'    => [ 'title', 'editor' ]
    ]);
}

/**
 * 3. Security Helper
 */
function famnb_is_user_authorized_for_workspace( $workspace_id ) {
    global $wpdb;
    $current_user_id = get_current_user_id();
    if ( ! $current_user_id ) return false;

    $table_members = $wpdb->prefix . 'famnb_workspace_members';
    $is_member = $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM %i WHERE workspace_id = %d AND user_id = %d",
        $table_members,
        $workspace_id,
        $current_user_id
    ));
    return (int)$is_member > 0;
}

/**
 * Role helpers. Roles: owner > organizer > user > contributor > viewer.
 * Contributors read everything, tick checklists, chore charts and ingredients, and comment.
 */
function famnb_allowed_roles() {
    return [ 'owner', 'organizer', 'user', 'contributor', 'viewer' ];
}

function famnb_get_workspace_role( $workspace_id, $user_id = null ) {
    global $wpdb;
    $user_id = $user_id ?: get_current_user_id();
    if ( ! $user_id || ! $workspace_id ) return null;
    $role = $wpdb->get_var( $wpdb->prepare(
        "SELECT app_role FROM {$wpdb->prefix}famnb_workspace_members WHERE workspace_id = %d AND user_id = %d",
        $workspace_id,
        $user_id
    ) );
    return $role ?: null;
}

/** Owners, organizers and users can change notes. Viewers are read-only. */
function famnb_user_can_edit_workspace( $workspace_id ) {
    return in_array( famnb_get_workspace_role( $workspace_id ), [ 'owner', 'organizer', 'user' ], true );
}

/** Contributors (and everyone who can edit) can tick checklists, chore charts and recipe ingredients. */
function famnb_user_can_tick_workspace( $workspace_id ) {
    return in_array( famnb_get_workspace_role( $workspace_id ), [ 'owner', 'organizer', 'user', 'contributor' ], true );
}

/**
 * Applies a contributor's save to the stored note (from Professional Notebook): only the ticks
 * (checklist and recipe "completed", chore chart "days") are copied from what they sent, matched
 * by page, block and item id. Everything else stays as stored, whatever the request contained.
 */
function famnb_apply_ticks( $stored, $sent ) {
    if ( ! is_array( $stored ) || ! is_array( $sent ) ) return $stored;
    $sent_blocks = [];
    foreach ( (array) ( $sent['tabs'] ?? [] ) as $tab ) {
        if ( ! is_array( $tab ) ) continue;
        foreach ( (array) ( $tab['blocks'] ?? [] ) as $block ) {
            if ( is_array( $block ) && isset( $block['id'] ) && is_scalar( $block['id'] ) ) $sent_blocks[ (string) $block['id'] ] = $block;
        }
    }
    $by_id = function ( $list ) {
        $out = [];
        foreach ( (array) $list as $row ) {
            if ( is_array( $row ) && isset( $row['id'] ) && is_scalar( $row['id'] ) ) $out[ (string) $row['id'] ] = $row;
        }
        return $out;
    };
    if ( empty( $stored['tabs'] ) || ! is_array( $stored['tabs'] ) ) return $stored;
    foreach ( $stored['tabs'] as $t => $tab ) {
        if ( ! is_array( $tab ) || empty( $tab['blocks'] ) || ! is_array( $tab['blocks'] ) ) continue;
        foreach ( $tab['blocks'] as $b => $block ) {
            $id = is_array( $block ) && isset( $block['id'] ) && is_scalar( $block['id'] ) ? (string) $block['id'] : null;
            if ( null === $id || ! isset( $sent_blocks[ $id ] ) || ( $sent_blocks[ $id ]['type'] ?? '' ) !== ( $block['type'] ?? '' ) ) continue;
            $in   = $sent_blocks[ $id ];
            $list = [ 'checklist' => 'items', 'recipe-prep' => 'ingredients', 'chore-chart' => 'rows' ][ $block['type'] ?? '' ] ?? null;
            if ( ! $list || empty( $block[ $list ] ) || ! is_array( $block[ $list ] ) ) continue;
            $sent_rows = $by_id( $in[ $list ] ?? [] );
            foreach ( $block[ $list ] as $r => $row ) {
                $rid = is_array( $row ) && isset( $row['id'] ) && is_scalar( $row['id'] ) ? (string) $row['id'] : null;
                if ( null === $rid || ! isset( $sent_rows[ $rid ] ) ) continue;
                $new = $sent_rows[ $rid ];
                if ( 'chore-chart' === $block['type'] ) {
                    if ( ! isset( $new['days'] ) || ! is_array( $new['days'] ) || ! isset( $row['days'] ) || ! is_array( $row['days'] ) ) continue;
                    foreach ( array_keys( $row['days'] ) as $d ) {
                        if ( array_key_exists( $d, $new['days'] ) ) $stored['tabs'][ $t ]['blocks'][ $b ][ $list ][ $r ]['days'][ $d ] = (bool) $new['days'][ $d ];
                    }
                } elseif ( array_key_exists( 'completed', $new ) ) {
                    $stored['tabs'][ $t ]['blocks'][ $b ][ $list ][ $r ]['completed'] = (bool) $new['completed'];
                }
            }
        }
    }
    return $stored;
}

/** Owners and organizers can manage members. */
function famnb_user_can_manage_workspace( $workspace_id ) {
    return in_array( famnb_get_workspace_role( $workspace_id ), [ 'owner', 'organizer' ], true );
}

function famnb_count_workspace_owners( $workspace_id ) {
    global $wpdb;
    return (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}famnb_workspace_members WHERE workspace_id = %d AND app_role = 'owner'",
        $workspace_id
    ) );
}

/** Workspace id of a note, or 0 if the id isn't a Family Notebook note. */
function famnb_get_note_workspace_id( $note_id ) {
    $post = get_post( $note_id );
    // Notes in the trash belong to no workspace until restored (includes/trash.php).
    if ( ! $post || 'famnb_note_page' !== $post->post_type || 'trash' === $post->post_status ) return 0;
    return intval( get_post_meta( $note_id, '_famnb_workspace_id', true ) );
}

/** A parent must be 0 (top level) or a note in the same workspace. */
function famnb_is_valid_parent( $parent_id, $workspace_id ) {
    $parent_id = intval( $parent_id );
    return 0 === $parent_id || famnb_get_note_workspace_id( $parent_id ) === intval( $workspace_id );
}

function famnb_generate_join_code() {
    return strtoupper( wp_generate_password( 10, false, false ) );
}

function famnb_forbidden( $message = '' ) {
    return new WP_Error( 'forbidden', $message ?: __( 'Unauthorized', 'family-notebook' ), [ 'status' => 403 ] );
}

// Note content cleaning, search and built-in templates.
require_once FAMNB_PLUGIN_DIR . 'includes/blocks.php';
require_once FAMNB_PLUGIN_DIR . 'includes/template-packs.php';
require_once FAMNB_PLUGIN_DIR . 'includes/dates.php';
require_once FAMNB_PLUGIN_DIR . 'includes/comments.php';
require_once FAMNB_PLUGIN_DIR . 'includes/email-alerts.php';
require_once FAMNB_PLUGIN_DIR . 'includes/invites.php';
require_once FAMNB_PLUGIN_DIR . 'includes/workspace-card.php';
require_once FAMNB_PLUGIN_DIR . 'includes/media.php';
require_once FAMNB_PLUGIN_DIR . 'includes/hardening.php';
require_once FAMNB_PLUGIN_DIR . 'includes/trash.php';
require_once FAMNB_PLUGIN_DIR . 'includes/backup.php';
require_once FAMNB_PLUGIN_DIR . 'includes/invite-signup.php';
require_once FAMNB_PLUGIN_DIR . 'includes/sign-in.php';
require_once FAMNB_PLUGIN_DIR . 'includes/app-page.php';
require_once FAMNB_PLUGIN_DIR . 'includes/installed-app.php';
require_once FAMNB_PLUGIN_DIR . 'includes/app-data.php';
require_once FAMNB_PLUGIN_DIR . 'includes/site-health.php';
require_once FAMNB_PLUGIN_DIR . 'includes/privacy.php';
require_once FAMNB_PLUGIN_DIR . 'includes/workspace-copy.php';
require_once FAMNB_PLUGIN_DIR . 'includes/calendar-feed.php';
require_once FAMNB_PLUGIN_DIR . 'includes/web-push.php';
require_once FAMNB_PLUGIN_DIR . 'includes/changes.php';
require_once FAMNB_PLUGIN_DIR . 'includes/workspace-templates.php';
require_once FAMNB_PLUGIN_DIR . 'includes/email-link.php';
require_once FAMNB_PLUGIN_DIR . 'includes/settings-page.php';

/**
 * Note content as stored JSON: sanitize, encode, slash for wp_insert_post.
 *
 * The JSON_HEX_* flags store < > & ' " as \u003C-style escapes. Without them,
 * wp_insert_post runs kses over post_content for users without unfiltered_html
 * (every non-admin) and mangles the HTML inside the JSON, corrupting the note.
 */
function famnb_encode_note_content( $content ) {
    if ( is_string( $content ) && '' === trim( $content ) ) {
        $content = [];
    } elseif ( is_string( $content ) ) {
        $decoded = json_decode( $content, true );
        $content = ( JSON_ERROR_NONE === json_last_error() ) ? $decoded : [ [ 'id' => uniqid( 'blk_' ), 'type' => 'rich-text', 'content' => $content ] ];
    }
    $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
    return wp_slash( wp_json_encode( famnb_sanitize_note_content( $content ), $flags ) );
}

function famnb_set_html_mail_content_type() {
    return 'text/html';
}

/**
 * 4. Enqueue React App Scripts
 */
/**
 * Whether the page is being edited in a page builder's live editor (the Divi 4 and Divi 5
 * Visual Builder load the page with ?et_fb=1). The app doesn't run there: the builder loads
 * page scripts in its own way, which broke WordPress's api-fetch setup (a JavaScript error
 * in the Divi 4 builder), and the editor only needs to see where the app goes.
 */
function famnb_in_page_builder() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of the builder's own flag.
    if ( isset( $_GET['et_fb'] ) || isset( $_GET['et_pb_preview'] ) ) {
        return true;
    }
    return function_exists( 'et_core_is_fb_enabled' ) && et_core_is_fb_enabled();
}

add_action( 'wp_enqueue_scripts', 'famnb_enqueue_react_app' );
/**
 * WordPress 6.2 to 6.5 have no 'react-jsx-runtime' script, which the built app needs, so the
 * app never loaded there. Register the same small runtime on top of React when it is missing.
 */
function famnb_register_jsx_runtime() {
	if ( wp_script_is( 'react-jsx-runtime', 'registered' ) ) {
		return;
	}
	wp_register_script( 'react-jsx-runtime', false, array( 'react' ), '1', true );
	wp_add_inline_script(
		'react-jsx-runtime',
		'window.ReactJSXRuntime=window.ReactJSXRuntime||(function(R){function j(t,p,k){var a={};for(var n in p){if(Object.prototype.hasOwnProperty.call(p,n)&&n!=="children"){a[n]=p[n];}}if(k!==undefined){a.key=k;}var c=p&&p.children;return Array.isArray(c)?R.createElement.apply(null,[t,a].concat(c)):(c!==undefined?R.createElement(t,a,c):R.createElement(t,a));}return{jsx:j,jsxs:j,Fragment:R.Fragment};})(window.React);'
	);
}

function famnb_enqueue_react_app() {
    global $post;
    if ( famnb_in_page_builder() ) {
        return;
    }
    if ( is_a( $post, 'WP_Post' ) && has_shortcode( $post->post_content, 'family_notebook_app' ) ) {
        $version = get_file_data( FAMNB_PLUGIN_FILE, array( 'Version' => 'Version' ) )['Version'];
        wp_enqueue_style( 'famnb-app-shell', FAMNB_PLUGIN_URL . 'assets/css/app-shell.css', array(), $version );
    }
    if ( is_a( $post, 'WP_Post' ) && has_shortcode( $post->post_content, 'family_notebook_app' ) && is_user_logged_in() ) {
        $script_path = FAMNB_PLUGIN_DIR . 'build/index.js';
        $asset_file  = FAMNB_PLUGIN_DIR . 'build/index.asset.php';
        if ( file_exists( $script_path ) && file_exists( $asset_file ) ) {
            $asset = require( $asset_file );
            famnb_register_jsx_runtime();
            wp_enqueue_script( 'family-notebook-app', FAMNB_PLUGIN_URL . 'build/index.js', $asset['dependencies'], $asset['version'], true );
            wp_set_script_translations( 'family-notebook-app', 'family-notebook', FAMNB_PLUGIN_DIR . 'languages' );
            wp_localize_script( 'family-notebook-app', 'famnbAppConfig', [
                'rootUrl'   => esc_url_raw( rest_url() ),
                'nonce'     => wp_create_nonce( 'wp_rest' ),
                'siteUrl'   => site_url(),
                'pluginUrl' => FAMNB_PLUGIN_URL,
                'appName'   => famnb_app_name(),
                'appIcon'   => famnb_app_icon_id() ? famnb_app_icon( 192 )[0] : '',
                'currentUser' => [ 'id' => get_current_user_id(), 'name' => wp_get_current_user()->display_name, 'email' => wp_get_current_user()->user_email ],
                'logoutUrl' => wp_logout_url( famnb_app_url() ),
                'emailAlerts' => famnb_email_alerts_enabled(),
                'calendarFeed' => famnb_calendar_feed_enabled(),
                'webPush' => famnb_web_push_enabled(),
                'mediaUrl'  => home_url( '/' ),
                'startOfWeek' => (int) get_option( 'start_of_week', 0 ),
                'disabledBlocks' => famnb_disabled_blocks(),
                'pendingJoin' => famnb_pending_join_code(),
                'cookiePath' => COOKIEPATH,
                'offline'   => [
                    'enabled' => famnb_offline_enabled(),
                    'notice'  => famnb_offline_notice(),
                    'scope'   => get_current_blog_id() . '-' . get_current_user_id(),
                ],
                // Where the split-off parts of the app load from, and their files for the offline copy.
                'buildUrl'  => FAMNB_PLUGIN_URL . 'build/',
                'chunks'    => famnb_app_chunk_urls(),
            ]);
            // The signed-in person's workspace list, so the first screen draws without waiting for REST.
            $famnb_chunk_i18n = famnb_chunk_translations_script();
            if ( '' !== $famnb_chunk_i18n ) {
                wp_add_inline_script( 'family-notebook-app', $famnb_chunk_i18n, 'before' );
            }
            $famnb_preload = famnb_app_preload_script();
            if ( '' !== $famnb_preload ) {
                wp_add_inline_script( 'family-notebook-app', $famnb_preload, 'before' );
            }
        }
    }
}

/**
 * 5. Register REST API Endpoints
 */
add_action( 'rest_api_init', 'famnb_register_api_endpoints' );
function famnb_register_api_endpoints() {
    register_rest_route( 'family-notebook/v1', '/workspaces', ['methods' => 'GET', 'callback' => 'famnb_api_get_workspaces', 'permission_callback' => 'is_user_logged_in']);
    register_rest_route( 'family-notebook/v1', '/workspaces/create', ['methods' => 'POST', 'callback' => 'famnb_api_create_workspace', 'permission_callback' => 'is_user_logged_in']);
    register_rest_route( 'family-notebook/v1', '/notes', ['methods' => 'GET', 'callback' => 'famnb_api_get_notes', 'permission_callback' => 'is_user_logged_in']);
    register_rest_route( 'family-notebook/v1', '/notes/create', ['methods' => 'POST', 'callback' => 'famnb_api_create_note', 'permission_callback' => 'is_user_logged_in']);
    register_rest_route( 'family-notebook/v1', '/notes/(?P<id>\d+)', [
        ['methods' => 'GET', 'callback' => 'famnb_api_get_single_note', 'permission_callback' => 'is_user_logged_in'],
        ['methods' => 'PUT', 'callback' => 'famnb_api_update_note', 'permission_callback' => 'is_user_logged_in'],
        ['methods' => 'DELETE', 'callback' => 'famnb_api_delete_note', 'permission_callback' => 'is_user_logged_in']
    ]);
    register_rest_route( 'family-notebook/v1', '/export/(?P<id>\d+)', ['methods' => 'GET', 'callback' => 'famnb_api_export_template', 'permission_callback' => 'is_user_logged_in']);
    register_rest_route( 'family-notebook/v1', '/import', ['methods' => 'POST', 'callback' => 'famnb_api_import_template', 'permission_callback' => 'is_user_logged_in']);
    register_rest_route( 'family-notebook/v1', '/notes/(?P<id>\d+)/comments', [['methods' => 'GET', 'callback' => 'famnb_api_get_comments', 'permission_callback' => 'is_user_logged_in'], ['methods' => 'POST', 'callback' => 'famnb_api_add_comment', 'permission_callback' => 'is_user_logged_in']]);
    register_rest_route( 'family-notebook/v1', '/comments/(?P<id>\d+)', [['methods' => 'PUT', 'callback' => 'famnb_api_edit_comment', 'permission_callback' => 'is_user_logged_in'], ['methods' => 'DELETE', 'callback' => 'famnb_api_delete_comment', 'permission_callback' => 'is_user_logged_in']]);
    register_rest_route( 'family-notebook/v1', '/me/email-prefs', [['methods' => 'GET', 'callback' => 'famnb_api_get_email_prefs', 'permission_callback' => 'is_user_logged_in'], ['methods' => 'PUT', 'callback' => 'famnb_api_save_email_prefs', 'permission_callback' => 'is_user_logged_in']]);
    register_rest_route( 'family-notebook/v1', '/workspaces/(?P<id>\d+)/invite', [['methods' => 'GET', 'callback' => 'famnb_api_get_invite', 'permission_callback' => 'is_user_logged_in'], ['methods' => 'PUT', 'callback' => 'famnb_api_save_invite', 'permission_callback' => 'is_user_logged_in']]);
    register_rest_route( 'family-notebook/v1', '/workspaces/(?P<id>\d+)/invite/reset', ['methods' => 'POST', 'callback' => 'famnb_api_reset_invite', 'permission_callback' => 'is_user_logged_in']);
    register_rest_route( 'family-notebook/v1', '/workspaces/(?P<id>\d+)/card', [['methods' => 'GET', 'callback' => 'famnb_api_get_card', 'permission_callback' => 'is_user_logged_in'], ['methods' => 'PUT', 'callback' => 'famnb_api_save_card', 'permission_callback' => 'is_user_logged_in']]);
    register_rest_route( 'family-notebook/v1', '/media', ['methods' => 'POST', 'callback' => 'famnb_api_upload_media', 'permission_callback' => 'is_user_logged_in']);
    register_rest_route( 'family-notebook/v1', '/media/usage', ['methods' => 'GET', 'callback' => 'famnb_api_media_usage', 'permission_callback' => 'is_user_logged_in']);
    register_rest_route( 'family-notebook/v1', '/join', ['methods' => 'POST', 'callback' => 'famnb_api_join', 'permission_callback' => 'is_user_logged_in']);
    register_rest_route( 'family-notebook/v1', '/upcoming', ['methods' => 'GET', 'callback' => 'famnb_api_upcoming', 'permission_callback' => 'is_user_logged_in']);
    register_rest_route( 'family-notebook/v1', '/templates', [['methods' => 'GET', 'callback' => 'famnb_api_get_templates', 'permission_callback' => 'is_user_logged_in'], ['methods' => 'POST', 'callback' => 'famnb_api_save_template', 'permission_callback' => 'is_user_logged_in']]);
    register_rest_route( 'family-notebook/v1', '/search', ['methods' => 'GET', 'callback' => 'famnb_api_search', 'permission_callback' => 'is_user_logged_in']);
    register_rest_route( 'family-notebook/v1', '/templates/(?P<id>\d+)', ['methods' => 'DELETE', 'callback' => 'famnb_api_delete_template', 'permission_callback' => 'is_user_logged_in']);
    register_rest_route( 'family-notebook/v1', '/workspaces/(?P<id>\d+)/users', [['methods' => 'GET', 'callback' => 'famnb_api_get_workspace_users', 'permission_callback' => 'is_user_logged_in'], ['methods' => 'POST', 'callback' => 'famnb_api_add_workspace_user', 'permission_callback' => 'is_user_logged_in']]);
    register_rest_route( 'family-notebook/v1', '/workspaces/(?P<id>\d+)/users/(?P<user_id>\d+)', [
        ['methods' => 'DELETE', 'callback' => 'famnb_api_remove_workspace_user', 'permission_callback' => 'is_user_logged_in'],
        ['methods' => 'PUT', 'callback' => 'famnb_api_update_workspace_user_role', 'permission_callback' => 'is_user_logged_in'] 
    ]);
	register_rest_route( 'family-notebook/v1', '/workspaces/(?P<id>\d+)', [
		['methods' => 'PUT', 'callback' => 'famnb_api_update_workspace', 'permission_callback' => 'is_user_logged_in'],
		['methods' => 'DELETE', 'callback' => 'famnb_api_delete_workspace', 'permission_callback' => 'is_user_logged_in']
	]);
    register_rest_route( 'family-notebook/v1', '/notes/(?P<id>\d+)/copy', [
        'methods' => 'POST', 
        'callback' => 'famnb_api_copy_note', 
        'permission_callback' => 'is_user_logged_in'
    ]);
    register_rest_route( 'family-notebook/v1', '/scrape-recipe', [
        'methods' => 'POST', 
        'callback' => 'famnb_api_scrape_recipe', 
        'permission_callback' => 'is_user_logged_in'
    ]);
}

// 6. Callback Functions
function famnb_api_get_workspaces() {
    global $wpdb;
    $user_id = get_current_user_id();
    $rows = $wpdb->get_results($wpdb->prepare("SELECT w.id, w.workspace_name as name, w.theme_color as color, w.join_code, m.app_role as role FROM {$wpdb->prefix}famnb_workspaces w INNER JOIN {$wpdb->prefix}famnb_workspace_members m ON w.id = m.workspace_id WHERE m.user_id = %d", $user_id), ARRAY_A) ?: [];
    // The join code grants access, so only owners and organizers get it.
    foreach ( $rows as &$row ) {
        if ( ! in_array( $row['role'], [ 'owner', 'organizer' ], true ) ) unset( $row['join_code'] );
        $row['logo'] = famnb_workspace_card( $row['id'] )['logo'];
    }
    return rest_ensure_response( $rows );
}

function famnb_api_create_workspace($request) {
    global $wpdb;
    $user_id = get_current_user_id();
    $params = (array) $request->get_json_params();
    $params['name']  = sanitize_text_field($params['name'] ?? '');
    $params['color'] = sanitize_hex_color($params['color'] ?? '') ?: '#0284c7';
    if ($params['name'] === '') return new WP_Error('famnb_missing_name', __('Give the workspace a name.', 'family-notebook'), ['status' => 400]);

    $wpdb->insert($wpdb->prefix . 'famnb_workspaces', [
        'workspace_name' => $params['name'], 
        'theme_color'    => $params['color'], 
        'join_code'      => famnb_generate_join_code(), 
        'created_by'     => $user_id
    ]);
    $workspace_id = $wpdb->insert_id;
    
    $wpdb->insert($wpdb->prefix . 'famnb_workspace_members', [
        'workspace_id' => $workspace_id, 
        'user_id'      => $user_id, 
        'app_role'     => 'owner'
    ]);

    // Started from a saved workspace template (includes/workspace-templates.php)?
    $template_id = absint( $params['template_id'] ?? 0 );
    if ( $template_id && famnb_can_use_workspace_template( $template_id ) ) {
        famnb_apply_workspace_template( $template_id, $workspace_id );
        return rest_ensure_response([ 'id' => $workspace_id, 'name' => $params['name'], 'color' => $params['color'], 'role' => 'owner' ]);
    }

    $starter_id = intval(get_option('famnb_starter_workspace_id', 0));
    
    if ($starter_id > 0 && $starter_id !== $workspace_id) {
        $folders = get_posts([
            'post_type'      => 'famnb_note_page',
            'post_parent'    => 0,
            'posts_per_page' => -1,
            'meta_query'     => [['key' => '_famnb_workspace_id', 'value' => $starter_id, 'compare' => '=']]
        ]);

        foreach ($folders as $folder) {
            $new_folder_id = wp_insert_post([
                'post_title'   => $folder->post_title,
                'post_content' => famnb_encode_note_content($folder->post_content),
                'post_type'    => 'famnb_note_page',
                'post_status'  => 'publish'
            ]);
            update_post_meta($new_folder_id, '_famnb_workspace_id', $workspace_id);

            $notes = get_posts([
                'post_type'      => 'famnb_note_page',
                'post_parent'    => $folder->ID,
                'posts_per_page' => -1
            ]);

            foreach ($notes as $note) {
                $new_note_id = wp_insert_post([
                    'post_title'   => $note->post_title,
                    'post_content' => famnb_encode_note_content($note->post_content),
                    'post_type'    => 'famnb_note_page',
                    'post_parent'  => $new_folder_id,
                    'post_status'  => 'publish'
                ]);
                update_post_meta($new_note_id, '_famnb_workspace_id', $workspace_id);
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

function famnb_api_remove_workspace_user($request) {
    global $wpdb;
    $ws = intval($request['id']);
    $target_user_id = intval($request['user_id']);
    $current_user_id = get_current_user_id();
    
    $table_members = $wpdb->prefix . 'famnb_workspace_members';
    $current_user_role = $wpdb->get_var($wpdb->prepare("SELECT app_role FROM %i WHERE workspace_id = %d AND user_id = %d", $table_members, $ws, $current_user_id));

    if (!in_array($current_user_role, ['owner', 'organizer']) && $current_user_id !== $target_user_id) {
        return new WP_Error('forbidden', __('You do not have permission to remove users.', 'family-notebook'), ['status' => 403]);
    }

    $target_role = famnb_get_workspace_role($ws, $target_user_id);
    if (!$target_role) return new WP_Error('not_found', __('That user is not a member of this workspace.', 'family-notebook'), ['status' => 404]);
    // Only an owner can remove an owner, and a workspace must keep at least one owner.
    if ('owner' === $target_role && 'owner' !== $current_user_role) {
        return new WP_Error('forbidden', __('Only an owner can remove an owner.', 'family-notebook'), ['status' => 403]);
    }
    if ('owner' === $target_role && famnb_count_workspace_owners($ws) <= 1) {
        return new WP_Error('last_owner', __('A workspace must keep at least one owner.', 'family-notebook'), ['status' => 400]);
    }

    $wpdb->delete($table_members, ['workspace_id' => $ws, 'user_id' => $target_user_id]);
    return rest_ensure_response(['success' => true]);
}

function famnb_api_get_notes($request) {
    $ws = intval($request->get_param('workspace_id'));
    if ( ! famnb_is_user_authorized_for_workspace( $ws ) ) return famnb_forbidden( __('Unauthorized', 'family-notebook') );
    $query = new WP_Query(['post_type' => 'famnb_note_page', 'posts_per_page' => -1, 'post_status' => 'publish', 'meta_query' => [['key' => '_famnb_workspace_id', 'value' => $ws]]]);
    $items = [];
    foreach($query->posts as $p) $items[] = ['id' => $p->ID, 'title' => $p->post_title, 'parent_id' => $p->post_parent, 'comments' => (int) $p->comment_count, 'modified' => (int) strtotime( $p->post_modified_gmt . ' UTC' )];
    return rest_ensure_response($items);
}

function famnb_api_create_note($request) {
    $params = $request->get_json_params();
    $ws = intval($params['workspace_id'] ?? 0);
    if ( ! famnb_user_can_edit_workspace( $ws ) ) return famnb_forbidden();
    $parent_id = intval($params['parent_id'] ?? 0);
    if ( ! famnb_is_valid_parent( $parent_id, $ws ) ) return new WP_Error( 'invalid_parent', __('Invalid folder.', 'family-notebook'), ['status' => 400] );
    $content = [];
    $builtin = famnb_builtin_template_content( $params['template_id'] ?? '' );
    if ( null !== $builtin ) {
        $content = $builtin;
    } elseif (!empty($params['template_id'])) {
        $tpl = get_post(intval($params['template_id']));
        // Only templates that are global or belong to this workspace.
        if ($tpl && 'famnb_template' === $tpl->post_type && 'note' === famnb_template_kind( $tpl->ID ) && in_array(intval(get_post_meta($tpl->ID, '_famnb_workspace_id', true)), [0, $ws], true)) {
            $content = json_decode($tpl->post_content, true) ?: [];
        }
    }
    
    $id = wp_insert_post([
        'post_title' => sanitize_text_field($params['title']), 
        'post_type' => 'famnb_note_page', 
        'post_status' => 'publish', 
        'post_parent' => $parent_id, 
        'post_content' => famnb_encode_note_content($content)
    ]);
    
    update_post_meta($id, '_famnb_workspace_id', $ws);
    $new_post = get_post($id); // Get fresh object to grab modified date

    return rest_ensure_response([
        'id' => $id, 
        'title' => $params['title'], 
        'parent_id' => $parent_id, 
        'content' => famnb_sanitize_note_content($content),
        'last_modified' => $new_post->post_modified
    ]);
}

/**
 * Version token a client sends back to detect concurrent edits. post_modified alone only
 * has one-second resolution, which text that saves as you type can easily hit, so every
 * save also bumps a counter. Notes not saved since this was added keep the old token.
 */
function famnb_note_version( $post ) {
    $rev = (int) get_post_meta( $post->ID, '_famnb_rev', true );
    return $rev ? $post->post_modified . '#' . $rev : $post->post_modified;
}

function famnb_api_update_note($request) {
    $id = intval($request['id']);
    $ws = famnb_get_note_workspace_id($id);
    $can_edit = famnb_user_can_edit_workspace( $ws );
    if ( ! $can_edit && ! famnb_user_can_tick_workspace( $ws ) ) return famnb_forbidden();
    $p = $request->get_json_params();

    $current_post = get_post($id);

    // DEEP MERGE CONFLICT DETECTION
    if (isset($p['last_modified']) && !empty($p['last_modified'])) {
        if (famnb_note_version($current_post) !== $p['last_modified']) {
            return new WP_Error('conflict', __('Another user has updated this note since you opened it.', 'family-notebook'), [
                'status' => 409,
                'db_modified' => famnb_note_version($current_post),
                'server_blocks' => json_decode($current_post->post_content, true)
            ]);
        }
    }

    $update_data = ['ID' => $id];

    if ( ! $can_edit ) {
        // Contributor: only ticks are saved; title, folder and everything else are ignored.
        if ( ! isset( $p['content'] ) ) return famnb_forbidden();
        $stored = json_decode( $current_post->post_content, true );
        $sent   = is_string( $p['content'] ) ? json_decode( $p['content'], true ) : $p['content'];
        $p      = [ 'content' => famnb_apply_ticks( is_array( $stored ) ? $stored : [], is_array( $sent ) ? $sent : [] ) ];
    }

    if ( isset($p['title']) ) $update_data['post_title'] = sanitize_text_field($p['title']);
    if ( isset($p['content']) ) $update_data['post_content'] = famnb_encode_note_content($p['content']);
    if ( isset($p['parent_id']) ) {
        if ( ! famnb_is_valid_parent( $p['parent_id'], $ws ) || intval($p['parent_id']) === $id ) return new WP_Error( 'invalid_parent', __('Invalid folder.', 'family-notebook'), ['status' => 400] );
        $update_data['post_parent'] = intval($p['parent_id']);
    }

    wp_update_post($update_data);
    update_post_meta( $id, '_famnb_rev', (int) get_post_meta( $id, '_famnb_rev', true ) + 1 );
    clean_post_cache( $id );
    $updated_post = get_post($id);

    $response = [
        'message' => __('Success', 'family-notebook'),
        'last_modified' => famnb_note_version($updated_post)
    ];
    // The content as stored (after HTML cleaning), so the app merges against what the
    // server really holds rather than what it sent.
    if ( isset($p['content']) ) $response['content'] = json_decode($updated_post->post_content, true);
    return rest_ensure_response($response);
}

function famnb_api_copy_note($request) {
    $original_id = intval($request['id']);
    $ws = famnb_get_note_workspace_id($original_id);
    if ( ! famnb_user_can_edit_workspace( $ws ) ) return famnb_forbidden();
    
    $p = $request->get_json_params();
    $new_parent_id = isset($p['parent_id']) ? intval($p['parent_id']) : 0;
    if ( ! famnb_is_valid_parent( $new_parent_id, $ws ) ) return new WP_Error( 'invalid_parent', __('Invalid folder.', 'family-notebook'), ['status' => 400] );
    
    $original_post = get_post($original_id);
    if (!$original_post) return new WP_Error('404', __('Note not found', 'family-notebook'));
    
    $new_post_id = wp_insert_post([
        'post_title'   => $original_post->post_title . ' ' . __('(Copy)', 'family-notebook'),
        'post_content' => famnb_encode_note_content($original_post->post_content),
        'post_status'  => 'publish',
        'post_type'    => 'famnb_note_page',
        'post_parent'  => $new_parent_id,
    ]);
    
    update_post_meta($new_post_id, '_famnb_workspace_id', $ws);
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

function famnb_api_get_single_note($request) {
    $id = intval($request['id']);
    $ws = famnb_get_note_workspace_id($id);
    if ( ! $ws || ! famnb_is_user_authorized_for_workspace( $ws ) ) return famnb_forbidden();
    $p = get_post($id);
    $content = json_decode($p->post_content, true);
    if (json_last_error() !== JSON_ERROR_NONE) $content = [[ 'id' => uniqid('blk_'), 'type' => 'rich-text', 'content' => $p->post_content ]];
    
    return rest_ensure_response([
        'id' => $p->ID, 
        'title' => $p->post_title, 
        'content' => $content ?: [],
        'last_modified' => famnb_note_version($p) // Tracked for conflict resolution
    ]);
}

function famnb_api_delete_note($request) {
    $id = intval($request['id']);
    $ws = famnb_get_note_workspace_id($id);
    if ( ! famnb_user_can_edit_workspace( $ws ) ) return famnb_forbidden();
    // To the trash, with a folder's notes (includes/trash.php); restorable for famnb_trash_days().
    famnb_trash_note( $id );
    return rest_ensure_response(['deleted' => true, 'trash_days' => famnb_trash_days()]);
}

function famnb_api_get_templates($request) {
    $ws_id = intval($request->get_param('workspace_id'));
    if ( $ws_id > 0 && ! famnb_is_user_authorized_for_workspace( $ws_id ) ) return famnb_forbidden();
    
    $args = [
        'post_type'      => 'famnb_template',
        'posts_per_page' => -1,
        'meta_query'     => [
            'relation' => 'OR',
            [ 'key' => '_famnb_workspace_id', 'value' => [0, ''], 'compare' => 'IN' ],
            [ 'key' => '_famnb_workspace_id', 'compare' => 'NOT EXISTS' ]
        ]
    ];

    if ($ws_id > 0) {
        $args['meta_query'][] = [
            'key'     => '_famnb_workspace_id',
            'value'   => $ws_id,
            'compare' => '='
        ];
    }

    // Note templates by default; ?kind=page lists page templates, ?kind=snippet text templates.
    $kind  = famnb_request_template_kind( $request->get_param('kind') );
    $posts = array_filter( get_posts($args), fn($p) => famnb_template_kind( $p->ID ) === $kind );
    $list  = array_values( array_map(fn($p) => array_merge( ['id' => $p->ID, 'title' => $p->post_title, 'kind' => $kind, 'workspace_id' => intval( get_post_meta( $p->ID, '_famnb_workspace_id', true ) ), 'content' => json_decode($p->post_content, true)], famnb_template_info( $p->ID ) ), $posts) );
    $builtins = 'snippet' === $kind ? famnb_builtin_snippets() : famnb_builtin_templates( $kind );
    foreach ( $builtins as $slug => $tpl ) {
        $list[] = [ 'id' => 'builtin-' . $slug, 'title' => $tpl['title'], 'kind' => $kind, 'builtin' => true, 'category' => $tpl['category'] ?? '', 'description' => $tpl['description'] ?? '', 'icon' => $tpl['icon'] ?? '', 'pack' => $tpl['pack'] ?? '', 'content' => $tpl['content'] ];
    }
    // Templates that would add a block type the site admin turned off are left out.
    if ( 'snippet' !== $kind ) {
        $off  = famnb_disabled_blocks();
        $list = array_values( array_filter( $list, fn( $t ) => ! famnb_template_uses_disabled_block( $t['content'], $off ) ) );
    }
    return rest_ensure_response($list);
}

function famnb_api_save_template( $request ) {
    $params = $request->get_json_params();
    $clean_content = $params['content'] ?? null;
    $ws_id = isset($params['workspace_id']) ? intval($params['workspace_id']) : 0; 
    // Workspace templates need edit rights there; global templates are for site admins.
    if ( $ws_id > 0 ? ! famnb_user_can_edit_workspace( $ws_id ) : ! current_user_can( 'manage_options' ) ) return famnb_forbidden();
    if ( 'snippet' === ( $params['kind'] ?? '' ) ) {
        // A text template: a piece of formatted text, inserted from the text block's insert menu.
        $html  = is_array( $clean_content ) && isset( $clean_content['html'] ) ? (string) $clean_content['html'] : '';
        $title = sanitize_text_field( $params['title'] ?? '' );
        if ( '' === trim( wp_strip_all_tags( $html ) ) || '' === $title ) return new WP_Error( 'invalid', __( 'A text template needs a name and some text.', 'family-notebook' ), [ 'status' => 400 ] );
        $id = wp_insert_post([
            'post_title'   => $title,
            'post_content' => famnb_encode_snippet( $html ),
            'post_type'    => 'famnb_template',
            'post_status'  => 'publish'
        ]);
        update_post_meta( $id, '_famnb_workspace_id', $ws_id );
        update_post_meta( $id, '_famnb_template_kind', 'snippet' );
        return rest_ensure_response([ 'id' => $id, 'kind' => 'snippet', 'title' => $title, 'workspace_id' => $ws_id, 'content' => json_decode( get_post_field( 'post_content', $id ), true ), 'message' => __('Template saved.', 'family-notebook') ]);
    }
    if ( ! is_array( $clean_content ) ) $clean_content = [];
    if ( '' === trim( sanitize_text_field( $params['title'] ?? '' ) ) ) return new WP_Error( 'invalid', __( 'A template needs a name.', 'family-notebook' ), [ 'status' => 400 ] );
    // A page template keeps only its first page.
    if ( 'page' === ( $params['kind'] ?? '' ) ) {
        $tabs = isset( $clean_content['tabs'] ) && is_array( $clean_content['tabs'] ) ? array_values( $clean_content['tabs'] ) : [];
        if ( empty( $tabs ) || ! is_array( $tabs[0] ) ) return new WP_Error( 'invalid', __( 'A page template needs a page.', 'family-notebook' ), [ 'status' => 400 ] );
        $clean_content = [ 'tabs' => [ $tabs[0] ] ];
    }

    $clean_blocks = function(&$blocks) {
        foreach ($blocks as &$block) {
            if (isset($block['items']) && is_array($block['items']) && 'checklist' === ($block['type'] ?? '')) {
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
        'post_content' => famnb_encode_note_content( $clean_content ),
        'post_type'    => 'famnb_template',
        'post_status'  => 'publish'
    ]);
    
    update_post_meta($id, '_famnb_workspace_id', $ws_id);
    // A page template holds one page; note templates are the default kind.
    $kind = 'page' === ( $params['kind'] ?? '' ) ? 'page' : 'note';
    if ( 'page' === $kind ) update_post_meta( $id, '_famnb_template_kind', 'page' );
    $info = famnb_clean_template_info( $params );
    update_post_meta( $id, '_famnb_template_info', $info );
    return rest_ensure_response( array_merge( [ 'id' => $id, 'kind' => $kind, 'title' => get_the_title( $id ), 'workspace_id' => $ws_id, 'content' => json_decode( get_post_field( 'post_content', $id ), true ), 'message' => __('Template saved.', 'family-notebook') ], $info ) );
}

function famnb_api_delete_template($request) {
    $id   = intval($request['id']);
    $post = get_post($id);
    // Only Family Notebook templates, and only by someone who can edit their workspace.
    if ( ! $post || 'famnb_template' !== $post->post_type ) return new WP_Error('not_found', __('Template not found.', 'family-notebook'), ['status' => 404]);
    $ws_id = intval(get_post_meta($id, '_famnb_workspace_id', true));
    if ( $ws_id > 0 ? ! famnb_user_can_edit_workspace( $ws_id ) : ! current_user_can( 'manage_options' ) ) return famnb_forbidden();
    wp_delete_post($id, true);
    return rest_ensure_response(['deleted' => true]);
}

function famnb_api_export_template($request) {
    $f_id = intval($request['id']);
    
    $ws = famnb_get_note_workspace_id($f_id);
    if ( ! $ws || ! famnb_is_user_authorized_for_workspace( $ws ) ) return famnb_forbidden();

    $notes = get_posts(['post_type' => 'famnb_note_page', 'post_parent' => $f_id, 'posts_per_page' => -1]);
    $data = ['template_name' => get_the_title($f_id), 'type' => 'famnb_folder_template', 'notes' => []];
    foreach($notes as $n) $data['notes'][] = ['title' => $n->post_title, 'content' => json_decode($n->post_content, true)];
    return rest_ensure_response($data);
}

function famnb_api_import_template($request) {
    $p = $request->get_json_params();
    $ws = intval($p['workspace_id'] ?? 0);
    
    if ( ! famnb_user_can_edit_workspace( $ws ) ) return famnb_forbidden();
    
    $tpl = $p['template_data'] ?? null;
    if ( ! is_array( $tpl ) || empty( $tpl['template_name'] ) ) return new WP_Error('invalid', __('Invalid template file.', 'family-notebook'), ['status' => 400]);
    $tpl['notes'] = is_array( $tpl['notes'] ?? null ) ? $tpl['notes'] : [];
    $f_id = wp_insert_post(['post_title' => sanitize_text_field($tpl['template_name']).' ' . __('(Imported)', 'family-notebook'), 'post_type' => 'famnb_note_page', 'post_status' => 'publish']);
    update_post_meta($f_id, '_famnb_workspace_id', $ws);
    $items = [['id' => $f_id, 'title' => sanitize_text_field($tpl['template_name']).' ' . __('(Imported)', 'family-notebook'), 'parent_id' => 0]];
    foreach($tpl['notes'] as $n) {
        $nid = wp_insert_post(['post_title' => sanitize_text_field($n['title']), 'post_type' => 'famnb_note_page', 'post_status' => 'publish', 'post_parent' => $f_id, 'post_content' => famnb_encode_note_content($n['content'] ?? [])]); 
        update_post_meta($nid, '_famnb_workspace_id', $ws);
        $items[] = ['id' => $nid, 'title' => sanitize_text_field($n['title']), 'parent_id' => $f_id];
    }
    return rest_ensure_response(['new_items' => $items]);
}

function famnb_api_get_workspace_users($request) {
    global $wpdb;
    $ws = intval($request['id']);
    
    if ( ! famnb_is_user_authorized_for_workspace( $ws ) ) return famnb_forbidden( __('Unauthorized', 'family-notebook') );

    $query = $wpdb->prepare("
        SELECT u.ID as id, u.display_name as name, u.user_email as email, m.app_role
        FROM {$wpdb->prefix}famnb_workspace_members m
        INNER JOIN {$wpdb->users} u ON m.user_id = u.ID
        WHERE m.workspace_id = %d
    ", $ws);

    $results = $wpdb->get_results($query, ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $query is built with $wpdb->prepare() above.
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

function famnb_api_add_workspace_user($request) {
    global $wpdb;
    $ws = intval($request['id']);
    
    if ( ! famnb_user_can_manage_workspace( $ws ) ) return famnb_forbidden( __('Only owners and organizers can invite people.', 'family-notebook') );

    $params = $request->get_json_params();
    $requested_role = isset($params['role']) ? sanitize_text_field($params['role']) : 'viewer';
    if ( ! in_array( $requested_role, famnb_allowed_roles(), true ) ) return new WP_Error('invalid', __('Invalid role', 'family-notebook'), ['status' => 400]);
    if ( 'owner' === $requested_role && 'owner' !== famnb_get_workspace_role( $ws ) ) return famnb_forbidden( __('Only an owner can add another owner.', 'family-notebook') );
    
    $email = sanitize_email($params['email'] ?? '');
    if ( ! is_email( $email ) ) return new WP_Error('invalid', __('Please enter a valid email address.', 'family-notebook'), ['status' => 400]);
    $u = get_user_by('email', $email);
    
    $workspace = $wpdb->get_row($wpdb->prepare("SELECT workspace_name, join_code FROM {$wpdb->prefix}famnb_workspaces WHERE id = %d", $ws));
    if (!$workspace) return new WP_Error('404', __('Workspace not found.', 'family-notebook'));
    
    $workspace_name = $workspace->workspace_name;
    $login_url = get_option('famnb_app_login_url', site_url());

    add_filter( 'wp_mail_content_type', 'famnb_set_html_mail_content_type' );

    if (!$u) {
        // A single-use invitation for this email (includes/invite-signup.php): the person
        // can create their account from it even when the site's registration is closed.
        $invite_link = famnb_invite_url( famnb_create_invite( $ws, $email, $requested_role, get_current_user_id() ) );

        /* translators: %s: workspace name */
        $invited_line = sprintf(esc_html__("Someone has invited you to join the workspace %s.", 'family-notebook'), "<strong>" . esc_html($workspace_name) . "</strong>");
        $message = "
            <html>
            <body style='font-family: sans-serif; color: #334155;'>
                <h2>" . esc_html__("You've been invited to Family Notebook!", 'family-notebook') . "</h2>
                <p>" . $invited_line . "</p>
                <p>" . esc_html__("To accept this invitation, create your free account with the link below:", 'family-notebook') . "</p>
                <p><br><a href='" . esc_url($invite_link) . "' style='background:#10b981; color:#fff; padding:10px 20px; text-decoration:none; border-radius:4px; display:inline-block;'>" . esc_html__("Create Account & Join", 'family-notebook') . "</a><br><br></p>
                <p style='font-size:13px; color:#64748b;'>" . esc_html( sprintf( /* translators: %d: number of days */ __("This link works once and expires in %d days. If you weren't expecting it, you can ignore this email.", 'family-notebook'), FAMNB_INVITE_DAYS ) ) . "</p>
                <p>" . esc_html__("Best regards,", 'family-notebook') . "<br>" . esc_html__("The Family Notebook Team", 'family-notebook') . "</p>
            </body>
            </html>
        ";
        /* translators: %s: workspace name */
        $sent = wp_mail($email, sprintf(__("Invitation: Join %s", 'family-notebook'), $workspace_name), $message);
        remove_filter( 'wp_mail_content_type', 'famnb_set_html_mail_content_type' );

        // The site could not send the email: say so, and give the inviter the link to pass on.
        if ( ! $sent ) return rest_ensure_response(['success' => true, 'status' => 'invite_not_sent', 'link' => $invite_link]);
        return rest_ensure_response(['success' => true, 'status' => 'invite_sent_to_new_user']);
    }

    $table_members = $wpdb->prefix . 'famnb_workspace_members';
    $existing = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE workspace_id = %d AND user_id = %d", $table_members, $ws, $u->ID));

    if ($existing == 0) {
        $wpdb->insert($table_members, [
            'workspace_id' => $ws,
            'user_id'      => $u->ID,
            'app_role'     => $requested_role 
        ]);
        
        /* translators: %s: the person's display name */
        $hi_line = sprintf(esc_html__("Hi %s,", 'family-notebook'), esc_html($u->display_name));
        /* translators: %s: workspace name */
        $granted_line = sprintf(esc_html__("You have been granted access to the workspace %s.", 'family-notebook'), "<strong>" . esc_html($workspace_name) . "</strong>");
        $message = "
            <html>
            <body style='font-family: sans-serif; color: #334155;'>
                <h2>" . esc_html__("You've been added to a new workspace!", 'family-notebook') . "</h2>
                <p>" . $hi_line . "</p>
                <p>" . $granted_line . "</p>
                <p><br><a href='" . esc_url($login_url) . "' style='background:#0284c7; color:#fff; padding:10px 20px; text-decoration:none; border-radius:4px; display:inline-block;'>" . esc_html__("Access Your Workspace", 'family-notebook') . "</a><br><br></p>
            </body>
            </html>
        ";
        /* translators: %s: workspace name */
        wp_mail($email, sprintf(__("Update: Access granted to %s", 'family-notebook'), $workspace_name), $message);
    }
    remove_filter( 'wp_mail_content_type', 'famnb_set_html_mail_content_type' );

    return rest_ensure_response(['success' => true, 'status' => 'added_existing_user']);
}

function famnb_api_update_workspace_user_role($request) {
    global $wpdb;
    $ws = intval($request['id']);
    $target_user_id = intval($request['user_id']);
    $current_user_id = get_current_user_id();
    
    $params = $request->get_json_params();
    $new_role = sanitize_text_field($params['role']);

    $allowed_roles = famnb_allowed_roles();
    if (!in_array($new_role, $allowed_roles, true)) return new WP_Error('invalid', __('Invalid role', 'family-notebook'), ['status' => 400]);

    $table_members = $wpdb->prefix . 'famnb_workspace_members';
    $current_user_role = $wpdb->get_var($wpdb->prepare("SELECT app_role FROM %i WHERE workspace_id = %d AND user_id = %d", $table_members, $ws, $current_user_id));

    if (!in_array($current_user_role, ['owner', 'organizer'])) {
        return new WP_Error('forbidden', __('You do not have permission to change roles.', 'family-notebook'), ['status' => 403]);
    }

    $target_role = famnb_get_workspace_role($ws, $target_user_id);
    if (!$target_role) return new WP_Error('not_found', __('That user is not a member of this workspace.', 'family-notebook'), ['status' => 404]);
    // Only owners can grant or take away the owner role.
    if (('owner' === $new_role || 'owner' === $target_role) && 'owner' !== $current_user_role) {
        return new WP_Error('forbidden', __('Only an owner can change owner access.', 'family-notebook'), ['status' => 403]);
    }
    if ('owner' === $target_role && 'owner' !== $new_role && famnb_count_workspace_owners($ws) <= 1) {
        return new WP_Error('last_owner', __('A workspace must keep at least one owner.', 'family-notebook'), ['status' => 400]);
    }

    $wpdb->update(
        $table_members,
        ['app_role' => $new_role],
        ['workspace_id' => $ws, 'user_id' => $target_user_id]
    );

    return rest_ensure_response(['success' => true]);
}

function famnb_api_update_workspace($request) {
    global $wpdb;
    $ws = intval($request['id']);
    $params = $request->get_json_params();
    
    $current_user_id = get_current_user_id();
    $role = $wpdb->get_var($wpdb->prepare("SELECT app_role FROM {$wpdb->prefix}famnb_workspace_members WHERE workspace_id = %d AND user_id = %d", $ws, $current_user_id));
    if ($role !== 'owner') return famnb_forbidden( __('Only owners can edit workspaces.', 'family-notebook') );

    $update = [];
    if(isset($params['name'])) $update['workspace_name'] = sanitize_text_field($params['name']);
    if(isset($params['color'])) $update['theme_color'] = sanitize_hex_color($params['color']);

    if(!empty($update)) {
        $wpdb->update($wpdb->prefix . 'famnb_workspaces', $update, ['id' => $ws]);
    }
    return rest_ensure_response(['success' => true]);
}

function famnb_api_delete_workspace($request) {
    global $wpdb;
    $ws = intval($request['id']);
    
    $current_user_id = get_current_user_id();
    $role = $wpdb->get_var($wpdb->prepare("SELECT app_role FROM {$wpdb->prefix}famnb_workspace_members WHERE workspace_id = %d AND user_id = %d", $ws, $current_user_id));
    if ($role !== 'owner') return famnb_forbidden( __('Only owners can delete workspaces.', 'family-notebook') );

    // To the trash (includes/trash.php): restorable for famnb_trash_days(), then deleted for good.
    famnb_trash_workspace( $ws );
    return rest_ensure_response(['deleted' => true, 'trash_days' => famnb_trash_days()]);
}

// 7. Admin Panel
add_action( 'admin_menu', 'famnb_register_admin_menu' );
function famnb_register_admin_menu() {
    add_menu_page(__('Family Notebook Settings', 'family-notebook'), __('Family Notebook', 'family-notebook'), 'manage_options', 'family-notebook', 'famnb_render_admin_settings', 'dashicons-book', 30);
}

add_action( 'admin_enqueue_scripts', 'famnb_enqueue_admin_assets' );
function famnb_enqueue_admin_assets( $hook ) {
    if ( 'toplevel_page_family-notebook' !== $hook ) {
        return;
    }
    $version = get_file_data( FAMNB_PLUGIN_FILE, array( 'Version' => 'Version' ) )['Version'];
    wp_enqueue_media();
    wp_enqueue_script( 'famnb-admin-settings', FAMNB_PLUGIN_URL . 'assets/js/admin-settings.js', array( 'jquery' ), $version, true );
    wp_localize_script( 'famnb-admin-settings', 'famnbAdminSettings', array(
        'chooseIcon' => __( 'Choose app icon', 'family-notebook' ),
        'useIcon'    => __( 'Use this icon', 'family-notebook' ),
        'defaultIcon' => FAMNB_PLUGIN_URL . 'assets/icon-192.png',
    ) );
}

add_action( 'admin_init', 'famnb_register_plugin_settings' );
function famnb_register_plugin_settings() {
    register_setting( 'famnb_settings_group', 'famnb_app_login_url', [ 'type' => 'string', 'sanitize_callback' => 'esc_url_raw' ] );
    register_setting( 'famnb_settings_group', 'famnb_starter_workspace_id', [ 'type' => 'integer', 'sanitize_callback' => 'absint' ] );
    register_setting( 'famnb_settings_group', 'famnb_offline_mode', [ 'type' => 'string', 'sanitize_callback' => function ( $v ) { return $v ? '1' : '0'; }, 'default' => '0' ] );
    register_setting( 'famnb_settings_group', 'famnb_email_alerts', [ 'type' => 'string', 'sanitize_callback' => function ( $v ) { return $v ? '1' : '0'; }, 'default' => '1' ] );
    register_setting( 'famnb_settings_group', 'famnb_media_quota_mb', [ 'type' => 'integer', 'sanitize_callback' => 'absint', 'default' => 500 ] );
    register_setting( 'famnb_settings_group', 'famnb_media_file_mb', [ 'type' => 'integer', 'sanitize_callback' => function ( $v ) { return max( 1, min( 200, absint( $v ) ) ); }, 'default' => 15 ] );
    register_setting( 'famnb_settings_group', 'famnb_delete_data', [ 'type' => 'string', 'sanitize_callback' => function ( $v ) { return $v ? '1' : '0'; }, 'default' => '0' ] );
    register_setting( 'famnb_settings_group', 'famnb_offline_notice', [ 'type' => 'string', 'sanitize_callback' => 'sanitize_textarea_field', 'default' => '' ] );
    register_setting( 'famnb_settings_group', 'famnb_app_name', [ 'type' => 'string', 'sanitize_callback' => 'famnb_sanitize_app_name', 'default' => '' ] );
    register_setting( 'famnb_settings_group', 'famnb_app_icon_id', [ 'type' => 'integer', 'sanitize_callback' => 'famnb_sanitize_app_icon', 'default' => 0 ] );
    register_setting( 'famnb_settings_group', 'famnb_disabled_blocks', [ 'type' => 'array', 'sanitize_callback' => 'famnb_sanitize_disabled_blocks', 'default' => [] ] );
    register_setting( 'famnb_settings_group', 'famnb_toolbar_roles', [ 'type' => 'array', 'sanitize_callback' => 'famnb_sanitize_toolbar_roles', 'default' => [] ] );
}

function famnb_render_admin_settings() {
    if ( ! current_user_can( 'manage_options' ) ) return;
    
    global $wpdb;
    $workspaces = $wpdb->get_results("SELECT id, workspace_name FROM {$wpdb->prefix}famnb_workspaces ORDER BY workspace_name ASC");
    $workspaces = array_values( array_filter( (array) $workspaces, function ( $w ) { return ! famnb_is_workspace_trashed( (int) $w->id ); } ) );
    $starter_ws = get_option('famnb_starter_workspace_id', 0);
    $current    = famnb_settings_current_tab();
    ?>
    <style>.famnb-tab-panel[hidden] { display: none; }</style>
    <div class="wrap" id="famnb-settings">
        <h1><?php esc_html_e('Family Notebook', 'family-notebook'); ?></h1>
        <?php settings_errors(); ?>
        <nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e('Settings sections', 'family-notebook'); ?>">
            <?php foreach ( famnb_settings_tabs() as $famnb_tab => $famnb_label ) : ?>
                <a class="nav-tab<?php echo $famnb_tab === $current ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( famnb_settings_url( $famnb_tab ) ); ?>" data-tab="<?php echo esc_attr( $famnb_tab ); ?>"<?php echo $famnb_tab === $current ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $famnb_label ); ?></a>
            <?php endforeach; ?>
        </nav>

        <div <?php famnb_settings_panel( 'overview', $current ); ?>>
            <?php famnb_render_health_box(); ?>
            <?php famnb_render_app_page_box(); ?>
        </div>

        <?php /* One form and one settings group for every plain setting: a setting left out of the form would be reset on save. */ ?>
        <form method="post" action="options.php" id="famnb-settings-form">
            <?php settings_fields( 'famnb_settings_group' ); ?>
            <div <?php famnb_settings_panel( 'app', $current ); ?>>
                <table class="form-table" role="presentation">
                <tr valign="top">
                    <th scope="row"><label for="famnb-app-name"><?php esc_html_e('App Name', 'family-notebook'); ?></label></th>
                    <td>
                        <input type="text" id="famnb-app-name" name="famnb_app_name" maxlength="60" value="<?php echo esc_attr( get_option( 'famnb_app_name', '' ) ); ?>" placeholder="<?php esc_attr_e('Family Notebook', 'family-notebook'); ?>" style="width: 100%; max-width: 400px;" />
                        <p class="description"><?php esc_html_e('Shown at the top of the notebook, in the browser tab and under the icon when someone installs the app. Leave empty for "Family Notebook". A short name fits best on a phone home screen.', 'family-notebook'); ?></p>
                    </td>
                </tr>
                <tr valign="top">
                    <th scope="row"><?php esc_html_e('App Icon', 'family-notebook'); ?></th>
                    <td>
                        <?php $famnb_icon_id = famnb_app_icon_id(); ?>
                        <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                            <img id="famnb-app-icon-preview" src="<?php echo esc_url( famnb_app_icon( 192 )[0] ); ?>" alt="" width="64" height="64" style="width: 64px; height: 64px; object-fit: cover; border-radius: 14px; border: 1px solid #dcdcde; background: #fff;" />
                            <input type="hidden" id="famnb-app-icon-id" name="famnb_app_icon_id" value="<?php echo esc_attr( $famnb_icon_id ); ?>" />
                            <button type="button" class="button" id="famnb-app-icon-choose"><?php esc_html_e('Choose from Media Library', 'family-notebook'); ?></button>
                            <button type="button" class="button-link" id="famnb-app-icon-reset"<?php echo $famnb_icon_id ? '' : ' hidden'; ?>><?php esc_html_e('Use the default icon', 'family-notebook'); ?></button>
                        </div>
                        <p class="description"><?php esc_html_e('Shown next to the app name, in the browser tab and on the home screen when someone installs the app. Use a square PNG or JPG, at least 512 by 512 pixels. People who already installed the app may need to reinstall it to see a new icon.', 'family-notebook'); ?></p>
                    </td>
                </tr>
                <tr valign="top">
                    <th scope="row"><?php esc_html_e('App Login URL', 'family-notebook'); ?></th>
                    <td>
                        <input type="url" name="famnb_app_login_url" value="<?php echo esc_attr( famnb_app_url() ); ?>" style="width: 100%; max-width: 400px;" />
                        <p class="description"><?php
                        /* translators: %s: the [family_notebook_app] shortcode */
                        echo sprintf(esc_html__('The address of the page with the %s shortcode. Sign-in links, invitations and emails point here. The Notebook page box on the Overview tab fills it in for you.', 'family-notebook'), '<code>[family_notebook_app]</code>'); ?></p>
                    </td>
                </tr>
                <tr valign="top">
                    <th scope="row"><?php esc_html_e('Starter Kit Workspace', 'family-notebook'); ?></th>
                    <td>
                        <select name="famnb_starter_workspace_id" style="width: 100%; max-width: 400px;">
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
                    <th scope="row"><?php esc_html_e('WordPress Toolbar', 'family-notebook'); ?></th>
                    <td>
                        <fieldset>
                            <legend class="screen-reader-text"><?php esc_html_e('WordPress toolbar on the notebook page', 'family-notebook'); ?></legend>
                            <?php $famnb_toolbar = famnb_toolbar_settings(); ?>
                            <?php foreach ( famnb_toolbar_roles() as $famnb_role => $famnb_label ) : ?>
                                <p>
                                    <label for="famnb-toolbar-<?php echo esc_attr( $famnb_role ); ?>" style="display: inline-block; min-width: 110px;"><?php echo esc_html( $famnb_label ); ?></label>
                                    <select id="famnb-toolbar-<?php echo esc_attr( $famnb_role ); ?>" name="famnb_toolbar_roles[<?php echo esc_attr( $famnb_role ); ?>]">
                                        <?php foreach ( famnb_toolbar_choices() as $famnb_value => $famnb_text ) : ?>
                                            <option value="<?php echo esc_attr( $famnb_value ); ?>" <?php selected( $famnb_toolbar[ $famnb_role ], $famnb_value ); ?>><?php echo esc_html( $famnb_text ); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </p>
                            <?php endforeach; ?>
                        </fieldset>
                        <p class="description"><?php esc_html_e('How the WordPress toolbar behaves on the notebook page for each role. Subscribers and other roles never see it there. The rest of your site is not affected.', 'family-notebook'); ?></p>
                    </td>
                </tr>
                <tr valign="top">
                    <th scope="row"><?php esc_html_e('Offline Use', 'family-notebook'); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="famnb_offline_mode" value="1" <?php checked( famnb_offline_enabled() ); ?> />
                            <?php esc_html_e('Let people use the app without a connection', 'family-notebook'); ?>
                        </label>
                        <p class="description"><?php esc_html_e('Each person can then turn on offline use per device. The app and their notebooks are stored on that device, so it opens quickly on a weak signal and keeps working with none. Edits made offline sync when the connection returns, combined with any changes made meanwhile. The local copy is deleted when they log out or turn it off. Turning this setting off removes the local copy from each device the next time the app opens.', 'family-notebook'); ?></p>
                    </td>
                </tr>
                <tr valign="top">
                    <th scope="row"><?php esc_html_e('Offline Notice', 'family-notebook'); ?></th>
                    <td>
                        <textarea name="famnb_offline_notice" rows="3" style="width: 100%; max-width: 400px;" placeholder="<?php echo esc_attr( famnb_offline_default_notice() ); ?>"><?php echo esc_textarea( get_option( 'famnb_offline_notice', '' ) ); ?></textarea>
                        <p class="description"><?php esc_html_e('Shown before someone turns on offline use, telling them their data will be stored locally on the device. Leave empty for the default text shown above.', 'family-notebook'); ?></p>
                    </td>
                </tr>
                <tr valign="top" id="famnb-email-link">
                    <th scope="row"><?php esc_html_e('Sign-in Link by Email', 'family-notebook'); ?></th>
                    <td>
                        <input type="hidden" name="famnb_email_link" value="0" />
                        <label>
                            <input type="checkbox" name="famnb_email_link" value="1" <?php checked( '0' !== (string) get_option( 'famnb_email_link', '1' ) ); ?> />
                            <?php esc_html_e('Let people sign in with a link sent to their email', 'family-notebook'); ?>
                        </label>
                        <p class="description"><?php esc_html_e('The sign-in card offers to email a sign-in link. The link works once, for 15 minutes. Administrators always use their password. People who installed the app stay signed in for 90 days.', 'family-notebook'); ?></p>
                    </td>
                </tr>
                </table>
            </div>
            <div <?php famnb_settings_panel( 'notes', $current ); ?>>
                <table class="form-table" role="presentation">
                <tr valign="top">
                    <th scope="row"><?php esc_html_e('Blocks', 'family-notebook'); ?></th>
                    <td>
                        <fieldset>
                            <legend class="screen-reader-text"><?php esc_html_e('Blocks people can add to notes', 'family-notebook'); ?></legend>
                            <input type="hidden" name="famnb_disabled_blocks[form]" value="1" />
                            <p style="margin-top:0"><label><input type="checkbox" checked disabled /> <?php esc_html_e('Text', 'family-notebook'); ?></label> <span class="description"><?php esc_html_e('(always on)', 'family-notebook'); ?></span></p>
                            <?php
                            $famnb_off   = famnb_disabled_blocks();
                            $famnb_group = '';
                            foreach ( famnb_block_types() as $famnb_type => $famnb_info ) :
                                if ( $famnb_info['group'] !== $famnb_group ) :
                                    if ( '' !== $famnb_group ) echo '</p>';
                                    $famnb_group = $famnb_info['group'];
                                    echo '<p><strong>' . esc_html( $famnb_group ) . ':</strong> ';
                                endif;
                                ?>
                                <label style="display:inline-block;margin:0 22px 4px 0;white-space:nowrap"><input type="checkbox" name="famnb_disabled_blocks[on][]" value="<?php echo esc_attr( $famnb_type ); ?>" <?php checked( ! in_array( $famnb_type, $famnb_off, true ) ); ?> /> <?php echo esc_html( $famnb_info['label'] ); ?></label>
                            <?php endforeach; ?>
                            </p>
                        </fieldset>
                        <p class="description"><?php esc_html_e('Untick a block to take it out of the Add Block menu and the template gallery. Blocks of that type already in notes are kept and still work.', 'family-notebook'); ?></p>
                    </td>
                </tr>
                <tr valign="top">
                    <th scope="row"><?php esc_html_e('Photos and Files', 'family-notebook'); ?></th>
                    <td>
                        <label><?php esc_html_e('Storage per workspace (MB):', 'family-notebook'); ?>
                            <input type="number" min="0" step="1" name="famnb_media_quota_mb" value="<?php echo esc_attr( (int) get_option( 'famnb_media_quota_mb', 500 ) ); ?>" class="small-text" /></label>
                        &nbsp; <label><?php esc_html_e('Largest file (MB):', 'family-notebook'); ?>
                            <input type="number" min="1" max="200" step="1" name="famnb_media_file_mb" value="<?php echo esc_attr( (int) get_option( 'famnb_media_file_mb', 15 ) ); ?>" class="small-text" /></label>
                        <p class="description"><?php esc_html_e('Photos are shrunk on the person\'s device before upload. Files are stored in a private folder in uploads, never in the Media Library, and are shown only to members of their workspace. Use 0 for no storage limit. Files that no note uses any more are deleted after 30 days.', 'family-notebook'); ?></p>
                    </td>
                </tr>
                <tr valign="top">
                    <th scope="row"><?php esc_html_e('Email Alerts', 'family-notebook'); ?></th>
                    <td>
                        <input type="hidden" name="famnb_email_alerts" value="0" />
                        <label>
                            <input type="checkbox" name="famnb_email_alerts" value="1" <?php checked( famnb_email_alerts_enabled() ); ?> />
                            <?php esc_html_e('Send email alerts to members', 'family-notebook'); ?>
                        </label>
                        <p class="description"><?php esc_html_e('Mentions, comments on notes they take part in, date reminders and an optional weekly digest. Each person chooses which ones they get in the app (workspace menu, Email Alerts). Emails are sent by this site with wp_mail(); if your site cannot send email, install an SMTP plugin.', 'family-notebook'); ?></p>
                    </td>
                </tr>
                <tr valign="top" id="famnb-calendar-feed">
                    <th scope="row"><?php esc_html_e('Calendar Subscriptions', 'family-notebook'); ?></th>
                    <td>
                        <input type="hidden" name="famnb_calendar_feed" value="0" />
                        <label>
                            <input type="checkbox" name="famnb_calendar_feed" value="1" <?php checked( '0' !== (string) get_option( 'famnb_calendar_feed', '1' ) ); ?> />
                            <?php esc_html_e('Let people add the notebook\'s dates to their own calendar', 'family-notebook'); ?>
                        </label>
                        <p class="description"><?php esc_html_e('Each person gets a private calendar address under Upcoming, with the dates from the workspaces they belong to, for Apple, Google or Outlook calendars. Turning this off stops every address.', 'family-notebook'); ?></p>
                    </td>
                </tr>
                <tr valign="top" id="famnb-web-push">
                    <th scope="row"><?php esc_html_e('Notifications', 'family-notebook'); ?></th>
                    <td>
                        <input type="hidden" name="famnb_web_push" value="0" />
                        <label>
                            <input type="checkbox" name="famnb_web_push" value="1" <?php checked( '1' === (string) get_option( 'famnb_web_push', '0' ) ); ?> />
                            <?php esc_html_e('Let people get alerts as notifications on their phones and computers', 'family-notebook'); ?>
                        </label>
                        <p class="description"><?php esc_html_e('Each person turns them on per device under Email Alerts. They get the same alerts as by email (so Email Alerts must be on), and the emails still come. Notifications go encrypted through the browser\'s push service (Apple, Google, Mozilla or Microsoft), which cannot read them. iPhone and iPad need the app on the Home Screen (iOS 16.4 or later).', 'family-notebook'); ?></p>
                        <?php if ( ! famnb_push_supported() ) : ?><p class="description"><strong><?php esc_html_e('This server\'s PHP cannot encrypt notifications (it needs PHP 7.3 or later with OpenSSL), so none will be sent.', 'family-notebook'); ?></strong></p><?php endif; ?>
                    </td>
                </tr>
                </table>
            </div>
            <div <?php famnb_settings_panel( 'advanced', $current ); ?>>
                <table class="form-table" role="presentation">
                <tr valign="top">
                    <th scope="row"><?php esc_html_e('When the plugin is deleted', 'family-notebook'); ?></th>
                    <td>
                        <input type="hidden" name="famnb_delete_data" value="0" />
                        <label><input type="checkbox" name="famnb_delete_data" value="1" <?php checked( '1', get_option( 'famnb_delete_data', '0' ) ); ?> />
                            <?php esc_html_e('Delete all notebook data too', 'family-notebook'); ?></label>
                        <p class="description"><?php esc_html_e('Off (recommended): deleting the plugin keeps every workspace, note, photo, file and setting, so installing it again brings everything back. On: deleting the plugin removes all of it for good. People keep their WordPress accounts either way. Export a backup first if you might want it later.', 'family-notebook'); ?></p>
                    </td>
                </tr>
                </table>
            </div>
            <div <?php famnb_settings_panel( 'app notes advanced', $current ); ?>>
                <?php submit_button(); ?>
            </div>
        </form>

        <div <?php famnb_settings_panel( 'backup', $current ); ?>>
        <h2><?php esc_html_e('Data Management & Backups', 'family-notebook'); ?></h2>
        <p><?php
        /* translators: %s: a note about other migration plugins */
        echo sprintf(esc_html__('Use these tools to backup your Family Notebook data or migrate it to a completely different WordPress website. %s', 'family-notebook'), '<em>' . esc_html__('Note: Standard WordPress migration plugins (like UpdraftPlus) will already include this data automatically.', 'family-notebook') . '</em>'); ?></p>
        
        <?php if (isset($_GET['import']) && $_GET['import'] === 'success'): // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks which notice to show. ?>
            <div class="notice notice-success is-dismissible"><p><strong><?php esc_html_e('Success!', 'family-notebook'); ?></strong> <?php esc_html_e('App data imported. People whose email has an account on this site keep their places; workspaces without an owner from the backup are yours.', 'family-notebook'); ?></p></div>
        <?php endif; ?>

        <table class="form-table">
            <tr valign="top">
                <th scope="row"><?php esc_html_e('Export Backup', 'family-notebook'); ?></th>
                <td>
                    <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
                        <input type="hidden" name="action" value="famnb_export_app_data">
                        <?php wp_nonce_field('famnb_export_nonce'); ?>
                        
                        <p style="margin-bottom: 10px;"><strong><?php esc_html_e('Select Workspaces to Export:', 'family-notebook'); ?></strong></p>
                        
                        <label style="display:block; margin-bottom:5px;">
                            <input type="checkbox" id="famnb_export_all" checked> 
                            <em><?php esc_html_e('Select All', 'family-notebook'); ?></em>
                        </label>
                        
                        <div id="famnb_export_checklist" style="margin-left: 20px; margin-bottom: 15px; max-height: 150px; overflow-y: auto; border: 1px solid #e2e8f0; padding: 10px; border-radius: 4px; background: #fff; max-width: 400px;">
                            <?php foreach($workspaces as $ws): ?>
                                <label style="display:block; margin-bottom: 4px;">
                                    <input type="checkbox" name="famnb_export_workspaces[]" value="<?php echo esc_attr($ws->id); ?>" class="fn-ws-checkbox" checked>
                                    <?php echo esc_html($ws->workspace_name); ?>
                                </label>
                            <?php endforeach; ?>
                        </div>


                        <label style="display:block; margin-bottom:5px;"><input type="checkbox" name="famnb_export_files" value="1" checked> <?php esc_html_e('Include photos and files', 'family-notebook'); ?></label>
                        <label style="display:block; margin-bottom:15px;"><input type="checkbox" name="famnb_export_settings" value="1" checked> <?php esc_html_e('Include settings (app name and icon, blocks, offline, email alerts, storage)', 'family-notebook'); ?></label>

                        <button type="submit" class="button button-primary" style="background: #10b981; border-color: #059669;">
                            <?php esc_html_e('Download Backup (.json)', 'family-notebook'); ?>
                        </button>
                        <p class="description"><?php esc_html_e('Downloads a backup of the selected workspaces: folders, notes, templates, comments and workspace cards, and (if ticked) private photos and files and the notebook settings. With photos and files the backup can be large. It holds your family\'s notes: keep it somewhere safe.', 'family-notebook'); ?></p>
                    </form>
                    </td>
            </tr>
            <tr valign="top">
                <th scope="row"><?php esc_html_e('Import Data', 'family-notebook'); ?></th>
                <td>
                    <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" enctype="multipart/form-data" onsubmit="return confirm('<?php echo esc_js(__('WARNING: Are you sure you want to import this data? It will add new workspaces to your database.', 'family-notebook')); ?>');">
                        <input type="hidden" name="action" value="famnb_import_app_data">
                        <?php wp_nonce_field('famnb_import_nonce'); ?>
                        
                        <input type="file" name="famnb_import_file" accept=".json" required />
                        <label style="display:block; margin:8px 0;"><input type="checkbox" name="famnb_import_settings" value="1"> <?php esc_html_e('Also restore the settings in the backup (replaces this site\'s app name, icon, blocks, offline, email and storage settings)', 'family-notebook'); ?></label>
                        <button type="submit" class="button button-secondary"><?php esc_html_e('Upload & Import', 'family-notebook'); ?></button>
                        <p class="description"><?php
                        /* translators: %s: the word "Important:" in bold */
                        echo sprintf(esc_html__('Select a .json file previously generated by the Export tool. %s User accounts are not part of the backup. Members whose email already has an account on this site get their places back; invite the others again. Workspaces whose owner has no account here are given to you.', 'family-notebook'), '<strong>' . esc_html__('Important:', 'family-notebook') . '</strong>'); ?></p>
                    </form>
                    </td>
            </tr>
        </table>
        </div>

        <div <?php famnb_settings_panel( 'advanced', $current ); ?>>
            <hr style="margin: 32px 0;">
            <?php if ( isset( $_GET['message'] ) && 'reassigned' === $_GET['message'] ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks which notice to show. ?>
                <div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'The workspace has its new owner.', 'family-notebook' ); ?></p></div>
            <?php endif; ?>
        <h2><?php esc_html_e('Emergency Workspace Reassignment', 'family-notebook'); ?></h2>
        <p><?php esc_html_e('If an owner is deleted from your WordPress site, use this tool to assign a workspace to a new user account.', 'family-notebook'); ?></p>
        
        <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
            <input type="hidden" name="action" value="famnb_reassign_workspace">
            <?php wp_nonce_field('famnb_reassign_nonce'); ?>
            <table class="form-table">
                <tr valign="top">
                    <th scope="row"><?php esc_html_e('Select Workspace', 'family-notebook'); ?></th>
                    <td>
                        <select name="famnb_workspace_id" style="width: 100%; max-width: 400px;" required>
                            <?php foreach($workspaces as $ws): ?>
                                <option value="<?php echo esc_attr($ws->id); ?>"><?php echo esc_html($ws->workspace_name); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                </tr>
                <tr valign="top">
                    <th scope="row"><?php esc_html_e('New Owner Email', 'family-notebook'); ?></th>
                    <td>
                        <input type="email" name="famnb_new_owner_email" required style="width: 100%; max-width: 400px;" placeholder="user@domain.com" />
                    </td>
                </tr>
            </table>
            <?php submit_button(__('Assign New Owner', 'family-notebook'), 'secondary'); ?>
        </form>
        </div>
    </div>
    <?php
}

add_action('init', 'famnb_capture_join_code');
function famnb_capture_join_code() {
    // Invitation links: famnb_join, or fn_join in links sent before version 1.2.
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- A join code from an emailed link; it is checked against the workspace on login.
    $code = '';
    if ( ! empty( $_GET['famnb_join'] ) ) {
        $code = sanitize_text_field( wp_unslash( $_GET['famnb_join'] ) );
    } elseif ( ! empty( $_GET['fn_join'] ) ) {
        $code = sanitize_text_field( wp_unslash( $_GET['fn_join'] ) );
    }
    // phpcs:enable
    if ( '' !== $code ) {
        // Kept for an hour so the Join card still shows after signing in or signing up.
        setcookie('famnb_pending_join_code', famnb_clean_join_code( $code ), time() + 3600, COOKIEPATH, COOKIE_DOMAIN);
    }
}

add_action('parse_request', 'famnb_serve_pwa_assets');
function famnb_serve_pwa_assets() {
    $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

    if (strpos($request_uri, 'fn-manifest.json') !== false) {
        header('Content-Type: application/json');
        echo wp_json_encode( famnb_manifest() );
        exit;
    }

    if (strpos($request_uri, 'fn-sw.js') !== false) {
        header('Content-Type: application/javascript');
        header('Service-Worker-Allowed: /'); 
        header('Cache-Control: no-cache');
        echo famnb_service_worker_js(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JavaScript file served as application/javascript.
        exit;
    }
}

/**
 * App name and icon (admin settings famnb_app_name and famnb_app_icon_id).
 * Used in the notebook header, the browser tab and the installed app.
 * Empty settings keep "Family Notebook" and the bundled icon.
 */
function famnb_app_name() {
    $name = trim( (string) get_option( 'famnb_app_name', '' ) );
    return '' !== $name ? $name : __( 'Family Notebook', 'family-notebook' );
}

/** Name under the icon on a home screen: the custom name, or "Notebook". */
function famnb_app_short_name() {
    $name = trim( (string) get_option( 'famnb_app_name', '' ) );
    return '' !== $name ? $name : __( 'Notebook', 'family-notebook' );
}

function famnb_sanitize_app_name( $value ) {
    $value = sanitize_text_field( (string) $value );
    return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, 60 ) : substr( $value, 0, 60 );
}

/** Keeps the attachment id only if it is an image, and makes its square app icon sizes. */
function famnb_sanitize_app_icon( $value ) {
    $id = absint( $value );
    if ( ! $id || ! wp_attachment_is_image( $id ) ) {
        return 0;
    }
    famnb_make_app_icon_sizes( $id );
    return $id;
}

/** Sizes the installed app needs: 192 and 512 (manifest), 180 (iPhone home screen). */
function famnb_app_icon_sizes() {
    return array( 180, 192, 512 );
}

/**
 * Creates square, cropped copies of the chosen image for the app icon and records them
 * in the attachment's metadata, so WordPress deletes them with the image.
 */
function famnb_make_app_icon_sizes( $id ) {
    $file = get_attached_file( $id );
    $meta = wp_get_attachment_metadata( $id );
    if ( ! $file || ! file_exists( $file ) || ! is_array( $meta ) ) {
        return;
    }
    if ( ! function_exists( 'image_make_intermediate_size' ) ) {
        require_once ABSPATH . 'wp-admin/includes/image.php';
    }
    $changed = false;
    foreach ( famnb_app_icon_sizes() as $size ) {
        $key = 'famnb-app-icon-' . $size;
        if ( ! empty( $meta['sizes'][ $key ]['file'] ) && file_exists( path_join( dirname( $file ), $meta['sizes'][ $key ]['file'] ) ) ) {
            continue;
        }
        $made = image_make_intermediate_size( $file, $size, $size, true );
        if ( $made ) {
            $meta['sizes'][ $key ] = $made;
            $changed = true;
        }
    }
    if ( $changed ) {
        wp_update_attachment_metadata( $id, $meta );
    }
}

/** The chosen icon's attachment id, or 0 for the bundled icon. */
function famnb_app_icon_id() {
    $id = absint( get_option( 'famnb_app_icon_id', 0 ) );
    return ( $id && wp_attachment_is_image( $id ) ) ? $id : 0;
}

/**
 * The app icon at a size (180, 192 or 512): array( url, width, height, mime type ).
 * Falls back to the closest copy WordPress has when the image was too small to crop.
 */
function famnb_app_icon( $size ) {
    $id = famnb_app_icon_id();
    if ( $id ) {
        $src = wp_get_attachment_image_src( $id, 'famnb-app-icon-' . $size );
        if ( ! $src || empty( $src[1] ) ) {
            $src = wp_get_attachment_image_src( $id, array( $size, $size ) );
        }
        if ( $src && ! empty( $src[0] ) ) {
            $type = wp_check_filetype( wp_parse_url( $src[0], PHP_URL_PATH ) );
            return array( $src[0], (int) $src[1], (int) $src[2], $type['type'] ? $type['type'] : 'image/png' );
        }
    }
    $bundled = $size > 192 ? 512 : 192;
    return array( FAMNB_PLUGIN_URL . 'assets/icon-' . $bundled . '.png', $bundled, $bundled, 'image/png' );
}

// With a custom name, the notebook page's browser tab shows it instead of the page title.
add_filter( 'document_title_parts', 'famnb_app_document_title' );
function famnb_app_document_title( $parts ) {
    if ( '' !== trim( (string) get_option( 'famnb_app_name', '' ) ) && famnb_is_app_page() ) {
        $parts['title'] = famnb_app_name();
    }
    return $parts;
}

// With a custom icon, the notebook page's browser tab shows it instead of the site icon.
add_action( 'wp_head', 'famnb_app_tab_icon', 1 );
function famnb_app_tab_icon() {
    if ( ! famnb_app_icon_id() || ! famnb_is_app_page() ) {
        return;
    }
    remove_action( 'wp_head', 'wp_site_icon', 99 );
    $icon = famnb_app_icon( 192 );
    echo '<link rel="icon" href="' . esc_url( $icon[0] ) . '" sizes="' . esc_attr( $icon[1] . 'x' . $icon[2] ) . '">' . "\n";
}

/**
 * Offline use (admin setting famnb_offline_mode; each person opts in per device).
 */
function famnb_offline_enabled() {
    return '1' === get_option( 'famnb_offline_mode', '0' );
}

function famnb_offline_default_notice() {
    return __( 'Your notebooks will be stored locally on this device so they open quickly and keep working without a connection. Changes you make offline sync when you are back online. Only turn this on for a device you trust.', 'family-notebook' );
}

function famnb_offline_notice() {
    $notice = trim( (string) get_option( 'famnb_offline_notice', '' ) );
    return '' !== $notice ? $notice : famnb_offline_default_notice();
}

/**
 * The service worker. With offline use on, it answers the app page and its
 * scripts/styles from the copy the app stored on the device (fn-shell-* cache)
 * when the network is down or slow. With it off, it deletes any stored copy.
 */
function famnb_service_worker_js() {
    $offline = famnb_offline_enabled() ? 'true' : 'false';
    $js = file_get_contents( FAMNB_PLUGIN_DIR . 'assets/js/sw.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading the plugin's own file.
    return str_replace( '__FAMNB_OFFLINE__', $offline, (string) $js );
}

// The app page tells the service worker to drop the stored copy when nobody is signed in.
add_action( 'template_redirect', 'famnb_offline_page_header' );
function famnb_offline_page_header() {
    global $post;
    if ( is_singular() && is_a( $post, 'WP_Post' ) && has_shortcode( $post->post_content, 'family_notebook_app' ) ) {
        header( 'X-FN-Offline: ' . ( is_user_logged_in() ? 'ok' : 'wipe' ) );
    }
}

// Logging out wipes this browser's offline copy on the next page it shows.
add_action( 'wp_logout', 'famnb_offline_flag_logout' );
function famnb_offline_flag_logout() {
    if ( ! headers_sent() ) {
        setcookie( 'famnb_offline_wipe', '1', time() + DAY_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), false );
    }
}

add_action( 'wp_footer', 'famnb_offline_wipe_script', 1 );
add_action( 'login_footer', 'famnb_offline_wipe_script', 1 );
add_action( 'admin_footer', 'famnb_offline_wipe_script', 1 );
function famnb_offline_wipe_script() {
    if ( empty( $_COOKIE['famnb_offline_wipe'] ) || is_user_logged_in() ) return;
    $path = wp_json_encode( COOKIEPATH ? COOKIEPATH : '/' );
    $js = "
    (function () {
        function wipe() { try {
            if (window.caches) caches.keys().then(function (names) { names.forEach(function (n) { if (n.indexOf('fn-shell-') === 0) caches.delete(n); }); });
            if (window.indexedDB && indexedDB.databases) indexedDB.databases().then(function (dbs) { dbs.forEach(function (d) { if (d.name && d.name.indexOf('fn-offline-') === 0) indexedDB.deleteDatabase(d.name); }); });
            Object.keys(localStorage).forEach(function (k) { if (k.indexOf('fn-offline-prefetched-') === 0) localStorage.removeItem(k); });
        } catch (e) {} }
        wipe();
        setTimeout(wipe, 3000); // again, after any background refresh still in flight
        document.cookie = 'famnb_offline_wipe=; Max-Age=0; path=' + " . $path . ";
    })();
    ";
    wp_print_inline_script_tag( $js );
}
add_action('admin_post_famnb_reassign_workspace', 'famnb_reassign_workspace');
function famnb_reassign_workspace() {
    if (!current_user_can('manage_options')) wp_die(esc_html__('Unauthorized', 'family-notebook'));
    check_admin_referer('famnb_reassign_nonce');

    global $wpdb;
    $ws_id = isset( $_POST['famnb_workspace_id'] ) ? intval( $_POST['famnb_workspace_id'] ) : 0;
    $email = isset( $_POST['famnb_new_owner_email'] ) ? sanitize_email( wp_unslash( $_POST['famnb_new_owner_email'] ) ) : '';
    $user = get_user_by('email', $email);

    if (!$user) wp_die(esc_html__('User not found with that email.', 'family-notebook'));

    $table = $wpdb->prefix . 'famnb_workspace_members';
    $existing = $wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE workspace_id = %d AND user_id = %d", $table, $ws_id, $user->ID));

    if ($existing) {
        $wpdb->update($table, ['app_role' => 'owner'], ['id' => $existing]);
    } else {
        $wpdb->insert($table, ['workspace_id' => $ws_id, 'user_id' => $user->ID, 'app_role' => 'owner']);
    }

    wp_safe_redirect(admin_url('admin.php?page=family-notebook&tab=advanced&message=reassigned')); exit;
}

add_action('wp_head', 'famnb_inject_pwa_meta_tags');
function famnb_inject_pwa_meta_tags() {
    global $post;
    if ( is_a( $post, 'WP_Post' ) && has_shortcode( $post->post_content, 'family_notebook_app' ) ) {
        $icon_url = famnb_app_icon( famnb_app_icon_id() ? 180 : 192 )[0];
        echo "\n";
        echo '<link rel="apple-touch-icon" href="' . esc_url($icon_url) . '">' . "\n";
        echo '<meta name="apple-mobile-web-app-capable" content="yes">' . "\n";
        echo '<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">' . "\n";
        echo '<meta name="apple-mobile-web-app-title" content="' . esc_attr( famnb_app_short_name() ) . '">' . "\n";
    }
}


add_shortcode( 'family_notebook_app', 'famnb_render_app_shortcode' );
function famnb_render_app_shortcode() {
    if ( famnb_in_page_builder() ) {
        return '<div class="famnb-builder-placeholder" style="padding: 32px 20px; border: 2px dashed #cbd5e1; border-radius: 12px; background: #f8fafc; color: #475569; text-align: center; font-family: sans-serif;"><strong style="display: block; font-size: 18px; color: #1e293b; margin-bottom: 6px;">' . esc_html( famnb_app_name() ) . '</strong>' . esc_html__( 'The app shows here when you view the page.', 'family-notebook' ) . '</div>';
    }

    // A delete-my-account link, or the page after a deletion (includes/privacy.php).
    $famnb_delete_card = famnb_render_delete_card();
    if ( '' !== $famnb_delete_card ) {
        return $famnb_delete_card;
    }

    // An invitation link: create an account, sign in, or accept (includes/invite-signup.php).
    $famnb_invite_card = famnb_render_invite_card();
    if ( '' !== $famnb_invite_card ) {
        return $famnb_invite_card;
    }

    if ( ! is_user_logged_in() ) {
        ob_start();
        ?>
        <div class="fn-login-card" style="max-width: 400px; margin: 40px auto; padding: 30px; background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.1); font-family: sans-serif;">
            <h2 style="text-align: center; color: #1e293b; margin-top: 0; margin-bottom: 25px;"><?php echo esc_html( famnb_app_name() ); ?></h2>
            <?php
            // A sign-in link: asking for one, or following one (includes/email-link.php).
            $famnb_link_body = famnb_email_link_card_body();
            if ( '' !== $famnb_link_body ) {
                echo $famnb_link_body . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built.
                return ob_get_clean();
            }
            // "Forgot Password?" and the reset link open in this card (includes/sign-in.php).
            $famnb_pw_body = famnb_password_card_body();
            if ( '' !== $famnb_pw_body ) {
                echo $famnb_pw_body . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built.
                return ob_get_clean();
            }
            if ( shortcode_exists( 'nextend_social_login' ) ) {
                echo '<div style="display: flex; justify-content: center; margin-bottom: 25px;">' . do_shortcode( '[nextend_social_login provider="google"]' ) . '</div>';
                echo '<div style="display: flex; align-items: center; text-align: center; color: #64748b; font-size: 14px; margin-bottom: 20px;">
                        <div style="flex: 1; border-bottom: 1px solid #e2e8f0;"></div>
                        <span style="padding: 0 10px;">' . esc_html__('or login with email', 'family-notebook') . '</span>
                        <div style="flex: 1; border-bottom: 1px solid #e2e8f0;"></div>
                      </div>';
            }
            ?>

            <?php
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks the message to show.
            if ( ! empty( $_GET['famnb_login_error'] ) ) :
                ?>
                <p class="fn-login-error" role="alert" style="padding: 10px 12px; margin: 0 0 15px; background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; border-radius: 6px; font-size: 14px;"><?php esc_html_e( 'That email or password is not right. Please try again, or use Forgot Password.', 'family-notebook' ); ?></p>
            <?php endif; ?>
            <form name="loginform" id="loginform" action="<?php echo esc_url( site_url( 'wp-login.php', 'login_post' ) ); ?>" method="post">
                <input type="hidden" name="famnb_login" value="1" />
                <p style="margin-bottom: 15px;">
                    <label for="user_login" style="display: block; font-size: 14px; color: #475569; margin-bottom: 5px; font-weight: bold;"><?php esc_html_e('Email or Username', 'family-notebook'); ?></label>
                    <input type="text" name="log" id="user_login" value="" style="width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 4px; box-sizing: border-box; font-size: 16px;" required />
                </p>
                <p style="margin-bottom: 20px;">
                    <label for="user_pass" style="display: block; font-size: 14px; color: #475569; margin-bottom: 5px; font-weight: bold;"><?php esc_html_e('Password', 'family-notebook'); ?></label>
                    <input type="password" name="pwd" id="user_pass" value="" style="width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 4px; box-sizing: border-box; font-size: 16px;" required />
                </p>
                <?php
                /** Fields other plugins add to the sign-in form (CAPTCHA, login limits, two-factor), as on wp-login.php. */
                do_action( 'login_form' );
                ?>
                <p style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                    <label style="font-size: 14px; color: #475569; cursor: pointer;">
                        <input name="rememberme" type="checkbox" id="rememberme" value="forever" style="margin-right: 5px;" /> <?php esc_html_e('Remember Me', 'family-notebook'); ?>
                    </label>
                    <a href="<?php echo esc_url( add_query_arg( 'famnb_lost', '1', get_permalink() ) ); ?>" style="font-size: 14px; color: #0369a1; text-decoration: none;"><?php esc_html_e('Forgot Password?', 'family-notebook'); ?></a>
                </p>
                <p style="margin: 0;">
                    <input type="submit" name="wp-submit" id="wp-submit" value="<?php esc_attr_e('Log In', 'family-notebook'); ?>" style="width: 100%; background-color: #0f172a; color: white; border: none; padding: 12px; border-radius: 4px; font-weight: bold; cursor: pointer; font-size: 16px;" />
                    <?php
                    $famnb_back = get_permalink();
                    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a join code from an invite link, kept so the Join card shows after signing in.
                    $famnb_code = isset( $_GET['famnb_join'] ) ? famnb_clean_join_code( sanitize_text_field( wp_unslash( $_GET['famnb_join'] ) ) ) : '';
                    if ( '' !== $famnb_code ) {
                        $famnb_back = add_query_arg( 'famnb_join', $famnb_code, $famnb_back );
                    }
                    ?>
                    <input type="hidden" name="redirect_to" value="<?php echo esc_url( $famnb_back ); ?>" />
                    <input type="hidden" name="famnb_installed" value="0" class="fn-installed-flag" />
                </p>
            </form>
            <?php
            echo famnb_email_link_offer(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_url and esc_html.
            echo famnb_installed_app_script(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed script.
            ?>
        </div>
        <?php
        return ob_get_clean();
    }
    
    return '
        <div class="fn-native-app-header">
            ' . ( famnb_app_icon_id() ? '<img class="fn-native-app-icon" src="' . esc_url( famnb_app_icon( 192 )[0] ) . '" alt="" width="28" height="28">' : '' ) . '
            <h1>' . esc_html( famnb_app_name() ) . '</h1>
        </div>
        <div id="family-notebook-root">' . esc_html__('Loading...', 'family-notebook') . '</div>
    ';
}

register_activation_hook( __FILE__, 'famnb_plugin_activation' );

/** Translations shipped in languages/ (a translation from translate.wordpress.org, if any, comes first). */
add_action( 'init', 'famnb_load_textdomain', 1 );
function famnb_load_textdomain() {
    load_plugin_textdomain( 'family-notebook', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' ); // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- The GitHub build ships its own languages folder.
}
register_deactivation_hook( __FILE__, 'famnb_plugin_deactivation' );
/** Stop the daily email job; it is scheduled again on the next page load after reactivation. */
function famnb_plugin_deactivation() {
    wp_clear_scheduled_hook( 'famnb_daily_emails' );
    wp_clear_scheduled_hook( 'famnb_media_cleanup' );
    wp_clear_scheduled_hook( 'famnb_trash_purge' );
}
function famnb_plugin_activation( $network_wide = false ) {
    // Multisite: each site keeps its own notebook, so the plugin is activated on each site that
    // needs it, never for the whole network at once.
    if ( is_multisite() && $network_wide ) {
        wp_die(
            esc_html__( 'Family Notebook keeps one notebook per site. Activate it on each site that needs it (Sites > the site > Plugins), not for the whole network.', 'family-notebook' ),
            esc_html__( 'Activate per site', 'family-notebook' ),
            array( 'back_link' => true )
        );
    }
    $moved = famnb_migrate_legacy_data();
    famnb_create_custom_tables();
    if ( $moved ) {
        update_option( 'famnb_data_version', FAMNB_DATA_VERSION );
    }
    famnb_install_bundled_starter_kit();
}

function famnb_install_bundled_starter_kit() {
    global $wpdb;
    $existing_starter = get_option('famnb_starter_workspace_id', 0);
    if ($existing_starter > 0) return;

    $json_path = FAMNB_PLUGIN_DIR . 'starter-kit.json';
    if (!file_exists($json_path)) $json_path = FAMNB_PLUGIN_DIR . 'assets/starter-kit.json';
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
    
    $wpdb->insert($wpdb->prefix . 'famnb_workspaces', [
        'workspace_name' => sanitize_text_field($ws['workspace_name']),
        'theme_color'    => sanitize_text_field($ws['theme_color']),
        'join_code'      => famnb_generate_join_code(),
        'created_by'     => $owner_id
    ]);
    
    $new_ws_id = $wpdb->insert_id;
    $workspace_map[$ws['id']] = $new_ws_id;

    $wpdb->insert($wpdb->prefix . 'famnb_workspace_members', [
        'workspace_id' => $new_ws_id, 
        'user_id'      => $owner_id, 
        'app_role'     => 'owner'
    ]);

    update_option('famnb_starter_workspace_id', $new_ws_id);

    if (!empty($data['templates'])) {
        foreach ($data['templates'] as $t) {
            if ($t['workspace_id'] == $ws['id'] || $t['workspace_id'] == 0) {
                $new_template_id = famnb_import_template( $t, $new_ws_id );
            }
        }
    }

    if (!empty($data['notes'])) {
        foreach ($data['notes'] as $n) {
            if ($n['workspace_id'] == $ws['id']) {
                $new_note_id = wp_insert_post([
                    'post_title'   => sanitize_text_field($n['title']), 
                    'post_content' => famnb_encode_note_content($n['content']), 
                    'post_type'    => 'famnb_note_page', 
                    'post_status'  => 'publish', 
                    'post_parent'  => 0 
                ]);
                $note_map[$n['old_id']] = $new_note_id;
                update_post_meta($new_note_id, '_famnb_workspace_id', $new_ws_id);
                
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
function famnb_create_custom_tables() {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    
    $charset_collate = $wpdb->get_charset_collate();

    dbDelta("CREATE TABLE {$wpdb->prefix}famnb_workspaces (id bigint(20) NOT NULL AUTO_INCREMENT, workspace_name varchar(255) NOT NULL, theme_color varchar(7) NOT NULL, join_code varchar(12) NOT NULL, created_by bigint(20) NOT NULL, PRIMARY KEY (id)) $charset_collate;");
    // Indexes (1.3.2): every request looks members up by workspace or by person.
    dbDelta("CREATE TABLE {$wpdb->prefix}famnb_workspace_members (
  id bigint(20) NOT NULL AUTO_INCREMENT,
  workspace_id bigint(20) NOT NULL,
  user_id bigint(20) NOT NULL,
  app_role varchar(50) NOT NULL,
  PRIMARY KEY  (id),
  KEY workspace_id (workspace_id),
  KEY user_id (user_id)
) $charset_collate;");
    update_option( 'famnb_schema_version', FAMNB_SCHEMA_VERSION, false );
}

/** Table layout version: bump it when famnb_create_custom_tables() changes. */
define( 'FAMNB_SCHEMA_VERSION', 2 );

// Plugin updates don't run the activation hook: bring the tables up to date once.
add_action( 'admin_init', 'famnb_maybe_update_schema' );
add_action( 'rest_api_init', 'famnb_maybe_update_schema' );
function famnb_maybe_update_schema() {
    if ( (int) get_option( 'famnb_schema_version', 1 ) < FAMNB_SCHEMA_VERSION ) {
        famnb_create_custom_tables();
    }
}

/**
 * Before 1.2 the plugin stored its data under the prefix "fn_". This moves
 * tables, post types, post meta and options to the "famnb_" names, once.
 */
define( 'FAMNB_DATA_VERSION', 2 );

add_action( 'plugins_loaded', 'famnb_maybe_migrate_legacy_data' );
function famnb_maybe_migrate_legacy_data() {
    if ( (int) get_option( 'famnb_data_version', 0 ) >= FAMNB_DATA_VERSION ) {
        return;
    }
    // One request at a time: add_option() fails if another request holds the lock.
    // A lock older than five minutes is left over from a request that died.
    $lock = (int) get_option( 'famnb_migration_lock', 0 );
    if ( $lock && $lock > time() - 300 ) {
        return;
    }
    if ( $lock ) {
        delete_option( 'famnb_migration_lock' );
    }
    if ( ! add_option( 'famnb_migration_lock', time(), '', false ) ) {
        return;
    }
    // Try again on the next request if the workspace tables could not be moved yet.
    if ( famnb_migrate_legacy_data() ) {
        update_option( 'famnb_data_version', FAMNB_DATA_VERSION );
    }
    delete_option( 'famnb_migration_lock' );
}

function famnb_table_exists( $table ) {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema check during a one-time upgrade.
    return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
}

function famnb_migrate_legacy_data() {
    global $wpdb;

    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- One-time rename of the plugin's own data.
    // Copy rather than rename: RENAME is not available on every database drop-in.
    $columns = array(
        'workspaces'        => '`id`, `workspace_name`, `theme_color`, `join_code`, `created_by`',
        'workspace_members' => '`id`, `workspace_id`, `user_id`, `app_role`',
    );
    $moved = true;
    foreach ( $columns as $name => $cols ) {
        $old = $wpdb->prefix . 'fn_' . $name;
        $new = $wpdb->prefix . 'famnb_' . $name;
        if ( ! famnb_table_exists( $old ) ) {
            continue;
        }
        famnb_create_custom_tables();
        $old_count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $old ) );
        if ( 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $new ) ) && $old_count > 0 ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $cols is a fixed column list.
            $wpdb->query( $wpdb->prepare( "INSERT INTO %i ($cols) SELECT $cols FROM %i", $new, $old ) );
        }
        if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $new ) ) === $old_count ) {
            $wpdb->query( $wpdb->prepare( 'DROP TABLE %i', $old ) );
        } else {
            $moved = false;
        }
    }

    foreach ( array( 'note_page', 'template' ) as $type ) {
        $wpdb->update( $wpdb->posts, array( 'post_type' => 'famnb_' . $type ), array( 'post_type' => 'fn_' . $type ) );
    }
    foreach ( array( 'workspace_id', 'rev' ) as $key ) {
        $wpdb->update( $wpdb->postmeta, array( 'meta_key' => '_famnb_' . $key ), array( 'meta_key' => '_fn_' . $key ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-time rename.
    }
    // phpcs:enable

    foreach ( array( 'app_login_url', 'starter_workspace_id', 'offline_mode', 'offline_notice' ) as $name ) {
        $value = get_option( 'fn_' . $name, null );
        if ( null !== $value ) {
            update_option( 'famnb_' . $name, $value );
            delete_option( 'fn_' . $name );
        }
    }

    wp_cache_flush();
    return $moved;
}

add_action('admin_post_famnb_export_app_data', 'famnb_export_app_data');
function famnb_export_app_data() {
    if (!current_user_can('manage_options')) wp_die(esc_html__('Unauthorized', 'family-notebook'));
    check_admin_referer('famnb_export_nonce'); 

    global $wpdb;

    $selected_ws = famnb_backup_workspace_ids( isset($_POST['famnb_export_workspaces']) ? array_map('intval', (array) $_POST['famnb_export_workspaces']) : [] );
    
    if (empty($selected_ws)) wp_die(esc_html__('Please select at least one workspace to export.', 'family-notebook'));

    $ws_placeholders = implode(',', array_fill(0, count($selected_ws), '%d'));

    $data = [
        'version' => '1.0.0',
        'export_date' => current_time('mysql'),
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $ws_placeholders is a list of %d placeholders.
        'workspaces' => $wpdb->get_results($wpdb->prepare("SELECT id, workspace_name, theme_color FROM {$wpdb->prefix}famnb_workspaces WHERE id IN ($ws_placeholders)", ...$selected_ws), ARRAY_A),
        'members' => $wpdb->get_results($wpdb->prepare("SELECT m.workspace_id, m.app_role, u.user_email FROM {$wpdb->prefix}famnb_workspace_members m INNER JOIN {$wpdb->users} u ON m.user_id = u.ID WHERE m.workspace_id IN ($ws_placeholders)", ...$selected_ws), ARRAY_A),
        // phpcs:enable
        'cards' => [],
        'notes' => [],
        'templates' => []
    ];

    $notes = get_posts([
        'post_type' => 'famnb_note_page', 
        'posts_per_page' => -1, 
        'post_status' => 'any',
        'meta_query' => [['key' => '_famnb_workspace_id', 'value' => $selected_ws, 'compare' => 'IN']]
    ]);
    
    foreach ($selected_ws as $sel_ws) {
        $data['cards'][(string) $sel_ws] = famnb_workspace_card($sel_ws);
    }

    foreach($notes as $n) {
        $data['notes'][] = ['old_id' => $n->ID, 'title' => $n->post_title, 'content' => $n->post_content, 'parent_id' => $n->post_parent, 'workspace_id' => get_post_meta($n->ID, '_famnb_workspace_id', true)];
    }

    $templates = get_posts([
        'post_type' => 'famnb_template', 
        'posts_per_page' => -1, 
        'post_status' => 'any',
        'meta_query' => [
            'relation' => 'OR',
            [ 'key' => '_famnb_workspace_id', 'value' => [0, ''], 'compare' => 'IN' ], 
            [ 'key' => '_famnb_workspace_id', 'compare' => 'NOT EXISTS' ],              
            [ 'key' => '_famnb_workspace_id', 'value' => $selected_ws, 'compare' => 'IN' ] 
        ]
    ]);
    
    foreach($templates as $t) {
        // Workspace templates (includes/workspace-templates.php) belong to a person, not a workspace.
        if ( 'workspace' === famnb_template_kind( $t->ID ) ) continue;
        $data['templates'][] = ['title' => $t->post_title, 'kind' => famnb_template_kind( $t->ID ), 'info' => famnb_template_info( $t->ID ), 'content' => $t->post_content, 'workspace_id' => get_post_meta($t->ID, '_famnb_workspace_id', true)];
    }

    // Version 2 (includes/backup.php): comments, private photos and files, settings.
    $data = famnb_backup_export_extras( $data, $selected_ws, ! empty( $_POST['famnb_export_files'] ), ! empty( $_POST['famnb_export_settings'] ) );

    nocache_headers();
    header('Content-Type: application/json');
    header('Content-Disposition: attachment; filename="family-notebook-backup-' . gmdate('Y-m-d') . '.json"');
    echo wp_json_encode($data);
    exit;
}

add_action('admin_post_famnb_import_app_data', 'famnb_import_app_data');
function famnb_import_app_data() {
    if (!current_user_can('manage_options')) wp_die(esc_html__('Unauthorized', 'family-notebook'));
    check_admin_referer('famnb_import_nonce');

    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- tmp_name is a path PHP chose; is_uploaded_file() checks it.
    $tmp_name = isset( $_FILES['famnb_import_file']['tmp_name'] ) ? (string) $_FILES['famnb_import_file']['tmp_name'] : '';
    if ( '' === $tmp_name || ! is_uploaded_file( $tmp_name ) ) wp_die(esc_html__('No file uploaded.', 'family-notebook'));
    $json_data = file_get_contents( $tmp_name ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading the uploaded backup file.
    $data = json_decode($json_data, true);

    if (!$data || !isset($data['version']) || !isset($data['workspaces'])) wp_die(esc_html__('Invalid Backup File.', 'family-notebook'));

    global $wpdb;
    $current_user_id = get_current_user_id();
    $workspace_map = []; $note_map = []; $notes_to_relink = [];

    if (!empty($data['workspaces'])) {
        foreach ($data['workspaces'] as $ws) {
            $wpdb->insert($wpdb->prefix . 'famnb_workspaces', [
                'workspace_name' => sanitize_text_field($ws['workspace_name']),
                'theme_color'    => sanitize_text_field($ws['theme_color']),
                'join_code'      => famnb_generate_join_code(),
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
                $wpdb->insert($wpdb->prefix . 'famnb_workspace_members', [
                    'workspace_id' => $workspace_map[$mem['workspace_id']],
                    'user_id'      => $user->ID,
                    'app_role'     => in_array($mem['app_role'] ?? '', famnb_allowed_roles(), true) ? $mem['app_role'] : 'viewer'
                ]);
            }
        }
    }

    foreach($workspace_map as $old_id => $new_id) {
        $has_owner = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}famnb_workspace_members WHERE workspace_id = %d AND app_role = 'owner'", $new_id));
        if ($has_owner == 0) {
            $wpdb->insert($wpdb->prefix . 'famnb_workspace_members', ['workspace_id' => $new_id, 'user_id' => $current_user_id, 'app_role' => 'owner']);
        }
    }

    if (!empty($data['templates'])) {
        foreach ($data['templates'] as $t) {
            $new_ws_id = isset($workspace_map[$t['workspace_id']]) ? $workspace_map[$t['workspace_id']] : 0;
            famnb_import_template( $t, $new_ws_id );
        }
    }

    if (!empty($data['notes'])) {
        foreach ($data['notes'] as $n) {
            $new_note_id = wp_insert_post(['post_title' => sanitize_text_field($n['title']), 'post_content' => famnb_encode_note_content($n['content']), 'post_type' => 'famnb_note_page', 'post_status' => 'publish', 'post_parent' => 0]);
            $note_map[$n['old_id']] = $new_note_id;
            $new_ws_id = isset($workspace_map[$n['workspace_id']]) ? $workspace_map[$n['workspace_id']] : 0;
            update_post_meta($new_note_id, '_famnb_workspace_id', $new_ws_id);
            if ($n['parent_id'] > 0) $notes_to_relink[$new_note_id] = $n['parent_id'];
        }
    }
    foreach ($notes_to_relink as $new_child_id => $old_parent_id) {
        if (isset($note_map[$old_parent_id])) wp_update_post(['ID' => $new_child_id, 'post_parent' => $note_map[$old_parent_id]]);
    }

    // Workspace cards (1.3.0+ backups): pinned notes point at the new note ids.
    if (!empty($data['cards']) && is_array($data['cards'])) {
        foreach ($data['cards'] as $old_ws => $card) {
            if (!isset($workspace_map[$old_ws]) || !is_array($card)) continue;
            $pinned = [];
            foreach ((array) ($card['pinned'] ?? []) as $old_note) {
                if (isset($note_map[$old_note])) $pinned[] = $note_map[$old_note];
            }
            famnb_save_workspace_card($workspace_map[$old_ws], ['logo' => $card['logo'] ?? '', 'about' => $card['about'] ?? '', 'pinned' => $pinned]);
        }
    }

    $extras = famnb_backup_import_extras( $data, $workspace_map, $note_map, ! empty( $_POST['famnb_import_settings'] ) );

    wp_safe_redirect(admin_url('admin.php?page=family-notebook&tab=backup&import=success&files=' . (int) $extras['media'] . '&comments=' . (int) $extras['comments'])); exit;
}


add_action('add_meta_boxes', 'famnb_template_meta_box');
function famnb_template_meta_box() {
    add_meta_box('famnb_template_workspace', __('Template Scope', 'family-notebook'), 'famnb_template_meta_box_html', 'famnb_template', 'side', 'default');
}

function famnb_template_meta_box_html($post) {
    global $wpdb;
    $current_ws = get_post_meta($post->ID, '_famnb_workspace_id', true);
    if ($current_ws === '') $current_ws = 0; 
    
    $workspaces = $wpdb->get_results("SELECT id, workspace_name FROM {$wpdb->prefix}famnb_workspaces ORDER BY workspace_name ASC");
    $workspaces = array_values( array_filter( (array) $workspaces, function ( $w ) { return ! famnb_is_workspace_trashed( (int) $w->id ); } ) );

    echo '<label for="famnb_workspace_id" style="font-weight:bold;">' . esc_html__('Assign to Workspace:', 'family-notebook') . '</label>';
    echo '<select name="famnb_workspace_id" id="famnb_workspace_id" style="width:100%; margin-top:10px;">';
    echo '<option value="0" ' . selected($current_ws, 0, false) . '>🌎 ' . esc_html__('Global (All Workspaces)', 'family-notebook') . '</option>';
    
    foreach($workspaces as $ws) {
        echo '<option value="' . esc_attr($ws->id) . '" ' . selected($current_ws, $ws->id, false) . '>📁 ' . esc_html($ws->workspace_name) . '</option>';
    }
    echo '</select>';
    echo '<p class="description">' . esc_html__('Global templates are available to everyone. Workspace templates are only visible inside the selected family/group.', 'family-notebook') . '</p>';
    wp_nonce_field('famnb_save_template_scope', 'famnb_template_scope_nonce');
}

add_action('save_post_famnb_template', 'famnb_save_template_meta');
function famnb_save_template_meta($post_id) {
    if (!isset($_POST['famnb_template_scope_nonce']) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['famnb_template_scope_nonce'] ) ), 'famnb_save_template_scope')) return;
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (!current_user_can('edit_post', $post_id)) return;

    if (isset($_POST['famnb_workspace_id'])) {
        update_post_meta($post_id, '_famnb_workspace_id', intval($_POST['famnb_workspace_id']));
    }
}

add_filter('manage_famnb_template_posts_columns', 'famnb_template_columns');
function famnb_template_columns($columns) {
    $columns['workspace_scope'] = __('Workspace Scope', 'family-notebook');
    return $columns;
}

add_action('manage_famnb_template_posts_custom_column', 'famnb_template_column_content', 10, 2);
function famnb_template_column_content($column, $post_id) {
    if ($column === 'workspace_scope') {
        $ws_id = get_post_meta($post_id, '_famnb_workspace_id', true);
        if (!$ws_id || $ws_id == 0) {
            echo '<span style="color:#0369a1; font-weight:bold;">🌎 ' . esc_html__('Global', 'family-notebook') . '</span>';
        } else {
            global $wpdb;
            $name = $wpdb->get_var($wpdb->prepare("SELECT workspace_name FROM {$wpdb->prefix}famnb_workspaces WHERE id = %d", $ws_id));
            echo esc_html($name ? "📁 " . $name : __('Unknown Workspace', 'family-notebook'));
        }
    }
}
/**
 * Recipe importer: fetch a public recipe page and pull out its schema.org Recipe data (JSON-LD).
 */
function famnb_api_scrape_recipe( $request ) {
    $params = $request->get_json_params();
    $ws     = intval( $params['workspace_id'] ?? 0 );

    // Only workspace members may use the importer, so the endpoint can't be used as an open URL fetcher.
    if ( ! famnb_user_can_edit_workspace( $ws ) ) {
        return famnb_forbidden();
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

        foreach ( famnb_find_recipe_nodes( $data ) as $item ) {
            $ingredients = array_values( array_filter( array_map( 'famnb_recipe_clean_text', (array) ( $item['recipeIngredient'] ?? $item['ingredients'] ?? [] ) ) ) );
            $recipes[] = [
                'name'         => famnb_recipe_clean_text( $item['name'] ?? '' ) ?: __( 'Imported Recipe', 'family-notebook' ),
                'servings'     => famnb_recipe_parse_servings( $item['recipeYield'] ?? null ),
                'ingredients'  => $ingredients,
                'instructions' => famnb_recipe_flatten_instructions( $item['recipeInstructions'] ?? [] ),
            ];
        }
    }

    return rest_ensure_response( $recipes );
}

/** Walk a JSON-LD document (arrays, @graph, nested nodes) and return every Recipe node. */
function famnb_find_recipe_nodes( $node, $depth = 0 ) {
    if ( ! is_array( $node ) || $depth > 6 ) return [];
    $found = [];
    $type  = $node['@type'] ?? '';
    if ( ( is_array( $type ) && in_array( 'Recipe', $type, true ) ) || 'Recipe' === $type ) {
        $found[] = $node;
        return $found;
    }
    foreach ( $node as $child ) {
        if ( is_array( $child ) ) {
            $found = array_merge( $found, famnb_find_recipe_nodes( $child, $depth + 1 ) );
        }
    }
    return $found;
}

/** Strip tags and entities from imported text so only plain text reaches the app. */
function famnb_recipe_clean_text( $value ) {
    if ( ! is_scalar( $value ) ) return '';
    $text = html_entity_decode( (string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
    return trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $text ) ) );
}

/** Turn recipeInstructions (string, HowToStep list or HowToSection list) into a flat list of strings. */
function famnb_recipe_flatten_instructions( $instructions, $depth = 0 ) {
    if ( $depth > 4 ) return [];
    if ( is_string( $instructions ) ) {
        $parts = preg_split( '#(?:</p>|<br\s*/?>|\r?\n)+#i', $instructions );
        return array_values( array_filter( array_map( 'famnb_recipe_clean_text', $parts ) ) );
    }
    if ( ! is_array( $instructions ) ) return [];

    // A single HowToStep / HowToSection object rather than a list.
    if ( isset( $instructions['@type'] ) || isset( $instructions['text'] ) || isset( $instructions['itemListElement'] ) ) {
        $instructions = [ $instructions ];
    }

    $steps = [];
    foreach ( $instructions as $step ) {
        if ( is_string( $step ) ) {
            $steps = array_merge( $steps, famnb_recipe_flatten_instructions( $step, $depth + 1 ) );
        } elseif ( is_array( $step ) ) {
            if ( isset( $step['itemListElement'] ) ) {
                $section = famnb_recipe_clean_text( $step['name'] ?? '' );
                if ( $section ) $steps[] = $section . ':';
                $steps = array_merge( $steps, famnb_recipe_flatten_instructions( $step['itemListElement'], $depth + 1 ) );
            } else {
                $text = famnb_recipe_clean_text( $step['text'] ?? $step['name'] ?? '' );
                if ( $text ) $steps[] = $text;
            }
        }
    }
    return $steps;
}

/** recipeYield can be "4", "4 servings", ["4", "4 servings"] or a number. Return an int or null. */
function famnb_recipe_parse_servings( $yield ) {
    foreach ( (array) $yield as $value ) {
        if ( is_scalar( $value ) && preg_match( '/\d+/', (string) $value, $m ) ) {
            return max( 1, (int) $m[0] );
        }
    }
    return null;
}
