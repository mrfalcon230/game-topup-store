import Alpine from 'alpinejs';

/**
 * The currency the visitor picked, handed over by the server so the cart in the
 * browser converts with the same rate and rounding the server uses at checkout.
 */
const currency = (typeof window !== 'undefined' && window.TOPUP?.currency) || {
    code: 'EGP',
    symbol: 'ج.م',
    decimals: 2,
    baseCode: 'EGP',
    baseDecimals: 2,
    rate: 1,
};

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
