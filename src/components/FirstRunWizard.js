/**
 * First-run wizard: shown to someone with no workspaces yet. Three short
 * steps: name the workspace (colour and emoji logo), pick some ready-made
 * notes, then invite people. Every step uses the normal REST routes, and the
 * person can skip to the plain workspace list at any time.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useState, useEffect } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { InviteLink, JoinWithCode } from './Invite';
import { WorkspaceLogo, MAX_PINNED } from './WorkspaceCard';

const COLORS = ['#0284c7', '#0f766e', '#7c3aed', '#db2777', '#ea580c', '#334155'];
const EMOJI = ['🏠', '👨‍👩‍👧‍👦', '❤️', '⭐', '🌳', '🌻', '🐶', '⚽'];
// Ticked at the start: the notes most families want first.
const SUGGESTED = ['builtin-emergency-info', 'builtin-wifi-utilities', 'builtin-grocery-list'];
export const WIZARD_SKIP_KEY = 'famnb-wizard-skipped';

const Steps = ({ step }) => (
    <ol className="fn-wiz-steps" aria-label={__('Steps', 'family-notebook')}>
        {[__('Name', 'family-notebook'), __('Notes', 'family-notebook'), __('Invite', 'family-notebook')].map((label, i) => (
            <li key={label} className={i + 1 === step ? 'is-now' : i + 1 < step ? 'is-done' : ''} aria-current={i + 1 === step ? 'step' : undefined}>
                <span className="fn-wiz-dot">{i + 1 < step ? '✓' : i + 1}</span>{label}
            </li>
        ))}
    </ol>
);

const FirstRunWizard = ({ appName, onCreated, onFinish, onSkip, onJoined }) => {
    const [step, setStep] = useState(0);
    const [name, setName] = useState('');
    const [color, setColor] = useState(COLORS[0]);
    const [logo, setLogo] = useState('🏠');
    const [workspace, setWorkspace] = useState(null);
    const [templates, setTemplates] = useState(null);
    const [picked, setPicked] = useState(SUGGESTED);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [isJoining, setIsJoining] = useState(false);

    useEffect(() => {
        if (step !== 2 || !workspace || templates) return;
        apiFetch({ path: `/family-notebook/v1/templates?workspace_id=${workspace.id}&kind=note` })
            .then((list) => setTemplates(list.filter(t => t.builtin)))
            .catch(() => setTemplates([]));
    }, [step, workspace]);

    const createWorkspace = (e) => {
        e.preventDefault();
        if (!name.trim()) return;
        setBusy(true); setError('');
        apiFetch({ path: '/family-notebook/v1/workspaces/create', method: 'POST', data: { name: name.trim(), color } })
            .then((ws) => {
                setWorkspace(ws);
                onCreated(ws);
                return logo ? apiFetch({ path: `/family-notebook/v1/workspaces/${ws.id}/card`, method: 'PUT', data: { logo } }).catch(() => null) : null;
            })
            .then(() => { setBusy(false); setStep(2); })
            .catch((err) => { setBusy(false); setError(err.message || __('Could not create the workspace.', 'family-notebook')); });
    };

    // One folder per category, the chosen notes inside, pinned to the card.
    const addNotes = async () => {
        const chosen = (templates || []).filter(t => picked.includes(t.id));
        if (!chosen.length) { setStep(3); return; }
        setBusy(true); setError('');
        try {
            const folders = {};
            const made = [];
            for (const t of chosen) {
                const cat = t.category || __('Notes', 'family-notebook');
                if (!folders[cat]) {
                    const f = await apiFetch({ path: '/family-notebook/v1/notes/create', method: 'POST', data: { workspace_id: workspace.id, title: cat, parent_id: 0 } });
                    folders[cat] = f.id;
                }
                const n = await apiFetch({ path: '/family-notebook/v1/notes/create', method: 'POST', data: { workspace_id: workspace.id, title: t.title, parent_id: folders[cat], template_id: t.id } });
                made.push(n.id);
            }
            await apiFetch({ path: `/family-notebook/v1/workspaces/${workspace.id}/card`, method: 'PUT', data: { pinned: made.slice(0, MAX_PINNED) } }).catch(() => null);
            setBusy(false); setStep(3);
        } catch (err) {
            setBusy(false); setError(err.message || __('Some notes could not be added.', 'family-notebook'));
        }
    };

    const toggle = (id) => setPicked(picked.includes(id) ? picked.filter(p => p !== id) : [...picked, id]);
    const skip = (
        <button type="button" className="fn-link-btn fn-wiz-skip" onClick={onSkip}>{__('Skip setup', 'family-notebook')}</button>
    );

    if (step === 0) {
        return (
            <section className="fn-wiz" aria-labelledby="fn-wiz-title">
                <div className="fn-wiz-hero" aria-hidden="true">📒</div>
                <h2 id="fn-wiz-title">{sprintf(__('Welcome to %s', 'family-notebook'), appName)}</h2>
                <p className="fn-wiz-lead">{__('A workspace is a shared notebook for your family or a group of friends: lists, chores, recipes, dates and links, all in one place.', 'family-notebook')}</p>
                <div className="fn-wiz-choices">
                    <button type="button" className="fn-btn fn-btn-primary fn-btn-lg" onClick={() => setStep(1)}>{__('Start a workspace', 'family-notebook')}</button>
                    <button type="button" className="fn-btn fn-btn-lg" onClick={() => setIsJoining(true)}>{__('I have an invite code', 'family-notebook')}</button>
                </div>
                {skip}
                {isJoining && <JoinWithCode onClose={() => setIsJoining(false)} onJoined={(r) => { setIsJoining(false); onJoined(r); }} />}
            </section>
        );
    }

    return (
        <section className="fn-wiz" aria-labelledby="fn-wiz-title">
            <Steps step={step} />
            {step === 1 && (
                <form className="fn-form" onSubmit={createWorkspace}>
                    <h2 id="fn-wiz-title">{__('Name your workspace', 'family-notebook')}</h2>
                    <div className="fn-wiz-preview" style={{ backgroundColor: color }}>
                        <WorkspaceLogo logo={logo} name={name || '?'} size={44} />
                        <span>{name || __('The Smith Family', 'family-notebook')}</span>
                    </div>
                    <div className="fn-field">
                        <label className="fn-label" htmlFor="fn-wiz-name">{__('Workspace Name', 'family-notebook')}</label>
                        <input id="fn-wiz-name" className="fn-input" type="text" value={name} onChange={(e) => setName(e.target.value)} placeholder={__('e.g. The Smith Family', 'family-notebook')} required autoFocus />
                    </div>
                    <div className="fn-field">
                        <span className="fn-label">{__('Colour', 'family-notebook')}</span>
                        <div className="fn-wiz-swatches" role="group" aria-label={__('Colour', 'family-notebook')}>
                            {COLORS.map(c => <button type="button" key={c} className={`fn-swatch ${c === color ? 'is-on' : ''}`} style={{ backgroundColor: c }} onClick={() => setColor(c)} aria-label={c} aria-pressed={c === color} />)}
                            <input type="color" value={color} onChange={(e) => setColor(e.target.value)} aria-label={__('Other colour', 'family-notebook')} className="fn-swatch-picker" />
                        </div>
                    </div>
                    <div className="fn-field">
                        <span className="fn-label">{__('Logo', 'family-notebook')}</span>
                        <div className="fn-emoji-row" role="group" aria-label={__('Pick an emoji', 'family-notebook')}>
                            {EMOJI.map(em => <button type="button" key={em} className={`fn-emoji-btn ${logo === em ? 'is-on' : ''}`} onClick={() => setLogo(logo === em ? '' : em)} aria-pressed={logo === em}>{em}</button>)}
                        </div>
                        <p className="fn-search-note">{__('You can upload a picture later from the workspace card.', 'family-notebook')}</p>
                    </div>
                    {error && <p className="fn-field-error" role="alert">{error}</p>}
                    <div className="fn-form-actions">
                        <button type="button" className="fn-btn" onClick={() => setStep(0)}>{__('Back', 'family-notebook')}</button>
                        <button type="submit" className="fn-btn fn-btn-primary" disabled={busy || !name.trim()}>{busy ? __('Creating...', 'family-notebook') : __('Next', 'family-notebook')}</button>
                    </div>
                </form>
            )}
            {step === 2 && (
                <div>
                    <h2 id="fn-wiz-title">{__('Add some ready-made notes', 'family-notebook')}</h2>
                    <p className="fn-wiz-lead">{__('Pick a few to start with. They go into folders by topic and are pinned to the workspace card. You can add more later from the template gallery.', 'family-notebook')}</p>
                    {!templates ? <div className="fn-skeleton" style={{ height: '160px' }} /> : (
                        <div className="fn-wiz-tpls">
                            {templates.map(t => (
                                <label key={t.id} className={`fn-wiz-tpl ${picked.includes(t.id) ? 'is-on' : ''}`}>
                                    <input type="checkbox" checked={picked.includes(t.id)} onChange={() => toggle(t.id)} />
                                    <span className="fn-wiz-tpl-icon" aria-hidden="true">{t.icon || '📝'}</span>
                                    <span className="fn-wiz-tpl-text">
                                        <strong>{t.title}</strong>
                                        <span>{t.description}</span>
                                    </span>
                                </label>
                            ))}
                        </div>
                    )}
                    {error && <p className="fn-field-error" role="alert">{error}</p>}
                    <div className="fn-form-actions">
                        <button type="button" className="fn-btn" onClick={() => setStep(3)} disabled={busy}>{__('Skip', 'family-notebook')}</button>
                        <button type="button" className="fn-btn fn-btn-primary" onClick={addNotes} disabled={busy || !templates}>
                            {busy ? __('Adding...', 'family-notebook') : picked.length ? sprintf(__('Add %d notes', 'family-notebook'), picked.length) : __('Next', 'family-notebook')}
                        </button>
                    </div>
                </div>
            )}
            {step === 3 && (
                <div>
                    <h2 id="fn-wiz-title">{__('Invite your people', 'family-notebook')}</h2>
                    <p className="fn-wiz-lead">{__('Share this link or let them scan the QR code. You can also invite by email from Manage Access.', 'family-notebook')}</p>
                    <InviteLink workspaceId={workspace.id} workspaceName={workspace.name || name} />
                    <div className="fn-form-actions">
                        <button type="button" className="fn-btn fn-btn-primary fn-btn-lg" onClick={() => onFinish(workspace)}>{__('Open my workspace', 'family-notebook')}</button>
                    </div>
                </div>
            )}
        </section>
    );
};

export default FirstRunWizard;
