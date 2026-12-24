"""Fixes and hardening carried over from Professional Notebook for 1.3.1 (REST and pages).
Run after setup-site.sh:  python3 tests/site/pn_fixes_test.py
Adds two throwaway mu-plugins (a pretend CAPTCHA and a mail switch) and removes them again."""
import json, os, struct, subprocess, zlib, requests

SITE = 'http://localhost:8099'
B = SITE + '/wp-json/family-notebook/v1'
ROOT = os.environ.get('SITE_ROOT', '/tmp/famnb-site')
C = json.load(open(os.environ.get('CREDS', ROOT + '/creds.json')))
MU = ROOT + '/site/wp-content/mu-plugins/'
results = []


def check(name, cond, info=''):
    results.append(bool(cond))
    print(('PASS' if cond else 'FAIL'), name, '' if cond else info)


def rest(u):
    s = requests.Session()
    s.auth = (u, C[u]['app'].replace(' ', ''))
    return s


def browser(u, pw=None):
    """A signed-in browser session (cookies), as the app page and ?famnb_media see it."""
    s = requests.Session()
    s.post(SITE + '/wp-login.php', data={'log': u, 'pwd': pw or f'{u}-pass-123', 'wp-submit': 'Log In', 'redirect_to': SITE + '/notebook/', 'testcookie': '1'},
           cookies={'wordpress_test_cookie': 'WP Cookie check'}, allow_redirects=False)
    return s


def php(code):
    """Runs PHP inside WordPress on the test site."""
    boot = f"define('WP_USE_THEMES', false); require '{ROOT}/site/wp-load.php'; "
    return subprocess.run(['php', '-r', boot + code], capture_output=True, text=True).stdout.strip()


def png():
    raw = b'\x00\xff\x00\x00'
    chunk = lambda t, d: struct.pack('>I', len(d)) + t + d + struct.pack('>I', zlib.crc32(t + d) & 0xffffffff)
    return b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', struct.pack('>IIBBBBB', 1, 1, 8, 2, 0, 0, 0)) + chunk(b'IDAT', zlib.compress(raw)) + chunk(b'IEND', b'')


A, M, V, X = rest('admin'), rest('member'), rest('viewer'), rest('outsider')
W = int(A.post(B + '/workspaces/create', json={'name': 'PN fixes', 'color': '#336699'}).json()['id'])
A.post(f'{B}/workspaces/{W}/users', json={'email': 'member@example.test', 'role': 'user'})
A.post(f'{B}/workspaces/{W}/users', json={'email': 'viewer@example.test', 'role': 'viewer'})
folder = M.post(B + '/notes/create', json={'workspace_id': W, 'title': 'Folder', 'parent_id': 0}).json()
N = M.post(B + '/notes/create', json={'workspace_id': W, 'title': 'Note', 'parent_id': folder['id']}).json()['id']

# --- Organize fixes (PN 172b88d) and date chips (PN bc632a8) ---
r = M.put(f'{B}/notes/{N}', json={'content': {'tabs': [{'id': 'z', 'title': 'Z', 'blocks': [{'id': 'r', 'type': 'recipe-prep', 'baseServings': '1e999', 'ingredients': []}]}]}})
z = M.get(f'{B}/notes/{N}').json()['content']
check('a number that is too large is dropped, not the whole note', z.get('tabs') and z['tabs'][0]['blocks'][0]['type'] == 'recipe-prep' and 'baseServings' not in z['tabs'][0]['blocks'][0], z)
M.put(f'{B}/notes/{N}', json={'content': {'tabs': [{'id': 'u', 'title': 'U', 'blocks': [{'id': 'f', 'type': 'future-block', 'url': 'https://x.example/a%20b', 'text': '  two  spaces <b>x</b>'}]}]}})
fb = M.get(f'{B}/notes/{N}').json()['content']['tabs'][0]['blocks'][0]
check('unknown block text keeps %20 and inner spaces, tags stripped', fb.get('url') == 'https://x.example/a%20b' and 'two  spaces' in fb.get('text', '') and '<b>' not in fb.get('text', ''), fb)
html = '<p>Due <time class="fn-date" datetime="2027-01-15">15 Jan</time></p><p><img src=x onerror=alert(1)><script>alert(1)</script></p>'
M.put(f'{B}/notes/{N}', json={'content': {'tabs': [{'id': 't', 'title': 'P', 'blocks': [{'id': 'b', 'type': 'rich-text', 'content': html}]}]}})
out = M.get(f'{B}/notes/{N}').json()['content']['tabs'][0]['blocks'][0]['content']
check('a member keeps date chips in text', '<time class="fn-date" datetime="2027-01-15">' in out, out)
check('script and onerror are still removed', '<script' not in out and 'onerror' not in out, out)
s = M.post(B + '/templates', json={'workspace_id': W, 'title': 'Due', 'kind': 'snippet', 'content': {'html': html}})
check('a member keeps date chips in text templates', s.ok and '<time class=\\"fn-date\\"' in s.text or '<time class="fn-date"' in json.dumps(s.json().get('content')), s.text[:300])



