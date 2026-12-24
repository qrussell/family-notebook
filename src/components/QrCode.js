/** QR code as an SVG of dark squares (its own chunk: loaded when an invite link is shown). */
import qrcode from 'qrcode-generator';

/** QR code as an SVG of dark squares. */
const QrCode = ({ text, size = 200, label }) => {
    const qr = qrcode(0, 'M');
    qr.addData(text);
    qr.make();
    const n = qr.getModuleCount();
    const quiet = 4;
    const total = n + quiet * 2;
    let d = '';
    for (let r = 0; r < n; r++) for (let c = 0; c < n; c++) if (qr.isDark(r, c)) d += `M${c + quiet},${r + quiet}h1v1h-1z`;
    return (
        <svg className="fn-qr" width={size} height={size} viewBox={`0 0 ${total} ${total}`} role="img" aria-label={label} shapeRendering="crispEdges">
            <rect width={total} height={total} fill="#fff" />
            <path d={d} fill="#000" />
        </svg>
    );
};

export default QrCode;
