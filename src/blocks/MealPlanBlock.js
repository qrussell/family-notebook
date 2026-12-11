/**
 * Meal plan block: a week of meals. Each meal is free text or a link to a
 * recipe note; "Add ingredients to a list" collects the ingredients of the
 * linked recipes into a checklist note, like Recipe's own "Send to".
 */
import { __, sprintf } from '@wordpress/i18n';
import { useState, useEffect } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { Sheet } from '../components/ui';
import { navigate } from '../nav';
import { newId } from './lists';

export const MEALS = () => [
    { id: 'breakfast', label: __('Breakfast', 'family-notebook') },
    { id: 'lunch', label: __('Lunch', 'family-notebook') },
    { id: 'dinner', label: __('Dinner', 'family-notebook') },
    { id: 'snack', label: __('Snack', 'family-notebook') },
];

// Weekdays use JavaScript's numbering (0 = Sunday) so a plan reads the same
// whatever day the site's week starts on.
const weekdayName = (d) => new Date(2023, 0, 1 + d).toLocaleDateString(undefined, { weekday: 'long' });
const startOfWeek = () => Number((window.famnbAppConfig || {}).startOfWeek || 0) % 7;
const weekOrder = () => { const s = startOfWeek(); return [0, 1, 2, 3, 4, 5, 6].map(i => (s + i) % 7); };

const notesCache = {};
const useWorkspaceNotes = (workspaceId, enabled) => {
    const [notes, setNotes] = useState(notesCache[workspaceId] || null);
    useEffect(() => {
        if (!enabled || !workspaceId || notesCache[workspaceId]) return;
        apiFetch({ path: `/family-notebook/v1/notes?workspace_id=${workspaceId}` })
            .then((list) => { notesCache[workspaceId] = list; setNotes(list); })
            .catch(() => setNotes([]));
    }, [workspaceId, enabled]);
    return notes;
};

const MealForm = ({ meal, dayLabel, mealLabel, notes, onSave, onCancel, onClear }) => {
    const [text, setText] = useState(meal ? meal.text || '' : '');
    const [noteId, setNoteId] = useState(meal && meal.noteId ? String(meal.noteId) : '');
    const folders = (notes || []).filter(n => Number(n.parent_id) === 0);
    const pick = (id) => {
        setNoteId(id);
        const n = (notes || []).find(x => String(x.id) === id);
        if (n && (!text.trim() || (meal && meal.noteId && text === meal.text))) setText(n.title);
    };
    return (
        <form className="fn-form" onSubmit={(e) => { e.preventDefault(); onSave({ text: text.trim(), noteId: noteId ? Number(noteId) : 0 }); }}>
            <p className="fn-search-note">{sprintf(__('%1$s, %2$s', 'family-notebook'), dayLabel, mealLabel)}</p>
            <div className="fn-field">
                <label className="fn-label" htmlFor="fn-meal-text">{__('Meal', 'family-notebook')}</label>
                <input id="fn-meal-text" className="fn-input" type="text" value={text} maxLength={200} onChange={(e) => setText(e.target.value)} autoFocus placeholder={__('e.g. Tacos, Leftovers, Eat out', 'family-notebook')} />
            </div>
            <div className="fn-field">
                <label className="fn-label" htmlFor="fn-meal-note">{__('Recipe note (optional)', 'family-notebook')}</label>
                <select id="fn-meal-note" className="fn-input" value={noteId} onChange={(e) => pick(e.target.value)} disabled={!notes}>
                    <option value="">{notes ? __('No recipe', 'family-notebook') : __('Loading notes…', 'family-notebook')}</option>
                    {folders.map(f => (
                        <optgroup key={f.id} label={f.title}>
                            {(notes || []).filter(n => Number(n.parent_id) === Number(f.id)).map(n => <option key={n.id} value={String(n.id)}>{n.title}</option>)}
                        </optgroup>
                    ))}
                </select>
            </div>
            <div className="fn-form-actions">
                {onClear && <button type="button" className="fn-btn fn-btn-danger" onClick={onClear}>{__('Clear', 'family-notebook')}</button>}
                <button type="button" className="fn-btn" onClick={onCancel}>{__('Cancel', 'family-notebook')}</button>
                <button type="submit" className="fn-btn fn-btn-primary">{__('Save', 'family-notebook')}</button>
            </div>
        </form>
    );
};

/** Ingredients still to buy from the recipe blocks of these notes. */
const collectIngredients = async (noteIds) => {
    const out = [];
    for (const id of noteIds) {
        try {
            const n = await apiFetch({ path: `/family-notebook/v1/notes/${id}` });
            const c = n.content || [];
            const tabs = c.tabs ? c.tabs : [{ blocks: Array.isArray(c) ? c : [] }];
            tabs.forEach(t => (t.blocks || []).forEach(b => {
                if (b.type !== 'recipe-prep') return;
                (b.ingredients || []).forEach(ing => {
                    if ((ing.text || '').trim() && !ing.completed) out.push({ text: `${ing.qty ? `${ing.qty} ` : ''}${ing.text} [${n.title}]`, category: ing.category || '' });
                });
            }));
        } catch (e) { /* a deleted or unreadable recipe is skipped */ }
    }
    return out;
};

