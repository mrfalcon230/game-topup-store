import { initCart } from './cart.js';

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

// The cart, its money formatting and its rendering now live in ./cart.js as
// plain JavaScript: Alpine evaluated its bindings with the Function
// constructor, and that one dependency was the only reason the site's
// Content-Security-Policy had to allow 'unsafe-eval' on every page.

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initCart);
} else {
    initCart();
}
