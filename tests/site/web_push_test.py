"""Notifications on devices (Web Push, 1.4.0): off until the site owner turns them on; each
person turns them on per device; only https addresses at known push services are accepted;
every message is encrypted for the device (RFC 8291 aes128gcm) and signed with the site's
VAPID key (RFC 8292); alerts that go out by email also go to the person's devices (not the
weekly summary) and the email still comes; a device the push service says is gone is
forgotten; a person keeps at most 10 devices. The test site's mu-plugin accepts *.push.test
and writes those messages to wp-content/push.log. Run after setup-site.sh."""
import base64, json, os, subprocess, time, requests
from cryptography.hazmat.primitives.asymmetric import ec
from cryptography.hazmat.primitives import hashes, serialization
from cryptography.hazmat.primitives.kdf.hkdf import HKDF
from cryptography.hazmat.primitives.ciphers.aead import AESGCM
from cryptography.hazmat.primitives.asymmetric.utils import encode_dss_signature

SITE = 'http://localhost:8099'
B = SITE + '/wp-json/family-notebook/v1'
ROOT = os.environ.get('SITE_ROOT', '/tmp/famnb-site')
C = json.load(open(os.environ.get('CREDS', ROOT + '/creds.json')))
LOG = ROOT + '/site/wp-content/push.log'
MAIL = ROOT + '/site/wp-content/mail.log'
def s(u):
    r = requests.Session(); r.auth = (u, C[u]['app'].replace(' ', '')); return r
A, M, V = s('admin'), s('member'), s('viewer')
results = []
def check(name, cond, info=''):
    results.append(bool(cond)); print(('PASS' if cond else 'FAIL'), name, '' if cond else str(info)[:500])
def php(code):
    open('/tmp/famnb-push.php', 'w').write("<?php $_SERVER['HTTP_HOST']='localhost:8099'; $_SERVER['REQUEST_URI']='/'; require '%s/site/wp-load.php'; %s" % (ROOT, code))
    return subprocess.run(['php', '/tmp/famnb-push.php'], capture_output=True, text=True).stdout.strip()
b64 = lambda b: base64.urlsafe_b64encode(b).rstrip(b'=').decode()
unb64 = lambda t: base64.urlsafe_b64decode(t + '=' * (-len(t) % 4))

def device():
    key = ec.generate_private_key(ec.SECP256R1())
    pub = key.public_key().public_bytes(serialization.Encoding.X962, serialization.PublicFormat.UncompressedPoint)
    return key, pub, os.urandom(16)
def sub_json(endpoint, pub, auth):
    return {'endpoint': endpoint, 'keys': {'p256dh': b64(pub), 'auth': b64(auth)}, 'label': 'Test'}
def log():
    return [json.loads(l) for l in open(LOG)] if os.path.exists(LOG) else []
def hkdf(salt, ikm, info, n):
    return HKDF(hashes.SHA256(), n, salt, info).derive(ikm)
def decrypt(body, key, pub, auth):
    salt, rs, idlen = body[:16], int.from_bytes(body[16:20], 'big'), body[20]
    as_pub = body[21:21 + idlen]; ct = body[21 + idlen:]
    secret = key.exchange(ec.ECDH(), ec.EllipticCurvePublicKey.from_encoded_point(ec.SECP256R1(), as_pub))
    ikm = hkdf(auth, secret, b'WebPush: info\0' + pub + as_pub, 32)
    cek = hkdf(salt, ikm, b'Content-Encoding: aes128gcm\0', 16)
    nonce = hkdf(salt, ikm, b'Content-Encoding: nonce\0', 12)
    plain = AESGCM(cek).decrypt(nonce, ct, None)
    return rs, plain.rstrip(b'\0')[:-1] if plain.rstrip(b'\0').endswith(b'\x02') else None
def verify_jwt(jwt, k):
    h, c, sig = jwt.split('.')
    raw = unb64(sig); der = encode_dss_signature(int.from_bytes(raw[:32], 'big'), int.from_bytes(raw[32:], 'big'))
    pk = ec.EllipticCurvePublicKey.from_encoded_point(ec.SECP256R1(), unb64(k))
    pk.verify(der, (h + '.' + c).encode(), ec.ECDSA(hashes.SHA256()))
    return json.loads(unb64(h)), json.loads(unb64(c))

php("delete_option('famnb_web_push'); delete_option('famnb_push_vapid'); foreach (get_users() as $u) delete_user_meta($u->ID, 'famnb_push_subs');")
if os.path.exists(LOG): os.remove(LOG)
key, pub, auth = device()
EP = 'https://fcm.push.test/send/member-phone-1'

