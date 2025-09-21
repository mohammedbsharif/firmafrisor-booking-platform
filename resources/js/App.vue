<template>
  <div
    id="app"
    :class="appClasses"
  >
    <!-- Global Loading Overlay -->
    <Transition name="fade">
      <div
        v-if="isGlobalLoading"
        class="global-loading"
        role="dialog"
        aria-modal="true"
        aria-labelledby="loading-title"
        aria-describedby="loading-description"
      >
        <div class="loading-content">
          <LoadingSpinner
            size="xl"
            color="white"
          />
          <h2
            id="loading-title"
            class="loading-title"
          >
            Indlæser...
          </h2>
          <p
            id="loading-description"
            class="loading-description"
          >
            Vent venligst mens systemet indlæses
          </p>
        </div>
      </div>
    </Transition>

    <!-- Global Error Boundary -->
    <ErrorBoundary>
      <!-- Router View -->
      <RouterView
        v-slot="{ Component, route }"
        class="router-view"
      >
        <Transition
          name="page"
          mode="out-in"
          appear
        >
          <component
            :is="Component"
            :key="route.fullPath"
          />
        </Transition>
      </RouterView>
    </ErrorBoundary>

    <!-- Global Notifications -->
    <NotificationCenter />

    <!-- Cookie Consent (if required) -->
    <CookieConsent
      v-if="showCookieConsent"
      @accept="handleCookieAccept"
      @decline="handleCookieDecline"
    />

    <!-- Accessibility Announcements -->
    <div
      id="a11y-announcements"
      aria-live="polite"
      aria-atomic="true"
      class="sr-only"
    />
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useBookingStore } from '@/stores/booking'
import { useAuthStore } from '@/stores/auth'
import LoadingSpinner from '@/components/base/LoadingSpinner.vue'
import ErrorBoundary from '@/components/base/ErrorBoundary.vue'
import NotificationCenter from '@/components/base/NotificationCenter.vue'
import CookieConsent from '@/components/base/CookieConsent.vue'

const router = useRouter()
const route = useRoute()
const bookingStore = useBookingStore()
const authStore = useAuthStore()

// Component state
const isGlobalLoading = ref(false)
const showCookieConsent = ref(false)

// Computed properties
const appClasses = computed(() => [
  'min-h-screen',
  'bg-neutral-50',
  {
    'loading': isGlobalLoading.value,
    'high-contrast': isHighContrast.value,
    'reduced-motion': isReducedMotion.value,
    'dark-mode': isDarkMode.value
  }
])

const isHighContrast = computed(() => {
  return window.matchMedia('(prefers-contrast: high)').matches
})

const isReducedMotion = computed(() => {
  return window.matchMedia('(prefers-reduced-motion: reduce)').matches
})

const isDarkMode = computed(() => {
  return window.matchMedia('(prefers-color-scheme: dark)').matches
})

// Methods
function handleCookieAccept() {
  localStorage.setItem('cookie-consent', 'accepted')
  showCookieConsent.value = false

  // Enable analytics and other tracking
  initializeAnalytics()
}

function handleCookieDecline() {
  localStorage.setItem('cookie-consent', 'declined')
  showCookieConsent.value = false

  // Disable non-essential cookies
  disableNonEssentialCookies()
}

function initializeAnalytics() {
  // Initialize Google Analytics or other tracking
  if (typeof gtag !== 'undefined') {
    gtag('consent', 'update', {
      'analytics_storage': 'granted',
      'ad_storage': 'granted'
    })
  }
}

function disableNonEssentialCookies() {
  // Ensure only essential cookies are used
  if (typeof gtag !== 'undefined') {
    gtag('consent', 'update', {
      'analytics_storage': 'denied',
      'ad_storage': 'denied'
    })
  }
}

function checkCookieConsent() {
  const consent = localStorage.getItem('cookie-consent')
  if (!consent) {
    showCookieConsent.value = true
  } else if (consent === 'accepted') {
    initializeAnalytics()
  }
}

