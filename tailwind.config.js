import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './config/learning.php',
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.jsx',
    ],

    theme: {
        extend: {
            colors: {
                bone: '#F8EDE2',
                gold: '#D2A85C',
                beige: '#D5C1B6',
                teal: {
                    50: '#EEF6F2',
                    100: '#DEEEE7',
                    200: '#D7E9E1',
                    300: '#A1C7BA',
                    600: '#1B6E65',
                    700: '#16665F',
                    800: '#124F48',
                    900: '#103E38',
                    950: '#0D302C',
                },
                slate: {
                    50: '#FCF7F2',
                    100: '#F3E8DF',
                    200: '#E6D8CE',
                    300: '#C7B4A8',
                    400: '#75645B',
                    500: '#66544B',
                    600: '#56463F',
                    700: '#463832',
                    800: '#372B26',
                    900: '#2C221E',
                },
            },
            fontFamily: {
                sans: ['Plus Jakarta Sans', ...defaultTheme.fontFamily.sans],
            },
        },
    },

    plugins: [forms],
};
