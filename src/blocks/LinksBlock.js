/**
 * Links block: bookmarks grouped by category. Each link shows a letter tile, its
 * title, its site and an optional note; pinned links come first. People who can
 * edit the note can add, edit, pin and delete links while viewing it, the same way
 * Checklist items are ticked.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { Sheet, ActionMenu, useIsMobile } from '../components/ui';
import { newId } from './lists';

/** A typed address as a safe http(s) URL, or '' if it isn't one. */
export const normalizeUrl = (raw) => {
    let v = String(raw || '').trim();
    if (!v) return '';
    if (!/^[a-z][a-z0-9+.-]*:/i.test(v)) v = 'https://' + v.replace(/^\/+/, '');
    try {
        const u = new URL(v);
        if (u.protocol !== 'http:' && u.protocol !== 'https:') return '';
        if (!u.hostname || u.hostname.indexOf('.') === -1 && u.hostname !== 'localhost') return '';
        return u.href;
    } catch (e) {
        return '';
    }
};

export const domainOf = (url) => {
    try { return new URL(url).hostname.replace(/^www\./, ''); } catch (e) { return ''; }
};

// A stable colour per site, so the same site always gets the same tile.
const TILE_COLORS = ['#0284c7', '#7c3aed', '#db2777', '#ea580c', '#16a34a', '#0d9488', '#4f46e5', '#b45309', '#dc2626', '#475569'];
export const tileColor = (text) => {
    let h = 0;
    for (let i = 0; i < text.length; i++) h = (h * 31 + text.charCodeAt(i)) >>> 0;
    return TILE_COLORS[h % TILE_COLORS.length];
};

const config = () => window.famnbAppConfig || {};

const LinkForm = ({ link, categories, onSave, onCancel, onDelete }) => {
    const [url, setUrl] = useState(link ? link.url : '');
    const [title, setTitle] = useState(link ? link.title : '');
    const [note, setNote] = useState(link ? link.note || '' : '');
    const [category, setCategory] = useState(link ? link.category || '' : '');
    const [error, setError] = useState('');

    const submit = (e) => {
        e.preventDefault();
        const clean = normalizeUrl(url);
        if (!clean) { setError(__('Enter a web address that starts with http:// or https://, like example.com.', 'family-notebook')); return; }
        onSave({ url: clean, title: title.trim() || domainOf(clean), note: note.trim(), category: category.trim() });
    };

    return (
        <form className="fn-form" onSubmit={submit}>
            <div className="fn-field">
                <label className="fn-label" htmlFor="fn-link-url">{__('Web address', 'family-notebook')}</label>
                <input id="fn-link-url" className="fn-input" type="text" inputMode="url" autoComplete="off" autoCapitalize="off" spellCheck="false"
                    value={url} onChange={(e) => { setUrl(e.target.value); setError(''); }} placeholder="https://" autoFocus={!link} />
                {error && <span className="fn-field-error" role="alert">{error}</span>}
            </div>
            <div className="fn-field">
                <label className="fn-label" htmlFor="fn-link-title">{__('Title', 'family-notebook')}</label>
                <input id="fn-link-title" className="fn-input" type="text" value={title} onChange={(e) => setTitle(e.target.value)}
                    placeholder={domainOf(normalizeUrl(url)) || __('Defaults to the site name', 'family-notebook')} />
            </div>
            <div className="fn-field">
                <label className="fn-label" htmlFor="fn-link-note">{__('Note (optional)', 'family-notebook')}</label>
                <input id="fn-link-note" className="fn-input" type="text" value={note} onChange={(e) => setNote(e.target.value)}
                    placeholder={__('e.g. Login is on the fridge list', 'family-notebook')} />
            </div>
            <div className="fn-field">
                <label className="fn-label" htmlFor="fn-link-cat">{__('Category (optional)', 'family-notebook')}</label>
                <input id="fn-link-cat" className="fn-input" type="text" list="fn-link-cats" value={category} onChange={(e) => setCategory(e.target.value)} />
                <datalist id="fn-link-cats">{categories.map(c => <option key={c} value={c} />)}</datalist>
            </div>
            <div className="fn-form-actions">
                {onDelete && <button type="button" className="fn-btn fn-btn-danger" onClick={onDelete}>{__('Delete', 'family-notebook')}</button>}
                <button type="button" className="fn-btn" onClick={onCancel}>{__('Cancel', 'family-notebook')}</button>
                <button type="submit" className="fn-btn fn-btn-primary">{link ? __('Save', 'family-notebook') : __('Add Link', 'family-notebook')}</button>
            </div>
        </form>
    );
};

const copyText = (text) => {
    if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(text);
    const ta = document.createElement('textarea');
    ta.value = text;
    ta.setAttribute('readonly', '');
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); } finally { document.body.removeChild(ta); }
    return Promise.resolve();
};

