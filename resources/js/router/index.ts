import { createRouter, createWebHistory } from 'vue-router'
import { useBookingStore } from '@/stores/booking'
import { useAuthStore } from '@/stores/auth'
import BookingFlow from '@/components/BookingFlow.vue'

const router = createRouter({
  history: createWebHistory(),
  routes: [
    {
      path: '/',
      name: 'booking',
      component: BookingFlow,
      meta: {
        title: 'Book din tid',
        description: 'Book online tid hos Firmafrisør'
      }
    },
    {
      path: '/booking/:step?',
      name: 'booking-step',
      component: BookingFlow,
      beforeEnter: (to, from, next) => {
        const step = to.params.step as string
        const bookingStore = useBookingStore()

        // Validate step parameter
        if (step) {
          const stepIndex = parseInt(step)
          if (isNaN(stepIndex) || stepIndex < 0 || stepIndex >= bookingStore.steps.length) {
            next({ name: 'booking' })
            return
          }

          // Update current step
          bookingStore.goToStep(stepIndex)
        }

        next()
      },
      meta: {
        title: 'Book din tid',
        description: 'Book online tid hos Firmafrisør'
      }
    },
    {
      path: '/confirmation/:bookingId?',
      name: 'confirmation',
      component: BookingFlow,
      beforeEnter: (to, from, next) => {
        const bookingStore = useBookingStore()

        // Ensure we have a completed booking
        if (!bookingStore.finalBooking) {
          // If there's a booking ID in the URL, try to load it
          const bookingId = to.params.bookingId as string
          if (bookingId) {
            // TODO: Load booking by ID from API
            console.log('Loading booking by ID:', bookingId)
          } else {
            // Redirect to start if no booking is available
            next({ name: 'booking' })
            return
          }
        }

        // Go to confirmation step
        bookingStore.goToStep(bookingStore.steps.length - 1)
        next()
      },
      meta: {
        title: 'Booking bekræftet',
        description: 'Din booking er bekræftet'
      }
    },
    {
      path: '/cancel/:token',
      name: 'cancel',
      component: () => import('@/components/booking/CancelBooking.vue'),
      meta: {
        title: 'Aflys booking',
        description: 'Aflys din booking'
      }
    },
    {
      path: '/reschedule/:token',
      name: 'reschedule',
      component: () => import('@/components/booking/RescheduleBooking.vue'),
      meta: {
        title: 'Flyt booking',
        description: 'Flyt din booking til en anden tid'
      }
    },
    {
      path: '/admin',
      name: 'admin',
      component: () => import('@/components/admin/AdminLayout.vue'),
      meta: {
        title: 'Admin Dashboard',
        description: 'Administrer din virksomhed',
        requiresAuth: true
      },
      children: [
        {
          path: '',
          name: 'admin-dashboard',
          component: () => import('@/components/admin/Dashboard.vue'),
          meta: {
            title: 'Dashboard - Firmafrisør Admin',
            description: 'Oversigt over bookinger og statistikker'
          }
        },
        {
          path: 'bookings',
          name: 'admin-bookings',
          component: () => import('@/components/admin/bookings/BookingManagement.vue'),
          meta: {
            title: 'Bookinger - Firmafrisør Admin',
            description: 'Administrer alle bookinger'
          }
        },
        {
          path: 'bookings/:id',
          name: 'admin-booking-details',
          component: () => import('@/components/admin/bookings/BookingDetails.vue'),
          meta: {
            title: 'Booking Detaljer - Firmafrisør Admin',
            description: 'Vis booking detaljer'
          }
        },
        {
          path: 'services',
          name: 'admin-services',
          component: () => import('@/components/admin/services/ServiceManagement.vue'),
          meta: {
            title: 'Ydelser - Firmafrisør Admin',
            description: 'Administrer dine ydelser'
          }
        },
        {
          path: 'availability',
          name: 'admin-availability',
          component: () => import('@/components/admin/availability/AvailabilityManagement.vue'),
          meta: {
            title: 'Tilgængelighed - Firmafrisør Admin',
            description: 'Administrer åbningstider og ledighed'
          }
        },
        {
          path: 'customers',
          name: 'admin-customers',
          component: () => import('@/components/admin/customers/CustomerManagement.vue'),
          meta: {
            title: 'Kunder - Firmafrisør Admin',
            description: 'Administrer kunde database'
          }
        },
        {
          path: 'customers/:id',
          name: 'admin-customer-details',
          component: () => import('@/components/admin/customers/CustomerProfile.vue'),
          meta: {
            title: 'Kunde Profil - Firmafrisør Admin',
            description: 'Vis kunde detaljer'
          }
        },
        {
          path: 'locations',
          name: 'admin-locations',
          component: () => import('@/components/admin/locations/LocationManagement.vue'),
          meta: {
            title: 'Lokationer - Firmafrisør Admin',
            description: 'Administrer dine lokationer'
          }
        },
        {
          path: 'reports',
          name: 'admin-reports',
          component: () => import('@/components/admin/reports/ReportsAnalytics.vue'),
          meta: {
            title: 'Rapporter - Firmafrisør Admin',
            description: 'Statistikker og analyser'
          }
        },
        {
          path: 'settings',
          name: 'admin-settings',
          component: () => import('@/components/admin/settings/Settings.vue'),
          meta: {
            title: 'Indstillinger - Firmafrisør Admin',
            description: 'Konfigurer din virksomhed'
          }
        }
      ]
    },
    {
      path: '/login',
      name: 'login',
      component: () => import('@/components/auth/Login.vue'),
      meta: {
        title: 'Log ind - Firmafrisør',
        description: 'Log ind til din admin konto'
      }
    },
    {
      path: '/:pathMatch(.*)*',
      name: 'not-found',
      component: () => import('@/components/NotFound.vue'),
      meta: {
        title: 'Side ikke fundet',
        description: 'Den ønskede side kunne ikke findes'
      }
    }
  ],
  scrollBehavior(to, from, savedPosition) {
    // Always scroll to top when navigating to a new route
    if (savedPosition) {
      return savedPosition
    } else {
      return { top: 0, behavior: 'smooth' }
    }
  }
})

