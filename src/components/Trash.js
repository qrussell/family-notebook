/**
 * Trash and note history (includes/trash.php).
 * - TrashSheet: what was deleted in a workspace; Restore (Editors and up), Delete forever and
 *   Empty trash (workspace owner).
 * - HistorySheet: earlier versions of a note; preview and Restore (Editors and up).
 * - RecentlyDeleted: deleted workspaces the person can bring back, under the workspace list.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { useState, useEffect } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { Sheet } from './ui';

const NS = '/family-notebook/v1';

const when = (iso) => {
    if (!iso) return '';
    const d = new Date(iso);
    return isNaN(d) ? '' : d.toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' });
};
const day = (iso) => {
    if (!iso) return '';
    const d = new Date(iso);
    return isNaN(d) ? '' : d.toLocaleDateString(undefined, { dateStyle: 'medium' });
};
const errText = (err, fallback) => (err && err.message) || fallback;

const STYLE = `
.fn-trash-list { list-style: none; margin: 0; padding: 0; }
.fn-trash-row { display: flex; gap: 12px; align-items: center; padding: 12px 0; border-bottom: 1px solid var(--fn-line, #e2e8f0); }
.fn-trash-row:last-child { border-bottom: 0; }
.fn-trash-main { flex: 1; min-width: 0; }
.fn-trash-title { font-weight: 600; overflow-wrap: anywhere; }
.fn-trash-meta { font-size: 13px; color: #475569; margin-top: 2px; }
.fn-trash-acts { display: flex; gap: 6px; flex-wrap: wrap; justify-content: flex-end; }
.fn-trash-note { font-size: 14px; color: #475569; margin: 0 0 12px; }
.fn-history-btn { background: none; border: 0; padding: 0; text-align: left; cursor: pointer; width: 100%; font: inherit; color: inherit; min-height: 44px; }
.fn-history-page { border: 1px solid var(--fn-line, #e2e8f0); border-radius: 10px; padding: 10px 12px; margin-bottom: 10px; }
.fn-history-page h4 { margin: 0 0 6px; font-size: 14px; }
.fn-history-page pre { white-space: pre-wrap; font: inherit; font-size: 14px; margin: 0; max-height: 260px; overflow: auto; }
.fn-recent { margin-top: 20px; }
`;

export const TrashSheet = ({ workspaceId, onClose, onRestored }) => {
    const [data, setData] = useState(null);
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(0);

    const load = () => apiFetch({ path: `${NS}/workspaces/${workspaceId}/trash` })
        .then(setData)
        .catch(err => setError(errText(err, __('Could not open the trash.', 'family-notebook'))));
    useEffect(() => { load(); }, [workspaceId]);

    const restore = (item) => {
        setBusy(item.id); setError('');
        apiFetch({ path: `${NS}/notes/${item.id}/restore`, method: 'POST' })
            .then((r) => { load(); if (onRestored) onRestored(r); })
            .catch(err => setError(errText(err, __('Could not restore it.', 'family-notebook'))))
            .then(() => setBusy(0));
    };
    const forever = (item) => {
        if (!window.confirm(sprintf(__('Delete "%s" for good? This cannot be undone.', 'family-notebook'), item.title))) return;
        setBusy(item.id); setError('');
        apiFetch({ path: `${NS}/notes/${item.id}/forever`, method: 'DELETE' })
            .then(load)
            .catch(err => setError(errText(err, __('Could not delete it.', 'family-notebook'))))
            .then(() => setBusy(0));
    };
    const empty = () => {
        if (!window.confirm(__('Empty the trash? Everything in it is deleted for good.', 'family-notebook'))) return;
        setBusy(-1); setError('');
        apiFetch({ path: `${NS}/workspaces/${workspaceId}/trash`, method: 'DELETE' })
            .then(load)
            .catch(err => setError(errText(err, __('Could not empty the trash.', 'family-notebook'))))
            .then(() => setBusy(0));
    };

    return (
        <Sheet title={__('Trash', 'family-notebook')} onClose={onClose} className="fn-trash">
            <style>{STYLE}</style>
            {error && <p className="fn-field-error" role="alert">{error}</p>}
            {!data && !error && <p className="fn-trash-note">{__('Loading...', 'family-notebook')}</p>}
            {data && (
                <>
                    <p className="fn-trash-note">{data.days > 0
                        ? sprintf(_n('Deleted notes and folders stay here for %d day, then they are deleted for good.', 'Deleted notes and folders stay here for %d days, then they are deleted for good.', data.days, 'family-notebook'), data.days)
                        : __('This site deletes things at once, so nothing is kept here.', 'family-notebook')}</p>
                    {data.items.length === 0 && <p className="fn-trash-note">{__('The trash is empty.', 'family-notebook')}</p>}
                    <ul className="fn-trash-list">
                        {data.items.map(item => (
                            <li key={item.id} className="fn-trash-row">
                                <span aria-hidden="true">{item.folder ? '📁' : '📄'}</span>
                                <div className="fn-trash-main">
                                    <div className="fn-trash-title">{item.title || __('(untitled)', 'family-notebook')}</div>
                                    <div className="fn-trash-meta">
                                        {item.folder && item.notes > 0 && sprintf(_n('with %d note', 'with %d notes', item.notes, 'family-notebook'), item.notes) + ' · '}
                                        {item.deleted_by
                                            ? sprintf(__('Deleted by %1$s, %2$s', 'family-notebook'), item.deleted_by, when(item.deleted_at))
                                            : sprintf(__('Deleted %s', 'family-notebook'), when(item.deleted_at))}
                                    </div>
                                </div>
                                <div className="fn-trash-acts">
                                    <button type="button" className="fn-btn" disabled={!!busy} onClick={() => restore(item)}>{__('Restore', 'family-notebook')}</button>
                                    {data.can_empty && <button type="button" className="fn-btn fn-btn-danger" disabled={!!busy} onClick={() => forever(item)}
                                        aria-label={sprintf(__('Delete "%s" for good', 'family-notebook'), item.title)}>{__('Delete', 'family-notebook')}</button>}
                                </div>
                            </li>
                        ))}
                    </ul>
                    {data.can_empty && data.items.length > 0 && (
                        <div className="fn-form-actions">
                            <button type="button" className="fn-btn fn-btn-danger" disabled={!!busy} onClick={empty}>{__('Empty trash', 'family-notebook')}</button>
                        </div>
                    )}
                </>
            )}
        </Sheet>
    );
};

export const HistorySheet = ({ noteId, title, onClose, onRestored }) => {
    const [list, setList] = useState(null);
    const [open, setOpen] = useState(null);
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        apiFetch({ path: `${NS}/notes/${noteId}/history` }).then(setList)
            .catch(err => setError(errText(err, __('Could not load the history.', 'family-notebook'))));
    }, [noteId]);

    const show = (v) => {
        setError('');
        apiFetch({ path: `${NS}/notes/${noteId}/history/${v.id}` }).then(setOpen)
            .catch(err => setError(errText(err, __('Could not open that version.', 'family-notebook'))));
    };
    const restore = () => {
        if (!window.confirm(__('Restore this version? The note as it is now is kept in the history.', 'family-notebook'))) return;
        setBusy(true); setError('');
        apiFetch({ path: `${NS}/notes/${noteId}/history/${open.id}/restore`, method: 'POST' })
            .then((r) => { if (onRestored) onRestored(r); onClose(); })
            .catch(err => { setError(errText(err, __('Could not restore it.', 'family-notebook'))); setBusy(false); });
    };

    return (
        <Sheet title={open ? when(open.date) : sprintf(__('History: %s', 'family-notebook'), title || '')} onClose={onClose} className="fn-history">
            <style>{STYLE}</style>
            {error && <p className="fn-field-error" role="alert">{error}</p>}
            {!open && !list && !error && <p className="fn-trash-note">{__('Loading...', 'family-notebook')}</p>}
            {!open && list && list.length === 0 && <p className="fn-trash-note">{__('No earlier versions yet. A version is kept each time someone changes the note (at most one every 10 minutes while they type).', 'family-notebook')}</p>}
            {!open && list && list.length > 0 && (
                <ul className="fn-trash-list">
                    {list.map(v => (
                        <li key={v.id} className="fn-trash-row">
                            <button type="button" className="fn-history-btn" onClick={() => show(v)}>
                                <div className="fn-trash-title">{when(v.date)}</div>
                                <div className="fn-trash-meta">{v.by}{v.title && v.title !== title ? ' · ' + v.title : ''}</div>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            {open && (
                <>
                    <p className="fn-trash-note">{sprintf(__('Saved by %s', 'family-notebook'), open.by || __('someone', 'family-notebook'))}{open.title ? ' · ' + open.title : ''}</p>
                    {(open.pages || []).map((p, i) => (
                        <div key={i} className="fn-history-page">
                            {(open.pages.length > 1 || p.title) && <h4>{p.title || sprintf(__('Page %d', 'family-notebook'), i + 1)}</h4>}
                            <pre>{p.text || __('(empty)', 'family-notebook')}</pre>
                        </div>
                    ))}
                    <div className="fn-form-actions">
                        <button type="button" className="fn-btn" onClick={() => setOpen(null)}>{__('Back', 'family-notebook')}</button>
                        <button type="button" className="fn-btn fn-btn-primary" disabled={busy} onClick={restore}>{__('Restore this version', 'family-notebook')}</button>
                    </div>
                </>
            )}
        </Sheet>
    );
};

export const RecentlyDeleted = () => {
    // From the page (window.famnbPreload) on first draw; asked again only after a change.
    const pre = (typeof window !== 'undefined' && window.famnbPreload) || {};
    const [data, setData] = useState(pre.trashedWorkspaces || null);
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(0);
    const load = () => apiFetch({ path: `${NS}/trash/workspaces` }).then((d) => { setData(d); if (window.famnbPreload) window.famnbPreload.trashedWorkspaces = d; }).catch(() => setData(null));
    useEffect(() => { if (!('trashedWorkspaces' in pre)) load(); }, []);
    if (!data || !data.items || data.items.length === 0) return null;

    const restore = (w) => {
        setBusy(w.id); setError('');
        apiFetch({ path: `${NS}/trash/workspaces/${w.id}`, method: 'POST' })
            .then(() => window.location.reload())
            .catch(err => { setError(errText(err, __('Could not restore it.', 'family-notebook'))); setBusy(0); });
    };
    const forever = (w) => {
        if (!window.confirm(sprintf(__('Delete the workspace "%s" and all its notes for good? This cannot be undone.', 'family-notebook'), w.name))) return;
        setBusy(w.id); setError('');
        apiFetch({ path: `${NS}/trash/workspaces/${w.id}`, method: 'DELETE' })
            .then(load)
            .catch(err => setError(errText(err, __('Could not delete it.', 'family-notebook'))))
            .then(() => setBusy(0));
    };

    return (
        <div className="fn-recent">
            <style>{STYLE}</style>
            <p className="fn-dash-sub">{__('Recently deleted', 'family-notebook')}</p>
            {error && <p className="fn-field-error" role="alert">{error}</p>}
            <ul className="fn-trash-list">
                {data.items.map(w => (
                    <li key={w.id} className="fn-trash-row">
                        <div className="fn-trash-main">
                            <div className="fn-trash-title">{w.name}</div>
                            <div className="fn-trash-meta">{sprintf(__('Deleted for good on %s', 'family-notebook'), day(w.purge_at))}</div>
                        </div>
                        <div className="fn-trash-acts">
                            <button type="button" className="fn-btn" disabled={!!busy} onClick={() => restore(w)}>{__('Restore', 'family-notebook')}</button>
                            <button type="button" className="fn-btn fn-btn-danger" disabled={!!busy} onClick={() => forever(w)}
                                aria-label={sprintf(__('Delete "%s" for good', 'family-notebook'), w.name)}>{__('Delete', 'family-notebook')}</button>
                        </div>
                    </li>
                ))}
            </ul>
        </div>
    );
};
