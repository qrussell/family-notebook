/**
 * Invite link with a QR code (owners and organizers), and "Join with a code"
 * for everyone. The QR code is drawn here; nothing is sent to a QR service.
 */
import { __ } from '@wordpress/i18n';
import { useState, useEffect } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import qrcode from 'qrcode-generator';
import { Sheet } from './ui';

/** QR code as an SVG of dark squares. */
export const QrCode = ({ text, size = 200, label }) => {
    const qr = qrcode(0, 'M');
    qr.addData(text);
    qr.make();
    const n = qr.getModuleCount();
    const quiet = 4;
    const total = n + quiet * 2;
    let d = '';
    for (let r = 0; r < n; r++) for (let c = 0; c < n; c++) if (qr.isDark(r, c)) d += `M${c + quiet},${r + quiet}h1v1h-1z`;
    return (
        <svg className="fn-qr" width={size} height={size} viewBox={`0 0 ${total} ${total}`} role="img" aria-label={label} shapeRendering="crispEdges">
            <rect width={total} height={total} fill="#fff" />
            <path d={d} fill="#000" />
        </svg>
    );
};

export const InviteLink = ({ workspaceId, workspaceName }) => {
    const [data, setData] = useState(null);
    const [error, setError] = useState('');
    const [showQr, setShowQr] = useState(false);
    const [copied, setCopied] = useState(false);

    useEffect(() => {
        apiFetch({ path: `/family-notebook/v1/workspaces/${workspaceId}/invite` }).then(setData)
            .catch(err => setError((err && err.message) || __('Could not load the invite link.', 'family-notebook')));
    }, [workspaceId]);

    const copy = () => {
        const done = () => { setCopied(true); setTimeout(() => setCopied(false), 2000); };
        if (navigator.clipboard) navigator.clipboard.writeText(data.link).then(done).catch(() => window.prompt(__('Copy this link:', 'family-notebook'), data.link));
        else window.prompt(__('Copy this link:', 'family-notebook'), data.link);
    };
    const share = () => navigator.share({ title: workspaceName, text: __('Join our notebook', 'family-notebook'), url: data.link }).catch(() => {});
    const setRole = (role) => apiFetch({ path: `/family-notebook/v1/workspaces/${workspaceId}/invite`, method: 'PUT', data: { role } }).then(setData)
        .catch(err => window.alert((err && err.message) || __('Could not save.', 'family-notebook')));
    const reset = () => {
        if (!window.confirm(__('Make a new link? The current link, its QR code and its code stop working, including in invitation emails already sent.', 'family-notebook'))) return;
        apiFetch({ path: `/family-notebook/v1/workspaces/${workspaceId}/invite/reset`, method: 'POST' }).then(setData)
            .catch(err => window.alert((err && err.message) || __('Could not reset the link.', 'family-notebook')));
    };

    if (error) return <p className="fn-field-error" role="alert">{error}</p>;
    if (!data) return null;
    return (
        <div className="fn-invite">
            <div className="fn-label">{__('Invite link', 'family-notebook')}</div>
            <p className="fn-search-note">{__('Anyone with an account on this site who opens this link joins the workspace.', 'family-notebook')}</p>
            <div className="fn-invite-row">
                <input className="fn-input fn-invite-url" type="text" readOnly value={data.link} aria-label={__('Invite link', 'family-notebook')} onFocus={(e) => e.target.select()} />
                <button type="button" className="fn-btn" onClick={copy}>{copied ? __('Copied', 'family-notebook') : __('Copy', 'family-notebook')}</button>
                {typeof navigator !== 'undefined' && navigator.share && <button type="button" className="fn-btn" onClick={share}>{__('Share', 'family-notebook')}</button>}
                <button type="button" className="fn-btn" onClick={() => setShowQr(!showQr)} aria-expanded={showQr}>{__('QR Code', 'family-notebook')}</button>
            </div>
            {showQr && (
                <div className="fn-invite-qr">
                    <QrCode text={data.link} size={220} label={__('QR code for the invite link', 'family-notebook')} />
                    <p className="fn-search-note">{__('Scan with a phone camera to open the link.', 'family-notebook')}</p>
                </div>
            )}
            <div className="fn-invite-row fn-invite-meta">
                <span>{__('Code:', 'family-notebook')} <strong className="fn-invite-code">{data.code}</strong></span>
                <label>
                    {__('People who join become', 'family-notebook')}{' '}
                    <select className="fn-input fn-invite-role" value={data.role} onChange={(e) => setRole(e.target.value)}>
                        <option value="viewer">{__('Viewers', 'family-notebook')}</option>
                        <option value="user">{__('Users (can edit)', 'family-notebook')}</option>
                    </select>
                </label>
                <button type="button" className="fn-link-btn" onClick={reset}>{__('Reset link', 'family-notebook')}</button>
            </div>
        </div>
    );
};

export const JoinWithCode = ({ onJoined, onClose }) => {
    const [code, setCode] = useState('');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const submit = (e) => {
        e.preventDefault();
        if (!code.trim()) return;
        setBusy(true);
        apiFetch({ path: '/family-notebook/v1/join', method: 'POST', data: { code } })
            .then(onJoined)
            .catch(err => { setError((err && err.message) || __('Could not join.', 'family-notebook')); setBusy(false); });
    };
    return (
        <Sheet title={__('Join a Workspace', 'family-notebook')} onClose={onClose}>
            <form className="fn-form" onSubmit={submit}>
                <div className="fn-field">
                    <label className="fn-label" htmlFor="fn-join-code">{__('Code', 'family-notebook')}</label>
                    <input id="fn-join-code" className="fn-input fn-invite-code" type="text" value={code} autoFocus autoCapitalize="characters" autoComplete="off" spellCheck="false"
                        onChange={(e) => { setCode(e.target.value.toUpperCase()); setError(''); }} placeholder="ABCD1234EF" maxLength={20} />
                    <span className="fn-search-note">{__('Ask a workspace owner or organizer for the code, or open their invite link.', 'family-notebook')}</span>
                    {error && <span className="fn-field-error" role="alert">{error}</span>}
                </div>
                <div className="fn-form-actions">
                    <button type="button" className="fn-btn" onClick={onClose}>{__('Cancel', 'family-notebook')}</button>
                    <button type="submit" className="fn-btn fn-btn-primary" disabled={busy || !code.trim()}>{busy ? __('Joining...', 'family-notebook') : __('Join', 'family-notebook')}</button>
                </div>
            </form>
        </Sheet>
    );
};
