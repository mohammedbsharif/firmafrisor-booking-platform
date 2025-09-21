<template>
  <div class="booking-flow">
    <!-- Skip link for accessibility -->
    <a
      href="#main-content"
      class="skip-link"
    >
      Spring til hovedindhold
    </a>

    <!-- Tenant Header -->
    <header class="booking-header">
      <div class="header-content">
        <div class="tenant-branding">
          <img
            v-if="tenantConfig?.branding.logo_url"
            :src="tenantConfig.branding.logo_url"
            :alt="`${tenantConfig.name} logo`"
            class="tenant-logo"
          />
          <h1 class="tenant-name">
            {{ tenantConfig?.name || 'Firmafrisør' }}
          </h1>
        </div>

        <!-- Progress Indicator -->
        <div
          v-if="showProgressIndicator"
          class="progress-container"
        >
          <ProgressIndicator
            :steps="steps"
            :current-step="currentStep"
            orientation="horizontal"
            size="sm"
            :show-labels="false"
            :show-progress-text="true"
            :clickable="false"
          />
        </div>
      </div>
    </header>

    <!-- Main Content -->
    <main
      id="main-content"
      class="booking-main"
      role="main"
    >
      <div class="container">
        <!-- Loading State -->
        <LoadingSpinner
          v-if="isInitializing"
          size="lg"
          text="Indlæser booking system..."
          :full-height="true"
        />

        <!-- Error State -->
        <ErrorAlert
          v-else-if="initializationError"
          type="error"
          title="Kunne ikke indlæse booking systemet"
          :message="initializationError"
          :retry-action="initializeBookingFlow"
        />

        <!-- Booking Steps -->
        <div
          v-else
          class="booking-content"
        >
          <!-- Step Content -->
          <Transition
            name="slide-left"
            mode="out-in"
          >
            <component
              :is="currentStepComponent"
              :key="currentStep"
              class="step-component"
            />
          </Transition>
        </div>
      </div>
    </main>

    <!-- Footer -->
    <footer class="booking-footer">
      <div class="footer-content">
        <div class="footer-links">
          <a
            v-if="tenantConfig?.booking_settings.gdpr_policy_url"
            :href="tenantConfig.booking_settings.gdpr_policy_url"
            target="_blank"
            rel="noopener noreferrer"
            class="footer-link"
          >
            Privatlivspolitik
          </a>
          <a
            v-if="tenantConfig?.booking_settings.terms_url"
            :href="tenantConfig.booking_settings.terms_url"
            target="_blank"
            rel="noopener noreferrer"
            class="footer-link"
          >
            Vilkår og betingelser
          </a>
        </div>

        <div class="footer-contact">
          <span class="contact-label">Spørgsmål?</span>
          <a
            v-if="tenantConfig?.contact_phone"
            :href="`tel:${tenantConfig.contact_phone}`"
            class="contact-link"
          >
            {{ tenantConfig.contact_phone }}
          </a>
          <span class="contact-separator">eller</span>
          <a
            :href="`mailto:${tenantConfig?.contact_email}`"
            class="contact-link"
          >
            {{ tenantConfig?.contact_email }}
          </a>
        </div>

        <div class="footer-branding">
          <span class="powered-by">Powered by</span>
          <a
            href="https://firmafrisor.dk"
            target="_blank"
            rel="noopener noreferrer"
            class="brand-link"
          >
            Firmafrisør
          </a>
        </div>
      </div>
    </footer>

    <!-- Keyboard Navigation Help -->
    <div
      v-if="showKeyboardHelp"
      class="keyboard-help"
      role="dialog"
      aria-labelledby="keyboard-help-title"
      aria-describedby="keyboard-help-content"
    >
      <div class="keyboard-help-content">
        <h2
          id="keyboard-help-title"
          class="help-title"
        >
          Tastaturgenveje
        </h2>
        <div
          id="keyboard-help-content"
          class="help-shortcuts"
        >
          <div class="shortcut-item">
            <kbd class="keyboard-key">Tab</kbd>
            <span>Naviger mellem elementer</span>
          </div>
          <div class="shortcut-item">
            <kbd class="keyboard-key">Enter / Space</kbd>
            <span>Vælg element</span>
          </div>
          <div class="shortcut-item">
            <kbd class="keyboard-key">Escape</kbd>
            <span>Luk dette panel</span>
          </div>
          <div class="shortcut-item">
            <kbd class="keyboard-key">?</kbd>
            <span>Vis/skjul denne hjælp</span>
          </div>
        </div>
        <button
          type="button"
          class="help-close"
          @click="showKeyboardHelp = false"
        >
          Luk
        </button>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useBookingStore } from '@/stores/booking'
