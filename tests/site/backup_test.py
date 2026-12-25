"""Full backup (1.4.0, from Professional Notebook lab/professional-notebook!52): Settings > Export
Backup keeps comments, private photos and files and the notebook settings, and Import brings them
back (files checked like uploads). Trashed workspaces and join codes stay out; version 1 backups
still import. Run after setup-site.sh; puts its settings back."""
import base64, json, os, re, struct, subprocess, zlib, requests

SITE = 'http://localhost:8099'
B = SITE + '/wp-json/family-notebook/v1'
ROOT = os.environ.get('SITE_ROOT', '/tmp/famnb-site')
C = json.load(open(os.environ.get('CREDS', ROOT + '/creds.json')))
results = []
def check(name, cond, info=''):
    results.append(bool(cond)); print(('PASS' if cond else 'FAIL'), name, '' if cond else str(info)[:400])

def php(code):
    path = '/tmp/famnb-backup-test.php'
    open(path, 'w').write("<?php $_SERVER['HTTP_HOST']='localhost:8099'; $_SERVER['REQUEST_URI']='/'; require '%s/site/wp-load.php'; global $wpdb; %s" % (ROOT, code))
    return subprocess.run(['php', path], capture_output=True, text=True).stdout.strip()

def api(u):
    s = requests.Session(); s.auth = (u, C[u]['app'].replace(' ', '')); return s

def browser(u):
    b = requests.Session()
    b.post(SITE + '/wp-login.php', data={'log': u, 'pwd': u + '-pass-123', 'wp-submit': 'Log In', 'testcookie': '1'}, cookies={'wordpress_test_cookie': 'WP Cookie check'})
    return b

def png(w, h):
    raw = b''.join(b'\x00' + b'\x10\x80\xf0' * w for _ in range(h))
    chunk = lambda t, d: struct.pack('>I', len(d)) + t + d + struct.pack('>I', zlib.crc32(t + d) & 0xffffffff)
    return b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', struct.pack('>IIBBBBB', w, h, 8, 2, 0, 0, 0)) + chunk(b'IDAT', zlib.compress(raw)) + chunk(b'IEND', b'')

def nonces(adm):
    h = adm.get(SITE + '/wp-admin/admin.php?page=family-notebook').text
    ex = re.search(r'name="action" value="famnb_export_app_data">\s*<input[^>]*name="_wpnonce" value="([0-9a-f]+)"', h)
    im = re.search(r'name="action" value="famnb_import_app_data">\s*<input[^>]*name="_wpnonce" value="([0-9a-f]+)"', h)
    return (ex.group(1) if ex else ''), (im.group(1) if im else ''), h

def export(adm, ws_ids, files=True, settings=True):
    ex, _, _ = nonces(adm)
    data = [('action', 'famnb_export_app_data'), ('_wpnonce', ex)] + [('famnb_export_workspaces[]', str(w)) for w in ws_ids]
    if files: data.append(('famnb_export_files', '1'))
    if settings: data.append(('famnb_export_settings', '1'))
    r = adm.post(SITE + '/wp-admin/admin-post.php', data=data)
    try:
        return r.json()
    except Exception:
        return {'_error': r.status_code, '_text': r.text[:300]}

def import_(adm, backup, settings=False):
    _, im, _ = nonces(adm)
    data = {'action': 'famnb_import_app_data', '_wpnonce': im}
    if settings: data['famnb_import_settings'] = '1'
    return adm.post(SITE + '/wp-admin/admin-post.php', data=data, files={'famnb_import_file': ('backup.json', json.dumps(backup), 'application/json')}, allow_redirects=False)

def ws_ids_named(name):
    return [int(x) for x in php(f"echo implode(',', $wpdb->get_col($wpdb->prepare('SELECT id FROM '.$wpdb->prefix.'famnb_workspaces WHERE workspace_name = %s ORDER BY id', '{name}')));").split(',') if x]

