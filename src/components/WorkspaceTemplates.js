/**
 * Workspace templates (includes/workspace-templates.php): "Save as Template" in the workspace
 * menu (owners and organizers), and "Start from" when creating a workspace.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { useState, useEffect } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { Sheet } from './ui';

const box = { display: 'flex', gap: '10px', alignItems: 'flex-start', margin: '0 0 12px', cursor: 'pointer' };

export const SaveWorkspaceTemplate = ({ workspace, onClose }) => {
    const [name, setName] = useState(workspace.name);
    const [description, setDescription] = useState('');
    const [shared, setShared] = useState(false);
    const [busy, setBusy] = useState(false);
    const [note, setNote] = useState('');
    const [saved, setSaved] = useState(null);

    const submit = (e) => {
        e.preventDefault();
        if (!name.trim()) return;
        setBusy(true); setNote('');
        apiFetch({ path: `/family-notebook/v1/workspaces/${workspace.id}/save-template`, method: 'POST', data: { name: name.trim(), description, shared } })
            .then((t) => { setSaved(t); setBusy(false); })
            .catch(err => { setNote((err && err.message) || __('Could not save the template. Please try again.', 'family-notebook')); setBusy(false); });
    };

    if (saved) {
        return (
            <Sheet title={__('Save as Template', 'family-notebook')} onClose={onClose}>
                <p role="status">{sprintf(__('Saved "%s".', 'family-notebook'), saved.name)} {saved.shared ? __('Everyone on this site can start a workspace from it.', 'family-notebook') : __('You can start a new workspace from it.', 'family-notebook')}</p>
                <p className="fn-search-note">{__('Choose it under Start from when you create a workspace.', 'family-notebook')}</p>
                <div className="fn-form-actions"><button type="button" className="fn-btn fn-btn-primary" onClick={onClose}>{__('Done', 'family-notebook')}</button></div>
            </Sheet>
        );
    }
    return (
        <Sheet title={__('Save as Template', 'family-notebook')} onClose={onClose}>
            <form onSubmit={submit} className="fn-form fn-save-ws-template">
                <div className="fn-field">
                    <label className="fn-label" htmlFor="fn-wst-name">{__('Template name', 'family-notebook')}</label>
                    <input id="fn-wst-name" className="fn-input" type="text" value={name} maxLength={120} onChange={(e) => setName(e.target.value)} required />
                </div>
                <div className="fn-field">
                    <label className="fn-label" htmlFor="fn-wst-desc">{__('Description (optional)', 'family-notebook')}</label>
                    <input id="fn-wst-desc" className="fn-input" type="text" value={description} maxLength={300} onChange={(e) => setDescription(e.target.value)} placeholder={__('e.g. Packing lists and plans for a camping trip', 'family-notebook')} />
                </div>
                <p className="fn-search-note">{__('Saves the folders, notes, the workspace\'s own templates and its card as they are now, with boxes unticked and due dates cleared. People, comments, photos and files are not saved. Later changes to this workspace don\'t change the template.', 'family-notebook')}</p>
                <label style={box}>
                    <input type="checkbox" checked={shared} onChange={(e) => setShared(e.target.checked)} style={{ marginTop: '4px' }} />
                    <span><strong>{__('Let everyone on this site use it', 'family-notebook')}</strong><br /><span className="fn-search-note">{__('Otherwise only you see it when creating a workspace.', 'family-notebook')}</span></span>
                </label>
                {note && <p role="alert" className="fn-field-error">{note}</p>}
                <div className="fn-form-actions">
                    <button type="button" className="fn-btn" onClick={onClose}>{__('Cancel', 'family-notebook')}</button>
                    <button type="submit" className="fn-btn fn-btn-primary" disabled={busy}>{busy ? __('Saving...', 'family-notebook') : __('Save Template', 'family-notebook')}</button>
                </div>
            </form>
        </Sheet>
    );
};

/** "Start from": an empty workspace or one of the templates this person may use. */
export const StartFromTemplate = ({ value, onChange }) => {
    const [list, setList] = useState([]);
    useEffect(() => {
        apiFetch({ path: '/family-notebook/v1/workspace-templates' }).then(l => setList(Array.isArray(l) ? l : [])).catch(() => {});
    }, []);
    const remove = (t) => {
        if (!window.confirm(sprintf(__('Delete the template "%s"? Workspaces already made from it stay as they are.', 'family-notebook'), t.name))) return;
        apiFetch({ path: `/family-notebook/v1/workspace-templates/${t.id}`, method: 'DELETE' })
            .then(() => { setList(l => l.filter(x => x.id !== t.id)); if (value && value.id === t.id) onChange(null); })
            .catch(err => window.alert((err && err.message) || __('Could not delete the template.', 'family-notebook')));
    };
    if (!list.length) return null;
    return (
        <fieldset className="fn-field fn-start-from">
            <legend className="fn-label">{__('Start from', 'family-notebook')}</legend>
            <label className="fn-start-option">
                <input type="radio" name="fn-start-from" checked={!value} onChange={() => onChange(null)} />
                <span><strong>{__('An empty workspace', 'family-notebook')}</strong></span>
            </label>
            {list.map(t => (
                <div key={t.id} className="fn-start-option-row">
                    <label className="fn-start-option">
                        <input type="radio" name="fn-start-from" checked={!!value && value.id === t.id} onChange={() => onChange(t)} />
                        <span>
                            <strong>{t.name}</strong>
                            <span className="fn-search-note">{[
                                sprintf(_n('%d folder', '%d folders', t.folders, 'family-notebook'), t.folders) + ', ' + sprintf(_n('%d note', '%d notes', t.notes, 'family-notebook'), t.notes),
                                t.description,
                                t.mine ? (t.shared ? __('Yours, shared with everyone', 'family-notebook') : __('Yours', 'family-notebook')) : sprintf(__('By %s', 'family-notebook'), t.by),
                            ].filter(Boolean).join(' · ')}</span>
                        </span>
                    </label>
                    {t.can_delete && <button type="button" className="fn-link-btn" onClick={() => remove(t)} aria-label={sprintf(__('Delete template %s', 'family-notebook'), t.name)}>{__('Delete', 'family-notebook')}</button>}
                </div>
            ))}
        </fieldset>
    );
};
