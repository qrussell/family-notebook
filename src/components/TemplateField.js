/**
 * The template field on the new-note form. Kept apart from TemplateGallery.js so the gallery
 * (and the block code it needs) can load on demand.
 */
import { __ } from '@wordpress/i18n';

/** Form field for a new note: shows the chosen template and opens the gallery. */
export const TemplateField = ({ id, value, onOpen, onClear }) => (
    <div className="fn-tpl-field">
        <button type="button" id={id} className="fn-input fn-tpl-field-btn" onClick={onOpen} aria-haspopup="dialog">
            <span aria-hidden="true">{value ? (value.icon || '📝') : '＋'}</span>
            <span className="fn-tpl-field-text">{value ? value.title : __('Blank Note', 'family-notebook')}</span>
            <span className="fn-tpl-field-more">{__('Browse templates', 'family-notebook')}</span>
        </button>
        {value && <button type="button" className="fn-icon-btn" onClick={onClear} aria-label={__('Use a blank note instead', 'family-notebook')}>✕</button>}
    </div>
);
