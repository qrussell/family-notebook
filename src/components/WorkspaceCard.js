/**
 * Workspace card: logo, a short "about" line, members and pinned notes, at the
 * top of the workspace. Owners and organizers edit it. A logo is an emoji or
 * a picture shrunk here to 256 px before it is sent.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useState, useEffect, useRef } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { Sheet } from './ui';

export const MAX_PINNED = 6;
const LOGO_PX = 256;
const QUICK_EMOJI = ['🏠', '👨‍👩‍👧‍👦', '❤️', '⭐', '🌳', '🌻', '🐶', '🐱', '⚽', '📚', '✈️', '🎄'];

/** Logo: a picture, an emoji, or the workspace's first letter. */
export const WorkspaceLogo = ({ logo, name, size = 40, className = '' }) => {
    const style = { width: size, height: size, fontSize: Math.round(size * 0.55) };
    if (logo && logo.indexOf('data:image/') === 0) {
        return <img className={`fn-logo fn-logo-img ${className}`} src={logo} alt="" style={style} />;
    }
    const letter = (name || '?').trim().charAt(0).toUpperCase() || '?';
    return <span className={`fn-logo ${logo ? 'fn-logo-emoji' : 'fn-logo-letter'} ${className}`} style={style} aria-hidden="true">{logo || letter}</span>;
};

/** Shrink and square-crop a picture file to a data URL (WebP, else JPEG). */
export const shrinkLogo = (file) => new Promise((resolve, reject) => {
    if (!file || !/^image\//.test(file.type)) { reject(new Error('type')); return; }
    const url = URL.createObjectURL(file);
    const img = new Image();
    img.onload = () => {
        const side = Math.min(img.naturalWidth, img.naturalHeight);
        const out = Math.min(LOGO_PX, side);
        const canvas = document.createElement('canvas');
        canvas.width = out; canvas.height = out;
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, out, out);
        ctx.drawImage(img, (img.naturalWidth - side) / 2, (img.naturalHeight - side) / 2, side, side, 0, 0, out, out);
        URL.revokeObjectURL(url);
        let data = canvas.toDataURL('image/webp', 0.85);
        if (data.indexOf('data:image/webp') !== 0) data = canvas.toDataURL('image/jpeg', 0.85);
        resolve(data);
    };
    img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('load')); };
    img.src = url;
});

const EditCardSheet = ({ workspace, card, notes, folders, onClose, onSaved }) => {
    const [logo, setLogo] = useState(card.logo || '');
    const [about, setAbout] = useState(card.about || '');
    const [pinned, setPinned] = useState(card.pinned.map(p => Number(p.id)));
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState('');
    const fileRef = useRef(null);
    const isPicture = logo.indexOf('data:image/') === 0;

    const pickFile = (e) => {
        const file = e.target.files && e.target.files[0];
        e.target.value = '';
        if (!file) return;
        setError('');
        shrinkLogo(file).then(setLogo).catch(() => setError(__('That picture could not be used. Try a PNG, JPEG or WebP image.', 'family-notebook')));
    };

    const togglePin = (id) => {
        if (pinned.includes(id)) setPinned(pinned.filter(p => p !== id));
        else if (pinned.length < MAX_PINNED) setPinned([...pinned, id]);
    };

    const save = (e) => {
        e.preventDefault();
        setSaving(true);
        setError('');
        apiFetch({ path: `/family-notebook/v1/workspaces/${workspace.id}/card`, method: 'PUT', data: { logo, about, pinned } })
            .then((c) => { setSaving(false); onSaved(c); })
            .catch((err) => { setSaving(false); setError(err.message || __('Could not save the card.', 'family-notebook')); });
    };

    return (
        <Sheet title={__('Edit Workspace Card', 'family-notebook')} onClose={onClose}>
            <form className="fn-form" onSubmit={save}>
                <div className="fn-field">
                    <span className="fn-label">{__('Logo', 'family-notebook')}</span>
                    <div className="fn-logo-edit">
                        <WorkspaceLogo logo={logo} name={workspace.name} size={64} />
                        <div className="fn-logo-actions">
                            <button type="button" className="fn-btn" onClick={() => fileRef.current && fileRef.current.click()}>{__('Upload picture', 'family-notebook')}</button>
                            {logo && <button type="button" className="fn-btn" onClick={() => setLogo('')}>{__('Remove', 'family-notebook')}</button>}
                            <input ref={fileRef} type="file" accept="image/png,image/jpeg,image/webp,image/gif" hidden onChange={pickFile} />
                        </div>
                    </div>
                    <div className="fn-emoji-row" role="group" aria-label={__('Pick an emoji', 'family-notebook')}>
                        {QUICK_EMOJI.map(em => (
                            <button type="button" key={em} className={`fn-emoji-btn ${logo === em ? 'is-on' : ''}`} onClick={() => setLogo(em)} aria-pressed={logo === em}>{em}</button>
                        ))}
                    </div>
                    <input className="fn-input" type="text" maxLength={8} value={isPicture ? '' : logo} onChange={(e) => setLogo(e.target.value)}
                        placeholder={__('Or type any emoji', 'family-notebook')} aria-label={__('Emoji logo', 'family-notebook')} />
                    <p className="fn-search-note">{__('Pictures are shrunk to 256 px on this device and only members can see them.', 'family-notebook')}</p>
                </div>
                <div className="fn-field">
                    <label className="fn-label" htmlFor="fn-card-about">{__('About', 'family-notebook')}</label>
                    <textarea id="fn-card-about" className="fn-input" rows={2} maxLength={200} value={about} onChange={(e) => setAbout(e.target.value)}
                        placeholder={__('e.g. The Smiths at 12 Oak Lane. Emergency info is pinned below.', 'family-notebook')} />
                </div>
                <div className="fn-field">
                    <span className="fn-label">{sprintf(__('Pinned notes (%1$d of %2$d)', 'family-notebook'), pinned.length, MAX_PINNED)}</span>
                    {notes.length === 0 ? <p className="fn-search-note">{__('Add some notes first, then pin the ones everyone needs.', 'family-notebook')}</p> : (
                        <div className="fn-pin-pick">
                            {folders.map(f => {
                                const inFolder = notes.filter(n => Number(n.parent_id) === Number(f.id));
                                if (!inFolder.length) return null;
                                return (
                                    <fieldset key={f.id}>
                                        <legend>📁 {f.title}</legend>
                                        {inFolder.map(n => {
                                            const on = pinned.includes(Number(n.id));
                                            return (
                                                <label key={n.id} className="fn-pin-opt">
                                                    <input type="checkbox" checked={on} disabled={!on && pinned.length >= MAX_PINNED} onChange={() => togglePin(Number(n.id))} />
                                                    <span>{n.title}</span>
                                                </label>
                                            );
                                        })}
                                    </fieldset>
                                );
                            })}
                        </div>
                    )}
                </div>
                {error && <p className="fn-field-error" role="alert">{error}</p>}
                <div className="fn-form-actions">
                    <button type="button" className="fn-btn" onClick={onClose}>{__('Cancel', 'family-notebook')}</button>
                    <button type="submit" className="fn-btn fn-btn-primary" disabled={saving}>{saving ? __('Saving...', 'family-notebook') : __('Save Card', 'family-notebook')}</button>
                </div>
            </form>
        </Sheet>
    );
};

