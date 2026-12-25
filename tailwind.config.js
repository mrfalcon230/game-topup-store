import defaultTheme from 'tailwindcss/defaultTheme';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './resources/**/*.blade.php',
        './resources/**/*.js',
        './app/**/*.php',
    ],
    theme: {
        extend: {
            fontFamily: {
                sans: ['"Noto Kufi Arabic"', '"IBM Plex Sans Arabic"', ...defaultTheme.fontFamily.sans],
                latin: ['"IBM Plex Sans Arabic"', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                // Neutrals. 500/700/900 are the values the storefront shipped
                // with; the rest of the ramp is filled around them so every
                // step of the skill's neutral scale exists as a token.
                ink: {
                    50: '#f6f7f9',
                    100: '#eceef2',
                    200: '#dde1e8',
                    300: '#c3c9d4',
                    400: '#8d97a7',
                    500: '#5b6472',
                    600: '#464f5c',
                    700: '#333b47',
                    800: '#222932',
                    900: '#141a22',
                    950: '#0b0f15',
                },
                // The storefront identity: one deep green accent, extended to a
                // full 50-950 scale (see docs/design/GAP-ANALYSIS.md).
                // The green is an accent, not a surface. 700 is the brand's
                // original #14532D; 600 is the one the buttons use, one step
                // cleaner so a CTA reads as a pulse on a neutral page instead
                // of a dark block.
                brand: {
                    50: '#EDF6F1',
                    100: '#D6EADD',
                    200: '#AFD5BF',
                    300: '#7FB89A',
                    400: '#4F9673',
                    500: '#3C9163',
                    600: '#2E7D51',
                    700: '#14532D',
                    800: '#0F3D22',
                    900: '#0A2A17',
                    950: '#061A0E',
                },
                success: { 50: '#E7F8F0', 500: '#12B76A', 600: '#0E9A58' },
                warning: { 50: '#FEF4E6', 500: '#F5A524', 600: '#D98A12' },
                danger: { 50: '#FDECEC', 500: '#E5484D', 600: '#C7353A' },
            },
            fontSize: {
                display: ['32px', { lineHeight: '38px', fontWeight: '700' }],
                h1: ['24px', { lineHeight: '30px', fontWeight: '700' }],
                h2: ['20px', { lineHeight: '26px', fontWeight: '600' }],
                h3: ['17px', { lineHeight: '26px', fontWeight: '600' }],
                price: ['18px', { lineHeight: '22px', fontWeight: '700' }],
                'price-lg': ['24px', { lineHeight: '28px', fontWeight: '700' }],
                body: ['16px', { lineHeight: '24px' }],
                'body-sm': ['14px', { lineHeight: '20px' }],
                label: ['13px', { lineHeight: '18px', fontWeight: '600', letterSpacing: '0.2px' }],
                caption: ['12px', { lineHeight: '18px', fontWeight: '500' }],
                metric: ['30px', { lineHeight: '34px', fontWeight: '700', letterSpacing: '-0.5px' }],
            },
            spacing: { 1: '4px', 2: '8px', 3: '12px', 4: '16px', 5: '20px', 6: '24px', 8: '32px', 10: '40px', 12: '48px', 16: '64px' },
            // Three depths, not one shadow on everything: a flat card, a
            // raised card, and something floating over the page.
            boxShadow: {
                100: '0 1px 2px rgba(16,24,40,.05)',
                200: '0 4px 12px -2px rgba(16,24,40,.08), 0 2px 4px -2px rgba(16,24,40,.06)',
                300: '0 16px 40px -12px rgba(16,24,40,.18)',
                400: '0 24px 56px -16px rgba(16,24,40,.22)',
                500: '0 32px 64px -20px rgba(16,24,40,.26)',
            },
            borderRadius: {
                sm: '6px',
                DEFAULT: '8px',
                md: '10px',
                lg: '14px',
                xl: '18px',
                '2xl': '22px',
            },
            transitionDuration: { hover: '120ms', press: '90ms', sheet: '200ms' },
            transitionTimingFunction: { sheet: 'cubic-bezier(.2,0,0,1)' },
        },
    },
    plugins: [],
};
