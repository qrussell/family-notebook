/**
 * Your Data: Download my data (GET /me/export: a zip, or JSON where the server has no
 * ZipArchive) and Delete my account (POST /me/delete emails a confirmation link). Site
 * administrators are told to use the dashboard instead (includes/privacy.php). From
 * Professional Notebook.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useState, useEffect } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { Sheet } from './ui';

const NS = '/family-notebook/v1';

const YourData = ({ onClose }) => {
    const [info, setInfo] = useState(null);
    const [busy, setBusy] = useState('');
    const [note, setNote] = useState('');
    const [confirm, setConfirm] = useState(false);
    const [sent, setSent] = useState('');

    useEffect(() => {
        apiFetch({ path: `${NS}/me/privacy` }).then(setInfo)
            .catch(() => setNote(__('Could not load this. Please try again.', 'family-notebook')));
    }, []);

    const download = () => {
        setBusy('export'); setNote('');
        apiFetch({ path: `${NS}/me/export`, parse: false })
            .then(r => Promise.all([r.blob(), r.headers.get('Content-Disposition') || '']))
            .then(([blob, cd]) => {
                const m = /filename="([^"]+)"/.exec(cd);
                const a = document.createElement('a');
                a.href = URL.createObjectURL(blob);
                a.download = m ? m[1] : 'my-notebook-data.zip';
                document.body.appendChild(a); a.click(); a.remove();
                setTimeout(() => URL.revokeObjectURL(a.href), 1000);
            })
            .catch(err => {
                const p = err && typeof err.json === 'function' ? err.json() : Promise.resolve(err || {});
                p.then(e => setNote((e && e.message) || __('Could not make the download. Please try again.', 'family-notebook')))
                    .catch(() => setNote(__('Could not make the download. Please try again.', 'family-notebook')));
            })
            .finally(() => setBusy(''));
    };

    const askDelete = () => {
        setBusy('delete'); setNote('');
        apiFetch({ path: `${NS}/me/delete`, method: 'POST' })
            .then(r => { setSent(r.email); setConfirm(false); })
            .catch(err => setNote((err && err.message) || __('Could not send the email. Please try again.', 'family-notebook')))
            .finally(() => setBusy(''));
    };

    return (
        <Sheet title={__('Your Data', 'family-notebook')} onClose={onClose}>
            <div className="fn-your-data">
                {!info && !note && <p className="fn-search-note">{__('Loading...', 'family-notebook')}</p>}
                {info && (
                    <>
                        <p>{__('Download everything the notebook keeps about you: your workspaces and their notes, your comments and settings, with the photos and files you uploaded to your own workspaces.', 'family-notebook')}</p>
                        <button type="button" className="fn-btn fn-download-data" disabled={busy === 'export'} onClick={download}>
                            {busy === 'export' ? __('Preparing...', 'family-notebook') : __('Download my data', 'family-notebook')}
                        </button>
                        <hr style={{ margin: '20px 0', border: 0, borderTop: '1px solid var(--fn-border, #e2e8f0)' }} />
                        {!info.can_delete ? (
                            <p className="fn-search-note">{info.refusal}</p>
                        ) : sent ? (
                            /* translators: 1: email address, 2: number of hours */
                            <p role="status" className="fn-delete-sent">{sprintf(__('We sent a link to %1$s. Open it within %2$d hours to confirm deleting your account.', 'family-notebook'), sent, info.link_hours)}</p>
                        ) : confirm ? (
                            <div className="fn-delete-confirm">
                                <p>{__('We\'ll email you a link. Your account is deleted only after you open it and confirm.', 'family-notebook')}</p>
                                {info.workspaces.deleted.length > 0 && (
                                    /* translators: %s: list of workspace names */
                                    <p>{sprintf(__('These workspaces of yours would be deleted: %s', 'family-notebook'), info.workspaces.deleted.join(', '))}</p>
                                )}
                                {info.workspaces.handed_over.length > 0 && (
                                    /* translators: %s: list of workspace names */
                                    <p>{sprintf(__('These workspaces of yours would go to the next member: %s', 'family-notebook'), info.workspaces.handed_over.join(', '))}</p>
                                )}
                                <div style={{ display: 'flex', gap: '8px', flexWrap: 'wrap' }}>
                                    <button type="button" className="fn-btn fn-btn-danger" disabled={busy === 'delete'} onClick={askDelete}>{__('Email me the link', 'family-notebook')}</button>
                                    <button type="button" className="fn-btn" onClick={() => setConfirm(false)}>{__('Cancel', 'family-notebook')}</button>
                                </div>
                            </div>
                        ) : (
                            <button type="button" className="fn-btn fn-btn-danger fn-delete-account" onClick={() => setConfirm(true)}>{__('Delete my account', 'family-notebook')}</button>
                        )}
                    </>
                )}
                {note && <p role="alert" className="fn-search-note">{note}</p>}
            </div>
        </Sheet>
    );
};

export default YourData;
