/**
 * Contacts block: a babysitter sheet, doctors, school, neighbours. Each contact
 * has one-tap Call, Text, Email and Map buttons. People who can edit the note can
 * add, edit, reorder and delete contacts while viewing it.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { Sheet, ActionMenu, useIsMobile } from '../components/ui';
import { newId } from './lists';

/** Digits and dial characters only, for tel: and sms: links. */
export const dialable = (phone) => String(phone || '').replace(/[^0-9+*#,;]/g, '');
const isEmail = (v) => /^[^\s@<>"]+@[^\s@<>"]+\.[^\s@<>"]+$/.test(v);
export const mapsUrl = (address) => `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(address)}`;

const FIELDS = ['name', 'role', 'phone', 'email', 'address', 'note'];

const ContactForm = ({ contact, onSave, onCancel, onDelete }) => {
    const [v, setV] = useState(() => FIELDS.reduce((acc, f) => ({ ...acc, [f]: (contact && contact[f]) || '' }), {}));
    const [error, setError] = useState('');
    const set = (f) => (e) => { setV({ ...v, [f]: e.target.value }); setError(''); };

    const submit = (e) => {
        e.preventDefault();
        const out = FIELDS.reduce((acc, f) => ({ ...acc, [f]: v[f].trim() }), {});
        if (!out.name && !out.phone && !out.email) { setError(__('Add at least a name, a phone number or an email address.', 'family-notebook')); return; }
        if (out.email && !isEmail(out.email)) { setError(__('That email address does not look right.', 'family-notebook')); return; }
        onSave(out);
    };

    const field = (f, label, props = {}) => (
        <div className="fn-field">
            <label className="fn-label" htmlFor={`fn-contact-${f}`}>{label}</label>
            <input id={`fn-contact-${f}`} className="fn-input" type="text" value={v[f]} onChange={set(f)} {...props} />
        </div>
    );

    return (
        <form className="fn-form" onSubmit={submit}>
            {field('name', __('Name', 'family-notebook'), { autoFocus: !contact, placeholder: __('e.g. Dr. Patel', 'family-notebook') })}
            {field('role', __('Who they are (optional)', 'family-notebook'), { placeholder: __('e.g. Pediatrician, Neighbour, Grandma', 'family-notebook') })}
            {field('phone', __('Phone', 'family-notebook'), { type: 'tel', inputMode: 'tel', autoComplete: 'off' })}
            {field('email', __('Email', 'family-notebook'), { type: 'email', inputMode: 'email', autoCapitalize: 'off', autoComplete: 'off', spellCheck: 'false' })}
            {field('address', __('Address (optional)', 'family-notebook'))}
            {field('note', __('Note (optional)', 'family-notebook'), { placeholder: __('e.g. Call after 6 pm, gate code 1234', 'family-notebook') })}
            {error && <span className="fn-field-error" role="alert">{error}</span>}
            <div className="fn-form-actions">
                {onDelete && <button type="button" className="fn-btn fn-btn-danger" onClick={onDelete}>{__('Delete', 'family-notebook')}</button>}
                <button type="button" className="fn-btn" onClick={onCancel}>{__('Cancel', 'family-notebook')}</button>
                <button type="submit" className="fn-btn fn-btn-primary">{contact ? __('Save', 'family-notebook') : __('Add Contact', 'family-notebook')}</button>
            </div>
        </form>
    );
};

const ContactsBlock = ({ block, updateBlock, isEditMode, canEdit = true }) => {
    const isMobile = useIsMobile();
    const items = Array.isArray(block.items) ? block.items : [];
    const [editing, setEditing] = useState(null); // null | 'new' | contact id

    const save = (newItems) => updateBlock(block.id, { items: newItems });

    const handleSave = (data) => {
        if (editing === 'new') save([...items, { id: newId('contact'), ...data }]);
        else save(items.map(c => c.id === editing ? { ...c, ...data } : c));
        setEditing(null);
    };

    const handleDelete = (id) => {
        const c = items.find(i => i.id === id);
        if (!window.confirm(sprintf(__('Delete the contact "%s"?', 'family-notebook'), c ? c.name || c.phone || c.email : ''))) return;
        save(items.filter(i => i.id !== id));
        setEditing(null);
    };

    const move = (index, delta) => {
        const to = index + delta;
        if (to < 0 || to >= items.length) return;
        const next = [...items];
        [next[index], next[to]] = [next[to], next[index]];
        save(next);
    };

    const editingContact = editing && editing !== 'new' ? items.find(i => i.id === editing) : null;
    const heading = (block.title || '').trim() || __('Contacts', 'family-notebook');

    return (
        <div className="fn-org-block fn-contacts-block">
            {isEditMode && canEdit ? (
                <input className="fn-org-title-input" type="text" value={block.title || ''} onChange={(e) => updateBlock(block.id, { title: e.target.value })}
                    placeholder={__('Contacts', 'family-notebook')} aria-label={__('Block title', 'family-notebook')} />
            ) : (
                <h4 className="fn-org-title">{heading}</h4>
            )}

            {items.length === 0 && (
                <p className="fn-org-empty">{canEdit ? __('No contacts yet. Add the people your family calls: doctors, school, sitters, neighbours.', 'family-notebook') : __('No contacts yet.', 'family-notebook')}</p>
            )}

            <ul className="fn-org-list fn-contact-list">
                {items.map((c, index) => {
                    const tel = dialable(c.phone);
                    const actions = [
                        { label: __('Edit', 'family-notebook'), icon: '✎', onClick: () => setEditing(c.id) },
                        { label: __('Move Up', 'family-notebook'), icon: '↑', onClick: () => move(index, -1), hidden: index === 0 },
                        { label: __('Move Down', 'family-notebook'), icon: '↓', onClick: () => move(index, 1), hidden: index === items.length - 1 },
                        { label: __('Delete', 'family-notebook'), icon: '🗑️', onClick: () => handleDelete(c.id), danger: true },
                    ];
                    return (
                        <li key={c.id} className="fn-contact">
                            <div className="fn-contact-head">
                                <span className="fn-org-main">
                                    <span className="fn-org-name">{c.name || c.phone || c.email}</span>
                                    {c.role && <span className="fn-org-meta">{c.role}</span>}
                                </span>
                                {canEdit && <ActionMenu items={actions} isMobile={isMobile} label={__('Contact actions', 'family-notebook')} title={c.name || ''} />}
                            </div>
                            <div className="fn-contact-details">
                                {c.phone && <span>{c.phone}</span>}
                                {c.email && <span>{c.email}</span>}
                                {c.address && <span>{c.address}</span>}
                                {c.note && <span className="fn-contact-note">{c.note}</span>}
                            </div>
                            <div className="fn-contact-actions fn-hide-print">
                                {tel && <a className="fn-chip-btn" href={`tel:${tel}`}>📞 {__('Call', 'family-notebook')}</a>}
                                {tel && <a className="fn-chip-btn" href={`sms:${tel}`}>💬 {__('Text', 'family-notebook')}</a>}
                                {c.email && isEmail(c.email) && <a className="fn-chip-btn" href={`mailto:${c.email}`}>✉️ {__('Email', 'family-notebook')}</a>}
                                {c.address && <a className="fn-chip-btn" href={mapsUrl(c.address)} target="_blank" rel="noopener noreferrer">📍 {__('Map', 'family-notebook')}</a>}
                            </div>
                        </li>
                    );
                })}
            </ul>

            {canEdit && (
                <button type="button" className="fn-org-add fn-hide-print" onClick={() => setEditing('new')}>+ {__('Add Contact', 'family-notebook')}</button>
            )}

            {editing && (editing === 'new' || editingContact) && (
                <Sheet title={editing === 'new' ? __('Add Contact', 'family-notebook') : __('Edit Contact', 'family-notebook')} onClose={() => setEditing(null)}>
                    <ContactForm contact={editingContact} onSave={handleSave} onCancel={() => setEditing(null)}
                        onDelete={editingContact ? () => handleDelete(editingContact.id) : null} />
                </Sheet>
            )}
        </div>
    );
};

export default ContactsBlock;