/** Append items to the first checklist of a note (or a new one), with a retry on a concurrent edit. */
const appendToList = (noteId, items, retries = 1) => apiFetch({ path: `/family-notebook/v1/notes/${noteId}` }).then((target) => {
    const c = target.content || [];
    let tabs = c.tabs ? c.tabs : (Array.isArray(c) ? [{ id: 'tab_1', title: __('Page 1', 'family-notebook'), blocks: c }] : []);
    const add = items.map(i => ({ id: newId('item'), text: i.text, category: i.category, completed: false }));
    let done = false;
    tabs = tabs.map(t => {
        if (done) return t;
        const blocks = [...(t.blocks || [])];
        const at = blocks.findIndex(b => b.type === 'checklist');
        if (at === -1) return t;
        blocks[at] = { ...blocks[at], items: [...(blocks[at].items || []), ...add] };
        done = true;
        return { ...t, blocks };
    });
    if (!done) {
        if (!tabs.length) tabs = [{ id: newId('tab'), title: __('Page 1', 'family-notebook'), blocks: [] }];
        tabs[0] = { ...tabs[0], blocks: [...(tabs[0].blocks || []), { id: newId('blk'), type: 'checklist', items: add }] };
    }
    return apiFetch({ path: `/family-notebook/v1/notes/${noteId}`, method: 'PUT', data: { content: { tabs }, last_modified: target.last_modified } });
}).catch((err) => {
    if (retries > 0 && (err.code === 'conflict' || err.status === 409)) return appendToList(noteId, items, retries - 1);
    throw err;
});

