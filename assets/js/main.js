(function () {
    'use strict';

    var activeClose = null;
    var motionQuery = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;
    var prefersReducedMotion = Boolean(motionQuery && motionQuery.matches);

    function clearChildren(element) {
        if (!element) {
            return;
        }
        while (element.firstChild) {
            element.removeChild(element.firstChild);
        }
    }

    function getSafeUrl(rawUrl) {
        if (!rawUrl) {
            return null;
        }

        try {
            var url = new URL(rawUrl, document.baseURI);
            if (url.protocol !== 'http:' && url.protocol !== 'https:') {
                return null;
            }
            return url;
        } catch (error) {
            return null;
        }
    }

    function getYouTubeId(url) {
        var host = url.hostname.toLowerCase();
        var id = '';

        if (host === 'youtu.be' || host === 'www.youtu.be') {
            id = url.pathname.replace(/^\//, '').split('/')[0];
        } else if (host === 'youtube.com' || host === 'www.youtube.com' || host === 'm.youtube.com' || host === 'youtube-nocookie.com' || host === 'www.youtube-nocookie.com') {
            id = url.searchParams.get('v') || url.pathname.split('/').filter(Boolean).pop() || '';
        }

        return /^[A-Za-z0-9_-]{6,}$/.test(id) ? id : '';
    }

    // Returns { id, hash }. Unlisted videos need their hash: vimeo.com/ID/HASH
    // or player.vimeo.com/video/ID?h=HASH.
    function getVimeo(url) {
        var host = url.hostname.toLowerCase();
        if (host !== 'vimeo.com' && host !== 'www.vimeo.com' && host !== 'player.vimeo.com') {
            return null;
        }

        // A /video/ID segment wins (showcase and album links carry their own
        // ID first); otherwise the first all-digit segment, then the hash.
        var match = url.pathname.match(/\/video\/(\d+)(?:\/([0-9a-f]+))?/i) || url.pathname.match(/\/(\d+)(?:\/([0-9a-f]+))?(?:\/|$)/i);
        if (!match) {
            return null;
        }
        var hash = url.searchParams.get('h') || match[2] || '';
        return { id: match[1], hash: /^[0-9a-f]+$/i.test(hash) ? hash : '' };
    }

    function createMediaElement(rawUrl, label) {
        var url = getSafeUrl(rawUrl);
        if (!url) {
            return null;
        }

        // Visitors who ask for reduced motion press play themselves.
        var autoplay = !prefersReducedMotion;

        var youtubeId = getYouTubeId(url);
        if (youtubeId) {
            var youtube = document.createElement('iframe');
            youtube.src = 'https://www.youtube-nocookie.com/embed/' + encodeURIComponent(youtubeId) + '?' + (autoplay ? 'autoplay=1&' : '') + 'rel=0';
            youtube.title = label;
            youtube.setAttribute('frameborder', '0');
            youtube.setAttribute('allow', 'autoplay; fullscreen; picture-in-picture');
            youtube.setAttribute('allowfullscreen', '');
            return youtube;
        }

        var vimeoVideo = getVimeo(url);
        if (vimeoVideo) {
            var vimeo = document.createElement('iframe');
            vimeo.src = 'https://player.vimeo.com/video/' + encodeURIComponent(vimeoVideo.id) + '?' + (vimeoVideo.hash ? 'h=' + encodeURIComponent(vimeoVideo.hash) + '&' : '') + (autoplay ? 'autoplay=1&' : '') + 'dnt=1';
            vimeo.title = label;
            vimeo.setAttribute('frameborder', '0');
            vimeo.setAttribute('allow', 'autoplay; fullscreen; picture-in-picture');
            vimeo.setAttribute('allowfullscreen', '');
            return vimeo;
        }

        var video = document.createElement('video');
        video.src = url.href;
        video.controls = true;
        video.autoplay = autoplay;
        video.playsInline = true;
        video.preload = 'metadata';
        video.setAttribute('aria-label', label);
        return video;
    }

    function renderCaption(element, rawCaption) {
        clearChildren(element);
        if (!element || !rawCaption) {
            return;
        }

        rawCaption.split(/\r?\n/).forEach(function (line) {
            var text = line.trim();
            if (!text) {
                return;
            }

            var block = document.createElement('div');
            block.className = 'ashbpg-caption-block';
            var separator = text.indexOf(':');

            if (separator > 0) {
                var label = document.createElement('span');
                label.className = 'ashbpg-caption-label';
                label.textContent = text.slice(0, separator + 1);

                var value = document.createElement('span');
                value.className = 'ashbpg-caption-value';
                value.textContent = text.slice(separator + 1).trim();

                block.appendChild(label);
                block.appendChild(document.createTextNode(' '));
                block.appendChild(value);
            } else {
                block.textContent = text;
            }

            element.appendChild(block);
        });
    }

    function getFocusable(container) {
        return Array.prototype.slice.call(container.querySelectorAll(
            'a[href], area[href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), button:not([disabled]), video, iframe, [tabindex]:not([tabindex="-1"])'
        )).filter(function (element) {
            return element.offsetWidth > 0 && element.offsetHeight > 0 && !element.hidden;
        });
    }

    function trapFallbackFocus(event, modal) {
        if (event.key !== 'Tab') {
            return;
        }

        var focusable = getFocusable(modal);
        if (!focusable.length) {
            event.preventDefault();
            return;
        }

        var first = focusable[0];
        var last = focusable[focusable.length - 1];
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    }

    function initContainer(container) {
        var grid = container.querySelector('.ashbpg-grid');
        var modal = container.querySelector('.ashbpg-modal');
        if (!grid || !modal) {
            return;
        }

        var items = Array.prototype.slice.call(grid.querySelectorAll('.ashbpg-item'));
        var filterButtons = Array.prototype.slice.call(container.querySelectorAll('.ashbpg-filter-btn'));
        var modalContent = modal.querySelector('.ashbpg-video-container');
        var modalCaption = modal.querySelector('.ashbpg-modal-caption');
        var modalTitle = modal.querySelector('.ashbpg-modal-title');
        var modalClose = modal.querySelector('.ashbpg-modal-close');
        var modalOverlay = modal.querySelector('.ashbpg-modal-overlay');
        var nativeDialog = typeof modal.showModal === 'function' && typeof modal.close === 'function';
        var returnFocus = null;
        var previousOverflow = '';
        var isOpen = false;
        var fallbackOpen = false;
        var defaultTitle = modal.getAttribute('data-default-title') || (modalTitle ? modalTitle.textContent : '');

        modal.setAttribute('aria-hidden', 'true');

        function cleanupModal() {
            if (!isOpen) {
                return;
            }

            isOpen = false;
            clearChildren(modalContent);
            clearChildren(modalCaption);
            if (modalTitle) {
                modalTitle.textContent = defaultTitle;
            }
            modal.setAttribute('aria-hidden', 'true');

            if (fallbackOpen) {
                modal.removeAttribute('open');
                modal.classList.remove('is-open');
                modal.style.removeProperty('display');
                fallbackOpen = false;
            }

            document.body.style.overflow = previousOverflow;
            if (activeClose === closeModal) {
                activeClose = null;
            }

            var focusTarget = returnFocus;
            returnFocus = null;
            if (focusTarget && document.contains(focusTarget) && !focusTarget.disabled) {
                focusTarget.focus();
            }
        }

        function closeModal() {
            if (!isOpen) {
                return;
            }

            if (nativeDialog && !fallbackOpen && modal.open) {
                modal.close();
            } else {
                cleanupModal();
            }
        }

        function openModal(item) {
            var videoUrl = item.getAttribute('data-video');
            var imageUrl = getSafeUrl(item.getAttribute('data-image'));
            if (item.disabled) {
                return;
            }

            if (activeClose) {
                activeClose();
            }

            returnFocus = item;
            previousOverflow = document.body.style.overflow;
            isOpen = true;
            activeClose = closeModal;
            modal.setAttribute('aria-hidden', 'false');

            var title = item.getAttribute('data-title') || defaultTitle;
            if (modalTitle) {
                modalTitle.textContent = title;
            }
            renderCaption(modalCaption, item.getAttribute('data-caption') || '');
            // A project with no video shows its image; with neither, just credits.
            var media = videoUrl ? createMediaElement(videoUrl, item.getAttribute('data-video-label') || title) : null;
            if (!media && imageUrl) {
                media = document.createElement('img');
                media.src = imageUrl.href;
                // The pop-up heading already names the project.
                media.alt = '';
                media.className = 'ashbpg-modal-image';
            }
            modal.classList.toggle('ashbpg-modal--no-media', !media);
            if (media) {
                modalContent.appendChild(media);
            }

            if (nativeDialog) {
                try {
                    modal.showModal();
                } catch (error) {
                    // A stale open state should not prevent the fallback from
                    // presenting the requested project video.
                    fallbackOpen = true;
                    modal.setAttribute('open', '');
                    modal.classList.add('is-open');
                }
            } else {
                fallbackOpen = true;
                modal.setAttribute('open', '');
                modal.classList.add('is-open');
            }

            document.body.style.overflow = 'hidden';
            if (modalClose) {
                modalClose.focus();
            }

            if (media && media.tagName === 'VIDEO' && !prefersReducedMotion) {
                var playPromise = media.play();
                if (playPromise && typeof playPromise.catch === 'function') {
                    playPromise.catch(function () {
                        // Controls remain available when autoplay is blocked.
                    });
                }
            }
        }

        modal.addEventListener('close', cleanupModal);
        modal.addEventListener('cancel', function (event) {
            event.preventDefault();
            closeModal();
        });
        modal.addEventListener('keydown', function (event) {
            if (fallbackOpen) {
                trapFallbackFocus(event, modal);
            }
        });
        modal.addEventListener('click', function (event) {
            if (event.target === modal) {
                closeModal();
            }
        });

        if (modalClose) {
            modalClose.addEventListener('click', closeModal);
        }
        if (modalOverlay) {
            modalOverlay.addEventListener('click', closeModal);
        }

        items.forEach(function (item) {
            item.addEventListener('click', function () {
                openModal(item);
            });

        });

        filterButtons.forEach(function (button) {
            button.addEventListener('click', function () {
                var filter = button.getAttribute('data-filter') || 'all';
                filterButtons.forEach(function (filterButton) {
                    var selected = filterButton === button;
                    filterButton.classList.toggle('ashbpg-active', selected);
                    filterButton.setAttribute('aria-pressed', selected ? 'true' : 'false');
                });

                var shown = 0;
                items.forEach(function (item) {
                    // data-tags holds the item's tag IDs, separated by spaces.
                    var tags = (item.getAttribute('data-tags') || '').split(/\s+/);
                    var visible = filter === 'all' || tags.indexOf(filter) !== -1;
                    item.hidden = !visible;
                    item.classList.toggle('is-filtered-out', !visible);
                    shown += visible ? 1 : 0;
                });

                // Screen readers hear how many projects the filter leaves.
                var status = container.querySelector('.ashbpg-filter-status');
                if (status) {
                    status.textContent = (status.getAttribute('data-template') || '%d').replace('%d', String(shown));
                }
            });
        });

        if (!prefersReducedMotion && typeof window.gsap !== 'undefined' && items.length) {
            window.gsap.from(items, {
                y: 36,
                opacity: 0,
                duration: 0.7,
                stagger: 0.08,
                ease: 'power3.out'
            });
        }
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && activeClose) {
            event.preventDefault();
            activeClose();
        }
    }, true);

    if (motionQuery && typeof motionQuery.addEventListener === 'function') {
        motionQuery.addEventListener('change', function (event) {
            prefersReducedMotion = event.matches;
        });
    }

    document.querySelectorAll('.ashbpg-container').forEach(initContainer);
})();
