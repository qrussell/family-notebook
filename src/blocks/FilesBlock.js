/**
 * Files block: manuals, insurance PDFs, permission slips. Files are stored
 * privately and open only for members of the workspace. People who can edit the
 * note can add, rename, reorder and remove files while viewing it.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useState, useRef } from '@wordpress/element';
import { Sheet, ActionMenu, useIsMobile } from '../components/ui';
import { newId } from './lists';
import { mediaUrl, uploadMedia, formatSize } from './media';

const ACCEPT = '.pdf,.txt,.csv,.rtf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.odt,.ods,.odp,.jpg,.jpeg,.png,.webp,.gif';

const fileIcon = (mime = '', name = '') => {
    if (/pdf/.test(mime)) return '📕';
    if (/^image\//.test(mime)) return '🖼️';
    if (/sheet|excel|csv/.test(mime) || /\.(xlsx?|ods|csv)$/i.test(name)) return '📊';
    if (/presentation|powerpoint/.test(mime)) return '📽️';
    return '📄';
};

const RenameForm = ({ item, onSave, onCancel }) => {
    const [name, setName] = useState(item.name || '');
    const [note, setNote] = useState(item.note || '');
    return (
        <form className="fn-form" onSubmit={(e) => { e.preventDefault(); onSave({ name: name.trim() || item.name, note: note.trim() }); }}>
            <div className="fn-field">
                <label className="fn-label" htmlFor="fn-file-name">{__('Name', 'family-notebook')}</label>
                <input id="fn-file-name" className="fn-input" type="text" value={name} maxLength={200} onChange={(e) => setName(e.target.value)} autoFocus />
            </div>
            <div className="fn-field">
                <label className="fn-label" htmlFor="fn-file-note">{__('Note (optional)', 'family-notebook')}</label>
                <input id="fn-file-note" className="fn-input" type="text" value={note} maxLength={300} onChange={(e) => setNote(e.target.value)} placeholder={__('e.g. Renews every March', 'family-notebook')} />
            </div>
            <div className="fn-form-actions">
                <button type="button" className="fn-btn" onClick={onCancel}>{__('Cancel', 'family-notebook')}</button>
                <button type="submit" className="fn-btn fn-btn-primary">{__('Save', 'family-notebook')}</button>
            </div>
        </form>
    );
};

const FilesBlock = ({ block, updateBlock, isEditMode, canEdit = true, workspaceId, noteId }) => {
    const isMobile = useIsMobile();
    const items = Array.isArray(block.items) ? block.items : [];
    const [editing, setEditing] = useState(null);
    const [progress, setProgress] = useState(null);
    const [error, setError] = useState('');
    const inputRef = useRef(null);
    const itemsRef = useRef(items);
    itemsRef.current = items;

    const save = (next) => { itemsRef.current = next; updateBlock(block.id, { items: next }); };

    const addFiles = async (fileList) => {
        const files = Array.from(fileList || []);
        if (!files.length) return;
        setError('');
        for (let i = 0; i < files.length; i++) {
            setProgress(sprintf(__('Uploading %1$d of %2$d: %3$s', 'family-notebook'), i + 1, files.length, files[i].name));
            try {
                const rec = await uploadMedia({ file: files[i], workspaceId, noteId, kind: 'file' });
                save([...itemsRef.current, { id: newId('file'), mediaId: rec.id, name: rec.name, size: rec.size, mime: rec.mime, note: '' }]);
            } catch (err) {
                setError(sprintf(__('%1$s: %2$s', 'family-notebook'), files[i].name, (err && err.message) || __('Upload failed.', 'family-notebook')));
                if (err && err.code === 'famnb_quota') break;
            }
        }
        setProgress(null);
    };

    const remove = (id) => {
        const f = items.find(i => i.id === id);
        if (!window.confirm(sprintf(__('Remove "%s" from the note?', 'family-notebook'), f ? f.name : ''))) return;
        save(items.filter(i => i.id !== id));
    };
    const move = (index, delta) => {
        const to = index + delta;
        if (to < 0 || to >= items.length) return;
        const next = [...items];
        [next[index], next[to]] = [next[to], next[index]];
        save(next);
    };

    const editingItem = editing ? items.find(i => i.id === editing) : null;
    const heading = (block.title || '').trim() || __('Files', 'family-notebook');

    return (
        <div className="fn-org-block fn-files-block">
            {isEditMode && canEdit ? (
                <input className="fn-org-title-input" type="text" value={block.title || ''} onChange={(e) => updateBlock(block.id, { title: e.target.value })}
                    placeholder={__('Files', 'family-notebook')} aria-label={__('Block title', 'family-notebook')} />
            ) : (
                <h4 className="fn-org-title">{heading}</h4>
            )}

            {items.length === 0 && (
                <p className="fn-org-empty">{canEdit ? __('No files yet. Add manuals, insurance papers or permission slips. Only members of this workspace can open them.', 'family-notebook') : __('No files yet.', 'family-notebook')}</p>
            )}

            <ul className="fn-org-list fn-file-list">
                {items.map((f, index) => {
                    const actions = [
                        { label: __('Download', 'family-notebook'), icon: '⬇️', onClick: () => { window.location.href = mediaUrl(f.mediaId, 'full', true); } },
                        { label: __('Rename', 'family-notebook'), icon: '✎', onClick: () => setEditing(f.id), hidden: !canEdit },
                        { label: __('Move Up', 'family-notebook'), icon: '↑', onClick: () => move(index, -1), hidden: !canEdit || index === 0 },
                        { label: __('Move Down', 'family-notebook'), icon: '↓', onClick: () => move(index, 1), hidden: !canEdit || index === items.length - 1 },
                        { label: __('Remove', 'family-notebook'), icon: '🗑️', onClick: () => remove(f.id), danger: true, hidden: !canEdit },
                    ];
                    return (
                        <li key={f.id} className="fn-file">
                            <a className="fn-file-link" href={mediaUrl(f.mediaId)} target="_blank" rel="noopener">
                                <span className="fn-file-icon" aria-hidden="true">{fileIcon(f.mime, f.name)}</span>
                                <span className="fn-org-main">
                                    <span className="fn-org-name">{f.name}</span>
                                    <span className="fn-org-meta">{[formatSize(f.size), f.note].filter(Boolean).join(' · ')}</span>
                                </span>
                            </a>
                            <ActionMenu items={actions} isMobile={isMobile} label={__('File actions', 'family-notebook')} title={f.name} />
                        </li>
                    );
                })}
            </ul>

            {progress && <p className="fn-upload-progress" role="status">{progress}</p>}
            {error && <p className="fn-field-error" role="alert">{error}</p>}

            {canEdit && (
                <div className="fn-org-add-row fn-hide-print">
                    <button type="button" className="fn-org-add" onClick={() => inputRef.current && inputRef.current.click()} disabled={!!progress}>+ {__('Add Files', 'family-notebook')}</button>
                    <input ref={inputRef} type="file" accept={ACCEPT} multiple hidden onChange={(e) => { addFiles(e.target.files).then(() => { if (inputRef.current) inputRef.current.value = ''; }); }} />
                </div>
            )}

            {editingItem && (
                <Sheet title={__('Rename File', 'family-notebook')} onClose={() => setEditing(null)}>
                    <RenameForm item={editingItem} onCancel={() => setEditing(null)} onSave={(data) => { save(items.map(i => i.id === editing ? { ...i, ...data } : i)); setEditing(null); }} />
                </Sheet>
            )}
        </div>
    );
};

export default FilesBlock;
