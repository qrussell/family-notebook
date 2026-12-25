import { __, sprintf } from '@wordpress/i18n';
import { useState, useEffect, useRef } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { getBlockType, createBlock, cloneBlock, categoriesIn, BLOCK_GROUPS, blocksInGroup, UnknownBlock } from '../blocks';
import { Sheet } from './ui';
import { mergeNoteTabs, toTabs } from '../offline/merge';
import * as offline from '../offline';
import { setLeaveGuard, takePendingPage } from '../nav';
import { isTextEditing } from './RichTextEditor';
import PageTabs, { pageTabStyles, pageChipStyles } from './PageTabs';
import { TemplateGallery, SaveTemplateSheet, pageFromTemplate } from './TemplateGallery';
import Comments from './Comments';
import { subscribeChanges } from '../changes';
import { markPrintPath, clearPrintPath, whenPrintReady, printStyles } from '../print';

// What the server stored after cleaning the HTML; the base for later merges.
const blockToolStyles = `
    .fn-block-shell { position: relative; border-radius: 10px; }
    .fn-block-shell.has-tools { padding-top: 6px; }
    .fn-block-tools { position: absolute; top: -12px; right: 12px; display: flex; gap: 0; background: #fff; border: 1px solid #cbd5e1; border-radius: 999px; box-shadow: 0 2px 6px rgba(15,23,42,.08); overflow: hidden; z-index: 10; opacity: 0; transition: opacity .15s; }
    .fn-block-shell:hover > .fn-block-tools, .fn-block-shell:focus-within > .fn-block-tools, .fn-block-shell.is-editing > .fn-block-tools, .fn-block-tools.is-review { opacity: 1; }
    @media (hover: none) { .fn-block-tools { opacity: 1; } }
    .fn-block-tool { background: transparent; border: 0; border-right: 1px solid #e2e8f0; padding: 6px 11px; min-height: 32px; cursor: pointer; color: #334155; font-size: 13px; font-weight: 600; line-height: 1; }
    .fn-block-tool:last-child { border-right: 0; }
    .fn-block-tool:disabled { opacity: .3; cursor: not-allowed; }
    .fn-block-tool.is-danger { color: #b91c1c; font-size: 17px; }
    .fn-block-tool.is-done { color: #fff; background: var(--fn-accent, #0284c7); }
    .fn-block-tool:focus-visible { outline: 2px solid var(--fn-accent, #0284c7); outline-offset: -2px; }
    .fn-block-shell.is-editing { box-shadow: 0 0 0 2px var(--fn-accent, #0284c7); }
    .fn-insert-block { position: absolute; top: -14px; left: 12px; width: 28px; height: 28px; border-radius: 50%; border: 1px solid #cbd5e1; background: #fff; color: #475569; font-size: 18px; line-height: 1; cursor: pointer; z-index: 9; opacity: 0; transition: opacity .15s; display: flex; align-items: center; justify-content: center; padding: 0; }
    .fn-block-shell:hover > .fn-insert-block, .fn-insert-block:focus-visible { opacity: 1; }
    @media (hover: none) { .fn-insert-block { display: none; } }
    .fn-add-block-bar { padding: 15px; background-color: #f1f5f9; border-radius: 8px; }
    .fn-add-block-bar .fn-search-note { margin: 10px 0 0; }
    .fn-note-title-input { font-size: 28px; font-weight: bold; color: #0f172a; border: 1px solid transparent; border-radius: 8px; padding: 2px 6px; margin: 0 0 18px -7px; width: calc(100% + 7px); background: transparent; outline: none; font-family: inherit; }
    .fn-note-title-input:hover { border-color: #e2e8f0; }
    .fn-note-title-input:focus { border-color: var(--fn-accent, #0284c7); background: #fff; }
    @media (max-width: 768px) { .fn-note-title-input { font-size: 22px; margin-bottom: 12px; } }
    .fn-print-title-only { display: none; }
    @media print { .fn-print-zone .fn-print-title-only { display: block !important; } .fn-print-zone .fn-note-title-input { display: none !important; } }
`;

const storedTabs = (res, sent) => {
    const stored = res && res.content ? toTabs(res.content) : [];
    return stored.length ? stored : sent;
};

