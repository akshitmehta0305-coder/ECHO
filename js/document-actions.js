document.addEventListener('click', async event => {
    const button = event.target.closest('[data-delete-id]');
    if (!button || button.disabled) return;

    if (!window.confirm('Move this item to Trash? You can restore it for 30 days.')) return;

    const originalText = button.textContent;
    button.disabled = true;
    button.textContent = 'Moving…';

    const form = new FormData();
    form.append('id', button.dataset.deleteId || '');
    form.append('csrf', window.ECHO_CSRF || '');

    try {
        const response = await fetch('api/delete-document.php', {
            method: 'POST',
            body: form,
            credentials: 'same-origin',
            headers: { Accept: 'application/json' }
        });
        let result;
        try {
            result = await response.json();
        } catch (_) {
            throw new Error(`Trash request failed (HTTP ${response.status}). Please try again.`);
        }
        if (!response.ok || !result.ok) throw new Error(result.message || 'Could not move this item to Trash.');

        const card = button.closest('[data-document-card], .document-card, .camera-gallery-card, .media-card');
        card?.remove();
        if (window.showToast) window.showToast(result.message || 'Item moved to Trash.', 'success');
        else window.alert(result.message || 'Item moved to Trash.');
        if (!card && button.dataset.deleteRedirect) {
            window.setTimeout(() => { window.location.href = button.dataset.deleteRedirect; }, 350);
        }

    } catch (error) {
        button.disabled = false;
        button.textContent = originalText;
        if (window.showToast) window.showToast(error.message || 'Delete failed. Please try again.', 'error');
        else window.alert(error.message || 'Delete failed. Please try again.');
    }
});
