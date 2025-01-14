import flowbite_plugin from 'flowbite/plugin';

/** @type {import('tailwindcss').Config} */
export default {
    darkMode: 'class',
    content: [
        './resources/**/*.{blade.php,js,vue}',
        './node_modules/flowbite/**/*.{js,jsx,ts,tsx}',
        './node_modules/flowbite-vue/**/*.{js,jsx,ts,tsx}',
    ],
    theme: {
        extend: {},
        colors: {
            'greenp1': '#31C48D',
            'bluep': '#3F83F8',
            'greenp2': '#B0F2C2',

            // Bootstrap colors
            'bs-primary': '#26ABD7',
            'bs-blue': '#2563EB',
            'bs-title-blue': '#3090C0',
            'bs-gray': '#C0C0C0',
            'bs-secondary': '#99DDFF',
            'bs-success': '#198754',
            'bs-danger': '#DC3545',
            'bs-warning': '#F8BA00',
            'bs-primary-hover': '#0B92BE',
            'bs-blue-hover': '#194EC0',
            'bs-success-hover': '#096339',
            'bs-danger-hover': '#B30A0A',
            'bs-warning-hover': '#EEB302',
            'bs-info-hover': '#0A58CA',
        }
    },
    plugins: [
        flowbite_plugin
    ],
}