const NoteEditor = ({ noteId, workspaceId, workspaceName = '', folderId, workspaceColor, onClose, onNoteCreated, onNoteUpdated, onTemplateSaved, canEdit = true, canTick = canEdit, canManage = false }) => {
    const [title, setTitle] = useState('');
    const [tabs, setTabs] = useState([]);
    
    // NEW STATES FOR VERSION CONTROL
    const [baseTabs, setBaseTabs] = useState([]);
    const [lastModified, setLastModified] = useState(null);
    const [isMergeMode, setIsMergeMode] = useState(false);
    const [serverTabsState, setServerTabsState] = useState(null);

    const [activeTabId, setActiveTabId] = useState(null);
    const [isLoading, setIsLoading] = useState(true);
    const [isSaving, setIsSaving] = useState(false);
    // Edit in place: people who may edit change blocks where they are, one block at a time, and
    // every change saves by itself. isEditMode is only the review of offline changes that could
    // not be combined automatically (openOfflineConflict).
    const [isEditMode, setIsEditMode] = useState(false);
    const [editingBlockId, setEditingBlockId] = useState(null);
    const editingRef = useRef(null);
    editingRef.current = editingBlockId;
    const [insertAt, setInsertAt] = useState(null); // where Add Block puts the new block
    const [syncNotice, setSyncNotice] = useState('');
    const [isAddingBlock, setIsAddingBlock] = useState(false);
    // Print or save as PDF: printAll renders every page for the print; the sheet asks which.
    const [printAll, setPrintAll] = useState(false);
    const [isPrintSheetOpen, setIsPrintSheetOpen] = useState(false);

    // Refs so queued saves and the poller always see the latest server version.
    const lastModRef = useRef(null);
    const baseRef = useRef([]);
    const saveChain = useRef(Promise.resolve());
    const pendingSaves = useRef(0);
    const setLM = (v) => { lastModRef.current = v; setLastModified(v); };
    const setBase = (t) => { baseRef.current = t; setBaseTabs(t); };
    const savedTitleRef = useRef('');
    // Latest tabs, so quick edits from different blocks (or a text block saving as it
    // unmounts) never build on a stale copy.
    const tabsRef = useRef(tabs);
    tabsRef.current = tabs;
    const titleRef = useRef(title);
    titleRef.current = title;
    // Typing saves after a short pause; leaving the note, hiding the app or Done saves at once.
    const saveTimer = useRef(null);
    const queuedTabs = useRef(null);

    useEffect(() => {
        if (!syncNotice) return;
        const t = setTimeout(() => setSyncNotice(''), 8000);
        return () => clearTimeout(t);
    }, [syncNotice]);

    useEffect(() => {
        setIsLoading(true);
        apiFetch({ path: `/family-notebook/v1/notes/${noteId}` })
            .then((data) => {
                setTitle(data.title);
                savedTitleRef.current = data.title;
                let loadedContent = data.content;
                let initialTabs = [];
                
                if (Array.isArray(loadedContent) && loadedContent.length > 0) {
                    initialTabs = [{ id: `tab_${Date.now()}`, title: __('Page 1', 'family-notebook'), blocks: loadedContent }];
                } else if (loadedContent && loadedContent.tabs) {
                    initialTabs = loadedContent.tabs;
                } else {
                    initialTabs = [{ id: `tab_${Date.now()}`, title: __('Page 1', 'family-notebook'), blocks: [] }];
                }
                
                setTabs(initialTabs);
                setBase(initialTabs); // Save pristine state for merging
                setLM(data.last_modified); // Save database timestamp
                // Opened from a search result: start on the page that matched.
                const wantPage = takePendingPage(Number(noteId));
                setActiveTabId(initialTabs.some(t => t.id === wantPage) ? wantPage : initialTabs[0].id);

                setIsLoading(false);
                // Offline edits to this note that could not be merged automatically.
                return offline.getConflict(Number(noteId)).then(openOfflineConflict);
            })
            .catch(console.error);
    }, [noteId, canEdit]);

    // --- OFFLINE SYNC EVENTS ---
    useEffect(() => {
        const onSynced = (e) => {
            const d = e.detail;
            if (d.noteId !== Number(noteId) || d.stillPending) return;
            if (isTextEditing()) return; // don't swap the page under someone typing
            if (!d.merged) {
                setLM(d.lastModified);
            } else if (!isEditMode && !isMergeMode) {
                const merged = toTabs(d.content);
                setTabs(merged);
                setBase(merged);
                setLM(d.lastModified);
            }
        };
        const onConflict = (e) => {
            if (e.detail.noteId === Number(noteId)) offline.getConflict(Number(noteId)).then(openOfflineConflict);
        };
        window.addEventListener('fn-offline-synced', onSynced);
        window.addEventListener('fn-offline-conflict', onConflict);
        return () => {
            window.removeEventListener('fn-offline-synced', onSynced);
            window.removeEventListener('fn-offline-conflict', onConflict);
        };
    }, [noteId, isEditMode, isMergeMode]);

    // A search result for this note, while it is already open: switch to the page that matched.
    useEffect(() => {
        const onOpenPage = (e) => {
            if (!e.detail || e.detail.noteId !== Number(noteId)) return;
            const page = takePendingPage(Number(noteId));
            if (page && tabsRef.current.some(t => t.id === page)) setActiveTabId(page);
        };
        window.addEventListener('famnb-open-page', onOpenPage);
        return () => window.removeEventListener('famnb-open-page', onOpenPage);
    }, [noteId]);

    // --- LIGHT CHANGE CHECK ---
    // Other people's changes are shown quietly while this note is being viewed. A small check
    // every 15 seconds (src/changes.js) says whether this note changed; only then is it downloaded.
    useEffect(() => {
        if (isEditMode || isMergeMode) return undefined;

        const fetchUpdates = () => {
            const busy = () => pendingSaves.current > 0 || saveTimer.current || editingRef.current || isTextEditing();
            if (document.visibilityState !== 'visible' || busy()) return;

            apiFetch({ path: `/family-notebook/v1/notes/${noteId}` })
                .then((data) => {
                    // Skip if nothing changed, or if a change of ours started meanwhile.
                    if (!data || data.last_modified === lastModRef.current || busy()) return;
                    const serverTabs = toTabs(data.content);
                    if (serverTabs.length) {
                        setTabs(serverTabs);
                        setBase(serverTabs);
                        setActiveTabId(current => serverTabs.some(t => t.id === current) ? current : serverTabs[0].id);
                    }
                    if (typeof data.title === 'string') { setTitle(data.title); savedTitleRef.current = data.title; }
                    setLM(data.last_modified);
                })
                .catch(err => console.error("Sync failed:", err));
        };

        return subscribeChanges(workspaceId, ({ notes }) => {
            const mine = notes.find(n => Number(n.id) === Number(noteId));
            if (mine && mine.version !== lastModRef.current) fetchUpdates();
        });
    }, [noteId, workspaceId, isEditMode, isMergeMode]);

    // Printing (the Print button, Ctrl+P or the browser's menu) prints only the note.
    useEffect(() => {
        const before = () => markPrintPath();
        const after = () => { clearPrintPath(); setPrintAll(false); };
        window.addEventListener('beforeprint', before);
        window.addEventListener('afterprint', after);
        return () => { window.removeEventListener('beforeprint', before); window.removeEventListener('afterprint', after); clearPrintPath(); };
    }, []);
    useEffect(() => {
        if (!printAll) return undefined;
        let live = true;
        whenPrintReady().then(() => { if (live) { markPrintPath(); window.print(); } });
        return () => { live = false; };
    }, [printAll]);
    const startPrint = (all) => {
        setIsPrintSheetOpen(false);
        if (all) { setPrintAll(true); return; }
        whenPrintReady().then(() => { markPrintPath(); window.print(); });
    };
    const onPrintClick = () => (tabs.length > 1 ? setIsPrintSheetOpen(true) : startPrint(false));

    // Changes save by themselves: leaving the note or the page saves what is still waiting.
    // Only the review of offline changes (isEditMode) asks before leaving without saving.
    const hasUnsavedLayout = () => isEditMode && canEdit && (title !== savedTitleRef.current || JSON.stringify(tabs) !== JSON.stringify(baseRef.current));
    const guardRef = useRef(hasUnsavedLayout);
    guardRef.current = hasUnsavedLayout;
    const flushRef = useRef(() => {});
    useEffect(() => {
        setLeaveGuard(() => {
            flushRef.current();
            return !guardRef.current() || window.confirm(__('You have unsaved changes. Leave without saving them?', 'family-notebook'));
        });
        const onUnload = (e) => {
            flushRef.current();
            if (guardRef.current() || pendingSaves.current > 0) { e.preventDefault(); e.returnValue = ''; }
        };
        const onHide = () => { if (document.visibilityState === 'hidden') flushRef.current(); };
        window.addEventListener('beforeunload', onUnload);
        window.addEventListener('pagehide', onHide);
        document.addEventListener('visibilitychange', onHide);
        return () => {
            flushRef.current();
            setLeaveGuard(null);
            window.removeEventListener('beforeunload', onUnload);
            window.removeEventListener('pagehide', onHide);
            document.removeEventListener('visibilitychange', onHide);
        };
    }, []);

    const cancelLayoutEdit = () => {
        if (hasUnsavedLayout() && !window.confirm(__('Discard your layout changes?', 'family-notebook'))) return;
        const base = baseRef.current;
        setTabs(base);
        setTitle(savedTitleRef.current);
        setActiveTabId(current => base.some(t => t.id === current) ? current : (base[0] && base[0].id));
        setIsEditMode(false);
    };

    const activeTab = tabs.find(t => t.id === activeTabId) || tabs[0];
    const activeBlocks = activeTab ? (activeTab.blocks || []) : [];

    // Show this device's unsynced version against the server's in the merge screen.
    const openOfflineConflict = (conflict) => {
        if (!conflict || !canEdit) return;
        const local = toTabs(conflict.content);
        const base = toTabs(conflict.baseContent);
        if (!local.length) return;
        setTabs(local);
        setBase(base);
        setLM(conflict.baseLastModified);
        setActiveTabId(local[0].id);
        setIsEditMode(true);
        handleConflictResponse({ server_blocks: { tabs: conflict.serverTabs || [] }, db_modified: conflict.dbModified }, { base, local, noteTitle: conflict.title || title, onSaved: () => setIsEditMode(false) });
    };

    // --- CONFLICT RESOLUTION BRAIN ---
    // Someone else saved this note since we last loaded it. Combine both sets of
    // changes and save quietly; only a real clash with the user's own edits made in
    // Edit Layout opens the conflict screen.
    const handleConflictResponse = (errData, opts = {}) => {
        const { base = baseRef.current, local = tabs, noteTitle = title, fromView = false, onSaved, attempt = 0 } = opts;
        const serverTabs = toTabs(errData && errData.server_blocks);
        const dbModified = errData && errData.db_modified;
        const { tabs: merged, conflicts } = mergeNoteTabs(base, local, serverTabs);

        if (conflicts.length === 0) {
            setTabs(merged);
            setBase(serverTabs);
            setLM(dbModified);
            return apiFetch({
                path: `/family-notebook/v1/notes/${noteId}`,
                method: 'PUT',
                data: { title: noteTitle, content: { tabs: merged }, last_modified: dbModified }
            }).then(res => {
                setLM(res.last_modified);
                setBase(storedTabs(res, merged));
                if (onSaved) onSaved();
            }).catch(err => {
                if ((err.code === 'conflict' || err.status === 409) && attempt < 3) {
                    return handleConflictResponse(err.data, { ...opts, base: serverTabs, local: merged, attempt: attempt + 1 });
                }
                throw err;
            });
        }

        if (fromView) {
            // Both people changed the same item at the same moment while viewing:
            // show the other person's version and say so, without leaving view mode.
            setTabs(serverTabs);
            setBase(serverTabs);
            setLM(dbModified);
            setActiveTabId(current => serverTabs.some(t => t.id === current) ? current : (serverTabs[0] && serverTabs[0].id));
            setSyncNotice(__('Someone else changed this at the same time, so their version is shown. Check your last change.', 'family-notebook'));
            return Promise.resolve();
        }

        // HARD CONFLICT while editing the layout - show the conflict screen
        setServerTabsState(serverTabs);
        setIsMergeMode(true);
        return Promise.resolve();
    };

    // Saves made while viewing (ticking items, renaming a page) run one at a time, so
    // quick taps never conflict with each other.
    const silentAutoSave = (currentTabs) => {
        // Contributors save too: the server keeps only their ticks.
        if (!canEdit && !canTick) return;
        const editBase = baseRef.current;
        const viewing = !isEditMode;
        pendingSaves.current += 1;
        saveChain.current = saveChain.current.then(() => {
            let toSend = currentTabs;
            if (baseRef.current !== editBase) {
                // The server version moved on since this change was made: re-apply it on top.
                const m = mergeNoteTabs(editBase, currentTabs, baseRef.current);
                if (!m.conflicts.length) toSend = m.tabs;
            }
            return apiFetch({
                path: `/family-notebook/v1/notes/${noteId}`,
                method: 'PUT',
                data: { title: titleRef.current, content: { tabs: toSend }, last_modified: lastModRef.current }
            })
            .then(res => {
                setLM(res.last_modified);
                setBase(storedTabs(res, toSend));
                savedTitleRef.current = titleRef.current;
                if (toSend !== currentTabs && pendingSaves.current === 1 && !saveTimer.current) setTabs(toSend);
            })
            .catch(err => {
                if (err.code === 'conflict' || err.status === 409) {
                    return handleConflictResponse(err.data, { base: baseRef.current, local: toSend, fromView: viewing });
                }
                throw err;
            });
        }).catch(console.error).then(() => { pendingSaves.current -= 1; });
    };

    // Typing in a block saves after a short pause, so a word is one save, not one per letter.
    const flushSave = () => {
        if (!saveTimer.current) return;
        clearTimeout(saveTimer.current);
        saveTimer.current = null;
        const queued = queuedTabs.current;
        queuedTabs.current = null;
        if (queued) silentAutoSave(queued);
    };
    flushRef.current = flushSave;
    const queueSave = (currentTabs, delay = 700) => {
        queuedTabs.current = currentTabs;
        if (saveTimer.current) clearTimeout(saveTimer.current);
        saveTimer.current = setTimeout(flushSave, delay);
    };
    const saveNow = (currentTabs) => {
        if (saveTimer.current) { clearTimeout(saveTimer.current); saveTimer.current = null; queuedTabs.current = null; }
        silentAutoSave(currentTabs);
    };

    // The note's title, renamed in place: saved when the field is left.
    const commitTitle = () => {
        if (!canEdit || title === savedTitleRef.current) return;
        if (!title.trim()) { setTitle(savedTitleRef.current); return; }
        saveNow(tabsRef.current);
        if (onNoteUpdated) onNoteUpdated(noteId, title);
    };

    // Done with a block: save it now and show it as it reads.
    const finishEditing = () => { flushSave(); setEditingBlockId(null); };
    const startEditing = (blockId) => { flushSave(); setEditingBlockId(blockId); };

    const handleSave = (forceOverwrite = false) => {
        if (!canEdit) return;
        setIsSaving(true);
        apiFetch({
            path: `/family-notebook/v1/notes/${noteId}`,
            method: 'PUT',
            data: { 
                title: title, 
                content: { tabs: tabs },
                last_modified: forceOverwrite ? null : lastModified 
            } 
        }).then((response) => {
            setIsSaving(false);
            setIsEditMode(false); 
            setLM(response.last_modified);
            const stored = storedTabs(response, tabs);
            setBase(stored);
            setTabs(stored);
            savedTitleRef.current = title;
            if (onNoteUpdated) onNoteUpdated(noteId, title); 
        }).catch(err => {
            setIsSaving(false);
            if (err.code === 'conflict' || err.status === 409) {
                setIsSaving(true);
                handleConflictResponse(err.data, {
                    local: tabs,
                    onSaved: () => {
                        setIsEditMode(false);
                        if (onNoteUpdated) onNoteUpdated(noteId, title);
                    },
                }).catch(e => {
                    console.error(e);
                    alert(__('An error occurred while saving.', 'family-notebook'));
                }).then(() => setIsSaving(false));
            } else {
                console.error(err);
                alert(__('An error occurred while saving.', 'family-notebook'));
            }
        });
    };
    
    // Save the whole note, or one page, as a template (opens a sheet).
    const [saveTemplate, setSaveTemplate] = useState(null); // { kind, title, content }
    const [isPageGalleryOpen, setIsPageGalleryOpen] = useState(false);
    const handleSaveToLibrary = () => setSaveTemplate({ kind: 'note', title, content: { tabs } });
    const handleSavePageAsTemplate = (tabId) => {
        const tab = tabs.find(t => t.id === tabId);
        if (tab) setSaveTemplate({ kind: 'page', title: tab.title, content: { tabs: [tab] } });
    };
    const handleAddPageFromTemplate = (tpl) => {
        setIsPageGalleryOpen(false);
        if (!canEdit || !tpl) return;
        const newTab = pageFromTemplate(tpl);
        const updatedTabs = [...tabs, newTab];
        setTabs(updatedTabs);
        setActiveTabId(newTab.id);
        if (!isEditMode) silentAutoSave(updatedTabs);
    };

    // --- TAB MANAGEMENT FUNCTIONS ---
    const handleAddTab = () => {
        if (!canEdit) return;
        const newTab = { id: `tab_${Date.now()}`, title: `${__('Page', 'family-notebook')} ${tabs.length + 1}`, blocks: [] };
        const updatedTabs = [...tabs, newTab];
        setTabs(updatedTabs);
        setActiveTabId(newTab.id);
        if (!isEditMode) silentAutoSave(updatedTabs);
    };

    const handleDuplicateTab = (tabId, e) => {
        if (e) e.stopPropagation();
        if (!canEdit) return; 
        const tabToCopy = tabs.find(t => t.id === tabId);
        if (!tabToCopy) return;

        const clonedBlocks = (tabToCopy.blocks || []).map(block => cloneBlock(block));
        
        const newTab = {
            id: `tab_${Date.now()}`,
            title: `${tabToCopy.title} ${__('(Copy)', 'family-notebook')}`,
            blocks: clonedBlocks
        };

        const updatedTabs = [...tabs, newTab];
        setTabs(updatedTabs);
        setActiveTabId(newTab.id); 
        if (!isEditMode) silentAutoSave(updatedTabs);
    };

    const handleRenameTab = (tabId, newTitle) => {
        if (!canEdit) return;
        const updatedTabs = tabs.map(t => t.id === tabId ? { ...t, title: newTitle } : t);
        setTabs(updatedTabs);
        if (!isEditMode) silentAutoSave(updatedTabs);
    };
    
    const handleDeleteTab = (tabId, e) => {
        if (e) e.stopPropagation();
        if (!canEdit) return;
        if (tabs.length === 1) return alert(__('You must have at least one page.', 'family-notebook'));
        if (!window.confirm(__('Delete this entire page and all its blocks?', 'family-notebook'))) return;
        
        const remainingTabs = tabs.filter(t => t.id !== tabId);
        setTabs(remainingTabs);
        if (activeTabId === tabId) setActiveTabId(remainingTabs[0].id);
        if (!isEditMode) silentAutoSave(remainingTabs);
    };
    
    const handleMoveTab = (tabId, direction, e) => {
        if (e) e.stopPropagation();
        if (!canEdit) return;
        
        const currentIndex = tabs.findIndex(t => t.id === tabId);
        if (currentIndex === -1) return;

        const newTabs = [...tabs];

        if (direction === 'left' && currentIndex > 0) {
            [newTabs[currentIndex - 1], newTabs[currentIndex]] = [newTabs[currentIndex], newTabs[currentIndex - 1]];
        } else if (direction === 'right' && currentIndex < newTabs.length - 1) {
            [newTabs[currentIndex + 1], newTabs[currentIndex]] = [newTabs[currentIndex], newTabs[currentIndex + 1]];
        } else {
            return; 
        }

        setTabs(newTabs);
        if (!isEditMode) silentAutoSave(newTabs); 
    };
    
    // --- BLOCK MANAGEMENT ---
    const addBlock = (type) => {
        if (!canEdit) return;
        const newBlock = createBlock(type);
        setIsAddingBlock(false);
        const at = insertAt;
        setInsertAt(null);
        const updatedTabs = tabsRef.current.map(t => {
            if (t.id !== activeTabId) return t;
            const blocks = [...(t.blocks || [])];
            blocks.splice(at === null || at > blocks.length ? blocks.length : at, 0, newBlock);
            return { ...t, blocks };
        });
        tabsRef.current = updatedTabs;
        setTabs(updatedTabs);
        if (isEditMode) return;
        saveNow(updatedTabs);
        // A new block opens for editing (text blocks are always editable).
        if (newBlock.type !== 'rich-text') setEditingBlockId(newBlock.id);
    };
    const openAddBlock = (index) => { flushSave(); setInsertAt(index); setIsAddingBlock(true); };

    const moveBlock = (index, direction) => {
        if (!canEdit) return;
        const newActiveBlocks = [...activeBlocks];
        if (direction === 'up' && index > 0) {
            [newActiveBlocks[index - 1], newActiveBlocks[index]] = [newActiveBlocks[index], newActiveBlocks[index - 1]];
        } else if (direction === 'down' && index < newActiveBlocks.length - 1) {
            [newActiveBlocks[index + 1], newActiveBlocks[index]] = [newActiveBlocks[index], newActiveBlocks[index + 1]];
        }
        
        const updatedTabs = tabsRef.current.map(t => t.id === activeTabId ? { ...t, blocks: newActiveBlocks } : t);
        tabsRef.current = updatedTabs;
        setTabs(updatedTabs);
        if (!isEditMode) saveNow(updatedTabs);
    };

    const updateBlock = (blockId, updatedBlockData) => {
        // Look in every page: a text block can save just after its page was switched away.
        const updatedTabs = tabsRef.current.map(t => (
            (t.blocks || []).some(b => b.id === blockId)
                ? { ...t, blocks: t.blocks.map(b => b.id === blockId ? { ...b, ...updatedBlockData } : b) }
                : t
        ));
        tabsRef.current = updatedTabs;
        setTabs(updatedTabs);
        if (isEditMode) return;
        // Typing in the block being edited waits for a pause; a tick elsewhere saves at once.
        if (editingRef.current === blockId) queueSave(updatedTabs);
        else saveNow(updatedTabs);
    };

    const removeBlock = (blockId) => {
        if (!canEdit) return;
        // Saved at once; Note history in the workspace menu can bring it back.
        if (!isEditMode && !window.confirm(__('Delete this block? Note history can bring it back.', 'family-notebook'))) return;
        flushSave();
        const updatedTabs = tabsRef.current.map(t => {
            if (t.id === activeTabId) {
                return { ...t, blocks: t.blocks.filter(b => b.id !== blockId) };
            }
            return t;
        });
        tabsRef.current = updatedTabs;
        setTabs(updatedTabs);
        if (editingRef.current === blockId) setEditingBlockId(null);
        if (!isEditMode) saveNow(updatedTabs);
    };

    const allBlocks = tabs.reduce((acc, tab) => acc.concat(tab.blocks || []), []);
    const availableCategories = categoriesIn(allBlocks);

    if (isLoading) return <div style={{ padding: '40px', textAlign: 'center', color: '#475569' }}>{__('Loading note...', 'family-notebook')}</div>;

    // --- HARD CONFLICT UI ---
    if (isMergeMode) {
        return (
            <div style={{ display: 'flex', flexDirection: 'column', height: '100%', padding: '20px', backgroundColor: '#fff1f2', borderRadius: '8px' }}>
                <h2 style={{ color: '#e11d48', marginTop: 0 }}>{__('⚠️ Edit Conflict Detected!', 'family-notebook')}</h2>
                <p style={{ color: '#881337', marginBottom: '20px' }}>
                    {__('Someone else made complex changes to this note while you were editing, and the app could not automatically combine them safely. Please review the server version below.', 'family-notebook')}
                </p>

                <div style={{ display: 'flex', gap: '20px', flex: 1, minHeight: 0 }}>
                    <div style={{ flex: 1, display: 'flex', flexDirection: 'column', backgroundColor: 'white', border: '1px solid #fecdd3', borderRadius: '8px', overflow: 'hidden' }}>
                        <div style={{ backgroundColor: '#ffe4e6', padding: '10px 15px', fontWeight: 'bold', color: '#be123c', borderBottom: '1px solid #fecdd3' }}>
                            {__('Currently on Server (Other User)', 'family-notebook')}
                        </div>
                        <div style={{ padding: '15px', overflowY: 'auto', flex: 1, fontSize: '12px', color: '#475569' }}>
                            <pre style={{ whiteSpace: 'pre-wrap', margin: 0 }}>{JSON.stringify(serverTabsState, null, 2)}</pre>
                        </div>
                    </div>

                    <div style={{ flex: 1, display: 'flex', flexDirection: 'column', backgroundColor: 'white', border: `1px solid ${workspaceColor}`, borderRadius: '8px', overflow: 'hidden' }}>
                        <div style={{ backgroundColor: `${workspaceColor}20`, padding: '10px 15px', fontWeight: 'bold', color: workspaceColor, borderBottom: `1px solid ${workspaceColor}` }}>
                            {__('Your Version', 'family-notebook')}
                        </div>
                        <div style={{ padding: '15px', overflowY: 'auto', flex: 1, fontSize: '12px', color: '#475569' }}>
                            <pre style={{ whiteSpace: 'pre-wrap', margin: 0 }}>{JSON.stringify(tabs, null, 2)}</pre>
                        </div>
                    </div>
                </div>

                <div style={{ marginTop: '20px', display: 'flex', gap: '15px', flexWrap: 'wrap' }}>
                    <button onClick={() => offline.discard(Number(noteId)).then(() => window.location.reload())} style={{ padding: '10px 20px', background: 'white', border: '1px solid #cbd5e1', color: '#475569', cursor: 'pointer', borderRadius: '4px', fontWeight: 'bold' }}>
                        {__('Discard My Changes & Reload', 'family-notebook')}
                    </button>
                    <button onClick={() => { setIsMergeMode(false); handleSave(true); }} style={{ padding: '10px 20px', background: '#e11d48', color: 'white', border: 'none', cursor: 'pointer', borderRadius: '4px', fontWeight: 'bold' }}>
                        {__('Force Save (Overwrite Server)', 'family-notebook')}
                    </button>
                    <button onClick={() => setIsMergeMode(false)} style={{ padding: '10px 20px', background: 'white', border: '1px solid #cbd5e1', color: '#475569', cursor: 'pointer', borderRadius: '4px' }}>
                        {__('Cancel (Keep Editing)', 'family-notebook')}
                    </button>
                </div>
            </div>
        );
    }

    // One block. People who may edit get its tools: Edit / Done (text blocks are always
    // editable), move up and down, and delete; and a + to add a block above it.
    const renderBlock = (block, index, editable, count) => {
        const def = getBlockType(block.type);
        const editing = isEditMode || editingBlockId === block.id;
        const tools = canEdit && editable && !isEditMode;
        const label = def ? def.label : __('Block', 'family-notebook');
        const alwaysEditable = block.type === 'rich-text';
        return (
            <div key={block.id} className={`fn-block-shell ${tools ? 'has-tools' : ''} ${editingBlockId === block.id ? 'is-editing' : ''}`}
                onKeyDown={editingBlockId === block.id ? (e) => { if (e.key === 'Escape') { e.stopPropagation(); finishEditing(); } } : undefined}>
                {tools && (
                    <button type="button" className="fn-hide-print fn-insert-block" onClick={() => openAddBlock(index)} aria-label={sprintf(__('Add a block above %s', 'family-notebook'), label)} title={__('Add a block here', 'family-notebook')}><span aria-hidden="true">+</span></button>
                )}
                {tools && (
                    <div className="fn-hide-print fn-block-tools" role="group" aria-label={sprintf(__('%s block', 'family-notebook'), label)}>
                        {def && !alwaysEditable && (
                            editingBlockId === block.id
                                ? <button type="button" className="fn-block-tool is-done" onClick={finishEditing}>✓ {__('Done', 'family-notebook')}</button>
                                : <button type="button" className="fn-block-tool" onClick={() => startEditing(block.id)} aria-label={sprintf(__('Edit %s', 'family-notebook'), label)}>✏️ {__('Edit', 'family-notebook')}</button>
                        )}
                        <button type="button" className="fn-block-tool" onClick={() => moveBlock(index, 'up')} disabled={index === 0} aria-label={sprintf(__('Move %s up', 'family-notebook'), label)} title={__('Move up', 'family-notebook')}>↑</button>
                        <button type="button" className="fn-block-tool" onClick={() => moveBlock(index, 'down')} disabled={index === count - 1} aria-label={sprintf(__('Move %s down', 'family-notebook'), label)} title={__('Move down', 'family-notebook')}>↓</button>
                        <button type="button" className="fn-block-tool is-danger" onClick={() => removeBlock(block.id)} aria-label={sprintf(__('Delete %s', 'family-notebook'), label)} title={__('Delete block', 'family-notebook')}>&times;</button>
                    </div>
                )}
                {(() => {
                    if (!def) return <UnknownBlock block={block} />;
                    const BlockComponent = def.Component;
                    return <BlockComponent block={block} updateBlock={updateBlock} isEditMode={editing} canEdit={canEdit} canTick={canEdit || canTick} workspaceId={workspaceId} noteId={noteId} workspaceName={workspaceName} noteTitle={title} availableCategories={availableCategories} />;
                })()}
                {isEditMode && canEdit && editable && (
                    <div className="fn-hide-print fn-block-tools is-review">
                        <button type="button" className="fn-block-tool" onClick={() => moveBlock(index, 'up')} disabled={index === 0} title={__('Move up', 'family-notebook')}>↑</button>
                        <button type="button" className="fn-block-tool" onClick={() => moveBlock(index, 'down')} disabled={index === count - 1} title={__('Move down', 'family-notebook')}>↓</button>
                        <button type="button" className="fn-block-tool is-danger" onClick={() => removeBlock(block.id)} title={__('Delete block', 'family-notebook')}>&times;</button>
                    </div>
                )}
            </div>
        );
    };

    // --- STANDARD EDITOR UI ---
    return (
        <div style={{ display: 'flex', flexDirection: 'column', height: '100%' }}>
            
            <style>{`
                ${pageTabStyles}
                ${pageChipStyles}
                /* GLOBAL BOX SIZING FIX FOR ALL BLOCKS */
                .fn-print-zone, .fn-print-zone * {
                    box-sizing: border-box !important;
                }

                ${printStyles}
                ${blockToolStyles}

                /* NATIVE APP MOBILE EDGE-TO-EDGE OVERRIDE */
                @media (max-width: 768px) {
                    html, body, #page-container, #et-main-area, #main-content, 
                    .et_pb_section, .et_pb_row, .et_pb_column, .et_pb_module, 
                    #family-notebook-root {
                        width: 100% !important;
                        max-width: 100% !important;
                        padding-left: 0 !important;
                        padding-right: 0 !important;
                        margin-left: 0 !important;
                        margin-right: 0 !important;
                    }
                    .fn-note-title-view { display: none; }
                    .fn-print-zone h2, .fn-print-zone input[placeholder="Untitled Note"] { 
                        font-size: 24px !important; 
                    }
                }
            `}</style>

            <div className="fn-hide-print fn-action-bar fn-note-toolbar">
                {isEditMode && canEdit ? (
                    <>
                        <span className="fn-note-mode">✏️ {__('Reviewing your offline changes', 'family-notebook')}</span>
                        <div className="fn-note-tools">
                            <button className="fn-btn" onClick={cancelLayoutEdit}>{__('Cancel', 'family-notebook')}</button>
                            <button className="fn-btn fn-btn-primary" onClick={() => handleSave(false)} disabled={isSaving}>{isSaving ? __('Saving...', 'family-notebook') : __('Save Changes', 'family-notebook')}</button>
                        </div>
                    </>
                ) : (
                    <div className="fn-note-tools" style={{ marginLeft: 'auto' }}>
                        <button className="fn-btn" onClick={onPrintClick} title={__('Print or save as PDF', 'family-notebook')} aria-label={__('Print or save as PDF', 'family-notebook')}>🖨️ <span className="fn-hide-narrow">{__('Print', 'family-notebook')}</span></button>
                        {canEdit && <button className="fn-btn" onClick={handleSaveToLibrary} title={__('Save as Template', 'family-notebook')} aria-label={__('Save as Template', 'family-notebook')}>💾 <span className="fn-hide-narrow">{__('Save as Template', 'family-notebook')}</span></button>}
                    </div>
                )}
            </div>

            {syncNotice && (
                <div className="fn-hide-print" role="status" onClick={() => setSyncNotice('')} style={{ marginBottom: '15px', padding: '10px 14px', background: '#fffbeb', border: '1px solid #fcd34d', color: '#92400e', borderRadius: '6px', fontSize: '14px', cursor: 'pointer' }}>
                    {syncNotice}
                </div>
            )}

            <div className="fn-print-zone">
                {isEditMode ? (
                    <input type="text" value={title} onChange={(e) => setTitle(e.target.value)} placeholder={__("Untitled Note", 'family-notebook')} style={{ fontSize: '28px', fontWeight: 'bold', border: 'none', paddingBottom: '10px', marginBottom: '20px', width: '100%', outline: 'none', color: '#0f172a', borderBottom: '1px dashed #cbd5e1' }} />
                ) : canEdit ? (
                    <>
                        <h2 className="fn-print-title-only fn-note-title-view">{title}</h2>
                        <input type="text" className="fn-hide-print fn-note-title-input" value={title} onChange={(e) => setTitle(e.target.value)} onBlur={commitTitle}
                            onKeyDown={(e) => { if (e.key === 'Enter') e.target.blur(); if (e.key === 'Escape') { setTitle(savedTitleRef.current); } }}
                            placeholder={__('Untitled Note', 'family-notebook')} aria-label={__('Note title', 'family-notebook')} maxLength={200} />
                    </>
                ) : (
                    <h2 className="fn-note-title-view" style={{ fontSize: '28px', margin: '0 0 20px 0', color: '#0f172a' }}>{title}</h2>
                )}
                
                <PageTabs
                    tabs={tabs}
                    activeTabId={activeTab ? activeTab.id : null}
                    onSelect={setActiveTabId}
                    canEdit={canEdit}
                    onRename={handleRenameTab}
                    onMove={(id, dir) => handleMoveTab(id, dir)}
                    onDuplicate={(id) => handleDuplicateTab(id)}
                    onDelete={(id) => handleDeleteTab(id)}
                    onAdd={handleAddTab}
                    onAddFromTemplate={() => setIsPageGalleryOpen(true)}
                    onSaveAsTemplate={handleSavePageAsTemplate}
                />

                {(printAll ? tabs : (activeTab ? [activeTab] : [])).map(tab => (
                    <div key={tab.id} className="fn-print-page">
                        {tabs.length > 1 && <h3 className="fn-print-page-title">{tab.title || __('Untitled', 'family-notebook')}</h3>}
                        <div style={{ display: 'flex', flexDirection: 'column', gap: '20px', marginBottom: '40px' }}>
                            {(tab.blocks || []).map((block, index, list) => renderBlock(block, index, tab.id === (activeTab && activeTab.id), list.length))}
                        </div>
                    </div>
                ))}
            </div>

            {!isEditMode && !isLoading && (
                <Comments noteId={noteId} workspaceId={workspaceId} tabs={tabs} activeTabId={activeTab ? activeTab.id : ''} onSelectTab={setActiveTabId} canManage={canManage} />
            )}

            {canEdit && (
                <div className="fn-hide-print fn-add-block-bar">
                    <button type="button" className="fn-add-block-open" onClick={() => openAddBlock(null)}>+ {__('Add Block', 'family-notebook')}</button>
                    {!isEditMode && activeBlocks.length === 0 && <p className="fn-search-note">{__('This page is empty. Add a block to start: a checklist, some text, a table and more. Changes save by themselves.', 'family-notebook')}</p>}
                </div>
            )}

            {saveTemplate && (
                <SaveTemplateSheet workspaceId={workspaceId} kind={saveTemplate.kind} defaultTitle={saveTemplate.title} content={saveTemplate.content}
                    onSaved={(tpl) => { if (onTemplateSaved) onTemplateSaved(tpl); }}
                    onClose={() => setSaveTemplate(null)} />
            )}

            {isPrintSheetOpen && (
                <Sheet title={__('Print or save as PDF', 'family-notebook')} onClose={() => setIsPrintSheetOpen(false)}>
                    <div className="fn-print-choices">
                        <button type="button" className="fn-btn" onClick={() => startPrint(false)}>{__('Print this page', 'family-notebook')}{activeTab && activeTab.title ? `: ${activeTab.title}` : ''}</button>
                        <button type="button" className="fn-btn fn-btn-primary" onClick={() => startPrint(true)}>{__('Print all pages', 'family-notebook')} ({tabs.length})</button>
                    </div>
                    <p className="fn-search-note">{__('To keep a PDF, choose Save as PDF in the print window (on an iPhone, Print and then Share).', 'family-notebook')}</p>
                </Sheet>
            )}

            {isPageGalleryOpen && (
                <TemplateGallery workspaceId={workspaceId} kind="page" canEdit={canEdit}
                    onPick={handleAddPageFromTemplate} onClose={() => setIsPageGalleryOpen(false)} />
            )}

            {isAddingBlock && (
                <Sheet title={__('Add Block', 'family-notebook')} onClose={() => { setIsAddingBlock(false); setInsertAt(null); }} wide>
                    {BLOCK_GROUPS.filter(group => blocksInGroup(group.id).length > 0).map(group => (
                        <div key={group.id} className="fn-add-group">
                            <h4>{group.label}</h4>
                            <div className="fn-add-grid">
                                {blocksInGroup(group.id).map(def => (
                                    <button type="button" key={def.type} className="fn-add-tile" onClick={() => addBlock(def.type)}>
                                        <span aria-hidden="true">{def.icon}</span><span>{def.label}</span>
                                    </button>
                                ))}
                            </div>
                        </div>
                    ))}
                    <div className="fn-add-group">
                        <h4>{__('Templates', 'family-notebook')}</h4>
                        <div className="fn-add-grid">
                            <button type="button" className="fn-add-tile" onClick={() => { setIsAddingBlock(false); setIsPageGalleryOpen(true); }}>
                                <span aria-hidden="true">📄</span><span>{__('Page from template', 'family-notebook')}</span>
                            </button>
                        </div>
                    </div>
                </Sheet>
            )}
        </div>
    );
};

export default NoteEditor;