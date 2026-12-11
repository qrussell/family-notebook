/**
 * Photos block: a grid of private photos (shrunk on this device before
 * upload) and links to shared albums kept elsewhere (Google Photos, iCloud,
 * OneDrive). Tap a photo to see it large. People who can edit the note can add,
 * caption, reorder and remove photos while viewing it.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useState, useRef, useEffect } from '@wordpress/element';
import { Sheet } from '../components/ui';
import { newId } from './lists';
import { mediaUrl, shrinkPhoto, uploadMedia } from './media';

const isHttpUrl = (v) => /^https?:\/\/[^\s]+\.[^\s]+/i.test(v);
const hostOf = (url) => { try { return new URL(url).hostname.replace(/^www\./, ''); } catch (e) { return ''; } };

const Lightbox = ({ items, index, onClose, onIndex, canEdit, onCaption, onMove, onRemove }) => {
    const photos = items.filter(i => i.kind !== 'album');
    const item = photos[index];
    const [caption, setCaption] = useState(item ? item.caption || '' : '');
    useEffect(() => { setCaption(item ? item.caption || '' : ''); }, [item && item.id]);
    useEffect(() => {
        const onKey = (e) => {
            if (e.target && /INPUT|TEXTAREA/.test(e.target.tagName)) return;
            if (e.key === 'ArrowRight') onIndex(Math.min(photos.length - 1, index + 1));
            if (e.key === 'ArrowLeft') onIndex(Math.max(0, index - 1));
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [index, photos.length]);
    if (!item) return null;
    return (
        <Sheet title={sprintf(__('Photo %1$d of %2$d', 'family-notebook'), index + 1, photos.length)} onClose={onClose} wide className="fn-lightbox">
            <div className="fn-lightbox-stage">
                <img src={mediaUrl(item.mediaId)} alt={item.caption || ''} />
                {index > 0 && <button type="button" className="fn-lightbox-nav is-prev" onClick={() => onIndex(index - 1)} aria-label={__('Previous photo', 'family-notebook')}>‹</button>}
                {index < photos.length - 1 && <button type="button" className="fn-lightbox-nav is-next" onClick={() => onIndex(index + 1)} aria-label={__('Next photo', 'family-notebook')}>›</button>}
            </div>
            {canEdit ? (
                <div className="fn-lightbox-edit">
                    <input className="fn-input" type="text" value={caption} maxLength={300} placeholder={__('Add a caption', 'family-notebook')} aria-label={__('Caption', 'family-notebook')}
                        onChange={(e) => setCaption(e.target.value)} onBlur={() => caption !== (item.caption || '') && onCaption(item.id, caption)}
                        onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); onCaption(item.id, caption); } }} />
                </div>
            ) : item.caption && <p className="fn-lightbox-caption">{item.caption}</p>}
            <div className="fn-form-actions fn-lightbox-actions">
                <a className="fn-btn" href={mediaUrl(item.mediaId, 'full', true)}>{__('Download', 'family-notebook')}</a>
                {canEdit && <button type="button" className="fn-btn" onClick={() => onMove(item.id, -1)} disabled={index === 0}>{__('Move Left', 'family-notebook')}</button>}
                {canEdit && <button type="button" className="fn-btn" onClick={() => onMove(item.id, 1)} disabled={index === photos.length - 1}>{__('Move Right', 'family-notebook')}</button>}
                {canEdit && <button type="button" className="fn-btn fn-btn-danger" onClick={() => onRemove(item.id)}>{__('Remove', 'family-notebook')}</button>}
            </div>
        </Sheet>
    );
};

const AlbumForm = ({ onSave, onCancel }) => {
    const [url, setUrl] = useState('');
    const [name, setName] = useState('');
    const [error, setError] = useState('');
    const submit = (e) => {
        e.preventDefault();
        const u = url.trim();
        if (!isHttpUrl(u)) { setError(__('Paste the album\'s web address, starting with https://', 'family-notebook')); return; }
        onSave({ url: u, name: name.trim() || hostOf(u) });
    };
    return (
        <form className="fn-form" onSubmit={submit}>
            <p className="fn-search-note">{__('Big collections can stay where they are: paste the share link of a Google Photos, iCloud or OneDrive album. Only the link is stored here.', 'family-notebook')}</p>
            <div className="fn-field">
                <label className="fn-label" htmlFor="fn-album-url">{__('Album link', 'family-notebook')}</label>
                <input id="fn-album-url" className="fn-input" type="url" inputMode="url" value={url} onChange={(e) => { setUrl(e.target.value); setError(''); }} placeholder="https://" autoFocus />
            </div>
            <div className="fn-field">
                <label className="fn-label" htmlFor="fn-album-name">{__('Name (optional)', 'family-notebook')}</label>
                <input id="fn-album-name" className="fn-input" type="text" value={name} onChange={(e) => setName(e.target.value)} placeholder={__('e.g. Summer trip 2026', 'family-notebook')} />
            </div>
            {error && <span className="fn-field-error" role="alert">{error}</span>}
            <div className="fn-form-actions">
                <button type="button" className="fn-btn" onClick={onCancel}>{__('Cancel', 'family-notebook')}</button>
                <button type="submit" className="fn-btn fn-btn-primary">{__('Add Album', 'family-notebook')}</button>
            </div>
        </form>
    );
};

const PhotosBlock = ({ block, updateBlock, isEditMode, canEdit = true, workspaceId, noteId }) => {
    const items = Array.isArray(block.items) ? block.items : [];
    const photos = items.filter(i => i.kind !== 'album');
    const albums = items.filter(i => i.kind === 'album');
    const [open, setOpen] = useState(null);
    const [addingAlbum, setAddingAlbum] = useState(false);
    const [progress, setProgress] = useState(null);
    const [error, setError] = useState('');
    const inputRef = useRef(null);
    // Uploads finish one by one; keep the newest list so none is lost.
    const itemsRef = useRef(items);
    itemsRef.current = items;

    const save = (next) => { itemsRef.current = next; updateBlock(block.id, { items: next }); };

    const addPhotos = async (fileList) => {
        const files = Array.from(fileList || []).filter(f => /^image\//.test(f.type) || /\.(heic|heif)$/i.test(f.name));
        if (!files.length) return;
        setError('');
        const failed = [];
        for (let i = 0; i < files.length; i++) {
            setProgress(sprintf(__('Adding photo %1$d of %2$d…', 'family-notebook'), i + 1, files.length));
            try {
                const shrunk = await shrinkPhoto(files[i]);
                const rec = await uploadMedia({ file: shrunk.file, thumb: shrunk.thumb, workspaceId, noteId, kind: 'photo' });
                save([...itemsRef.current, { id: newId('photo'), kind: 'photo', mediaId: rec.id, caption: '', w: rec.w, h: rec.h }]);
            } catch (err) {
                failed.push(files[i].name);
                setError(err && err.message && err.message !== 'decode' ? err.message : sprintf(__('"%s" could not be read on this device. Try a JPEG or PNG.', 'family-notebook'), files[i].name));
                if (err && err.code === 'famnb_quota') break;
            }
        }
        setProgress(null);
    };

    const remove = (id) => {
        if (!window.confirm(__('Remove this photo from the note?', 'family-notebook'))) return;
        const next = items.filter(i => i.id !== id);
        save(next);
        const left = next.filter(i => i.kind !== 'album').length;
        if (!left) setOpen(null); else if (open >= left) setOpen(left - 1);
    };
    const move = (id, delta) => {
        const list = [...photos];
        const at = list.findIndex(i => i.id === id);
        const to = at + delta;
        if (at < 0 || to < 0 || to >= list.length) return;
        [list[at], list[to]] = [list[to], list[at]];
        save([...list, ...albums]);
        setOpen(to);
    };
    const caption = (id, text) => save(items.map(i => i.id === id ? { ...i, caption: text } : i));

    const heading = (block.title || '').trim() || __('Photos', 'family-notebook');

    return (
        <div className="fn-org-block fn-photos-block">
            {isEditMode && canEdit ? (
                <input className="fn-org-title-input" type="text" value={block.title || ''} onChange={(e) => updateBlock(block.id, { title: e.target.value })}
                    placeholder={__('Photos', 'family-notebook')} aria-label={__('Block title', 'family-notebook')} />
            ) : (
                <h4 className="fn-org-title">{heading}</h4>
            )}

            {items.length === 0 && (
                <p className="fn-org-empty">{canEdit ? __('No photos yet. Add kids\' art, receipts or house projects. Photos are shrunk on this device and only members can see them.', 'family-notebook') : __('No photos yet.', 'family-notebook')}</p>
            )}

            {photos.length > 0 && (
                <div className="fn-photo-grid">
                    {photos.map((p, index) => (
                        <button type="button" key={p.id} className="fn-photo" onClick={() => setOpen(index)} aria-label={p.caption || sprintf(__('Photo %d', 'family-notebook'), index + 1)}>
                            <img src={mediaUrl(p.mediaId, 'thumb')} alt="" loading="lazy" onError={(e) => e.currentTarget.parentNode.classList.add('is-missing')} />
                            {p.caption && <span className="fn-photo-cap">{p.caption}</span>}
                        </button>
                    ))}
                </div>
            )}

            {albums.length > 0 && (
                <ul className="fn-album-list">
                    {albums.map(a => (
                        <li key={a.id} className="fn-album">
                            <a href={a.url} target="_blank" rel="noopener noreferrer">
                                <span className="fn-album-icon" aria-hidden="true">🖼️</span>
                                <span className="fn-org-main"><span className="fn-org-name">{a.name || hostOf(a.url)}</span><span className="fn-org-meta">{hostOf(a.url)} ↗</span></span>
                            </a>
                            {canEdit && <button type="button" className="fn-icon-btn" onClick={() => { if (window.confirm(__('Remove this album link?', 'family-notebook'))) save(items.filter(i => i.id !== a.id)); }} aria-label={__('Remove album link', 'family-notebook')}>✕</button>}
                        </li>
                    ))}
                </ul>
            )}

            {progress && <p className="fn-upload-progress" role="status">{progress}</p>}
            {error && <p className="fn-field-error" role="alert">{error}</p>}

            {canEdit && (
                <div className="fn-org-add-row fn-hide-print">
                    <button type="button" className="fn-org-add" onClick={() => inputRef.current && inputRef.current.click()} disabled={!!progress}>+ {__('Add Photos', 'family-notebook')}</button>
                    <button type="button" className="fn-org-add" onClick={() => setAddingAlbum(true)}>+ {__('Album Link', 'family-notebook')}</button>
                    <input ref={inputRef} type="file" accept="image/*" multiple hidden onChange={(e) => { const f = e.target.files; addPhotos(f).then(() => { if (inputRef.current) inputRef.current.value = ''; }); }} />
                </div>
            )}

            {open !== null && (
                <Lightbox items={items} index={open} onIndex={setOpen} onClose={() => setOpen(null)} canEdit={canEdit}
                    onCaption={caption} onMove={move} onRemove={remove} />
            )}
            {addingAlbum && (
                <Sheet title={__('Add Album Link', 'family-notebook')} onClose={() => setAddingAlbum(false)}>
                    <AlbumForm onCancel={() => setAddingAlbum(false)} onSave={(a) => { save([...items, { id: newId('album'), kind: 'album', ...a }]); setAddingAlbum(false); }} />
                </Sheet>
            )}
        </div>
    );
};

export default PhotosBlock;