A, M = api('admin'), api('member')
ADM = browser('admin')
uid = {u: int(php(f"echo get_user_by('login','{u}')->ID;")) for u in ('admin', 'member', 'organizer')}
opts = ('app_name', 'app_icon_id', 'offline_notice')
before = {k: php(f"echo wp_json_encode(get_option('famnb_{k}', null));") for k in opts}
try:
    # A workspace with a member, a card, a photo note and comments.
    icon = A.post(SITE + '/wp-json/wp/v2/media', headers={'Content-Disposition': 'attachment; filename="bk-icon.png"', 'Content-Type': 'image/png'}, data=png(64, 64)).json()['id']
    W = int(A.post(B + '/workspaces/create', json={'name': 'Backup family', 'color': '#225588'}).json()['id'])
    A.post(f'{B}/workspaces/{W}/users', json={'email': 'member@example.test', 'role': 'user'})
    A.post(f'{B}/workspaces/{W}/users', json={'email': 'organizer@example.test', 'role': 'organizer'})
    f = A.post(B + '/notes/create', json={'workspace_id': W, 'title': 'Trips', 'parent_id': 0}).json()['id']
    n = A.post(B + '/notes/create', json={'workspace_id': W, 'title': 'Beach photos', 'parent_id': f}).json()['id']
    ph = A.post(B + '/media', data={'workspace_id': W, 'note_id': n, 'kind': 'photo'}, files={'file': ('beach.png', png(40, 20), 'image/png')}).json()
    content = {'tabs': [{'id': 't1', 'title': 'P', 'blocks': [{'id': 'b1', 'type': 'photos', 'title': '', 'items': [{'id': 'i1', 'mediaId': ph['id'], 'caption': 'Sunset'}]}]}]}
    r = A.put(f'{B}/notes/{n}', json={'content': content})
    check('test setup: workspace with a photo note', 'id' in ph and r.ok, (ph, r.text[:200]))
    org_name = php(f"echo get_userdata({uid['organizer']})->display_name;")
    M.post(f'{B}/notes/{n}/comments', json={'content': f'What a sunset @{org_name}', 'page_id': 't1', 'mentions': [uid['organizer']]})
    A.post(f'{B}/notes/{n}/comments', json={'content': 'Thanks!'})
    TW = int(M.post(B + '/workspaces/create', json={'name': 'Backup trashed', 'color': '#111111'}).json()['id'])
    M.delete(f'{B}/workspaces/{TW}')
    php(f"update_option('famnb_app_name', 'Backup Name'); update_option('famnb_app_icon_id', {icon}); update_option('famnb_offline_notice', 'Backup notice');")

    # --- Export ---
    check('only administrators can export', 'Unauthorized' in browser('organizer').post(SITE + '/wp-admin/admin-post.php', data={'action': 'famnb_export_app_data', 'famnb_export_workspaces[]': W}).text)
    _, _, page = nonces(ADM)
    check('the export list leaves out trashed workspaces', 'Backup family' in page and 'Backup trashed' not in page)
    d = export(ADM, [W, TW])
    ws = {w['workspace_name']: w for w in d.get('workspaces', [])}
    check('backup version 2', d.get('version') == '2', d)
    check('a deleted workspace (in the trash) is left out', 'Backup family' in ws and 'Backup trashed' not in ws, list(ws))
    check('no join codes in the backup', all('join_code' not in w for w in d.get('workspaces', [])))
    cms = [c for c in d.get('comments', []) if c['note_id'] == n]
    check('comments are in it, with authors and mentions by email', len(cms) == 2 and any(c['email'] == 'member@example.test' and c['mentions'] == ['organizer@example.test'] and c['page_id'] == 't1' for c in cms), cms)
    check('private photos are in it', any(m['old_id'] == ph['id'] and m['file'] and m['file']['data'] for m in d.get('media', [])), [{k: v for k, v in m.items() if k not in ('file', 'thumb')} for m in d.get('media', [])])
    s = d.get('settings', {})
    check('settings are in it, the app icon as a picture', s.get('app_name') == 'Backup Name' and s.get('offline_notice') == 'Backup notice' and str(s.get('app_icon_id')) in d.get('images', {}), s)
    check('no site-specific settings (starter workspace, login URL)', not any(k in s for k in ('starter_workspace_id', 'app_login_url')), list(s))
    d2 = export(ADM, [W], files=False, settings=False)
    check('photos and files and settings can be left out', d2.get('media') == [] and 'settings' not in d2, (d2.get('media'), list(d2)))

    # --- Import ---
    php("update_option('famnb_app_name', 'Changed'); update_option('famnb_offline_notice', 'Changed');")
    r = import_(ADM, d)
    check('import without "restore the settings" leaves the settings alone', r.status_code in (302, 303) and php("echo get_option('famnb_app_name');") == 'Changed', (r.status_code, r.text[:200]))
    new_w = ws_ids_named('Backup family')[-1]
    roles = json.loads(php(f"echo wp_json_encode($wpdb->get_results('SELECT user_id, app_role FROM '.$wpdb->prefix.'famnb_workspace_members WHERE workspace_id={new_w}', ARRAY_A));"))
    check('members found by email keep their roles', new_w != W and {(int(x['user_id']), x['app_role']) for x in roles} >= {(uid['admin'], 'owner'), (uid['member'], 'user'), (uid['organizer'], 'organizer')}, roles)
    notes = {x['title']: x for x in M.get(f'{B}/notes?workspace_id={new_w}').json()}
    new_n = int(notes.get('Beach photos', {}).get('id', 0))
    check('the member sees the imported notes', new_n and new_n != n, list(notes))
    cm = M.get(f'{B}/notes/{new_n}/comments').json().get('comments', [])
    check('comments come back with their authors', len(cm) == 2 and {x['author_id'] for x in cm} == {uid['member'], uid['admin']}, cm)
    check('and their page and mentions', any(x['page_id'] == 't1' and x['mentions'] == [uid['organizer']] for x in cm), cm)
    body = M.get(f'{B}/notes/{new_n}').json()
    try:
        mid = int(body['content']['tabs'][0]['blocks'][0]['items'][0]['mediaId'])
    except Exception:
        mid = 0
    check('the photo block points at a new copy of the photo', mid and mid != ph['id'] and php(f"echo get_post_meta({mid}, '_famnb_workspace_id', true);") == str(new_w), (mid, body.get('content')))
    img = browser('member').get(f'{SITE}/?famnb_media={mid}')
    check('the member can open the restored photo', img.ok and img.content.startswith(b'\x89PNG'), img.status_code)
    path = php(f"echo get_post_meta({mid}, '_famnb_file', true);")
    check('stored in the private folder under a random name', re.match(rf'^family-notebook/{new_w}/[A-Za-z0-9]{{32}}\.png$', path), path)
    check('the restored photo counts as used by the note', php(f"echo in_array({mid}, array_map('intval', get_post_meta({new_n}, '_famnb_media_ref')), true) ? 'y' : 'n';") == 'y')

    r = import_(ADM, {'version': '2', 'workspaces': [{'id': 1, 'workspace_name': 'Backup only settings', 'theme_color': '#123456'}], 'settings': d['settings'], 'images': d['images']}, settings=True)
    new_icon = int(php("echo (int) get_option('famnb_app_icon_id');") or 0)
    check('with "restore the settings" they come back, the icon as a new picture', php("echo get_option('famnb_app_name');") == 'Backup Name' and php("echo get_option('famnb_offline_notice');") == 'Backup notice' and new_icon not in (0, icon) and php(f"echo wp_attachment_is_image({new_icon}) ? 'y' : 'n';") == 'y', new_icon)
    r = import_(ADM, {'version': '2', 'workspaces': [], 'settings': {'app_name': '<script>x</script>Hi', 'media_file_mb': 9999, 'starter_workspace_id': 5, 'data_version': 0}}, settings=True)
    check('restored settings go through their own cleaning', '<script' not in php("echo get_option('famnb_app_name');") and php("echo get_option('famnb_media_file_mb');") == '200', php("echo get_option('famnb_app_name'), '|', get_option('famnb_media_file_mb');"))
    check('settings outside the list are ignored', php("echo get_option('famnb_data_version');") not in ('0', ''))

    # --- Hostile files ---
    evil = {'version': '2', 'workspaces': [{'id': 9, 'workspace_name': 'Backup evil', 'theme_color': '#000000'}],
            'images': {'77': {'name': 'x.svg', 'mime': 'image/svg+xml', 'data': base64.b64encode(b'<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>').decode()}},
            'settings': {'app_icon_id': 77},
            'notes': [{'old_id': 5, 'title': 'E', 'content': '[]', 'parent_id': 0, 'workspace_id': 9}],
            'media': [{'old_id': 1, 'workspace_id': 9, 'note_id': 5, 'name': 'shell.php', 'file': {'name': 'shell.php', 'data': base64.b64encode(b'<?php echo 1;').decode()}},
                      {'old_id': 2, 'workspace_id': 9, 'note_id': 5, 'name': 'fake.png', 'file': {'name': 'fake.png', 'data': base64.b64encode(b'<?php system($_GET[1]);').decode()}},
                      {'old_id': 3, 'workspace_id': 9, 'note_id': 5, 'name': '../../x.png', 'file': {'name': '../../x.png', 'data': base64.b64encode(png(5, 5)).decode()}}]}
    r = import_(ADM, evil, settings=True)
    ew = ws_ids_named('Backup evil')[-1]
    files = php(f"echo implode(',', array_map(function($p){{return get_post_meta($p,'_famnb_file',true);}}, get_posts(['post_type'=>'famnb_media','posts_per_page'=>-1,'fields'=>'ids','meta_key'=>'_famnb_workspace_id','meta_value'=>{ew}])));")
    check('PHP files and fake images are refused, a real image with a path in its name is kept under a random name', files.count(',') == 0 and re.match(rf'^family-notebook/{ew}/[A-Za-z0-9]{{32}}\.png$', files or ''), files)
    up = ROOT + '/site/wp-content/uploads'
    check('nothing written outside the private folder', not os.path.exists(up + '/x.png') and not os.path.exists(ROOT + '/site/wp-content/x.png') and not any(f.endswith('.php') and f != 'index.php' for _, _, fs in os.walk(up + '/family-notebook') for f in fs))
    check('an SVG app icon is refused', php("echo (int) get_option('famnb_app_icon_id');") == '0')

    v1 = {'version': '1.0.0', 'workspaces': [{'id': 3, 'workspace_name': 'Backup v1', 'theme_color': '#00aa00', 'join_code': 'X'}], 'members': [], 'notes': [{'old_id': 1, 'title': 'Old', 'content': '[]', 'parent_id': 0, 'workspace_id': 3}], 'templates': []}
    r = import_(ADM, v1)
    v1w = ws_ids_named('Backup v1')
    check('a version 1 backup still imports (owned by whoever imports)', v1w and php(f"echo $wpdb->get_var('SELECT user_id FROM '.$wpdb->prefix.'famnb_workspace_members WHERE workspace_id={v1w[-1]} AND app_role=\"owner\"');") == str(uid['admin']) and php(f"echo $wpdb->get_var('SELECT join_code FROM '.$wpdb->prefix.'famnb_workspaces WHERE id={v1w[-1]}');") != 'X')
finally:
    for k, v in before.items():
        php(f"$v = json_decode('{v}', true); if (null === $v) delete_option('famnb_{k}'); else update_option('famnb_{k}', $v);")
    for name in ('Backup family', 'Backup only settings', 'Backup evil', 'Backup v1'):
        for w in ws_ids_named(name):
            php(f"famnb_delete_workspace_everything({w});")
    for w in ws_ids_named('Backup trashed'):
        php(f"famnb_purge_trashed_workspace({w});")

print(f'{sum(results)}/{len(results)} passed')
raise SystemExit(0 if all(results) else 1)