# --- The app page can't be framed by other sites ---
r = browser('member').get(SITE + '/notebook/')
check('app page sends frame-ancestors self', "frame-ancestors 'self'" in r.headers.get('Content-Security-Policy', ''), r.headers)
check('app page sends X-Frame-Options SAMEORIGIN', r.headers.get('X-Frame-Options') == 'SAMEORIGIN', r.headers)
r = requests.get(SITE + '/')
check('other pages are left alone', 'frame-ancestors' not in r.headers.get('Content-Security-Policy', ''), r.headers)
check('the app loads its script (JSX runtime available)', 'react-jsx-runtime' in browser('member').get(SITE + '/notebook/').text)

# --- Opening an invite link never joins by itself ---
code = [w for w in A.get(B + '/workspaces').json() if int(w['id']) == W][0]['join_code']
bx = browser('outsider')
r = bx.get(f'{SITE}/notebook/?famnb_join={code}', allow_redirects=False)
mine = [int(w['id']) for w in X.get(B + '/workspaces').json()]
check('opening the link signed in does not join', W not in mine, mine)
check('the app page opens (no redirect into the workspace)', r.status_code == 200, r.status_code)
again = bx.get(f'{SITE}/notebook/').text
check('the code waits for a tap (kept for the app)', f'"pendingJoin":"{code}"' in again, again[:300])
r = X.post(B + '/join', json={'code': code})
mine = [int(w['id']) for w in X.get(B + '/workspaces').json()]
check('tapping Join (POST /join) joins as Viewer', r.ok and W in mine and r.json().get('role') == 'viewer', r.text)
fresh = requests.Session()
card = fresh.get(f'{SITE}/notebook/?famnb_join={code}').text
check('the sign-in card keeps the code for after signing in', f'famnb_join={code}' in card and 'name="famnb_login"' in card, card[-1500:])

# --- Sign-in card: other plugins' fields, wrong password back to the card ---
open(MU + 'famnb-test-captcha.php', 'w').write("""<?php
add_action( 'login_form', function () { echo '<p><label for="fn-test-captcha">Two plus two</label><input type="text" name="fn_test_captcha" id="fn-test-captcha"></p>'; } );
add_filter( 'authenticate', function ( $user ) {
    if ( isset( $_POST['log'] ) && ( $_POST['fn_test_captcha'] ?? '' ) !== '4' ) return new WP_Error( 'fn_test_captcha', 'Please answer the question.' );
    return $user;
}, 30 );
""")
try:
    s = requests.Session()
    page = s.get(SITE + '/notebook/').text
    check('the sign-in card shows fields from login_form', 'name="fn_test_captcha"' in page)
    base = {'log': 'member', 'wp-submit': 'Log In', 'redirect_to': SITE + '/notebook/', 'testcookie': '1', 'famnb_login': '1'}
    r = s.post(SITE + '/wp-login.php', data={**base, 'pwd': 'member-pass-123'}, cookies={'wordpress_test_cookie': 'WP Cookie check'}, allow_redirects=False)
    check('the CAPTCHA plugin can stop a sign-in from the card', r.status_code == 200 and 'Please answer the question' in r.text, r.status_code)
    r = s.post(SITE + '/wp-login.php', data={**base, 'pwd': 'member-pass-123', 'fn_test_captcha': '4'}, cookies={'wordpress_test_cookie': 'WP Cookie check'}, allow_redirects=False)
    check('with the right answer the card signs in', r.status_code == 302 and '/notebook/' in r.headers.get('Location', ''), (r.status_code, r.headers.get('Location')))
finally:
    os.remove(MU + 'famnb-test-captcha.php')
s = requests.Session()
r = s.post(SITE + '/wp-login.php', data={'log': 'member', 'pwd': 'wrong', 'wp-submit': 'Log In', 'redirect_to': SITE + '/notebook/', 'testcookie': '1', 'famnb_login': '1'},
           cookies={'wordpress_test_cookie': 'WP Cookie check'}, allow_redirects=False)
check('a wrong password goes back to the card', r.status_code == 302 and 'famnb_login_error=1' in r.headers.get('Location', ''), (r.status_code, r.headers.get('Location')))
check('the card says what went wrong', 'That email or password is not right' in s.get(r.headers.get('Location', SITE)).text)
r = requests.post(SITE + '/wp-login.php', data={'log': 'member', 'pwd': 'wrong', 'wp-submit': 'Log In', 'testcookie': '1'}, cookies={'wordpress_test_cookie': 'WP Cookie check'}, allow_redirects=False)
check('wp-login.php itself is unchanged', r.status_code == 200, r.status_code)