const LinksBlock = ({ block, updateBlock, isEditMode, canEdit = true }) => {
    const isMobile = useIsMobile();
    const items = Array.isArray(block.items) ? block.items : [];
    const [editing, setEditing] = useState(null); // null | 'new' | link id
    const [copied, setCopied] = useState(null);

    const categories = [...new Set([
        ...items.map(i => (i.category || '').trim()),
        ...(Array.isArray(block.categoryHints) ? block.categoryHints : []),
    ].filter(Boolean))].sort((a, b) => a.localeCompare(b));

    const save = (newItems) => updateBlock(block.id, { items: newItems });

    const handleSave = (data) => {
        if (editing === 'new') {
            const me = config().currentUser || {};
            save([...items, { id: newId('link'), ...data, pinned: false, addedBy: me.id || 0, addedAt: new Date().toISOString().slice(0, 10) }]);
        } else {
            save(items.map(i => i.id === editing ? { ...i, ...data } : i));
        }
        setEditing(null);
    };

    const handleDelete = (id) => {
        const link = items.find(i => i.id === id);
        if (!window.confirm(sprintf(__('Delete the link "%s"?', 'family-notebook'), link ? link.title || link.url : ''))) return;
        save(items.filter(i => i.id !== id));
        setEditing(null);
    };

    const togglePin = (id) => save(items.map(i => i.id === id ? { ...i, pinned: !i.pinned } : i));

    const handleCopy = (link) => copyText(link.url).then(() => {
        setCopied(link.id);
        setTimeout(() => setCopied(c => (c === link.id ? null : c)), 1500);
    }).catch(() => window.prompt(__('Copy this link:', 'family-notebook'), link.url));

    // Group by category; pinned links first within each group, then by title.
    const groups = {};
    items.forEach(i => {
        const cat = (i.category || '').trim();
        (groups[cat] = groups[cat] || []).push(i);
    });
    const groupNames = Object.keys(groups).sort((a, b) => (a === '' ? -1 : b === '' ? 1 : a.localeCompare(b)));
    groupNames.forEach(g => groups[g].sort((a, b) => (b.pinned ? 1 : 0) - (a.pinned ? 1 : 0)));

    const editingLink = editing && editing !== 'new' ? items.find(i => i.id === editing) : null;
    const heading = (block.title || '').trim() || __('Links', 'family-notebook');

    return (
        <div className="fn-org-block fn-links-block">
            {isEditMode && canEdit ? (
                <input className="fn-org-title-input" type="text" value={block.title || ''} onChange={(e) => updateBlock(block.id, { title: e.target.value })}
                    placeholder={__('Links', 'family-notebook')} aria-label={__('Block title', 'family-notebook')} />
            ) : (
                <h4 className="fn-org-title">{heading}</h4>
            )}

            {items.length === 0 && (
                <p className="fn-org-empty">{canEdit ? __('No links yet. Add sites you visit often, like the school portal or a bill account.', 'family-notebook') : __('No links yet.', 'family-notebook')}</p>
            )}

            {groupNames.map(cat => (
                <div key={`cat-${cat}`} className="fn-org-group">
                    {cat && <div className="fn-org-group-head">{cat}</div>}
                    <ul className="fn-org-list">
                        {groups[cat].map(link => {
                            const domain = domainOf(link.url);
                            const safe = normalizeUrl(link.url);
                            const actions = [
                                { label: copied === link.id ? __('Copied', 'family-notebook') : __('Copy Link', 'family-notebook'), icon: '📋', onClick: () => handleCopy(link) },
                                { label: __('Edit', 'family-notebook'), icon: '✎', onClick: () => setEditing(link.id), hidden: !canEdit },
                                { label: link.pinned ? __('Unpin', 'family-notebook') : __('Pin to Top', 'family-notebook'), icon: '📌', onClick: () => togglePin(link.id), hidden: !canEdit },
                                { label: __('Delete', 'family-notebook'), icon: '🗑️', onClick: () => handleDelete(link.id), danger: true, hidden: !canEdit },
                            ];
                            return (
                                <li key={link.id} className="fn-org-row">
                                    <span className="fn-link-tile" style={{ background: tileColor(domain || link.title || '?') }} aria-hidden="true">
                                        {(link.title || domain || '?').trim().charAt(0).toUpperCase()}
                                    </span>
                                    <span className="fn-org-main">
                                        {safe ? (
                                            <a className="fn-org-name" href={safe} target="_blank" rel="noopener noreferrer nofollow">{link.title || domain}</a>
                                        ) : (
                                            <span className="fn-org-name">{link.title || link.url}</span>
                                        )}
                                        <span className="fn-org-meta">
                                            {link.pinned && <span className="fn-pin" title={__('Pinned', 'family-notebook')}>📌 </span>}
                                            {domain}{link.note ? ` · ${link.note}` : ''}
                                        </span>
                                    </span>
                                    <ActionMenu items={actions} isMobile={isMobile} label={__('Link actions', 'family-notebook')} title={link.title || domain} />
                                </li>
                            );
                        })}
                    </ul>
                </div>
            ))}

            {canEdit && (
                <button type="button" className="fn-org-add fn-hide-print" onClick={() => setEditing('new')}>+ {__('Add Link', 'family-notebook')}</button>
            )}

            {editing && (editing === 'new' || editingLink) && (
                <Sheet title={editing === 'new' ? __('Add Link', 'family-notebook') : __('Edit Link', 'family-notebook')} onClose={() => setEditing(null)}>
                    <LinkForm link={editingLink} categories={categories} onSave={handleSave} onCancel={() => setEditing(null)}
                        onDelete={editingLink ? () => handleDelete(editingLink.id) : null} />
                </Sheet>
            )}
        </div>
    );
};

export default LinksBlock;
