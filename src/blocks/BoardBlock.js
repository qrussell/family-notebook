/**
 * Board block: To do / Doing / Done for projects or chores. Cards can have a
 * person and a due date; due cards outside the last column show in Upcoming.
 * People who can edit the note add, edit and move cards while viewing it.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useState, useEffect } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { Sheet, ActionMenu, useIsMobile } from '../components/ui';
import { newId } from './lists';
import { daysUntil } from './DatesBlock';

const shortDate = (day) => {
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(day || '');
    return m ? new Date(+m[1], +m[2] - 1, +m[3]).toLocaleDateString(undefined, { month: 'short', day: 'numeric' }) : '';
};

export const defaultBoardColumns = () => [
    { id: newId('col'), name: __('To do', 'family-notebook') },
    { id: newId('col'), name: __('Doing', 'family-notebook') },
    { id: newId('col'), name: __('Done', 'family-notebook') },
];

// Workspace members, fetched once per workspace for the person picker.
const memberCache = {};
const useMembers = (workspaceId) => {
    const [members, setMembers] = useState(memberCache[workspaceId] || []);
    useEffect(() => {
        if (!workspaceId || memberCache[workspaceId]) return;
        apiFetch({ path: `/family-notebook/v1/workspaces/${workspaceId}/card` })
            .then((c) => { memberCache[workspaceId] = c.members || []; setMembers(memberCache[workspaceId]); })
            .catch(() => {});
    }, [workspaceId]);
    return members;
};

const CardForm = ({ card, defaultCol, columns, members, onSave, onCancel, onDelete }) => {
    const [v, setV] = useState({ text: card ? card.text || '' : '', note: card ? card.note || '' : '', col: card ? card.col : defaultCol || (columns[0] && columns[0].id), assignee: card ? card.assignee || 0 : 0, due: card ? card.due || '' : '' });
    const set = (k) => (e) => setV({ ...v, [k]: k === 'assignee' ? Number(e.target.value) : e.target.value });
    return (
        <form className="fn-form" onSubmit={(e) => { e.preventDefault(); if (!v.text.trim()) return; onSave({ ...v, text: v.text.trim(), note: v.note.trim() }); }}>
            <div className="fn-field">
                <label className="fn-label" htmlFor="fn-card-text">{__('Card', 'family-notebook')}</label>
                <input id="fn-card-text" className="fn-input" type="text" value={v.text} maxLength={300} onChange={set('text')} autoFocus required placeholder={__('e.g. Paint the fence', 'family-notebook')} />
            </div>
            <div className="fn-field">
                <label className="fn-label" htmlFor="fn-card-col">{__('Column', 'family-notebook')}</label>
                <select id="fn-card-col" className="fn-input" value={v.col} onChange={set('col')}>
                    {columns.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
                </select>
            </div>
            <div className="fn-field">
                <label className="fn-label" htmlFor="fn-card-who">{__('Who (optional)', 'family-notebook')}</label>
                <select id="fn-card-who" className="fn-input" value={v.assignee} onChange={set('assignee')}>
                    <option value={0}>{__('Anyone', 'family-notebook')}</option>
                    {members.map(m => <option key={m.id} value={m.id}>{m.name}</option>)}
                </select>
            </div>
            <div className="fn-field">
                <label className="fn-label" htmlFor="fn-card-due">{__('Due (optional)', 'family-notebook')}</label>
                <input id="fn-card-due" className="fn-input" type="date" value={v.due} onChange={set('due')} />
            </div>
            <div className="fn-field">
                <label className="fn-label" htmlFor="fn-card-note">{__('Note (optional)', 'family-notebook')}</label>
                <input id="fn-card-note" className="fn-input" type="text" value={v.note} maxLength={500} onChange={set('note')} />
            </div>
            <div className="fn-form-actions">
                {onDelete && <button type="button" className="fn-btn fn-btn-danger" onClick={onDelete}>{__('Delete', 'family-notebook')}</button>}
                <button type="button" className="fn-btn" onClick={onCancel}>{__('Cancel', 'family-notebook')}</button>
                <button type="submit" className="fn-btn fn-btn-primary">{card ? __('Save', 'family-notebook') : __('Add Card', 'family-notebook')}</button>
            </div>
        </form>
    );
};

const BoardBlock = ({ block, updateBlock, isEditMode, canEdit = true, workspaceId }) => {
    const isMobile = useIsMobile();
    const columns = Array.isArray(block.columns) && block.columns.length ? block.columns : [];
    const items = Array.isArray(block.items) ? block.items : [];
    const members = useMembers(workspaceId);
    const [editing, setEditing] = useState(null); // null | { new: colId } | card id
    const [renaming, setRenaming] = useState(null);
    const lastCol = columns.length ? columns[columns.length - 1].id : null;

    const save = (patch) => updateBlock(block.id, patch);
    const colOf = (card) => (columns.some(c => c.id === card.col) ? card.col : columns[0] && columns[0].id);
    const nameOf = (id) => { const m = members.find(x => Number(x.id) === Number(id)); return m ? m.name : ''; };

    const moveTo = (cardId, colId) => {
        // Moved cards go to the end of their new column.
        const card = items.find(i => i.id === cardId);
        if (!card) return;
        save({ items: [...items.filter(i => i.id !== cardId), { ...card, col: colId }] });
    };
    const shift = (cardId, delta) => {
        const card = items.find(i => i.id === cardId);
        const same = items.filter(i => colOf(i) === colOf(card));
        const at = same.findIndex(i => i.id === cardId);
        const other = same[at + delta];
        if (!other) return;
        const next = [...items];
        const a = next.findIndex(i => i.id === cardId), b = next.findIndex(i => i.id === other.id);
        [next[a], next[b]] = [next[b], next[a]];
        save({ items: next });
    };
    const handleSave = (data) => {
        if (editing && editing.new !== undefined) save({ items: [...items, { id: newId('card'), ...data }] });
        else save({ items: items.map(i => i.id === editing ? { ...i, ...data } : i) });
        setEditing(null);
    };
    const handleDelete = (id) => {
        const c = items.find(i => i.id === id);
        if (!window.confirm(sprintf(__('Delete the card "%s"?', 'family-notebook'), c ? c.text : ''))) return;
        save({ items: items.filter(i => i.id !== id) });
        setEditing(null);
    };
    const addColumn = () => save({ columns: [...columns, { id: newId('col'), name: __('New column', 'family-notebook') }] });
    const renameColumn = (id, name) => save({ columns: columns.map(c => c.id === id ? { ...c, name } : c) });
    const deleteColumn = (id) => {
        if (columns.length <= 1) return;
        const target = columns.find(c => c.id !== id).id;
        const n = items.filter(i => colOf(i) === id).length;
        if (n && !window.confirm(sprintf(__('Delete this column? Its %d cards move to the first column.', 'family-notebook'), n))) return;
        save({ columns: columns.filter(c => c.id !== id), items: items.map(i => colOf(i) === id ? { ...i, col: target } : i) });
    };

    const editingCard = editing && editing.new === undefined ? items.find(i => i.id === editing) : null;
    const heading = (block.title || '').trim() || __('Board', 'family-notebook');

    return (
        <div className="fn-org-block fn-board-block">
            {isEditMode && canEdit ? (
                <input className="fn-org-title-input" type="text" value={block.title || ''} onChange={(e) => save({ title: e.target.value })}
                    placeholder={__('Board', 'family-notebook')} aria-label={__('Block title', 'family-notebook')} />
            ) : (
                <h4 className="fn-org-title">{heading}</h4>
            )}
            <div className="fn-board">
                {columns.map((col, ci) => {
                    const cards = items.filter(i => colOf(i) === col.id);
                    const colActions = [
                        { label: __('Rename Column', 'family-notebook'), icon: '✎', onClick: () => setRenaming(col.id) },
                        { label: __('Move Left', 'family-notebook'), icon: '←', onClick: () => { const n = [...columns]; [n[ci - 1], n[ci]] = [n[ci], n[ci - 1]]; save({ columns: n }); }, hidden: ci === 0 },
                        { label: __('Move Right', 'family-notebook'), icon: '→', onClick: () => { const n = [...columns]; [n[ci + 1], n[ci]] = [n[ci], n[ci + 1]]; save({ columns: n }); }, hidden: ci === columns.length - 1 },
                        { label: __('Delete Column', 'family-notebook'), icon: '🗑️', onClick: () => deleteColumn(col.id), danger: true, hidden: columns.length <= 1 },
                    ];
                    return (
                        <section key={col.id} className={`fn-board-col ${col.id === lastCol ? 'is-last' : ''}`} aria-label={col.name}>
                            <header className="fn-board-col-head">
                                {renaming === col.id ? (
                                    <input className="fn-input fn-board-rename" type="text" defaultValue={col.name} autoFocus maxLength={40} aria-label={__('Column name', 'family-notebook')}
                                        onBlur={(e) => { renameColumn(col.id, e.target.value.trim() || col.name); setRenaming(null); }}
                                        onKeyDown={(e) => { if (e.key === 'Enter') e.currentTarget.blur(); if (e.key === 'Escape') setRenaming(null); }} />
                                ) : (
                                    <h5>{col.name} <span className="fn-count">{cards.length}</span></h5>
                                )}
                                {canEdit && <ActionMenu items={colActions} isMobile={isMobile} buttonClass="fn-icon-btn fn-th-menu" label={sprintf(__('Column %s actions', 'family-notebook'), col.name)} title={col.name} />}
                            </header>
                            <ul className="fn-board-cards">
                                {cards.map((card, idx) => {
                                    const dueIn = card.due ? daysUntil(card.due) : null;
                                    const nextCol = columns[ci + 1];
                                    const actions = [
                                        { label: __('Edit', 'family-notebook'), icon: '✎', onClick: () => setEditing(card.id) },
                                        ...columns.filter(c => c.id !== col.id).map(c => ({ label: sprintf(__('Move to %s', 'family-notebook'), c.name), icon: '➡️', onClick: () => moveTo(card.id, c.id) })),
                                        { label: __('Move Up', 'family-notebook'), icon: '↑', onClick: () => shift(card.id, -1), hidden: idx === 0 },
                                        { label: __('Move Down', 'family-notebook'), icon: '↓', onClick: () => shift(card.id, 1), hidden: idx === cards.length - 1 },
                                        { label: __('Delete', 'family-notebook'), icon: '🗑️', onClick: () => handleDelete(card.id), danger: true },
                                    ];
                                    return (
                                        <li key={card.id} className="fn-board-card">
                                            <div className="fn-board-card-top">
                                                <span className="fn-board-card-text">{card.text}</span>
                                                {canEdit && <ActionMenu items={actions} isMobile={isMobile} buttonClass="fn-icon-btn fn-th-menu" label={__('Card actions', 'family-notebook')} title={card.text} />}
                                            </div>
                                            {card.note && <p className="fn-board-card-note">{card.note}</p>}
                                            {(card.assignee > 0 || card.due) && (
                                                <div className="fn-board-card-meta">
                                                    {card.assignee > 0 && nameOf(card.assignee) && <span className="fn-member-chip">{nameOf(card.assignee)}</span>}
                                                    {card.due && <span className={`fn-board-due ${col.id !== lastCol && dueIn !== null && dueIn < 0 ? 'is-late' : ''}`}>📅 {shortDate(card.due)}</span>}
                                                </div>
                                            )}
                                            {canEdit && nextCol && (
                                                <button type="button" className="fn-board-next fn-hide-print" onClick={() => moveTo(card.id, nextCol.id)} title={sprintf(__('Move to %s', 'family-notebook'), nextCol.name)}>
                                                    {sprintf(__('%s →', 'family-notebook'), nextCol.name)}
                                                </button>
                                            )}
                                        </li>
                                    );
                                })}
                            </ul>
                            {canEdit && <button type="button" className="fn-org-add fn-hide-print" onClick={() => setEditing({ new: col.id })}>+ {__('Add Card', 'family-notebook')}</button>}
                        </section>
                    );
                })}
                {canEdit && isEditMode && (
                    <button type="button" className="fn-board-addcol fn-hide-print" onClick={addColumn}>+ {__('Column', 'family-notebook')}</button>
                )}
            </div>

            {editing && (editing.new !== undefined || editingCard) && (
                <Sheet title={editingCard ? __('Edit Card', 'family-notebook') : __('Add Card', 'family-notebook')} onClose={() => setEditing(null)}>
                    <CardForm card={editingCard} defaultCol={editing.new} columns={columns} members={members}
                        onSave={handleSave} onCancel={() => setEditing(null)} onDelete={editingCard ? () => handleDelete(editingCard.id) : null} />
                </Sheet>
            )}
        </div>
    );
};

export default BoardBlock;
