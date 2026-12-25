"""Email invitations for people without an account (1.3.2, from Professional Notebook): a
single-use, 14-day link that lets the invited person create their account even when the site's
registration is closed, or sign in / accept when they already have one. Run after setup-site.sh;
puts its settings back."""
import json, os, re, subprocess, time, requests

SITE = 'http://localhost:8099'
B = SITE + '/wp-json/family-notebook/v1'
ROOT = os.environ.get('SITE_ROOT', '/tmp/famnb-site')
LOG = ROOT + '/site/wp-content/mail.log'
C = json.load(open(os.environ.get('CREDS', ROOT + '/creds.json')))
results = []
def check(name, cond, info=''):
    results.append(bool(cond)); print(('PASS' if cond else 'FAIL'), name, '' if cond else str(info)[:400])
def php(code):
    open('/tmp/famnb-inv.php', 'w').write("<?php $_SERVER['HTTP_HOST']='localhost:8099'; $_SERVER['REQUEST_URI']='/'; require '%s/site/wp-load.php'; global $wpdb; %s" % (ROOT, code))
    return subprocess.run(['php', '/tmp/famnb-inv.php'], capture_output=True, text=True).stdout.strip()
def api(u):
    s = requests.Session(); s.auth = (u, C[u]['app'].replace(' ', '')); return s
def browser(u):
    b = requests.Session()
    b.post(SITE + '/wp-login.php', data={'log': u, 'pwd': u + '-pass-123', 'wp-submit': 'Log In', 'testcookie': '1'}, cookies={'wordpress_test_cookie': 'WP Cookie check'})
    return b
def mails():
    return [json.loads(l) for l in open(LOG) if l.strip()] if os.path.exists(LOG) else []
def token_for(email):
    for m in reversed(mails()):
        to = m['to'] if isinstance(m['to'], str) else m['to'][0]
        hit = re.search(r'famnb_invite=([0-9a-f]{64})', m['message'])
        if to == email and hit:
            return hit.group(1), m['message']
    return '', ''
def app_url():
    return php("echo famnb_app_url();")
def signup(sess, token, name, pw):
    page = sess.get(app_url(), params={'famnb_invite': token}).text
    nonce = re.search(r'name="famnb_invite_nonce" value="([0-9a-f]+)"', page)
    return sess.post(SITE + '/wp-admin/admin-post.php', data={'action': 'famnb_invite_signup', 'famnb_invite': token, 'famnb_invite_nonce': nonce.group(1) if nonce else '', 'name': name, 'password': pw}, allow_redirects=False), page

