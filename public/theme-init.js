/*
 * الثيم المحفوظ، بيتطبق قبل أول paint عشان الزائر مايشوفش فلاش ثيم تاني.
 * في ملف مش inline لأن الـContent-Security-Policy بيرفض الـinline scripts.
 *
 * مفيش اختيار محفوظ؟ الوضع بييجي من نظام التشغيل، والمتجر بيفضل على ثيمه
 * الافتراضي لو وضعه هو نفس وضع النظام. أول ما الزائر يختار بنفسه، الاختيار
 * بيتحفظ وبيكسب النظام من بعدها.
 */
try {
    var root = document.documentElement;
    // ?theme= معناه معاينة صريحة من الأدمن، فمفيش حاجة تتغيّر فوقها.
    var preview = new URLSearchParams(window.location.search).get('theme');

    var known = ['classic', 'premium', 'bright', 'neon'];
    var darkThemes = ['premium', 'neon'];
    var saved = localStorage.getItem('tu.theme');

    if (preview) {
        // معاينة: سيب data-theme اللي جاي من السيرفر.
    } else if (known.indexOf(saved) !== -1) {
        root.dataset.theme = saved;
    } else if (window.matchMedia) {
        // الوضع من نظام التشغيل، والثيم اللي بيختاره هو آخر ثيم في نفس العيلة.
        var wantsDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
        var current = root.dataset.theme;
        var currentIsDark = darkThemes.indexOf(current) !== -1;
        var pick = wantsDark
            ? (root.dataset.themeDark || 'premium')
            : (root.dataset.themeLight || 'classic');

        if (wantsDark !== currentIsDark) {
            root.dataset.theme = pick;
        }
    }
} catch (e) {
    // التخزين مقفول: ثيم السيرفر هو اللي بيقف.
}