/** The card at the top of the workspace. */
export const WorkspaceCard = ({ workspace, canManage, items, onOpenNote, onLogoChange, editRequest }) => {
    const [card, setCard] = useState(null);
    const [isEditing, setIsEditing] = useState(false);

    useEffect(() => {
        apiFetch({ path: `/family-notebook/v1/workspaces/${workspace.id}/card` }).then(setCard).catch(() => setCard(null));
    }, [workspace.id]);

    // The workspace menu can open the editor too.
    useEffect(() => { if (editRequest && card) setIsEditing(true); }, [editRequest]);

    if (!card) return null;
    const folders = items.filter(i => Number(i.parent_id) === 0);
    const notes = items.filter(i => Number(i.parent_id) !== 0);
    const empty = !card.logo && !card.about && card.pinned.length === 0;
    const shownMembers = card.members.slice(0, 8);

    return (
        <section className="fn-ws-card" aria-label={__('Workspace card', 'family-notebook')}>
            <div className="fn-ws-card-top">
                <WorkspaceLogo logo={card.logo} name={workspace.name} size={52} />
                <div className="fn-ws-card-text">
                    <h2 className="fn-ws-card-name">{workspace.name}</h2>
                    {card.about && <p className="fn-ws-card-about">{card.about}</p>}
                    <div className="fn-ws-card-members" aria-label={__('Members', 'family-notebook')}>
                        {shownMembers.map(m => <span key={m.id} className="fn-member-chip" title={m.name}>{m.name}</span>)}
                        {card.members.length > shownMembers.length && <span className="fn-member-chip fn-member-more">{sprintf(__('+%d more', 'family-notebook'), card.members.length - shownMembers.length)}</span>}
                    </div>
                </div>
                {canManage && (
                    <button type="button" className="fn-btn fn-ws-card-edit" onClick={() => setIsEditing(true)}>
                        {empty ? __('Set up card', 'family-notebook') : __('Edit', 'family-notebook')}
                    </button>
                )}
            </div>
            {card.pinned.length > 0 && (
                <div className="fn-ws-card-pins" aria-label={__('Pinned notes', 'family-notebook')}>
                    {card.pinned.map(p => (
                        <button type="button" key={p.id} className="fn-pin" onClick={() => onOpenNote(p.id, p.parent_id)}>
                            <span aria-hidden="true">📌</span> {p.title}
                        </button>
                    ))}
                </div>
            )}
            {isEditing && (
                <EditCardSheet workspace={workspace} card={card} notes={notes} folders={folders}
                    onClose={() => setIsEditing(false)}
                    onSaved={(c) => { setCard(c); setIsEditing(false); if (onLogoChange) onLogoChange(c.logo); }} />
            )}
        </section>
    );
};
