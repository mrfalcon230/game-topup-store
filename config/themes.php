<?php

/*
|--------------------------------------------------------------------------
| ثيمات المتجر
|--------------------------------------------------------------------------
|
| كل ثيم = ملف توكنز في resources/css/themes/<key>.css. المفاتيح هنا هي نفس
| قيم data-theme، والـ swatches دي للعرض في لوحة الأدمن بس (مش مصدر ألوان:
| المصدر هو ملف الـCSS). أي ثيم جديد بيتضاف هنا وفي ملف توكنز، ومحتاجش
| أي تعديل في Blade أو layout.
|
*/
return [
    'available' => [
        'classic' => [
            'family' => 'classic',
            'mode' => 'light',
            'swatches' => ['#FAFAFA', '#FFFFFF', '#14532D', '#0B0F0D'],
        ],
        'premium' => [
            'family' => 'classic',
            'mode' => 'dark',
            'swatches' => ['#0B0C0F', '#171A21', '#7C5CFF', '#F4F6F9'],
        ],
        'bright' => [
            'family' => 'bright',
            'mode' => 'light',
            'swatches' => ['#EDF1FA', '#FFFFFF', '#1D4ED8', '#0E1424'],
        ],
        'neon' => [
            'family' => 'bright',
            'mode' => 'dark',
            'swatches' => ['#05070B', '#0D141D', '#B6FF3B', '#ECFFF0'],
        ],
    ],

    'default' => 'classic',
];
