import { __ } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { StartFromTemplate } from './WorkspaceTemplates';
import { Sheet, Icon, contrastText } from './ui';
import { JoinWithCode } from './Invite';
import { RecentlyDeleted } from './Trash';
import { WorkspaceLogo } from './WorkspaceCard';

// Helper function to safely format ANY database color string
const formatColorForPicker = (hexColor) => {
    if (!hexColor || typeof hexColor !== 'string') return '#1e293b';
    let cleanHex = hexColor.replace(/[^0-9a-fA-F]/g, '');
    if (cleanHex.length === 3) cleanHex = cleanHex.split('').map(char => char + char).join('');
    if (cleanHex.length !== 6) return '#1e293b';
    return '#' + cleanHex;
};

// Helper function to calculate accessibility contrast dynamically
const getContrastTextColor = (hexColor) => contrastText(formatColorForPicker(hexColor));

const WorkspaceList = ({ workspaces, onSelect, onCreateWorkspace, onJoined, onStartWizard }) => {
    const [isCreating, setIsCreating] = useState(false);
    const [isJoining, setIsJoining] = useState(false);
    const [newName, setNewName] = useState('');
    const [newColor, setNewColor] = useState('#0284c7');
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [template, setTemplate] = useState(null);

    const handleSubmit = (e) => {
        e.preventDefault();
        if (!newName.trim()) return;
        
        setIsSubmitting(true);
        onCreateWorkspace(newName, newColor, template ? template.id : 0).then(() => {
            setIsSubmitting(false);
            setIsCreating(false);
            setNewName('');
            setNewColor('#0284c7');
            setTemplate(null);
        });
    };

    const roleLabel = {
        owner: __('Owner', 'family-notebook'),
        organizer: __('Organizer', 'family-notebook'),
        user: __('User', 'family-notebook'),
        contributor: __('Contributor', 'family-notebook'),
        viewer: __('Viewer', 'family-notebook'),
    };

    return (
        <div>
            <p className="fn-dash-sub">{__('Your Workspaces', 'family-notebook')}</p>

            <div className="fn-ws-grid">
                {workspaces && workspaces.map((workspace) => {
                    const bg = formatColorForPicker(workspace.color);
                    return (
                        <button type="button" key={workspace.id} className="fn-ws-tile"
                            style={{ backgroundColor: bg, color: getContrastTextColor(bg) }}
                            onClick={() => onSelect(workspace)}>
                            <span className="fn-ws-tile-top">
                                <span className="fn-ws-role">{roleLabel[workspace.role] || ''}</span>
                                {workspace.logo && <WorkspaceLogo logo={workspace.logo} name={workspace.name} size={40} className="fn-ws-tile-logo" />}
                            </span>
                            <span className="fn-ws-name">{workspace.name}</span>
                        </button>
                    );
                })}

                <button type="button" className="fn-ws-tile fn-ws-new" onClick={() => setIsCreating(true)}>
                    {Icon.plus(20)} {__('New Workspace', 'family-notebook')}
                </button>
            </div>

            <RecentlyDeleted />

            <p className="fn-join-hint"><button type="button" className="fn-link-btn" onClick={() => setIsJoining(true)}>{__('Have a code? Join a workspace', 'family-notebook')}</button></p>
            {onStartWizard && workspaces && workspaces.length === 0 && (
                <p className="fn-join-hint"><button type="button" className="fn-link-btn" onClick={onStartWizard}>{__('Use guided setup', 'family-notebook')}</button></p>
            )}
            {isJoining && <JoinWithCode onClose={() => setIsJoining(false)} onJoined={(r) => { setIsJoining(false); onJoined(r); }} />}

            {isCreating && (
                <Sheet title={__('Create New Workspace', 'family-notebook')} onClose={() => setIsCreating(false)}>
                    <form onSubmit={handleSubmit} className="fn-form">
                        <div className="fn-field">
                            <label className="fn-label" htmlFor="fn-new-ws-name">{__('Workspace Name', 'family-notebook')}</label>
                            <input id="fn-new-ws-name" className="fn-input" type="text" value={newName} onChange={(e) => setNewName(e.target.value)}
                                placeholder={__("e.g. The Smith Family", 'family-notebook')} required autoFocus />
                        </div>
                        <StartFromTemplate value={template} onChange={(t) => { setTemplate(t); if (t && /^#[0-9a-f]{6}$/i.test(t.color)) setNewColor(t.color); }} />
                        <div className="fn-field">
                            <label className="fn-label" htmlFor="fn-new-ws-color">{__('Theme Color', 'family-notebook')}</label>
                            <input id="fn-new-ws-color" type="color" value={newColor} onChange={(e) => setNewColor(e.target.value)}
                                style={{ width: '100%', height: '44px', padding: '2px', cursor: 'pointer', border: '1px solid #cbd5e1', borderRadius: '10px', background: '#fff' }} />
                        </div>
                        <div className="fn-form-actions">
                            <button type="button" className="fn-btn" onClick={() => setIsCreating(false)}>{__('Cancel', 'family-notebook')}</button>
                            <button type="submit" className="fn-btn" disabled={isSubmitting}
                                style={{ backgroundColor: newColor, color: getContrastTextColor(newColor), borderColor: 'transparent' }}>
                                {isSubmitting ? __('Saving...', 'family-notebook') : __('Create Workspace', 'family-notebook')}
                            </button>
                        </div>
                    </form>
                </Sheet>
            )}
        </div>
    );
};

export default WorkspaceList;
