import Alpine from 'alpinejs';

/**
 * The currency the visitor picked, handed over by the server on <body> so the
 * cart in the browser converts with the same rate and rounding the server uses
 * at checkout. It arrives as a data attribute rather than an inline script
 * because the Content-Security-Policy refuses inline scripts, and a refused
 * script would leave the cart quietly converting in the base currency.
 */
function serverCurrency() {
    try {
        const raw = document.body?.dataset?.topup;

        return raw ? JSON.parse(raw).currency : null;
    } catch {
        return null;
    }
}

const currency = serverCurrency() || {
    code: 'EGP',
    symbol: 'ج.م',
    decimals: 2,
    baseCode: 'EGP',
    baseDecimals: 2,
    rate: 1,
};

/**
 * Behaviour that used to sit in inline handlers on the markup. The CSP refuses
 * inline scripts and inline handlers alike, so the same few lines live here and
 * the markup carries a data attribute instead.
 */
document.addEventListener('change', (event) => {
    const select = event.target;

    if (select instanceof HTMLSelectElement && select.form
        && (select.id === 'currency-switch' || select.name === 'platform' || select.hasAttribute('data-autosubmit'))) {
        select.form.submit();
    }
});

document.addEventListener('click', (event) => {
    const copy = event.target.closest('[data-copy]');

    if (copy) {
        navigator.clipboard?.writeText(copy.dataset.copy);
        copy.textContent = copy.dataset.copied ?? copy.textContent;

        return;
    }

    const field = event.target.closest('[data-select-on-click]');

    if (field) {
        field.select();
    }

    const toggle = event.target.closest('[data-theme-toggle]');

    if (toggle) {
        const root = document.documentElement;
        const next = root.dataset.theme === 'light' ? 'dark' : 'light';

        root.dataset.theme = next;

        try {
            localStorage.setItem('tu.theme', next);
        } catch {
            // A browser with storage disabled keeps the theme for this page only.
        }
    }
});

/**
 * The checkout panel's Alpine component. It lives here, in the bundle, so the
 * page needs no inline script for it; the panel starts empty and reads the cart
 * from the store below.
 */
window.checkout = () => ({});

Alpine.store('money', {
    ...currency,

    fromBase(minor) {
        return Math.round((minor / 10 ** this.baseDecimals) * this.rate * 10 ** this.decimals);
    },

    format(minor) {
        return (this.fromBase(minor) / 10 ** this.decimals).toFixed(this.decimals);
    },
});

/**
 * The cart lives in localStorage so a visitor can browse without an account,
 * and it is posted to the API on checkout.
 */
Alpine.store('cart', {
    items: [],

    init() {
        try {
            this.items = JSON.parse(localStorage.getItem('topup.cart') ?? '[]');
        } catch {
            this.items = [];
        }
    },

    persist() {
        localStorage.setItem('topup.cart', JSON.stringify(this.items));
    },

    add(product) {
        const line = this.items.find((item) => item.id === product.id);

        if (line) {
            line.quantity += 1;
        } else {
            this.items.push({ ...product, quantity: 1 });
        }

        this.persist();
    },

    setQuantity(id, quantity) {
        const line = this.items.find((item) => item.id === id);

        if (!line) {
            return;
        }

        line.quantity = Math.max(1, Number(quantity) || 1);
        this.persist();
    },

    remove(id) {
        this.items = this.items.filter((item) => item.id !== id);
        this.persist();
    },

    clear() {
        this.items = [];
        this.persist();
    },

    get count() {
        return this.items.reduce((total, item) => total + item.quantity, 0);
    },

    get total() {
        return this.items.reduce((total, item) => total + item.price_minor * item.quantity, 0);
    },
});

/**
 * The home page's banner slider used to be an inline script, which the CSP
 * blocked. It reads the same markup: one track, its slides and its dots.
 */
