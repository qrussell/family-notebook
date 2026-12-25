/**
 * Phone-first pieces (1.3.2, adapted from Professional Notebook): the bottom tab bar on phones
 * (Home, Search, Upcoming, Me), the Me sheet (who you are, email alerts, signed-in devices,
 * install, all workspaces, sign out), the workspace home summary (Coming up, Recently changed)
 * and the workspace switcher.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { useState, useEffect } from '@wordpress/element';
import { Sheet, Icon, ActionMenu } from './ui';
import { CalendarIcon, fetchUpcoming } from './UpcomingSheet';
import { relativeDay } from './TextInserts';
import { DateBadge } from '../blocks/DatesBlock';

const config = () => window.famnbAppConfig || {};

const isTextField = (el) => {
    if (!el || !el.tagName) return false;
    if (el.isContentEditable) return true;
    const tag = el.tagName.toLowerCase();
    if (tag === 'textarea' || tag === 'select') return true;
    if (tag !== 'input') return false;
    return !['checkbox', 'radio', 'button', 'submit', 'reset', 'color', 'range', 'file', 'image'].includes((el.type || '').toLowerCase());
};

/**
 * Adds body class fn-kbd while the on-screen keyboard is (probably) open: a text field has
 * focus, or the visual viewport is much shorter than the window. The tab bar hides then.
 */
export const useKeyboardClass = (enabled) => {
    useEffect(() => {
        if (!enabled) return undefined;
        const body = document.body;
        const vv = window.visualViewport;
        const update = () => {
            const focused = isTextField(document.activeElement);
            const squeezed = vv ? (window.innerHeight - vv.height) > 150 : false;
            body.classList.toggle('fn-kbd', focused || squeezed);
        };
        const later = () => setTimeout(update, 50);
        document.addEventListener('focusin', update);
        document.addEventListener('focusout', later);
        if (vv) vv.addEventListener('resize', update);
        update();
        return () => {
            document.removeEventListener('focusin', update);
            document.removeEventListener('focusout', later);
            if (vv) vv.removeEventListener('resize', update);
            body.classList.remove('fn-kbd');
        };
    }, [enabled]);
};

const Tab = ({ label, icon, on, onClick, badge = 0, badgeLabel }) => (
    <button type="button" className={`fn-tab ${on ? 'is-on' : ''}`} aria-current={on ? 'page' : undefined} onClick={onClick} aria-label={badgeLabel || label}>
        <span className="fn-tab-icon" aria-hidden="true">
            {icon}
            {badge > 0 && <span className="fn-tab-badge">{badge}</span>}
        </span>
        <span className="fn-tab-label" aria-hidden="true">{label}</span>
    </button>
);

/** Bottom tab bar on phones: Home, Search, Upcoming, Me. */
export const PhoneTabs = ({ active = 'home', soonCount = 0, onHome, onSearch, onUpcoming, onMe }) => {
    useKeyboardClass(true);
    const upcomingLabel = soonCount > 0
        /* translators: %d: number of dates coming up soon */
        ? sprintf(_n('Upcoming, %d soon', 'Upcoming, %d soon', soonCount, 'family-notebook'), soonCount)
        : __('Upcoming', 'family-notebook');
    return (
        <nav className="fn-tabs fn-hide-print" aria-label={__('Main', 'family-notebook')}>
            <Tab label={__('Home', 'family-notebook')} icon={Icon.home(22)} on={active === 'home'} onClick={onHome} />
            <Tab label={__('Search', 'family-notebook')} icon={Icon.search(22)} on={active === 'search'} onClick={onSearch} />
            <Tab label={__('Upcoming', 'family-notebook')} icon={<CalendarIcon size={22} />} on={active === 'upcoming'} onClick={onUpcoming} badge={soonCount} badgeLabel={upcomingLabel} />
            <Tab label={__('Me', 'family-notebook')} icon={Icon.user(22)} on={active === 'me'} onClick={onMe} />
        </nav>
    );
};

const isIos = () => /iphone|ipad|ipod/i.test(window.navigator.userAgent);
export const isInstalled = () => !!(window.navigator.standalone || (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches));

