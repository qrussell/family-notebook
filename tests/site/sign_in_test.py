"""Password reset in the app and Sign out on other devices (1.3.2, from Professional Notebook):
Forgot Password? on the app's sign-in card opens a card on the app page (never says whether an
account exists, 5 requests an hour, CAPTCHA plugins on lostpassword_post still apply), the email
links back to the app page to choose the new password (mismatch, too short, single use, other
sessions ended, signed in), wp-login.php's own reset is unchanged, and Signed-in Devices ends
other sessions. Run after setup-site.sh; puts the member's password back."""
import json, os, re, subprocess, requests

ROOT = os.environ.get('SITE_ROOT', '/tmp/famnb-site')
U = 'http://localhost:8099'
B = U + '/wp-json/family-notebook/v1'
MAIL = ROOT + '/site/wp-content/mail.log'
C = json.load(open(os.environ.get('CREDS', ROOT + '/creds.json')))
results = []
def check(name, cond, info=''):
    results.append(bool(cond)); print(('PASS' if cond else 'FAIL'), name, '' if cond else str(info)[:300])
def php(code):
    path = '/tmp/famnb-sign-in-test.php'
    open(path, 'w').write("<?php $_SERVER['HTTP_HOST']='localhost:8099'; $_SERVER['REQUEST_URI']='/'; require '%s/site/wp-load.php'; %s" % (ROOT, code))
    return subprocess.run(['php', path], capture_output=True, text=True).stdout.strip()
APP = php("echo famnb_app_url();")
LOGIN = 'member'
UID = int(C[LOGIN]['id'])
EMAIL = php(f"echo get_userdata({UID})->user_email;")
OLD = LOGIN + '-pass-123'
def mails():
    return open(MAIL).read() if os.path.exists(MAIL) else ''
def browser(login=None, pw=None):
    s = requests.Session()
    if login:
        s.post(U + '/wp-login.php', data={'log': login, 'pwd': pw, 'wp-submit': 'Log In', 'testcookie': '1', 'redirect_to': U + '/'}, cookies={'wordpress_test_cookie': 'WP Cookie check'})
    return s
def rest(s, path, method='GET'):
    nonce = s.get(U + '/wp-admin/admin-ajax.php?action=rest-nonce').text
    return s.request(method, B + path, headers={'X-WP-Nonce': nonce})
def field(html, name):
    m = re.search(r'name="%s" value="([^"]*)"' % re.escape(name), html)
    return m.group(1) if m else ''
def ask(s, email):
    page = s.get(APP, params={'famnb_lost': '1'}).text
    return s.post(U + '/wp-admin/admin-post.php', data={'action': 'famnb_lost_password', 'famnb_lost_nonce': field(page, 'famnb_lost_nonce'), 'user_login': email}, allow_redirects=False)
def clear_limits():
    php("global $wpdb; $wpdb->query(\"DELETE FROM {$wpdb->options} WHERE option_name LIKE '%famnb_rl_%'\");")

