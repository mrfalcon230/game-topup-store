/**
 * The storefront's cart, in plain JavaScript.
 *
 * It used to be an Alpine store. Alpine evaluates every binding with the
 * Function constructor, which forced `unsafe-eval` into the site's
 * Content-Security-Policy on every page, including the admin panel that never
 * needed it. The cart is the only interactive thing on the storefront, so it
 * renders itself here and the policy can drop the concession.
 *
 * Money is kept in minor units end to end, exactly like the server: converting
 * to a float early is how a cart and an invoice end up one piastre apart.
 */

const STORAGE_KEY = 'topup.cart';

/** The visitor's currency, handed over by the server on <body data-topup>. */
function serverCurrency() {
    try {
        const raw = document.body && document.body.dataset ? document.body.dataset.topup : null;

        return raw ? JSON.parse(raw).currency : null;
    } catch {
        return null;
    }
}

const currency = serverCurrency() || {
    baseDecimals: 2,
    rate: 1,
    decimals: 2,
    symbol: 'ج.م',
};

function fromBase(minor) {
    return Math.round((minor / 10 ** currency.baseDecimals) * currency.rate * 10 ** currency.decimals);
}

export function money(minor) {
    return (fromBase(minor) / 10 ** currency.decimals).toFixed(currency.decimals);
}

function read() {
    try {
        const parsed = JSON.parse(localStorage.getItem(STORAGE_KEY) || '[]');

        return Array.isArray(parsed) ? parsed : [];
    } catch {
        return [];
    }
}

export const cart = {
    items: read(),

    persist() {
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify(this.items));
        } catch {
            // Storage disabled: the cart lives for this page only.
        }
        document.dispatchEvent(new CustomEvent('cart:changed'));
    },

    setPlayerId(id, playerId) {
        const line = this.items.find((item) => item.id === id);
        if (!line) {
            return;
        }
        line.player_id = playerId;
        // Quiet write: persist() fires cart:changed, and a re-render on every
        // keystroke would tear the field out from under the cursor.
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify(this.items));
        } catch {
            // Storage disabled: the value still lives on the line object.
        }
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
        // The checkout refuses more than ten of one thing, so the cart refuses
        // it too: finding out on the payment page is finding out too late.
        const wanted = Number.parseInt(quantity, 10);
        quantity = Number.isFinite(wanted) ? Math.min(Math.max(wanted, 0), 10) : 1;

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
};

/** One cart line, built with DOM calls so a product name can never be markup. */
function lineRow(item) {
    const row = document.createElement('tr');
    row.className = 'border-t border-ink-100';

    const name = document.createElement('td');
    name.className = 'px-5 py-4';
    const title = document.createElement('p');
    title.className = 'font-medium';
    title.textContent = item.name;
    const platform = document.createElement('p');
    platform.className = 'mt-0.5 text-xs text-ink-500';
    platform.textContent = item.platform || '';
    name.append(title, platform);

    let idCellForRow = null;
    if (item.fulfillment_type === 'player_id') {
        const idCell = document.createElement('td');
        idCell.className = 'px-3 py-4';
        const idField = document.createElement('input');
        idField.className =
            'w-36 rounded-lg border border-ink-100 px-2 py-1.5 text-sm tabular-nums outline-none focus:border-brand-500';
        idField.dir = 'ltr';
        idField.inputMode = 'numeric';
        idField.placeholder = item.player_id_label || 'ID';
        idField.value = item.player_id || '';
        idField.setAttribute('aria-label', item.player_id_label || 'معرف اللاعب');
        idField.addEventListener('input', () => {
            // Digits only: a pasted ID with spaces or a name would fail the
            // checkout validation after the shopper already paid attention.
            const clean = idField.value.replace(/[^0-9A-Za-z_-]/g, '');
            if (clean !== idField.value) {
                idField.value = clean;
            }
            cart.setPlayerId(item.id, clean);
        });
        idCell.append(idField);
        idCellForRow = idCell;
    }

    const quantity = document.createElement('td');
    quantity.className = 'px-3 py-4';
    const box = document.createElement('div');
    box.className = 'mx-auto flex w-28 items-center justify-center rounded-xl border border-ink-100';
    const minus = document.createElement('button');
    minus.className = 'px-3 py-1.5 text-ink-500';
    minus.type = 'button';
    minus.textContent = '−';
    minus.addEventListener('click', () => cart.setQuantity(item.id, item.quantity - 1));
    const field = document.createElement('input');
    field.className = 'w-10 border-0 bg-transparent text-center text-sm outline-none';
    field.value = item.quantity;
    field.setAttribute('aria-label', 'الكمية');
    field.addEventListener('change', () => cart.setQuantity(item.id, field.value));
    const plus = document.createElement('button');
    plus.className = 'px-3 py-1.5 text-ink-500';
    plus.type = 'button';
    plus.textContent = '+';
    plus.addEventListener('click', () => cart.setQuantity(item.id, item.quantity + 1));
    box.append(minus, field, plus);
    quantity.append(box);

    const lineTotal = document.createElement('td');
    lineTotal.className = 'px-3 py-4 text-center font-medium';
    const amount = document.createElement('span');
    amount.className = 'whitespace-nowrap tabular-nums';
    amount.dir = 'ltr';
    amount.textContent = money(item.price_minor * item.quantity);
    const symbol = document.createElement('span');
    symbol.className = 'ms-1 text-xs font-medium text-ink-500';
    symbol.textContent = currency.symbol;
    lineTotal.append(amount, symbol);

    const actions = document.createElement('td');
    actions.className = 'px-5 py-4 text-end';
    const remove = document.createElement('button');
    remove.type = 'button';
    remove.className = 'text-xs text-rose-600 hover:underline';
    remove.textContent = 'حذف';
    remove.addEventListener('click', () => cart.remove(item.id));
    actions.append(remove);

    row.append(name);
    if (idCellForRow) {
        row.append(idCellForRow);
    }
    row.append(quantity, lineTotal, actions);

    return row;
}

