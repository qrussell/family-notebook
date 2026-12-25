"""Duplicate a workspace (1.3.2, from Professional Notebook): owners and organizers copy folders,
notes, templates, photos and files, the card and the colour into a new workspace they own; Start
fresh unticks and clears due dates; people are copied only when asked; links between notes and
meal plan recipes point at the copies; comments, the trash and the starter kit are not copied.
Run after setup-site.sh; removes what it makes."""
import json, os, subprocess, requests

ROOT = os.environ.get('SITE_ROOT', '/tmp/famnb-site')
U = 'http://localhost:8099'
B = U + '/wp-json/family-notebook/v1'
C = json.load(open(os.environ.get('CREDS', ROOT + '/creds.json')))
results = []
def check(name, cond, info=''):
    results.append(bool(cond)); print(('PASS' if cond else 'FAIL'), name, '' if cond else str(info)[:400])
def php(code):
    path = '/tmp/famnb-copy-test.php'
    open(path, 'w').write("<?php $_SERVER['HTTP_HOST']='localhost:8099'; $_SERVER['REQUEST_URI']='/'; require '%s/site/wp-load.php'; %s" % (ROOT, code))
    return subprocess.run(['php', path], capture_output=True, text=True).stdout.strip()
def api(u):
    s = requests.Session(); s.auth = (u, C[u]['app'].replace(' ', '')); return s
ORG, MEM, VIEW = (int(C[u]['id']) for u in ('organizer', 'member', 'viewer'))

S = json.loads(php(r"""
global $wpdb;
$wpdb->insert( $wpdb->prefix . 'famnb_workspaces', array( 'workspace_name' => 'Copy source', 'theme_color' => '#7c3aed', 'join_code' => famnb_generate_join_code(), 'created_by' => %(org)d ) );
$ws = (int) $wpdb->insert_id;
foreach ( array( %(org)d => 'owner', %(mem)d => 'user', %(view)d => 'viewer' ) as $u => $r ) {
	$wpdb->insert( $wpdb->prefix . 'famnb_workspace_members', array( 'workspace_id' => $ws, 'user_id' => $u, 'app_role' => $r ) );
}
$mk = function ( $title, $parent, $content, $status = 'publish' ) use ( $ws ) {
	$id = wp_insert_post( array( 'post_type' => 'famnb_note_page', 'post_status' => $status, 'post_title' => $title, 'post_parent' => $parent, 'post_content' => famnb_encode_note_content( $content ), 'post_author' => %(org)d ) );
	update_post_meta( $id, '_famnb_workspace_id', $ws );
	return $id;
};
$folder = $mk( 'Trips', 0, array() );
$recipe = $mk( 'Pancakes', $folder, array( array( 'id' => 'r1', 'type' => 'recipe-prep', 'ingredients' => array( array( 'id' => 'i1', 'text' => 'Flour', 'completed' => true ) ), 'instructions' => '<p>Mix</p>' ) ) );
$up = wp_upload_dir( null, false );
$rel = FAMNB_MEDIA_DIR . '/' . $ws . '/src-photo.jpg';
wp_mkdir_p( dirname( trailingslashit( $up['basedir'] ) . $rel ) );
file_put_contents( trailingslashit( $up['basedir'] ) . $rel, 'JPEGBYTES' );
$m = wp_insert_post( array( 'post_type' => 'famnb_media', 'post_status' => 'publish', 'post_title' => 'beach.jpg', 'post_author' => %(org)d ) );
foreach ( array( '_famnb_workspace_id' => $ws, '_famnb_file' => $rel, '_famnb_mime' => 'image/jpeg', '_famnb_size' => 9, '_famnb_width' => 10, '_famnb_height' => 10 ) as $k => $v ) update_post_meta( $m, $k, $v );
$link = '<p>See <a class="fn-note-link" data-note="' . $recipe . '" data-folder="' . $folder . '" data-ws="' . $ws . '" href="#/w/' . $ws . '/f/' . $folder . '/n/' . $recipe . '">Pancakes</a></p>';
$pack = $mk( 'Packing', $folder, array( 'tabs' => array( array( 'id' => 't1', 'title' => 'Main', 'blocks' => array(
	array( 'id' => 'b1', 'type' => 'checklist', 'items' => array( array( 'id' => 'c1', 'text' => 'Tent', 'completed' => true, 'assignee' => %(mem)d, 'due' => '2027-01-05' ) ) ),
	array( 'id' => 'b2', 'type' => 'rich-text', 'content' => $link ),
	array( 'id' => 'b3', 'type' => 'chore-chart', 'rows' => array( array( 'id' => 'h1', 'text' => 'Dishes', 'days' => array( true, false, true, false, false, false, false ) ) ) ),
	array( 'id' => 'b4', 'type' => 'meal-plan', 'meals' => array( 'dinner' ), 'items' => array( array( 'id' => 'm1', 'day' => 0, 'meal' => 'dinner', 'text' => 'Pancakes', 'noteId' => $recipe ) ) ),
	array( 'id' => 'b5', 'type' => 'photos', 'items' => array( array( 'id' => 'p1', 'mediaId' => $m ) ) ),
) ) ) ) );
$trash = $mk( 'Old note', $folder, array(), 'trash' );
$tpl = wp_insert_post( array( 'post_type' => 'famnb_template', 'post_status' => 'publish', 'post_title' => 'Trip template', 'post_content' => famnb_encode_note_content( array( array( 'id' => 'x', 'type' => 'checklist', 'items' => array( array( 'id' => 'y', 'text' => 'Passport', 'completed' => true ) ) ) ) ) ) );
update_post_meta( $tpl, '_famnb_workspace_id', $ws );
famnb_save_workspace_card( $ws, array( 'logo' => '🏕️', 'about' => 'Our trips', 'pinned' => array( $pack ) ) );
$c = wp_insert_comment( array( 'comment_post_ID' => $pack, 'comment_content' => 'Nice', 'comment_type' => FAMNB_COMMENT_TYPE, 'user_id' => %(org)d, 'comment_approved' => 1 ) );
echo wp_json_encode( compact( 'ws', 'folder', 'recipe', 'pack', 'trash', 'm', 'tpl', 'c' ) + array( 'path' => trailingslashit( $up['basedir'] ) . $rel ) );
""" % {'org': ORG, 'mem': MEM, 'view': VIEW}))
WS = S['ws']
made = []