A = api('admin')
stamp = str(int(time.time()))
email = f'newbie{stamp}@example.test'
before = {k: php(f"echo get_option('{k}');") for k in ('users_can_register', 'default_role')}
W = 0
try:
    php("update_option('users_can_register', 0); update_option('default_role', 'editor');")
    W = int(A.post(B + '/workspaces/create', json={'name': 'Invite signup', 'color': '#225588'}).json()['id'])
    code = php(f"echo $wpdb->get_var('SELECT join_code FROM '.$wpdb->prefix.'famnb_workspaces WHERE id={W}');")
    open(LOG, 'w').close()
    r = A.post(f'{B}/workspaces/{W}/users', json={'email': email, 'role': 'user'})
    check('inviting a new email sends an invitation', r.ok and r.json().get('status') == 'invite_sent_to_new_user', r.text)
    token, body = token_for(email)
    check('the email has a single-use invitation link', bool(token), body[:300])
    check('and no longer the workspace\'s shared join code', code not in body)
    check('only the token\'s hash is stored', token and token not in php("echo wp_json_encode(get_option('famnb_invites'));"))

    anon = requests.Session()
    page = anon.get(app_url(), params={'famnb_invite': token})
    check('signed out, the link shows a sign-up form with the invited email (registration closed)', 'Create account and join' in page.text and email in page.text, page.text[-600:])
    check('the page is not cached and sends no referrer', 'no-referrer' in page.headers.get('Referrer-Policy', '') and 'no-cache' in page.headers.get('Cache-Control', ''), page.headers)
    check('a wrong token says the link is not valid', 'not valid' in anon.get(app_url(), params={'famnb_invite': 'a' * 64}).text)
    r, _ = signup(requests.Session(), token, 'New Person', 'short')
    check('a short password is refused', r.status_code in (302, 303) and 'famnb_invite_error=password' in r.headers.get('Location', ''), r.headers.get('Location'))
    r, _ = requests.Session().post(SITE + '/wp-admin/admin-post.php', data={'action': 'famnb_invite_signup', 'famnb_invite': token, 'famnb_invite_nonce': 'bad', 'name': 'X', 'password': 'longenough1'}, allow_redirects=False), None
    check('a bad form nonce is refused', 'famnb_invite_error=failed' in r.headers.get('Location', ''), r.headers.get('Location'))
    sess = requests.Session()
    r, _ = signup(sess, token, 'New Person', 'long-enough-pass')
    uid = int(php(f"$u = get_user_by('email', '{email}'); echo $u ? $u->ID : 0;") or 0)
    check('a good form creates the account', uid > 0, r.headers.get('Location'))
    check('as a Subscriber, whatever the site\'s default role', php(f"echo implode(',', get_userdata({uid})->roles);") == 'subscriber' if uid else False, php(f"echo implode(',', get_userdata({uid})->roles);") if uid else '')
    check('signs them in and opens the workspace', f'#/w/{W}' in r.headers.get('Location', '') and any(c.name.startswith('wordpress_logged_in') for c in sess.cookies), r.headers.get('Location'))
    role = php(f"echo famnb_get_workspace_role({W}, {uid});") if uid else ''
    check('they join with the role they were invited with', role == 'user', role)
    check('the link works only once', 'already been used' in requests.Session().get(app_url(), params={'famnb_invite': token}).text)

    # Someone who already has an account signs in and accepts.
    email2 = f'later{stamp}@example.test'
    open(LOG, 'w').close()
    A.post(f'{B}/workspaces/{W}/users', json={'email': email2, 'role': 'contributor'})
    t2, _ = token_for(email2)
    out = browser('outsider')
    page = out.get(app_url(), params={'famnb_invite': t2}).text
    nonce = re.search(r'name="famnb_invite_nonce" value="([0-9a-f]+)"', page)
    check('signed in, the link shows an Accept button', 'Accept invitation' in page and nonce)
    check('opening the link alone does not join', not php(f"echo famnb_get_workspace_role({W}, {C['outsider']['id']});"))
    r = out.post(SITE + '/wp-admin/admin-post.php', data={'action': 'famnb_invite_accept', 'famnb_invite': t2, 'famnb_invite_nonce': nonce.group(1) if nonce else ''}, allow_redirects=False)
    check('Accept joins with the invited role', f'#/w/{W}' in r.headers.get('Location', '') and php(f"echo famnb_get_workspace_role({W}, {C['outsider']['id']});") == 'contributor', r.headers.get('Location'))

    # An invitation whose email already has an account offers sign-in, not sign-up.
    email3 = f'third{stamp}@example.test'
    open(LOG, 'w').close()
    A.post(f'{B}/workspaces/{W}/users', json={'email': email3, 'role': 'viewer'})
    t3, _ = token_for(email3)
    php(f"wp_insert_user(['user_login'=>'third{stamp}','user_email'=>'{email3}','user_pass'=>'third-pass-123']);")
    page = requests.Session().get(app_url(), params={'famnb_invite': t3}).text
    check('an email that has an account gets the sign-in form', 'You already have an account' in page and 'Create account and join' not in page)
    r, _ = signup(requests.Session(), t3, 'Dup', 'long-enough-pass')
    check('and no second account can be made for it', php(f"echo count(get_users(['search'=>'{email3}','search_columns'=>['user_email']]));") == '1')

    # Expired and trashed.
    open(LOG, 'w').close()
    A.post(f'{B}/workspaces/{W}/users', json={'email': f'old{stamp}@example.test', 'role': 'viewer'})
    t4, _ = token_for(f'old{stamp}@example.test')
    php(f"$l = get_option('famnb_invites'); $l[hash('sha256','{t4}')]['expires'] = time() - 10; update_option('famnb_invites', $l);")
    check('an expired invitation says so', 'expired' in requests.Session().get(app_url(), params={'famnb_invite': t4}).text)
    open(LOG, 'w').close()
    A.post(f'{B}/workspaces/{W}/users', json={'email': f'gone{stamp}@example.test', 'role': 'viewer'})
    t5, _ = token_for(f'gone{stamp}@example.test')
    A.delete(f'{B}/workspaces/{W}')
    r, _ = signup(requests.Session(), t5, 'Gone', 'long-enough-pass')
    check('an invitation to a deleted workspace no longer works', php(f"echo email_exists('gone{stamp}@example.test') ? 'y' : 'n';") == 'n')
finally:
    php(f"update_option('users_can_register', '{before['users_can_register']}'); update_option('default_role', '{before['default_role']}');")
    php(f"require_once ABSPATH.'wp-admin/includes/user.php'; foreach (['{email}','third{stamp}@example.test'] as $e) {{ $u = get_user_by('email', $e); if ($u) wp_delete_user($u->ID); }}")
    if W:
        php(f"famnb_purge_trashed_workspace({W}); famnb_delete_workspace_everything({W});")

print(f"\n{sum(results)}/{len(results)} passed")
raise SystemExit(0 if all(results) else 1)
