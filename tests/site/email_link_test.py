"""Sign in with an email link (1.4.0): the sign-in card offers it; the request never says whether an
account exists; administrators get no link; the emailed link works once, for 15 minutes, only by pressing Sign in (opening the
link signs nobody in); only a hash is stored; a newer link replaces the old one; limits per address
and per account; CAPTCHA plugins on lostpassword_post apply; wp_login fires; "keep me signed in"
in the installed app lasts 90 days; the site switch turns it off. Run after setup-site.sh."""
import html, json, os, re, subprocess, time, requests

ROOT = os.environ.get('SITE_ROOT', '/tmp/famnb-site')
U = 'http://localhost:8099'
B = U + '/wp-json/family-notebook/v1'
MAIL = ROOT + '/site/wp-content/mail.log'
C = json.load(open(os.environ.get('CREDS', ROOT + '/creds.json')))
results = []
def check(name, cond, info=''):
    results.append(bool(cond)); print(('PASS' if cond else 'FAIL'), name, '' if cond else str(info)[:300])
def php(code):
    path = '/tmp/famnb-email-link-test.php'
    open(path, 'w').write("<?php $_SERVER['HTTP_HOST']='localhost:8099'; $_SERVER['REQUEST_URI']='/'; require '%s/site/wp-load.php'; %s" % (ROOT, code))
    return subprocess.run(['php', path], capture_output=True, text=True).stdout.strip()
APP = php("echo famnb_app_url();")
UID = int(C['member']['id'])
EMAIL = php(f"echo get_userdata({UID})->user_email;")
def mails():
    return [json.loads(l) for l in open(MAIL) if l.strip()] if os.path.exists(MAIL) else []
def field(html, name):
    m = re.search(r'name="%s" value="([^"]*)"' % re.escape(name), html)
    return m.group(1) if m else ''
def ask(s, who, remember=False, installed=False):
    page = s.get(APP, params={'famnb_link': '1'}).text
    data = {'action': 'famnb_email_link', 'famnb_link_nonce': field(page, 'famnb_link_nonce'), 'user_login': who}
    if remember: data['famnb_remember'] = '1'
    if installed: data['famnb_installed'] = '1'
    return s.post(U + '/wp-admin/admin-post.php', data=data, allow_redirects=False)
def last_link():
    for m in reversed(mails()):
        hit = re.search(r'href="([^"]*famnb_signin=[^"]*)"', m['message'])
        if hit: return html.unescape(hit.group(1)), m
    return '', None
def press(s, link, remember=False, installed=False):
    page = s.get(link).text
    data = {'action': 'famnb_signin_link', 'token': field(page, 'token'), 'u': field(page, 'u'), 'famnb_signin_nonce': field(page, 'famnb_signin_nonce')}
    if remember: data['famnb_remember'] = '1'
    if installed: data['famnb_installed'] = '1'
    return page, s.post(U + '/wp-admin/admin-post.php', data=data, allow_redirects=False)
def signed_in(s):
    nonce = s.get(U + '/wp-admin/admin-ajax.php?action=rest-nonce').text
    r = s.get(B + '/workspaces', headers={'X-WP-Nonce': nonce})
    return r.status_code == 200
def clear():
    php("global $wpdb; $wpdb->query(\"DELETE FROM {$wpdb->options} WHERE option_name LIKE '%famnb_rl_%'\"); delete_metadata('user', 0, 'famnb_signin_link', '', true);")
    open(MAIL, 'w').close()

