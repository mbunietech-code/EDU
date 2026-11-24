import forms from '@tailwindcss/forms';

/**
 * Tailwind config for the HR module only (resources/css/hr.css loads it with @config).
 * Same settings as the standalone HR build, so HR looks identical and the main site's CSS is untouched.
 */
export default {
    content: [
        './resources/views/components/passcode-boxes.blade.php',
        './resources/views/hr/**/*.blade.php',
        './resources/views/components/hr/**/*.blade.php',
        './app/Hr/**/*.php',
        './resources/js/hr.js',
    ],
    theme: {
        extend: {
            fontFamily: {
                sans: ['Inter', 'ui-sans-serif', 'system-ui', 'Segoe UI', 'Roboto', 'sans-serif'],
            },
        },
    },
    plugins: [forms],
};
