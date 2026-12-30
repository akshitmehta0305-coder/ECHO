(() => {
    document.querySelectorAll('[data-document-page-controls]').forEach((controls) => {
        const previewUrl = new URL(controls.dataset.previewUrl, document.baseURI);
        const previewImage = document.getElementById(controls.dataset.previewFrame || '');
        const range = controls.querySelector('[data-page-range]');
        const label = controls.querySelector('[data-page-label]');
        const buttons = [...controls.querySelectorAll('[data-page-step]')];
        if (!previewImage || !range || !label || buttons.length !== 2) return;

        let pageCount = 0;
        let currentPage = 1;
        const showPage = (page) => {
            currentPage = Math.max(1, Math.min(pageCount, page));
            range.value = String(currentPage);
            label.value = `Page ${currentPage} of ${pageCount}`;
            label.textContent = label.value;
            buttons.forEach((button) => {
                const step = Number(button.dataset.pageStep);
                button.disabled = step < 0 ? currentPage <= 1 : currentPage >= pageCount;
            });
            const imageUrl = new URL(previewUrl);
            imageUrl.searchParams.set('format', 'page-image');
            imageUrl.searchParams.set('page', String(currentPage));
            previewImage.src = imageUrl.toString();
            previewImage.alt = `Page ${currentPage} of preview`;
        };

        fetch(previewUrl.toString(), { method: 'HEAD', credentials: 'same-origin', cache: 'no-store' })
            .then((response) => {
                if (!response.ok) throw new Error('Preview page count unavailable.');
                pageCount = Number(response.headers.get('X-ECHO-Page-Count'));
                if (!Number.isSafeInteger(pageCount) || pageCount < 1) throw new Error('Preview page count unavailable.');
                range.max = String(pageCount);
                controls.hidden = false;
                showPage(1);
            })
            .catch(() => { controls.hidden = true; });

        range.addEventListener('change', () => showPage(Number(range.value)));
        buttons.forEach((button) => {
            button.addEventListener('click', () => showPage(currentPage + Number(button.dataset.pageStep)));
        });
    });
})();
