const colors = require('tailwindcss/colors');

// Runtime RGB values come from the selected Nodexa theme. Keep Pterodactyl defaults for Classic.
const panelColor = (token, fallback) => ({ opacityValue = 1 } = {}) =>
    `rgb(var(--nodexa-react-${token}, ${fallback}) / ${opacityValue})`;

const gray = {
    50: panelColor('neutral-50', '245 247 250'),
    100: panelColor('neutral-100', '229 232 235'),
    200: panelColor('neutral-200', '202 209 216'),
    300: panelColor('neutral-300', '154 166 177'),
    400: panelColor('neutral-400', '123 136 147'),
    500: panelColor('neutral-500', '96 110 123'),
    600: panelColor('neutral-600', '81 95 108'),
    700: panelColor('neutral-700', '63 77 90'),
    800: panelColor('neutral-800', '51 64 77'),
    900: panelColor('neutral-900', '31 41 51'),
};

const blue = {
    ...colors.blue,
    50: panelColor('on-accent', '239 246 255'),
    300: panelColor('accent-soft', '147 197 253'),
    400: panelColor('accent-soft', '96 165 250'),
    500: panelColor('accent-hover', '59 130 246'),
    600: panelColor('accent', '37 99 235'),
    700: panelColor('accent-dark', '29 78 216'),
};

module.exports = {
    content: [
        './resources/scripts/**/*.{js,ts,tsx}',
    ],
    theme: {
        extend: {
            fontFamily: {
                header: ['"IBM Plex Sans"', '"Roboto"', 'system-ui', 'sans-serif'],
            },
            colors: {
                black: '#131a20',
                // "primary" and "neutral" are deprecated, prefer the use of "blue" and "gray"
                // in new code.
                primary: blue,
                blue,
                gray: gray,
                neutral: gray,
                cyan: colors.cyan,
            },
            fontSize: {
                '2xs': '0.625rem',
            },
            transitionDuration: {
                250: '250ms',
            },
            borderColor: theme => ({
                default: theme('colors.neutral.400', 'currentColor'),
            }),
        },
    },
    plugins: [
        require('@tailwindcss/line-clamp'),
        require('@tailwindcss/forms')({
            strategy: 'class',
        }),
    ]
};
