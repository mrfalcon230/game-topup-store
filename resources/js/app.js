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
        && (select.id === 'currency-switch' || select.name === 'platform')) {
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

Alpine.start();
