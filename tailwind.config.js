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
                sans: ['"Noto Kufi Arabic"', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                ink: {
                    50: '#f6f7f9',
                    100: '#eceef2',
                    500: '#5b6472',
                    700: '#333b47',
                    900: '#141a22',
                },
                // One accent across the site: the deep green the storefront uses.
                brand: {
                    50: '#EEF6F1',
                    100: '#DCEFE4',
                    500: '#14532D',
                    600: '#0F3D22',
                    700: '#0B2E19',
                },
            },
        },
    },
    plugins: [],
};
