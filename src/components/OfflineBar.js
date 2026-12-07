import { __, _n, sprintf } from '@wordpress/i18n';
import { useState, useEffect } from '@wordpress/element';
import * as offline from '../offline';

const useOfflineStatus = () => {
    const [status, setStatus] = useState(offline.getStatus());
    useEffect(() => offline.subscribe(setStatus), []);
    return status;
};

/** Header button that opens the offline settings for this device. */
export const OfflineToggleButton = ({ onClick }) => {
    const status = useOfflineStatus();
    if (!offline.isAllowed()) return null;
    return (
        <button className="fn-offline-btn" onClick={onClick} title={__('Offline use on this device', 'family-notebook')}>
            {status.active ? '✓ ' + __('Available offline', 'family-notebook') : __('Use offline', 'family-notebook')}
        </button>
    );
};

/** First-run card on the dashboard asking whether to keep a copy on this device. */
export const OfflinePrompt = ({ onOpen }) => {
    const status = useOfflineStatus();
    const [hidden, setHidden] = useState(offline.wasPromptDismissed());
    if (!offline.isAllowed() || status.active || hidden) return null;
    return (
        <div className="fn-offline-card">
            <strong>{__('Use Family Notebook without a connection?', 'family-notebook')}</strong>
            <p>{__('Keep your notebooks on this device so lists still open in the back of the store or anywhere the signal drops.', 'family-notebook')}</p>
            <div style={{ display: 'flex', gap: '8px', flexWrap: 'wrap' }}>
                <button className="fn-offline-primary" onClick={onOpen}>{__('Set up offline use', 'family-notebook')}</button>
                <button className="fn-offline-secondary" onClick={() => { offline.dismissPrompt(); setHidden(true); }}>{__('Not now', 'family-notebook')}</button>
            </div>
        </div>
    );
};

/** Modal: the local-storage notice and the on/off switch for this device. */
export const OfflineDialog = ({ onClose }) => {
    const status = useOfflineStatus();
    const [busy, setBusy] = useState(false);

    const turnOn = () => {
        setBusy(true);
        offline.enable().finally(() => { setBusy(false); onClose(); });
    };
    const turnOff = async () => {
        const waiting = await offline.pendingCount();
        if (waiting > 0 && !window.confirm(sprintf(
            /* translators: %d: number of notes with changes not yet synced */
            _n('%d note has changes that have not synced yet. Turning offline use off deletes them from this device. Continue?', '%d notes have changes that have not synced yet. Turning offline use off deletes them from this device. Continue?', waiting, 'family-notebook'),
            waiting
        ))) return;
        setBusy(true);
        offline.disable().finally(() => { setBusy(false); onClose(); });
    };

    return (
        <div className="fn-modal-overlay" onClick={onClose}>
            <div className="fn-modal-content" onClick={e => e.stopPropagation()} style={{ textAlign: 'left' }}>
                <h3 style={{ marginTop: 0, color: '#0f172a' }}>{__('Offline use on this device', 'family-notebook')}</h3>
                <div className="fn-offline-notice" role="note">
                    <span aria-hidden="true">📱</span>
                    <p style={{ margin: 0 }}>{offline.noticeText()}</p>
                </div>
                <p style={{ fontSize: '13px', color: '#64748b', lineHeight: 1.5 }}>
                    {__('The local copy is deleted when you log out or turn this off. Changes that have not synced yet are lost if you log out while offline.', 'family-notebook')}
                </p>
                {status.active ? (
                    <div style={{ display: 'flex', gap: '8px', flexWrap: 'wrap' }}>
                        <button className="fn-offline-secondary" disabled={busy} onClick={turnOff}>{__('Turn off and delete local copy', 'family-notebook')}</button>
                        <button className="fn-offline-primary" onClick={onClose}>{__('Done', 'family-notebook')}</button>
                    </div>
                ) : (
                    <div style={{ display: 'flex', gap: '8px', flexWrap: 'wrap' }}>
                        <button className="fn-offline-primary" disabled={busy} onClick={turnOn}>
                            {busy ? __('Saving a copy…', 'family-notebook') : __('Store data on this device', 'family-notebook')}
                        </button>
                        <button className="fn-offline-secondary" onClick={onClose}>{__('Cancel', 'family-notebook')}</button>
                    </div>
                )}
            </div>
        </div>
    );
};

