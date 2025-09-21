/** @type {import('tailwindcss').Config} */
export default {
  content: [
    './resources/**/*.{vue,js,ts,jsx,tsx}',
    './resources/views/**/*.blade.php'
  ],
  theme: {
    extend: {
      colors: {
        primary: {
          50: '#f0f9ff',
          100: '#e0f2fe',
          200: '#bae6fd',
          300: '#7dd3fc',
          400: '#38bdf8',
          500: '#0ea5e9',
          600: '#0284c7',
          700: '#0369a1',
          800: '#075985',
          900: '#0c4a6e',
          950: '#082f49'
        },
        secondary: {
          50: '#fdf2f8',
          100: '#fce7f3',
          200: '#fbcfe8',
          300: '#f9a8d4',
          400: '#f472b6',
          500: '#ec4899',
          600: '#db2777',
          700: '#be185d',
          800: '#9d174d',
          900: '#831843',
          950: '#500724'
        },
        neutral: {
          50: '#fafafa',
          100: '#f5f5f5',
          200: '#e5e5e5',
          300: '#d4d4d4',
          400: '#a3a3a3',
          500: '#737373',
          600: '#525252',
          700: '#404040',
          800: '#262626',
          900: '#171717',
          950: '#0a0a0a'
        }
      },
      fontFamily: {
        sans: ['Inter', 'system-ui', 'sans-serif'],
        heading: ['Poppins', 'sans-serif']
      },
      spacing: {
        '18': '4.5rem',
        '88': '22rem',
        '112': '28rem',
        '128': '32rem'
      },
      maxWidth: {
        '8xl': '88rem',
        '9xl': '96rem'
      },
      animation: {
        'fade-in': 'fadeIn 0.3s ease-in-out',
        'slide-up': 'slideUp 0.3s ease-out',
        'slide-down': 'slideDown 0.3s ease-out',
        'scale-in': 'scaleIn 0.2s ease-out',
        'pulse-gentle': 'pulseGentle 2s infinite'
      },
      keyframes: {
        fadeIn: {
          '0%': { opacity: '0' },
          '100%': { opacity: '1' }
        },
        slideUp: {
          '0%': { transform: 'translateY(10px)', opacity: '0' },
          '100%': { transform: 'translateY(0)', opacity: '1' }
        },
        slideDown: {
          '0%': { transform: 'translateY(-10px)', opacity: '0' },
          '100%': { transform: 'translateY(0)', opacity: '1' }
        },
        scaleIn: {
          '0%': { transform: 'scale(0.95)', opacity: '0' },
          '100%': { transform: 'scale(1)', opacity: '1' }
        },
        pulseGentle: {
          '0%, 100%': { opacity: '1' },
          '50%': { opacity: '0.8' }
        }
      },
      boxShadow: {
        'soft': '0 2px 15px -3px rgba(0, 0, 0, 0.07), 0 10px 20px -2px rgba(0, 0, 0, 0.04)',
        'medium': '0 4px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 20px -5px rgba(0, 0, 0, 0.04)',
        'strong': '0 10px 40px -10px rgba(0, 0, 0, 0.15), 0 4px 25px -5px rgba(0, 0, 0, 0.1)'
      },
      // Accessibility enhancements
      screens: {
        'xs': '475px',
        'sm': '640px',
        'md': '768px',
        'lg': '1024px',
        'xl': '1280px',
        '2xl': '1536px',
        // Accessibility-specific breakpoints
        'motion-safe': { 'raw': '(prefers-reduced-motion: no-preference)' },
        'motion-reduce': { 'raw': '(prefers-reduced-motion: reduce)' },
        'contrast-more': { 'raw': '(prefers-contrast: more)' },
        'contrast-less': { 'raw': '(prefers-contrast: less)' }
      },
      // Minimum touch target sizes
      minHeight: {
        'touch': '44px'
      },
      minWidth: {
        'touch': '44px'
      },
      // Focus ring utilities
      ringWidth: {
        'focus': '2px'
      },
      ringOffsetWidth: {
        'focus': '2px'
      }
    }
  },
  plugins: [
    require('@tailwindcss/forms'),
    require('@tailwindcss/typography'),
    require('@tailwindcss/aspect-ratio'),
    // Custom accessibility plugin
    function({ addUtilities, addComponents, theme }) {
      // Screen reader only utility
      addUtilities({
        '.sr-only': {
          position: 'absolute',
          width: '1px',
          height: '1px',
          padding: '0',
          margin: '-1px',
          overflow: 'hidden',
          clip: 'rect(0, 0, 0, 0)',
          whiteSpace: 'nowrap',
          border: '0'
        },
        '.not-sr-only': {
          position: 'static',
          width: 'auto',
          height: 'auto',
          padding: '0',
          margin: '0',
          overflow: 'visible',
          clip: 'auto',
          whiteSpace: 'normal'
        },
        // Skip links
        '.skip-link': {
          position: 'absolute',
          top: '-40px',
          left: '6px',
          zIndex: '50',
          backgroundColor: theme('colors.primary.600'),
          color: theme('colors.white'),
          padding: theme('spacing.4'),
          borderRadius: theme('borderRadius.md'),
          fontSize: theme('fontSize.sm'),
          fontWeight: theme('fontWeight.medium'),
          textDecoration: 'none',
          transition: 'all 200ms',
          '&:focus': {
            top: '6px'
          }
        },
        // High contrast mode support
        '@media (prefers-contrast: high)': {
          '.btn, .form-input, .card': {
            borderWidth: '2px'
          }
        },
        // Reduced motion support
        '@media (prefers-reduced-motion: reduce)': {
          '*': {
            animationDuration: '0.01ms !important',
            animationIterationCount: '1 !important',
            transitionDuration: '0.01ms !important'
          }
        }
      })

      // Accessible components
      addComponents({
        '.form-label': {
          display: 'block',
          fontSize: theme('fontSize.sm'),
          fontWeight: theme('fontWeight.medium'),
          color: theme('colors.neutral.700'),
          marginBottom: theme('spacing.2')
        },
        '.form-input': {
          display: 'block',
          width: '100%',
          minHeight: '44px',
          padding: `${theme('spacing.3')} ${theme('spacing.4')}`,
          fontSize: theme('fontSize.base'),
          lineHeight: theme('lineHeight.6'),
          color: theme('colors.neutral.900'),
          backgroundColor: theme('colors.white'),
          border: `1px solid ${theme('colors.neutral.300')}`,
          borderRadius: theme('borderRadius.md'),
          boxShadow: theme('boxShadow.sm'),
          transition: 'border-color 150ms ease-in-out, box-shadow 150ms ease-in-out',
          '&:focus': {
            outline: 'none',
            borderColor: theme('colors.primary.500'),
            boxShadow: `0 0 0 3px ${theme('colors.primary.500')}20`
          },
          '&:disabled': {
            backgroundColor: theme('colors.neutral.50'),
            color: theme('colors.neutral.500'),
            cursor: 'not-allowed'
          },
          '&[aria-invalid="true"]': {
            borderColor: theme('colors.red.500'),
            '&:focus': {
              borderColor: theme('colors.red.500'),
              boxShadow: `0 0 0 3px ${theme('colors.red.500')}20`
            }
          }
        },
        '.form-error': {
          marginTop: theme('spacing.1'),
          fontSize: theme('fontSize.sm'),
          color: theme('colors.red.600')
        },
        '.form-help': {
          marginTop: theme('spacing.1'),
          fontSize: theme('fontSize.sm'),
          color: theme('colors.neutral.600')
        },
        '.btn': {
          display: 'inline-flex',
          alignItems: 'center',
          justifyContent: 'center',
          minHeight: '44px',
          padding: `${theme('spacing.2')} ${theme('spacing.4')}`,
          fontSize: theme('fontSize.sm'),
          fontWeight: theme('fontWeight.medium'),
          lineHeight: theme('lineHeight.5'),
          borderRadius: theme('borderRadius.md'),
          border: '1px solid transparent',
          cursor: 'pointer',
          transition: 'all 150ms ease-in-out',
          '&:focus': {
            outline: 'none',
            boxShadow: `0 0 0 3px ${theme('colors.primary.500')}40`
          },
          '&:disabled': {
            opacity: '0.6',
            cursor: 'not-allowed'
          }
        },
        '.btn-primary': {
          backgroundColor: theme('colors.primary.600'),
          borderColor: theme('colors.primary.600'),
          color: theme('colors.white'),
          '&:hover:not(:disabled)': {
            backgroundColor: theme('colors.primary.700'),
            borderColor: theme('colors.primary.700')
          }
        },
        '.btn-secondary': {
          backgroundColor: theme('colors.neutral.600'),
          borderColor: theme('colors.neutral.600'),
          color: theme('colors.white'),
          '&:hover:not(:disabled)': {
            backgroundColor: theme('colors.neutral.700'),
            borderColor: theme('colors.neutral.700')
          }
        },
        '.btn-lg': {
          padding: `${theme('spacing.3')} ${theme('spacing.6')}`,
          fontSize: theme('fontSize.base')
        }
      })
    }
  ]
}