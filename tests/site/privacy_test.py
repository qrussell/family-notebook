"""Download my data and Delete my account (1.3.2, from Professional Notebook): GET /me/privacy
says what deleting would do, GET /me/export is a zip of the person's data and the files they
uploaded to their own workspaces (not other people's notes), 5 an hour; POST /me/delete emails a
single-use link (only its hash is stored), the card on the app page confirms, and deleting hands
shared workspaces to the next member, deletes the others, keeps notes made in other workspaces and
leaves comments without a name. Administrators can't delete themselves here. Run after
setup-site.sh; makes its own account and workspaces and removes what is left."""
import io, json, os, re, subprocess, zipfile, requests

ROOT = os.environ.get('SITE_ROOT', '/tmp/famnb-site')
U = 'http://localhost:8099'
B = U + '/wp-json/family-notebook/v1'
MAIL = ROOT + '/site/wp-content/mail.log'
C = json.load(open(os.environ.get('CREDS', ROOT + '/creds.json')))
results = []
def check(name, cond, info=''):
    results.append(bool(cond)); print(('PASS' if cond else 'FAIL'), name, '' if cond else str(info)[:300])
def php(code, admin=False):
    path = '/tmp/famnb-privacy-test.php'
    open(path, 'w').write(("<?php define( 'WP_ADMIN', true );" if admin else "<?php") + " $_SERVER['HTTP_HOST']='localhost:8099'; $_SERVER['REQUEST_URI']='/'; require '%s/site/wp-load.php'; %s" % (ROOT, code))
    return subprocess.run(['php', path], capture_output=True, text=True).stdout.strip()
def mails():
    return open(MAIL).read() if os.path.exists(MAIL) else ''
def browser(login, pw):
    s = requests.Session()
    s.post(U + '/wp-login.php', data={'log': login, 'pwd': pw, 'wp-submit': 'Log In', 'testcookie': '1', 'redirect_to': U + '/'}, cookies={'wordpress_test_cookie': 'WP Cookie check'})
    return s
def rest(s, path, method='GET'):
    nonce = s.get(U + '/wp-admin/admin-ajax.php?action=rest-nonce').text
    return s.request(method, B + path, headers={'X-WP-Nonce': nonce})
def field(html, name):
    m = re.search(r'name="%s" value="([^"]*)"' % re.escape(name), html)
    return m.group(1) if m else ''
def clear_limits():
    php("global $wpdb; $wpdb->query(\"DELETE FROM {$wpdb->options} WHERE option_name LIKE '%famnb_rl_%'\");")

APP = php("echo famnb_app_url();")
MEMBER = int(C['member']['id'])
# A throwaway account: owns "PT Solo" (alone, a note and a file) and "PT Shared" (with the member),
# and is a user in "PT Theirs" (the member's), where it writes a note and a comment.
setup = php(r"""
global $wpdb;
$uid = wp_insert_user( array( 'user_login' => 'pt_leaver', 'user_pass' => 'leaver-pass-123', 'user_email' => 'pt_leaver@example.test', 'display_name' => 'PT Leaver', 'role' => 'subscriber' ) );
$ws = array();
foreach ( array( 'PT Solo' => 'owner', 'PT Shared' => 'owner', 'PT Theirs' => 'user' ) as $name => $role ) {
	$wpdb->insert( $wpdb->prefix . 'famnb_workspaces', array( 'workspace_name' => $name, 'theme_color' => '#0284c7', 'join_code' => strtoupper( wp_generate_password( 10, false ) ), 'created_by' => $uid ) );
	$id = (int) $wpdb->insert_id; $ws[ $name ] = $id;
	$wpdb->insert( $wpdb->prefix . 'famnb_workspace_members', array( 'workspace_id' => $id, 'user_id' => $uid, 'app_role' => $role ) );
}
$wpdb->insert( $wpdb->prefix . 'famnb_workspace_members', array( 'workspace_id' => $ws['PT Shared'], 'user_id' => %d, 'app_role' => 'user' ) );
$wpdb->insert( $wpdb->prefix . 'famnb_workspace_members', array( 'workspace_id' => $ws['PT Theirs'], 'user_id' => %d, 'app_role' => 'owner' ) );
$note = function ( $title, $w ) use ( $uid ) {
	$id = wp_insert_post( array( 'post_type' => 'famnb_note_page', 'post_status' => 'publish', 'post_title' => $title, 'post_content' => wp_json_encode( array( array( 'type' => 'text', 'content' => $title . ' text' ) ) ), 'post_author' => $uid ) );
	update_post_meta( $id, '_famnb_workspace_id', $w );
	return $id;
};
$solo = $note( 'PT solo note', $ws['PT Solo'] );
$theirs = $note( 'PT note in theirs', $ws['PT Theirs'] );
$up = wp_upload_dir( null, false );
$rel = FAMNB_MEDIA_DIR . '/' . $ws['PT Solo'] . '/pt-photo.txt';
wp_mkdir_p( dirname( trailingslashit( $up['basedir'] ) . $rel ) );
file_put_contents( trailingslashit( $up['basedir'] ) . $rel, 'PT FILE BYTES' );
$m = wp_insert_post( array( 'post_type' => 'famnb_media', 'post_status' => 'publish', 'post_title' => 'pt-photo.txt', 'post_parent' => $solo, 'post_author' => $uid ) );
update_post_meta( $m, '_famnb_file', $rel ); update_post_meta( $m, '_famnb_workspace_id', $ws['PT Solo'] );
$c = wp_insert_comment( array( 'comment_post_ID' => $theirs, 'comment_content' => 'PT comment', 'comment_type' => FAMNB_COMMENT_TYPE, 'user_id' => $uid, 'comment_author' => 'PT Leaver', 'comment_author_email' => 'pt_leaver@example.test', 'comment_approved' => 1 ) );
echo wp_json_encode( array( 'uid' => $uid, 'ws' => $ws, 'solo' => $solo, 'theirs' => $theirs, 'media' => $m, 'path' => trailingslashit( $up['basedir'] ) . $rel, 'comment' => $c ) );
""" % (MEMBER, MEMBER))
S = json.loads(setup)
UID = S['uid']

