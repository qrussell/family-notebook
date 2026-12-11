<?php
// Activates Family Notebook (and THEME, a theme folder name, when set), creates test users
// with application passwords and the app pages, and writes their credentials to CREDS.
$_SERVER['HTTP_HOST']='localhost:8099'; $_SERVER['REQUEST_URI']='/';
require getenv('SITE').'/wp-load.php';
require_once ABSPATH.'wp-admin/includes/plugin.php';
$theme = getenv('THEME');
if ($theme) {
    if (!wp_get_theme($theme)->exists()) { fwrite(STDERR, "Theme $theme is not installed\n"); exit(1); }
    switch_theme($theme);
}
$r = activate_plugin('family-notebook/family-notebook.php');
if (is_wp_error($r)) { fwrite(STDERR, $r->get_error_message()."\n"); exit(1); }
$creds = ['admin'=>['id'=>1]];
foreach (['organizer','member','viewer','outsider'] as $u) {
    $id = username_exists($u) ?: wp_insert_user(['user_login'=>$u,'user_pass'=>"$u-pass-123",'user_email'=>"$u@example.test",'display_name'=>ucfirst($u),'role'=>'subscriber']);
    $creds[$u] = ['id'=>$id];
}
foreach ($creds as $u=>$c) { $pw = WP_Application_Passwords::create_new_application_password($c['id'], ['name'=>'test']); $creds[$u]['app'] = $pw[0]; }
$creds['pages'] = [];
// The app on an ordinary page, as most sites add it.
$creds['pages']['notebook'] = wp_insert_post(['post_title'=>'Notebook','post_name'=>'notebook','post_content'=>'[family_notebook_app]','post_status'=>'publish','post_type'=>'page']);
update_option('famnb_app_login_url', home_url('/notebook/'));
if ('Divi' === get_template()) {
    // The app inside a Divi Builder layout (section > row > column > Code module), the way
    // Divi users place a shortcode. Divi 5 reads this Divi 4 layout through its
    // backward-compatibility layer, as it does on sites upgraded from Divi 4.
    $layout = '[et_pb_section fb_built="1" _builder_version="4.27.0"][et_pb_row _builder_version="4.27.0"][et_pb_column type="4_4" _builder_version="4.27.0"]'
        . '[et_pb_text _builder_version="4.27.0"]<p>Our family notebook</p>[/et_pb_text]'
        . '[et_pb_code _builder_version="4.27.0"][family_notebook_app][/et_pb_code]'
        . '[/et_pb_column][/et_pb_row][/et_pb_section]';
    $id = wp_insert_post(['post_title'=>'Divi Notebook','post_name'=>'divi-notebook','post_content'=>$layout,'post_status'=>'publish','post_type'=>'page']);
    update_post_meta($id, '_et_pb_use_builder', 'on');
    update_post_meta($id, '_et_pb_page_layout', 'et_full_width_page');
    $creds['pages']['divi-notebook'] = $id;
}
update_option('permalink_structure','/%postname%/');
$creds['theme'] = ['name'=>wp_get_theme()->get('Name'), 'version'=>wp_get_theme()->get('Version'), 'template'=>get_template()];
file_put_contents(getenv('CREDS'), json_encode($creds, JSON_PRETTY_PRINT));
global $wpdb;
echo "theme ", $creds['theme']['name'], " ", $creds['theme']['version'], "; workspaces ", (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}famnb_workspaces"), ", notes ", (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='famnb_note_page'"), "\n";
