/**
 * Shared UI pieces: the app's stylesheet, sheets/dialogs, action menus and icons.
 * Colors come from CSS variables so each workspace's theme color flows through:
 * --fn-accent (workspace color) and --fn-accent-text (readable text on it).
 */
import { __ } from '@wordpress/i18n';
import { useState, useEffect, useRef, createPortal } from '@wordpress/element';

// ---------- Icons (inline SVG, inherit currentColor) ----------
const svg = (d, size = 20, extra = {}) => (
    <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" focusable="false" {...extra}>{d}</svg>
);
/** WCAG relative luminance of #rrggbb. */
const luminance = (hex) => {
    const h = String(hex || '').replace('#', '');
    if (!/^[0-9a-f]{6}$/i.test(h)) return 0;
    const ch = [0, 2, 4].map(i => parseInt(h.slice(i, i + 2), 16) / 255).map(c => (c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4));
    return 0.2126 * ch[0] + 0.7152 * ch[1] + 0.0722 * ch[2];
};
export const contrastRatio = (a, b) => { const [x, y] = [luminance(a), luminance(b)].sort((m, n) => n - m); return (x + 0.05) / (y + 0.05); };
/** White or dark ink on a colour, whichever reads better (WCAG contrast). */
export const contrastText = (bg) => (contrastRatio(bg, '#ffffff') >= contrastRatio(bg, '#0f172a') ? '#ffffff' : '#0f172a');
/** The colour darkened until it reads as text on white (4.5:1), for links and labels in the accent. */
export const accentInk = (hex) => {
    let h = /^#[0-9a-f]{6}$/i.test(hex || '') ? hex : '#0369a1';
    for (let i = 0; i < 20 && contrastRatio(h, '#ffffff') < 4.6; i++) {
        h = '#' + [1, 3, 5].map(j => Math.round(parseInt(h.slice(j, j + 2), 16) * 0.9).toString(16).padStart(2, '0')).join('');
    }
    return h;
};