# --- Private files: no 7-day browser cache ---
up = M.post(B + '/media', data={'workspace_id': W, 'note_id': N, 'kind': 'photo'}, files={'file': ('dot.png', png(), 'image/png')})
check('a member uploads a photo', up.ok, up.text)
if up.ok:
    mid = up.json()['id']
    bm = browser('member')
    r = bm.get(f'{SITE}/?famnb_media={mid}')
    cc = r.headers.get('Cache-Control', '')
    check('photos are served with no-cache, not max-age', r.ok and 'no-cache' in cc and 'max-age=604800' not in cc, r.headers)
    r2 = bm.get(f'{SITE}/?famnb_media={mid}', headers={'If-None-Match': r.headers.get('ETag', '')})
    check('an unchanged photo answers 304', r2.status_code == 304, r2.status_code)
    A.delete(f'{B}/workspaces/{W}/users/{C["viewer"]["id"]}')
    r = browser('viewer').get(f'{SITE}/?famnb_media={mid}')
    check('someone removed from the workspace gets 404', r.status_code == 404, r.status_code)

# --- An invitation email that could not be sent says so ---
open(MU + 'famnb-test-mail-off.php', 'w').write("<?php add_filter( 'pre_wp_mail', '__return_false', 20 );\n")
try:
    r = A.post(f'{B}/workspaces/{W}/users', json={'email': 'nobody-yet@example.test', 'role': 'viewer'}).json()
    check('a failed invitation email answers invite_not_sent with the link', r.get('status') == 'invite_not_sent' and f'famnb_join={code}' in r.get('link', ''), r)
finally:
    os.remove(MU + 'famnb-test-mail-off.php')
r = A.post(f'{B}/workspaces/{W}/users', json={'email': 'nobody-else@example.test', 'role': 'viewer'}).json()
check('a sent invitation still answers invite_sent_to_new_user', r.get('status') == 'invite_sent_to_new_user', r)

# --- A deleted account leaves its workspaces; owned ones pass on or go ---
uid = int(php("echo wp_insert_user(['user_login'=>'gone','user_pass'=>'gone-pass-123','user_email'=>'gone@example.test','role'=>'subscriber']);"))
pw = php(f"$p = WP_Application_Passwords::create_new_application_password({uid}, ['name'=>'t']); echo $p[0];")
C['gone'] = {'id': uid, 'app': pw}
G = rest('gone')
shared = int(G.post(B + '/workspaces/create', json={'name': 'Gone shared', 'color': '#123456'}).json()['id'])
solo = int(G.post(B + '/workspaces/create', json={'name': 'Gone solo', 'color': '#123456'}).json()['id'])
G.post(f'{B}/workspaces/{shared}/users', json={'email': 'member@example.test', 'role': 'organizer'})
G.post(f'{B}/workspaces/{W}/users', json={'email': 'gone@example.test'})  # not allowed; just noise
A.post(f'{B}/workspaces/{W}/users', json={'email': 'gone@example.test', 'role': 'viewer'})
sn = G.post(B + '/notes/create', json={'workspace_id': solo, 'title': 'Solo note', 'parent_id': 0}).json()['id']
php(f"require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user({uid});")
rows = php(f"global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare(\"SELECT COUNT(*) FROM {{$wpdb->prefix}}famnb_workspace_members WHERE user_id = %d\", {uid}));")
check('a deleted account leaves every workspace', rows == '0', rows)
role = [w for w in M.get(B + '/workspaces').json() if int(w['id']) == shared]
check('a workspace it owned passes to the next member', role and role[0]['role'] == 'owner', role)
left = php(f"global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare(\"SELECT COUNT(*) FROM {{$wpdb->prefix}}famnb_workspaces WHERE id = %d\", {solo})) . '|' . (get_post({sn}) ? 'note' : 'none');")
check('a workspace with nobody left is deleted with its notes', left == '0|none', left)

# Creating a workspace with no color gets the default; no name is refused (no PHP warnings).
r = A.post(B + '/workspaces/create', json={'name': 'No color'})
check('a workspace made without a color gets the default color', r.ok and r.json().get('color') == '#0284c7', r.text)
r = A.post(B + '/workspaces/create', json={'color': '#123456'})
check('a workspace with no name is refused', r.status_code == 400, r.status_code)

print(f"\n{sum(results)}/{len(results)} passed")
raise SystemExit(0 if all(results) else 1)
