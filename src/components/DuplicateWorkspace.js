/**
 * Duplicate Workspace (owners and organizers): a new workspace with the same folders, notes,
 * templates, photos, files, card and colour (includes/workspace-copy.php). "Start fresh" unticks
 * boxes and clears due dates; copying the people is a choice. From Professional Notebook.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { Sheet } from './ui';

const DuplicateWorkspace = ({ workspace, onClose, onDone }) => {
    /* translators: %s: workspace name */
    const [name, setName] = useState(sprintf(__('%s (copy)', 'family-notebook'), workspace.name));
    const [fresh, setFresh] = useState(true);
    const [members, setMembers] = useState(false);
    const [busy, setBusy] = useState(false);
    const [note, setNote] = useState('');

    const submit = (e) => {
        e.preventDefault();
        if (!name.trim()) return;
        setBusy(true); setNote('');
        apiFetch({ path: `/family-notebook/v1/workspaces/${workspace.id}/duplicate`, method: 'POST', data: { name: name.trim(), fresh, members } })
            .then(onDone)
            .catch(err => { setNote((err && err.message) || __('Could not make the copy. Please try again.', 'family-notebook')); setBusy(false); });
    };

    const box = { display: 'flex', gap: '10px', alignItems: 'flex-start', margin: '0 0 12px', cursor: 'pointer' };
    return (
        <Sheet title={__('Duplicate Workspace', 'family-notebook')} onClose={onClose}>
            <form onSubmit={submit} className="fn-form fn-duplicate-ws">
                <div className="fn-field">
                    <label className="fn-label" htmlFor="fn-dup-name">{__('Name of the copy', 'family-notebook')}</label>
                    <input id="fn-dup-name" className="fn-input" type="text" value={name} maxLength={120} onChange={(e) => setName(e.target.value)} required />
                </div>
                <p className="fn-search-note">{__('Copies the folders, notes, templates, photos, files and the workspace card. Comments, note history and the trash stay with this workspace.', 'family-notebook')}</p>
                <label style={box}>
                    <input type="checkbox" checked={fresh} onChange={(e) => setFresh(e.target.checked)} style={{ marginTop: '4px' }} />
                    <span><strong>{__('Start fresh', 'family-notebook')}</strong><br /><span className="fn-search-note">{__('Untick checklists, chores and ingredients, and clear due dates.', 'family-notebook')}</span></span>
                </label>
                <label style={box}>
                    <input type="checkbox" checked={members} onChange={(e) => setMembers(e.target.checked)} style={{ marginTop: '4px' }} />
                    <span><strong>{__('Copy the people too', 'family-notebook')}</strong><br /><span className="fn-search-note">{__('Everyone in this workspace gets the same role in the copy. Otherwise only you are in it.', 'family-notebook')}</span></span>
                </label>
                {note && <p role="alert" className="fn-search-note">{note}</p>}
                <div className="fn-form-actions">
                    <button type="button" className="fn-btn" onClick={onClose}>{__('Cancel', 'family-notebook')}</button>
                    <button type="submit" className="fn-btn fn-btn-primary" disabled={busy}>{busy ? __('Copying...', 'family-notebook') : __('Duplicate', 'family-notebook')}</button>
                </div>
            </form>
        </Sheet>
    );
};

export default DuplicateWorkspace;
