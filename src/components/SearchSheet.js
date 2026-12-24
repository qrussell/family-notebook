/**
 * Search a workspace: note titles and the text of every block (checklist items,
 * links, contacts, recipe ingredients, text). Results open the note on the page
 * that matched. Needs a connection; the server only returns notes the person can see.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { useState, useEffect, useRef } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { Sheet, Icon } from './ui';

const terms = (q) => q.toLowerCase().split(/\s+/).filter(Boolean);

/** The snippet with the search words marked, built as React nodes (never as HTML). */
const Highlight = ({ text, query }) => {
    const words = terms(query).map(w => w.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
    if (!words.length || !text) return text || null;
    const parts = String(text).split(new RegExp(`(${words.join('|')})`, 'gi'));
    return parts.map((p, i) => (i % 2 ? <mark key={i}>{p}</mark> : p));
};

const SearchSheet = ({ workspaceId, folders, onOpen, onClose }) => {
    const [query, setQuery] = useState('');
    const [results, setResults] = useState(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const seq = useRef(0);

    useEffect(() => {
        const q = query.trim();
        if (q.length < 2) { seq.current += 1; setResults(null); setError(''); setBusy(false); return undefined; } // ++seq: ignore a reply still on its way
        const t = setTimeout(() => {
            const mine = ++seq.current;
            setBusy(true);
            apiFetch({ path: `/family-notebook/v1/search?workspace_id=${encodeURIComponent(workspaceId)}&q=${encodeURIComponent(q)}` })
                .then(data => { if (mine === seq.current) { setResults(Array.isArray(data) ? data : []); setError(''); } })
                .catch(err => {
                    if (mine !== seq.current) return;
                    setResults(null);
                    setError(navigator.onLine === false ? __('Search needs a connection. Try again when you are back online.', 'family-notebook') : ((err && err.message) || __('Search failed.', 'family-notebook')));
                })
                .then(() => { if (mine === seq.current) setBusy(false); });
        }, 300);
        return () => clearTimeout(t);
    }, [query, workspaceId]);

    const folderName = (id) => {
        const f = folders.find(x => Number(x.id) === Number(id));
        return f ? f.title : '';
    };

    return (
        <Sheet title={__('Search', 'family-notebook')} onClose={onClose} wide className="fn-search-sheet">
            <form className="fn-search-form" role="search" onSubmit={(e) => e.preventDefault()}>
                <input className="fn-input" type="search" value={query} onChange={(e) => setQuery(e.target.value)} autoFocus
                    placeholder={__('Search notes, lists, links and contacts', 'family-notebook')} aria-label={__('Search this workspace', 'family-notebook')} />
            </form>
            {error && <p className="fn-search-note" role="alert">{error}</p>}
            {!error && query.trim().length < 2 && <p className="fn-search-note">{__('Type at least two letters.', 'family-notebook')}</p>}
            {!error && busy && results === null && <p className="fn-search-note">{__('Searching...', 'family-notebook')}</p>}
            {!error && results && (
                <>
                    <p className="fn-search-note" aria-live="polite">
                        {results.length ? sprintf(_n('%d note found', '%d notes found', results.length, 'family-notebook'), results.length) : __('Nothing found.', 'family-notebook')}
                    </p>
                    <ul className="fn-search-results">
                        {results.map(r => (
                            <li key={r.id}>
                                <button type="button" className="fn-search-hit" onClick={() => onOpen(r)}>
                                    <span className="fn-search-title"><Highlight text={r.title} query={query} /></span>
                                    <span className="fn-search-where">
                                        📁 {folderName(r.parent_id)}{r.page_title ? ` › ${r.page_title}` : ''}
                                    </span>
                                    {r.snippet && <span className="fn-search-snippet"><Highlight text={r.snippet} query={query} /></span>}
                                </button>
                            </li>
                        ))}
                    </ul>
                </>
            )}
        </Sheet>
    );
};

export const SearchButton = ({ onClick, isMobile }) => (
    isMobile ? (
        <button type="button" className="fn-icon-btn" onClick={onClick} aria-label={__('Search', 'family-notebook')} title={__('Search', 'family-notebook')}>{Icon.search(20)}</button>
    ) : (
        <button type="button" className="fn-appbar-btn" onClick={onClick} title={__('Search this workspace', 'family-notebook')} aria-label={__('Search this workspace', 'family-notebook')}>{Icon.search(18)} <span className="fn-appbar-btn-label">{__('Search', 'family-notebook')}</span></button>
    )
);

export default SearchSheet;