function renderBadge() {
    document.querySelectorAll('[data-cart-count]').forEach((node) => {
        node.textContent = String(cart.count);
        node.hidden = cart.count === 0;

        // The number is the button's visible text, so the accessible name has
        // to contain it; a name of «السلة» alone fails the audit and reads
        // wrong to a screen reader anyway.
        const link = node.closest('a[data-cart-label]');

        if (link) {
            link.setAttribute('aria-label', `${link.dataset.cartLabel}: ${cart.count}`);
        }
    });
}

function renderCartPage() {
    const rows = document.querySelector('[data-cart-rows]');
    if (!rows) {
        return;
    }

    const empty = document.querySelector('[data-cart-empty]');
    const table = document.querySelector('[data-cart-table]');
    const checkout = document.querySelector('[data-cart-checkout]');
    const emptyState = cart.count === 0;

    rows.replaceChildren(...cart.items.map(lineRow));

    if (empty) empty.hidden = !emptyState;
    if (table) table.hidden = emptyState;
    if (checkout) {
        checkout.classList.toggle('pointer-events-none', emptyState);
        checkout.classList.toggle('is-disabled', emptyState);
        checkout.setAttribute('aria-disabled', emptyState ? 'true' : 'false');
    }

}

function renderTotals() {
    // Totals appear on the cart page and again on checkout, so they are not
    // tied to the cart table being on the page.
    document.querySelectorAll('[data-cart-total]').forEach((node) => {
        node.textContent = money(cart.total);
    });
    document.querySelectorAll('[data-cart-lines]').forEach((node) => {
        node.textContent = String(cart.count);
    });
}

/**
 * The checkout form posts the cart as JSON. The view used to carry an Alpine
 * `:value` binding, and Alpine is not in this build: the input stayed empty and
 * every submit came back as "the cart is empty" with nothing on screen.
 */
function syncCheckoutField() {
    const field = document.querySelector('[data-checkout-items-field]');
    if (!field) {
        return;
    }

    field.value = JSON.stringify(
        cart.items.map((item) => ({
            product_id: item.id,
            quantity: item.quantity,
            ...(item.fulfillment_type === 'player_id' ? { player_id: item.player_id || '' } : {}),
        })),
    );
}

