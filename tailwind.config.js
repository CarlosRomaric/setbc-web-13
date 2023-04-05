module.exports = {
  plugins: [
    require('@tailwindcss/forms'),
    require('@tailwindcss/typography'),
    require('@tailwindcss/aspect-ratio'),
    require('@tailwindcss/line-clamp')
  ],
  purge: [
    './resources/**/*.blade.php',
    './resources/**/*.js',
    './resources/**/*.vue',
    './vendor/rappasoft/laravel-livewire-tables/resources/views/tailwind/**/*.blade.php',
  ],
  darkMode: false, // or 'media' or 'class'
  theme: {
      extend: {
          colors: {
              customPrimary: {
                  light: '#678635',
                  normal: '#063844',
                  dark: '#063844',
              },
              customSecondary: {
                  light: '#049c0a',
                  normal: '#028207',
                  dark: '#005c04',
              },
          },
          textColor: {
              customPrimary: {
                  'light': '#678635',
                  'normal': '#063844',
                  'dark': '#063844',
              },
              customSecondary: {
                  'light': '#049c0a',
                  'normal': '#028207',
                  'dark': '#005c04',
              },
          },
          ringColor: {
              primary:  {
                  light: '#d55af5',
                  normal: '#4f46e5',
                  dark: '#8902ac',
              },
              secondary: {
                  light: '#eed9bc',
                  normal: '#D9C099',
                  dark: '#b8915b',
              },
          }
      }
  },
  variants: {
    extend: {
        padding: ['hover'],

        backgroundColor: ['active', 'responsive', 'hover', 'focus', 'group-hover', 'focus-within', 'checked'],
        // ...
        borderColor: ['focus-visible', 'first', 'checked', 'focus', 'checked'],
        // ...
        textColor: ['responsive', 'dark', 'group-hover', 'focus-within', 'hover', 'focus'],
        // ...
        textDecoration: ['responsive', 'group-hover', 'focus-within', 'hover', 'focus'],
        // ...
        textOpacity: ['responsive', 'dark', 'group-hover', 'focus-within', 'hover', 'focus'],
        // ...
        animation: ['motion-safe', 'motion-reduce'],
        // ...
        transitionDuration: ['hover', 'focus'],

        ringColor: ['hover', 'active', 'focus'],
    },
  },
}
