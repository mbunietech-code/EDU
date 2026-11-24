import forms from '@tailwindcss/forms';

/**
 * Tailwind config for the Finance module only (resources/css/fin.css loads it with @config).
 * Same settings as the standalone build, so it looks identical and the main site's CSS is untouched.
 */
export default {
    content: [
        './resources/views/components/passcode-boxes.blade.php',
        './resources/views/finance/**/*.blade.php',
        './resources/views/components/fin/**/*.blade.php',
        './app/Finance/**/*.php',
        './resources/js/fin.js',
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
