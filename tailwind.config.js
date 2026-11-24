import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.vue',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Inter', ...defaultTheme.fontFamily.sans],
                display: ['"Plus Jakarta Sans"', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                canvas: '#FAF9F6',
                pine: {
                    DEFAULT: '#14532D',
                    hover: '#166534',
                },
            },
            boxShadow: {
                soft: '0 20px 50px rgba(28, 25, 23, 0.07)',
                '2xs': '0 1px 2px rgba(28, 25, 23, 0.05)',
            },
        },
    },

    plugins: [forms],
};
