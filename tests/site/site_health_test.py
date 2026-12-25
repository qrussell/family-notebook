"""Site Health and the settings Health check (1.3.2, from Professional Notebook): the notebook page,
email (a failed email is remembered for 7 days; Send test email clears or records it) and late
scheduled jobs. Run after setup-site.sh; puts everything back."""
import json, os, re, subprocess, requests

ROOT = os.environ.get('SITE_ROOT', '/tmp/famnb-site')
U = 'http://localhost:8099'
MU = ROOT + '/site/wp-content/mu-plugins/'
C = json.load(open(os.environ.get('CREDS', ROOT + '/creds.json')))
results = []
def check(name, cond, info=''):
    results.append(bool(cond)); print(('PASS' if cond else 'FAIL'), name, '' if cond else str(info)[:300])
def php(code):
    open('/tmp/famnb-health.php', 'w').write("<?php $_SERVER['HTTP_HOST']='localhost:8099'; $_SERVER['REQUEST_URI']='/'; require '%s/site/wp-load.php'; %s" % (ROOT, code))
    return subprocess.run(['php', '/tmp/famnb-health.php'], capture_output=True, text=True).stdout.strip()
def status(test):
    return php(f"echo famnb_site_health_{test}()['status'];")
def browser(u):
    s = requests.Session()
    s.post(U + '/wp-login.php', data={'log': u, 'pwd': u + '-pass-123', 'wp-submit': 'Log In', 'testcookie': '1'}, cookies={'wordpress_test_cookie': 'WP Cookie check'})
    return s
def field(html, name):
    m = re.search(r'name="%s" value="([^"]*)"' % re.escape(name), html)
    return m.group(1) if m else ''

page_id = int(C['pages']['notebook'])
login_before = php("echo get_option('famnb_app_login_url');")
try:
    tests = php("echo implode(',', array_keys(apply_filters('site_status_tests', array('direct' => array(), 'async' => array()))['direct']));")
    check('Site Health has the three notebook checks', all(t in tests for t in ('famnb_page', 'famnb_mail', 'famnb_cron')), tests)
    check('the notebook page check is good', status('page') == 'good')
    php("update_option('famnb_app_login_url', home_url('/sample-page/'));")
    check('App Login URL pointing elsewhere is flagged', status('page') == 'recommended')
    php(f"update_option('famnb_app_login_url', '{login_before}'); wp_update_post(['ID' => {page_id}, 'post_status' => 'draft']);")
    check('no published notebook page is critical', status('page') == 'critical')
    php(f"wp_update_post(['ID' => {page_id}, 'post_status' => 'publish']);")

    php("delete_option('famnb_mail_failed');")
    check('email is good with no failures', status('mail') == 'good')
    php("do_action('wp_mail_failed', new WP_Error('wp_mail_failed', 'SMTP connect() failed'));")
    check('a failed email makes it critical, with the reason', status('mail') == 'critical' and 'SMTP connect() failed' in php("echo famnb_site_health_mail()['description'];"))
    php("$f = get_option('famnb_mail_failed'); $f['at'] = time() - 8 * DAY_IN_SECONDS; update_option('famnb_mail_failed', $f);")
    check('after 7 days it is good again', status('mail') == 'good')

    a = browser('admin')
    page = a.get(U + '/wp-admin/admin.php?page=family-notebook').text
    check('the settings page shows the Health check with Send test email', 'id="famnb-health-box"' in page and 'Send a test email to' in page)
    nonce = field(page, 'famnb_test_mail_nonce')
    php("update_option('famnb_mail_failed', array('at' => time(), 'error' => 'old'));")
    r = a.post(U + '/wp-admin/admin-post.php', data={'action': 'famnb_test_mail', 'famnb_test_mail_nonce': nonce}, allow_redirects=False)
    check('a test email that sends clears the failure', 'famnb_test_mail=sent' in r.headers.get('Location', '') and status('mail') == 'good', r.headers.get('Location'))
    open(MU + 'famnb-test-mail-off.php', 'w').write("<?php add_filter( 'pre_wp_mail', '__return_false', 20 );\n")
    try:
        r = a.post(U + '/wp-admin/admin-post.php', data={'action': 'famnb_test_mail', 'famnb_test_mail_nonce': nonce}, allow_redirects=False)
        check('a test email that fails says so and is remembered', 'famnb_test_mail=failed' in r.headers.get('Location', '') and status('mail') == 'critical', r.headers.get('Location'))
    finally:
        os.remove(MU + 'famnb-test-mail-off.php')
    php("delete_option('famnb_mail_failed');")
    m = browser('member')
    r = m.post(U + '/wp-admin/admin-post.php', data={'action': 'famnb_test_mail', 'famnb_test_mail_nonce': nonce}, allow_redirects=False)
    check('members cannot send test emails', r.status_code == 403)

    # The test site runs without WP-Cron, so put the jobs in the future first (and back after).
    jobs = json.loads(php("echo wp_json_encode(array_map(function ($h) { $e = wp_get_scheduled_event($h); return $e ? array($h, $e->timestamp, $e->schedule) : null; }, array('famnb_daily_emails', 'famnb_media_cleanup', 'famnb_trash_purge')));"))
    def put(hook, ts, rec):
        php(f"wp_clear_scheduled_hook('{hook}'); wp_schedule_event({ts}, '{rec}', '{hook}');")
    try:
        for j in jobs:
            if j: put(j[0], 'time() + HOUR_IN_SECONDS', j[2])
        check('scheduled jobs on time are good', status('cron') == 'good')
        put('famnb_trash_purge', 'time() - 3 * HOUR_IN_SECONDS', 'daily')
        check('a job 3 hours late is flagged', status('cron') == 'recommended' and '3 hours late' in php("echo famnb_site_health_cron()['description'];"))
    finally:
        for j in jobs:
            if j: put(j[0], j[1], j[2])
finally:
    php(f"update_option('famnb_app_login_url', '{login_before}'); wp_update_post(['ID' => {page_id}, 'post_status' => 'publish']); delete_option('famnb_mail_failed');")

print(f"\n{sum(results)}/{len(results)} passed")
raise SystemExit(0 if all(results) else 1)
