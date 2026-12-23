// Shrinks photos in the browser before upload, so a straight-from-the-camera
// phone picture (often 3-8MB) goes up as a small JPEG of at most 100KB.
//
// Opt in per input: <input type="file" data-compress="100"> — the value is the
// target size in KB (default 100). The photo is shrunk the moment it is picked;
// Save waits for any still in progress. The server shrinks again whatever
// still arrives big (App\Support\CompressedImage), so this is a speed-up for
// slow mobile data, never the only guard.

const MAX_DIMENSION = 1600;
const MIN_DIMENSION = 320;

async function decode(file) {
    if ('createImageBitmap' in window) {
        try {
            return await createImageBitmap(file, { imageOrientation: 'from-image' });
        } catch (e) { /* fall through to <img> */ }
    }
    const url = URL.createObjectURL(file);
    try {
        const img = new Image();
        img.src = url;
        await img.decode();
        return img;
    } finally {
        URL.revokeObjectURL(url);
    }
}

function render(source, maxSide) {
    const w = source.width;
    const h = source.height;
    const scale = Math.min(1, maxSide / Math.max(w, h));
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(w * scale));
    canvas.height = Math.max(1, Math.round(h * scale));
    const ctx = canvas.getContext('2d');
    // JPEG has no transparency — paint white so PNG cut-outs don't go black.
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.drawImage(source, 0, 0, canvas.width, canvas.height);
    return canvas;
}

const toBlob = (canvas, quality) => new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality));

export async function compressImage(file, targetKb = 100) {
    const target = targetKb * 1024;
    if (!file.type.startsWith('image/') || file.type === 'image/gif' || file.type === 'image/svg+xml' || file.size <= target) {
        return file;
    }

    let source;
    try {
        source = await decode(file);
    } catch (e) {
        return file; // a format this browser can't read — let the server decide
    }

    let best = null;
    let side = Math.min(MAX_DIMENSION, Math.max(source.width, source.height));

    while (side >= MIN_DIMENSION) {
        const canvas = render(source, side);
        for (const quality of [0.82, 0.7, 0.6, 0.5, 0.42]) {
            const blob = await toBlob(canvas, quality);
            if (!blob) break;
            if (!best || blob.size < best.size) best = blob;
            if (blob.size <= target) {
                side = 0;
                break;
            }
        }
        side = Math.round(side * 0.75);
    }
    source.close?.();

    if (!best || best.size >= file.size) {
        return file;
    }
    const name = file.name.replace(/\.[^.]+$/, '') + '.jpg';
    return new File([best], name, { type: 'image/jpeg', lastModified: Date.now() });
}

async function compressInput(input) {
    const targetKb = Number(input.dataset.compress) || 100;
    const files = Array.from(input.files || []);
    if (!files.length) return;

    const out = await Promise.all(files.map((f) => compressImage(f, targetKb)));
    // The person picked something else meanwhile — leave that selection be.
    if (input.files.length !== files.length || Array.from(input.files).some((f, i) => f !== files[i])) return;
    if (out.every((f, i) => f === files[i])) return;

    const transfer = new DataTransfer();
    out.forEach((f) => transfer.items.add(f));
    input.files = transfer.files;
}

// Shrink as soon as a photo is picked, so Save sends a small file straight
// away. Inputs marked data-compress-manual (the gallery) shrink in their own
// script, which keeps its own list of files.
const pending = new Map();

document.addEventListener('change', (event) => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || input.type !== 'file' || !('compress' in input.dataset) || 'compressManual' in input.dataset) return;

    const job = compressInput(input)
        .catch((e) => console.error('Image compression failed', e))
        .finally(() => { if (pending.get(input) === job) pending.delete(input); });
    pending.set(input, job);
}, true);

// Scripts that shrink their own inputs report the work here so Save waits.
document.addEventListener('compress-pending', (event) => {
    const input = event.target;
    const job = Promise.resolve(event.detail).catch(() => {})
        .finally(() => { if (pending.get(input) === job) pending.delete(input); });
    pending.set(input, job);
});

// Save pressed while a photo is still being shrunk: wait for it, then send.
// Never blocks saving — the server shrinks anything that still comes big.
document.addEventListener('submit', async (event) => {
    const form = event.target;
    const jobs = [...pending].filter(([input]) => input.form === form).map(([, job]) => job);
    if (!jobs.length || form.dataset.imagesCompressed === '1') return;

    event.preventDefault();
    event.stopImmediatePropagation();
    const submitter = event.submitter;
    if (submitter) submitter.disabled = true;

    await Promise.allSettled(jobs);

    if (submitter) submitter.disabled = false;
    form.dataset.imagesCompressed = '1';
    if (form.requestSubmit) {
        form.requestSubmit(submitter && submitter.form === form ? submitter : undefined);
    } else {
        form.submit();
    }
    delete form.dataset.imagesCompressed;
}, true);