def snapshot(ws):
    return json.loads(php(r"""
global $wpdb; $ws = %d;
$notes = get_posts( array( 'post_type' => 'famnb_note_page', 'post_status' => 'any', 'posts_per_page' => -1, 'meta_key' => '_famnb_workspace_id', 'meta_value' => $ws ) );
$out = array( 'notes' => array(), 'members' => array(), 'media' => array(), 'templates' => array() );
foreach ( $notes as $p ) { $out['notes'][ $p->post_title ] = array( 'id' => $p->ID, 'parent' => $p->post_parent, 'status' => $p->post_status, 'content' => json_decode( $p->post_content, true ), 'comments' => (int) get_comments( array( 'post_id' => $p->ID, 'type' => FAMNB_COMMENT_TYPE, 'famnb_comments' => true, 'count' => true ) ) ); }
foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT user_id, app_role FROM {$wpdb->prefix}famnb_workspace_members WHERE workspace_id = %%d", $ws ) ) as $r ) $out['members'][ $r->user_id ] = $r->app_role;
$up = wp_upload_dir( null, false );
foreach ( get_posts( array( 'post_type' => 'famnb_media', 'post_status' => 'any', 'posts_per_page' => -1, 'meta_key' => '_famnb_workspace_id', 'meta_value' => $ws ) ) as $p ) { $f = get_post_meta( $p->ID, '_famnb_file', true ); $out['media'][] = array( 'id' => $p->ID, 'title' => $p->post_title, 'file' => $f, 'exists' => is_file( trailingslashit( $up['basedir'] ) . $f ), 'size' => (int) get_post_meta( $p->ID, '_famnb_size', true ) ); }
foreach ( get_posts( array( 'post_type' => 'famnb_template', 'posts_per_page' => -1, 'meta_key' => '_famnb_workspace_id', 'meta_value' => $ws ) ) as $p ) $out['templates'][ $p->post_title ] = json_decode( $p->post_content, true );
$out['card'] = famnb_workspace_card( $ws );
$out['row'] = $wpdb->get_row( $wpdb->prepare( "SELECT workspace_name, theme_color FROM {$wpdb->prefix}famnb_workspaces WHERE id = %%d", $ws ), ARRAY_A );
echo wp_json_encode( $out );
""" % ws))
def blocks(note):
    return {b['type']: b for b in note['content']['tabs'][0]['blocks']}