clear()
try:
    page = requests.get(APP).text
    check('the sign-in card offers a sign-in link', 'famnb_link=1' in page and 'Email me a sign-in link' in page)
    s = requests.Session()
    r = ask(s, EMAIL)
    check('asking says "sent"', r.status_code == 302 and 'famnb_link=sent' in r.headers['Location'], r.headers.get('Location'))
    link, m = last_link()
    check('an email with a link goes to the account', link and m['to'] in (EMAIL, [EMAIL]) and f'u={UID}' in link, m and m['to'])
    stored = php(f"echo wp_json_encode(get_user_meta({UID}, 'famnb_signin_link', true));")
    token = re.search(r'famnb_signin=([A-Za-z0-9]+)', link).group(1)
    check('only a hash of the token is stored, with a 15-minute expiry', token not in stored and '"hash"' in stored and 840 <= json.loads(stored)['expires'] - time.time() <= 905, stored)
    open(MAIL, 'w').close()
    r = ask(requests.Session(), 'nobody@example.test')
    check('an unknown email gets the same answer and no email', 'famnb_link=sent' in r.headers['Location'] and not mails())

    b = requests.Session()
    page = b.get(link).text
    check('opening the link signs nobody in (a mail scanner can\'t use it)', not signed_in(b) and 'Welcome back' in page and php(f"echo get_user_meta({UID}, 'famnb_signin_link', true) ? 'kept' : 'gone';") == 'kept')
    _, r = press(b, link)
    check('pressing Sign in signs in and opens the app', r.status_code == 302 and r.headers['Location'].startswith(APP.split('#')[0]) and signed_in(b), r.headers.get('Location'))
    check('the session lasts until the browser closes when not kept', all(c.expires is None for c in b.cookies if c.name.startswith('wordpress_logged_in')))
    check('the link is used up', php(f"echo get_user_meta({UID}, 'famnb_signin_link', true) ? 'kept' : 'gone';") == 'gone')
    b2 = requests.Session()
    page2, r = press(b2, link)
    check('a used link is refused', 'expired or was already used' in page2 and not signed_in(b2))

    clear(); ask(requests.Session(), EMAIL); first, _ = last_link(); ask(requests.Session(), 'member'); second, _ = last_link()
    check('a username works too, and a newer link replaces the older one', first != second and 'expired or was already used' in requests.get(first).text and 'Welcome back' in requests.get(second).text)
    php(f"$l = get_user_meta({UID}, 'famnb_signin_link', true); $l['expires'] = time() - 1; update_user_meta({UID}, 'famnb_signin_link', $l);")
    check('an expired link is refused', 'expired or was already used' in requests.get(second).text)
    bad = re.sub(r'famnb_signin=[A-Za-z0-9]+', 'famnb_signin=' + 'A' * 40, second)
    check('a wrong token is refused', 'expired or was already used' in requests.get(bad).text)
    other = re.sub(r'u=\d+', 'u=%d' % int(C['viewer']['id']), second)
    check('a token for one account does not work for another', 'expired or was already used' in requests.get(other).text)

    clear(); ask(requests.Session(), EMAIL, remember=True, installed=True); link, _ = last_link()
    k = requests.Session(); press(k, link, remember=True, installed=True)
    exp = [c.expires for c in k.cookies if c.name.startswith('wordpress_logged_in')]
    check('"keep me signed in" in the installed app lasts 90 days', exp and exp[0] - time.time() > 85 * 86400, exp)
    clear(); ask(requests.Session(), EMAIL); link, _ = last_link()
    k = requests.Session(); press(k, link, remember=True)
    exp = [c.expires for c in k.cookies if c.name.startswith('wordpress_logged_in')]
    check('in a browser it lasts WordPress\'s 14 days', exp and 12 * 86400 < exp[0] - time.time() < 16 * 86400, exp)

    clear()
    for _ in range(3): ask(requests.Session(), EMAIL)
    ask(requests.Session(), EMAIL)
    check('at most 3 links per account every 15 minutes', len(mails()) == 3, len(mails()))
    clear()
    codes = [ask(requests.Session(), 'x%d@example.test' % i).headers['Location'] for i in range(6)]
    check('at most 5 requests an hour from one address', 'famnb_link_error=busy' in codes[-1] and all('sent' in c for c in codes[:5]), codes)

    clear(); ask(requests.Session(), 'admin')
    msg = mails()[-1]['message'] if mails() else ''
    check('administrators get no link, only an email saying to use the password', msg and 'famnb_signin=' not in msg and 'not available for administrator accounts' in msg, msg[:200])

    clear()
    open(ROOT + '/site/wp-content/mu-plugins/famnb-test-captcha.php', 'w').write("<?php add_action('lostpassword_post', function($e){ if (empty($_POST['captcha'])) $e->add('captcha', 'no'); });")
    r = ask(requests.Session(), EMAIL)
    check('a CAPTCHA plugin on the lost password form guards it too', 'famnb_link_error=check' in r.headers['Location'] and not mails())
    os.remove(ROOT + '/site/wp-content/mu-plugins/famnb-test-captcha.php')
    open(ROOT + '/site/wp-content/mu-plugins/famnb-test-wplogin.php', 'w').write("<?php add_action('wp_login', function($login){ update_option('famnb_test_wp_login', $login); });")
    clear(); ask(requests.Session(), EMAIL); link, _ = last_link(); press(requests.Session(), link)
    check('signing in fires wp_login for other plugins', php("echo get_option('famnb_test_wp_login');") == 'member')
    os.remove(ROOT + '/site/wp-content/mu-plugins/famnb-test-wplogin.php'); php("delete_option('famnb_test_wp_login');")

    clear(); ask(requests.Session(), EMAIL); link, _ = last_link()
    php("update_option('famnb_email_link', '0');")
    page, r = press(requests.Session(), link)
    check('turned off: no offer on the card, links don\'t work, no emails', 'famnb_link=1' not in requests.get(APP).text and 'turned off' in page and php(f"echo get_user_meta({UID}, 'famnb_signin_link', true) ? 'kept' : 'gone';") == 'kept')
    open(MAIL, 'w').close(); ask(requests.Session(), EMAIL)
    check('and asking sends nothing', not mails())
finally:
    php("delete_option('famnb_email_link');")
    clear()
print(f'{sum(results)}/{len(results)} passed')
raise SystemExit(0 if all(results) else 1)