r = M.get(B + '/me/push').json()
check('off by default: the app is told it is off and gets no key', r.get('enabled') is False and r.get('publicKey') == '', r)
r = M.post(B + '/me/push', json=sub_json(EP, pub, auth))
check('off: a device cannot be added', r.status_code == 403, r.text)
check('signed-out visitors get nothing', requests.get(B + '/me/push').status_code == 401)

php("update_option('famnb_web_push', '1');")
r = M.get(B + '/me/push').json()
K = r.get('publicKey', '')
check('on: the site\'s public key is a P-256 point', r.get('enabled') is True and len(unb64(K)) == 65 and unb64(K)[0] == 4, r)
check('the key stays the same', A.get(B + '/me/push').json().get('publicKey') == K)
check('the private key is not autoloaded', php("global $wpdb; echo $wpdb->get_var(\"SELECT autoload FROM {$wpdb->options} WHERE option_name='famnb_push_vapid'\");") in ('no', 'off'))

bad = {
    'http address': sub_json('http://fcm.push.test/x', pub, auth),
    'unknown host': sub_json('https://evil.example/x', pub, auth),
    'host that only ends like one': sub_json('https://evilpush.test/x', pub, auth),
    'port': sub_json('https://fcm.push.test:8443/x', pub, auth),
    'user in the address': sub_json('https://a@fcm.push.test/x', pub, auth),
    'short key': sub_json(EP, pub[:33], auth),
    'short auth': sub_json(EP, pub, auth[:8]),
}
codes = {k: M.post(B + '/me/push', json=v).status_code for k, v in bad.items()}
check('refuses non-push addresses and bad keys', all(c == 400 for c in codes.values()), codes)
check('real push services are accepted', php("foreach (array('https://fcm.googleapis.com/fcm/send/x','https://web.push.apple.com/Q1','https://updates.push.services.mozilla.com/wpush/v2/x','https://wns2-par02p.notify.windows.com/w/?token=x') as $u) echo famnb_push_endpoint_ok($u) ? 1 : 0; echo famnb_push_endpoint_ok('https://fcm.googleapis.com.evil.example/x') ? 1 : 0;") == '11110')

r = M.post(B + '/me/push', json=sub_json(EP, pub, auth)).json()
check('member turns it on for this device', r.get('thisOne') is True and r.get('devices') == 1, r)
check('GET with the endpoint says this device is on', M.get(B + '/me/push', params={'endpoint': EP}).json().get('thisOne') is True)
check('another person does not see it as theirs', A.get(B + '/me/push', params={'endpoint': EP}).json().get('thisOne') is False)

r = M.post(B + '/me/push/test').json()
entries = log()
check('Send a test reaches the push service', r.get('sent') == 1 and len(entries) == 1 and entries[0]['url'] == EP, (r, entries))
if entries:
    e = entries[0]; hd = e['headers']
    check('headers: aes128gcm, TTL, Urgency', hd.get('Content-Encoding') == 'aes128gcm' and int(hd.get('TTL', 0)) > 0 and hd.get('Urgency') == 'normal', hd)
    body = base64.b64decode(e['body'])
    try:
        rs, plain = decrypt(body, key, pub, auth); msg = json.loads(plain)
    except Exception as ex:
        rs, msg = 0, {'error': repr(ex)}
    check('the device can decrypt it, and it carries title, text, link and icon', rs == 4096 and msg.get('body') and msg.get('url', '').startswith('http') and msg.get('icon') and msg.get('title'), msg)
    check('the push service sees no plain text', b'Notifications' not in body and b'title' not in body)
    auth_h = hd.get('Authorization', '')
    try:
        jwt = auth_h.split('t=')[1].split(',')[0]; k = auth_h.split('k=')[1]
        head, claims = verify_jwt(jwt, k)
        ok = k == K and head.get('alg') == 'ES256' and claims.get('aud') == 'https://fcm.push.test' and time.time() < claims.get('exp', 0) <= time.time() + 86400 and claims.get('sub', '').startswith(('mailto:', 'https://'))
    except Exception as ex:
        ok, claims = False, repr(ex)
    check('VAPID token is signed with the site key, for this push service, and expires within a day', ok, (auth_h[:80], claims))
check('a second test within 30 seconds waits', M.post(B + '/me/push/test').status_code == 429)