/** The Me sheet on phones. */
export const MeSheet = ({ onClose, installPrompt, onInstall, onEmailAlerts, onDevices, onYourData, onAllWorkspaces }) => {
    const me = config().currentUser || {};
    const [iosHelp, setIosHelp] = useState(false);
    const canInstall = !isInstalled() && (installPrompt || isIos());
    const row = (icon, label, onClick, extra = {}) => (
        <button type="button" className={`fn-action-row ${extra.danger ? 'is-danger' : ''}`} onClick={onClick}>
            <span className="fn-menu-icon" aria-hidden="true">{icon}</span>{label}
        </button>
    );
    return (
        <Sheet title={__('Me', 'family-notebook')} onClose={onClose}>
            <div className="fn-me-head">
                <span className="fn-me-avatar" aria-hidden="true">{(me.name || '?').trim().charAt(0).toUpperCase()}</span>
                <span className="fn-me-who">
                    <strong>{me.name}</strong>
                    {me.email && <span>{me.email}</span>}
                </span>
            </div>
            <div className="fn-action-list">
                {row('🗂️', __('All workspaces', 'family-notebook'), onAllWorkspaces)}
                {config().emailAlerts && row('✉️', __('Email Alerts', 'family-notebook'), onEmailAlerts)}
                {row('🔐', __('Signed-in Devices', 'family-notebook'), onDevices)}
                {onYourData && row('📦', __('Your Data', 'family-notebook'), onYourData)}
                {canInstall && row('📱', __('Install App', 'family-notebook'), () => { if (installPrompt) onInstall(); else setIosHelp(!iosHelp); })}
                {iosHelp && (
                    <p className="fn-search-note fn-ios-help">
                        {__('In Safari, tap the Share button, then Add to Home Screen.', 'family-notebook')}
                    </p>
                )}
                {config().logoutUrl && row('🚪', __('Sign out', 'family-notebook'), () => { window.location.href = config().logoutUrl; })}
            </div>
        </Sheet>
    );
};

const ago = (ts) => {
    if (!ts) return '';
    const mins = Math.max(0, Math.round((Date.now() / 1000 - ts) / 60));
    /* translators: %d: minutes */
    if (mins < 60) return mins < 1 ? __('Just now', 'family-notebook') : sprintf(_n('%d minute ago', '%d minutes ago', mins, 'family-notebook'), mins);
    const hours = Math.round(mins / 60);
    /* translators: %d: hours */
    if (hours < 24) return sprintf(_n('%d hour ago', '%d hours ago', hours, 'family-notebook'), hours);
    const days = Math.round(hours / 24);
    /* translators: %d: days */
    return sprintf(_n('%d day ago', '%d days ago', days, 'family-notebook'), days);
};

/**
 * The top of a workspace's home: the next few dates (Coming up) and the notes changed last
 * (Recently changed). Shows nothing until there is something to show.
 */
export const HomeSummary = ({ workspaceId, items = [], folders = [], refreshKey, onOpenDate, onOpenNote, onAllDates }) => {
    const [dates, setDates] = useState(null);
    useEffect(() => {
        let live = true;
        fetchUpcoming(workspaceId).then((list) => { if (live) setDates(Array.isArray(list) ? list : []); }).catch(() => { if (live) setDates([]); });
        return () => { live = false; };
    }, [workspaceId, refreshKey]);
    const folderIds = new Set(folders.map(f => Number(f.id)));
    const folderName = (id) => { const f = folders.find(x => Number(x.id) === Number(id)); return f ? f.title : ''; };
    const recent = items.filter(n => folderIds.has(Number(n.parent_id)) && n.modified)
        .sort((a, b) => b.modified - a.modified).slice(0, 4);
    const next = (dates || []).slice(0, 3);
    if (!next.length && !recent.length) return null;
    return (
        <div className="fn-home-summary">
            {next.length > 0 && (
                <section className="fn-home-card" aria-labelledby="fn-home-dates">
                    <div className="fn-home-card-head">
                        <h3 id="fn-home-dates">{__('Coming up', 'family-notebook')}</h3>
                        {(dates || []).length > next.length && <button type="button" className="fn-link-btn" onClick={onAllDates}>{__('See all', 'family-notebook')}</button>}
                    </div>
                    <ul className="fn-home-list">
                        {next.map((d, i) => (
                            <li key={`${d.note_id}-${d.date}-${i}`}>
                                <button type="button" className="fn-home-row" onClick={() => onOpenDate(d)}>
                                    <DateBadge date={d.date} />
                                    <span className="fn-org-main">
                                        <span className="fn-org-name">{d.title || d.note_title}</span>
                                        <span className="fn-org-meta">{[relativeDay(d.date), d.mine ? __('For you', 'family-notebook') : (d.who ? sprintf(__('For %s', 'family-notebook'), d.who) : '')].filter(Boolean).join(' · ')}</span>
                                    </span>
                                </button>
                            </li>
                        ))}
                    </ul>
                </section>
            )}
            {recent.length > 0 && (
                <section className="fn-home-card" aria-labelledby="fn-home-recent">
                    <div className="fn-home-card-head"><h3 id="fn-home-recent">{__('Recently changed', 'family-notebook')}</h3></div>
                    <ul className="fn-home-list">
                        {recent.map(n => (
                            <li key={n.id}>
                                <button type="button" className="fn-home-row" onClick={() => onOpenNote(n)}>
                                    <span className="fn-row-icon" aria-hidden="true">📝</span>
                                    <span className="fn-org-main">
                                        <span className="fn-org-name">{n.title}</span>
                                        <span className="fn-org-meta">{[folderName(n.parent_id), ago(n.modified)].filter(Boolean).join(' · ')}</span>
                                    </span>
                                </button>
                            </li>
                        ))}
                    </ul>
                </section>
            )}
        </div>
    );
};

