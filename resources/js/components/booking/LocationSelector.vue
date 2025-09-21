<template>
  <div class="location-selector">
    <!-- Header -->
    <div class="section-header">
      <h2 class="section-title">
        Vælg lokation
      </h2>
      <p class="section-description">
        Vælg hvor din behandling skal foregå
      </p>
    </div>

    <!-- Loading state -->
    <LoadingSpinner
      v-if="loading"
      size="lg"
      text="Indlæser lokationer..."
      :full-height="true"
    />

    <!-- Error state -->
    <ErrorAlert
      v-else-if="error"
      type="error"
      title="Kunne ikke indlæse lokationer"
      :message="error"
      :retry-action="retryLoadLocations"
      dismissible
      @dismiss="clearError"
    />

    <!-- Single location auto-selected -->
    <div
      v-else-if="locations.length === 1"
      class="single-location"
    >
      <div class="location-card location-auto-selected">
        <div class="location-content">
          <div class="location-header">
            <h3 class="location-name">
              {{ locations[0].name }}
            </h3>
            <CheckCircleIcon class="w-6 h-6 text-green-600" />
          </div>

          <div class="location-address">
            <MapPinIcon class="w-4 h-4 text-neutral-500" />
            <span>{{ formatAddress(locations[0]) }}</span>
          </div>

          <div
            v-if="locations[0].description"
            class="location-description"
          >
            {{ locations[0].description }}
          </div>

          <div class="location-contact">
            <div
              v-if="locations[0].phone"
              class="location-phone"
            >
              <PhoneIcon class="w-4 h-4 text-neutral-500" />
              <a
                :href="`tel:${locations[0].phone}`"
                class="contact-link"
              >
                {{ locations[0].phone }}
              </a>
            </div>
            <div
              v-if="locations[0].email"
              class="location-email"
            >
              <EnvelopeIcon class="w-4 h-4 text-neutral-500" />
              <a
                :href="`mailto:${locations[0].email}`"
                class="contact-link"
              >
                {{ locations[0].email }}
              </a>
            </div>
          </div>
        </div>

        <div class="auto-selected-indicator">
          <span class="auto-selected-text">
            Automatisk valgt
          </span>
        </div>
      </div>
    </div>

    <!-- Multiple locations -->
    <div
      v-else-if="locations.length > 1"
      class="locations-grid"
    >
      <div
        v-for="location in locations"
        :key="location.id"
        class="location-card"
        :class="{
          'location-selected': selectedLocation?.id === location.id,
          'location-disabled': !location.is_active
        }"
        :aria-selected="selectedLocation?.id === location.id"
        role="button"
        :tabindex="location.is_active ? 0 : -1"
        :aria-label="getLocationAriaLabel(location)"
        @click="selectLocation(location)"
        @keydown="handleLocationKeydown($event, location)"
      >
        <!-- Location content -->
        <div class="location-content">
          <div class="location-header">
            <h3 class="location-name">
              {{ location.name }}
            </h3>
          </div>

          <div class="location-address">
            <MapPinIcon class="w-4 h-4 text-neutral-500 flex-shrink-0" />
            <span>{{ formatAddress(location) }}</span>
          </div>

          <div
            v-if="location.description"
            class="location-description"
          >
            {{ location.description }}
          </div>

          <div class="location-contact">
            <div
              v-if="location.phone"
              class="location-phone"
            >
              <PhoneIcon class="w-4 h-4 text-neutral-500 flex-shrink-0" />
              <a
                :href="`tel:${location.phone}`"
                class="contact-link"
                @click.stop
              >
                {{ location.phone }}
              </a>
            </div>
            <div
              v-if="location.email"
              class="location-email"
            >
              <EnvelopeIcon class="w-4 h-4 text-neutral-500 flex-shrink-0" />
              <a
                :href="`mailto:${location.email}`"
                class="contact-link"
                @click.stop
              >
                {{ location.email }}
              </a>
            </div>
          </div>
        </div>

        <!-- Selection indicator -->
        <div
          v-if="selectedLocation?.id === location.id"
          class="location-selected-indicator"
          aria-hidden="true"
        >
          <CheckCircleIcon class="w-6 h-6 text-primary-600" />
        </div>

        <!-- Disabled overlay -->
        <div
          v-if="!location.is_active"
          class="location-disabled-overlay"
        >
          <span class="location-disabled-text">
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
        <MapPinIcon class="w-16 h-16 text-neutral-400" />
      </div>
      <h3 class="empty-title">
        Ingen lokationer tilgængelige
      </h3>
      <p class="empty-description">
        Der er i øjeblikket ingen lokationer tilgængelige for booking.
        Kontakt os venligst for mere information.
      </p>
      <button
        type="button"
        class="btn btn-primary mt-4"
        @click="retryLoadLocations"
      >
        Prøv igen
      </button>
    </div>

    <!-- Selected location summary -->
    <Transition name="slide-up">
      <div
        v-if="selectedLocation && locations.length > 1"
        class="selected-location-summary"
      >
        <div class="summary-content">
          <div class="summary-info">
            <h4 class="summary-title">
              Valgt lokation
            </h4>
            <div class="summary-details">
              <span class="summary-name">{{ selectedLocation.name }}</span>
              <span class="summary-address">{{ formatAddress(selectedLocation) }}</span>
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

    <!-- Navigation buttons -->
    <div class="section-actions">
      <button
        type="button"
        class="btn btn-secondary"
        @click="handleBack"
      >
        <ChevronLeftIcon class="w-5 h-5 mr-2" />
        Tilbage
      </button>

      <button
        type="button"
        class="btn btn-primary btn-lg"
        :disabled="!canContinue"
        @click="handleContinue"
      >
        Fortsæt til tidsvalg
        <ChevronRightIcon class="w-5 h-5 ml-2" />
      </button>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted } from 'vue'