clear_limits()
try:
    leaver = browser('pt_leaver', 'leaver-pass-123')
    admin = browser('admin', 'admin-pass-123')
    info = rest(leaver, '/me/privacy').json()
    check('Your Data says what deleting would do', info.get('can_delete') is True and info['workspaces'] == {'deleted': ['PT Solo'], 'handed_over': ['PT Shared']}, info)
    a = rest(admin, '/me/privacy').json()
    check('an administrator is told to use the dashboard', a.get('can_delete') is False and 'dashboard' in a.get('refusal', ''), a)
    check('a visitor gets no export', requests.get(B + '/me/export').status_code == 401)

    r = rest(leaver, '/me/export')
    ok = r.status_code == 200 and r.headers.get('Content-Type', '').startswith('application/zip') and 'my-notebook-data-' in r.headers.get('Content-Disposition', '')
    check('Download my data answers a zip file', ok, (r.status_code, r.headers, r.text[:200]))
    z = zipfile.ZipFile(io.BytesIO(r.content)) if ok else None
    names = z.namelist() if z else []
    data = json.loads(z.read('data.json')) if z else {}
    check('the zip holds data.json and the uploaded file', 'data.json' in names and any(n.startswith('files/') and n.endswith('pt-photo.txt') for n in names) and z.read([n for n in names if n.startswith('files/')][0]) == b'PT FILE BYTES', names)
    check('data.json has the profile, alerts and memberships', data.get('profile', {}).get('email') == 'pt_leaver@example.test' and 'email_alerts' in data and sorted(m['workspace'] for m in data.get('memberships', [])) == ['PT Shared', 'PT Solo', 'PT Theirs'], data.get('memberships'))
    titles = [n['title'] for w in data.get('workspaces', []) for n in w['notes']]
    check('it has the notes of workspaces they own, not the others', 'PT solo note' in titles and 'PT note in theirs' not in titles and sorted(w['name'] for w in data.get('workspaces', [])) == ['PT Shared', 'PT Solo'], titles)
    check('it has their comments', [c['text'] for c in data.get('comments', [])] == ['PT comment'], data.get('comments'))
    check('the download is not cached', 'no-store' in r.headers.get('Cache-Control', ''), r.headers)

    check('an administrator can\'t ask for a delete link', rest(admin, '/me/delete', 'POST').status_code == 403)
    before = len(mails())
    r = rest(leaver, '/me/delete', 'POST')
    new = mails()[before:]
    token = (re.findall(r'famnb_delete=([0-9a-f]{64})', new) or [''])[-1]
    check('Delete my account emails a link to the app page', r.ok and r.json().get('email') == 'pt_leaver@example.test' and token and 'Review and delete my account' in new, (r.status_code, r.text, new[:300]))
    stored = php(f"echo wp_json_encode( get_user_meta( {UID}, 'famnb_delete_token', true ) );")
    check('only the link\'s hash is stored', token and token not in stored and '"hash"' in stored, stored)

    bad = requests.get(APP, params={'famnb_delete': 'a' * 64}).text
    check('a wrong link shows the expired message, no form', 'has expired or was already used' in bad and 'famnb_delete_account' not in bad)
    page = leaver.get(APP, params={'famnb_delete': token})
    card = page.text
    check('the link shows the confirm card with what happens', 'pt_leaver@example.test' in card and 'PT Solo' in card and 'PT Shared' in card and 'famnb_delete_nonce' in card and 'Keep my account' in card, card[:300])
    check('the card page is not cached and sends no referrer', 'no-referrer' in page.headers.get('Referrer-Policy', '') and 'no-cache' in page.headers.get('Cache-Control', ''), page.headers)
    r = leaver.post(U + '/wp-admin/admin-post.php', data={'action': 'famnb_delete_account', 'famnb_delete': token}, allow_redirects=False)
    check('no nonce: nothing is deleted', r.status_code in (302, 303) and php(f"echo get_userdata({UID}) ? 'yes' : 'no';") == 'yes')
    r = leaver.post(U + '/wp-admin/admin-post.php', data={'action': 'famnb_delete_account', 'famnb_delete': token, 'famnb_delete_nonce': field(card, 'famnb_delete_nonce')}, allow_redirects=False)
    check('confirming deletes the account and says so', r.status_code in (302, 303) and 'famnb_deleted=1' in r.headers.get('Location', '') and php(f"echo get_userdata({UID}) ? 'yes' : 'no';") == 'no', (r.status_code, r.headers))
    done = requests.get(r.headers.get('Location', APP)).text
    check('the next page says the account was deleted', 'Your account was deleted' in done)
    after = json.loads(php("global $wpdb; $p = $wpdb->prefix; echo wp_json_encode( array("
        f"'solo' => (int) $wpdb->get_var( \"SELECT COUNT(*) FROM {{$p}}famnb_workspaces WHERE id = {S['ws']['PT Solo']}\" ),"
        f"'solo_note' => (bool) get_post( {S['solo']} ), 'media' => (bool) get_post( {S['media']} ), 'file' => file_exists( '{S['path']}' ),"
        f"'shared_owner' => (int) $wpdb->get_var( \"SELECT user_id FROM {{$p}}famnb_workspace_members WHERE workspace_id = {S['ws']['PT Shared']} AND app_role = 'owner'\" ),"
        f"'theirs_note' => (bool) get_post( {S['theirs']} ),"
        f"'comment' => array( (int) get_comment( {S['comment']} )->user_id, get_comment( {S['comment']} )->comment_author, get_comment( {S['comment']} )->comment_author_email ),"
        f"'members' => (int) $wpdb->get_var( \"SELECT COUNT(*) FROM {{$p}}famnb_workspace_members WHERE user_id = {UID}\" ) ) );"))
    check('their workspace nobody else used is gone, with its note and file', after['solo'] == 0 and not after['solo_note'] and not after['media'] and not after['file'], after)
    check('their shared workspace went to the other member', after['shared_owner'] == MEMBER, after)
    check('the note they made in someone else\'s workspace stays', after['theirs_note'], after)
    check('their comment stays without their name', after['comment'] == [0, 'Former member', ''], after['comment'])
    check('no memberships are left', after['members'] == 0, after)
    again = requests.get(APP, params={'famnb_delete': token}).text
    check('the link works once', 'has expired or was already used' in again)

    clear_limits()
    m = browser('member', 'member-pass-123')
    codes = [rest(m, '/me/export').status_code for _ in range(6)]
    check('Download my data is limited to 5 an hour', codes[:5] == [200] * 5 and codes[5] == 429, codes)
    policy = php("require_once ABSPATH . 'wp-admin/includes/plugin.php'; require_once ABSPATH . 'wp-admin/includes/misc.php'; require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-policy-content.php'; global $wp_actions; $wp_actions['admin_init'] = 1; famnb_privacy_policy_content(); $r = new ReflectionProperty( 'WP_Privacy_Policy_Content', 'policy_content' ); $r->setAccessible( true ); echo wp_json_encode( $r->getValue() );", admin=True)
    check('suggested privacy policy text is offered', 'Family Notebook' in policy and 'Your Data' in policy, policy[:200])
finally:
    clear_limits()
    php(f"""require_once ABSPATH . 'wp-admin/includes/user.php'; if ( get_userdata( {UID} ) ) {{ wp_delete_user( {UID} ); }}
foreach ( {json.dumps(list(S['ws'].values()))} as $w ) {{ famnb_delete_workspace_everything( $w ); }}
foreach ( array( {S['theirs']}, {S['solo']}, {S['media']} ) as $p ) {{ if ( get_post( $p ) ) wp_delete_post( $p, true ); }}
wp_delete_comment( {S['comment']}, true );""")

print('%d/%d passed' % (sum(results), len(results)))
raise SystemExit(0 if all(results) else 1)
