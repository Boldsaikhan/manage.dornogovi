import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    darkMode: 'class',

    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.vue',
    ],

    theme: {
        extend: {
            fontFamily: {
                // Албан бичгийн стандартын дагуу бүх текст Arial.
                sans: ['Arial', 'Helvetica', 'Segoe UI', ...defaultTheme.fontFamily.sans],
                serif: ['Arial', 'Helvetica', ...defaultTheme.fontFamily.sans],
            },
            boxShadow: {
                panel: '0 20px 40px -20px rgb(28 85 165 / 0.18)',
                soft: '0 10px 30px -12px rgb(15 23 42 / 0.12)',
            },
            colors: {
                'brand-navy': {
                    50: 'rgb(var(--c-navy-50) / <alpha-value>)',
                    100: 'rgb(var(--c-navy-100) / <alpha-value>)',
                    200: 'rgb(var(--c-navy-200) / <alpha-value>)',
                    300: 'rgb(var(--c-navy-300) / <alpha-value>)',
                    400: 'rgb(var(--c-navy-400) / <alpha-value>)',
                    500: 'rgb(var(--c-navy-500) / <alpha-value>)',
                    600: 'rgb(var(--c-navy-600) / <alpha-value>)',
                    700: 'rgb(var(--c-navy-700) / <alpha-value>)',
                    800: 'rgb(var(--c-navy-800) / <alpha-value>)',
                    900: 'rgb(var(--c-navy-900) / <alpha-value>)',
                    950: 'rgb(var(--c-navy-950) / <alpha-value>)',
                },
                'brand-orange': {
                    50: 'rgb(var(--c-orange-50) / <alpha-value>)',
                    100: 'rgb(var(--c-orange-100) / <alpha-value>)',
                    300: 'rgb(var(--c-orange-300) / <alpha-value>)',
                    500: 'rgb(var(--c-orange-500) / <alpha-value>)',
                    600: 'rgb(var(--c-orange-600) / <alpha-value>)',
                    700: 'rgb(var(--c-orange-700) / <alpha-value>)',
                },
            },
        },
    },

    plugins: [forms],
};
