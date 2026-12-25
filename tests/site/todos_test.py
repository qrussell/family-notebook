"""Checklist to-dos with a person and a due date (1.4.0, from Professional Notebook): checklist
items take a person and a due date, Contributors can't change them, open ones show in Upcoming
and in reminder emails, which go to the person named (everyone when nobody is). Run after
setup-site.sh."""
import json, os, subprocess, datetime, requests
B = 'http://localhost:8099/wp-json/family-notebook/v1'
ROOT = os.environ.get('SITE_ROOT', '/tmp/famnb-site')
LOG = ROOT + '/site/wp-content/mail.log'
C = json.load(open(os.environ.get('CREDS', ROOT + '/creds.json')))
def s(u):
    r = requests.Session(); r.auth = (u, C[u]['app'].replace(' ', '')); return r
A, M, O = [s(u) for u in ['admin', 'member', 'organizer']]
results = []
def check(name, cond, info=''):
    results.append(bool(cond)); print(('PASS' if cond else 'FAIL'), name, '' if cond else str(info)[:400])
def php(code):
    open('/tmp/famnb-td.php', 'w').write("<?php $_SERVER['HTTP_HOST']='localhost:8099'; $_SERVER['REQUEST_URI']='/'; require '%s/site/wp-load.php'; global $wpdb; %s" % (ROOT, code))
    return subprocess.run(['php', '/tmp/famnb-td.php'], capture_output=True, text=True).stdout.strip()
def mails():
    return [json.loads(l) for l in open(LOG) if l.strip()] if os.path.exists(LOG) else []
def to(u):
    return [m['message'] for m in mails() if (m['to'] if isinstance(m['to'], str) else m['to'][0]) == f'{u}@example.test']
RESET = "foreach(['famnb_email_prefs','famnb_reminders_sent','famnb_digest_sent'] as $k) delete_metadata('user',0,$k,'',true); delete_option('famnb_email_alerts');"
php(RESET)
today = datetime.date.fromisoformat(php("echo current_time('Y-m-d');"))
day = lambda n: (today + datetime.timedelta(days=n)).isoformat()
WS = int(A.post(B + '/workspaces/create', json={'name': 'Todo family', 'color': '#0f766e'}).json()['id'])
A.post(f'{B}/workspaces/{WS}/users', json={'email': 'member@example.test', 'role': 'contributor'})
A.post(f'{B}/workspaces/{WS}/users', json={'email': 'organizer@example.test', 'role': 'user'})
try:
    F = A.post(B + '/notes/create', json={'workspace_id': WS, 'title': 'F', 'parent_id': 0}).json()['id']
    N = A.post(B + '/notes/create', json={'workspace_id': WS, 'title': 'Jobs', 'parent_id': F}).json()['id']
    mid, oid = int(C['member']['id']), int(C['organizer']['id'])
    item = lambda i, text, **k: {'id': i, 'text': text, 'category': '', 'completed': False, **k}
    body = lambda items: {'title': 'Jobs', 'content': {'tabs': [{'id': 't1', 'title': 'P', 'blocks': [{'id': 'b1', 'type': 'checklist', 'items': items}]}]}}
    got = lambda r: r.json()['content']['tabs'][0]['blocks'][0]['items']

    g = got(A.put(f'{B}/notes/{N}', json=body([item(1, 'x', assignee='7abc', due='2026-02-31'), item(2, 'y', assignee=['a'], due='<b>'), item(3, 'z')])))
    check('person and due date are cleaned', isinstance(g[0]['assignee'], int) and g[0]['due'] == '' and isinstance(g[1]['assignee'], int) and g[1]['due'] == '', g)
    check('items without them stay as they were', 'due' not in g[2] and 'assignee' not in g[2], g[2])
    ITEMS = [item(1, 'Clean room', assignee=mid, due=day(1)), item(2, 'Mow lawn', assignee=oid, due=day(1)), item(3, 'Buy milk', due=day(1)),
             item(4, 'Already done', assignee=mid, due=day(1), completed=True), item(5, 'Next week', assignee=mid, due=day(6)), item(6, 'Late', due=day(-3))]
    A.put(f'{B}/notes/{N}', json=body(ITEMS))
    up = lambda sess: sess.get(B + '/upcoming', params={'workspace_id': WS, 'days': 60}).json()
    u = {d['title']: d for d in up(M)}
    check('open to-dos with a due date show in Upcoming; done and past ones do not', set(u) == {'Clean room', 'Mow lawn', 'Buy milk', 'Next week'}, list(u))
    check('each person sees which are for them, and whose the others are', u['Clean room']['mine'] is True and u['Mow lawn']['mine'] is False and u['Mow lawn']['who'] != '' and u['Buy milk']['who'] == '' and 'assignee' not in u['Mow lawn'], u)
    check('due tomorrow counts as soon, next week does not', u['Clean room']['soon'] is True and u['Next week']['soon'] is False)
    r = M.put(f'{B}/notes/{N}', json=body([dict(ITEMS[0], completed=True, due=day(30), assignee=0)] + ITEMS[1:]))
    g = got(r); check('a Contributor ticks their to-do but can\'t change its date or person', g[0]['completed'] is True and g[0]['due'] == day(1) and g[0]['assignee'] == mid, g[0])
    check('a ticked to-do leaves Upcoming', 'Clean room' not in {d['title'] for d in up(M)})
    A.put(f'{B}/notes/{N}', json=body(ITEMS))
    open(LOG, 'w').close(); php(f"famnb_run_daily_emails('{day(0)}');")
    a, b, c = ''.join(to('member')), ''.join(to('organizer')), ''.join(to('admin'))
    check('the reminder the day before goes to the person it is for', 'Clean room' in a and 'Clean room' not in b and 'Clean room' not in c, [m['to'] for m in mails()])
    check('a to-do for nobody in particular reminds everyone', all('Buy milk' in x for x in (a, b, c)), (a[:200], b[:200], c[:200]))
    check('not due yet and done ones are not in the email', 'Next week' not in a and 'Already done' not in a)
    A.delete(f'{B}/workspaces/{WS}/users/{oid}')
    open(LOG, 'w').close(); php(RESET + f"famnb_run_daily_emails('{day(0)}');")
    check('when that person left the workspace, everyone is reminded', 'Mow lawn' in ''.join(to('admin')))
finally:
    php(f"famnb_delete_workspace_everything({WS});" + RESET)
print(f"\n{sum(results)}/{len(results)} passed")
raise SystemExit(0 if all(results) else 1)