clear_limits()
try:
    page = requests.get(APP).text
    check('the sign-in card links Forgot Password? to the app page', 'famnb_lost=1' in page and 'action=lostpassword' not in page)
    other = browser(LOGIN, OLD)
    check('the member is signed in elsewhere', rest(other, '/me/sessions').ok)
    v = browser()
    page = v.get(APP, params={'famnb_lost': '1'}).text
    check('the reset card shows on the app page, with its form', 'id="fn-lost-form"' in page and 'famnb_lost_nonce' in page)
    before = len(mails())
    r = ask(v, EMAIL)
    new = mails()[before:]
    key = (re.findall(r'famnb_reset=([A-Za-z0-9]+)', new) or [''])[-1]
    check('asking for a link says "sent"', r.status_code in (302, 303) and 'famnb_lost=sent' in r.headers.get('Location', ''), r.headers)
    check('the email links to the app page, not wp-login.php', key and 'famnb_reset=' in new and 'wp-login.php' not in new and 'Choose a new password' in new, new[:400])
    before = len(mails())
    r = ask(v, 'nobody-here@example.test')
    check('an unknown email gets the same answer and no email', 'famnb_lost=sent' in r.headers.get('Location', '') and len(mails()) == before)
    r = v.post(U + '/wp-admin/admin-post.php', data={'action': 'famnb_lost_password', 'famnb_lost_nonce': 'bad', 'user_login': EMAIL}, allow_redirects=False)
    check('a bad nonce sends nothing', 'sent' not in r.headers.get('Location', ''))
    for _ in range(4):
        r = ask(v, 'nobody-here@example.test')
    check('more than 5 requests an hour are refused', 'famnb_pw_error=busy' in r.headers.get('Location', ''), r.headers.get('Location'))
    clear_limits()
    mu = ROOT + '/site/wp-content/mu-plugins/sign-in-test-captcha.php'
    open(mu, 'w').write("<?php add_action('lostpassword_form', function () { echo '<input name=\"fake_captcha\" id=\"fake-captcha\">'; }); add_action('lostpassword_post', function ($errors) { if (empty($_POST['fake_captcha'])) $errors->add('captcha', 'Captcha!'); });")
    try:
        page = v.get(APP, params={'famnb_lost': '1'}).text
        before = len(mails())
        r = ask(v, EMAIL)
        check('CAPTCHA plugins show their field and can refuse', 'fake-captcha' in page and 'famnb_pw_error=check' in r.headers.get('Location', '') and len(mails()) == before, r.headers.get('Location'))
    finally:
        os.remove(mu)

    page = v.get(APP, params={'famnb_reset': key, 'login': LOGIN}).text
    check('the reset link opens the choose-password card for that account', 'id="fn-reset-form"' in page and EMAIL in page)
    check('a wrong key says the link has expired', 'expired' in v.get(APP, params={'famnb_reset': 'wrongkey', 'login': LOGIN}).text)
    nonce = field(page, 'famnb_reset_nonce')
    def reset(p1, p2, k=key):
        return v.post(U + '/wp-admin/admin-post.php', data={'action': 'famnb_reset_password', 'famnb_reset_nonce': nonce, 'rp_key': k, 'rp_login': LOGIN, 'pass1': p1, 'pass2': p2}, allow_redirects=False)
    check('two different passwords are refused', 'famnb_pw_error=mismatch' in reset('new-pass-1234', 'other-pass-1234').headers.get('Location', ''))
    check('a short password is refused', 'famnb_pw_error=short' in reset('short', 'short').headers.get('Location', ''))
    r = reset('new-pass-1234', 'new-pass-1234')
    check('a good password saves and goes to the app', r.status_code in (302, 303) and r.headers.get('Location', '').rstrip('/') == APP.rstrip('/') and any(c.name.startswith('wordpress_logged_in') for c in v.cookies), r.headers)
    check('the person is signed in', rest(v, '/me/sessions').ok)
    check('the old password no longer works, the new one does', php(f"echo (int) is_wp_error(wp_authenticate('{LOGIN}', '{OLD}')) . (int) ! is_wp_error(wp_authenticate('{LOGIN}', 'new-pass-1234'));") == '11')
    check('other sessions ended', rest(other, '/me/sessions').status_code in (401, 403))
    check('the link works once', 'expired' in requests.get(APP, params={'famnb_reset': key, 'login': LOGIN}).text)

    before = len(mails())
    php(f"retrieve_password('{LOGIN}');")
    new = mails()[before:]
    check("wp-login.php's own reset email is unchanged", 'wp-login.php?' in new.replace('\\/', '/') and 'action=rp' in new and 'famnb_reset' not in new, new[:300])

    a = browser(LOGIN, 'new-pass-1234'); b = browser(LOGIN, 'new-pass-1234')
    r = rest(a, '/me/sessions')
    check('Signed-in Devices counts the other sessions', r.ok and r.json()['others'] >= 2, r.text)
    r = rest(a, '/me/sessions/end', 'POST')
    check('Sign out on other devices ends them and keeps this one', r.ok and r.json()['others'] == 0 and rest(a, '/me/sessions').ok and rest(b, '/me/sessions').status_code in (401, 403) and rest(v, '/me/sessions').status_code in (401, 403), r.text)
    check('signed-out visitors may not use it', requests.post(B + '/me/sessions/end').status_code == 401)
finally:
    # wp_set_password keeps the application password the other tests use.
    php(f"wp_set_password('{OLD}', {UID});")
    clear_limits()

print(f"\n{sum(results)}/{len(results)} passed")
raise SystemExit(0 if all(results) else 1)
