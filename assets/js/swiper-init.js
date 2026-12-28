import Swiper from 'swiper';
import { Navigation, Pagination, EffectCoverflow, Keyboard, A11y, Autoplay } from 'swiper/modules';

(() => {
    let swiperInstance = null;
    let keydownHandler = null;

    const cleanup = () => {
        if (keydownHandler) {
            document.removeEventListener('keydown', keydownHandler);
            keydownHandler = null;
        }
        if (swiperInstance) {
            swiperInstance.destroy(true, true);
            swiperInstance = null;
        }
        document.querySelector('.lightbox')?.remove();
    };

    const initSwiper = () => {
        cleanup();

        const swiperElement = document.querySelector('.media-swiper');
        if (!swiperElement) return;

        const slides = swiperElement.querySelectorAll('.swiper-slide:not(.swiper-slide-duplicate)');
        const slideCount = slides.length;

        // Respecte le réglage système « réduire les animations » : pas de défilement automatique.
        const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        swiperInstance = new Swiper('.media-swiper', {
            modules: [Navigation, Pagination, EffectCoverflow, Keyboard, A11y, Autoplay],
            autoplay: reduceMotion ? false : { delay: 5000, disableOnInteraction: true, pauseOnMouseEnter: true },
            effect: 'coverflow',
            grabCursor: true,
            centeredSlides: true,
            loop: slideCount >= 6,
            speed: 500,
            slidesPerView: 'auto',
            coverflowEffect: { rotate: 25, stretch: 0, depth: 120, modifier: 1, slideShadows: true },
            pagination: { el: '.swiper-pagination', clickable: true, dynamicBullets: true },
            navigation: { nextEl: '.swiper-button-next', prevEl: '.swiper-button-prev' },
            keyboard: { enabled: true },
            a11y: { enabled: true },
        });

        initLightbox(swiperInstance);
    };

    const initLightbox = (swiper) => {
        const swiperEl = document.querySelector('.media-swiper');
        if (!swiperEl) return;

        const images = [...swiperEl.querySelectorAll('.swiper-slide:not(.swiper-slide-duplicate) img')];
        if (!images.length) return;

        // Libellés traduits fournis par base.html.twig (#cart-translations).
        let t = {};
        try { t = JSON.parse(document.getElementById('cart-translations')?.textContent || '{}'); } catch (e) { t = {}; }

        const lightbox = document.createElement('div');
        lightbox.className = 'lightbox';
        lightbox.innerHTML = `
            <button class="lightbox__close">✕</button>
            <button class="lightbox__nav lightbox__nav--prev">&#8592;</button>
            <img class="lightbox__img" src="" alt="">
            <button class="lightbox__nav lightbox__nav--next">&#8594;</button>
            <span class="lightbox__counter"></span>
        `;
        lightbox.querySelector('.lightbox__close').setAttribute('aria-label', t.lightbox_close || 'Close');
        lightbox.querySelector('.lightbox__nav--prev').setAttribute('aria-label', t.lightbox_prev || 'Previous');
        lightbox.querySelector('.lightbox__nav--next').setAttribute('aria-label', t.lightbox_next || 'Next');
        document.body.appendChild(lightbox);

        const img = lightbox.querySelector('.lightbox__img');
        const counter = lightbox.querySelector('.lightbox__counter');
        let currentIndex = 0;

        let closeTimer = null;

        const show = (index) => {
            clearTimeout(closeTimer);
            lightbox.classList.remove('lightbox--closing');
            currentIndex = (index + images.length) % images.length;
            // Rejoue le fondu d'entrée de l'image à chaque photo (pas seulement à l'ouverture).
            img.style.animation = 'none';
            void img.offsetWidth;
            img.style.animation = '';
            img.src = images[currentIndex].src;
            img.alt = images[currentIndex].alt;
            counter.textContent = `${currentIndex + 1} / ${images.length}`;
            lightbox.classList.add('lightbox--open');
            document.body.classList.add('mobile-menu-open');
            swiper.autoplay?.stop();
        };

        const hide = () => {
            if (!lightbox.classList.contains('lightbox--open')) return;
            // Fondu de sortie, puis masquage.
            lightbox.classList.add('lightbox--closing');
            clearTimeout(closeTimer);
            closeTimer = setTimeout(() => {
                lightbox.classList.remove('lightbox--open', 'lightbox--closing');
            }, 160);
            document.body.classList.remove('mobile-menu-open');
            // Pas de relance du défilement : il s'arrête à la première interaction.
        };

        swiperEl.addEventListener('click', (e) => {
            const clickedImg = e.target.closest('.swiper-slide:not(.swiper-slide-duplicate) img');
            if (!clickedImg) return;
            const index = images.indexOf(clickedImg);
            if (index !== -1) show(index);
        });

        lightbox.querySelector('.lightbox__close').addEventListener('click', hide);
        lightbox.querySelector('.lightbox__nav--prev').addEventListener('click', () => show(currentIndex - 1));
        lightbox.querySelector('.lightbox__nav--next').addEventListener('click', () => show(currentIndex + 1));

        lightbox.addEventListener('click', (e) => { if (e.target === lightbox) hide(); });

        keydownHandler = (e) => {
            if (!lightbox.classList.contains('lightbox--open')) return;
            if (e.key === 'Escape') hide();
            if (e.key === 'ArrowLeft') show(currentIndex - 1);
            if (e.key === 'ArrowRight') show(currentIndex + 1);
        };
        document.addEventListener('keydown', keydownHandler);
    };

    document.addEventListener('turbo:load', initSwiper);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initSwiper);
    } else {
        initSwiper();
    }
})();