import ProgressIndicator from '@/components/base/ProgressIndicator.vue'
import LoadingSpinner from '@/components/base/LoadingSpinner.vue'
import ErrorAlert from '@/components/base/ErrorAlert.vue'
import ServiceSelection from '@/components/booking/ServiceSelection.vue'
import LocationSelector from '@/components/booking/LocationSelector.vue'
import DateTimePicker from '@/components/booking/DateTimePicker.vue'
import CustomerForm from '@/components/booking/CustomerForm.vue'
import BookingSummary from '@/components/booking/BookingSummary.vue'
import BookingConfirmation from '@/components/booking/BookingConfirmation.vue'

const bookingStore = useBookingStore()

// Component state
const isInitializing = ref(true)
const initializationError = ref<string | null>(null)
const showKeyboardHelp = ref(false)

// Computed properties
const tenantConfig = computed(() => bookingStore.tenantConfig)
const currentStep = computed(() => bookingStore.currentStep)
const steps = computed(() => bookingStore.steps)

const showProgressIndicator = computed(() => {
  return currentStep.value < steps.value.length - 1
})

const stepComponents = [
  ServiceSelection,
  LocationSelector,
  DateTimePicker,
  CustomerForm,
  BookingSummary,
  BookingConfirmation
]

const currentStepComponent = computed(() => {
  const stepIndex = Math.min(currentStep.value, stepComponents.length - 1)
  return stepComponents[stepIndex]
})

// Methods
async function initializeBookingFlow() {
  isInitializing.value = true
  initializationError.value = null

  try {
    await bookingStore.initializeBookingFlow()
  } catch (error: any) {
    console.error('Failed to initialize booking flow:', error)
    initializationError.value = error.message || 'Kunne ikke indlæse booking systemet'
  } finally {
    isInitializing.value = false
  }
}

// Keyboard event handlers
function handleGlobalKeydown(event: KeyboardEvent) {
  // Toggle keyboard help with '?'
  if (event.key === '?' && !event.ctrlKey && !event.metaKey && !event.altKey) {
    event.preventDefault()
    showKeyboardHelp.value = !showKeyboardHelp.value
    return
  }

  // Close keyboard help with Escape
  if (event.key === 'Escape' && showKeyboardHelp.value) {
    event.preventDefault()
    showKeyboardHelp.value = false
    return
  }

  // Skip other shortcuts if user is typing in an input
  const target = event.target as HTMLElement
  if (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA' || target.isContentEditable) {
    return
  }

  // Navigate steps with arrow keys (if not in form fields)
  if (event.key === 'ArrowLeft' && event.ctrlKey) {
    event.preventDefault()
    if (currentStep.value > 0) {
      bookingStore.previousStep()
    }
  }

  if (event.key === 'ArrowRight' && event.ctrlKey) {
    event.preventDefault()
    if (bookingStore.canProceedToNextStep && currentStep.value < steps.value.length - 1) {
      bookingStore.nextStep()
    }
  }
}

// Focus management
function manageFocus() {
  // Focus first interactive element in the new step
  setTimeout(() => {
    const stepElement = document.querySelector('.step-component')
    if (stepElement) {
      const focusableElements = stepElement.querySelectorAll(
        'button:not([disabled]), [href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
      )

      if (focusableElements.length > 0) {
        (focusableElements[0] as HTMLElement).focus()
      }
    }
  }, 100)
}

// Custom CSS variables for tenant branding
function applyTenantBranding() {
  if (!tenantConfig.value?.branding) return

  const root = document.documentElement
  const branding = tenantConfig.value.branding

  if (branding.primary_color) {
    root.style.setProperty('--color-primary-600', branding.primary_color)
  }

  if (branding.secondary_color) {
    root.style.setProperty('--color-secondary-600', branding.secondary_color)
  }

  if (branding.font_family) {
    root.style.setProperty('--font-family-sans', branding.font_family)
  }
}

// SEO and meta management
function updatePageMeta() {
  if (!tenantConfig.value) return

  // Update page title
  document.title = `Book tid hos ${tenantConfig.value.name} | Firmafrisør`

  // Update meta description
  const metaDescription = document.querySelector('meta[name="description"]')
  if (metaDescription) {
    metaDescription.setAttribute('content', `Book online tid hos ${tenantConfig.value.name}. Nem og hurtig booking af frisør og skønhedsbehandlinger.`)
  }

  // Update favicon if provided
  if (tenantConfig.value.branding.favicon_url) {
    const favicon = document.querySelector('link[rel="icon"]') as HTMLLinkElement
    if (favicon) {
      favicon.href = tenantConfig.value.branding.favicon_url
    }
  }
}

// Lifecycle hooks
onMounted(async () => {
  await initializeBookingFlow()

  // Add global keyboard listeners
  document.addEventListener('keydown', handleGlobalKeydown)

  // Cleanup on unmount
  return () => {
    document.removeEventListener('keydown', handleGlobalKeydown)
  }
})