/** Switch Workspace on a laptop: a menu of your other workspaces, then All workspaces. */
export const WorkspaceSwitcher = ({ workspaces = [], current, onPick, onAll }) => {
    const others = workspaces.filter(w => String(w.id) !== String(current));
    const items = [
        ...others.map(w => ({ label: w.name, icon: <span className="fn-switch-dot" style={{ background: w.color || '#0284c7' }} />, onClick: () => onPick(w) })),
        { label: __('All workspaces', 'family-notebook'), icon: Icon.grid(16), onClick: onAll },
    ];
    return (
        <ActionMenu items={items} isMobile={false} buttonClass="fn-appbar-btn" label={__('Switch Workspace', 'family-notebook')}
            trigger={<>{Icon.grid(18)} <span className="fn-appbar-btn-label">{__('Switch Workspace', 'family-notebook')}</span></>} />
    );
};

/** Styles for the tab bar, Me sheet, home summary and switcher. */
export const phoneStyles = `
.fn-tabs { position: fixed; left: 0; right: 0; bottom: 0; z-index: 9998; display: flex; background: #fff; border-top: 1px solid var(--fn-line, #e2e8f0); padding: 4px 4px env(safe-area-inset-bottom); box-shadow: 0 -6px 18px -12px rgba(15,23,42,.35); }
.fn-tabs .fn-tab { flex: 1 1 0; min-width: 0; min-height: 56px; margin: 0 !important; padding: 6px 2px 4px !important; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 3px; background: none !important; border: none !important; border-radius: 12px; box-shadow: none !important; color: #475569 !important; font: inherit; font-size: 11px !important; font-weight: 600; line-height: 1.1 !important; text-transform: none !important; letter-spacing: 0 !important; cursor: pointer; }
.fn-tabs .fn-tab.is-on { color: #0f172a !important; }
.fn-tabs .fn-tab.is-on .fn-tab-icon { background: color-mix(in srgb, var(--fn-accent, #0284c7) 18%, transparent); }
.fn-tabs .fn-tab-icon { position: relative; display: flex; align-items: center; justify-content: center; width: 52px; height: 28px; border-radius: 14px; }
.fn-tabs .fn-tab-badge { position: absolute; top: -4px; right: 6px; min-width: 18px; height: 18px; padding: 0 5px; border-radius: 9px; background: #dc2626; color: #fff; font-size: 11px; line-height: 18px; text-align: center; box-sizing: border-box; }
.fn-ws.has-tabs { padding-bottom: calc(68px + env(safe-area-inset-bottom)); }
.fn-ws.has-tabs .fn-fab { bottom: calc(80px + env(safe-area-inset-bottom)); }
body.fn-kbd .fn-tabs, body.fn-text-editing .fn-tabs { display: none !important; }
body.fn-kbd .fn-ws.has-tabs .fn-fab { bottom: calc(22px + env(safe-area-inset-bottom)); }
@media print { .fn-tabs { display: none !important; } }
.fn-me-head { display: flex; align-items: center; gap: 12px; margin: 0 0 14px; }
.fn-me-avatar { flex: none; width: 44px; height: 44px; border-radius: 50%; display: flex; align-items: center; justify-content: center; background: var(--fn-accent, #0284c7); color: var(--fn-accent-text, #fff); font-weight: 700; font-size: 18px; }
.fn-me-who { display: flex; flex-direction: column; min-width: 0; }
.fn-me-who span { color: #475569; font-size: 14px; overflow: hidden; text-overflow: ellipsis; }
.fn-ios-help { margin: 4px 12px 10px !important; }
.fn-home-summary { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 14px; margin: 0 0 20px; }
.fn-home-card { background: #fff; border: 1px solid var(--fn-line, #e2e8f0); border-radius: 12px; padding: 12px 14px; min-width: 0; }
.fn-home-card-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin: 0 0 6px; }
.fn-home-card-head h3 { margin: 0 !important; font-size: 13px !important; text-transform: uppercase; letter-spacing: .05em; color: #475569 !important; }
.fn-home-list { list-style: none !important; margin: 0 !important; padding: 0 !important; }
.fn-home-list li { margin: 0 !important; padding: 0 !important; list-style: none !important; }
.fn-home-row { display: flex; align-items: center; gap: 10px; width: 100%; padding: 8px 4px; margin: 0; background: none; border: none; border-radius: 8px; text-align: left; font: inherit; color: inherit; cursor: pointer; min-width: 0; }
.fn-home-row:hover, .fn-home-row:focus-visible { background: #f1f5f9; }
.fn-link-btn { background: none; border: none; padding: 4px; color: #0369a1; font: inherit; font-size: 14px; cursor: pointer; text-decoration: underline; }
.fn-switch-dot { display: inline-block; width: 12px; height: 12px; border-radius: 50%; vertical-align: middle; }
@media (max-width: 767px) {
    .fn-app-container input:not([type=checkbox]):not([type=radio]):not([type=color]):not([type=range]):not([type=file]),
    .fn-app-container textarea, .fn-app-container select { font-size: 16px !important; }
}
`;
