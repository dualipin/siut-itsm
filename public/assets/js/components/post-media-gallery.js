(() => {
    if (window.__siutMediaGalleryInitialized) {
        return;
    }

    window.__siutMediaGalleryInitialized = true;

    const state = {
        gallery: null,
        dialog: null,
        items: [],
        index: 0,
    };

    const pauseActiveVideo = (dialog) => {
        if (!dialog) {
            return;
        }
        const video = dialog.querySelector('video');
        if (video) {
            video.pause();
        }
    };

    const renderLightbox = () => {
        const { dialog, items, index } = state;
        if (!dialog || !items.length) {
            return;
        }

        const item = items[index];
        if (!item) {
            return;
        }

        pauseActiveVideo(dialog);

        const counter = dialog.querySelector('[data-gallery-counter]');
        const kindBadge = dialog.querySelector('[data-gallery-kind]');
        const filename = dialog.querySelector('[data-gallery-filename]');
        const size = dialog.querySelector('[data-gallery-size]');
        const download = dialog.querySelector('[data-gallery-download]');
        const stage = dialog.querySelector('[data-gallery-stage]');
        const prevBtn = dialog.querySelector('[data-gallery-prev]');
        const nextBtn = dialog.querySelector('[data-gallery-next]');

        if (counter) {
            counter.textContent = `${index + 1} / ${items.length}`;
        }
        if (kindBadge) {
            kindBadge.textContent = item.kind === 'video' ? 'Video' : 'Imagen';
        }
        if (filename) {
            filename.textContent = item.file_name || '';
            filename.setAttribute('title', item.file_name || '');
        }
        if (size) {
            size.textContent = item.size ? `(${item.size})` : '';
        }
        if (download) {
            download.setAttribute('href', item.download_url || '#');
        }

        const showNav = items.length > 1;
        if (prevBtn) {
            prevBtn.classList.toggle('hidden', !showNav);
        }
        if (nextBtn) {
            nextBtn.classList.toggle('hidden', !showNav);
        }

        if (stage) {
            stage.innerHTML = '';

            if (item.kind === 'video') {
                const video = document.createElement('video');
                video.src = item.url;
                video.controls = true;
                video.playsInline = true;
                video.className = 'max-h-[72vh] max-w-full rounded-xl bg-black';

                video.addEventListener('error', () => {
                    stage.innerHTML = '';
                    const fallback = document.createElement('div');
                    fallback.className = 'max-w-md space-y-3 p-6 text-center text-white';

                    const msg = document.createElement('p');
                    msg.className = 'text-sm font-semibold';
                    msg.textContent = 'Este navegador no puede reproducir el video directamente.';

                    const link = document.createElement('a');
                    link.href = item.download_url || '#';
                    link.className = 'inline-flex items-center gap-1.5 rounded-xl bg-white/15 px-4 py-2 text-xs font-semibold text-white hover:bg-white/25';
                    link.textContent = 'Descargar video';

                    fallback.appendChild(msg);
                    fallback.appendChild(link);
                    stage.appendChild(fallback);
                });

                stage.appendChild(video);
            } else {
                const img = document.createElement('img');
                img.src = item.url;
                img.alt = item.name || item.file_name || '';
                img.className = 'max-h-[72vh] w-auto max-w-full rounded-xl object-contain';
                stage.appendChild(img);
            }
        }
    };

    const closeLightbox = () => {
        if (!state.dialog) {
            return;
        }
        pauseActiveVideo(state.dialog);
        if (state.dialog.open) {
            state.dialog.close();
        }
    };

    const stepItem = (delta) => {
        if (!state.items.length || state.items.length <= 1) {
            return;
        }
        state.index = (state.index + delta + state.items.length) % state.items.length;
        renderLightbox();
    };

    document.addEventListener('click', (event) => {
        if (! (event.target instanceof Element)) {
            return;
        }

        const openBtn = event.target.closest('[data-gallery-open]');
        if (openBtn) {
            const gallery = openBtn.closest('[data-media-gallery]');
            const dialog = gallery?.querySelector('[data-gallery-dialog]');
            const script = gallery?.querySelector('script[data-gallery-items]');
            if (!gallery || !dialog || !script) {
                return;
            }

            try {
                state.items = JSON.parse(script.textContent || '[]');
            } catch {
                return;
            }

            if (!state.items.length) {
                return;
            }

            state.gallery = gallery;
            state.dialog = dialog;
            state.index = Math.max(0, Math.min(Number(openBtn.dataset.galleryIndex || 0), state.items.length - 1));

            renderLightbox();

            if (!dialog.open) {
                dialog.showModal();
            }

            return;
        }

        if (event.target.closest('[data-gallery-prev]')) {
            stepItem(-1);
            return;
        }

        if (event.target.closest('[data-gallery-next]')) {
            stepItem(1);
            return;
        }

        if (event.target.closest('[data-gallery-close]')) {
            closeLightbox();
            return;
        }

        const dialog = event.target.closest('dialog[data-gallery-dialog]');
        if (dialog && event.target === dialog) {
            closeLightbox();
        }
    });

    document.addEventListener('keydown', (event) => {
        const openDialog = document.querySelector('dialog[data-gallery-dialog][open]');
        if (!openDialog) {
            return;
        }

        state.dialog = openDialog;

        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            closeLightbox();
        } else if (event.key === 'ArrowLeft') {
            event.preventDefault();
            stepItem(-1);
        } else if (event.key === 'ArrowRight') {
            event.preventDefault();
            stepItem(1);
        }
    }, true);

    document.addEventListener(
        'close',
        (event) => {
            if (event.target instanceof HTMLDialogElement && event.target.hasAttribute('data-gallery-dialog')) {
                pauseActiveVideo(event.target);
            }
        },
        true,
    );
})();