import {
  CheckCircleIcon,
  MapPinIcon,
  PhoneIcon,
  EnvelopeIcon,
  ChevronLeftIcon,
  ChevronRightIcon
} from '@heroicons/vue/24/outline'
import { useBookingStore } from '@/stores/booking'
import LoadingSpinner from '@/components/base/LoadingSpinner.vue'
import ErrorAlert from '@/components/base/ErrorAlert.vue'
import type { Location } from '@/types/booking'

const bookingStore = useBookingStore()

// Computed properties
const locations = computed(() => bookingStore.locations)
const selectedLocation = computed(() => bookingStore.selectedLocation)
const loading = computed(() => bookingStore.locationsLoading)
const error = computed(() => bookingStore.locationsError)

const canContinue = computed(() => {
  // Can continue if there's only one location (auto-selected) or a location is selected
  return locations.value.length === 1 || !!selectedLocation.value
})

// Methods
function selectLocation(location: Location) {
  if (!location.is_active) return

  bookingStore.selectLocation(location)

  // Announce selection to screen readers
  announceLocationSelection(location)
}

function clearSelection() {
  bookingStore.selectLocation(null)
}

function handleBack() {
  bookingStore.previousStep()
}

function handleContinue() {
  if (canContinue.value) {
    bookingStore.nextStep()
  }
}

function handleLocationKeydown(event: KeyboardEvent, location: Location) {
  if (event.key === 'Enter' || event.key === ' ') {
    event.preventDefault()
    selectLocation(location)
  }
}

function formatAddress(location: Location): string {
  const parts = [location.address]

  if (location.postal_code && location.city) {
    parts.push(`${location.postal_code} ${location.city}`)
  } else if (location.city) {
    parts.push(location.city)
  }

  return parts.join(', ')
}

