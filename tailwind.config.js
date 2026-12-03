import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    // No web fonts: the default sans stack is the device's system font, which
    // costs no request on slow connections.
    theme: {
        extend: {},
    },

    plugins: [forms],
};