// Global navigation guards
router.beforeEach((to, from, next) => {
  // Update document title
  const title = to.meta?.title as string || 'Firmafrisør'
  document.title = title

  // Update meta description
  const description = to.meta?.description as string
  if (description) {
    const metaDescription = document.querySelector('meta[name="description"]')
    if (metaDescription) {
      metaDescription.setAttribute('content', description)
    }
  }

  // Check authentication for protected routes
  if (to.meta?.requiresAuth) {
    const authStore = useAuthStore()
    if (!authStore.isAuthenticated) {
      next({ name: 'login', query: { redirect: to.fullPath } })
      return
    }
  }

  next()
})

router.afterEach((to, from) => {
  // Track navigation for analytics (if implemented)
  if (typeof gtag !== 'undefined') {
    gtag('config', 'GA_MEASUREMENT_ID', {
      page_title: to.meta?.title,
      page_location: window.location.href,
      page_path: to.fullPath
    })
  }

  // Announce route change to screen readers
  const routeAnnouncement = `Navigeret til ${to.meta?.title || to.name || 'ny side'}`
  announceToScreenReader(routeAnnouncement)
})

// Utility function to announce to screen readers
function announceToScreenReader(message: string) {
  const announcement = document.createElement('div')
  announcement.setAttribute('aria-live', 'polite')
  announcement.setAttribute('aria-atomic', 'true')
  announcement.className = 'sr-only'
  announcement.textContent = message

  document.body.appendChild(announcement)

  setTimeout(() => {
    document.body.removeChild(announcement)
  }, 1000)
}

export default router