// Watchers
watch(currentStep, () => {
  manageFocus()
})

watch(tenantConfig, () => {
  if (tenantConfig.value) {
    applyTenantBranding()
    updatePageMeta()
  }
})
</script>

<style scoped>
.booking-flow {
  @apply min-h-screen flex flex-col bg-neutral-50;
}

/* Header */
.booking-header {
  @apply bg-white border-b border-neutral-200 shadow-sm;
}

.header-content {
  @apply container mx-auto px-4 py-6 space-y-6;
}

.tenant-branding {
  @apply flex items-center gap-4;
}

.tenant-logo {
  @apply h-12 w-auto;
}

.tenant-name {
  @apply text-2xl font-heading font-bold text-neutral-900;
}

.progress-container {
  @apply max-w-2xl mx-auto;
}

/* Main Content */
.booking-main {
  @apply flex-1 py-8;
}

.container {
  @apply max-w-6xl mx-auto px-4;
}

.booking-content {
  @apply min-h-[600px];
}

.step-component {
  @apply w-full;
}

/* Footer */
.booking-footer {
  @apply bg-white border-t border-neutral-200 mt-auto;
}

.footer-content {
  @apply container mx-auto px-4 py-6 space-y-4 text-center;
}

.footer-links {
  @apply flex justify-center gap-6;
}

.footer-link {
  @apply text-neutral-600 hover:text-neutral-900 text-sm transition-colors duration-200;
}

.footer-contact {
  @apply flex justify-center items-center gap-2 text-sm text-neutral-600;
}

.contact-label {
  @apply font-medium;
}

.contact-link {
  @apply text-primary-600 hover:text-primary-700 transition-colors duration-200;
}

.contact-separator {
  @apply text-neutral-400;
}

.footer-branding {
  @apply flex justify-center items-center gap-2 text-xs text-neutral-500;
}

.brand-link {
  @apply text-primary-600 hover:text-primary-700 font-medium transition-colors duration-200;
}

/* Keyboard Help */
.keyboard-help {
  @apply fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4;
}

.keyboard-help-content {
  @apply bg-white rounded-lg shadow-strong max-w-md w-full p-6 space-y-4;
}

.help-title {
  @apply text-lg font-semibold text-neutral-900;
}

.help-shortcuts {
  @apply space-y-3;
}

.shortcut-item {
  @apply flex items-center gap-3;
}

.keyboard-key {
  @apply inline-flex items-center justify-center px-2 py-1 bg-neutral-100 border border-neutral-300 rounded text-xs font-mono text-neutral-700;
}

.help-close {
  @apply inline-flex items-center justify-center px-4 py-2 border border-transparent text-sm font-medium rounded-md text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 w-full;
}

/* Transitions */
.slide-left-enter-active,
.slide-left-leave-active {
  @apply transition-all duration-300 ease-in-out;
}

.slide-left-enter-from {
  @apply transform translate-x-full opacity-0;
}

.slide-left-leave-to {
  @apply transform -translate-x-full opacity-0;
}

/* Skip link */
.skip-link {
  @apply absolute -top-40 left-6 z-50 bg-primary-600 text-white px-4 py-2 rounded-md text-sm font-medium focus:top-6 transition-all duration-200;
}

/* Responsive adjustments */
@media (max-width: 768px) {
  .header-content {
    @apply py-4 space-y-4;
  }

  .tenant-branding {
    @apply flex-col gap-2 text-center;
  }

  .footer-links {
    @apply flex-col gap-3;
  }

  .footer-contact {
    @apply flex-col gap-1;
  }
}

/* Print styles */
@media print {
  .booking-header,
  .booking-footer,
  .progress-container,
  .keyboard-help {
    @apply hidden;
  }

  .booking-main {
    @apply py-0;
  }
}

/* High contrast mode */
@media (prefers-contrast: high) {
  .booking-header,
  .booking-footer {
    @apply border-2 border-black;
  }

  .tenant-logo {
    @apply border border-black;
  }
}

/* Reduced motion */
@media (prefers-reduced-motion: reduce) {
  .slide-left-enter-active,
  .slide-left-leave-active {
    transition: none;
  }

  .slide-left-enter-from,
  .slide-left-leave-to {
    @apply transform-none opacity-100;
  }
}

/* Dark mode support (if implemented) */
@media (prefers-color-scheme: dark) {
  .booking-flow {
    @apply bg-neutral-900;
  }

  .booking-header,
  .booking-footer {
    @apply bg-neutral-800 border-neutral-700;
  }

  .tenant-name {
    @apply text-white;
  }

  .footer-link,
  .footer-contact {
    @apply text-neutral-300;
  }

  .keyboard-help-content {
    @apply bg-neutral-800 text-white;
  }
}
</style>