export const Icon = {
    back: (s) => svg(<polyline points="15 18 9 12 15 6" />, s),
    chevron: (s) => svg(<polyline points="9 18 15 12 9 6" />, s),
    more: (s) => svg(<><circle cx="5" cy="12" r="1.3" fill="currentColor" /><circle cx="12" cy="12" r="1.3" fill="currentColor" /><circle cx="19" cy="12" r="1.3" fill="currentColor" /></>, s),
    close: (s) => svg(<><line x1="18" y1="6" x2="6" y2="18" /><line x1="6" y1="6" x2="18" y2="18" /></>, s),
    plus: (s) => svg(<><line x1="12" y1="5" x2="12" y2="19" /><line x1="5" y1="12" x2="19" y2="12" /></>, s),
    users: (s) => svg(<><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2" /><circle cx="9" cy="7" r="4" /><path d="M23 21v-2a4 4 0 0 0-3-3.87" /><path d="M16 3.13a4 4 0 0 1 0 7.75" /></>, s),
    search: (s) => svg(<><circle cx="11" cy="11" r="7" /><line x1="21" y1="21" x2="16.65" y2="16.65" /></>, s),
    home: (s) => svg(<><path d="M3 11l9-8 9 8" /><path d="M5 10v10h5v-6h4v6h5V10" /></>, s),
    user: (s) => svg(<><circle cx="12" cy="8" r="4" /><path d="M4 21c0-4 3.6-7 8-7s8 3 8 7" /></>, s),
    grid: (s) => svg(<><rect x="3" y="3" width="7" height="7" rx="1.5" /><rect x="14" y="3" width="7" height="7" rx="1.5" /><rect x="3" y="14" width="7" height="7" rx="1.5" /><rect x="14" y="14" width="7" height="7" rx="1.5" /></>, s),
};

// ---------- Hooks ----------
export const useIsMobile = (breakpoint = 768) => {
    const [w, setW] = useState(window.innerWidth);
    useEffect(() => {
        const on = () => setW(window.innerWidth);
        window.addEventListener('resize', on);
        return () => window.removeEventListener('resize', on);
    }, []);
    return w < breakpoint;
};

let openSheets = 0;
/** Locks page scroll while any sheet is open and closes the top one on Escape. */
const useSheetBehaviour = (onClose) => {
    const closeRef = useRef(onClose);
    closeRef.current = onClose;
    useEffect(() => {
        openSheets += 1;
        const prev = document.documentElement.style.overflow;
        document.documentElement.style.overflow = 'hidden';
        const myLevel = openSheets;
        const onKey = (e) => { if (e.key === 'Escape' && myLevel === openSheets) closeRef.current && closeRef.current(); };
        document.addEventListener('keydown', onKey);
        return () => {
            openSheets -= 1;
            if (openSheets === 0) document.documentElement.style.overflow = prev;
            document.removeEventListener('keydown', onKey);
        };
    }, []);
};

/**
 * A dialog: slides up from the bottom on phones, centered on larger screens.
 * Closes on Escape and on a tap outside.
 */
const themeVars = () => {
    const root = document.querySelector('.fn-ws') || document.querySelector('.fn-app-container');
    if (!root) return {};
    const cs = window.getComputedStyle(root);
    return { '--fn-accent': cs.getPropertyValue('--fn-accent').trim() || '#0369a1', '--fn-accent-text': cs.getPropertyValue('--fn-accent-text').trim() || '#fff' };
};

export const Sheet = ({ title, onClose, children, wide = false, className = '' }) => {
    useSheetBehaviour(onClose);
    const [vars] = useState(themeVars);
    // Rendered at the end of <body> so no transformed parent can trap the fixed overlay.
    return createPortal(
        <div className="fn-app-container fn-portal" style={vars}>
        <div className="fn-sheet-overlay" onMouseDown={(e) => { if (e.target === e.currentTarget) onClose(); }}>
            <div className={`fn-sheet ${wide ? 'fn-sheet-wide' : ''} ${className}`} role="dialog" aria-modal="true" aria-label={title}>
                <div className="fn-sheet-grip" aria-hidden="true" />
                {title && (
                    <div className="fn-sheet-head">
                        <h3>{title}</h3>
                        <button type="button" className="fn-icon-btn" onClick={onClose} aria-label={__('Close', 'family-notebook')}>{Icon.close(20)}</button>
                    </div>
                )}
                <div className="fn-sheet-body">{children}</div>
            </div>
        </div>
        </div>,
        document.body
    );
};

/**
 * "More" button that opens a list of actions: a dropdown on desktop,
 * a bottom sheet with large rows on phones.
 * items: [{ label, icon, onClick, danger, hidden }]
 */
export const ActionMenu = ({ items, label, isMobile, buttonClass = 'fn-icon-btn', align = 'right', title, trigger = null }) => {
    const [open, setOpen] = useState(false);
    const wrapRef = useRef(null);
    const visible = items.filter((i) => i && !i.hidden);

    useEffect(() => {
        if (!open || isMobile) return;
        const onDown = (e) => { if (wrapRef.current && !wrapRef.current.contains(e.target)) setOpen(false); };
        const onKey = (e) => { if (e.key === 'Escape') setOpen(false); };
        document.addEventListener('mousedown', onDown);
        document.addEventListener('touchstart', onDown);
        document.addEventListener('keydown', onKey);
        return () => {
            document.removeEventListener('mousedown', onDown);
            document.removeEventListener('touchstart', onDown);
            document.removeEventListener('keydown', onKey);
        };
    }, [open, isMobile]);

    if (!visible.length) return null;
    const run = (item) => (e) => { e.stopPropagation(); setOpen(false); item.onClick(); };

    return (
        <div className="fn-menu-wrap" ref={wrapRef} onClick={(e) => e.stopPropagation()}>
            <button type="button" className={buttonClass} aria-haspopup="menu" aria-expanded={open} aria-label={label || __('More actions', 'family-notebook')} title={label || __('More actions', 'family-notebook')} onClick={() => setOpen(!open)}>
                {trigger || Icon.more(20)}
            </button>
            {open && !isMobile && (
                <div className={`fn-menu fn-menu-${align}`} role="menu">
                    {visible.map((item, i) => (
                        <button type="button" role="menuitem" key={i} className={`fn-menu-item ${item.danger ? 'is-danger' : ''}`} onClick={run(item)}>
                            {item.icon && <span className="fn-menu-icon" aria-hidden="true">{item.icon}</span>}{item.label}
                        </button>
                    ))}
                </div>
            )}
            {open && isMobile && (
                <Sheet title={title} onClose={() => setOpen(false)}>
                    <div className="fn-action-list" role="menu">
                        {visible.map((item, i) => (
                            <button type="button" role="menuitem" key={i} className={`fn-action-row ${item.danger ? 'is-danger' : ''}`} onClick={run(item)}>
                                {item.icon && <span className="fn-menu-icon" aria-hidden="true">{item.icon}</span>}{item.label}
                            </button>
                        ))}
                    </div>
                </Sheet>
            )}
        </div>
    );
};

// ---------- Stylesheet ----------
export const uiStyles = `
/* Organize blocks (Links, Contacts), Add block sheet, search, unknown blocks */
.fn-org-block { border: 1px solid var(--fn-line, #e2e8f0); border-radius: 8px; padding: 14px 16px; background: #fff; text-align: left; }
.fn-org-title { margin: 0 0 10px !important; color: #475569 !important; font-size: 12px !important; text-transform: uppercase; letter-spacing: .05em; }
.fn-org-title-input { width: 100%; margin: 0 0 10px; padding: 4px 0; border: none; border-bottom: 1px dashed #cbd5e1; background: transparent; outline: none; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: #475569; }
.fn-org-empty { margin: 4px 0 8px; color: #475569; font-size: 14px; }
.fn-org-group + .fn-org-group { margin-top: 10px; }
.fn-org-group-head { font-size: 12px; font-weight: 700; color: #334155; background: #f1f5f9; padding: 5px 8px; border-radius: 4px; margin-bottom: 4px; }
.fn-org-list { list-style: none; margin: 0 !important; padding: 0 !important; }
.fn-org-row { display: flex; align-items: center; gap: 12px; padding: 8px 0; border-bottom: 1px solid #f1f5f9; margin: 0 !important; }
.fn-org-row:last-child { border-bottom: none; }
.fn-link-tile { flex: 0 0 36px; width: 36px; height: 36px; border-radius: 9px; display: inline-flex; align-items: center; justify-content: center; color: #fff; font-weight: 700; font-size: 17px; }
.fn-org-main { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 2px; }
.fn-org-name { font-size: 16px; font-weight: 600; color: #0f172a; text-decoration: none; overflow-wrap: anywhere; }
a.fn-org-name { color: var(--fn-accent-ink, #0369a1); }
a.fn-org-name:hover { text-decoration: underline; }
.fn-org-meta { font-size: 13px; color: #475569; overflow-wrap: anywhere; }
.fn-org-add { margin-top: 10px; width: 100%; background: transparent; border: 1px dashed #cbd5e1; color: #475569; padding: 9px 10px; border-radius: 6px; cursor: pointer; font-weight: 700; font-size: 14px; }
.fn-org-add:hover { background: #f8fafc; }
.fn-meal-toggles { display: flex; flex-wrap: wrap; gap: 4px 14px; margin-bottom: 8px; }
.fn-meal-week { display: flex; flex-direction: column; gap: 4px; }
.fn-meal-day { display: grid; grid-template-columns: 110px 1fr; gap: 8px; align-items: start; padding: 6px 4px; border-bottom: 1px solid #f1f5f9; }
.fn-meal-day.is-today { background: #f0f9ff; border-radius: 8px; }
.fn-meal-dayname { font-weight: 700; font-size: 14px; color: #334155; padding-top: 6px; display: flex; flex-direction: column; }
.fn-meal-today { font-size: 11px; font-weight: 700; color: var(--fn-accent-ink, #0369a1); text-transform: uppercase; letter-spacing: .04em; }
.fn-meal-slots { display: flex; flex-wrap: wrap; gap: 6px; }
.fn-meal-slot { flex: 1 1 140px; display: flex; flex-direction: column; align-items: flex-start; gap: 2px; padding: 6px 8px; border: 1px solid #e2e8f0; border-radius: 8px; background: #fff; min-height: 38px; font-size: 14px; text-align: left; }
.fn-meal-slot.is-empty { border-style: dashed; color: #94a3b8; background: transparent; cursor: pointer; }
div.fn-meal-slot.is-empty { cursor: default; }
.fn-meal-kind { font-size: 11px; text-transform: uppercase; letter-spacing: .04em; color: #475569; font-weight: 700; }
.fn-meal-text { background: none; border: 0; padding: 0; font: inherit; color: var(--fn-ink, #0f172a); font-weight: 600; text-align: left; cursor: pointer; }
span.fn-meal-text { cursor: default; }
.fn-meal-recipe { background: none; border: 0; padding: 0; font-size: 12px; font-weight: 700; color: var(--fn-accent-ink, #0369a1); cursor: pointer; }
@media (max-width: 600px) { .fn-meal-day { grid-template-columns: 1fr; gap: 4px; } .fn-meal-dayname { padding-top: 0; flex-direction: row; gap: 8px; align-items: baseline; } }
.fn-board { display: flex; gap: 10px; overflow-x: auto; -webkit-overflow-scrolling: touch; padding-bottom: 4px; scroll-snap-type: x proximity; }
.fn-board-col { flex: 1 0 180px; max-width: 320px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 8px; display: flex; flex-direction: column; scroll-snap-align: start; }
.fn-board-col.is-last { background: #f0fdf4; }
.fn-board-col-head { display: flex; align-items: center; justify-content: space-between; gap: 4px; margin-bottom: 6px; }
.fn-board-col-head h5 { margin: 0; font-size: 13px; text-transform: uppercase; letter-spacing: .04em; color: #334155; display: flex; align-items: center; gap: 6px; }
.fn-board-rename { min-height: 32px !important; font-size: 14px !important; padding: 4px 8px !important; }
.fn-board-cards { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 6px; min-height: 8px; }
.fn-board-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 8px 10px; box-shadow: 0 1px 2px rgba(15,23,42,.05); }
.fn-board-card-top { display: flex; align-items: flex-start; justify-content: space-between; gap: 6px; }
.fn-board-card-text { font-size: 14px; font-weight: 600; color: var(--fn-ink, #0f172a); word-break: break-word; }
.fn-board-col.is-last .fn-board-card-text { color: #475569; text-decoration: line-through; }
.fn-board-card-note { margin: 4px 0 0; font-size: 13px; color: #475569; }
.fn-board-card-meta { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px; align-items: center; }
.fn-board-due { font-size: 12px; color: #475569; }
.fn-board-due.is-late { color: #b91c1c; font-weight: 700; }
.fn-board-next { margin-top: 6px; background: none; border: 0; padding: 2px 0; font-size: 12px; font-weight: 700; color: var(--fn-accent-ink, #0369a1); cursor: pointer; }
.fn-board-addcol { flex: 0 0 auto; align-self: flex-start; border: 1px dashed #cbd5e1; background: transparent; color: #475569; border-radius: 10px; padding: 10px 14px; font-weight: 700; cursor: pointer; }
@media print { .fn-board { flex-wrap: wrap; overflow: visible; } }
.fn-table-filter { margin: 0 0 8px; min-height: 36px !important; font-size: 14px !important; }
.fn-table-scroll { overflow-x: auto; -webkit-overflow-scrolling: touch; margin: 0 -4px; padding: 0 4px; }
.fn-table { width: 100%; border-collapse: collapse; font-size: 14px; }
.fn-table th, .fn-table td { border-bottom: 1px solid #e2e8f0; padding: 4px 6px; text-align: left; vertical-align: middle; }
.fn-table th { font-size: 12px; text-transform: uppercase; letter-spacing: .04em; color: #475569; white-space: nowrap; background: #f8fafc; }
.fn-table td.is-number, .fn-table th.is-number { text-align: right; }
.fn-table td.is-checkbox, .fn-table th.is-checkbox { text-align: center; width: 1%; }
.fn-th { display: inline-flex; align-items: center; gap: 2px; }
.fn-th-sort { background: none; border: 0; padding: 4px 2px; font: inherit; color: inherit; text-transform: inherit; letter-spacing: inherit; cursor: pointer; font-weight: 700; }
.fn-th-menu { width: 26px !important; height: 26px !important; min-height: 0 !important; }
.fn-th-add, .fn-td-del { width: 1%; text-align: center; }
.fn-cell-input { width: 100%; min-width: 80px; border: 1px solid transparent; border-radius: 6px; padding: 6px; font: inherit; background: transparent; color: inherit; }
.fn-cell-input:hover { border-color: #e2e8f0; }
.fn-cell-input:focus { border-color: var(--fn-accent, #0284c7); outline: none; background: #fff; }
td.is-number .fn-cell-input { text-align: right; min-width: 70px; }
.fn-cell-check { width: 18px; height: 18px; }
.fn-cell-text { display: block; padding: 6px 0; }
.fn-table tfoot td { border-bottom: 0; color: #334155; padding-top: 8px; }
.fn-org-add-row { display: flex; gap: 8px; }
.fn-org-add-row .fn-org-add { flex: 1; }
.fn-bm-folders { max-height: 220px; overflow-y: auto; border: 1px solid #e2e8f0; border-radius: 6px; padding: 4px 8px; margin-bottom: 8px; }
.fn-org-add:disabled { opacity: .6; cursor: progress; }
.fn-upload-progress { margin: 8px 0 0; font-size: 13px; color: #475569; }
.fn-photo-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(120px, 1fr)); gap: 8px; margin-top: 6px; }
.fn-photo { position: relative; aspect-ratio: 1 / 1; padding: 0; border: 0; border-radius: 10px; overflow: hidden; background: #e2e8f0; cursor: zoom-in; }
.fn-photo img { width: 100%; height: 100%; object-fit: cover; display: block; }
.fn-photo.is-missing img { display: none; }
.fn-photo.is-missing::before { content: '🖼️'; position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; font-size: 28px; opacity: .5; }
.fn-storage { margin-top: 18px; font-size: 13px; color: #475569; }
.fn-storage-bar { height: 8px; border-radius: 999px; background: #e2e8f0; overflow: hidden; margin-top: 6px; }
.fn-storage-bar span { display: block; height: 100%; background: var(--fn-accent, #0284c7); }
.fn-photo-cap { position: absolute; left: 0; right: 0; bottom: 0; padding: 14px 8px 6px; font-size: 12px; color: #fff; text-align: left; background: linear-gradient(transparent, rgba(0,0,0,.6)); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.fn-todo-meta { display: flex; flex-wrap: wrap; gap: 4px 10px; font-size: 13px; color: #475569; }
.fn-todo-meta .is-late { color: #b91c1c; font-weight: 700; }
.fn-todo-fields { display: flex; flex-wrap: wrap; gap: 8px; }
.fn-todo-fields label { display: flex; align-items: center; gap: 6px; font-size: 13px; color: #475569; }
.fn-todo-fields select, .fn-todo-fields input { max-width: 170px; padding: 4px 8px; border: 1px solid #e2e8f0; border-radius: 4px; background: #fff; color: #334155; font-size: 14px; }
.fn-album-list, .fn-file-list { list-style: none; margin: 8px 0 0; padding: 0; display: flex; flex-direction: column; gap: 6px; }
.fn-album, .fn-file { display: flex; align-items: center; gap: 8px; border: 1px solid #e2e8f0; border-radius: 10px; padding: 6px 8px; background: #fff; }
.fn-album a, .fn-file-link { display: flex; align-items: center; gap: 10px; flex: 1; min-width: 0; color: inherit; text-decoration: none; padding: 4px 2px; }
.fn-album-icon, .fn-file-icon { font-size: 24px; line-height: 1; flex: none; }
.fn-lightbox .fn-lightbox-stage { position: relative; display: flex; align-items: center; justify-content: center; background: #0f172a; border-radius: 10px; min-height: 200px; }
.fn-lightbox-stage img { max-width: 100%; max-height: 70vh; display: block; }
.fn-lightbox-nav { position: absolute; top: 50%; transform: translateY(-50%); width: 44px; height: 44px; border-radius: 50%; border: 0; background: rgba(255,255,255,.85); font-size: 28px; line-height: 1; cursor: pointer; }
.fn-lightbox-nav.is-prev { left: 10px; } .fn-lightbox-nav.is-next { right: 10px; }
.fn-lightbox-edit { margin-top: 10px; }
.fn-lightbox-caption { margin: 10px 0 0; color: #334155; }
.fn-lightbox-actions { flex-wrap: wrap; }
@media print { .fn-photo-grid { grid-template-columns: repeat(4, 1fr); } }
.fn-field-error { color: #b91c1c; font-size: 13px; }
.fn-contact { padding: 10px 0; border-bottom: 1px solid #f1f5f9; margin: 0 !important; }
.fn-contact:last-child { border-bottom: none; }
.fn-contact-head { display: flex; align-items: center; gap: 10px; }
.fn-contact-details { display: flex; flex-direction: column; gap: 2px; margin-top: 4px; font-size: 14px; color: #334155; overflow-wrap: anywhere; }
.fn-contact-note { color: #475569; font-style: italic; }
.fn-contact-actions { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
.fn-chip-btn { display: inline-flex; align-items: center; gap: 4px; min-height: 34px; padding: 4px 12px; border: 1px solid #cbd5e1; border-radius: 999px; background: #fff; color: #334155 !important; font-size: 14px; font-weight: 600; text-decoration: none !important; }
.fn-chip-btn:hover { background: #f8fafc; border-color: #94a3b8; }
.fn-unknown-block { display: flex; flex-direction: column; gap: 4px; padding: 14px 16px; border: 1px dashed #f59e0b; border-radius: 8px; background: #fffbeb; color: #92400e; font-size: 14px; }
.fn-unknown-block code { font-size: 12px; color: #b45309; background: none; }
.fn-add-block-open { width: 100%; min-height: 48px; border: 1px dashed #94a3b8; border-radius: 10px; background: #f8fafc; color: #334155; font-size: 15px; font-weight: 700; cursor: pointer; }
.fn-add-block-open:hover { background: #f1f5f9; }
.fn-add-group + .fn-add-group { margin-top: 16px; }
.fn-add-group h4 { margin: 0 0 8px !important; font-size: 12px !important; text-transform: uppercase; letter-spacing: .05em; color: #475569 !important; }
.fn-tpl-gallery { display: flex; flex-direction: column; gap: 12px; }
.fn-tpl-filters { display: flex; gap: 6px; overflow-x: auto; padding-bottom: 2px; scrollbar-width: none; }
.fn-tpl-filters .fn-chip-btn { flex-shrink: 0; cursor: pointer; }
.fn-tpl-filters .fn-chip-btn.is-on { background: var(--fn-accent, #2563eb); border-color: var(--fn-accent, #2563eb); color: var(--fn-accent-text, #fff) !important; }
.fn-tpl-head { margin: 6px 0 8px; font-size: 13px; text-transform: uppercase; letter-spacing: .04em; color: #475569; }
.fn-tpl-grid { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 10px; }
.fn-tpl-card { display: flex; flex-direction: column; align-items: flex-start; gap: 4px; width: 100%; height: 100%; padding: 14px; border: 1px solid #e2e8f0; border-radius: 12px; background: #fff; text-align: left; cursor: pointer; color: #0f172a; font-size: 15px; }
.fn-tpl-card:hover, .fn-tpl-card:focus-visible { border-color: #94a3b8; box-shadow: 0 2px 8px rgba(15,23,42,.08); }
.fn-tpl-card.is-blank { border-style: dashed; }
.fn-tpl-icon { font-size: 26px; line-height: 1.2; }
.fn-tpl-title { font-weight: 700; }
.fn-tpl-desc { color: #475569; font-size: 14px; line-height: 1.4; margin: 0; }
.fn-tpl-meta { color: #475569; font-size: 13px; margin: 0; }
.fn-tpl-note { color: #475569; font-size: 13px; margin: 4px 0; }
.fn-tpl-error { color: #b91c1c; font-size: 14px; margin: 4px 0; }
.fn-tpl-preview { display: flex; flex-direction: column; gap: 12px; }
.fn-tpl-back { align-self: flex-start; }
.fn-tpl-preview-head { display: flex; gap: 14px; align-items: flex-start; }
.fn-tpl-preview-head .fn-tpl-icon { font-size: 40px; }
.fn-tpl-preview-head h4 { margin: 0 0 4px; font-size: 20px; }
.fn-tpl-pages { margin: 0; padding-left: 22px; display: flex; flex-direction: column; gap: 8px; }
.fn-tpl-pages ul { list-style: none; margin: 4px 0 0; padding: 0; color: #475569; font-size: 14px; }
.fn-tpl-icons { display: flex; flex-wrap: wrap; gap: 6px; }
.fn-tpl-icons button { width: 40px; height: 40px; border: 1px solid #e2e8f0; border-radius: 10px; background: #fff; font-size: 20px; cursor: pointer; }
.fn-tpl-icons button.is-on { border-color: var(--fn-accent, #2563eb); box-shadow: 0 0 0 2px var(--fn-accent, #2563eb); }
.fn-tpl-field { display: flex; gap: 6px; align-items: center; }
.fn-tpl-field-btn { display: flex; align-items: center; gap: 8px; text-align: left; cursor: pointer; }
.fn-tpl-field-text { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-weight: 600; }
.fn-tpl-field-more { color: var(--fn-accent-ink, #0369a1); font-size: 13px; font-weight: 600; flex-shrink: 0; }
.fn-date-row { display: flex; align-items: center; gap: 12px; padding: 10px 0; border-bottom: 1px solid #f1f5f9; }
.fn-date-row.is-past { opacity: .65; }
.fn-date-badge { flex-shrink: 0; width: 46px; border: 1px solid #e2e8f0; border-radius: 9px; overflow: hidden; text-align: center; background: #fff; line-height: 1.1; }
.fn-date-badge-m { display: block; background: var(--fn-accent, #0284c7); color: var(--fn-accent-text, #fff); font-size: 11px; font-weight: 700; text-transform: uppercase; padding: 2px 0; }
.fn-date-badge-d { display: block; font-size: 19px; font-weight: 800; color: #0f172a; padding: 3px 0 4px; }
.fn-soon-pill { flex-shrink: 0; background: #fef3c7; color: #92400e; border-radius: 999px; padding: 2px 9px; font-size: 12px; font-weight: 700; }
.fn-dates-row { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.fn-dates-past-toggle { margin-top: 8px; background: none; border: none; color: #475569; font-weight: 600; font-size: 14px; cursor: pointer; padding: 4px 0; }
.fn-upcoming-head { margin: 10px 0 4px; font-size: 13px; text-transform: uppercase; letter-spacing: .04em; color: #475569; }
.fn-upcoming-list { list-style: none; margin: 0; padding: 0; }
.fn-upcoming-row { display: flex; align-items: center; gap: 12px; width: 100%; padding: 10px 4px; border: none; border-bottom: 1px solid #f1f5f9; background: none; text-align: left; cursor: pointer; color: #0f172a; font-size: 15px; }
.fn-upcoming-row:hover { background: #f8fafc; }
.fn-has-badge { position: relative; }
.fn-badge { display: inline-flex; align-items: center; justify-content: center; min-width: 18px; height: 18px; padding: 0 5px; border-radius: 999px; background: #dc2626; color: #fff; font-size: 11px; font-weight: 800; margin-left: 4px; }
.fn-icon-btn .fn-badge { position: absolute; top: 2px; right: 0; margin: 0; }
.fn-comments { margin-top: 28px; padding-top: 18px; border-top: 1px solid var(--fn-line, #e2e8f0); }
.fn-comments-title { margin: 0 0 12px; font-size: 17px; color: #0f172a; }
.fn-comment-list { list-style: none; margin: 0 0 12px !important; padding: 0 !important; display: flex; flex-direction: column; gap: 14px; }
.fn-comment { display: flex; gap: 10px; align-items: flex-start; }
.fn-comment.is-for-me .fn-comment-body { background: #fffbeb; border-color: #fcd34d; }
.fn-avatar { flex-shrink: 0; width: 32px; height: 32px; border-radius: 50%; background: var(--fn-accent, #0284c7); color: var(--fn-accent-text, #fff); display: inline-flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 800; }
.fn-comment-body { flex: 1; min-width: 0; background: #f8fafc; border: 1px solid #eef2f7; border-radius: 12px; padding: 8px 12px; }
.fn-comment-head { display: flex; flex-wrap: wrap; align-items: baseline; gap: 6px 8px; font-size: 14px; }
.fn-comment-meta { color: #475569; font-size: 13px; }
.fn-comment-page { border: none; background: #e2e8f0; color: #334155; border-radius: 999px; padding: 1px 9px; font-size: 12px; font-weight: 600; cursor: pointer; }
.fn-comment-text { margin: 4px 0 0; white-space: pre-wrap; overflow-wrap: anywhere; font-size: 15px; color: #0f172a; }
.fn-comment-actions { display: flex; gap: 12px; margin-top: 4px; }
.fn-comment-actions button { border: none; background: none; padding: 0; color: #475569; font-size: 13px; font-weight: 600; cursor: pointer; }
.fn-comment-actions button:hover { color: #0f172a; text-decoration: underline; }
.fn-mention { color: var(--fn-accent-ink, #0369a1); font-weight: 700; }
.fn-comment-form { display: flex; gap: 8px; align-items: flex-end; }
.fn-comment-form .fn-mention-wrap { flex: 1; }
.fn-mention-wrap { position: relative; }
.fn-comment-input { resize: vertical; min-height: 44px; font-family: inherit; }
.fn-mention-menu { position: absolute; left: 0; bottom: 100%; margin: 0 0 4px !important; padding: 4px !important; list-style: none; background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; box-shadow: 0 8px 24px rgba(15,23,42,.14); min-width: 220px; z-index: 30; }
.fn-mention-menu button { display: flex; align-items: center; gap: 8px; width: 100%; border: none; background: none; padding: 6px 8px; border-radius: 8px; text-align: left; cursor: pointer; font-size: 14px; color: #0f172a; }
.fn-mention-menu button.is-active, .fn-mention-menu button:hover { background: #f1f5f9; }
.fn-mention-menu .fn-avatar { width: 24px; height: 24px; font-size: 10px; }
.fn-comment-edit { margin-top: 6px; display: flex; flex-direction: column; gap: 6px; }
.fn-row-comments { flex-shrink: 0; color: #475569; font-size: 13px; font-weight: 600; margin-right: 4px; }
.fn-sr { position: absolute !important; width: 1px; height: 1px; overflow: hidden; clip: rect(1px,1px,1px,1px); white-space: nowrap; }
.fn-pref-list { list-style: none; margin: 0 0 8px !important; padding: 0 !important; }
.fn-pref { display: flex; gap: 12px; align-items: flex-start; padding: 12px 0; border-bottom: 1px solid #f1f5f9; cursor: pointer; }
.fn-pref input { width: 20px; height: 20px; margin-top: 2px; flex-shrink: 0; accent-color: var(--fn-accent, #0284c7); }
.fn-pref-help { display: block; color: #475569; font-size: 14px; margin-top: 2px; }
.fn-push-box { margin-top: 16px; padding-top: 4px; border-top: 1px solid #e2e8f0; }
.fn-push-title { font-size: 16px !important; margin: 12px 0 4px !important; }
.fn-push-test { margin: 8px 0; }
.fn-invite { background: var(--fn-soft, #f8fafc); border: 1px solid #e2e8f0; border-radius: 12px; padding: 14px; margin-bottom: 22px; }
.fn-invite-row { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-top: 8px; }
.fn-cal-sub { margin-top: 18px; padding-top: 14px; border-top: 1px solid #e2e8f0; }
.fn-print-choices { display: flex; flex-direction: column; gap: 10px; margin-bottom: 12px; }
.fn-print-choices .fn-btn { justify-content: flex-start; white-space: normal; text-align: left; }
.fn-start-from { border: 0; padding: 0; margin: 0 0 14px; min-width: 0; }
.fn-start-option-row { display: flex; align-items: flex-start; justify-content: space-between; gap: 8px; }
.fn-start-option { display: flex; gap: 10px; align-items: flex-start; padding: 8px 0; cursor: pointer; flex: 1; min-width: 0; }
.fn-start-option input { margin-top: 4px; flex-shrink: 0; }
.fn-start-option > span { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.fn-start-option-row .fn-link-btn { margin-top: 8px; }
.fn-cal-sub .fn-invite-row + .fn-search-note { margin-top: 8px; }
.fn-invite-url { flex: 1 1 220px; min-width: 0; font-size: 14px; }
.fn-invite-meta { justify-content: space-between; font-size: 14px; color: #334155; }
.fn-invite-role { width: auto !important; min-height: 36px !important; padding: 4px 8px !important; font-size: 14px !important; display: inline-block; }
.fn-invite-code { font-family: ui-monospace, Menlo, Consolas, monospace; letter-spacing: .08em; }
.fn-invite-qr { display: flex; flex-direction: column; align-items: center; margin: 12px 0 4px; }
.fn-qr { border: 1px solid #e2e8f0; border-radius: 8px; background: #fff; }
.fn-link-btn { border: none; background: none; padding: 0; color: var(--fn-accent-ink, #0369a1); font-weight: 600; font-size: 14px; cursor: pointer; text-decoration: underline; }
.fn-join-hint { margin: 14px 0 0; text-align: center; }
.fn-wiz { max-width: 640px; margin: 8px auto 24px; background: #fff; border: 1px solid var(--fn-line, #e2e8f0); border-radius: 18px; padding: 24px; box-shadow: 0 10px 30px -18px rgba(15,23,42,.4); }
.fn-wiz h2 { margin: 0 0 8px; font-size: 22px; color: var(--fn-ink, #0f172a); }
.fn-wiz-hero { font-size: 44px; line-height: 1; margin-bottom: 10px; }
.fn-wiz-lead { color: #475569; font-size: 15px; margin: 0 0 16px; }
.fn-wiz-choices { display: flex; flex-wrap: wrap; gap: 10px; margin: 18px 0 8px; }
.fn-wiz-choices .fn-btn { flex: 1 1 200px; }
.fn-wiz-skip { display: inline-block; margin-top: 10px; font-size: 14px; }
.fn-wiz-steps { display: flex; gap: 6px; list-style: none; padding: 0; margin: 0 0 18px; font-size: 13px; color: #475569; }
.fn-wiz-steps li { display: flex; align-items: center; gap: 6px; flex: 1; }
.fn-wiz-steps li.is-now { color: var(--fn-ink, #0f172a); font-weight: 700; }
.fn-wiz-dot { display: inline-flex; align-items: center; justify-content: center; width: 24px; height: 24px; border-radius: 50%; background: #e2e8f0; font-size: 12px; flex: none; }
.fn-wiz-steps li.is-now .fn-wiz-dot { background: var(--fn-accent, #0284c7); color: #fff; }
.fn-wiz-steps li.is-done .fn-wiz-dot { background: #16a34a; color: #fff; }
.fn-wiz-preview { display: flex; align-items: center; gap: 12px; padding: 14px 16px; border-radius: 14px; color: #fff; font-size: 18px; font-weight: 700; margin-bottom: 14px; text-shadow: 0 1px 2px rgba(0,0,0,.25); }
.fn-wiz-swatches { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.fn-swatch { width: 36px; height: 36px; border-radius: 50%; border: 2px solid #fff; box-shadow: 0 0 0 1px #cbd5e1; cursor: pointer; }
.fn-swatch.is-on { box-shadow: 0 0 0 3px var(--fn-ink, #0f172a); }
.fn-swatch-picker { width: 40px; height: 36px; padding: 0; border: 1px solid #cbd5e1; border-radius: 8px; background: #fff; cursor: pointer; }
.fn-wiz-tpls { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 8px; margin-bottom: 8px; }
.fn-wiz-tpl { display: flex; gap: 10px; align-items: flex-start; padding: 10px 12px; border: 1px solid var(--fn-line, #e2e8f0); border-radius: 12px; cursor: pointer; background: #fff; }
.fn-wiz-tpl.is-on { border-color: var(--fn-accent, #0284c7); background: #f0f9ff; }
.fn-wiz-tpl input { margin-top: 4px; }
.fn-wiz-tpl-icon { font-size: 22px; line-height: 1.2; }
.fn-wiz-tpl-text { display: flex; flex-direction: column; gap: 2px; font-size: 13px; color: #475569; }
.fn-wiz-tpl-text strong { font-size: 15px; color: var(--fn-ink, #0f172a); }
@media (max-width: 600px) { .fn-wiz { padding: 18px 16px; border-radius: 14px; } .fn-wiz-steps { font-size: 12px; } }
.fn-logo { display: inline-flex; align-items: center; justify-content: center; flex: none; border-radius: 14px; overflow: hidden; line-height: 1; }
.fn-logo-img { object-fit: cover; background: #fff; }
.fn-logo-emoji { background: var(--fn-soft, #f8fafc); border: 1px solid var(--fn-line, #e2e8f0); }
.fn-logo-letter { background: var(--fn-accent, #0284c7); color: var(--fn-accent-text, #fff); font-weight: 700; }
.fn-ws-tile-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 8px; position: relative; z-index: 1; }
.fn-ws-tile-logo { box-shadow: 0 2px 6px rgba(15,23,42,.2); }
.fn-ws-card { background: #fff; border: 1px solid var(--fn-line, #e2e8f0); border-radius: 16px; padding: 16px; margin-bottom: 18px; box-shadow: 0 4px 14px -10px rgba(15,23,42,.35); }
.fn-ws-card-top { display: flex; gap: 14px; align-items: flex-start; }
.fn-ws-card-text { flex: 1; min-width: 0; }
.fn-ws-card-name { margin: 2px 0 2px; font-size: 19px; line-height: 1.25; color: var(--fn-ink, #0f172a); word-break: break-word; }
.fn-ws-card-about { margin: 0 0 6px; color: #334155; font-size: 14px; white-space: pre-line; }
.fn-ws-card-members { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px; }
.fn-member-chip { font-size: 12px; padding: 3px 9px; border-radius: 999px; background: var(--fn-soft, #f1f5f9); border: 1px solid var(--fn-line, #e2e8f0); color: #475569; max-width: 160px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.fn-member-more { font-style: italic; }
.fn-ws-card-edit { flex: none; min-height: 34px !important; font-size: 13px !important; }
.fn-ws-card-pins { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 14px; padding-top: 12px; border-top: 1px solid var(--fn-line, #e2e8f0); }
.fn-pin { display: inline-flex; align-items: center; gap: 6px; padding: 8px 12px; border-radius: 10px; border: 1px solid var(--fn-line, #e2e8f0); background: var(--fn-soft, #f8fafc); color: var(--fn-ink, #0f172a); font-size: 14px; font-weight: 600; cursor: pointer; max-width: 100%; }
.fn-pin:hover { border-color: #94a3b8; }
.fn-logo-edit { display: flex; gap: 12px; align-items: center; margin-bottom: 10px; }
.fn-logo-actions { display: flex; flex-wrap: wrap; gap: 8px; }
.fn-emoji-row { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 8px; }
.fn-emoji-btn { width: 40px; height: 40px; border-radius: 10px; border: 1px solid var(--fn-line, #e2e8f0); background: #fff; font-size: 20px; cursor: pointer; }
.fn-emoji-btn.is-on { border-color: var(--fn-accent, #0284c7); box-shadow: 0 0 0 2px var(--fn-accent, #0284c7); }
.fn-pin-pick { max-height: 260px; overflow-y: auto; border: 1px solid var(--fn-line, #e2e8f0); border-radius: 10px; padding: 8px 10px; }
.fn-pin-pick fieldset { border: 0; margin: 0 0 8px; padding: 0; }
.fn-pin-pick legend { font-size: 13px; font-weight: 600; color: #475569; padding: 0; margin-bottom: 4px; }
.fn-pin-opt { display: flex; gap: 8px; align-items: center; padding: 5px 2px; font-size: 14px; cursor: pointer; }
@media (max-width: 600px) { .fn-ws-card { padding: 14px; } .fn-ws-card-name { font-size: 17px; } }
.fn-add-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(120px, 1fr)); gap: 8px; }
.fn-add-tile { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 4px; min-height: 76px; padding: 10px; border: 1px solid #e2e8f0; border-radius: 10px; background: #fff; color: #0f172a; font-size: 14px; font-weight: 600; cursor: pointer; }
.fn-add-tile:hover { border-color: var(--fn-accent, #0284c7); background: #f8fafc; }
.fn-add-tile span:first-child { font-size: 22px; }
.fn-search-form { display: flex; gap: 8px; margin-bottom: 12px; }
.fn-search-results { list-style: none; margin: 0 !important; padding: 0 !important; display: flex; flex-direction: column; }
.fn-search-hit { display: flex; flex-direction: column; gap: 3px; width: 100%; padding: 10px 6px; border: none; border-bottom: 1px solid #f1f5f9; background: none; text-align: left; cursor: pointer; color: #0f172a; font-size: 15px; }
.fn-search-hit:hover { background: #f8fafc; }
.fn-search-title { font-weight: 700; }
.fn-search-where { font-size: 12px; color: #475569; }
.fn-search-snippet { font-size: 13px; color: #334155; overflow-wrap: anywhere; }
.fn-search-snippet mark { background: #fef08a; color: inherit; padding: 0 1px; border-radius: 2px; }
.fn-search-note { color: #475569; font-size: 14px; margin: 6px 0; }
.fn-portal { max-width: none !important; margin: 0 !important; }
.fn-app-container { --fn-accent: #0369a1; --fn-accent-text: #fff; --fn-accent-ink: #0369a1; --fn-radius: 12px; --fn-ink: #0f172a; --fn-muted: #475569; --fn-line: #e2e8f0; --fn-soft: #f8fafc;
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; color: var(--fn-ink); -webkit-font-smoothing: antialiased; }
.fn-app-container *, .fn-app-container *::before, .fn-app-container *::after { box-sizing: border-box; }
.fn-app-container button { font-family: inherit; -webkit-tap-highlight-color: transparent; touch-action: manipulation; }
.fn-app-container button:focus-visible, .fn-app-container a:focus-visible, .fn-app-container [tabindex]:focus-visible { outline: 3px solid color-mix(in srgb, var(--fn-accent) 55%, white); outline-offset: 2px; }
.fn-app-container input, .fn-app-container select, .fn-app-container textarea { font-family: inherit; }

/* Buttons */
.fn-btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; min-height: 40px; padding: 8px 16px; border-radius: 10px; border: 1px solid #cbd5e1; background: #fff; color: #334155; font-weight: 600; font-size: 14px; line-height: 1.2; cursor: pointer; transition: background .15s, border-color .15s, box-shadow .15s, transform .1s; white-space: nowrap; text-decoration: none; }
.fn-btn:active { transform: scale(.97); }
.fn-btn:disabled { opacity: .55; cursor: default; }
.fn-btn-primary { background: var(--fn-accent); color: var(--fn-accent-text); border-color: transparent; box-shadow: 0 1px 2px rgba(15,23,42,.12); }
.fn-btn.fn-btn-primary:hover { background: var(--fn-accent); filter: brightness(1.07); border-color: transparent; }
.fn-btn-danger { color: #dc2626; border-color: #fecaca; }
.fn-btn.fn-btn-danger:hover { background: #fef2f2; border-color: #fca5a5; }
.fn-btn-block { width: 100%; }
.fn-btn-lg { min-height: 48px; font-size: 16px; }
.fn-icon-btn { display: inline-flex; align-items: center; justify-content: center; width: 40px; height: 40px; border-radius: 10px; border: none; background: transparent; color: inherit; cursor: pointer; transition: background .15s, transform .1s; flex-shrink: 0; padding: 0; }
.fn-icon-btn:hover { background: rgba(100,116,139,.12); }
.fn-icon-btn:active { transform: scale(.92); }

/* App bar (sticky, workspace colored) */
.fn-appbar { position: sticky; top: var(--fn-sticky-top, 0px); z-index: 50; display: flex; align-items: center; gap: 8px; min-height: 60px; padding: 10px 14px; background: var(--fn-accent); color: var(--fn-accent-text); border-radius: var(--fn-radius); box-shadow: 0 4px 14px -6px rgba(15,23,42,.35); transition: background-color .3s, color .3s; }
.fn-appbar .fn-icon-btn:hover { background: rgba(255,255,255,.18); }
.fn-appbar.is-light .fn-icon-btn:hover { background: rgba(0,0,0,.08); }
.fn-appbar-title { flex: 1; min-width: 0; display: flex; flex-direction: column; justify-content: center; }
.fn-appbar-title h2 { margin: 0 !important; padding: 0 !important; font-size: 20px !important; line-height: 1.25 !important; font-weight: 700 !important; color: inherit !important; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; letter-spacing: -.01em; }
.fn-appbar-sub { font-size: 12px; opacity: .8; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.fn-appbar-actions { display: flex; align-items: center; gap: 6px; flex-shrink: 0; }
/* Narrow theme columns: keep every app bar button reachable by dropping labels, then crumbs */
.fn-appbar { container: fnbar / inline-size; }
@container fnbar (max-width: 780px) { .fn-appbar-btn-label { display: none; } .fn-appbar-actions .fn-appbar-btn { padding: 6px 9px; } }
@container fnbar (max-width: 520px) { .fn-crumbs { display: none; } .fn-back-label { display: none; } .fn-back-pill { padding-right: 6px; } }
.fn-appbar-btn { display: inline-flex; align-items: center; gap: 6px; min-height: 38px; padding: 6px 12px; border-radius: 10px; border: none; background: rgba(255,255,255,.18); color: inherit; font-weight: 600; font-size: 14px; cursor: pointer; transition: background .15s; white-space: nowrap; }
.fn-appbar-btn:hover { background: rgba(255,255,255,.28); }
.fn-appbar.is-light .fn-appbar-btn { background: rgba(0,0,0,.07); }
.fn-appbar.is-light .fn-appbar-btn:hover { background: rgba(0,0,0,.12); }
.fn-crumbs { display: flex; align-items: center; flex-wrap: nowrap; gap: 2px; min-width: 0; font-size: 13px; opacity: .95; margin-left: -4px; }
.fn-crumb { background: none; border: none; color: inherit; padding: 2px 6px; font-weight: 600; text-decoration: underline; text-decoration-color: rgba(255,255,255,.35); text-underline-offset: 3px; border-radius: 6px; cursor: pointer; font-size: 13px; white-space: nowrap; max-width: 220px; overflow: hidden; text-overflow: ellipsis; }
.fn-crumb:hover { background: rgba(255,255,255,.18); text-decoration: underline; }
.fn-crumb-sep { opacity: .6; display: inline-flex; }

/* Labeled back button in the app bar */
.fn-back-pill { display: inline-flex; align-items: center; gap: 2px; min-height: 40px; max-width: 220px; padding: 6px 12px 6px 6px; border: none; border-radius: 999px; background: rgba(0,0,0,.16); color: inherit; font-weight: 600; font-size: 15px; cursor: pointer; flex-shrink: 0; transition: background .15s, transform .1s; }
.fn-back-pill:active { transform: scale(.96); }
.fn-appbar.is-light .fn-back-pill { background: rgba(0,0,0,.08); }
.fn-back-label { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
@media (hover: hover) { .fn-back-pill:hover { background: rgba(0,0,0,.24); } .fn-appbar.is-light .fn-back-pill:hover { background: rgba(0,0,0,.14); } }

/* Phone breadcrumb trail under the app bar */
.fn-trail { display: flex; align-items: center; gap: 2px; overflow-x: auto; scrollbar-width: none; margin: -4px 0 14px; white-space: nowrap; }
.fn-trail::-webkit-scrollbar { display: none; }
.fn-trail button { display: inline-flex; align-items: center; gap: 5px; min-height: 36px; min-width: 36px; justify-content: center; padding: 4px 10px; max-width: 160px; overflow: hidden; text-overflow: ellipsis; border: none; border-radius: 999px; background: #eef2f7; color: #334155; font-size: 14px; font-weight: 600; cursor: pointer; flex-shrink: 0; }
.fn-trail button:active { background: #e2e8f0; }
.fn-trail-here { display: inline-flex; align-items: center; gap: 5px; padding: 4px 10px; font-size: 14px; font-weight: 700; color: var(--fn-ink); flex-shrink: 0; }
.fn-trail-sep { color: #94a3b8; display: inline-flex; flex-shrink: 0; }

/* Layout */
.fn-layout { display: flex; gap: 20px; margin-top: 16px; align-items: flex-start; }
.fn-sidebar { width: 260px; flex-shrink: 0; position: sticky; top: calc(var(--fn-sticky-top, 0px) + 76px); max-height: calc(100vh - var(--fn-sticky-top, 0px) - 92px); overflow-y: auto; background: #f1f5f9; border-radius: var(--fn-radius); padding: 14px; }
.fn-sidebar-head { display: flex; align-items: center; justify-content: space-between; margin: 0 0 8px 4px; }
.fn-sidebar-head h3 { margin: 0 !important; font-size: 12px !important; letter-spacing: .08em; text-transform: uppercase; color: var(--fn-muted) !important; font-weight: 700 !important; }
.fn-folder-nav { list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; gap: 2px; }
/* Themes style lists in the page content (Divi: bullets, numbers and an indent): the app's own lists have none. */
#family-notebook-root ul[class*="fn-"], #family-notebook-root ol[class*="fn-"] { list-style: none; }
#family-notebook-root .fn-folder-nav { padding: 0; margin: 0; }
.fn-folder-link { width: 100%; display: flex; align-items: center; gap: 10px; padding: 10px 12px; border-radius: 10px; border: none; background: transparent; color: #334155; font-size: 15px; text-align: left; cursor: pointer; transition: background .15s, color .15s; position: relative; }
.fn-folder-link.is-active { background: #fff; color: var(--fn-ink); font-weight: 700; box-shadow: 0 1px 3px rgba(15,23,42,.08); }
.fn-folder-link.is-active::before { content: ''; position: absolute; left: 0; top: 8px; bottom: 8px; width: 4px; border-radius: 4px; background: var(--fn-accent); }
.fn-folder-name { flex: 1; min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.fn-count { font-size: 12px; font-weight: 600; color: var(--fn-muted); background: rgba(100,116,139,.12); border-radius: 999px; padding: 1px 8px; min-width: 24px; text-align: center; }
.fn-main { flex: 1; min-width: 0; background: #fff; border: 1px solid var(--fn-line); border-radius: var(--fn-radius); padding: 28px; min-height: 480px; box-shadow: 0 1px 2px rgba(15,23,42,.04); }

/* Section header inside main */
.fn-section-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; padding-bottom: 16px; margin-bottom: 18px; border-bottom: 1px solid var(--fn-line); }
.fn-section-head h3 { margin: 0 !important; font-size: 24px !important; line-height: 1.2 !important; color: var(--fn-ink) !important; font-weight: 700 !important; letter-spacing: -.01em; }
.fn-section-head .fn-sub { color: var(--fn-muted); font-size: 13px; margin-top: 2px; }
.fn-section-actions { display: flex; gap: 8px; align-items: center; }

/* Rows (folders on phones, notes everywhere) */
.fn-list { display: flex; flex-direction: column; gap: 10px; }
.fn-row { display: flex; align-items: center; gap: 12px; width: 100%; min-height: 64px; padding: 12px 8px 12px 16px; border-radius: var(--fn-radius); border: 1px solid var(--fn-line); background: #fff; color: var(--fn-ink); text-align: left; cursor: pointer; transition: border-color .15s, box-shadow .15s, transform .12s, background .15s; -webkit-tap-highlight-color: transparent; }
.fn-row:active { transform: scale(.99); background: var(--fn-soft); }
.fn-row-icon { font-size: 26px; line-height: 1; width: 40px; height: 40px; border-radius: 10px; display: flex; align-items: center; justify-content: center; background: color-mix(in srgb, var(--fn-accent) 12%, white); flex-shrink: 0; }
.fn-row-text { flex: 1; min-width: 0; }
.fn-row-title { font-size: 17px; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.fn-row-meta { font-size: 13px; color: var(--fn-muted); margin-top: 2px; }
.fn-row-chev { color: #94a3b8; display: flex; flex-shrink: 0; }
.fn-row .fn-icon-btn { color: var(--fn-muted); }

/* Folder cards (desktop overview) */
.fn-card-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: 14px; }
.fn-card { display: flex; flex-direction: column; align-items: flex-start; gap: 10px; padding: 18px; border-radius: var(--fn-radius); border: 1px solid var(--fn-line); background: #fff; cursor: pointer; text-align: left; color: var(--fn-ink); transition: border-color .15s, box-shadow .15s, transform .12s; }
.fn-card-title { font-weight: 700; font-size: 16px; word-break: break-word; }

/* Empty states */
.fn-empty { text-align: center; color: var(--fn-muted); padding: 36px 16px; }
.fn-empty-icon { font-size: 44px; display: block; margin-bottom: 8px; }
.fn-empty h3 { margin: 0 0 6px !important; color: var(--fn-ink) !important; font-size: 19px !important; }
.fn-empty p { margin: 0 0 16px; }

/* Forms */
.fn-field { display: flex; flex-direction: column; gap: 6px; }
.fn-label { font-size: 12px; font-weight: 700; color: var(--fn-muted); text-transform: uppercase; letter-spacing: .05em; }
.fn-input { width: 100%; min-height: 44px; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 10px; font-size: 16px; background: #fff; color: var(--fn-ink); transition: border-color .15s, box-shadow .15s; }
.fn-input:focus { outline: none; border-color: var(--fn-accent-ink, var(--fn-accent)); box-shadow: 0 0 0 3px color-mix(in srgb, var(--fn-accent) 22%, transparent); }
.fn-form { display: flex; flex-direction: column; gap: 14px; }
.fn-form-actions { display: flex; gap: 10px; margin-top: 4px; }
.fn-form-actions .fn-btn { flex: 1; min-height: 46px; }
.fn-seg { display: flex; gap: 6px; padding: 4px; background: #f1f5f9; border-radius: 12px; }
.fn-seg button { flex: 1; min-height: 40px; border: none; border-radius: 9px; background: transparent; font-weight: 600; color: var(--fn-muted); cursor: pointer; font-size: 14px; }
.fn-seg button.is-on { background: #fff; color: var(--fn-ink); box-shadow: 0 1px 3px rgba(15,23,42,.12); }

/* Sheets */
.fn-sheet-overlay { position: fixed; inset: 0; z-index: 1000000; background: rgba(15,23,42,.5); display: flex; align-items: center; justify-content: center; padding: 20px; animation: fnFade .18s ease-out; -webkit-backdrop-filter: blur(2px); backdrop-filter: blur(2px); }
.fn-sheet { width: 100%; max-width: 440px; max-height: calc(100vh - 40px); overflow-y: auto; background: #fff; border-radius: 16px; box-shadow: 0 24px 48px -12px rgba(15,23,42,.35); animation: fnPop .2s cubic-bezier(.2,.9,.3,1.2); color: var(--fn-ink, #0f172a); font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; }
.fn-sheet-wide { max-width: 560px; }
.fn-sheet-grip { display: none; }
.fn-sheet-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 18px 16px 4px 22px; }
.fn-sheet-head h3 { margin: 0 !important; font-size: 19px !important; color: #0f172a !important; font-weight: 700 !important; }
.fn-sheet-head .fn-icon-btn { color: #475569; }
.fn-sheet-body { padding: 12px 22px 22px; }
.fn-action-list { display: flex; flex-direction: column; }
.fn-action-row { display: flex; align-items: center; gap: 14px; min-height: 54px; padding: 0 6px; border: none; border-bottom: 1px solid #f1f5f9; background: none; font-size: 17px; color: #0f172a; text-align: left; cursor: pointer; }
.fn-action-row:last-child { border-bottom: none; }
.fn-action-row:active { background: #f8fafc; }
.fn-action-row.is-danger, .fn-menu-item.is-danger { color: #dc2626; }
.fn-menu-wrap { position: relative; display: inline-flex; }
.fn-menu { position: absolute; top: calc(100% + 6px); z-index: 1000; min-width: 210px; padding: 6px; background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; box-shadow: 0 16px 36px -12px rgba(15,23,42,.35); animation: fnPop .14s ease-out; color: #0f172a; max-height: min(70vh, 480px); overflow-y: auto; overscroll-behavior: contain; }
.fn-menu-right { right: 0; } .fn-menu-left { left: 0; }
.fn-menu-item { display: flex; align-items: center; gap: 10px; width: 100%; padding: 9px 12px; border: none; background: none; border-radius: 8px; font-size: 14px; color: #0f172a; text-align: left; cursor: pointer; white-space: nowrap; }
.fn-menu-item:hover { background: #f1f5f9; }
.fn-menu-icon { width: 20px; text-align: center; display: inline-flex; justify-content: center; }

/* Floating add button */
.fn-fab { position: fixed; right: max(22px, env(safe-area-inset-right)); bottom: calc(22px + env(safe-area-inset-bottom)); z-index: 9999; width: 60px; height: 60px; border-radius: 50%; border: none; background: var(--fn-accent); color: var(--fn-accent-text); display: flex; align-items: center; justify-content: center; box-shadow: 0 10px 24px -6px rgba(15,23,42,.45); cursor: pointer; transition: transform .15s, box-shadow .15s; }
.fn-fab:active { transform: scale(.94); }

/* Workspace tiles (dashboard) */
.fn-dash-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; padding: 6px 0 18px; margin-bottom: 18px; border-bottom: 1px solid var(--fn-line); }
.fn-dash-head h1 { margin: 0 !important; font-size: 26px !important; line-height: 1.2 !important; color: var(--fn-ink) !important; font-weight: 800 !important; letter-spacing: -.02em; }
.fn-dash-head .fn-app-title { display: flex; align-items: center; gap: 12px; min-width: 0; }
.fn-app-icon { width: 40px; height: 40px; border-radius: 10px; object-fit: cover; flex: none; }
.fn-dash-sub { color: var(--fn-muted); font-size: 14px; margin: 0 0 14px; font-weight: 600; }
.fn-ws-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 16px; }
.fn-ws-tile { position: relative; display: flex; flex-direction: column; justify-content: space-between; min-height: 128px; padding: 18px; border-radius: 16px; border: none; text-align: left; cursor: pointer; font-size: 19px; font-weight: 700; overflow: hidden; transition: transform .15s, box-shadow .15s; box-shadow: 0 6px 18px -10px rgba(15,23,42,.45); }
.fn-ws-tile::after { content: ''; position: absolute; right: -30px; top: -30px; width: 120px; height: 120px; border-radius: 50%; background: rgba(255,255,255,.12); pointer-events: none; }
.fn-ws-tile:active { transform: scale(.98); }
.fn-ws-role { font-size: 12px; font-weight: 600; opacity: .85; text-transform: capitalize; }
.fn-ws-name { word-break: break-word; line-height: 1.25; }
.fn-ws-new { background: #f8fafc; color: var(--fn-muted); border: 2px dashed #cbd5e1; box-shadow: none; align-items: center; justify-content: center; font-size: 16px; gap: 6px; text-align: center; }
.fn-ws-new::after { display: none; }
.fn-ws-new:hover { border-color: #94a3b8; color: #334155; box-shadow: none; }

/* Hover effects only where there is a real pointer (no sticky hover after a tap) */
@media (hover: hover) {
.fn-row:hover { border-color: color-mix(in srgb, var(--fn-accent) 45%, #e2e8f0); box-shadow: 0 6px 16px -8px rgba(15,23,42,.25); transform: translateY(-1px); }
.fn-card:hover { border-color: color-mix(in srgb, var(--fn-accent) 45%, #e2e8f0); box-shadow: 0 10px 24px -12px rgba(15,23,42,.3); transform: translateY(-2px); }
.fn-ws-tile:hover { transform: translateY(-3px); box-shadow: 0 16px 30px -12px rgba(15,23,42,.5); }
.fn-fab:hover { transform: translateY(-2px) scale(1.04); box-shadow: 0 14px 28px -8px rgba(15,23,42,.5); }
.fn-folder-link:hover { background: rgba(255,255,255,.75); }
.fn-btn:hover { background: var(--fn-soft); border-color: #94a3b8; }
}

/* View transitions */
@keyframes fnFade { from { opacity: 0; } to { opacity: 1; } }
@keyframes fnPop { from { opacity: 0; transform: translateY(8px) scale(.98); } to { opacity: 1; transform: none; } }
@keyframes fnSheetUp { from { transform: translateY(100%); } to { transform: none; } }
@keyframes fnInRight { from { opacity: .4; transform: translateX(28px); } to { opacity: 1; transform: none; } }
@keyframes fnInLeft { from { opacity: .4; transform: translateX(-28px); } to { opacity: 1; transform: none; } }
.fn-view-forward { animation: fnInRight .22s ease-out; }
.fn-view-back { animation: fnInLeft .22s ease-out; }
.fn-view-none, .fn-view-fade { animation: fnFade .2s ease-out; }

.fn-skeleton { border-radius: 12px; background: linear-gradient(90deg, #f1f5f9 25%, #e2e8f0 37%, #f1f5f9 63%); background-size: 400% 100%; animation: fnShimmer 1.4s ease infinite; }
@keyframes fnShimmer { 0% { background-position: 100% 50%; } 100% { background-position: 0 50%; } }

/* Phones */
@media (max-width: 767px) {
    .fn-back-pill { max-width: 42%; font-size: 14px; }
    .fn-appbar-title h2 { font-size: 18px !important; }
    .fn-appbar { min-height: 56px; padding: 6px 6px 6px 4px; padding-top: max(6px, env(safe-area-inset-top)); }
    .fn-body-mobile { padding: 16px 14px calc(110px + env(safe-area-inset-bottom)); }
    .fn-section-head h3 { font-size: 22px !important; }
    .fn-section-head { padding-bottom: 12px; margin-bottom: 14px; }
    .fn-sheet-overlay { align-items: flex-end; padding: 0; }
    .fn-sheet { max-width: none; border-radius: 20px 20px 0 0; max-height: 88vh; animation: fnSheetUp .26s cubic-bezier(.2,.9,.3,1); padding-bottom: env(safe-area-inset-bottom); }
    .fn-sheet-grip { display: block; width: 40px; height: 5px; border-radius: 3px; background: #cbd5e1; margin: 8px auto 0; }
    .fn-sheet-head { padding-top: 10px; }
    .fn-ws-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
    .fn-ws-tile { min-height: 112px; font-size: 17px; padding: 16px; }
    .fn-row { min-height: 68px; }
    .fn-dash-head h1 { font-size: 24px !important; }
}
.fn-edge .fn-appbar { border-radius: 0; }
.fn-fab { right: calc(var(--fn-fab-right, 0px) + max(22px, env(safe-area-inset-right))); }
/* 16 px fields on phones, so iPhones don't zoom in when a field gets focus. */
@media (max-width: 767px) {
    .fn-app-container input:not([type=checkbox]):not([type=radio]):not([type=color]):not([type=range]):not([type=file]),
    .fn-app-container textarea, .fn-app-container select, .fn-app-container [contenteditable=true] { font-size: 16px !important; }
}
@media (prefers-reduced-motion: reduce) {
    .fn-app-container *, .fn-sheet-overlay, .fn-sheet, .fn-menu { animation: none !important; transition: none !important; }
}
@media print {
    .fn-appbar, .fn-sidebar, .fn-fab { display: none !important; }
    .fn-main { border: none !important; padding: 0 !important; box-shadow: none !important; }
}
`;

export const noteToolbarStyles = `
.fn-note-toolbar { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; margin-bottom: 18px; }
.fn-note-mode { font-weight: 600; color: #475569; font-size: 14px; }
.fn-note-tools { display: flex; gap: 8px; flex-wrap: wrap; }
@media (max-width: 767px) { .fn-hide-narrow { display: none !important; } .fn-note-toolbar { margin-bottom: 12px; } }
`;
