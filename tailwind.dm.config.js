import forms from '@tailwindcss/forms';

/**
 * Tailwind config for the Digital Marketing module only (resources/css/dm.css loads it with @config).
 * Same settings as the standalone build, so it looks identical and the main site's CSS is untouched.
 */
export default {
    content: [
        './resources/views/components/passcode-boxes.blade.php',
        './resources/views/dm/**/*.blade.php',
        './resources/views/components/dm/**/*.blade.php',
        './app/Digital/**/*.php',
        './resources/js/dm.js',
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
