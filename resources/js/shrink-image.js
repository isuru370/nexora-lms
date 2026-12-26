/**
 * Makes a big photo small before it is uploaded, in the browser: at most
 * 2000 px on the long side, JPEG. A phone camera photo (3-10 MB) becomes
 * well under 1 MB, so it never hits the server's upload limit (often 2 MB).
 * Small files, and PNGs under 1.5 MB (logos with transparency), are kept.
 */
const MAX_SIDE = 2000;
const KEEP_UNDER = 1.5 * 1024 * 1024;

export async function shrinkImage(file) {
    if (!file || !file.type.startsWith('image/') || file.size <= KEEP_UNDER) {
        return file;
    }

    let bitmap;
    try {
        bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
    } catch {
        return file; // the browser cannot read it: send it as it is
    }

    // Smaller and smaller until it is under the limit (real photos stop at the first try).
    let blob = null;
    for (const [side, quality] of [[MAX_SIDE, 0.88], [1600, 0.8], [1280, 0.72], [1024, 0.65]]) {
        const scale = Math.min(1, side / Math.max(bitmap.width, bitmap.height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#ffffff'; // no black background for transparent pictures
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality));
        if (blob && blob.size <= KEEP_UNDER) break;
    }
    bitmap.close?.();

    if (!blob || blob.size >= file.size) {
        return file;
    }

    return new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg', lastModified: Date.now() });
}

/**
 * Replaces the file in an <input type="file"> with the smaller one.
 */
export async function shrinkInput(input) {
    const file = input.files?.[0];
    const small = await shrinkImage(file);
    if (small !== file && typeof DataTransfer !== 'undefined') {
        const dt = new DataTransfer();
        dt.items.add(small);
        input.files = dt.files;
    }

    return input.files?.[0] ?? null;
}
