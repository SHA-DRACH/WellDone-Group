/** Verify page: compares a chosen file's fingerprint with the recorded one, on the device. */
export function initFileCheck() {
    document.querySelectorAll('[data-file-check]').forEach((box) => {
        const result = box.querySelector('[data-file-result]');

        box.querySelector('input[type="file"]')?.addEventListener('change', async (event) => {
            const file = event.target.files[0];

            if (!file || !window.crypto?.subtle) {
                result.textContent = file ? 'This browser cannot check files here.' : '';
                return;
            }

            const digest = await crypto.subtle.digest('SHA-256', await file.arrayBuffer());
            const hex = [...new Uint8Array(digest)].map((b) => b.toString(16).padStart(2, '0')).join('');
            const same = box.dataset.fileCheck.trim().split(/\s+/).includes(hex);

            result.textContent = same ? 'Genuine: this file is exactly as issued.' : 'Not the same: this file differs from the one issued.';
            result.className = `mt-3 mb-0 fw-semibold text-${same ? 'success' : 'danger'}`;
        });
    });
}
