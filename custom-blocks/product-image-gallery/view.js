(function ($) {
    $(function () {
        $('.product-image-gallery').each(function () {
            const gallery = this;
            const slides = $(gallery).find('.product-image-gallery__slides');
            const main = gallery.querySelector('.product-image-gallery__main');
            const thumbnails = gallery.querySelector('.product-image-gallery__thumbnails');
            const buttons = thumbnails ? Array.from(thumbnails.querySelectorAll('button')) : [];
            const previous = gallery.querySelector('[data-gallery-prev]');
            const next = gallery.querySelector('[data-gallery-next]');
            const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
            const videos = Array.from(gallery.querySelectorAll('video'));
            let currentIndex = 0;

            if (slides.hasClass('slick-initialized')) return;

            function pauseVideos() {
                videos.forEach(function (video) { video.pause(); });
            }

            function playActiveVideo() {
                if (reducedMotion.matches || document.hidden) return;
                const activeSlide = gallery.querySelectorAll('.product-image-gallery__slide')[currentIndex];
                const video = activeSlide && activeSlide.querySelector('video');
                if (!video) return;
                video.muted = true;
                video.play().catch(function (error) {
                    if (error.name !== 'AbortError') {
                        console.warn('Product gallery video playback failed; use the video controls.', error);
                    }
                });
            }

            if (videos.length) {
                reducedMotion.addEventListener('change', function () {
                    if (reducedMotion.matches) pauseVideos();
                });
                document.addEventListener('visibilitychange', function () {
                    if (document.hidden) pauseVideos();
                });
                videos.forEach(function (video) {
                    video.addEventListener('error', function () {
                        console.error('Product gallery video could not be loaded.', video.error);
                    });
                });
                playActiveVideo();
            }

            if (!gallery.classList.contains('product-image-gallery--carousel') || typeof $.fn.slick !== 'function') return;

            const status = document.createElement('span');
            status.className = 'screen-reader-text';
            status.setAttribute('role', 'status');
            status.setAttribute('aria-live', 'polite');
            gallery.appendChild(status);
            main.tabIndex = 0;

            function select(index, announce) {
                buttons.forEach(function (button, buttonIndex) {
                    button.setAttribute('aria-current', String(buttonIndex === index));
                });

                const active = buttons[index];
                const trackRect = thumbnails.getBoundingClientRect();
                const activeRect = active.getBoundingClientRect();
                const top = activeRect.top - trackRect.top + thumbnails.scrollTop;
                let scrollTop = thumbnails.scrollTop;

                if (top < scrollTop) {
                    scrollTop = top;
                } else if (top + activeRect.height > scrollTop + thumbnails.clientHeight) {
                    scrollTop = top + activeRect.height - thumbnails.clientHeight;
                }

                if (scrollTop !== thumbnails.scrollTop) {
                    thumbnails.scrollTo({ top: scrollTop, behavior: reducedMotion.matches ? 'auto' : 'smooth' });
                }

                if (announce) status.textContent = active.getAttribute('aria-label');
            }

            function updateArrows(index) {
                previous.disabled = 0 === index;
                next.disabled = index === buttons.length - 1;
            }

            slides.on('init', function () {
                select(0, false);
                updateArrows(0);
            });
            slides.on('beforeChange', function () {
                pauseVideos();
            });
            slides.on('afterChange', function (event, slick, index) {
                currentIndex = index;
                select(index, true);
                updateArrows(index);
                playActiveVideo();
            });
            slides.slick({
                arrows: false,
                dots: false,
                infinite: false,
                slidesToShow: 1,
                slidesToScroll: 1,
                speed: reducedMotion.matches ? 0 : 250,
                accessibility: true,
                adaptiveHeight: false,
                rows: 0,
            });

            previous.addEventListener('click', function () { slides.slick('slickPrev'); });
            next.addEventListener('click', function () { slides.slick('slickNext'); });

            reducedMotion.addEventListener('change', function () {
                slides.slick('slickSetOption', 'speed', reducedMotion.matches ? 0 : 250);
            });

            buttons.forEach(function (button, index) {
                button.addEventListener('click', function () {
                    slides.slick('slickGoTo', index);
                });

                button.addEventListener('keydown', function (event) {
                    let next;
                    if (event.key === 'ArrowDown') next = Math.min(index + 1, buttons.length - 1);
                    if (event.key === 'ArrowUp') next = Math.max(index - 1, 0);
                    if (event.key === 'Home') next = 0;
                    if (event.key === 'End') next = buttons.length - 1;
                    if (next === undefined) return;
                    event.preventDefault();
                    buttons[next].focus({ preventScroll: true });
                    slides.slick('slickGoTo', next);
                });
            });

            main.addEventListener('keydown', function (event) {
                if (event.target !== main) return;
                if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
                    event.preventDefault();
                    slides.slick(event.key === 'ArrowRight' ? 'slickNext' : 'slickPrev');
                }
            });
        });
    });
}(jQuery));