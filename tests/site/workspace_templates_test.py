"""Workspace templates (1.4.0): owners and organizers save a snapshot of a workspace (folders,
notes, the workspace's own templates, card, colour), unticked, without due dates, people,
comments, photos or files; it stays the same when the workspace changes or is deleted; the author
sees it, everyone does when shared; a new workspace starts from it with links pointing at its own
notes; only the author or an admin deletes it; it never shows among note templates or in backups.
Run after setup-site.sh."""
import json, os, re, subprocess, requests
B = 'http://localhost:8099/wp-json/family-notebook/v1'
ROOT = os.environ.get('SITE_ROOT', '/tmp/famnb-site')
C = json.load(open(os.environ.get('CREDS', ROOT + '/creds.json')))
def s(u):
    r = requests.Session(); r.auth = (u, C[u]['app'].replace(' ', '')); return r
A, M, O, V, X = [s(u) for u in ['admin', 'member', 'organizer', 'viewer', 'outsider']]
results = []
def check(name, cond, info=''):
    results.append(bool(cond)); print(('PASS' if cond else 'FAIL'), name, '' if cond else str(info)[:500])
made_ws, made_tpl = [], []
WS = int(O.post(B + '/workspaces/create', json={'name': 'Camping', 'color': '#b45309'}).json()['id']); made_ws.append((O, WS))
O.post(f'{B}/workspaces/{WS}/users', json={'email': 'member@example.test', 'role': 'user'})
O.post(f'{B}/workspaces/{WS}/users', json={'email': 'viewer@example.test', 'role': 'viewer'})
try:
    for n in O.get(B + '/notes', params={'workspace_id': WS}).json():  # starter notes, if the site adds any
        O.delete(f'{B}/notes/{n["id"]}')
    F = O.post(B + '/notes/create', json={'workspace_id': WS, 'title': 'Trip', 'parent_id': 0}).json()['id']
    N1 = O.post(B + '/notes/create', json={'workspace_id': WS, 'title': 'Packing', 'parent_id': F}).json()['id']
    N2 = O.post(B + '/notes/create', json={'workspace_id': WS, 'title': 'Plan', 'parent_id': F}).json()['id']
    mid = int(C['member']['id'])
    O.put(f'{B}/notes/{N1}', json={'title': 'Packing', 'content': {'tabs': [{'id': 't', 'title': 'P', 'blocks': [
        {'id': 'c', 'type': 'checklist', 'items': [{'id': 1, 'text': 'Tent', 'category': '', 'completed': True, 'assignee': mid, 'due': '2027-06-01'}]},
        {'id': 'p', 'type': 'photos', 'items': [{'id': 1, 'mediaId': 999999, 'caption': 'x'}]}]}]}})
    O.put(f'{B}/notes/{N2}', json={'title': 'Plan', 'content': {'tabs': [{'id': 't', 'title': 'P', 'blocks': [
        {'id': 'r', 'type': 'rich-text', 'content': f'<p>See <a class="fn-note-link" data-note="{N1}" data-folder="{F}" data-ws="{WS}" href="#/w/{WS}/f/{F}/n/{N1}">Packing</a></p>'}]}]}})
    O.post(f'{B}/notes/{N2}/comments', json={'content': 'secret comment', 'page_id': 't'})
    O.post(B + '/templates', json={'workspace_id': WS, 'title': 'Day plan', 'content': {'tabs': [{'id': 'x', 'title': 'Day', 'blocks': []}]}})
    O.put(f'{B}/workspaces/{WS}/card', json={'about': 'Our camping trips', 'logo': '⛺', 'pinned': [N1]})

    r = M.post(f'{B}/workspaces/{WS}/save-template', json={'name': 'Nope'})
    check('a user of the workspace can\'t save it as a template', r.status_code == 403, r.text)
    check('a name is needed', O.post(f'{B}/workspaces/{WS}/save-template', json={'name': ' '}).status_code == 400)
    r = O.post(f'{B}/workspaces/{WS}/save-template', json={'name': 'Camping trip', 'description': 'Lists for a weekend away', 'shared': False})
    t = r.json(); made_tpl.append(t.get('id'))
    check('the organizer saves it', r.status_code == 200 and t['name'] == 'Camping trip' and t['folders'] == 1 and t['notes'] == 2 and t['color'] == '#b45309' and t['mine'] and not t['shared'], t)
    raw = subprocess.run(['php', '-r', f"$_SERVER['HTTP_HOST']='localhost:8099'; $_SERVER['REQUEST_URI']='/'; require '{ROOT}/site/wp-load.php'; echo get_post_field('post_content', {t['id']});"], capture_output=True, text=True).stdout
    check('the snapshot has no comments, people, ticks, due dates or photos', 'secret comment' not in raw and '"completed":true' not in raw and '2027-06-01' not in raw and '999999' not in raw and f'"assignee":{mid}' not in raw and 'Tent' in raw, raw[:400])
    check('it is not listed among note templates', all(x.get('title') != 'Camping trip' for x in O.get(B + '/templates', params={'workspace_id': WS}).json()))
    lst = lambda sess: [x['name'] for x in sess.get(B + '/workspace-templates').json()]
    check('the author sees it; others don\'t until it is shared; admins do', 'Camping trip' in lst(O) and 'Camping trip' not in lst(X) and 'Camping trip' in lst(A))
    r = X.post(B + '/workspaces/create', json={'name': 'Sneaky', 'color': '#000000', 'template_id': t['id']}); made_ws.append((X, r.json()['id']))
    check('someone who can\'t see it gets an empty workspace from its id', len(X.get(B + '/notes', params={'workspace_id': r.json()['id']}).json()) == len(X.get(B + '/notes', params={'workspace_id': made_ws[-1][1]}).json()) and all(n['title'] != 'Packing' for n in X.get(B + '/notes', params={'workspace_id': r.json()['id']}).json()))

    O.put(f'{B}/notes/{N1}', json={'title': 'Packing changed later'})
    O.delete(f'{B}/workspaces/{WS}')
    t2 = O.post(f'{B}/workspaces/{WS}/save-template', json={'name': 'x'})
    check('a deleted workspace can\'t be saved', t2.status_code == 403)
    r = O.post(B + '/workspaces/create', json={'name': 'Camping 2027', 'color': '#b45309', 'template_id': t['id']})
    NEW = int(r.json()['id']); made_ws.append((O, NEW))
    notes = {n['title']: n for n in O.get(B + '/notes', params={'workspace_id': NEW}).json()}
    check('a new workspace from it has the folder and notes as saved, even after the original changed and was deleted', set(notes) == {'Trip', 'Packing', 'Plan'}, list(notes))
    plan = O.get(f'{B}/notes/{notes["Plan"]["id"]}').json()['content']['tabs'][0]['blocks'][0]['content']
    pk, tf = notes['Packing']['id'], notes['Trip']['id']
    check('links between its notes point at the new notes', f'data-note="{pk}"' in plan and f'data-ws="{NEW}"' in plan and f'#/w/{NEW}/f/{tf}/n/{pk}' in plan, plan)
    pack = O.get(f'{B}/notes/{pk}').json()['content']['tabs'][0]['blocks']
    check('items are unticked and nobody\'s, with no due date', pack[0]['items'][0]['completed'] is False and not pack[0]['items'][0].get('due') and not pack[0]['items'][0].get('assignee'), pack)
    check('the workspace\'s own templates come along', any(x.get('title') == 'Day plan' and x.get('workspace_id') == NEW for x in O.get(B + '/templates', params={'workspace_id': NEW}).json()))
    card = O.get(f'{B}/workspaces/{NEW}/card').json()
    check('so does the card, pinned to the new note', card.get('about') == 'Our camping trips' and card.get('logo') == '⛺' and [p['id'] if isinstance(p, dict) else p for p in card.get('pinned', [])] == [pk], card)
    check('only its creator is in the new workspace', [u['email'] for u in O.get(f'{B}/workspaces/{NEW}/users').json()] == ['organizer@example.test'] or len(O.get(f'{B}/workspaces/{NEW}/users').json()) == 1)
    check('no comments come along', all(not c for c in [O.get(f'{B}/notes/{notes["Plan"]["id"]}/comments').json().get('comments')]))

    t3 = O.post(f'{B}/workspaces/{NEW}/save-template', json={'name': 'Shared camping', 'shared': True}).json(); made_tpl.append(t3['id'])
    check('a shared template is offered to everyone', 'Shared camping' in lst(X) and 'Shared camping' in lst(M))
    check('only its author or an admin can delete it', X.delete(f'{B}/workspace-templates/{t3["id"]}').status_code == 403 and A.delete(f'{B}/workspace-templates/{t3["id"]}').status_code == 200 and 'Shared camping' not in lst(O))
    check('the author deletes their own', O.delete(f'{B}/workspace-templates/{t["id"]}').status_code == 200 and 'Camping trip' not in lst(O))
    check('note templates can\'t be deleted through this route', O.delete(f'{B}/workspace-templates/{O.get(B + "/templates", params={"workspace_id": NEW}).json()[0]["id"]}').status_code == 404)
finally:
    for sess, w in made_ws:
        sess.delete(f'{B}/workspaces/{w}')
    for tid in made_tpl:
        A.delete(f'{B}/workspace-templates/{tid}')
print(f'{sum(results)}/{len(results)} passed')
raise SystemExit(0 if all(results) else 1)
