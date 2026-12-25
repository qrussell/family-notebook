import { __, _n, sprintf } from '@wordpress/i18n';
import { useState, useEffect, useRef } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { subscribeChanges } from '../changes';
import { lazyComponent } from '../lazy';
import { useNav, navigate, goBack, getDirection, level as navLevel, setPendingPage } from '../nav';
import SearchSheet, { SearchButton } from './SearchSheet';
import UpcomingSheet, { UpcomingButton, useSoonCount } from './UpcomingSheet';
import { Sheet, ActionMenu, Icon, useIsMobile, contrastText, accentInk } from './ui';
import { TemplateField } from './TemplateField';

// The note editor (with every block type) and the template gallery load on demand: their own
// chunks in build/, kept in the offline copy too.
const NoteEditor = lazyComponent(() => import(/* webpackChunkName: "note-editor" */ './NoteEditor'));
const TemplateGallery = lazyComponent(() => import(/* webpackChunkName: "template-gallery" */ './TemplateGallery').then(m => ({ default: m.TemplateGallery })), null);
import EmailPrefs from './EmailPrefs';
import OtherDevices from './OtherDevices';
import YourData from './YourData';
import DuplicateWorkspace from './DuplicateWorkspace';
import { SaveWorkspaceTemplate } from './WorkspaceTemplates';
import { PhoneTabs, MeSheet, HomeSummary, WorkspaceSwitcher, phoneStyles } from './PhoneShell';
import { TrashSheet, HistorySheet } from './Trash';
import { InviteLink } from './Invite';
import { WorkspaceCard } from './WorkspaceCard';
import { StorageUsage } from '../blocks/media';

// Helper function to safely format ANY database color string into a valid HTML5 picker color
const formatColorForPicker = (hexColor) => {
    if (!hexColor || typeof hexColor !== 'string') return '#1e293b'; 
    let cleanHex = hexColor.replace(/[^0-9a-fA-F]/g, '');
    if (cleanHex.length === 3) cleanHex = cleanHex.split('').map(char => char + char).join('');
    if (cleanHex.length !== 6) return '#1e293b';
    return '#' + cleanHex;
};

// Helper function to calculate accessibility contrast dynamically
const getContrastTextColor = (hexColor) => contrastText(formatColorForPicker(hexColor));

