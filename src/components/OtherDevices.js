/**
 * Signed-in devices: how many other phones and computers this account is signed in on, and a
 * button to sign out of all of them (includes/sign-in.php). From Professional Notebook.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { useState, useEffect } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { Sheet } from './ui';

const NS = '/family-notebook/v1';

const OtherDevices = ({ onClose }) => {
    const [others, setOthers] = useState(null);
    const [note, setNote] = useState('');
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        apiFetch({ path: `${NS}/me/sessions` }).then(r => setOthers(r.others))
            .catch(() => setNote(__('Could not load your devices.', 'family-notebook')));
    }, []);

    const end = () => {
        setNote('');
        setBusy(true);
        apiFetch({ path: `${NS}/me/sessions/end`, method: 'POST' })
            .then(r => { setOthers(r.others); setNote(__('Signed out on your other devices.', 'family-notebook')); })
            .catch(() => setNote(__('That did not work. Please try again.', 'family-notebook')))
            .then(() => setBusy(false));
    };

    return (
        <Sheet title={__('Signed-in Devices', 'family-notebook')} onClose={onClose}>
            <div className="fn-other-devices">
                {others === null && !note && <p className="fn-search-note">{__('Loading...', 'family-notebook')}</p>}
                {others !== null && (
                    <p>
                        {others > 0
                            /* translators: %d: number of other browsers or devices */
                            ? sprintf(_n('You are also signed in on %d other device or browser.', 'You are also signed in on %d other devices or browsers.', others, 'family-notebook'), others)
                            : __('You are not signed in anywhere else.', 'family-notebook')}
                    </p>
                )}
                {others > 0 && (
                    <button type="button" className="fn-btn fn-end-sessions" onClick={end} disabled={busy}>
                        {__('Sign out on other devices', 'family-notebook')}
                    </button>
                )}
                {note && <p role="status" className="fn-search-note">{note}</p>}
                <p className="fn-search-note">{__('Use this if you lost a phone or signed in on a shared computer. Changing your password does it too.', 'family-notebook')}</p>
            </div>
        </Sheet>
    );
};

export default OtherDevices;
