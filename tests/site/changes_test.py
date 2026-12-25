"""Light change check (1.4.0): GET /workspaces/<id>/changes?since= lists notes saved, moved,
renamed or commented on since the last check, with the same version token the note reports,
and no content; it counts the workspace's notes so deletions show; members only. Run after setup-site.sh."""
import json, os, time, requests
B = 'http://localhost:8099/wp-json/family-notebook/v1'
ROOT = os.environ.get('SITE_ROOT', '/tmp/famnb-site')
C = json.load(open(os.environ.get('CREDS', ROOT + '/creds.json')))
def s(u):
    r = requests.Session(); r.auth = (u, C[u]['app'].replace(' ', '')); return r
A, M, V, O = [s(u) for u in ['admin', 'member', 'viewer', 'outsider']]
results = []
def check(name, cond, info=''):
    results.append(bool(cond)); print(('PASS' if cond else 'FAIL'), name, '' if cond else str(info)[:400])
WS = int(A.post(B + '/workspaces/create', json={'name': 'Changes family', 'color': '#0f766e'}).json()['id'])
A.post(f'{B}/workspaces/{WS}/users', json={'email': 'member@example.test', 'role': 'user'})
A.post(f'{B}/workspaces/{WS}/users', json={'email': 'viewer@example.test', 'role': 'viewer'})
ch = lambda sess, since=None: sess.get(f'{B}/workspaces/{WS}/changes', params={'since': since} if since else {})
try:
    F = A.post(B + '/notes/create', json={'workspace_id': WS, 'title': 'F', 'parent_id': 0}).json()['id']
    N1 = A.post(B + '/notes/create', json={'workspace_id': WS, 'title': 'One', 'parent_id': F}).json()['id']
    N2 = A.post(B + '/notes/create', json={'workspace_id': WS, 'title': 'Two', 'parent_id': F}).json()['id']
    r = ch(V).json()
    c0 = len(A.get(B + '/notes', params={'workspace_id': WS}).json())
    check('without since: the server time and the note count, nothing else', isinstance(r['now'], int) and r['count'] == c0 and r['notes'] == [], (r, c0))
    time.sleep(3)
    since = ch(V).json()['now']
    check('nothing changed: an empty list', ch(V, since).json()['notes'] == [])
    M.put(f'{B}/notes/{N1}', json={'title': 'One', 'content': {'tabs': [{'id': 't', 'title': 'P', 'blocks': [{'id': 'b', 'type': 'rich-text', 'content': '<p>secret words</p>'}]}]}})
    r = ch(V, since)
    got = r.json()['notes']
    check('a saved note is listed, the other is not', [n['id'] for n in got] == [N1], got)
    check('with the version the note itself reports', got and got[0]['version'] == V.get(f'{B}/notes/{N1}').json()['last_modified'], got)
    check('titles and folders, never content', got and set(got[0]) == {'id', 'title', 'parent_id', 'modified', 'comments', 'version'} and 'secret words' not in r.text, got)
    time.sleep(3); since = ch(V).json()['now']
    A.post(f'{B}/notes/{N2}/comments', json={'content': 'Hello', 'page_id': ''})
    got = ch(V, since).json()['notes']
    check('a new comment lists its note with the comment count', [(n['id'], n['comments']) for n in got] == [(N2, 1)], got)
    time.sleep(3); since = ch(V).json()['now']
    A.delete(f'{B}/notes/{N2}')
    r = ch(V, since).json()
    check('a deleted note shows as a lower count', r['count'] == c0 - 1, (r, c0))
    check('people outside the workspace are refused', ch(O, since).status_code in (401, 403) and requests.get(f'{B}/workspaces/{WS}/changes').status_code in (401, 403))
finally:
    A.delete(f'{B}/workspaces/{WS}')
print(f'{sum(results)}/{len(results)} passed')
raise SystemExit(0 if all(results) else 1)
