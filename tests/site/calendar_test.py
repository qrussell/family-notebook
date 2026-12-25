"""Calendar subscription (1.4.0): a private .ics address per person with their Upcoming dates from
every workspace they belong to; a new address stops the old one; turning it off or leaving a
workspace takes the dates away; repeating dates carry a repeat rule; the site switch turns it off.
Run after setup-site.sh."""
import json, os, re, subprocess, datetime, requests
SITE = 'http://localhost:8099'
B = SITE + '/wp-json/family-notebook/v1'
ROOT = os.environ.get('SITE_ROOT', '/tmp/famnb-site')
C = json.load(open(os.environ.get('CREDS', ROOT + '/creds.json')))
def s(u):
    r = requests.Session(); r.auth = (u, C[u]['app'].replace(' ', '')); return r
A, M, V, O = [s(u) for u in ['admin', 'member', 'viewer', 'outsider']]
results = []
def check(name, cond, info=''):
    results.append(bool(cond)); print(('PASS' if cond else 'FAIL'), name, '' if cond else str(info)[:500])
def php(code):
    open('/tmp/famnb-cal.php', 'w').write("<?php $_SERVER['HTTP_HOST']='localhost:8099'; $_SERVER['REQUEST_URI']='/'; require '%s/site/wp-load.php'; global $wpdb; %s" % (ROOT, code))
    return subprocess.run(['php', '/tmp/famnb-cal.php'], capture_output=True, text=True).stdout.strip()
def unfold(text):
    return text.replace('\r\n ', '')
def events(text):
    return [dict(re.findall(r'^([A-Z-]+)(?:;[^:\r\n]*)?:([^\r\n]*)', e, re.M)) | {'_raw': e} for e in re.findall(r'BEGIN:VEVENT\r\n(.*?)END:VEVENT', unfold(text), re.S)]

