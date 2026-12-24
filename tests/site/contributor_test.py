"""Contributor role (1.4.0, from Professional Notebook): Contributors read everything, tick
checklists, chore charts and recipe ingredients, and comment. Anything else they send is ignored
or refused. Run after setup-site.sh."""
import json, os, subprocess, requests

SITE = 'http://localhost:8099'
B = SITE + '/wp-json/family-notebook/v1'
ROOT = os.environ.get('SITE_ROOT', '/tmp/famnb-site')
C = json.load(open(os.environ.get('CREDS', ROOT + '/creds.json')))
results = []
def check(name, cond, info=''):
    results.append(bool(cond)); print(('PASS' if cond else 'FAIL'), name, '' if cond else str(info)[:400])

def php(code):
    path = '/tmp/famnb-contrib-test.php'
    open(path, 'w').write("<?php $_SERVER['HTTP_HOST']='localhost:8099'; $_SERVER['REQUEST_URI']='/'; require '%s/site/wp-load.php'; global $wpdb; %s" % (ROOT, code))
    return subprocess.run(['php', path], capture_output=True, text=True).stdout.strip()

def api(u):
    s = requests.Session(); s.auth = (u, C[u]['app'].replace(' ', '')); return s

A, M, O = api('admin'), api('member'), api('outsider')
uid = {u: int(php(f"echo get_user_by('login','{u}')->ID;")) for u in ('member', 'outsider')}
W = 0
try:
    W = int(A.post(B + '/workspaces/create', json={'name': 'Contributor test', 'color': '#225588'}).json()['id'])
    r = A.post(f'{B}/workspaces/{W}/users', json={'email': 'member@example.test', 'role': 'contributor'})
    check('an owner can add someone as Contributor', r.ok, r.text)
    role = [w for w in M.get(B + '/workspaces').json() if int(w['id']) == W]
    check('the workspace list shows the Contributor role', role and role[0]['role'] == 'contributor', role)

    f = A.post(B + '/notes/create', json={'workspace_id': W, 'title': 'Home', 'parent_id': 0}).json()['id']
    n = A.post(B + '/notes/create', json={'workspace_id': W, 'title': 'Week', 'parent_id': f}).json()['id']
    content = {'tabs': [{'id': 't1', 'title': 'Main', 'blocks': [
        {'id': 'c1', 'type': 'checklist', 'title': 'Jobs', 'items': [{'id': 'i1', 'text': 'Dishes', 'category': '', 'completed': False}, {'id': 'i2', 'text': 'Bins', 'category': '', 'completed': False}]},
        {'id': 'h1', 'type': 'chore-chart', 'title': 'Chores', 'rows': [{'id': 'r1', 'text': 'Feed cat', 'category': '', 'days': [False] * 7}]},
        {'id': 'p1', 'type': 'recipe-prep', 'title': 'Soup', 'ingredients': [{'id': 'g1', 'text': 'Leeks', 'completed': False}], 'instructions': 'Boil.'},
        {'id': 'x1', 'type': 'rich-text', 'content': '<p>Original text</p>'},
    ]}]}
    r = A.put(f'{B}/notes/{n}', json={'content': content})
    check('test setup: a note with a checklist, chore chart, recipe and text', r.ok, r.text[:200])
    got = M.get(f'{B}/notes/{n}')
    check('a Contributor reads the note', got.ok and got.json()['title'] == 'Week', got.text[:200])

    sent = json.loads(json.dumps(content))
    blocks = sent['tabs'][0]['blocks']
    blocks[0]['items'][0]['completed'] = True
    blocks[0]['items'][1]['text'] = 'Hacked item'
    blocks[0]['items'].append({'id': 'i3', 'text': 'New item', 'completed': False})
    blocks[1]['rows'][0]['days'][2] = True
    blocks[1]['rows'][0]['text'] = 'Hacked row'
    blocks[2]['ingredients'][0]['completed'] = True
    blocks[2]['instructions'] = 'Hacked'
    blocks[3]['content'] = '<p>Hacked text</p>'
    sent['tabs'].append({'id': 't2', 'title': 'Extra', 'blocks': []})
    r = M.put(f'{B}/notes/{n}', json={'title': 'Hacked title', 'content': sent, 'parent_id': 0})
    check('a Contributor can save a note', r.ok, r.text[:200])
    now = A.get(f'{B}/notes/{n}').json()
    nb = now['content']['tabs'][0]['blocks']
    check('the checklist tick is saved', nb[0]['items'][0]['completed'] is True, nb[0])
    check('the chore chart tick is saved', nb[1]['rows'][0]['days'][2] is True, nb[1])
    check('the ingredient tick is saved', nb[2]['ingredients'][0]['completed'] is True, nb[2])
    check('item, row and instruction text stay as they were', nb[0]['items'][1]['text'] == 'Bins' and nb[1]['rows'][0]['text'] == 'Feed cat' and nb[2]['instructions'] == 'Boil.', nb)
    check('no items or pages are added', len(nb[0]['items']) == 2 and len(now['content']['tabs']) == 1, now['content'])
    check('text blocks stay as they were', 'Original text' in nb[3]['content'], nb[3])
    check('the title and folder stay as they were', now['title'] == 'Week' and php(f"echo wp_get_post_parent_id({n});") == str(f), now['title'])

    r = M.put(f'{B}/notes/{n}', json={'title': 'Only a title'})
    check('a save without content (a rename) is refused', r.status_code == 403, r.status_code)
    r = M.post(B + '/notes/create', json={'workspace_id': W, 'title': 'Mine', 'parent_id': f})
    check('a Contributor cannot create notes', r.status_code == 403, r.status_code)
    r = M.delete(f'{B}/notes/{n}')
    check('a Contributor cannot delete notes', r.status_code == 403 and A.get(f'{B}/notes/{n}').ok, r.status_code)
    r = M.post(B + '/media', data={'workspace_id': W, 'note_id': n, 'kind': 'file'}, files={'file': ('a.txt', b'hello', 'text/plain')})
    check('a Contributor cannot upload files', r.status_code == 403, r.status_code)
    r = M.post(f'{B}/workspaces/{W}/users', json={'email': 'outsider@example.test', 'role': 'viewer'})
    check('a Contributor cannot invite people', r.status_code == 403, r.status_code)
    r = M.post(f'{B}/notes/{n}/comments', json={'content': 'Dishes done'})
    check('a Contributor can comment', r.ok, r.text[:200])

    # Viewers still can't tick.
    A.put(f'{B}/workspaces/{W}/users/{uid["member"]}', json={'role': 'viewer'})
    sent2 = A.get(f'{B}/notes/{n}').json()['content']
    sent2['tabs'][0]['blocks'][0]['items'][1]['completed'] = True
    r = M.put(f'{B}/notes/{n}', json={'content': sent2})
    check('a Viewer still cannot save ticks', r.status_code == 403 and A.get(f'{B}/notes/{n}').json()['content']['tabs'][0]['blocks'][0]['items'][1]['completed'] is False, r.status_code)
    r = A.put(f'{B}/workspaces/{W}/users/{uid["member"]}', json={'role': 'contributor'})
    check('an owner can change a member to Contributor', r.ok and [w for w in M.get(B + '/workspaces').json() if int(w['id']) == W][0]['role'] == 'contributor', r.text[:200])

    # Invite link that makes Contributors.
    r = A.put(f'{B}/workspaces/{W}/invite', json={'role': 'contributor'})
    code = r.json().get('code') if r.ok else ''
    check('an invite link can make Contributors', r.ok and r.json().get('role') == 'contributor', r.text[:200])
    r = O.post(B + '/join', json={'code': code})
    mine = [w for w in O.get(B + '/workspaces').json() if int(w['id']) == W]
    check('joining by that link makes a Contributor', r.ok and mine and mine[0]['role'] == 'contributor', (r.text[:200], mine))
finally:
    if W:
        php(f"famnb_delete_workspace_everything({W});")

print(f'{sum(results)}/{len(results)} passed')
raise SystemExit(0 if all(results) else 1)
