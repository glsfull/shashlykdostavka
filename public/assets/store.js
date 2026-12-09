'use strict';

for (const image of document.querySelectorAll('img[data-local-src]')) {
    const useLocalImage = () => { image.src = image.dataset.localSrc; };
    if (image.complete && !image.naturalWidth) useLocalImage();
    else image.addEventListener('error', useLocalImage, { once: true });
}

const toggle = document.querySelector('.nav-toggle');
toggle?.addEventListener('click', () => {
    toggle.setAttribute('aria-expanded', String(toggle.getAttribute('aria-expanded') === 'false'));
});
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && toggle?.getAttribute('aria-expanded') === 'true') {
        toggle.setAttribute('aria-expanded', 'false');
        toggle.focus();
    }
});

const checkout = document.querySelector('[data-checkout]');
if (checkout) {
    const zone = checkout.querySelector('[name=zone]');
    const total = checkout.querySelector('[data-checkout-total]');
    const formatter = new Intl.NumberFormat('ru-RU', { style: 'currency', currency: 'RUB', maximumFractionDigits: 0 });
    const calculate = () => {
        total.value = formatter.format(Number(checkout.dataset.subtotal) + Number(zone.selectedOptions[0]?.dataset.fee || 0));
    };
    zone.addEventListener('change', calculate);
    calculate();
}

const geo = document.querySelector('[data-geo]');
if (geo && 'geolocation' in navigator) {
    geo.hidden = false;
    const detect = () => {
        const result = document.getElementById('geo-result');
        result.hidden = false;
        result.textContent = 'Проверяем район…';
        geo.disabled = true;
        navigator.geolocation.getCurrentPosition(({coords}) => {
            const distance = Math.hypot((coords.latitude - 55.7522) * 111.2, (coords.longitude - 37.6156) * 62.7);
            result.textContent = distance < 15
                ? 'Вы рядом с центром Москвы. Выберите зону по адресу.'
                : 'Сверьте адрес со списком районов. Возможность доставки подтвердит менеджер.';
            geo.disabled = false;
        }, () => {
            result.textContent = 'Выберите зону по адресу или позвоните нам.';
            geo.disabled = false;
        }, {enableHighAccuracy: false, timeout: 5000, maximumAge: 300000});
    };
    geo.addEventListener('click', detect);
    navigator.permissions?.query({name: 'geolocation'}).then((permission) => {
        if (permission.state === 'granted') detect();
    }).catch(() => {});
}

const video = document.querySelector('.hero-video');
const motion = document.querySelector('.motion-control');
const reduced = matchMedia('(prefers-reduced-motion: reduce)');
let paused = false;
if (video && motion) {
    const start = () => {
        if (reduced.matches || navigator.connection?.saveData || paused || !video.dataset.src) return;
        video.src ||= video.dataset.src;
        video.play().then(() => {
            video.classList.add('playing');
            motion.hidden = false;
        }).catch(() => {});
    };
    const observer = new IntersectionObserver(([entry]) => {
        if (entry.isIntersecting) start();
        else video.pause();
    });
    const defer = () => {
        if ('requestIdleCallback' in window) requestIdleCallback(() => observer.observe(video));
        else setTimeout(() => observer.observe(video), 300);
    };
    if (document.readyState === 'complete') defer();
    else window.addEventListener('load', defer, {once: true});
    motion.addEventListener('click', () => {
        paused = !paused;
        if (paused) video.pause();
        else start();
        motion.textContent = paused ? 'Включить анимацию' : 'Остановить анимацию';
    });
    reduced.addEventListener('change', () => {
        if (reduced.matches) {
            video.pause();
            video.classList.remove('playing');
            motion.hidden = true;
        } else {
            start();
        }
    });
}

const consent = document.getElementById('analytics-consent');
if (consent) {
    const loadScript = (url) => {
        const script = document.createElement('script');
        script.async = true;
        script.src = url;
        document.head.append(script);
    };
    const {metrika, ga, commerce} = document.documentElement.dataset;
    const startAnalytics = () => {
        window.dataLayer ||= [];
        const gtag = function () { window.dataLayer.push(arguments); };
        if (ga) {
            loadScript('https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(ga));
            gtag('js', new Date());
            gtag('config', ga);
        }
        if (metrika) {
            window.ym = function () { (window.ym.a ||= []).push(arguments); };
            window.ym.l = Date.now();
            loadScript('https://mc.yandex.ru/metrika/tag.js');
            window.ym(Number(metrika), 'init', {ecommerce: 'dataLayer', clickmap: false, webvisor: false});
        }
        if (commerce) {
            const {event, ...values} = JSON.parse(commerce);
            if (ga) gtag('event', event, {currency: 'RUB', ...values});
            if (metrika) {
                window.ym(Number(metrika), 'reachGoal', event);
                const action = {view_item: 'detail', add_to_cart: 'add', purchase: 'purchase'}[event];
                if (action) {
                    const products = values.items.map(({item_id, item_name, ...item}) => ({id: item_id, name: item_name, ...item}));
                    const actionField = values.transaction_id ? {id: values.transaction_id, revenue: values.value} : undefined;
                    window.dataLayer.push({ecommerce: {currencyCode: 'RUB', [action]: {products, actionField}}});
                }
            }
        }
    };
    const saved = localStorage.getItem('analytics-consent');
    consent.hidden = Boolean(saved);
    if (saved === 'yes') startAnalytics();
    consent.addEventListener('click', (event) => {
        const choice = event.target.dataset.consent;
        if (choice) {
            localStorage.setItem('analytics-consent', choice);
            consent.hidden = true;
            if (saved && choice !== saved) window.location.reload();
            else if (!saved && choice === 'yes') startAnalytics();
        }
    });
    document.querySelector('[data-analytics-toggle]')?.addEventListener('click', () => {
        consent.hidden = !consent.hidden;
    });
}
