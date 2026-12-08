<?php
/**
 * GitHub updater for Family Notebook.
 *
 * Shipped only in the zips published as GitHub and GitLab releases, so sites
 * that installed Family Notebook from there keep getting updates. The
 * WordPress.org build (bin/build-zip.sh --wporg) leaves this file out.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * ==============================================================================
 * GITHUB AUTOMATIC UPDATER
 * ==============================================================================
 */

// Define your GitHub repository (Format: username/repository-name)
define( 'FAMNB_GITHUB_REPO', 'qrussell/family-notebook' );

/**
 * 1. Check GitHub for new releases
 */
add_filter( 'pre_set_site_transient_update_plugins', 'famnb_check_for_github_updates' );
function famnb_check_for_github_updates( $transient ) {
    if ( ! is_object( $transient ) ) {
        return $transient;
    }

    $plugin_slug = plugin_basename( FAMNB_PLUGIN_FILE );
    // WordPress only fills "checked" after wordpress.org answers. If that
    // request fails (firewall, outage), still check GitHub using our own header.
    if ( ! empty( $transient->checked[ $plugin_slug ] ) ) {
        $current_version = $transient->checked[ $plugin_slug ];
    } else {
        $header = get_file_data( FAMNB_PLUGIN_FILE, array( 'Version' => 'Version' ) );
        $current_version = $header['Version'];
    }

    // Query the GitHub API for the latest release
    $github_api_url = 'https://api.github.com/repos/' . FAMNB_GITHUB_REPO . '/releases/latest';
    $response = wp_remote_get( $github_api_url, array(
        'headers' => array(
            'Accept' => 'application/vnd.github.v3+json',
            'User-Agent' => 'WordPress/' . get_bloginfo( 'version' ) . '; ' . home_url()
        )
    ) );

    if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
        $GLOBALS['famnb_github_update_check_failed'] = true;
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
add_filter( 'plugins_api', 'famnb_github_plugin_info', 20, 3 );
function famnb_github_plugin_info( $res, $action, $args ) {
    // Leave every other plugins_api request (and other plugins' answers) untouched.
    if ( 'plugin_information' !== $action ) {
        return $res;
    }

    $plugin_slug = current( explode( '/', plugin_basename( FAMNB_PLUGIN_FILE ) ) );

    if ( $plugin_slug !== $args->slug ) {
        return $res;
    }

    $github_api_url = 'https://api.github.com/repos/' . FAMNB_GITHUB_REPO . '/releases/latest';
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
add_filter( 'plugin_row_meta', 'famnb_plugin_row_check_link', 10, 2 );
function famnb_plugin_row_check_link( $links, $file ) {
    if ( plugin_basename( FAMNB_PLUGIN_FILE ) !== $file || ! current_user_can( 'update_plugins' ) ) {
        return $links;
    }
    $url = wp_nonce_url( self_admin_url( 'plugins.php?famnb_check_for_updates=1' ), 'famnb_check_for_updates' );
    $links[] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Check for updates', 'family-notebook' ) . '</a>';
    return $links;
}

add_action( 'admin_init', 'famnb_handle_check_for_updates' );
function famnb_handle_check_for_updates() {
    if ( empty( $_GET['famnb_check_for_updates'] ) ) {
        return;
    }
    if ( ! current_user_can( 'update_plugins' ) ) {
        wp_die( esc_html__( 'Sorry, you are not allowed to update plugins.', 'family-notebook' ), 403 );
    }
    check_admin_referer( 'famnb_check_for_updates' );

    $GLOBALS['famnb_github_update_check_failed'] = false;
    delete_site_transient( 'update_plugins' );
    wp_update_plugins();

    $basename = plugin_basename( FAMNB_PLUGIN_FILE );
    $updates  = get_site_transient( 'update_plugins' );
    if ( ! empty( $GLOBALS['famnb_github_update_check_failed'] ) ) {
        $result = 'error';
    } elseif ( is_object( $updates ) && isset( $updates->response[ $basename ] ) ) {
        $result = 'update';
    } else {
        $result = 'none';
    }

    wp_safe_redirect( add_query_arg( 'famnb_update_check', $result, self_admin_url( 'plugins.php' ) ) );
    exit;
}

add_action( 'admin_notices', 'famnb_check_for_updates_notice' );
add_action( 'network_admin_notices', 'famnb_check_for_updates_notice' );
function famnb_check_for_updates_notice() {
    if ( empty( $_GET['famnb_update_check'] ) || ! current_user_can( 'update_plugins' ) ) {
        return;
    }
    $result = sanitize_key( wp_unslash( $_GET['famnb_update_check'] ) );
    if ( 'update' === $result ) {
        $updates = get_site_transient( 'update_plugins' );
        $basename = plugin_basename( FAMNB_PLUGIN_FILE );
        $version = isset( $updates->response[ $basename ]->new_version ) ? $updates->response[ $basename ]->new_version : '';
        /* translators: %s: new version number */
        $message = sprintf( __( 'Family Notebook %s is available. Use "update now" below.', 'family-notebook' ), $version );
        $class = 'notice-warning';
    } elseif ( 'none' === $result ) {
        $data = get_file_data( FAMNB_PLUGIN_FILE, array( 'Version' => 'Version' ) );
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