today = datetime.date.fromisoformat(php("echo current_time('Y-m-d');"))
day = lambda n: (today + datetime.timedelta(days=n)).isoformat()
WS = int(A.post(B + '/workspaces/create', json={'name': 'Calendar family', 'color': '#0f766e'}).json()['id'])
A.post(f'{B}/workspaces/{WS}/users', json={'email': 'member@example.test', 'role': 'user'})
A.post(f'{B}/workspaces/{WS}/users', json={'email': 'viewer@example.test', 'role': 'viewer'})
try:
    F = A.post(B + '/notes/create', json={'workspace_id': WS, 'title': 'Family', 'parent_id': 0}).json()['id']
    N = A.post(B + '/notes/create', json={'workspace_id': WS, 'title': 'Birthdays', 'parent_id': F}).json()['id']
    mid = int(C['member']['id'])
    blocks = [
        {'id': 'd1', 'type': 'dates', 'items': [
            {'id': 1, 'title': 'Grandma, birthday', 'date': '1950-' + day(10)[5:], 'repeat': 'yearly'},
            {'id': 2, 'title': 'Dentist; bring card', 'date': day(3), 'time': '14:30', 'repeat': 'none'},
            {'id': 3, 'title': 'Rent', 'date': '2026-01-31', 'repeat': 'monthly'},
            {'id': 4, 'title': 'Long ago', 'date': '2001-01-01', 'repeat': 'none'},
        ]},
        {'id': 'c1', 'type': 'checklist', 'items': [
            {'id': 1, 'text': 'Book flights', 'category': '', 'completed': False, 'assignee': mid, 'due': day(5)},
            {'id': 2, 'text': 'Done already', 'category': '', 'completed': True, 'due': day(5)},
        ]},
        {'id': 'r1', 'type': 'rich-text', 'content': '<p>School play <time class="fn-date" datetime="%s">soon</time></p>' % day(20)},
    ]
    A.put(f'{B}/notes/{N}', json={'title': 'Birthdays', 'content': {'tabs': [{'id': 't1', 'title': 'Main', 'blocks': blocks}]}})

    r = M.get(B + '/me/calendar').json()
    check('no address until the person asks for one', r.get('url') == '' and r.get('enabled') is True, r)
    r = M.get(B + '/me/calendar', params={'create': 1}).json()
    url = r.get('url', '')
    check('asking makes a private address with webcal and Google links', re.search(r'[?&]famnb_calendar=[A-Za-z0-9]{32}$', url) and r['webcal'].startswith('webcal://') and r['google'].startswith('https://calendar.google.com/'), r)
    check('asking again gives the same address', M.get(B + '/me/calendar', params={'create': 1}).json()['url'] == url)
    feed = requests.get(url)
    check('the feed is an iCalendar file', feed.status_code == 200 and feed.headers['Content-Type'].startswith('text/calendar') and feed.text.startswith('BEGIN:VCALENDAR\r\n') and feed.text.endswith('END:VCALENDAR\r\n'), feed.text[:200])
    check('no line is longer than 75 octets', all(len(l.encode()) <= 75 for l in feed.text.split('\r\n')))
    check('the feed is not cached', 'no-cache' in feed.headers.get('Cache-Control', '') or 'no-store' in feed.headers.get('Cache-Control', ''), feed.headers)
    try:
        import icalendar  # optional: a strict parser, when installed
        cal = icalendar.Calendar.from_ical(feed.content)
        check('a strict iCalendar parser reads it (events, time zone)', len([e for e in cal.walk('VEVENT') if f'/w/{WS}/' in str(e.get('URL', ''))]) == 5 and all(e['DTSTART'].dt for e in cal.walk('VEVENT')), feed.text[:300])
    except ImportError:
        pass
    # Only this test's workspace: the CI site keeps workspaces from earlier tests that the member is also in.
    ev = {e['SUMMARY']: e for e in events(feed.text) if f'/w/{WS}/' in e.get('URL', '')}
    check('Dates, to-dos and date chips are in it; done and long-past ones are not', set(ev) == {'Grandma\\, birthday', 'Dentist\\; bring card', 'Rent', 'Book flights (for %s)' % php(f'echo get_userdata({mid})->display_name;'), 'School play soon'}, list(ev))
    g = ev.get('Grandma\\, birthday', {})
    check('a yearly date is sent once, with a repeat rule from its first date', g.get('RRULE') == 'FREQ=YEARLY' and g.get('DTSTART') == '1950' + day(10)[5:].replace('-', '') and 'VALUE=DATE' in g['_raw'], g)
    check('the 31st of every month falls on the last day of shorter months', ev.get('Rent', {}).get('RRULE') == 'FREQ=MONTHLY;BYMONTHDAY=28,29,30,31;BYSETPOS=-1', ev.get('Rent'))
    d = ev.get('Dentist\\; bring card', {})
    check('a date with a time lasts an hour in the site time zone', d.get('DTSTART', '').endswith(day(3).replace('-', '') + 'T143000') and d.get('DTEND', '').endswith('T153000') and 'RRULE' not in d, d.get('_raw'))
    check('each event links to its note in the app', f'#/w/{WS}/f/{F}/n/{N}' in d.get('URL', '') and 'Calendar family' in d.get('DESCRIPTION', ''), d)
    check('UIDs are stable between refreshes', sorted(e['UID'] for e in events(requests.get(url).text)) == sorted(e['UID'] for e in events(feed.text)))

    vurl = V.get(B + '/me/calendar', params={'create': 1}).json()['url']
    check('each person has their own address', vurl != url)
    check('Viewers get the dates too', 'Rent' in requests.get(vurl).text)
    ourl = O.get(B + '/me/calendar', params={'create': 1}).json()['url']
    check('someone outside the workspace gets none of its dates', 'Rent' not in requests.get(ourl).text and requests.get(ourl).status_code == 200)

    A.delete(f'{B}/workspaces/{WS}/users/{C["viewer"]["id"]}')
    check('removed from the workspace: its dates leave that person\'s calendar', 'Rent' not in requests.get(vurl).text)

    new = M.post(B + '/me/calendar/reset').json()['url']
    check('a new address works and the old one stops', new != url and requests.get(url).status_code == 404 and 'Rent' in requests.get(new).text)
    check('wrong or malformed tokens get 404', requests.get(SITE + '/?famnb_calendar=' + 'a' * 32).status_code == 404 and requests.get(SITE + '/?famnb_calendar=<x>').status_code == 404)
    M.delete(B + '/me/calendar')
    check('turned off: the address stops working', requests.get(new).status_code == 404 and M.get(B + '/me/calendar').json()['url'] == '')

    url = M.get(B + '/me/calendar', params={'create': 1}).json()['url']
    php("update_option('famnb_calendar_feed', '0');")
    check('the site switch turns every address off', requests.get(url).status_code == 404 and M.get(B + '/me/calendar', params={'create': 1}).json() == {'enabled': False, 'url': ''})
    php("delete_option('famnb_calendar_feed');")
    check('and back on, the same address works again', 'Rent' in requests.get(url).text)
    check('signed-out REST calls are refused', requests.get(B + '/me/calendar').status_code in (401, 403))
finally:
    A.delete(f'{B}/workspaces/{WS}')
    php("delete_option('famnb_calendar_feed'); delete_metadata('user', 0, 'famnb_calendar_token', '', true);")
print(f'{sum(results)}/{len(results)} passed')
raise SystemExit(0 if all(results) else 1)
