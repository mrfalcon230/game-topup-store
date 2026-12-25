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

    const searchToggle = event.target.closest('[data-search-toggle]');

    if (searchToggle) {
        // On a phone the search field is not in the header row; the icon opens
        // it as a second line and puts the caret in it.
        const header = searchToggle.closest('.tu-hd');
        const open = header?.classList.toggle('is-search-open');

        // The button opens a field, so it has to say whether that field is
        // open; a screen reader otherwise reads the same label both times.
        searchToggle.setAttribute('aria-expanded', open ? 'true' : 'false');

        if (open) {
            header.querySelector('.tu-search input')?.focus();
        }

        return;
    }

    const catsToggle = event.target.closest('[data-cats-toggle]');

    if (catsToggle) {
        const header = catsToggle.closest('.tu-hd');
        const open = header?.classList.toggle('is-menu-open');

        catsToggle.setAttribute('aria-expanded', open ? 'true' : 'false');

        return;
    }

    // A link inside the open drawer goes somewhere: the drawer closes on the
    // way, so the next page does not open with it still covering the screen.
    if (event.target.closest('.tu-hd.is-menu-open .tu-cats a')) {
        const header = event.target.closest('.tu-hd');
        header?.classList.remove('is-menu-open');
        header?.querySelector('[data-cats-toggle]')?.setAttribute('aria-expanded', 'false');
    }

    const themeToggle = event.target.closest('[data-theme-toggle]');

    if (themeToggle) {
        const root = document.documentElement;
        // Light and dark inside the family the shop was set to: a bright shop
        // turns neon, not premium.
        const next = root.dataset.theme === root.dataset.themeDark ? root.dataset.themeLight : root.dataset.themeDark;

        root.dataset.theme = next;
        try {
            localStorage.setItem('tu.mode', next === root.dataset.themeDark ? 'dark' : 'light');
        } catch (e) {
            // Storage disabled: the choice lasts for this page only.
        }

        return;
    }

    const adminToggle = event.target.closest('[data-admin-menu-toggle]');

    if (adminToggle) {
        const shell = adminToggle.closest('.ad-shell');
        const open = shell?.classList.toggle('is-menu-open');

        adminToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        // The page behind the drawer must not scroll: it used to keep dragging
        // under the finger, so the drawer moved with the list it was covering.
        document.body.classList.toggle('is-drawer-open', Boolean(open));

        if (open) {
            drawerOpener = adminToggle;
            shell?.querySelector('aside a')?.focus();
        }
    }

    // A click on the page behind the open drawer closes it.
    if (document.body.classList.contains('is-drawer-open') && !event.target.closest('.ad-shell aside, [data-admin-menu-toggle]')) {
        closeDrawer();
    }

    const menuLink = event.target.closest('.ad-shell.is-menu-open aside a');

    if (menuLink) {
        menuLink.closest('.ad-shell').classList.remove('is-menu-open');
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

/* ---------------------------------------------------------------- drawer */

let drawerOpener = null;

function closeDrawer() {
    const shell = document.querySelector('.ad-shell.is-menu-open');

    if (!shell) {
        return;
    }

    shell.classList.remove('is-menu-open');
    document.body.classList.remove('is-drawer-open');
    document.querySelector('[data-admin-menu-toggle]')?.setAttribute('aria-expanded', 'false');

    // Focus goes back to the button that opened it, not to the top of the page.
    drawerOpener?.focus();
    drawerOpener = null;
}

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
        closeDrawer();
    }
});

/* --------------------------------------------------------------- confirm */

/**
 * One dialog for every destructive action.
 *
 * Deleting a category, deleting a message, cancelling an order and rejecting a
 * review all used to fire on the first click with nothing in between. The
 * browser's confirm() was not an option: it cannot name the item, cannot be
 * styled, and cannot make "cancel" and "delete" look different.
 *
 * A form or link carries `data-confirm="…"`; the value is what happens, in the
 * shop's own words.
 */
const confirmDialog = () => document.querySelector('[data-confirm-dialog]');

function askToConfirm(message) {
    const dialog = confirmDialog();

    if (!dialog || typeof dialog.showModal !== 'function') {
        // No dialog support: fall back to the browser's own. Ugly beats silent.
        return Promise.resolve(window.confirm(message));
    }

    dialog.querySelector('[data-confirm-body]').textContent = message;
    dialog.showModal();

    return new Promise((resolve) => {
        const done = (answer) => {
            dialog.removeEventListener('close', onClose);
            resolve(answer);
        };

        const onClose = () => done(dialog.returnValue === 'ok');

        dialog.addEventListener('close', onClose);
        dialog.querySelector('[data-confirm-cancel]').focus();
    });
}

document.addEventListener('submit', (event) => {
    const form = event.target.closest('form[data-confirm]');

    if (!form || form.dataset.confirmed === 'yes') {
        // A busy form says so instead of looking dead while it posts.
        const submit = event.target.querySelector('button[type="submit"], button:not([type])');

        if (submit && event.target.tagName === 'FORM') {
            submit.classList.add('is-busy');
            submit.disabled = true;
        }

        return;
    }

    event.preventDefault();

    askToConfirm(form.dataset.confirm).then((ok) => {
        if (!ok) {
            return;
        }

        form.dataset.confirmed = 'yes';
        form.requestSubmit ? form.requestSubmit() : form.submit();
    });
});

document.addEventListener('click', (event) => {
    const link = event.target.closest('a[data-confirm]');

    if (!link) {
        return;
    }

    event.preventDefault();

    askToConfirm(link.dataset.confirm).then((ok) => {
        if (ok) {
            window.location.assign(link.href);
        }
    });
});

/* ----------------------------------------------------------- back to top */

const toTop = document.querySelector('[data-to-top]');

if (toTop) {
    const sync = () => {
        const show = window.scrollY > 600;

        toTop.hidden = !show;
        toTop.setAttribute('aria-hidden', show ? 'false' : 'true');
    };

    sync();
    window.addEventListener('scroll', sync, { passive: true });

    toTop.addEventListener('click', () => {
        const smooth = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        window.scrollTo({ top: 0, behavior: smooth ? 'smooth' : 'auto' });
        document.querySelector('a.skip-link, header a')?.focus?.();
    });
}

// The cart, its money formatting and its rendering now live in ./cart.js as
// plain JavaScript: Alpine evaluated its bindings with the Function
// constructor, and that one dependency was the only reason the site's
// Content-Security-Policy had to allow 'unsafe-eval' on every page.

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initCart);
} else {
    initCart();
}


/**
 * Every submit shows that it was heard.
 *
 * The add-to-cart button looked identical before and after the click, and a
 * form posted twice on a slow connection is how one order becomes two. The
 * button spins, takes `aria-busy`, and stops accepting a second press.
 */
function initBusyButtons() {
    document.addEventListener('submit', (event) => {
        const form = event.target;

        if (!(form instanceof HTMLFormElement) || form.dataset.noBusy !== undefined) {
            return;
        }

        const button = form.querySelector('[data-busy], button[type="submit"], .btn-primary');

        if (!button || button.classList.contains('is-busy')) {
            return;
        }

        button.classList.add('is-busy');
        button.setAttribute('aria-busy', 'true');
        button.disabled = true;
    });

    // A page restored from the back/forward cache keeps the disabled button
    // from the last visit, which leaves the form unusable.
    window.addEventListener('pageshow', () => {
        document.querySelectorAll('.is-busy').forEach((button) => {
            button.classList.remove('is-busy');
            button.removeAttribute('aria-busy');
            button.disabled = false;
        });
    });
}

initBusyButtons();