function initBannerSlider() {
    var root = document.querySelector('[data-tu-slider]');
    if (!root) return;
    var slides = root.querySelectorAll('.tu-ban__slide');
    var dots = root.querySelectorAll('.tu-ban__dot');
    var n = slides.length;
    if (n < 2) return;
    var i = 0, timer = null, held = false;
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function show(k) {
        i = (k + n) % n;
        root.style.setProperty('--i', i);
        for (var j = 0; j < n; j++) {
            var on = j === i;
            slides[j].classList.toggle('is-on', on);
            slides[j].setAttribute('aria-hidden', on ? 'false' : 'true');
            dots[j].classList.toggle('is-on', on);
            dots[j].setAttribute('aria-current', on ? 'true' : 'false');
            var a = slides[j].querySelector('.tu-ban__cta');
            if (a) { if (on) { a.removeAttribute('tabindex'); } else { a.tabIndex = -1; } }
        }
    }
    function start() {
        if (reduce || timer) return;
        timer = setInterval(function () { if (!held) show(i + 1); }, 6500);
    }
    function stop() { if (timer) { clearInterval(timer); timer = null; } }

    root.addEventListener('pointerenter', function () { held = true; });
    root.addEventListener('pointerleave', function () { held = false; });
    root.addEventListener('focusin', function () { held = true; stop(); });
    root.addEventListener('focusout', function () { held = false; start(); });
    document.addEventListener('visibilitychange', function () {
        if (document.hidden) { stop(); } else { start(); }
    });
    for (var d = 0; d < dots.length; d++) {
        dots[d].addEventListener('click', function () {
            show(Number(this.getAttribute('data-k')) || 0);
        });
        dots[d].setAttribute('data-k', d);
    }
    var x0 = null;
    root.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; held = true; }, { passive: true });
    root.addEventListener('touchend', function (e) {
        if (x0 === null) return;
        var dx = e.changedTouches[0].clientX - x0;
        x0 = null; held = false;
        if (dx > 44) { show(i - 1); stop(); start(); }
        else if (dx < -44) { show(i + 1); stop(); start(); }
    }, { passive: true });

    if (!reduce) start();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initBannerSlider);
} else {
    initBannerSlider();
}


// A form can ask before it submits by carrying data-confirm. Keeping the
// question in the markup and the handler here leaves the CSP free of inline
// attributes, which the browser would block.
function initConfirmForms() {
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!form || typeof form.getAttribute !== 'function') return;
        var question = form.getAttribute('data-confirm');
        if (question && !window.confirm(question)) event.preventDefault();
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initConfirmForms);
} else {
    initConfirmForms();
}

// The category image field is a styled button, so the browser's own control is
// hidden and this keeps the chosen file name and preview in step with it.
function initFilePickers() {
    document.querySelectorAll('[data-file-input]').forEach(function (input) {
        var label = input.closest('form')?.querySelector('[data-file-name]') || document.querySelector('[data-file-name]');
        var preview = document.getElementById('image-preview');
        var drop = input.closest('[data-drop]');

        function show() {
            var file = input.files && input.files[0];
            if (!file) {
                if (label) label.textContent = 'مفيش صورة مختارة';
                return;
            }
            if (label) label.textContent = file.name;
            if (preview) {
                preview.src = URL.createObjectURL(file);
                preview.classList.remove('hidden');
            }
        }

        input.addEventListener('change', show);

        if (drop) {
            ['dragenter', 'dragover'].forEach(function (type) {
                drop.addEventListener(type, function (event) {
                    event.preventDefault();
                    drop.classList.add('border-brand-500');
                });
            });
            ['dragleave', 'drop'].forEach(function (type) {
                drop.addEventListener(type, function () {
                    drop.classList.remove('border-brand-500');
                });
            });
            drop.addEventListener('drop', function (event) {
                event.preventDefault();
                var file = event.dataTransfer && event.dataTransfer.files && event.dataTransfer.files[0];
                if (!file) return;
                var bucket = new DataTransfer();
                bucket.items.add(file);
                input.files = bucket.files;
                show();
            });
        }
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initFilePickers);
} else {
    initFilePickers();
}

// A retry button in an error state. The handler lives here because the page CSP
// blocks inline JavaScript, and a dead retry button is worse than none.
function initReloadButtons() {
    document.addEventListener('click', function (event) {
        var button = event.target.closest && event.target.closest('[data-reload]');
        if (button) window.location.reload();
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initReloadButtons);
} else {
    initReloadButtons();
}

Alpine.start();