// Performance monitoring
function reportWebVitals() {
  if ('web-vitals' in window) {
    // Web Vitals are already loaded in main.ts
    return
  }

  // Fallback performance monitoring
  if ('performance' in window) {
    window.addEventListener('load', () => {
      const navigationEntry = performance.getEntriesByType('navigation')[0] as PerformanceNavigationTiming

      if (navigationEntry) {
        console.log('Performance metrics:', {
          domContentLoaded: navigationEntry.domContentLoadedEventEnd - navigationEntry.domContentLoadedEventStart,
          loadComplete: navigationEntry.loadEventEnd - navigationEntry.loadEventStart,
          firstPaint: performance.getEntriesByName('first-paint')[0]?.startTime,
          firstContentfulPaint: performance.getEntriesByName('first-contentful-paint')[0]?.startTime
        })
      }
    })
  }
}

// Error handling
function handleGlobalError(error: Error, errorInfo?: any) {
  console.error('Global application error:', error, errorInfo)

  // Report to error tracking service
  if (typeof window !== 'undefined' && (window as any).Sentry) {
    (window as any).Sentry.captureException(error, {
      extra: errorInfo
    })
  }

  // Show user-friendly error message
  announceError('Der opstod en fejl. Siden genindlæses automatisk.')

  // Auto-reload in production after a delay
  if (import.meta.env.PROD) {
    setTimeout(() => {
      window.location.reload()
    }, 3000)
  }
}

function announceError(message: string) {
  const announcement = document.getElementById('a11y-announcements')
  if (announcement) {
    announcement.textContent = message
  }
}

// Accessibility helpers
function setupAccessibilityFeatures() {
  // Add skip links
  const skipLink = document.createElement('a')
  skipLink.href = '#main-content'
  skipLink.className = 'skip-link'
  skipLink.textContent = 'Spring til hovedindhold'
  document.body.insertBefore(skipLink, document.body.firstChild)

  // Handle focus management
  router.afterEach(() => {
    // Announce route change
    const pageName = route.meta?.title || route.name || 'ny side'
    announceError(`Navigeret til ${pageName}`)

    // Focus management for screen readers
    const mainContent = document.getElementById('main-content')
    if (mainContent) {
      mainContent.setAttribute('tabindex', '-1')
      mainContent.focus()
      setTimeout(() => {
        mainContent.removeAttribute('tabindex')
      }, 100)
    }
  })

  // Keyboard navigation helper
  document.addEventListener('keydown', (event) => {
    // Show focus indicators on keyboard navigation
    if (event.key === 'Tab') {
      document.body.classList.add('keyboard-navigation')
    }
  })

  document.addEventListener('mousedown', () => {
    document.body.classList.remove('keyboard-navigation')
  })
}

// Progressive Web App features
function setupPWAFeatures() {
  // Handle app installation prompt
  let deferredPrompt: any

  window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault()
    deferredPrompt = event

    // Show custom install button (if implemented)
    const installButton = document.querySelector('#install-button')
    if (installButton) {
      installButton.classList.remove('hidden')
    }
  })

  // Handle service worker updates
  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.addEventListener('controllerchange', () => {
      // Show update notification
      announceError('App opdateret. Siden genindlæses for at anvende ændringer.')
      setTimeout(() => {
        window.location.reload()
      }, 2000)
    })
  }
}