/** Slim status line shown only when there is something to say. */
export const OfflineStatusBar = () => {
    const status = useOfflineStatus();
    const [note, setNote] = useState('');

    useEffect(() => {
        const onDropped = (e) => setNote(sprintf(
            /* translators: %s: note title */
            __('Changes to "%s" could not be synced: the note was deleted or you no longer have access.', 'family-notebook'),
            e.detail.title || ''
        ));
        window.addEventListener('fn-offline-dropped', onDropped);
        return () => window.removeEventListener('fn-offline-dropped', onDropped);
    }, []);

    if (!status.active) return null;

    let text = '';
    let tone = 'info';
    if (status.signedOut) {
        tone = 'warn';
        text = status.pending > 0
            ? sprintf(_n('Your sign-in has expired. Reload and sign in to sync %d note.', 'Your sign-in has expired. Reload and sign in to sync %d notes.', status.pending, 'family-notebook'), status.pending)
            : __('Your sign-in has expired. Showing the copy saved on this device.', 'family-notebook');
    } else if (!status.online) {
        tone = 'offline';
        text = status.pending > 0
            ? sprintf(_n('Offline. %d note will sync when you are back online.', 'Offline. %d notes will sync when you are back online.', status.pending, 'family-notebook'), status.pending)
            : __('Offline. Showing the copy saved on this device.', 'family-notebook');
    } else if (status.syncing && status.pending > 0) {
        text = __('Syncing changes…', 'family-notebook');
    } else if (status.pending > 0) {
        text = sprintf(_n('%d note is waiting to sync.', '%d notes are waiting to sync.', status.pending, 'family-notebook'), status.pending);
    }

    const conflictText = status.conflicts.length > 0 ? sprintf(
        /* translators: %s: comma-separated note titles */
        __('Offline changes conflict with someone else\'s edits in: %s. Open the note to choose what to keep.', 'family-notebook'),
        status.conflicts.map(c => c.title || '#' + c.id).join(', ')
    ) : '';

    if (!text && !conflictText && !note) return null;

    return (
        <div className="fn-offline-status" aria-live="polite">
            {text && <div className={`fn-offline-line fn-offline-${tone}`}>{text}</div>}
            {conflictText && <div className="fn-offline-line fn-offline-warn">{conflictText}</div>}
            {note && <div className="fn-offline-line fn-offline-warn">{note} <button className="fn-offline-link" onClick={() => setNote('')}>{__('Dismiss', 'family-notebook')}</button></div>}
        </div>
    );
};

export const offlineStyles = `
    .fn-offline-btn { background: #e2e8f0; color: #0f172a; border: none; padding: 6px 12px; border-radius: 20px; cursor: pointer; font-size: 13px; font-weight: bold; }
    .fn-offline-card { background: #f0f9ff; border: 1px solid #bae6fd; border-radius: 10px; padding: 14px 16px; margin-bottom: 16px; color: #0c4a6e; }
    .fn-offline-card p { margin: 6px 0 10px; font-size: 14px; line-height: 1.5; }
    .fn-offline-primary { background: #0284c7; color: #fff; border: none; border-radius: 8px; padding: 9px 14px; font-weight: bold; cursor: pointer; }
    .fn-offline-secondary { background: #fff; color: #475569; border: 1px solid #cbd5e1; border-radius: 8px; padding: 9px 14px; cursor: pointer; }
    .fn-offline-primary:disabled, .fn-offline-secondary:disabled { opacity: .6; cursor: default; }
    .fn-offline-notice { display: flex; gap: 10px; align-items: flex-start; background: #fffbeb; border: 1px solid #fde68a; color: #78350f; border-radius: 8px; padding: 12px; font-size: 14px; line-height: 1.5; }
    .fn-offline-status { position: sticky; top: 0; z-index: 50; }
    .fn-offline-line { font-size: 13px; padding: 6px 12px; text-align: center; }
    .fn-offline-info { background: #e0f2fe; color: #075985; }
    .fn-offline-offline { background: #334155; color: #f8fafc; }
    .fn-offline-warn { background: #fef3c7; color: #92400e; }
    .fn-offline-link { background: none; border: none; color: inherit; text-decoration: underline; cursor: pointer; font-size: 13px; padding: 0 4px; }
`;
