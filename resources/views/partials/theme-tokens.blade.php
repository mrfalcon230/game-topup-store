{{--
    نقطة وصل الثيمات.

    الثيم الافتراضي بيتحمّل من resources/css/themes/<name>.css عن طريق @import في
    app.css، فالملف الوحيد اللي بيتحكم في الشكل هو ملف التوكنز. أي إضافة
    عايزة تضيف توكن أو تغيّر واحد بتعمل واحد من التلاتة:

    1) تدفع <style> على stack اسمه theme-tokens (أبسط طريقة، وبتحتاج Blade بس).
    2) تسجّل filter باسم theme.tokens وترجّع CSS نص، وبيتطبع هنا.
    3) تضيف ثيم كامل: ملف في resources/css/themes/<name>.css + سطر في config/themes.php
       + سطر @import في resources/css/app.css (الملفات دي بتتجمع مع الـbuild).

    التلاتة بيتنفذوا بعد ملف الثيم، فاللي بيتكتب فيهم بيكسب. لو مفيش إضافة
    مسجّلة، الصفحة بتطلع زي ما هي بالظبط.
--}}
@stack('theme-tokens')
@if (function_exists('apply_filters'))
    {!! apply_filters('theme.tokens', '') !!}
@endif
{!! app(\App\Addons\AddonManager::class)->apply('theme.tokens', '') !!}
