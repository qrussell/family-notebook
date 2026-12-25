"""Deleting the plugin keeps the data unless asked (1.4.0, from Professional Notebook
lab/professional-notebook!49). Works on a throwaway copy of the test site, so the site
itself is left as it was. Run after setup-site.sh (and ideally after the other tests,
so there is data to keep or remove)."""
import json, os, shutil, subprocess, tempfile

ROOT = os.environ.get('SITE_ROOT', '/tmp/famnb-site')
results = []
def check(name, cond, info=''):
    results.append(bool(cond)); print(('PASS' if cond else 'FAIL'), name, '' if cond else str(info)[:400])

work = tempfile.mkdtemp(prefix='famnb-uninstall-')
site = os.path.join(work, 'site')
shutil.copytree(os.path.join(ROOT, 'site'), site, symlinks=True)

def php(code, uninstall=False):
    path = os.path.join(work, 'run.php')
    head = "<?php $_SERVER['HTTP_HOST']='localhost:8099'; $_SERVER['REQUEST_URI']='/'; require '%s/wp-load.php'; global $wpdb; " % site
    if uninstall:
        head += "define('WP_UNINSTALL_PLUGIN', 'family-notebook/family-notebook.php'); include WP_PLUGIN_DIR . '/family-notebook/uninstall.php'; "
    open(path, 'w').write(head + code)
    r = subprocess.run(['php', path], capture_output=True, text=True)
    return r.stdout.strip()

STATE = """
$t = $wpdb->prefix . 'famnb_workspaces';
$has = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t;
$cron = 0; foreach ((array) _get_cron_array() as $ts => $hooks) foreach ($hooks as $h => $ev) if (strpos($h, 'famnb_') === 0) $cron += count($ev);
echo wp_json_encode([
  'table' => $has,
  'workspaces' => $has ? (int) $wpdb->get_var("SELECT COUNT(*) FROM $t") : 0,
  'notes' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type IN ('famnb_note_page','famnb_media','famnb_template')"),
  'options' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'famnb\\\\_%'"),
  'meta' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE '\\\\_famnb%'"),
  'files' => is_dir(wp_upload_dir(null, false)['basedir'] . '/family-notebook'),
  'cron' => $cron,
  'left' => $wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'famnb\\_%'"),
]);
"""

try:
    # Make sure there is something to keep: a workspace, a note, the cron jobs and a one-off alert.
    php("""$wpdb->insert($wpdb->prefix.'famnb_workspaces', ['workspace_name'=>'Uninstall keep','theme_color'=>'#123456','join_code'=>'UNKEEP1','created_by'=>1]);
$w = $wpdb->insert_id; $n = wp_insert_post(['post_type'=>'famnb_note_page','post_title'=>'Keep me','post_status'=>'publish']); update_post_meta($n, '_famnb_workspace_id', $w);
update_option('famnb_app_name', 'Keep Name');
foreach (['famnb_daily_emails','famnb_media_cleanup','famnb_trash_purge'] as $h) if (!wp_next_scheduled($h)) wp_schedule_event(time()+3600, 'daily', $h);
delete_option('famnb_delete_data');
// WordPress only deletes inactive plugins: switch it off without its deactivation hook, so the
// jobs it scheduled are still there for uninstall.php to stop.
update_option('active_plugins', array_values(array_diff((array) get_option('active_plugins'), ['family-notebook/family-notebook.php'])));
wp_schedule_single_event(time()+60, 'famnb_send_comment_alerts', [5, [1], true]);""")
    before = json.loads(php(STATE))
    check('test setup: data and scheduled jobs exist', before['workspaces'] > 0 and before['notes'] > 0 and before['cron'] >= 4, before)

    php('', uninstall=True)
    kept = json.loads(php(STATE))
    check('setting off (default): workspaces and notes are kept', kept['table'] and kept['workspaces'] == before['workspaces'] and kept['notes'] == before['notes'], kept)
    check('settings, note data and private files are kept', kept['options'] == before['options'] and kept['meta'] == before['meta'] and kept['files'] == before['files'], kept)
    check('the scheduled jobs are stopped, one-off alerts too', kept['cron'] == 0, kept)

    php("update_option('famnb_delete_data', '1');")
    php('', uninstall=True)
    gone = json.loads(php(STATE))
    check('setting on: tables, notes, files and templates are removed', not gone['table'] and gone['notes'] == 0 and not gone['files'], gone)
    check('setting on: every famnb_ option and note meta is removed (the setting too)', gone['options'] == 0 and gone['meta'] == 0, gone)
    check('setting on: no scheduled jobs left', gone['cron'] == 0, gone)
finally:
    shutil.rmtree(work, ignore_errors=True)

print(f'{sum(results)}/{len(results)} passed')
raise SystemExit(0 if all(results) else 1)