try:
    check('a user of the workspace can\'t duplicate it', api('member').post(f'{B}/workspaces/{WS}/duplicate', json={'name': 'X'}).status_code == 403)
    check('someone outside can\'t duplicate it', api('outsider').post(f'{B}/workspaces/{WS}/duplicate', json={'name': 'X'}).status_code == 403)
    check('a name is needed', api('organizer').post(f'{B}/workspaces/{WS}/duplicate', json={'name': '  '}).status_code == 400)

    r = api('organizer').post(f'{B}/workspaces/{WS}/duplicate', json={'name': 'Copy fresh'})
    d = r.json() if r.ok else {}
    if d.get('id'): made.append(d['id'])
    check('the owner duplicates it: a new workspace they own', r.ok and d.get('role') == 'owner' and d.get('name') == 'Copy fresh' and d.get('color') == '#7c3aed' and d.get('notes') == 3, (r.status_code, r.text[:300]))
    A = snapshot(d.get('id', 0)); src = snapshot(WS)
    check('folders and notes are copied, not the trash or a starter kit', sorted(A['notes']) == ['Packing', 'Pancakes', 'Trips'] and A['notes']['Packing']['parent'] == A['notes']['Trips']['id'], sorted(A['notes']))
    check('only the person copying is in it by default', A['members'] == {str(ORG): 'owner'}, A['members'])
    bl = blocks(A['notes']['Packing'])
    item = bl['checklist']['items'][0]
    check('Start fresh unticks, clears the due date and the person not in the copy', item['completed'] is False and not item.get('due') and not item.get('assignee'), item)
    check('Start fresh clears the chore chart and the ingredients', bl['chore-chart']['rows'][0]['days'] == [False] * 7 and blocks({'content': {'tabs': [{'blocks': A['notes']['Pancakes']['content']}]}})['recipe-prep']['ingredients'][0]['completed'] is False, bl['chore-chart'])
    new_recipe, new_folder = A['notes']['Pancakes']['id'], A['notes']['Trips']['id']
    html = bl['rich-text']['content']
    check('a link to another note points at its copy', f'data-note="{new_recipe}"' in html and f'data-ws="{d.get("id")}"' in html and f'#/w/{d.get("id")}/f/{new_folder}/n/{new_recipe}' in html, html)
    check('a meal plan recipe points at its copy', bl['meal-plan']['items'][0]['noteId'] == new_recipe, bl['meal-plan'])
    pid = bl['photos']['items'][0].get('mediaId')
    check('photos are copied as new private files in the copy', len(A['media']) == 1 and A['media'][0]['id'] == pid and pid != S['m'] and A['media'][0]['exists'] and A['media'][0]['file'] != src['media'][0]['file'] and f'/{d.get("id")}/' in A['media'][0]['file'], (A['media'], pid))
    check('the original photo is untouched', src['media'][0]['exists'] and src['media'][0]['id'] == S['m'])
    check('templates are copied (and start fresh)', list(A['templates']) == ['Trip template'] and A['templates']['Trip template'][0]['items'][0]['completed'] is False, A['templates'])
    check('the card is copied with its pin pointing at the copy', A['card']['logo'] == '🏕️' and A['card']['about'] == 'Our trips' and A['card']['pinned'] == [A['notes']['Packing']['id']], A['card'])
    check('comments are not copied', A['notes']['Packing']['comments'] == 0 and src['notes']['Packing']['comments'] == 1)
    check('the original is unchanged', blocks(src['notes']['Packing'])['checklist']['items'][0]['completed'] is True and src['row']['workspace_name'] == 'Copy source')
    lst = api('organizer').get(f'{B}/workspaces').json()
    check('the copy is in the owner\'s workspace list', any(str(w['id']) == str(d.get('id')) for w in lst))

    r = api('organizer').post(f'{B}/workspaces/{WS}/duplicate', json={'name': 'Copy all', 'fresh': False, 'members': True})
    e = r.json() if r.ok else {}
    if e.get('id'): made.append(e['id'])
    Bs = snapshot(e.get('id', 0))
    check('copying the people keeps their roles', Bs['members'] == {str(ORG): 'owner', str(MEM): 'user', str(VIEW): 'viewer'}, Bs['members'])
    item = blocks(Bs['notes']['Packing'])['checklist']['items'][0]
    check('without Start fresh, ticks, dates and the person stay', item['completed'] is True and item.get('due') == '2027-01-05' and item.get('assignee') == MEM, item)
    check('the member sees the copy', any(str(w['id']) == str(e.get('id')) for w in api('member').get(f'{B}/workspaces').json()))

    php(f"global $wpdb; $wpdb->update( $wpdb->prefix . 'famnb_workspace_members', array( 'app_role' => 'organizer' ), array( 'workspace_id' => {WS}, 'user_id' => {MEM} ) );")
    r = api('member').post(f'{B}/workspaces/{WS}/duplicate', json={'name': 'Organizer copy'})
    if r.ok: made.append(r.json()['id'])
    check('an organizer can duplicate it, and owns the copy', r.ok and snapshot(r.json()['id'])['members'] == {str(MEM): 'owner'} if r.ok else False, r.text[:200])
finally:
    php(f"foreach ( {json.dumps(made + [WS])} as $w ) {{ famnb_delete_workspace_everything( $w ); }} foreach ( get_posts( array( 'post_type' => 'famnb_media', 'post_status' => 'any', 'posts_per_page' => -1, 'meta_key' => '_famnb_workspace_id', 'meta_value' => {json.dumps(made + [WS])}, 'meta_compare' => 'IN' ) ) as $p ) {{ famnb_media_unlink( get_post_meta( $p->ID, '_famnb_file', true ) ); wp_delete_post( $p->ID, true ); }}")

print('%d/%d passed' % (sum(results), len(results)))
raise SystemExit(0 if all(results) else 1)
