<template>
  <div class="service-selection">
    <!-- Header -->
    <div class="section-header">
      <h2 class="section-title">
        Vælg service
      </h2>
      <p class="section-description">
        Vælg den behandling du ønsker at booke
      </p>
    </div>

    <!-- Loading state -->
    <LoadingSpinner
      v-if="loading"
      size="lg"
      text="Indlæser services..."
      :full-height="true"
    />

    <!-- Error state -->
    <ErrorAlert
      v-else-if="error"
      type="error"
      title="Kunne ikke indlæse services"
      :message="error"
      :retry-action="retryLoadServices"
      dismissible
      @dismiss="clearError"
    />

    <!-- Services grid -->
    <div
      v-else-if="services.length > 0"
      class="services-grid"
    >
      <div
        v-for="service in services"
        :key="service.id"
        class="service-card"
        :class="{
          'service-selected': selectedService?.id === service.id,
          'service-disabled': !service.is_active
        }"
        :aria-selected="selectedService?.id === service.id"
        role="button"
        :tabindex="service.is_active ? 0 : -1"
        :aria-label="getServiceAriaLabel(service)"
        @click="selectService(service)"
        @keydown="handleServiceKeydown($event, service)"
      >
        <!-- Service image -->
        <div
          v-if="service.image_url"
          class="service-image"
        >
          <img
            :src="service.image_url"
            :alt="service.name"
            class="service-img"
            loading="lazy"
          />
        </div>

        <!-- Service content -->
        <div class="service-content">
          <!-- Header -->
          <div class="service-header">
            <h3 class="service-name">
              {{ service.name }}
            </h3>

            <div class="service-meta">
              <span class="service-duration">
                {{ service.duration_formatted }}
              </span>
              <span class="service-price">
                {{ service.price_formatted }}
              </span>
            </div>
          </div>

          <!-- Description -->
          <p
            v-if="service.description"
            class="service-description"
          >
            {{ service.description }}
          </p>

          <!-- Category badge -->
          <div
            v-if="service.category"
            class="service-category"
          >
            {{ service.category }}
          </div>
        </div>

        <!-- Selection indicator -->
        <div
          v-if="selectedService?.id === service.id"
          class="service-selected-indicator"
          aria-hidden="true"
        >
          <CheckCircleIcon class="w-6 h-6 text-primary-600" />
        </div>

        <!-- Disabled overlay -->
        <div
          v-if="!service.is_active"
          class="service-disabled-overlay"
        >
          <span class="service-disabled-text">
            Ikke tilgængelig
          </span>
        </div>
      </div>
    </div>

    <!-- Empty state -->
    <div
      v-else
      class="empty-state"
    >
      <div class="empty-icon">
        <ExclamationCircleIcon class="w-16 h-16 text-neutral-400" />
      </div>
      <h3 class="empty-title">
        Ingen services tilgængelige
      </h3>
      <p class="empty-description">
        Der er i øjeblikket ingen services tilgængelige for booking.
        Kontakt os venligst for mere information.
      </p>
      <button
        type="button"
        class="btn btn-primary mt-4"
        @click="retryLoadServices"
      >
        Prøv igen
      </button>
    </div>

    <!-- Selected service summary -->
    <Transition name="slide-up">
      <div
        v-if="selectedService"
        class="selected-service-summary"
      >
        <div class="summary-content">
          <div class="summary-info">
            <h4 class="summary-title">
              Valgt service
            </h4>
            <div class="summary-details">
              <span class="summary-name">{{ selectedService.name }}</span>
              <span class="summary-meta">
                {{ selectedService.duration_formatted }} • {{ selectedService.price_formatted }}
              </span>
            </div>
          </div>

          <button
            type="button"
            class="summary-change-btn"
            @click="clearSelection"
          >
            Skift
          </button>
        </div>
      </div>
    </Transition>

    <!-- Continue button -->
    <div class="section-actions">
      <button
        type="button"
        class="btn btn-primary btn-lg"
        :disabled="!selectedService"
        @click="handleContinue"
      >
        Fortsæt til næste trin
        <ChevronRightIcon class="w-5 h-5 ml-2" />
      </button>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted } from 'vue'
import {
  CheckCircleIcon,
  ExclamationCircleIcon,
  ChevronRightIcon
} from '@heroicons/vue/24/outline'
import { useBookingStore } from '@/stores/booking'
import LoadingSpinner from '@/components/base/LoadingSpinner.vue'
import ErrorAlert from '@/components/base/ErrorAlert.vue'
import type { Service } from '@/types/booking'

const bookingStore = useBookingStore()

// Computed properties
const services = computed(() => bookingStore.services)
const selectedService = computed(() => bookingStore.selectedService)
const loading = computed(() => bookingStore.servicesLoading)
const error = computed(() => bookingStore.servicesError)

// Methods
function selectService(service: Service) {
  if (!service.is_active) return

  bookingStore.selectService(service)

  // Announce selection to screen readers
  announceServiceSelection(service)
}

function clearSelection() {
  bookingStore.selectService(null)
}

function handleContinue() {
  if (selectedService.value) {
    bookingStore.nextStep()
  }
}