# A comment alert: the email still goes, and the member's device gets it too.
WS = int(A.post(B + '/workspaces/create', json={'name': 'Push family', 'color': '#0f766e'}).json()['id'])
try:
    A.post(f'{B}/workspaces/{WS}/users', json={'email': 'member@example.test', 'role': 'user'})
    F = A.post(B + '/notes/create', json={'workspace_id': WS, 'title': 'Home', 'parent_id': 0}).json()['id']
    N = M.post(B + '/notes/create', json={'workspace_id': WS, 'title': 'Camping', 'parent_id': F}).json()['id']
    mail0 = sum(1 for _ in open(MAIL)) if os.path.exists(MAIL) else 0
    n0 = len(log())
    cid = A.post(f'{B}/notes/{N}/comments', json={'content': 'Tent is in the garage', 'page_id': ''}).json()['id']
    php("do_action('famnb_send_comment_alerts', %d, array(), true);" % int(cid))
    new = log()[n0:]
    mails = [json.loads(l) for l in open(MAIL)][mail0:]
    msg = json.loads(decrypt(base64.b64decode(new[0]['body']), key, pub, auth)[1]) if new else {}
    check('a comment on their note pops up on the member\'s device', len(new) == 1 and 'Camping' in msg.get('title', '') and msg.get('body') == 'Tent is in the garage' and f'/n/{N}' in msg.get('url', ''), msg)
    check('and the email still comes', any('member@example.test' in str(m['to']) and 'Camping' in m['subject'] for m in mails), mails)
    check('the commenter gets no notification', all(x['url'] == EP for x in new))
    n0 = len(log())
    php("famnb_send_alert_email(get_user_by('login','member'), 'Your week', '<p>x</p>', '', famnb_app_url(), 'digest');")
    check('the weekly summary does not pop up', len(log()) == n0)
    php("famnb_send_alert_email(get_user_by('login','member'), '2 dates coming up', '<ul><li>Rent</li></ul>', '', famnb_app_url(), 'reminders', 'Rent · Dentist');")
    new = log()[n0:]
    msg = json.loads(decrypt(base64.b64decode(new[0]['body']), key, pub, auth)[1]) if new else {}
    check('date reminders pop up', msg.get('title') == '2 dates coming up' and msg.get('body') == 'Rent · Dentist', msg)

    # A device that is gone is forgotten; others stay.
    k2, p2, a2 = device()
    M.post(B + '/me/push', json=sub_json('https://fcm.push.test/send/gone-tablet', p2, a2))
    check('two devices', M.get(B + '/me/push').json().get('devices') == 2)
    out = php("echo famnb_push_to_user(get_user_by('login','member')->ID, 'Hi', 'There', famnb_app_url());")
    check('a device the push service says is gone is forgotten', out == '1' and M.get(B + '/me/push').json().get('devices') == 1, out)

    # Site switch off: nothing goes out.
    php("update_option('famnb_web_push', '0');")
    n0 = len(log())
    php("famnb_send_alert_email(get_user_by('login','member'), 'Hello', '<p>x</p>', '', famnb_app_url(), 'comment', 'x');")
    check('site switch off: no notifications, and the app hears it is off', len(log()) == n0 and M.get(B + '/me/push').json().get('enabled') is False)
    php("update_option('famnb_web_push', '1');")

    # Removing.
    r = M.post(B + '/me/push/remove', json={'endpoint': EP}).json()
    check('turning it off on the device removes it', r.get('thisOne') is False and r.get('devices') == 0, r)
    check('with no devices, nothing is kept', php("echo json_encode(get_user_meta(get_user_by('login','member')->ID, 'famnb_push_subs', true));") == '""')

    # At most 10 devices; the oldest goes.
    for i in range(12):
        _, pi, ai = device()
        V.post(B + '/me/push', json=sub_json(f'https://web.push.test/d{i}', pi, ai))
    eps = json.loads(php("echo json_encode(array_column(array_values(famnb_push_subs(get_user_by('login','viewer')->ID)), 'endpoint'));"))
    check('a person keeps the 10 newest devices', len(eps) == 10 and eps[0].endswith('/d2') and eps[-1].endswith('/d11'), eps)
finally:
    A.delete(f'{B}/workspaces/{WS}')
    php("delete_option('famnb_web_push'); foreach (get_users() as $u) delete_user_meta($u->ID, 'famnb_push_subs');")

print(f'{sum(results)}/{len(results)} passed')
raise SystemExit(0 if all(results) else 1)
