/**
 * Print or save a note as PDF: only the note is printed, without the app or the theme around it.
 *
 * Before printing (the Print button, Ctrl+P or the browser menu), every ancestor of the note's
 * print zone gets the class fn-print-path and <html> gets fn-printing; the print styles then hide
 * everything that is not on that path. That works whatever theme or page builder wraps the app.
 */
const ZONE = '.fn-print-zone';

export const markPrintPath = () => {
    const zone = document.querySelector(ZONE);
    if (!zone) return false;
    document.documentElement.classList.add('fn-printing');
    for (let el = zone.parentElement; el && el !== document.documentElement; el = el.parentElement) el.classList.add('fn-print-path');
    return true;
};

export const clearPrintPath = () => {
    document.documentElement.classList.remove('fn-printing');
    document.querySelectorAll('.fn-print-path').forEach(el => el.classList.remove('fn-print-path'));
};

/** Waits (up to 4 s) for parts of the app that load on demand, and for pictures, inside the note. */
export const whenPrintReady = () => new Promise((resolve) => {
    const started = Date.now();
    const check = () => {
        const zone = document.querySelector(ZONE);
        const busy = zone && (zone.querySelector('[aria-busy="true"]') || Array.from(zone.querySelectorAll('img')).some(img => !img.complete));
        if (!busy || Date.now() - started > 4000) resolve();
        else setTimeout(check, 150);
    };
    setTimeout(check, 50);
});

export const printStyles = `
@media print {
    @page { margin: 0.5in; }
    html.fn-printing, html.fn-printing body { background: #fff !important; }
    html.fn-printing .fn-print-path > *:not(.fn-print-path):not(.fn-print-zone) { display: none !important; }
    html.fn-printing .fn-print-path { display: block !important; position: static !important; margin: 0 !important; padding: 0 !important; border: 0 !important; box-shadow: none !important; background: none !important; overflow: visible !important; height: auto !important; min-height: 0 !important; max-height: none !important; width: auto !important; max-width: none !important; transform: none !important; animation: none !important; }
    .fn-print-zone { color: #000; }
    .fn-print-zone, .fn-print-zone * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .fn-print-zone .fn-hide-print, .fn-print-zone button, .fn-print-zone .fn-ptabs { display: none !important; }
    .fn-print-zone .fn-note-title-view { display: block !important; font-size: 24pt !important; margin: 0 0 12pt !important; }
    .fn-print-page-title { display: block !important; font-size: 15pt; margin: 0 0 10pt; padding-bottom: 4pt; border-bottom: 1px solid #94a3b8; }
    .fn-print-page + .fn-print-page { break-before: page; page-break-before: always; }
    .fn-print-zone .fn-block, .fn-print-zone li, .fn-print-zone tr, .fn-print-zone img { break-inside: avoid; page-break-inside: avoid; }
    .fn-print-zone a { color: inherit; text-decoration: underline; }
}
.fn-print-page-title { display: none; }
`;
