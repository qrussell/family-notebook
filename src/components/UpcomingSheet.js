/**
 * Upcoming: every date in the workspace for the next 60 days, from Dates
 * blocks and date chips in text, grouped Today / This week / Later.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { useState, useEffect } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { Sheet } from './ui';
import { relativeDay } from './TextInserts';
import { DateBadge, formatTime, repeatLabel, isoDay } from '../blocks/DatesBlock';

const DAYS = 60;

export const fetchUpcoming = (workspaceId) => apiFetch({ path: `/family-notebook/v1/upcoming?workspace_id=${workspaceId}&days=${DAYS}&today=${isoDay(new Date())}` });

/** How many dates are inside their reminder window, for the badge. */
export const useSoonCount = (workspaceId, refreshKey) => {
    const [count, setCount] = useState(0);
    useEffect(() => {
        let live = true;
        if (typeof navigator !== 'undefined' && navigator.onLine === false) return undefined;
        fetchUpcoming(workspaceId).then(list => { if (live) setCount(list.filter(d => d.soon).length); }).catch(() => {});
        return () => { live = false; };
    }, [workspaceId, refreshKey]);
    return count;
};

export const CalendarIcon = ({ size = 18 }) => (
    <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
        <rect x="3" y="4.5" width="18" height="17" rx="2.5" /><line x1="3" y1="9.5" x2="21" y2="9.5" /><line x1="8" y1="2.5" x2="8" y2="6.5" /><line x1="16" y1="2.5" x2="16" y2="6.5" />
    </svg>
);

export const UpcomingButton = ({ onClick, isMobile, count = 0 }) => {
    const badge = count > 0 && <span className="fn-badge" aria-hidden="true">{count}</span>;
    const label = count > 0 ? sprintf(_n('Upcoming, %d soon', 'Upcoming, %d soon', count, 'family-notebook'), count) : __('Upcoming', 'family-notebook');
    return isMobile ? (
        <button type="button" className="fn-icon-btn fn-has-badge" onClick={onClick} aria-label={label} title={label}><CalendarIcon size={20} />{badge}</button>
    ) : (
        <button type="button" className="fn-appbar-btn fn-has-badge fn-upcoming-btn" onClick={onClick} title={label} aria-label={label}><CalendarIcon />{badge}</button>
    );
};


/**
 * Subscribe in a calendar app: a private address with the person's dates from every
 * workspace they belong to (includes/calendar-feed.php). Made when first asked for.
 */
export const CalendarSubscribe = () => {
    const [open, setOpen] = useState(false);
    const [data, setData] = useState(null);
    const [error, setError] = useState('');
    const [copied, setCopied] = useState(false);
    const call = (opts) => apiFetch(opts).then(setData).catch(err => setError((err && err.message) || __('Could not load the calendar address.', 'family-notebook')));
    const show = () => {
        setOpen(true);
        if (!data || !data.url) call({ path: '/family-notebook/v1/me/calendar?create=1' });
    };
    const copy = () => {
        const done = () => { setCopied(true); setTimeout(() => setCopied(false), 2000); };
        if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(data.url).then(done).catch(() => window.prompt(__('Copy this address:', 'family-notebook'), data.url));
        else window.prompt(__('Copy this address:', 'family-notebook'), data.url);
    };
    const reset = () => {
        if (!window.confirm(__('Make a new address? Calendars that use the current one stop getting your dates until you add the new one.', 'family-notebook'))) return;
        call({ path: '/family-notebook/v1/me/calendar/reset', method: 'POST' });
    };
    const stop = () => {
        if (!window.confirm(__('Turn off the calendar address? Calendars that use it stop getting your dates.', 'family-notebook'))) return;
        call({ path: '/family-notebook/v1/me/calendar', method: 'DELETE' }).then(() => setOpen(false));
    };
    if (window.famnbAppConfig && window.famnbAppConfig.calendarFeed === false) return null;
    if (!open) {
        return (
            <div className="fn-cal-sub">
                <button type="button" className="fn-btn" onClick={show}><CalendarIcon size={16} /> {__('Add to my calendar', 'family-notebook')}</button>
            </div>
        );
    }
    return (
        <div className="fn-cal-sub is-open">
            <div className="fn-label">{__('Add to my calendar', 'family-notebook')}</div>
            {error && <p className="fn-field-error" role="alert">{error}</p>}
            {!error && !data && <p className="fn-search-note">{__('Loading...', 'family-notebook')}</p>}
            {data && !data.enabled && <p className="fn-search-note">{__('Calendar subscriptions are turned off on this site.', 'family-notebook')}</p>}
            {data && data.url && (
                <>
                    <p className="fn-search-note">{__('Your dates from every workspace you are in show up in your phone or computer calendar, and stay up to date. Calendar apps check for changes every few hours.', 'family-notebook')}</p>
                    <div className="fn-invite-row">
                        <a className="fn-btn fn-btn-primary" href={data.webcal}>{__('Subscribe', 'family-notebook')}</a>
                        <a className="fn-btn" href={data.google} target="_blank" rel="noopener noreferrer">{__('Google Calendar', 'family-notebook')}</a>
                    </div>
                    <div className="fn-invite-row">
                        <input className="fn-input fn-invite-url" type="text" readOnly value={data.url} aria-label={__('Calendar address', 'family-notebook')} onFocus={(e) => e.target.select()} />
                        <button type="button" className="fn-btn" onClick={copy}>{copied ? __('Copied', 'family-notebook') : __('Copy', 'family-notebook')}</button>
                    </div>
                    <p className="fn-search-note">{__('Subscribe opens Apple Calendar or Outlook. In other apps, add a calendar "from URL" and paste the address. Keep it private: anyone with it can see your dates.', 'family-notebook')}</p>
                    <div className="fn-invite-row fn-invite-meta">
                        <button type="button" className="fn-link-btn" onClick={reset}>{__('Make a new address', 'family-notebook')}</button>
                        <button type="button" className="fn-link-btn" onClick={stop}>{__('Turn off', 'family-notebook')}</button>
                    </div>
                </>
            )}
        </div>
    );
};

