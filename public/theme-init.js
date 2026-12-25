/*
 * The saved theme, applied before the first paint so a light-mode visitor does
 * not see the dark page flash. It lives in a file rather than inline because
 * the Content-Security-Policy refuses inline scripts.
 */
try {
    var saved = localStorage.getItem('tu.theme');

    if (saved === 'light' || saved === 'dark') {
        document.documentElement.dataset.theme = saved;
    }
} catch (e) {
    // Storage disabled: the server-rendered theme stands.
}