const WorkspaceView = ({ workspace, workspaces = [], onBack, onWorkspaceChange, onDuplicated = null }) => {
    const [items, setItems] = useState([]);
    const [isLoading, setIsLoading] = useState(true);
    
    // UI States
    const [isCreatingFolder, setIsCreatingFolder] = useState(false);
    const [newFolderName, setNewFolderName] = useState('');
    const [isCreatingNote, setIsCreatingNote] = useState(false);
    const [newNoteTitle, setNewNoteTitle] = useState('');
    
    // Template chosen for the next new note (null = blank) and the gallery sheet.
    const [selectedTemplate, setSelectedTemplate] = useState(null);
    const [isTemplateGalleryOpen, setIsTemplateGalleryOpen] = useState(false);
    const selectedTemplateId = selectedTemplate ? selectedTemplate.id : '';
    const setSelectedTemplateId = () => setSelectedTemplate(null);
    
    // Editor State
    const [isQuickAddOpen, setIsQuickAddOpen] = useState(false);
    const [quickAddType, setQuickAddType] = useState('note');
    const [quickAddTargetFolder, setQuickAddTargetFolder] = useState('');
    const [actionNote, setActionNote] = useState(null);
    const [isSearching, setIsSearching] = useState(false);
    
    const isMobile = useIsMobile();
    // Phones get the bottom tab bar (Home, Search, Upcoming, Me).
    const showTabs = useIsMobile(600);
    const [isMeOpen, setIsMeOpen] = useState(false);
    const [renameFolderValue, setRenameFolderValue] = useState(null);
    const [installPrompt, setInstallPrompt] = useState(null);
    
    // Import
    const fileInputRef = useRef(null);
    const [isImporting, setIsImporting] = useState(false);
    
    // User Management State
    const [isManagingUsers, setIsManagingUsers] = useState(false);
    const [workspaceUsers, setWorkspaceUsers] = useState([]);
    const [inviteEmail, setInviteEmail] = useState('');
    const [isInviting, setIsInviting] = useState(false);
    
    // ROLE & PERMISSIONS LOGIC
    const role = workspace.role || 'viewer';
    const isOwner = role === 'owner';
    const canManageUsers = ['owner', 'organizer'].includes(role);
    const canEdit = ['owner', 'organizer', 'user'].includes(role);
    // Contributors read, tick checklists, chore charts and ingredients, and comment.
    const canTick = canEdit || role === 'contributor';
    
    // EDIT WORKSPACE STATE
    const [isEditingWorkspace, setIsEditingWorkspace] = useState(false);
    const [editWorkspaceName, setEditWorkspaceName] = useState(workspace.name);
    const [editWorkspaceColor, setEditWorkspaceColor] = useState(formatColorForPicker(workspace.color));
    
    // LIVE PREVIEW LOGIC
    const displayColor = isEditingWorkspace ? editWorkspaceColor : formatColorForPicker(workspace.color);
    const headerTextColor = getContrastTextColor(displayColor);

    // --- NAVIGATION (lives in the URL so Back / swipe-back work) ---
    const nav = useNav();
    const folders = items.filter(item => item.parent_id === 0);
    const selectedFolder = nav.folder ? (folders.find(f => Number(f.id) === nav.folder) || null) : null;
    const activeNoteId = selectedFolder && nav.note ? nav.note : null;
    // Upcoming dates; the badge counts dates inside their reminder window and refreshes on navigation.
    const [isUpcomingOpen, setIsUpcomingOpen] = useState(false);
    const [isEmailPrefsOpen, setIsEmailPrefsOpen] = useState(false);
    const [isDevicesOpen, setIsDevicesOpen] = useState(false);
    const [isYourDataOpen, setIsYourDataOpen] = useState(false);
    const [isDuplicating, setIsDuplicating] = useState(false);
    const [isSavingTemplate, setIsSavingTemplate] = useState(false);
    const [isTrashOpen, setIsTrashOpen] = useState(false);
    const [historyNote, setHistoryNote] = useState(null);
    const [noteReload, setNoteReload] = useState(0);
    const [cardEditRequest, setCardEditRequest] = useState(0);
    const soonCount = useSoonCount(workspace.id, `${activeNoteId}-${isUpcomingOpen}`);
    const activeNotes = selectedFolder ? items.filter(item => item.parent_id === selectedFolder.id) : [];
    const wsId = String(workspace.id);
    const openFolder = (folder, opts) => navigate({ ws: wsId, folder: Number(folder.id) }, opts);
    const openNote = (noteId, folderId = selectedFolder && selectedFolder.id) => navigate({ ws: wsId, folder: Number(folderId), note: Number(noteId) });
    const toWorkspace = (opts) => navigate({ ws: wsId }, opts);

    // A link to a folder or note that no longer exists falls back one level.
    useEffect(() => {
        if (isLoading) return;
        if (nav.folder && !selectedFolder) toWorkspace({ replace: true });
        else if (nav.note && !items.some(i => Number(i.id) === nav.note && Number(i.parent_id) === nav.folder)) openFolder(selectedFolder, { replace: true });
    }, [isLoading, nav.folder, nav.note, items]);

    // Scroll to the top of the app when moving between levels.
    const rootRef = useRef(null);
    const depth = navLevel(nav);
    useEffect(() => {
        const el = rootRef.current;
        if (!el) return;
        const top = el.getBoundingClientRect().top + window.scrollY - (parseFloat(getComputedStyle(el).getPropertyValue('--fn-sticky-top')) || 0);
        if (window.scrollY > top) window.scrollTo({ top, behavior: 'auto' });
    }, [depth, nav.folder, nav.note]);

    // Installed iPhone app has no browser Back: swipe in from the left edge to go back.
    useEffect(() => {
        if (!document.body.classList.contains('fn-is-standalone')) return;
        let start = null;
        const onStart = (e) => { const t = e.touches[0]; start = t.clientX < 24 ? { x: t.clientX, y: t.clientY } : null; };
        const onEnd = (e) => {
            if (!start) return;
            const t = e.changedTouches[0];
            if (t.clientX - start.x > 70 && Math.abs(t.clientY - start.y) < 50) goBack();
            start = null;
        };
        window.addEventListener('touchstart', onStart, { passive: true });
        window.addEventListener('touchend', onEnd, { passive: true });
        return () => { window.removeEventListener('touchstart', onStart); window.removeEventListener('touchend', onEnd); };
    }, []);
    
    useEffect(() => {
        setIsLoading(true);
        apiFetch({ path: `/family-notebook/v1/notes?workspace_id=${workspace.id}` })
            .then((data) => {
                setItems(data);
                setIsLoading(false);
            })
            .catch(console.error);
    }, [workspace.id]);

    // Notes others add, rename, move or delete show up without reloading (light change check).
    useEffect(() => subscribeChanges(workspace.id, ({ notes, countChanged }) => {
        setItems((list) => {
            let next = list;
            notes.forEach((n) => {
                const meta = { title: n.title, parent_id: n.parent_id, modified: n.modified, comments: n.comments };
                next = next.some(item => Number(item.id) === Number(n.id))
                    ? next.map(item => (Number(item.id) === Number(n.id) ? { ...item, ...meta } : item))
                    : [...next, { id: n.id, ...meta }];
            });
            return next;
        });
        if (countChanged) {
            apiFetch({ path: `/family-notebook/v1/notes?workspace_id=${workspace.id}` }).then((data) => { if (Array.isArray(data)) setItems(data); }).catch(() => {});
        }
    }), [workspace.id]);

    useEffect(() => {
        if (isManagingUsers) {
            apiFetch({ path: `/family-notebook/v1/workspaces/${workspace.id}/users` })
                .then(setWorkspaceUsers)
                .catch(err => console.error("Failed to load users", err));
        }
    }, [isManagingUsers, workspace.id]);
    
    useEffect(() => {
        if (!document.querySelector('link[rel="manifest"]')) {
            const manifestLink = document.createElement('link');
            manifestLink.rel = 'manifest';
            manifestLink.href = '/fn-manifest.json';
            document.head.appendChild(manifestLink);
        }

        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.register('/fn-sw.js').catch(err => console.log('SW Reg Failed:', err));
        }

        const handleBeforeInstallPrompt = (e) => {
            e.preventDefault();
            setInstallPrompt(e);
        };

        window.addEventListener('beforeinstallprompt', handleBeforeInstallPrompt);
        return () => window.removeEventListener('beforeinstallprompt', handleBeforeInstallPrompt);
    }, []);
    
    const handleInviteUser = (e) => {
        e.preventDefault();
        if (!inviteEmail.trim()) return;
        setIsInviting(true);

        apiFetch({
            path: `/family-notebook/v1/workspaces/${workspace.id}/users`,
            method: 'POST',
            data: { email: inviteEmail }
        }).then((res) => {
            return apiFetch({ path: `/family-notebook/v1/workspaces/${workspace.id}/users` }).then((updatedUsers) => [res, updatedUsers]);
        }).then(([res, updatedUsers]) => {
            setWorkspaceUsers(updatedUsers);
            setInviteEmail('');
            setIsInviting(false);
            if (res && res.status === 'invite_not_sent' && res.link) {
                // The site could not send the email: give the link to pass on.
                window.prompt(__("This site could not send the invitation email. Copy this link and send it yourself:", 'family-notebook'), res.link);
                return;
            }
            alert(res && res.status === 'invite_sent_to_new_user'
                ? __("Invitation sent!", 'family-notebook')
                : __("User added successfully!", 'family-notebook'));
        }).catch((err) => {
            setIsInviting(false);
            alert(err.message || __("Failed to add user.", 'family-notebook'));
        });
    };
    
    const handleSaveWorkspaceEdit = (e) => {
        e.preventDefault();
        if (!editWorkspaceName.trim()) return;

        apiFetch({
            path: `/family-notebook/v1/workspaces/${workspace.id}`,
            method: 'PUT',
            data: { name: editWorkspaceName, color: editWorkspaceColor }
        }).then(() => {
            window.location.reload(); 
        }).catch(err => {
            console.error(err);
            alert(__('Failed to update workspace.', 'family-notebook'));
        });
    };

    const handleUpdateUserRole = (userId, newRole) => {
        setWorkspaceUsers(workspaceUsers.map(user => 
            user.id === userId ? { ...user, role: newRole, is_owner: newRole === 'owner' } : user
        ));

        apiFetch({
            path: `/family-notebook/v1/workspaces/${workspace.id}/users/${userId}`,
            method: 'PUT',
            data: { role: newRole }
        }).catch((err) => {
            alert(err.message || __('Failed to update role.', 'family-notebook'));
            apiFetch({ path: `/family-notebook/v1/workspaces/${workspace.id}/users` }).then(setWorkspaceUsers);
        });
    };

    const handleRemoveUser = (userId, userName) => {
        if (!window.confirm(sprintf(__('Remove %s from this workspace?', 'family-notebook'), userName))) return;

        apiFetch({
            path: `/family-notebook/v1/workspaces/${workspace.id}/users/${userId}`,
            method: 'DELETE'
        }).then(() => {
            setWorkspaceUsers(workspaceUsers.filter(u => u.id !== userId));
        }).catch((err) => {
            alert(err.message || __('Failed to remove user.', 'family-notebook'));
        });
    };
    
    const handleCreateItem = (e, isFolder) => {
        e.preventDefault();
        const title = isFolder ? newFolderName : newNoteTitle;
        if (!title.trim()) return;

        apiFetch({
            path: '/family-notebook/v1/notes/create',
            method: 'POST',
            data: { 
                title: title, 
                workspace_id: workspace.id,
                parent_id: isFolder ? 0 : selectedFolder.id,
                template_id: !isFolder ? selectedTemplateId : ''
            }
        }).then((newItem) => {
            setItems([...items, newItem]);
            if (isFolder) {
                setNewFolderName('');
                setIsCreatingFolder(false);
            } else {
                setNewNoteTitle('');
                setSelectedTemplateId(''); 
                setIsCreatingNote(false);
                openNote(newItem.id);
            }
        }).catch(console.error);
    };

    const handleQuickAddSubmit = (e) => {
        e.preventDefault();
        
        if (quickAddType === 'folder') {
            if (!newFolderName.trim()) return;
            apiFetch({
                path: '/family-notebook/v1/notes/create',
                method: 'POST',
                data: { title: newFolderName, workspace_id: workspace.id, parent_id: 0, template_id: '' }
            }).then((newItem) => {
                setItems([...items, newItem]);
                setNewFolderName('');
                setIsQuickAddOpen(false);
                openFolder(newItem);
            }).catch(console.error);
        } else {
            if (!newNoteTitle.trim() || !quickAddTargetFolder) return alert(__("Please provide a title and select a folder.", 'family-notebook'));
            apiFetch({
                path: '/family-notebook/v1/notes/create',
                method: 'POST',
                data: { title: newNoteTitle, workspace_id: workspace.id, parent_id: quickAddTargetFolder, template_id: selectedTemplateId }
            }).then((newItem) => {
                setItems([...items, newItem]);
                setNewNoteTitle('');
                setSelectedTemplateId('');
                setIsQuickAddOpen(false);
                openNote(newItem.id, parseInt(quickAddTargetFolder));
            }).catch(console.error);
        }
    };

    const submitNoteAction = (newFolderId) => {
        if (!newFolderId || !actionNote) return;
        
        if (actionNote.type === 'move') {
            apiFetch({
                path: `/family-notebook/v1/notes/${actionNote.id}`,
                method: 'PUT',
                data: { parent_id: newFolderId } 
            }).then(() => {
                setItems(items.map(item => item.id === actionNote.id ? { ...item, parent_id: newFolderId } : item));
                setActionNote(null);
            }).catch(err => { console.error(err); alert(__("Failed to move note.", 'family-notebook')); });
        } 
        else if (actionNote.type === 'copy') {
            apiFetch({
                path: `/family-notebook/v1/notes/${actionNote.id}/copy`,
                method: 'POST',
                data: { parent_id: newFolderId } 
            }).then((newNote) => {
                setItems([...items, newNote]);
                setActionNote(null);
            }).catch(err => { console.error(err); alert(__("Failed to copy note.", 'family-notebook')); });
        }
    };
    
    const handleInstallApp = async () => {
        if (!installPrompt) return;
        installPrompt.prompt();
        const { outcome } = await installPrompt.userChoice;
        if (outcome === 'accepted') {
            setInstallPrompt(null);
        }
    };
    
    const handleDeleteFolder = () => {
        if (!selectedFolder) return;
        if (!window.confirm(sprintf(__('Move the folder "%s" and all notes inside it to the trash? You can restore them from Trash in the workspace menu.', 'family-notebook'), selectedFolder.title))) return;

        apiFetch({ path: `/family-notebook/v1/notes/${selectedFolder.id}`, method: 'DELETE' })
            .then(() => {
                setItems(items.filter(item => Number(item.id) !== Number(selectedFolder.id) && Number(item.parent_id) !== Number(selectedFolder.id)));
                toWorkspace({ replace: true });
            })
            .catch((err) => alert(__("Server rejected deletion.", 'family-notebook')));
    };

    const handleRenameFolder = (e) => {
        e.preventDefault();
        const newTitle = (renameFolderValue || '').trim();
        if (!selectedFolder || !newTitle || newTitle === selectedFolder.title) { setRenameFolderValue(null); return; }
        const folderId = selectedFolder.id;
        apiFetch({
            path: `/family-notebook/v1/notes/${folderId}`,
            method: 'PUT',
            data: { title: newTitle, content: [] }
        }).then(() => {
            setItems(items.map(item => item.id === folderId ? { ...item, title: newTitle } : item));
            setRenameFolderValue(null);
        }).catch((err) => { console.error(err); alert(__('Failed to rename folder.', 'family-notebook')); });
    };

    const handleDeleteNote = (e, noteId, noteTitle) => {
        if (e) e.stopPropagation();
        if (!window.confirm(sprintf(__('Move the note "%s" to the trash? You can restore it from Trash in the workspace menu.', 'family-notebook'), noteTitle))) return;

        apiFetch({ path: `/family-notebook/v1/notes/${noteId}`, method: 'DELETE' })
            .then(() => setItems(items.filter(item => Number(item.id) !== Number(noteId))))
            .catch((err) => alert(__("Server rejected deletion.", 'family-notebook')));
    };
    
    const handleExportFolder = () => {
        if (!selectedFolder) return;
        
        apiFetch({ path: `/family-notebook/v1/export/${selectedFolder.id}` })
            .then((exportData) => {
                const jsonString = JSON.stringify(exportData, null, 2);
                const blob = new Blob([jsonString], { type: "application/json" });
                const url = URL.createObjectURL(blob);
                
                const link = document.createElement('a');
                link.href = url;
                const safeName = selectedFolder.title.replace(/[^a-z0-9]/gi, '_').toLowerCase();
                link.download = `${safeName}_template.json`;
                
                document.body.appendChild(link);
                link.click();
                
                document.body.removeChild(link);
                URL.revokeObjectURL(url);
            })
            .catch((error) => alert(__("Failed to export template.", 'family-notebook')));
    };
    
    const handleFileChange = (event) => {
        const file = event.target.files[0];
        if (!file) return;

        setIsImporting(true);
        const reader = new FileReader();
        
        reader.onload = (e) => {
            try {
                const parsedJSON = JSON.parse(e.target.result);
                apiFetch({
                    path: '/family-notebook/v1/import',
                    method: 'POST',
                    data: { workspace_id: workspace.id, template_data: parsedJSON }
                }).then((response) => {
                    setItems([...items, ...response.new_items]);
                    setIsImporting(false);
                    if (fileInputRef.current) fileInputRef.current.value = '';
                    alert(__("Template imported successfully!", 'family-notebook'));
                }).catch((error) => {
                    alert(__("Failed to import template to the database.", 'family-notebook'));
                    setIsImporting(false);
                });

            } catch (error) {
                alert(__("This file is not a valid Family Notebook template.", 'family-notebook'));
                setIsImporting(false);
            }
        };
        
        reader.readAsText(file);
    };
    
    // --- DERIVED UI BITS ---
    const isLightHeader = headerTextColor !== '#ffffff';
    const themeVars = { '--fn-accent': displayColor, '--fn-accent-text': headerTextColor, '--fn-accent-ink': accentInk(formatColorForPicker(displayColor)) };
    const noteCount = (folderId) => items.filter(i => i.parent_id === folderId).length;
    const countLabel = (n) => sprintf(_n('%d note', '%d notes', n, 'family-notebook'), n);
    const activeNote = activeNoteId ? items.find(i => Number(i.id) === activeNoteId) : null;
    const viewKey = `${nav.folder || 0}-${nav.note || 0}`;
    const viewAnim = `fn-view-${isMobile ? getDirection() : 'fade'}`;

    const deleteWorkspace = () => {
        if (window.confirm(__("Delete this workspace and all its notes? Everyone loses access at once. You can restore it from Recently deleted under your workspaces until it is deleted for good.", 'family-notebook'))) {
            apiFetch({ path: `/family-notebook/v1/workspaces/${workspace.id}`, method: 'DELETE' })
                .then(() => { navigate({}, { replace: true }); window.location.reload(); })
                .catch(() => alert(__('Failed to delete workspace.', 'family-notebook')));
        }
    };

    const workspaceActions = [
        { label: __('Install App', 'family-notebook'), icon: '📱', onClick: handleInstallApp, hidden: !installPrompt },
        { label: __('Manage Access', 'family-notebook'), icon: '👥', onClick: () => setIsManagingUsers(true), hidden: !canManageUsers || !isMobile },
        { label: __('New Folder', 'family-notebook'), icon: '📁', onClick: () => { setQuickAddType('folder'); setIsQuickAddOpen(true); }, hidden: !canEdit || !isMobile },
        { label: isImporting ? __('Importing...', 'family-notebook') : __('Upload Template', 'family-notebook'), icon: '⬆️', onClick: () => fileInputRef.current && fileInputRef.current.click(), hidden: !canEdit },
        { label: __('Note history', 'family-notebook'), icon: '🕘', onClick: () => activeNote && setHistoryNote({ id: activeNote.id, title: activeNote.title }), hidden: !canEdit || !activeNote },
        { label: __('Trash', 'family-notebook'), icon: '♻️', onClick: () => setIsTrashOpen(true), hidden: !canEdit },
        { label: __('Workspace Card', 'family-notebook'), icon: '🪪', onClick: () => { if (nav.folder) toWorkspace(); setCardEditRequest(n => n + 1); }, hidden: !canManageUsers },
        { label: __('Email Alerts', 'family-notebook'), icon: '✉️', onClick: () => setIsEmailPrefsOpen(true), hidden: !(window.famnbAppConfig && window.famnbAppConfig.emailAlerts) },
        { label: __('Signed-in Devices', 'family-notebook'), icon: '🔐', onClick: () => setIsDevicesOpen(true) },
        { label: __('Your Data', 'family-notebook'), icon: '📦', onClick: () => setIsYourDataOpen(true) },
        { label: __('Edit Workspace', 'family-notebook'), icon: '✏️', onClick: () => setIsEditingWorkspace(true), hidden: !isOwner },
        { label: __('Duplicate Workspace', 'family-notebook'), icon: '📋', onClick: () => setIsDuplicating(true), hidden: !canManageUsers || !onDuplicated },
        { label: __('Save as Template', 'family-notebook'), icon: '🧩', onClick: () => setIsSavingTemplate(true), hidden: !canManageUsers },
        { label: __('Delete Workspace', 'family-notebook'), icon: '🗑️', onClick: deleteWorkspace, danger: true, hidden: !isOwner },
    ];

    const folderActions = selectedFolder ? [
        { label: __('Rename Folder', 'family-notebook'), icon: '✎', onClick: () => setRenameFolderValue(selectedFolder.title), hidden: !canEdit },
        { label: __('Export Template', 'family-notebook'), icon: '⬇️', onClick: handleExportFolder },
        { label: __('Delete Folder', 'family-notebook'), icon: '🗑️', onClick: handleDeleteFolder, danger: true, hidden: !canEdit },
    ] : [];

    const noteActions = (note) => [
        { label: __('Copy Note', 'family-notebook'), icon: '⎘', onClick: () => setActionNote({ id: note.id, type: 'copy' }) },
        { label: __('Move Note', 'family-notebook'), icon: '➡️', onClick: () => setActionNote({ id: note.id, type: 'move' }) },
        { label: __('History', 'family-notebook'), icon: '🕘', onClick: () => setHistoryNote({ id: note.id, title: note.title }) },
        { label: __('Delete Note', 'family-notebook'), icon: '🗑️', onClick: () => handleDeleteNote(null, note.id, note.title), danger: true },
    ];

    // Title and "up one level" label for the app bar.
    const barTitle = activeNote ? activeNote.title : selectedFolder ? selectedFolder.title : workspace.name;
    const backLabel = activeNote && selectedFolder ? selectedFolder.title : selectedFolder ? workspace.name : __('Workspaces', 'family-notebook');

    // New-note template: a field that opens the template gallery.
    const templateField = (id) => (
        <TemplateField id={id} value={selectedTemplate} onOpen={() => setIsTemplateGalleryOpen(true)} onClear={() => setSelectedTemplate(null)} />
    );

    // --- PIECES ---
    const folderRows = (
        <div className="fn-list">
            {folders.map(folder => {
                const n = noteCount(folder.id);
                return (
                    <button type="button" key={folder.id} className="fn-row" onClick={() => openFolder(folder)}>
                        <span className="fn-row-icon" aria-hidden="true">📁</span>
                        <span className="fn-row-text">
                            <span className="fn-row-title" style={{ display: 'block' }}>{folder.title}</span>
                            <span className="fn-row-meta" style={{ display: 'block' }}>{countLabel(n)}</span>
                        </span>
                        <span className="fn-row-chev">{Icon.chevron(22)}</span>
                    </button>
                );
            })}
        </div>
    );

    const emptyWorkspace = (
        <div className="fn-empty">
            <span className="fn-empty-icon" aria-hidden="true">📂</span>
            <h3>{__('No folders yet', 'family-notebook')}</h3>
            <p>{__('Folders keep related notes together, like Meals or Chores.', 'family-notebook')}</p>
            {canEdit && (
                <button className="fn-btn fn-btn-primary fn-btn-lg" onClick={() => { setQuickAddType('folder'); setIsQuickAddOpen(true); }}>
                    {Icon.plus(18)} {__('Create Your First Folder', 'family-notebook')}
                </button>
            )}
        </div>
    );

    const workspaceHome = isLoading ? (
        <div className="fn-list">{[0, 1, 2].map(i => <div key={i} className="fn-skeleton" style={{ height: '68px' }} />)}</div>
    ) : folders.length === 0 ? emptyWorkspace : isMobile ? (
        <>
            <div className="fn-section-head">
                <div>
                    <h3>{__('Folders', 'family-notebook')}</h3>
                </div>
            </div>
            {folderRows}
        </>
    ) : (
        <>
            <div className="fn-section-head">
                <div>
                    <h3>{__('Select a Folder', 'family-notebook')}</h3>
                    <div className="fn-sub">{sprintf(_n('%d folder in this workspace', '%d folders in this workspace', folders.length, 'family-notebook'), folders.length)}</div>
                </div>
            </div>
            <div className="fn-card-grid">
                {folders.map(folder => (
                    <button type="button" key={folder.id} className="fn-card" onClick={() => openFolder(folder)}>
                        <span className="fn-row-icon" aria-hidden="true">📁</span>
                        <span className="fn-card-title">{folder.title}</span>
                        <span className="fn-row-meta">{countLabel(noteCount(folder.id))}</span>
                    </button>
                ))}
            </div>
        </>
    );

    const folderView = selectedFolder && (
        <div>
            <div className="fn-section-head">
                <div style={{ minWidth: 0 }}>
                    {!isMobile && <h3>{selectedFolder.title}</h3>}
                    <div className="fn-sub">{countLabel(activeNotes.length)}</div>
                </div>
                <div className="fn-section-actions">
                    {canEdit && (
                        <button className="fn-btn fn-btn-primary" onClick={() => setIsCreatingNote(!isCreatingNote)}>
                            {Icon.plus(18)} {__('New Note', 'family-notebook')}
                        </button>
                    )}
                    {!isMobile && <ActionMenu items={folderActions} isMobile={isMobile} buttonClass="fn-icon-btn fn-icon-btn-outline" label={__('Folder actions', 'family-notebook')} title={selectedFolder.title} />}
                </div>
            </div>

            {isCreatingNote && (
                <form onSubmit={(e) => handleCreateItem(e, false)} className="fn-form fn-inline-form">
                    <div className="fn-field">
                        <label className="fn-label" htmlFor="fn-new-note-title">{__('Create a New Note', 'family-notebook')}</label>
                        <input id="fn-new-note-title" className="fn-input" type="text" value={newNoteTitle} onChange={(e) => setNewNoteTitle(e.target.value)} placeholder={__("Note Title (e.g. Costco Trip)", 'family-notebook')} autoFocus />
                    </div>
                    <div className="fn-field">
                        <label className="fn-label" htmlFor="fn-new-note-tpl">{__('Start From Template', 'family-notebook')}</label>
                        {templateField('fn-new-note-tpl')}
                    </div>
                    <div className="fn-form-actions">
                        <button type="button" className="fn-btn" onClick={() => setIsCreatingNote(false)}>{__('Cancel', 'family-notebook')}</button>
                        <button type="submit" className="fn-btn fn-btn-primary">{__('Create Note', 'family-notebook')}</button>
                    </div>
                </form>
            )}

            {activeNotes.length === 0 && !isCreatingNote ? (
                <div className="fn-empty">
                    <span className="fn-empty-icon" aria-hidden="true">📝</span>
                    <h3>{__('This folder is empty.', 'family-notebook')}</h3>
                    {canEdit && <p>{__('Add a note for a list, a recipe or a chore chart.', 'family-notebook')}</p>}
                </div>
            ) : (
                <div className="fn-list">
                    {activeNotes.map(note => (
                        <div key={note.id} className="fn-row" role="button" tabIndex={0}
                            onClick={() => openNote(note.id)}
                            onKeyDown={(e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); openNote(note.id); } }}>
                            <span className="fn-row-icon" aria-hidden="true">📝</span>
                            <span className="fn-row-text"><span className="fn-row-title" style={{ display: 'block' }}>{note.title}</span></span>
                            {note.comments > 0 && <span className="fn-row-comments" title={sprintf(_n('%d comment', '%d comments', note.comments, 'family-notebook'), note.comments)}>💬 {note.comments}</span>}
                            {canEdit && <ActionMenu items={noteActions(note)} isMobile={isMobile} label={__('Note actions', 'family-notebook')} title={note.title} />}
                            <span className="fn-row-chev">{Icon.chevron(22)}</span>
                        </div>
                    ))}
                </div>
            )}
        </div>
    );

    const noteView = activeNoteId && (
        <NoteEditor
            key={`${activeNoteId}-${noteReload}`}
            noteId={activeNoteId}
            workspaceId={workspace.id}
            workspaceName={workspace.name}
            folderId={selectedFolder.id}
            workspaceColor={displayColor}
            onClose={() => goBack()}
            canEdit={canEdit}
            canTick={canTick}
            canManage={canManageUsers}
            onNoteCreated={(newNote) => {
                setItems([...items, newNote]);
                openNote(newNote.id);
            }}
            onNoteUpdated={(id, newTitle) => {
                setItems(items.map(item => item.id === id ? { ...item, title: newTitle } : item));
            }}
        />
    );

    const workspaceCard = !isLoading && (
        <WorkspaceCard workspace={workspace} canManage={canManageUsers} items={items} editRequest={cardEditRequest}
            onOpenNote={(id, folderId) => openNote(id, folderId)}
            onLogoChange={(logo) => onWorkspaceChange && onWorkspaceChange({ id: workspace.id, logo })} />
    );
    const homeSummary = !isLoading && folders.length > 0 && (
        <HomeSummary workspaceId={workspace.id} items={items} folders={folders} refreshKey={soonCount}
            onAllDates={() => setIsUpcomingOpen(true)}
            onOpenDate={(d) => { setPendingPage(d.note_id, d.page_id); openNote(d.note_id, d.parent_id); }}
            onOpenNote={(n) => openNote(n.id, n.parent_id)} />
    );
    const content = activeNoteId ? noteView : selectedFolder ? folderView : <>{workspaceCard}{homeSummary}{workspaceHome}</>;

    return (
        <div ref={rootRef} className={`fn-ws ${isMobile ? 'is-mobile' : ''} ${showTabs ? 'has-tabs' : ''}`} style={{ ...themeVars, position: 'relative', overflowX: 'clip', width: '100%' }}>
            <style>{`
                @media (max-width: 767px) {
                    html, body, #page-container, #et-main-area, #main-content,
                    .et_pb_section, .et_pb_row, .et_pb_column, .et_pb_module,
                    #family-notebook-root {
                        width: 100% !important; max-width: 100% !important;
                        padding-left: 0 !important; padding-right: 0 !important;
                        margin-left: 0 !important; margin-right: 0 !important;
                    }
                }
                .fn-icon-btn-outline { border: 1px solid #cbd5e1; color: #475569; }
                .fn-inline-form { background: var(--fn-soft); border: 1px solid var(--fn-line); border-radius: var(--fn-radius); padding: 18px; margin-bottom: 18px; }
                .fn-ws .fn-main .fn-print-zone h2 { letter-spacing: -.01em; }
                ${phoneStyles}
            `}</style>

            {isEmailPrefsOpen && <EmailPrefs onClose={() => setIsEmailPrefsOpen(false)} />}
            {isDevicesOpen && <OtherDevices onClose={() => setIsDevicesOpen(false)} />}
            {isYourDataOpen && <YourData onClose={() => setIsYourDataOpen(false)} />}
            {isSavingTemplate && <SaveWorkspaceTemplate workspace={workspace} onClose={() => setIsSavingTemplate(false)} />}
            {isDuplicating && <DuplicateWorkspace workspace={workspace} onClose={() => setIsDuplicating(false)} onDone={(ws) => { setIsDuplicating(false); onDuplicated(ws); }} />}
            {isMeOpen && (
                <MeSheet onClose={() => setIsMeOpen(false)} installPrompt={installPrompt}
                    onInstall={() => { setIsMeOpen(false); handleInstallApp(); }}
                    onEmailAlerts={() => { setIsMeOpen(false); setIsEmailPrefsOpen(true); }}
                    onDevices={() => { setIsMeOpen(false); setIsDevicesOpen(true); }}
                    onYourData={() => { setIsMeOpen(false); setIsYourDataOpen(true); }}
                    onAllWorkspaces={() => { setIsMeOpen(false); navigate({}); }} />
            )}

            {isTrashOpen && (
                <TrashSheet workspaceId={workspace.id} onClose={() => setIsTrashOpen(false)}
                    onRestored={() => apiFetch({ path: `/family-notebook/v1/notes?workspace_id=${workspace.id}` }).then(setItems).catch(console.error)} />
            )}

            {historyNote && (
                <HistorySheet noteId={historyNote.id} title={historyNote.title} onClose={() => setHistoryNote(null)}
                    onRestored={(r) => {
                        setItems(list => list.map(item => Number(item.id) === Number(historyNote.id) ? { ...item, title: r.title } : item));
                        if (Number(historyNote.id) === activeNoteId) setNoteReload(n => n + 1);
                    }} />
            )}

            {isUpcomingOpen && (
                <UpcomingSheet workspaceId={workspace.id} folders={folders} onClose={() => setIsUpcomingOpen(false)}
                    onOpen={(d) => {
                        setIsUpcomingOpen(false);
                        setPendingPage(d.note_id, Number(d.note_id) === activeNoteId ? null : d.page_id);
                        openNote(d.note_id, d.parent_id);
                    }} />
            )}

            {isSearching && (
                <SearchSheet workspaceId={workspace.id} folders={folders} onClose={() => setIsSearching(false)}
                    onOpen={(hit) => {
                        setIsSearching(false);
                        setPendingPage(hit.id, hit.page_id);
                        openNote(hit.id, hit.parent_id);
                    }} />
            )}

            <input type="file" accept=".json" ref={fileInputRef} style={{ display: 'none' }} onChange={handleFileChange} />

            {/* APP BAR: back, where you are, workspace actions */}
            <header className={`fn-appbar fn-hide-print ${isLightHeader ? 'is-light' : ''}`}>
                <button type="button" className="fn-back-pill" onClick={goBack} aria-label={sprintf(__('Back to %s', 'family-notebook'), backLabel)} title={sprintf(__('Back to %s', 'family-notebook'), backLabel)}>
                    {Icon.back(20)}<span className="fn-back-label">{backLabel}</span>
                </button>
                <div className="fn-appbar-title">
                    {isMobile ? (
                        <h2>{barTitle}</h2>
                    ) : (
                        <>
                            <nav className="fn-crumbs" aria-label={__('Breadcrumb', 'family-notebook')}>
                                <button type="button" className="fn-crumb" onClick={() => navigate({})}>{__('Workspaces', 'family-notebook')}</button>
                                {(selectedFolder || activeNote) && <><span className="fn-crumb-sep">{Icon.chevron(14)}</span><button type="button" className="fn-crumb" onClick={() => toWorkspace()}>{workspace.name}</button></>}
                                {activeNote && selectedFolder && <><span className="fn-crumb-sep">{Icon.chevron(14)}</span><button type="button" className="fn-crumb" onClick={() => openFolder(selectedFolder)}>{selectedFolder.title}</button></>}
                            </nav>
                            <h2>{barTitle}</h2>
                        </>
                    )}
                </div>
                <div className="fn-appbar-actions">
                    {!showTabs && <UpcomingButton isMobile={isMobile} count={soonCount} onClick={() => setIsUpcomingOpen(true)} />}
                    {!showTabs && <SearchButton isMobile={isMobile} onClick={() => setIsSearching(true)} />}
                    {!isMobile && canManageUsers && (
                        <button type="button" className="fn-appbar-btn" onClick={() => setIsManagingUsers(true)} title={__('Manage Access', 'family-notebook')} aria-label={__('Manage Access', 'family-notebook')}>{Icon.users(18)} <span className="fn-appbar-btn-label">{__('Manage Access', 'family-notebook')}</span></button>
                    )}
                    {!isMobile && (
                        workspaces.length > 1 ? (
                            <WorkspaceSwitcher workspaces={workspaces} current={workspace.id} onPick={(w) => navigate({ ws: String(w.id) })} onAll={() => navigate({})} />
                        ) : (
                            <button type="button" className="fn-appbar-btn" onClick={() => navigate({})} title={__('Switch Workspace', 'family-notebook')} aria-label={__('Switch Workspace', 'family-notebook')}>{Icon.grid(18)} <span className="fn-appbar-btn-label">{__('Switch Workspace', 'family-notebook')}</span></button>
                        )
                    )}
                    {isMobile && selectedFolder && !activeNote && <ActionMenu items={folderActions} isMobile label={__('Folder actions', 'family-notebook')} title={selectedFolder.title} />}
                    {!(isMobile && selectedFolder) && <ActionMenu items={workspaceActions} isMobile={isMobile} label={__('Workspace actions', 'family-notebook')} title={workspace.name} />}
                </div>
            </header>

            {isMobile ? (
                <div key={viewKey} className={`fn-body-mobile ${viewAnim}`}>
                    {selectedFolder && (
                        <nav className="fn-trail fn-hide-print" ref={(el) => { if (el) el.scrollLeft = el.scrollWidth; }} aria-label={__('Breadcrumb', 'family-notebook')}>
                            <button type="button" onClick={() => navigate({})} aria-label={__('Workspaces', 'family-notebook')} title={__('Workspaces', 'family-notebook')}>{Icon.grid(16)}</button>
                            <span className="fn-trail-sep" aria-hidden="true">{Icon.chevron(14)}</span>
                            <button type="button" onClick={() => toWorkspace()}>{workspace.name}</button>
                            <span className="fn-trail-sep" aria-hidden="true">{Icon.chevron(14)}</span>
                            {activeNote ? (
                                <button type="button" onClick={() => openFolder(selectedFolder)}>📁 {selectedFolder.title}</button>
                            ) : (
                                <span className="fn-trail-here" aria-current="page">📁 {selectedFolder.title}</span>
                            )}
                        </nav>
                    )}
                    {content}
                </div>
            ) : (
                <div className="fn-layout">
                    <aside className="fn-sidebar fn-hide-print" aria-label={__('Folders', 'family-notebook')}>
                        <div className="fn-sidebar-head">
                            <h3>{__('Folders', 'family-notebook')}</h3>
                            {canEdit && (
                                <button type="button" className="fn-icon-btn" style={{ color: 'var(--fn-muted)', width: '32px', height: '32px' }} onClick={() => setIsCreatingFolder(!isCreatingFolder)} title={__('New Folder', 'family-notebook')} aria-label={__('New Folder', 'family-notebook')}>{Icon.plus(18)}</button>
                            )}
                        </div>
                        {isCreatingFolder && (
                            <form onSubmit={(e) => handleCreateItem(e, true)} className="fn-form" style={{ marginBottom: '12px', gap: '8px' }}>
                                <input className="fn-input" type="text" value={newFolderName} onChange={(e) => setNewFolderName(e.target.value)} placeholder={__("Folder name...", 'family-notebook')} autoFocus
                                    onKeyDown={(e) => { if (e.key === 'Escape') setIsCreatingFolder(false); }} />
                                <div style={{ display: 'flex', gap: '6px' }}>
                                    <button type="button" className="fn-btn" style={{ flex: 1 }} onClick={() => setIsCreatingFolder(false)}>{__('Cancel', 'family-notebook')}</button>
                                    <button type="submit" className="fn-btn fn-btn-primary" style={{ flex: 1 }}>{__('Save', 'family-notebook')}</button>
                                </div>
                            </form>
                        )}
                        {isLoading ? (
                            [0, 1, 2].map(i => <div key={i} className="fn-skeleton" style={{ height: '40px', marginBottom: '6px' }} />)
                        ) : (
                            <ul className="fn-folder-nav">
                                {folders.map(folder => (
                                    <li key={folder.id}>
                                        <button type="button" className={`fn-folder-link ${selectedFolder && selectedFolder.id === folder.id ? 'is-active' : ''}`}
                                            aria-current={selectedFolder && selectedFolder.id === folder.id ? 'page' : undefined}
                                            onClick={() => openFolder(folder)}>
                                            <span aria-hidden="true">📁</span>
                                            <span className="fn-folder-name">{folder.title}</span>
                                            <span className="fn-count">{noteCount(folder.id)}</span>
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        )}
                        {folders.length === 0 && !isLoading && <p style={{ color: 'var(--fn-muted)', fontSize: '14px', margin: '8px 4px' }}>{__('No folders yet.', 'family-notebook')}</p>}
                        {canEdit && (
                            <button type="button" className="fn-btn fn-btn-block" style={{ marginTop: '12px', fontSize: '13px', minHeight: '36px', color: 'var(--fn-muted)' }} onClick={() => fileInputRef.current && fileInputRef.current.click()} disabled={isImporting}>
                                {isImporting ? __('Importing...', 'family-notebook') : __('↑ Upload Template', 'family-notebook')}
                            </button>
                        )}
                    </aside>
                    <main className="fn-main">
                        <div key={viewKey} className={viewAnim}>{content}</div>
                    </main>
                </div>
            )}

            {/* QUICK ADD */}
            {canEdit && !activeNoteId && (
                <button type="button" className="fn-fab fn-hide-print" onClick={() => {
                    if (selectedFolder) setQuickAddTargetFolder(String(selectedFolder.id));
                    setQuickAddType(folders.length === 0 ? 'folder' : 'note');
                    setIsQuickAddOpen(true);
                }} aria-label={__('Quick Add', 'family-notebook')} title={__('Quick Add', 'family-notebook')}>
                    {Icon.plus(28)}
                </button>
            )}

            {isQuickAddOpen && (
                <Sheet title={__('Quick Add', 'family-notebook')} onClose={() => setIsQuickAddOpen(false)}>
                    <div className="fn-seg" role="tablist" style={{ marginBottom: '16px' }}>
                        <button type="button" role="tab" aria-selected={quickAddType === 'note'} className={quickAddType === 'note' ? 'is-on' : ''} onClick={() => setQuickAddType('note')}>📝 {__('New Note', 'family-notebook')}</button>
                        <button type="button" role="tab" aria-selected={quickAddType === 'folder'} className={quickAddType === 'folder' ? 'is-on' : ''} onClick={() => setQuickAddType('folder')}>📁 {__('New Folder', 'family-notebook')}</button>
                    </div>
                    <form onSubmit={handleQuickAddSubmit} className="fn-form">
                        {quickAddType === 'folder' ? (
                            <input className="fn-input" type="text" value={newFolderName} onChange={(e) => setNewFolderName(e.target.value)} placeholder={__("Folder Name...", 'family-notebook')} required autoFocus />
                        ) : (
                            <>
                                <input className="fn-input" type="text" value={newNoteTitle} onChange={(e) => setNewNoteTitle(e.target.value)} placeholder={__("Note Title...", 'family-notebook')} required autoFocus />
                                <select className="fn-input" value={quickAddTargetFolder} onChange={(e) => setQuickAddTargetFolder(e.target.value)} required>
                                    <option value="" disabled>{__('-- Select Destination Folder --', 'family-notebook')}</option>
                                    {folders.map(f => <option key={f.id} value={f.id}>{f.title}</option>)}
                                </select>
                                {templateField('fn-quick-note-tpl')}
                            </>
                        )}
                        <button type="submit" className="fn-btn fn-btn-primary fn-btn-lg">
                            {quickAddType === 'note' ? __('Create Note', 'family-notebook') : __('Create Folder', 'family-notebook')}
                        </button>
                    </form>
                </Sheet>
            )}

            {isTemplateGalleryOpen && (
                <TemplateGallery workspaceId={workspace.id} kind="note" canEdit={canEdit} allowBlank
                    onClose={() => setIsTemplateGalleryOpen(false)}
                    onPick={(tpl) => {
                        setSelectedTemplate(tpl);
                        if (tpl && !newNoteTitle.trim()) setNewNoteTitle(tpl.title);
                        setIsTemplateGalleryOpen(false);
                    }} />
            )}

            {renameFolderValue !== null && selectedFolder && (
                <Sheet title={__('Rename Folder', 'family-notebook')} onClose={() => setRenameFolderValue(null)}>
                    <form onSubmit={handleRenameFolder} className="fn-form">
                        <input className="fn-input" type="text" value={renameFolderValue} onChange={(e) => setRenameFolderValue(e.target.value)} placeholder={__("Enter new folder name:", 'family-notebook')} autoFocus required />
                        <div className="fn-form-actions">
                            <button type="button" className="fn-btn" onClick={() => setRenameFolderValue(null)}>{__('Cancel', 'family-notebook')}</button>
                            <button type="submit" className="fn-btn fn-btn-primary">{__('Save', 'family-notebook')}</button>
                        </div>
                    </form>
                </Sheet>
            )}

            {/* MANAGE ACCESS */}
            {isManagingUsers && (
                <Sheet title={__('Workspace Access', 'family-notebook')} onClose={() => setIsManagingUsers(false)} wide>
                    {canManageUsers && <InviteLink workspaceId={workspace.id} workspaceName={workspace.name} />}
                    <div className="fn-label" style={{ marginBottom: '6px' }}>{__('Invite by email', 'family-notebook')}</div>
                    <form onSubmit={handleInviteUser} style={{ display: 'flex', flexDirection: isMobile ? 'column' : 'row', gap: '10px', marginBottom: '24px' }}>
                        <input className="fn-input" type="email" placeholder={__("Enter user's WordPress email...", 'family-notebook')} value={inviteEmail} onChange={(e) => setInviteEmail(e.target.value)} required style={{ flex: 1 }} />
                        <button disabled={isInviting} className="fn-btn fn-btn-primary" style={{ minHeight: '44px' }}>
                            {isInviting ? __('Sending...', 'family-notebook') : __('Invite', 'family-notebook')}
                        </button>
                    </form>

                    <div className="fn-label" style={{ marginBottom: '6px' }}>{__('Current Members', 'family-notebook')}</div>
                    <ul style={{ listStyle: 'none', padding: 0, margin: 0, maxHeight: '50vh', overflowY: 'auto' }}>
                        {workspaceUsers.map(user => (
                            <li key={user.id} style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: '10px', flexWrap: 'wrap', padding: '12px 0', borderBottom: '1px solid #f1f5f9' }}>
                                <div style={{ minWidth: 0 }}>
                                    <div style={{ fontWeight: 600, color: '#334155' }}>
                                        {user.name}
                                        {user.is_owner && <span style={{ fontSize: '11px', backgroundColor: '#e2e8f0', padding: '2px 8px', borderRadius: '10px', marginLeft: '8px' }}>{__('Owner', 'family-notebook')}</span>}
                                    </div>
                                    <div style={{ fontSize: '13px', color: '#475569', wordBreak: 'break-all' }}>{user.email}</div>
                                </div>
                                <div style={{ display: 'flex', alignItems: 'center', gap: '8px' }}>
                                    {canManageUsers ? (
                                        <select className="fn-input" style={{ minHeight: '38px', width: 'auto', fontSize: '14px', padding: '6px 10px' }}
                                            value={user.role || (user.is_owner ? 'owner' : 'viewer')}
                                            onChange={(e) => handleUpdateUserRole(user.id, e.target.value)}
                                            disabled={!isOwner && user.is_owner}>
                                            {(isOwner || user.is_owner) && <option value="owner">{__('Owner', 'family-notebook')}</option>}
                                            <option value="organizer">{__('Organizer', 'family-notebook')}</option>
                                            <option value="user">{__('User', 'family-notebook')}</option>
                                            <option value="contributor">{__('Contributor', 'family-notebook')}</option>
                                            <option value="viewer">{__('Viewer', 'family-notebook')}</option>
                                        </select>
                                    ) : (
                                        <span style={{ fontSize: '12px', backgroundColor: '#e2e8f0', padding: '4px 10px', borderRadius: '999px', textTransform: 'capitalize', color: '#475569' }}>{user.role}</span>
                                    )}
                                    {canManageUsers && !user.is_owner && (
                                        <button onClick={() => handleRemoveUser(user.id, user.name)} className="fn-btn fn-btn-danger" style={{ minHeight: '38px', padding: '6px 12px' }}>{__('Remove', 'family-notebook')}</button>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                    <StorageUsage workspaceId={workspace.id} />
                </Sheet>
            )}

            {/* MOVE / COPY NOTE */}
            {actionNote && (
                <Sheet title={actionNote.type === 'copy' ? __('Copy Note', 'family-notebook') : __('Move Note', 'family-notebook')} onClose={() => setActionNote(null)}>
                    <p style={{ margin: '0 0 12px', color: '#475569', fontSize: '14px' }}>{__('Select destination folder:', 'family-notebook')}</p>
                    <div className="fn-list" style={{ maxHeight: '50vh', overflowY: 'auto', gap: '8px' }}>
                        {folders.filter(f => actionNote.type === 'copy' || f.id !== selectedFolder?.id).map(f => (
                            <button type="button" key={f.id} className="fn-row" style={{ minHeight: '54px' }} onClick={() => submitNoteAction(f.id)}>
                                <span aria-hidden="true">📁</span>
                                <span className="fn-row-text"><span className="fn-row-title" style={{ display: 'block', fontSize: '16px' }}>{f.title}</span></span>
                            </button>
                        ))}
                        {folders.filter(f => actionNote.type === 'copy' || f.id !== selectedFolder?.id).length === 0 && (
                            <p style={{ color: '#ef4444', fontSize: '14px', textAlign: 'center', padding: '10px 0' }}>{__('No other folders available.', 'family-notebook')}</p>
                        )}
                    </div>
                </Sheet>
            )}

            {/* EDIT WORKSPACE */}
            {isEditingWorkspace && (
                <Sheet title={__('Edit Workspace', 'family-notebook')} onClose={() => { setIsEditingWorkspace(false); setEditWorkspaceColor(formatColorForPicker(workspace.color)); setEditWorkspaceName(workspace.name); }}>
                    <form onSubmit={handleSaveWorkspaceEdit} className="fn-form">
                        <div className="fn-field">
                            <label className="fn-label" htmlFor="fn-ws-name">{__('Workspace Name', 'family-notebook')}</label>
                            <input id="fn-ws-name" className="fn-input" type="text" value={editWorkspaceName} onChange={(e) => setEditWorkspaceName(e.target.value)} required />
                        </div>
                        <div className="fn-field">
                            <label className="fn-label" htmlFor="fn-ws-color">{__('Theme Color', 'family-notebook')}</label>
                            <input id="fn-ws-color" type="color" value={editWorkspaceColor} onChange={(e) => setEditWorkspaceColor(e.target.value)} style={{ width: '100%', height: '44px', padding: '2px', border: '1px solid #cbd5e1', borderRadius: '10px', cursor: 'pointer', background: '#fff' }} />
                        </div>
                        <div className="fn-form-actions">
                            <button type="button" className="fn-btn" onClick={() => { setIsEditingWorkspace(false); setEditWorkspaceColor(formatColorForPicker(workspace.color)); setEditWorkspaceName(workspace.name); }}>{__('Cancel', 'family-notebook')}</button>
                            <button type="submit" className="fn-btn" style={{ backgroundColor: editWorkspaceColor, color: getContrastTextColor(editWorkspaceColor), borderColor: 'transparent' }}>{__('Save Changes', 'family-notebook')}</button>
                        </div>
                    </form>
                </Sheet>
            )}

            {showTabs && (
                <PhoneTabs soonCount={soonCount}
                    active={isMeOpen ? 'me' : isSearching ? 'search' : isUpcomingOpen ? 'upcoming' : (!selectedFolder ? 'home' : '')}
                    onHome={() => toWorkspace()} onSearch={() => setIsSearching(true)}
                    onUpcoming={() => setIsUpcomingOpen(true)} onMe={() => setIsMeOpen(true)} />
            )}
        </div>
    );
};

export default WorkspaceView;
