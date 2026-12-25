"""Translations and Multisite (1.3.2, from Professional Notebook): the .pot is shipped and up to
date, a translation in the plugin's languages folder is used by PHP, by the main app file and by
the on-demand files (see i18n_ui.js), network activation is refused and uninstall runs per site.
Run after setup-site.sh; removes its test translations."""
import json, os, re, subprocess

ROOT = os.environ.get('SITE_ROOT', '/tmp/famnb-site')
HERE = os.path.dirname(os.path.abspath(__file__))
REPO = os.path.dirname(os.path.dirname(HERE))
PLUGIN = ROOT + '/site/wp-content/plugins/family-notebook'
U = 'http://localhost:8099'
B = U + '/wp-json/family-notebook/v1'
C = json.load(open(os.environ.get('CREDS', ROOT + '/creds.json')))
results = []
def check(name, cond, info=''):
    results.append(bool(cond)); print(('PASS' if cond else 'FAIL'), name, '' if cond else str(info)[:300])
def php(code):
    path = '/tmp/famnb-i18n.php'
    open(path, 'w').write("<?php $_SERVER['HTTP_HOST']='localhost:8099'; $_SERVER['REQUEST_URI']='/'; require '%s/site/wp-load.php'; %s" % (ROOT, code))
    return subprocess.run(['php', path], capture_output=True, text=True).stdout.strip()

pot = open(REPO + '/languages/family-notebook.pot').read()
check('the .pot is in the repo', 'msgid "Family Notebook"' in pot)
check('it has the PHP texts', '#: includes/trash.php' in pot and 'msgid "Activate per site"' in pot)
check('and the app\'s texts from the built files, chunks included', re.search(r'#: build/index\.js', pot) and re.search(r'#: build/note-editor\.[0-9a-f]{8}\.js', pot) and 'msgid "Add a block above %s"' in pot)
r = subprocess.run([REPO + '/bin/make-pot.sh', '--check'], capture_output=True, text=True)
check('the .pot matches the code (bin/make-pot.sh --check)', r.returncode == 0, r.stdout + r.stderr)
check('Domain Path header', php("require_once ABSPATH.'wp-admin/includes/plugin.php'; echo get_plugin_data(WP_PLUGIN_DIR.'/family-notebook/family-notebook.php', false, false)['DomainPath'];") == '/languages')

def write_mo(path, pairs):
    import struct
    keys = sorted(pairs)
    ids = b''.join(k.encode() + b'\0' for k in keys)
    strs = b''.join(pairs[k].encode() + b'\0' for k in keys)
    n = len(keys); ko = 28; vo = ko + n * 8; data = vo + n * 8
    kt, vt, off = [], [], 0
    for k in keys:
        kt.append((len(k.encode()), data + off)); off += len(k.encode()) + 1
    for k in keys:
        vt.append((len(pairs[k].encode()), data + off)); off += len(pairs[k].encode()) + 1
    out = struct.pack('<7I', 0x950412de, 0, n, ko, vo, 0, data)
    out += b''.join(struct.pack('<2I', *t) for t in kt) + b''.join(struct.pack('<2I', *t) for t in vt) + ids + strs
    open(path, 'wb').write(out)

os.makedirs(PLUGIN + '/languages', exist_ok=True)
made = []
try:
    mo = PLUGIN + '/languages/family-notebook-fr_FR.mo'; write_mo(mo, {'Trash': 'Corbeille'}); made.append(mo)
    l10n = PLUGIN + '/languages/family-notebook-fr_FR.l10n.php'; open(l10n, 'w').write("<?php return ['messages' => ['Trash' => 'Corbeille'], 'domain' => 'family-notebook', 'language' => 'fr_FR'];"); made.append(l10n)
    out = php("unload_textdomain('family-notebook'); add_filter('locale', function(){ return 'fr_FR'; }); famnb_load_textdomain(); echo __('Trash', 'family-notebook');")
    check('PHP uses a translation in the plugin\'s languages folder', out == 'Corbeille', out)

finally:
    for m in made:
        if os.path.exists(m): os.remove(m)

src = open(REPO + '/family-notebook.php').read()
act = src[src.index('function famnb_plugin_activation'):src.index('function famnb_plugin_activation') + 900]
check('network activation is refused on Multisite', 'is_multisite() && $network_wide' in act and 'wp_die' in act)
un = open(REPO + '/uninstall.php').read()
check('uninstall runs for every site of a network', 'switch_to_blog' in un and 'restore_current_blog' in un and 'get_sites' in un)

print(f"\n{sum(results)}/{len(results)} passed")
raise SystemExit(0 if all(results) else 1)