const UpcomingSheet = ({ workspaceId, folders = [], onOpen, onClose }) => {
    const [list, setList] = useState(null);
    const [error, setError] = useState('');
    useEffect(() => {
        fetchUpcoming(workspaceId).then(setList).catch(err => { setList([]); setError((err && err.message) || __('Could not load upcoming dates.', 'family-notebook')); });
    }, [workspaceId]);

    const folderName = (id) => { const f = folders.find(x => Number(x.id) === Number(id)); return f ? f.title : ''; };
    const groups = [
        { id: 'today', label: __('Today', 'family-notebook'), items: (list || []).filter(d => d.in_days === 0) },
        { id: 'week', label: __('Next 7 days', 'family-notebook'), items: (list || []).filter(d => d.in_days > 0 && d.in_days <= 7) },
        { id: 'later', label: __('Later', 'family-notebook'), items: (list || []).filter(d => d.in_days > 7) },
    ].filter(g => g.items.length);

    return (
        <Sheet title={__('Upcoming', 'family-notebook')} onClose={onClose}>
            {list === null && <p className="fn-search-note">{__('Loading...', 'family-notebook')}</p>}
            {error && <p className="fn-field-error" role="alert">{error}</p>}
            {list !== null && !error && list.length === 0 && (
                <p className="fn-search-note">{sprintf(__('Nothing in the next %d days. Add a Dates block to a note, a due date to a checklist item, or a date in any text, and it shows here.', 'family-notebook'), DAYS)}</p>
            )}
            {groups.map(g => (
                <div key={g.id} className="fn-upcoming-group">
                    <h4 className="fn-upcoming-head">{g.label}</h4>
                    <ul className="fn-upcoming-list">
                        {g.items.map((d, i) => (
                            <li key={`${d.note_id}-${d.page_id}-${d.date}-${i}`}>
                                <button type="button" className={`fn-upcoming-row ${d.soon ? 'is-soon' : ''}`} onClick={() => onOpen(d)}>
                                    <DateBadge date={d.date} />
                                    <span className="fn-org-main">
                                        <span className="fn-org-name">{d.title || d.note_title}</span>
                                        <span className="fn-org-meta">{[relativeDay(d.date), formatTime(d.time), repeatLabel(d.repeat), d.mine ? __('For you', 'family-notebook') : (d.who ? sprintf(__('For %s', 'family-notebook'), d.who) : '')].filter(Boolean).join(' · ')}</span>
                                        <span className="fn-org-meta">{[folderName(d.parent_id), d.note_title, d.page_title].filter(Boolean).join(' › ')}</span>
                                    </span>
                                    {d.soon && <span className="fn-soon-pill">{d.in_days === 0 ? __('Today', 'family-notebook') : __('Soon', 'family-notebook')}</span>}
                                </button>
                            </li>
                        ))}
                    </ul>
                </div>
            ))}
            <CalendarSubscribe />
        </Sheet>
    );
};

export default UpcomingSheet;