function handleServiceKeydown(event: KeyboardEvent, service: Service) {
  if (event.key === 'Enter' || event.key === ' ') {
    event.preventDefault()
    selectService(service)
  }
}

function getServiceAriaLabel(service: Service): string {
  const parts = [
    service.name,
    service.duration_formatted,
    service.price_formatted
  ]

  if (service.description) {
    parts.push(service.description)
  }

  if (!service.is_active) {
    parts.push('ikke tilgængelig')
  }

  return parts.join(', ')
}

function announceServiceSelection(service: Service) {
  const announcement = `Valgt service: ${service.name}`

  // Create temporary element for screen reader announcement
  const announcement_element = document.createElement('div')
  announcement_element.setAttribute('aria-live', 'polite')
  announcement_element.setAttribute('aria-atomic', 'true')
  announcement_element.className = 'sr-only'
  announcement_element.textContent = announcement

  document.body.appendChild(announcement_element)

  setTimeout(() => {
    document.body.removeChild(announcement_element)
  }, 1000)
}

async function retryLoadServices() {
  try {
    await bookingStore.loadServices()
  } catch (error) {
    console.error('Failed to retry loading services:', error)
  }
}

function clearError() {
  // This would clear the error in the store if implemented
}

// Lifecycle
onMounted(async () => {
  if (services.value.length === 0 && !loading.value) {
    await retryLoadServices()
  }
})
</script>

<style scoped>
.service-selection {
  @apply space-y-8;
}

.section-header {
  @apply text-center;
}

.section-title {
  @apply text-2xl font-heading font-semibold text-neutral-900 mb-2;
}

.section-description {
  @apply text-neutral-600 text-lg;
}

.services-grid {
  @apply grid gap-6 sm:grid-cols-2 lg:grid-cols-3;
}

.service-card {
  @apply relative bg-white border border-neutral-200 rounded-xl shadow-soft hover:shadow-medium transition-all duration-200 cursor-pointer focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2;
}

.service-card:hover {
  @apply border-primary-300 transform -translate-y-1;
}

.service-selected {
  @apply border-primary-500 bg-primary-50 shadow-medium;
}

.service-disabled {
  @apply opacity-60 cursor-not-allowed;
}

.service-disabled:hover {
  @apply border-neutral-200 transform-none shadow-soft;
}

.service-image {
  @apply aspect-w-16 aspect-h-9 bg-neutral-100 rounded-t-xl overflow-hidden;
}

.service-img {
  @apply w-full h-full object-cover;
}

.service-content {
  @apply p-6;
}

.service-header {
  @apply flex items-start justify-between mb-3;
}

.service-name {
  @apply text-lg font-semibold text-neutral-900 flex-1;
}

.service-meta {
  @apply flex flex-col items-end text-sm text-neutral-600;
}

.service-duration {
  @apply font-medium;
}

.service-price {
  @apply font-semibold text-primary-600 text-base;
}

.service-description {
  @apply text-neutral-600 text-sm leading-relaxed mb-3;
}

.service-category {
  @apply inline-block px-2 py-1 bg-neutral-100 text-neutral-700 text-xs font-medium rounded-md;
}

.service-selected-indicator {
  @apply absolute top-4 right-4;
}

.service-disabled-overlay {
  @apply absolute inset-0 bg-white bg-opacity-75 flex items-center justify-center rounded-xl;
}

.service-disabled-text {
  @apply text-neutral-500 font-medium;
}

.empty-state {
  @apply text-center py-12;
}

.empty-icon {
  @apply flex justify-center mb-4;
}

.empty-title {
  @apply text-xl font-semibold text-neutral-900 mb-2;
}

.empty-description {
  @apply text-neutral-600 max-w-md mx-auto;
}

.selected-service-summary {
  @apply bg-primary-50 border border-primary-200 rounded-lg p-4;
}

.summary-content {
  @apply flex items-center justify-between;
}

.summary-title {
  @apply text-sm font-medium text-primary-900 mb-1;
}

.summary-details {
  @apply flex flex-col;
}

.summary-name {
  @apply font-semibold text-primary-900;
}

.summary-meta {
  @apply text-sm text-primary-700;
}

.summary-change-btn {
  @apply text-sm font-medium text-primary-600 hover:text-primary-700 transition-colors duration-200;
}

.section-actions {
  @apply flex justify-center pt-4;
}

/* Animations */
.slide-up-enter-active {
  @apply transition-all duration-300 ease-out;
}

.slide-up-enter-from {
  @apply transform translate-y-4 opacity-0;
}

/* Accessibility improvements */
@media (prefers-reduced-motion: reduce) {
  .service-card,
  .slide-up-enter-active {
    transition: none;
  }

  .service-card:hover {
    @apply transform-none;
  }
}

/* High contrast mode */
@media (prefers-contrast: high) {
  .service-card {
    @apply border-2;
  }

  .service-selected {
    @apply border-black;
  }
}

/* Print styles */
@media print {
  .service-selection {
    @apply space-y-4;
  }

  .services-grid {
    @apply grid-cols-1;
  }

  .service-card {
    @apply shadow-none border-neutral-400;
  }

  .section-actions {
    @apply hidden;
  }
}
</style>