const MealPlanBlock = ({ block, updateBlock, isEditMode, canEdit = true, workspaceId, noteId }) => {
    const items = Array.isArray(block.items) ? block.items : [];
    const shownMeals = MEALS().filter(m => (Array.isArray(block.meals) && block.meals.length ? block.meals : ['dinner']).includes(m.id));
    const [editing, setEditing] = useState(null); // { day, meal }
    const [sending, setSending] = useState(false);
    const [target, setTarget] = useState('');
    const [status, setStatus] = useState('');
    const notes = useWorkspaceNotes(workspaceId, !!editing || sending);
    const today = new Date().getDay();

    const save = (patch) => updateBlock(block.id, patch);
    const find = (day, meal) => items.find(i => Number(i.day) === day && i.meal === meal);
    const setMeal = (day, meal, data) => {
        const rest = items.filter(i => !(Number(i.day) === day && i.meal === meal));
        save({ items: data && (data.text || data.noteId) ? [...rest, { id: (find(day, meal) || {}).id || newId('meal'), day, meal, ...data }] : rest });
        setEditing(null);
    };
    const toggleMeal = (id) => {
        const list = shownMeals.map(m => m.id);
        const next = list.includes(id) ? list.filter(x => x !== id) : [...list, id];
        save({ meals: MEALS().map(m => m.id).filter(x => next.includes(x)) });
    };
    const openNote = (id) => {
        const n = (notesCache[workspaceId] || []).find(x => Number(x.id) === Number(id));
        if (n) { navigate({ ws: String(workspaceId), folder: Number(n.parent_id), note: Number(id) }); return; }
        apiFetch({ path: `/family-notebook/v1/notes?workspace_id=${workspaceId}` }).then((list) => {
            notesCache[workspaceId] = list;
            const m = list.find(x => Number(x.id) === Number(id));
            if (m) navigate({ ws: String(workspaceId), folder: Number(m.parent_id), note: Number(id) });
        }).catch(() => {});
    };
    const linked = [...new Set(items.filter(i => i.noteId).map(i => Number(i.noteId)))];
    const sendIngredients = async () => {
        if (!target) return;
        setStatus(__('Collecting ingredients…', 'family-notebook'));
        try {
            const ings = await collectIngredients(linked);
            if (!ings.length) { setStatus(__('The linked recipes have no ingredients left to buy.', 'family-notebook')); return; }
            await appendToList(Number(target), ings);
            setStatus(sprintf(__('Added %d ingredients to the list.', 'family-notebook'), ings.length));
            setTimeout(() => { setSending(false); setStatus(''); }, 1500);
        } catch (err) {
            setStatus((err && err.message) || __('Could not add the ingredients.', 'family-notebook'));
        }
    };

    const heading = (block.title || '').trim() || __('Meal Plan', 'family-notebook');
    const editingMeal = editing ? find(editing.day, editing.meal) : null;

    return (
        <div className="fn-org-block fn-meal-block">
            {isEditMode && canEdit ? (
                <>
                    <input className="fn-org-title-input" type="text" value={block.title || ''} onChange={(e) => save({ title: e.target.value })}
                        placeholder={__('Meal Plan', 'family-notebook')} aria-label={__('Block title', 'family-notebook')} />
                    <div className="fn-meal-toggles" role="group" aria-label={__('Meals to plan', 'family-notebook')}>
                        {MEALS().map(m => (
                            <label key={m.id} className="fn-pin-opt">
                                <input type="checkbox" checked={shownMeals.some(x => x.id === m.id)} disabled={shownMeals.length === 1 && shownMeals[0].id === m.id} onChange={() => toggleMeal(m.id)} />
                                <span>{m.label}</span>
                            </label>
                        ))}
                    </div>
                </>
            ) : (
                <h4 className="fn-org-title">{heading}</h4>
            )}
            <div className="fn-meal-week">
                {weekOrder().map(day => (
                    <div key={day} className={`fn-meal-day ${day === today ? 'is-today' : ''}`}>
                        <div className="fn-meal-dayname">{weekdayName(day)}{day === today && <span className="fn-meal-today">{__('Today', 'family-notebook')}</span>}</div>
                        <div className="fn-meal-slots">
                            {shownMeals.map(m => {
                                const it = find(day, m.id);
                                const label = shownMeals.length > 1 ? <span className="fn-meal-kind">{m.label}</span> : null;
                                if (!it) {
                                    return canEdit
                                        ? <button key={m.id} type="button" className="fn-meal-slot is-empty" onClick={() => setEditing({ day, meal: m.id })}>{label}<span>+ {__('Plan', 'family-notebook')}</span></button>
                                        : <div key={m.id} className="fn-meal-slot is-empty">{label}<span>—</span></div>;
                                }
                                return (
                                    <div key={m.id} className="fn-meal-slot">
                                        {label}
                                        {canEdit
                                            ? <button type="button" className="fn-meal-text" onClick={() => setEditing({ day, meal: m.id })}>{it.text || '…'}</button>
                                            : <span className="fn-meal-text">{it.text}</span>}
                                        {it.noteId > 0 && <button type="button" className="fn-meal-recipe" onClick={() => openNote(it.noteId)} title={__('Open recipe', 'family-notebook')}>📖 {__('Recipe', 'family-notebook')}</button>}
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                ))}
            </div>

            {canEdit && (
                <div className="fn-org-add-row fn-hide-print">
                    {linked.length > 0 && <button type="button" className="fn-org-add" onClick={() => { setSending(true); setStatus(''); }}>🛒 {__('Add ingredients to a list', 'family-notebook')}</button>}
                    {items.length > 0 && <button type="button" className="fn-org-add" onClick={() => { if (window.confirm(__('Clear the whole week?', 'family-notebook'))) save({ items: [] }); }}>{__('Clear week', 'family-notebook')}</button>}
                </div>
            )}

            {editing && (
                <Sheet title={editingMeal ? __('Edit Meal', 'family-notebook') : __('Plan a Meal', 'family-notebook')} onClose={() => setEditing(null)}>
                    <MealForm meal={editingMeal} notes={notes} dayLabel={weekdayName(editing.day)} mealLabel={(MEALS().find(m => m.id === editing.meal) || {}).label}
                        onSave={(data) => setMeal(editing.day, editing.meal, data)} onCancel={() => setEditing(null)}
                        onClear={editingMeal ? () => setMeal(editing.day, editing.meal, null) : null} />
                </Sheet>
            )}
            {sending && (
                <Sheet title={__('Add Ingredients to a List', 'family-notebook')} onClose={() => setSending(false)}>
                    <div className="fn-form">
                        <p className="fn-search-note">{sprintf(__('Ingredients not yet ticked in %d linked recipes go to the first checklist of the note you pick.', 'family-notebook'), linked.length)}</p>
                        <div className="fn-field">
                            <label className="fn-label" htmlFor="fn-meal-target">{__('Shopping list note', 'family-notebook')}</label>
                            <select id="fn-meal-target" className="fn-input" value={target} onChange={(e) => setTarget(e.target.value)}>
                                <option value="">{notes ? __('Pick a note', 'family-notebook') : __('Loading notes…', 'family-notebook')}</option>
                                {(notes || []).filter(n => Number(n.parent_id) !== 0 && Number(n.id) !== Number(noteId)).map(n => <option key={n.id} value={String(n.id)}>{n.title}</option>)}
                            </select>
                        </div>
                        {status && <p className="fn-upload-progress" role="status">{status}</p>}
                        <div className="fn-form-actions">
                            <button type="button" className="fn-btn" onClick={() => setSending(false)}>{__('Cancel', 'family-notebook')}</button>
                            <button type="button" className="fn-btn fn-btn-primary" onClick={sendIngredients} disabled={!target}>{__('Add Ingredients', 'family-notebook')}</button>
                        </div>
                    </div>
                </Sheet>
            )}
        </div>
    );
};

export default MealPlanBlock;
