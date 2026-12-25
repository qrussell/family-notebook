/**
 * Email alerts: each person picks which emails they get. Saved per person,
 * for all their workspaces.
 */
import { __ } from '@wordpress/i18n';
import { useState, useEffect } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { Sheet } from './ui';
import { pushSupport, currentSubscription, enablePush, disablePush } from '../push';

const OPTIONS = () => [
    { key: 'mentions', label: __('When someone mentions me', 'family-notebook'), help: __('Someone types @ and your name in a comment.', 'family-notebook') },
    { key: 'comments', label: __('Comments on my notes', 'family-notebook'), help: __('New comments on notes you created or commented on.', 'family-notebook') },
    { key: 'reminders', label: __('Date reminders', 'family-notebook'), help: __('An email on the day a date is marked as soon, from Dates blocks in your workspaces.', 'family-notebook') },
    { key: 'digest', label: __('Weekly summary', 'family-notebook'), help: __('Once a week: notes that changed, new comments and the week\'s dates.', 'family-notebook') },
];

/**
 * Notifications on this device: shown when the site owner turned them on. They follow the
 * choices above (not the weekly summary); the emails still come.
 */
const PushOnDevice = ({ alertsOn }) => {
    const [state, setState] = useState(null); // { enabled, publicKey, thisOne }
    const [busy, setBusy] = useState(false);
    const [note, setNote] = useState('');
    const support = pushSupport();

    useEffect(() => {
        let gone = false;
        currentSubscription().catch(() => null).then(sub => apiFetch({ path: '/family-notebook/v1/me/push' + (sub ? '?endpoint=' + encodeURIComponent(sub.endpoint) : '') }))
            .then(d => { if (!gone) setState(d); })
            .catch(() => { if (!gone) setState({ enabled: false }); });
        return () => { gone = true; };
    }, []);

    if (!state || !state.enabled) return null;

    const toggle = async () => {
        setBusy(true); setNote('');
        try {
            const d = state.thisOne ? await disablePush() : await enablePush(state.publicKey);
            setState(s => ({ ...s, ...(d || {}), thisOne: !state.thisOne }));
        } catch (err) {
            const m = err && err.message;
            setNote(m === 'denied' ? __('Notifications are blocked for this site in your browser settings. Allow them there, then try again.', 'family-notebook')
                : m === 'dismissed' ? __('Your browser didn\'t allow notifications. Try again and choose Allow.', 'family-notebook')
                : (m || __('Could not turn notifications on.', 'family-notebook')));
        }
        setBusy(false);
    };

    const test = () => {
        setNote('');
        apiFetch({ path: '/family-notebook/v1/me/push/test', method: 'POST' })
            .then(d => setNote(d.sent ? __('Sent. It should appear in a few seconds.', 'family-notebook') : __('The notification could not be delivered. Turn it off and on again on this device.', 'family-notebook')))
            .catch(err => setNote((err && err.message) || __('Could not send.', 'family-notebook')));
    };

    return (
        <div className="fn-push-box">
            <h3 className="fn-push-title">{__('Notifications on this device', 'family-notebook')}</h3>
            {support === 'install' && <p className="fn-search-note">{__('On iPhone and iPad, add the app to your Home Screen first (Share, then Add to Home Screen), open it from there and come back here.', 'family-notebook')}</p>}
            {support === 'unsupported' && <p className="fn-search-note">{__('This browser can\'t show notifications. Emails still come.', 'family-notebook')}</p>}
            {support === 'denied' && !state.thisOne && <p className="fn-search-note">{__('Notifications are blocked for this site in your browser settings. Allow them there to turn this on.', 'family-notebook')}</p>}
            {(support === 'ok' || state.thisOne) && (
                <label className="fn-pref">
                    <input type="checkbox" checked={!!state.thisOne} disabled={busy || (!alertsOn && !state.thisOne)} onChange={toggle} />
                    <span><strong>{__('Also notify me here', 'family-notebook')}</strong><span className="fn-pref-help">{__('Mentions, comments and date reminders you chose above also pop up on this phone or computer. Emails still come.', 'family-notebook')}</span></span>
                </label>
            )}
            {state.thisOne && <button type="button" className="fn-btn fn-push-test" onClick={test}>{__('Send a test', 'family-notebook')}</button>}
            {note && <p className="fn-search-note" role="status">{note}</p>}
        </div>
    );
};

const EmailPrefs = ({ onClose }) => {
    const [data, setData] = useState(null);
    const [error, setError] = useState('');
    const [saving, setSaving] = useState('');

    useEffect(() => {
        apiFetch({ path: '/family-notebook/v1/me/email-prefs' }).then(setData)
            .catch(err => setError((err && err.message) || __('Could not load your email settings.', 'family-notebook')));
    }, []);

    const toggle = (key) => {
        const value = !data.prefs[key];
        setData({ ...data, prefs: { ...data.prefs, [key]: value } });
        setSaving(key);
        apiFetch({ path: '/family-notebook/v1/me/email-prefs', method: 'PUT', data: { [key]: value } })
            .then(setData)
            .catch(err => { setError((err && err.message) || __('Could not save.', 'family-notebook')); setData(d => ({ ...d, prefs: { ...d.prefs, [key]: !value } })); })
            .then(() => setSaving(''));
    };

    return (
        <Sheet title={__('Email Alerts', 'family-notebook')} onClose={onClose}>
            {error && <p className="fn-field-error" role="alert">{error}</p>}
            {!data && !error && <p className="fn-search-note">{__('Loading...', 'family-notebook')}</p>}
            {data && !data.enabled && <p className="fn-search-note">{__('The site owner has turned email alerts off for this site.', 'family-notebook')}</p>}
            {data && (
                <ul className="fn-pref-list">
                    {OPTIONS().map(o => (
                        <li key={o.key}>
                            <label className="fn-pref">
                                <input type="checkbox" checked={!!data.prefs[o.key]} disabled={!data.enabled || saving === o.key} onChange={() => toggle(o.key)} />
                                <span><strong>{o.label}</strong><span className="fn-pref-help">{o.help}</span></span>
                            </label>
                        </li>
                    ))}
                </ul>
            )}
            <p className="fn-search-note">{__('These settings apply to all your workspaces. Emails go to the address on your account.', 'family-notebook')}</p>
            {data && <PushOnDevice alertsOn={data.enabled} />}
        </Sheet>
    );
};

export default EmailPrefs;