function getLocationAriaLabel(location: Location): string {
  const parts = [
    location.name,
    formatAddress(location)
  ]

  if (location.description) {
    parts.push(location.description)
  }

  if (!location.is_active) {
    parts.push('ikke tilgængelig')
  }

  return parts.join(', ')
}

function announceLocationSelection(location: Location) {
  const announcement = `Valgt lokation: ${location.name}`

  // Create temporary element for screen reader announcement
  const announcementElement = document.createElement('div')
  announcementElement.setAttribute('aria-live', 'polite')
  announcementElement.setAttribute('aria-atomic', 'true')
  announcementElement.className = 'sr-only'
  announcementElement.textContent = announcement

  document.body.appendChild(announcementElement)

  setTimeout(() => {
    document.body.removeChild(announcementElement)
  }, 1000)
}

async function retryLoadLocations() {
  try {
    await bookingStore.loadLocations()
  } catch (error) {
    console.error('Failed to retry loading locations:', error)
  }
}

function clearError() {
  // This would clear the error in the store if implemented
}

// Lifecycle
onMounted(async () => {
  if (locations.value.length === 0 && !loading.value) {
    await retryLoadLocations()
  }
})
</script>

<style scoped>
.location-selector {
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

.single-location {
  @apply flex justify-center;
}

.locations-grid {
  @apply grid gap-6 sm:grid-cols-2;
}

.location-card {
  @apply relative bg-white border border-neutral-200 rounded-xl shadow-soft hover:shadow-medium transition-all duration-200 cursor-pointer focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2;
}

.location-card:hover {
  @apply border-primary-300 transform -translate-y-1;
}

.location-selected {
  @apply border-primary-500 bg-primary-50 shadow-medium;
}

.location-auto-selected {
  @apply border-green-500 bg-green-50 cursor-default;
}

.location-auto-selected:hover {
  @apply border-green-500 transform-none;
}

.location-disabled {
  @apply opacity-60 cursor-not-allowed;
}

.location-disabled:hover {
  @apply border-neutral-200 transform-none shadow-soft;
}

.location-content {
  @apply p-6;
}

.location-header {
  @apply flex items-start justify-between mb-4;
}

.location-name {
  @apply text-lg font-semibold text-neutral-900 flex-1;
}

.location-address {
  @apply flex items-start gap-2 text-neutral-600 mb-3;
}

.location-description {
  @apply text-neutral-600 text-sm leading-relaxed mb-4;
}

.location-contact {
  @apply space-y-2;
}

.location-phone,
.location-email {
  @apply flex items-center gap-2;
}

.contact-link {
  @apply text-primary-600 hover:text-primary-700 transition-colors duration-200 text-sm;
}

.location-selected-indicator {
  @apply absolute top-4 right-4;
}

.auto-selected-indicator {
  @apply absolute top-4 right-4 bg-green-100 text-green-800 px-2 py-1 rounded-md;
}

.auto-selected-text {
  @apply text-xs font-medium;
}

.location-disabled-overlay {
  @apply absolute inset-0 bg-white bg-opacity-75 flex items-center justify-center rounded-xl;
}

.location-disabled-text {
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

.selected-location-summary {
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

.summary-address {
  @apply text-sm text-primary-700;
}

.summary-change-btn {
  @apply text-sm font-medium text-primary-600 hover:text-primary-700 transition-colors duration-200;
}

.section-actions {
  @apply flex justify-between items-center pt-4;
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
  .location-card,
  .slide-up-enter-active {
    transition: none;
  }

  .location-card:hover {
    @apply transform-none;
  }
}

/* High contrast mode */
@media (prefers-contrast: high) {
  .location-card {
    @apply border-2;
  }

  .location-selected {
    @apply border-black;
  }
}

/* Print styles */
@media print {
  .location-selector {
    @apply space-y-4;
  }

  .locations-grid {
    @apply grid-cols-1;
  }

  .location-card {
    @apply shadow-none border-neutral-400;
  }

  .section-actions {
    @apply hidden;
  }
}
</style>