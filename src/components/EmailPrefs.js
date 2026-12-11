/**
 * Email alerts: each person picks which emails they get. Saved per person,
 * for all their workspaces.
 */
import { __ } from '@wordpress/i18n';
import { useState, useEffect } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { Sheet } from './ui';

const OPTIONS = () => [
    { key: 'mentions', label: __('When someone mentions me', 'family-notebook'), help: __('Someone types @ and your name in a comment.', 'family-notebook') },
    { key: 'comments', label: __('Comments on my notes', 'family-notebook'), help: __('New comments on notes you created or commented on.', 'family-notebook') },
    { key: 'reminders', label: __('Date reminders', 'family-notebook'), help: __('An email on the day a date is marked as soon, from Dates blocks in your workspaces.', 'family-notebook') },
    { key: 'digest', label: __('Weekly summary', 'family-notebook'), help: __('Once a week: notes that changed, new comments and the week\'s dates.', 'family-notebook') },
];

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
        </Sheet>
    );
};

export default EmailPrefs;
