/**
 * Booking Application Entry Point
 *
 * This is the main entry point for the customer-facing booking application.
 * It bootstraps the Vue.js application with all necessary plugins and configurations.
 */

import { createApp } from 'vue'
import { createPinia } from 'pinia'
import router from './router'
import App from './App.vue'

// Import global styles
import '../css/app.css'

// Create Vue application
const app = createApp(App)

// Install Pinia for state management
const pinia = createPinia()
app.use(pinia)

// Install Vue Router
app.use(router)

// Global properties and configurations
app.config.globalProperties.$appName = 'Firmafrisør Booking'
app.config.globalProperties.$version = '1.0.0'

// Global error handler for production
app.config.errorHandler = (error: Error, vm, info: string) => {
  console.error('Application Error:', error)

  // Report to monitoring service in production
  if (import.meta.env.PROD && typeof window !== 'undefined') {
    // Send to error tracking service
    if ((window as any).Sentry) {
      (window as any).Sentry.captureException(error, {
        contexts: {
          vue: {
            componentName: vm?.$options.name || 'Unknown',
            errorInfo: info
          }
        }
      })
    }

    // Send to custom error endpoint
    fetch('/api/errors/client', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest'
      },
      body: JSON.stringify({
        message: error.message,
        stack: error.stack,
        component_info: info,
        url: window.location.href,
        user_agent: navigator.userAgent,
        timestamp: new Date().toISOString()
      })
    }).catch(() => {
      // Silently fail if error reporting fails
    })
  }
}

// Development-only configurations
if (import.meta.env.DEV) {
  app.config.devtools = true

  // Add debug information to window
  ;(window as any).__VUE_BOOKING_APP__ = app
  ;(window as any).__ROUTER__ = router
  ;(window as any).__PINIA__ = pinia

  console.log('🚀 Firmafrisør Booking App initialized in development mode')
}

// Production optimizations
if (import.meta.env.PROD) {
  // Remove console logs in production
  console.log = () => {}
  console.warn = () => {}
  console.info = () => {}
}

// Performance monitoring
if (typeof window !== 'undefined') {
  // Web Vitals monitoring
  import('web-vitals').then(({ getCLS, getFID, getFCP, getLCP, getTTFB }) => {
    const vitalsCallback = (metric: any) => {
      // Send metrics to analytics service
      if (typeof gtag !== 'undefined') {
        gtag('event', metric.name, {
          value: Math.round(metric.name === 'CLS' ? metric.value * 1000 : metric.value),
          event_category: 'Web Vitals',
          event_label: metric.id,
          non_interaction: true
        })
      }

      // Log in development
      if (import.meta.env.DEV) {
        console.log('Web Vital:', metric)
      }
    }

    getCLS(vitalsCallback)
    getFID(vitalsCallback)
    getFCP(vitalsCallback)
    getLCP(vitalsCallback)
    getTTFB(vitalsCallback)
  }).catch(() => {
    // Ignore if web-vitals is not available
  })

  // Basic performance monitoring
  window.addEventListener('load', () => {
    const navigationEntry = performance.getEntriesByType('navigation')[0] as PerformanceNavigationTiming

    if (navigationEntry) {
      const metrics = {
        domContentLoaded: navigationEntry.domContentLoadedEventEnd - navigationEntry.domContentLoadedEventStart,
        loadComplete: navigationEntry.loadEventEnd - navigationEntry.loadEventStart,
        totalLoadTime: navigationEntry.loadEventEnd - navigationEntry.fetchStart
      }

      // Send to analytics
      if (typeof gtag !== 'undefined') {
        gtag('event', 'page_load_time', {
          value: metrics.totalLoadTime,
          event_category: 'Performance'
        })
      }

      // Log in development
      if (import.meta.env.DEV) {
        console.log('Performance Metrics:', metrics)
      }
    }
  })
}

// Accessibility enhancements
if (typeof window !== 'undefined') {
  // Focus-visible polyfill for better keyboard navigation
  import('focus-visible').catch(() => {
    // Ignore if not available
  })

  // Announce app ready to screen readers
  window.addEventListener('load', () => {
    const announcement = document.createElement('div')
    announcement.setAttribute('aria-live', 'polite')
    announcement.setAttribute('aria-atomic', 'true')
    announcement.className = 'sr-only'
    announcement.textContent = 'Booking system er klar til brug'

    document.body.appendChild(announcement)

    setTimeout(() => {
      document.body.removeChild(announcement)
    }, 2000)
  })

  // Handle reduced motion preferences
  const mediaQuery = window.matchMedia('(prefers-reduced-motion: reduce)')
  function handleReducedMotion(mq: MediaQueryList) {
    if (mq.matches) {
      document.documentElement.classList.add('reduce-motion')
    } else {
      document.documentElement.classList.remove('reduce-motion')
    }
  }

  handleReducedMotion(mediaQuery)
  mediaQuery.addListener(handleReducedMotion)
}

// Service Worker registration for offline support
if ('serviceWorker' in navigator && import.meta.env.PROD) {
  window.addEventListener('load', () => {
    navigator.serviceWorker.register('/sw.js', {
      scope: '/'
    })
    .then((registration) => {
      console.log('Service Worker registered:', registration.scope)

      // Handle updates
      registration.addEventListener('updatefound', () => {
        const newWorker = registration.installing
        if (newWorker) {
          newWorker.addEventListener('statechange', () => {
            if (newWorker.state === 'installed' && navigator.serviceWorker.controller) {
              // New content is available, notify user
              const event = new CustomEvent('sw-update-available')
              window.dispatchEvent(event)
            }
          })
        }
      })
    })
    .catch((error) => {
      console.log('Service Worker registration failed:', error)
    })
  })

  // Handle service worker messages
  navigator.serviceWorker.addEventListener('message', (event) => {
    if (event.data && event.data.type === 'CACHE_UPDATED') {
      // Notify about offline content updates
      const notification = new CustomEvent('sw-cache-updated')
      window.dispatchEvent(notification)
    }
  })
}

// Initialize application
try {
  app.mount('#app')

  // Track successful app initialization
  if (typeof gtag !== 'undefined') {
    gtag('event', 'app_initialized', {
      event_category: 'Application',
      event_label: 'Booking System'
    })
  }
} catch (error) {
  console.error('Failed to mount Vue application:', error)

  // Show fallback error message
  const appElement = document.getElementById('app')
  if (appElement) {
    appElement.innerHTML = `
      <div style="padding: 2rem; text-align: center; font-family: system-ui, sans-serif;">
        <h1 style="color: #dc2626; margin-bottom: 1rem;">System fejl</h1>
        <p style="color: #6b7280; margin-bottom: 2rem;">
          Der opstod en fejl under indlæsning af booking systemet.
          Prøv venligst at genindlæse siden.
        </p>
        <button
          onclick="window.location.reload()"
          style="background: #2563eb; color: white; padding: 0.75rem 1.5rem; border: none; border-radius: 0.5rem; cursor: pointer; font-size: 1rem;"
        >
          Genindlæs siden
        </button>
      </div>
    `
  }
}