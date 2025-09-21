import { createApp } from 'vue'
import { createPinia } from 'pinia'
import router from './router'
import App from './App.vue'

// Import global styles
import '../css/app.css'

// Create Vue app
const app = createApp(App)

// Install plugins
app.use(createPinia())
app.use(router)

// Global error handler
app.config.errorHandler = (error, vm, info) => {
  console.error('Global error:', error)
  console.error('Component:', vm)
  console.error('Error info:', info)

  // Report to error tracking service (if implemented)
  if (typeof window !== 'undefined' && (window as any).Sentry) {
    (window as any).Sentry.captureException(error, {
      contexts: {
        vue: {
          componentName: vm?.$options.name || 'Unknown',
          errorInfo: info
        }
      }
    })
  }
}

// Performance monitoring
if (typeof window !== 'undefined') {
  // Core Web Vitals
  import('web-vitals').then(({ getCLS, getFID, getFCP, getLCP, getTTFB }) => {
    getCLS(console.log)
    getFID(console.log)
    getFCP(console.log)
    getLCP(console.log)
    getTTFB(console.log)
  }).catch(() => {
    // Ignore if web-vitals is not available
  })
}

// Accessibility improvements
if (typeof window !== 'undefined') {
  // Add focus-visible polyfill for better keyboard navigation
  import('focus-visible').catch(() => {
    // Ignore if focus-visible is not available
  })

  // Announce app initialization to screen readers
  window.addEventListener('load', () => {
    const announcement = document.createElement('div')
    announcement.setAttribute('aria-live', 'polite')
    announcement.setAttribute('aria-atomic', 'true')
    announcement.className = 'sr-only'
    announcement.textContent = 'Booking system indlæst og klar til brug'

    document.body.appendChild(announcement)

    setTimeout(() => {
      document.body.removeChild(announcement)
    }, 2000)
  })

  // Handle reduced motion preferences
  const mediaQuery = window.matchMedia('(prefers-reduced-motion: reduce)')
  if (mediaQuery.matches) {
    document.documentElement.classList.add('reduce-motion')
  }

  mediaQuery.addListener((mq) => {
    if (mq.matches) {
      document.documentElement.classList.add('reduce-motion')
    } else {
      document.documentElement.classList.remove('reduce-motion')
    }
  })
}

// Service Worker registration for PWA features
if ('serviceWorker' in navigator && import.meta.env.PROD) {
  window.addEventListener('load', () => {
    navigator.serviceWorker.register('/sw.js')
      .then((registration) => {
        console.log('SW registered: ', registration)
      })
      .catch((registrationError) => {
        console.log('SW registration failed: ', registrationError)
      })
  })
}

// Mount the app
app.mount('#app')

// Development tools
if (import.meta.env.DEV) {
  // Vue DevTools integration
  app.config.devtools = true

  // Add development helpers to window
  ;(window as any).__VUE_APP__ = app
  ;(window as any).__ROUTER__ = router
  ;(window as any).__PINIA__ = app.config.globalProperties.$pinia

  console.log('🚀 Firmafrisør Booking App (Development Mode)')
  console.log('📱 App instance:', app)
  console.log('🗺️  Router:', router)
  console.log('🏪 Store:', app.config.globalProperties.$pinia)
}