// Lifecycle hooks
onMounted(() => {
  // Initialize authentication
  authStore.init()

  // Initialize application features
  checkCookieConsent()
  setupAccessibilityFeatures()
  setupPWAFeatures()
  reportWebVitals()

  // Handle global errors
  window.addEventListener('error', (event) => {
    handleGlobalError(new Error(event.message), {
      filename: event.filename,
      lineno: event.lineno,
      colno: event.colno
    })
  })

  window.addEventListener('unhandledrejection', (event) => {
    handleGlobalError(new Error(event.reason), {
      type: 'unhandled-promise-rejection'
    })
  })

  // Preload critical resources
  const criticalResources = [
    '/api/tenant/config',
    '/api/services'
  ]

  criticalResources.forEach(url => {
    const link = document.createElement('link')
    link.rel = 'prefetch'
    link.href = url
    document.head.appendChild(link)
  })
})

// Watch for loading states
watch(() => bookingStore.servicesLoading, (loading) => {
  isGlobalLoading.value = loading
})

watch(() => authStore.loading, (loading) => {
  isGlobalLoading.value = isGlobalLoading.value || loading
})
</script>

<style>
/* Global app styles */
#app {
  @apply font-sans antialiased;
}

.router-view {
  @apply min-h-screen;
}

/* Global Loading Overlay */
.global-loading {
  @apply fixed inset-0 bg-black bg-opacity-75 flex items-center justify-center z-50;
}

.loading-content {
  @apply text-center text-white space-y-4;
}

.loading-title {
  @apply text-xl font-semibold;
}

.loading-description {
  @apply text-neutral-200;
}

/* Page Transitions */
.page-enter-active,
.page-leave-active {
  @apply transition-all duration-300 ease-in-out;
}

.page-enter-from {
  @apply opacity-0 transform translate-y-4;
}

.page-leave-to {
  @apply opacity-0 transform -translate-y-4;
}

/* Fade Transition */
.fade-enter-active,
.fade-leave-active {
  @apply transition-opacity duration-300;
}

.fade-enter-from,
.fade-leave-to {
  @apply opacity-0;
}

/* Skip Link */
.skip-link {
  @apply absolute -top-40 left-6 z-50 bg-primary-600 text-white px-4 py-2 rounded-md text-sm font-medium focus:top-6 transition-all duration-200;
}

/* Keyboard Navigation Focus */
.keyboard-navigation *:focus {
  @apply outline-2 outline-offset-2 outline-primary-500;
}

/* High Contrast Mode */
.high-contrast {
  filter: contrast(2);
}

.high-contrast * {
  @apply border-black;
}

/* Reduced Motion */
.reduced-motion *,
.reduced-motion *::before,
.reduced-motion *::after {
  animation-duration: 0.01ms !important;
  animation-iteration-count: 1 !important;
  transition-duration: 0.01ms !important;
}

/* Dark Mode */
.dark-mode {
  @apply bg-neutral-900 text-white;
}

/* Loading State */
.loading {
  @apply overflow-hidden;
}

/* Print Styles */
@media print {
  .global-loading,
  .cookie-consent,
  .notification-center {
    @apply hidden !important;
  }

  #app {
    @apply bg-white text-black;
  }
}

/* Screen Reader Only */
.sr-only {
  @apply absolute w-px h-px p-0 -m-px overflow-hidden whitespace-nowrap border-0;
  clip: rect(0, 0, 0, 0);
}

/* Focus Visible Polyfill */
.js-focus-visible :focus:not(.focus-visible) {
  outline: none;
}

/* Custom Properties for Dynamic Theming */
:root {
  --color-primary-50: theme('colors.primary.50');
  --color-primary-100: theme('colors.primary.100');
  --color-primary-200: theme('colors.primary.200');
  --color-primary-300: theme('colors.primary.300');
  --color-primary-400: theme('colors.primary.400');
  --color-primary-500: theme('colors.primary.500');
  --color-primary-600: theme('colors.primary.600');
  --color-primary-700: theme('colors.primary.700');
  --color-primary-800: theme('colors.primary.800');
  --color-primary-900: theme('colors.primary.900');
  --color-primary-950: theme('colors.primary.950');

  --font-family-sans: theme('fontFamily.sans');
  --font-family-heading: theme('fontFamily.heading');
}
</style>