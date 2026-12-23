// Tells devices apart, for multi-account detection. Import it on every page a
// signed-in user can land on, with {{ sign_in_device_check() }} in the <head>.
// Runs once per browser session per user. Only a SHA-256 hash of the traits
// below leaves the browser, never the traits themselves.

function sha256Fallback(message) {
    // crypto.subtle only exists in secure contexts (HTTPS or localhost);
    // this covers a site served over plain HTTP.
    const k = [];
    const h = [];
    let n = 2;
    for (let found = 0; found < 64; n++) {
        let prime = true;
        for (let d = 2; d * d <= n; d++) {
            if (n % d === 0) { prime = false; break; }
        }
        if (prime) {
            if (found < 8) h[found] = (Math.pow(n, 1 / 2) * 2 ** 32) | 0;
            k[found++] = (Math.pow(n, 1 / 3) * 2 ** 32) | 0;
        }
    }

    const bytes = new TextEncoder().encode(message);
    const bitLength = bytes.length * 8;
    const padded = new Uint8Array(((bytes.length + 9 + 63) >> 6) << 6);
    padded.set(bytes);
    padded[bytes.length] = 0x80;
    const view = new DataView(padded.buffer);
    view.setUint32(padded.length - 4, bitLength >>> 0);
    view.setUint32(padded.length - 8, Math.floor(bitLength / 2 ** 32));

    const w = new Array(64);
    const rotr = (x, r) => (x >>> r) | (x << (32 - r));
    for (let offset = 0; offset < padded.length; offset += 64) {
        for (let i = 0; i < 16; i++) w[i] = view.getUint32(offset + i * 4);
        for (let i = 16; i < 64; i++) {
            const s0 = rotr(w[i - 15], 7) ^ rotr(w[i - 15], 18) ^ (w[i - 15] >>> 3);
            const s1 = rotr(w[i - 2], 17) ^ rotr(w[i - 2], 19) ^ (w[i - 2] >>> 10);
            w[i] = (w[i - 16] + s0 + w[i - 7] + s1) | 0;
        }
        let [a, b, c, d, e, f, g, hh] = h;
        for (let i = 0; i < 64; i++) {
            const t1 = (hh + (rotr(e, 6) ^ rotr(e, 11) ^ rotr(e, 25)) + ((e & f) ^ (~e & g)) + k[i] + w[i]) | 0;
            const t2 = ((rotr(a, 2) ^ rotr(a, 13) ^ rotr(a, 22)) + ((a & b) ^ (a & c) ^ (b & c))) | 0;
            hh = g; g = f; f = e; e = (d + t1) | 0; d = c; c = b; b = a; a = (t1 + t2) | 0;
        }
        [a, b, c, d, e, f, g, hh].forEach((value, i) => { h[i] = (h[i] + value) | 0; });
    }

    return h.map((value) => (value >>> 0).toString(16).padStart(8, '0')).join('');
}

async function sha256(message) {
    if (window.crypto && window.crypto.subtle) {
        const digest = await window.crypto.subtle.digest('SHA-256', new TextEncoder().encode(message));
        return Array.from(new Uint8Array(digest), (byte) => byte.toString(16).padStart(2, '0')).join('');
    }

    return sha256Fallback(message);
}

function canvasTrait(text) {
    try {
        const canvas = document.createElement('canvas');
        canvas.width = 240;
        canvas.height = 60;
        const ctx = canvas.getContext('2d');
        ctx.textBaseline = 'top';
        ctx.font = '16px Arial';
        ctx.fillStyle = '#f60';
        ctx.fillRect(100, 5, 80, 30);
        ctx.fillStyle = '#069';
        ctx.fillText(text, 4, 12);
        ctx.fillStyle = 'rgba(102, 204, 0, 0.7)';
        ctx.fillText(text, 6, 14);

        return canvas.toDataURL();
    } catch {
        return '';
    }
}

function webglTrait() {
    try {
        const gl = document.createElement('canvas').getContext('webgl');
        if (!gl) return '';
        const info = gl.getExtension('WEBGL_debug_renderer_info');

        return info
            ? `${gl.getParameter(info.UNMASKED_VENDOR_WEBGL)}|${gl.getParameter(info.UNMASKED_RENDERER_WEBGL)}`
            : `${gl.getParameter(gl.VENDOR)}|${gl.getParameter(gl.RENDERER)}`;
    } catch {
        return '';
    }
}

function collectTraits(canvasText) {
    return [
        navigator.userAgent,
        (navigator.languages || [navigator.language]).join(','),
        navigator.platform,
        navigator.hardwareConcurrency,
        navigator.deviceMemory,
        navigator.maxTouchPoints,
        `${screen.width}x${screen.height}x${screen.colorDepth}@${window.devicePixelRatio}`,
        Intl.DateTimeFormat().resolvedOptions().timeZone,
        canvasTrait(canvasText),
        webglTrait(),
    ].join('||');
}

/** Runs on import; call it yourself only if the <meta> tag is added to the page later. */
export async function checkDevice() {
    const meta = document.querySelector('meta[name="device-check"]');
    if (!meta) return;

    const storageKey = `device-check-sent:${meta.dataset.user}`;
    try {
        if (window.sessionStorage.getItem(storageKey)) return;
    } catch {
        // Storage blocked - just send it; the server de-duplicates anyway.
    }

    const response = await fetch(meta.content, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': meta.dataset.token },
        body: JSON.stringify({ fingerprint: await sha256(collectTraits(meta.dataset.text)) }),
        credentials: 'same-origin',
    });

    if (response.ok) {
        try {
            window.sessionStorage.setItem(storageKey, '1');
        } catch {
            // See above.
        }
    }
}

// A failed request (offline, navigated away) is retried on the next page.
checkDevice().catch(() => {});
