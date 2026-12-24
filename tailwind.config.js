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
                brand: {
                    50: '#eef4ff',
                    100: '#dbe7ff',
                    500: '#3b6fe0',
                    600: '#2f5cc4',
                    700: '#264aa0',
                },
            },
        },
    },
    plugins: [],
};