function renderCheckoutSummary() {
    const list = document.querySelector('[data-checkout-items]');
    if (!list) {
        return;
    }

    list.replaceChildren(
        ...cart.items.map((item) => {
            const row = document.createElement('li');
            row.className = 'flex items-start justify-between gap-3';
            const left = document.createElement('div');
            const name = document.createElement('p');
            name.className = 'font-medium';
            name.textContent = item.name;
            const qty = document.createElement('p');
            qty.className = 'text-xs text-ink-500';
            qty.textContent = 'الكمية: ' + item.quantity;
            left.append(name, qty);
            const price = document.createElement('span');
            price.className = 'whitespace-nowrap font-medium tabular-nums';
            price.dir = 'ltr';
            price.textContent = money(item.price_minor * item.quantity) + ' ' + currency.symbol;
            row.append(left, price);

            return row;
        }),
    );
}

/**
 * A short confirmation under the header. Adding to the cart used to change only
 * the badge, which is easy to miss, so the button looked like it did nothing.
 */
function announce(text) {
    const host = document.querySelector('[data-toast-host]');
    if (!host) {
        return;
    }

    const toast = document.createElement('p');
    toast.className = 'tu-toast';
    toast.setAttribute('role', 'status');
    toast.textContent = text;
    host.append(toast);

    window.setTimeout(() => {
        toast.classList.add('is-out');
        window.setTimeout(() => toast.remove(), 300);
    }, 2200);
}

function render() {
    renderBadge();
    renderCartPage();
    renderTotals();
    renderCheckoutSummary();
    // The ID column only exists when the cart holds something that ships to a
    // player account; a code-only cart keeps the four familiar columns.
    const idHead = document.querySelector('[data-cart-id-head]');
    if (idHead) {
        idHead.hidden = !cart.items.some((item) => item.fulfillment_type === 'player_id');
    }

    syncCheckoutField();
}

/**
 * The add button waits for the player ID.
 *
 * A top-up with no ID is an order the shop cannot deliver, so the button stays
 * closed until something that looks like an ID is in the field.
 */
function initPlayerIdGate() {
    const field = document.querySelector('[data-product-player-id]');
    const button = document.querySelector('[data-add-to-cart]');

    if (!field || !button) {
        return;
    }

    const min = Number(field.getAttribute('data-min') || 0);
    const check = () => {
        const value = field.value.replace(/[^0-9A-Za-z_-]/g, '');
        const ready = value.length >= (min || 6);
        button.disabled = !ready;
        button.setAttribute('aria-disabled', ready ? 'false' : 'true');
        const hint = document.querySelector('[data-player-id-state]');
        if (hint) {
            hint.textContent = ready
                ? hint.dataset.ready || hint.textContent
                : hint.dataset.waiting || hint.textContent;
        }
    };

    field.addEventListener('input', () => {
        const clean = field.value.replace(/[^0-9A-Za-z_-]/g, '');
        if (clean !== field.value) {
            field.value = clean;
        }
        check();
    });

    check();
}

export function initCart() {
    initPlayerIdGate();

    // Add-to-cart buttons carry the product on data attributes, so the page
    // needs no inline handler and the CSP keeps inline scripts refused.
    // The product page asks for the player ID next to the price. When that
    // field is filled, the line arrives in the cart already carrying it.
    document.addEventListener('click', (event) => {
        const button = event.target.closest && event.target.closest('[data-add-to-cart]');

        if (!button) {
            return;
        }

        event.preventDefault();
        cart.add({
            id: Number(button.dataset.id),
            name: button.dataset.name,
            platform: button.dataset.platform,
            price_minor: Number(button.dataset.priceMinor),
            fulfillment_type: button.dataset.fulfillment || 'code',
            player_id_label: button.dataset.idLabel || '',
            player_id: (() => {
                const field = document.querySelector('[data-product-player-id]');

                return field && String(field.dataset.productId) === String(button.dataset.id)
                    ? field.value.replace(/[^0-9A-Za-z_-]/g, '')
                    : '';
            })(),
        });

        // The button answers: a spinner for as long as the write takes, then the
    // label comes back. Without it the click looked ignored.
    button.classList.add('is-busy');
    button.setAttribute('aria-busy', 'true');
    window.setTimeout(() => {
        button.classList.remove('is-busy');
        button.removeAttribute('aria-busy');
    }, 450);

    announce('اتضاف للسلة: ' + button.dataset.name);
    });

    document.addEventListener('cart:changed', render);
    render();
}
