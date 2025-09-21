<template>
  <div class="booking-summary">
    <!-- Header -->
    <div class="section-header">
      <h2 class="section-title">
        Bekræft din booking
      </h2>
      <p class="section-description">
        Gennemgå dine oplysninger og bekræft bookingen
      </p>
    </div>

    <!-- Booking Details -->
    <div class="booking-details">
      <!-- Service Information -->
      <div class="detail-section">
        <h3 class="detail-title">
          <WrenchScrewdriverIcon class="w-5 h-5" />
          Service
        </h3>
        <div class="detail-content">
          <div class="service-info">
            <h4 class="service-name">{{ selectedService?.name }}</h4>
            <p
              v-if="selectedService?.description"
              class="service-description"
            >
              {{ selectedService.description }}
            </p>
            <div class="service-meta">
              <span class="meta-item">
                <ClockIcon class="w-4 h-4" />
                {{ selectedService?.duration_formatted }}
              </span>
              <span class="meta-item">
                <CurrencyDollarIcon class="w-4 h-4" />
                {{ selectedService?.price_formatted }}
              </span>
            </div>
          </div>
        </div>
      </div>

      <!-- Location Information -->
      <div
        v-if="selectedLocation"
        class="detail-section"
      >
        <h3 class="detail-title">
          <MapPinIcon class="w-5 h-5" />
          Lokation
        </h3>
        <div class="detail-content">
          <div class="location-info">
            <h4 class="location-name">{{ selectedLocation.name }}</h4>
            <p class="location-address">
              {{ formatAddress(selectedLocation) }}
            </p>
            <div
              v-if="selectedLocation.phone || selectedLocation.email"
              class="location-contact"
            >
              <a
                v-if="selectedLocation.phone"
                :href="`tel:${selectedLocation.phone}`"
                class="contact-link"
              >
                <PhoneIcon class="w-4 h-4" />
                {{ selectedLocation.phone }}
              </a>
              <a
                v-if="selectedLocation.email"
                :href="`mailto:${selectedLocation.email}`"
                class="contact-link"
              >
                <EnvelopeIcon class="w-4 h-4" />
                {{ selectedLocation.email }}
              </a>
            </div>
          </div>
        </div>
      </div>

      <!-- Date & Time Information -->
      <div class="detail-section">
        <h3 class="detail-title">
          <CalendarDaysIcon class="w-5 h-5" />
          Dato og tid
        </h3>
        <div class="detail-content">
          <div class="datetime-info">
            <div class="datetime-main">
              <h4 class="datetime-date">{{ formatBookingDate() }}</h4>
              <p class="datetime-time">{{ formatBookingTime() }}</p>
            </div>
            <div class="datetime-meta">
              <span class="meta-item">
                <ClockIcon class="w-4 h-4" />
                Forventet varighed: {{ selectedService?.duration_formatted }}
              </span>
              <span
                v-if="estimatedEndTime"
                class="meta-item"
              >
                Forventet sluttid: {{ estimatedEndTime }}
              </span>
            </div>
          </div>
        </div>
      </div>

      <!-- Customer Information -->
      <div class="detail-section">
        <h3 class="detail-title">
          <UserIcon class="w-5 h-5" />
          Dine oplysninger
        </h3>
        <div class="detail-content">
          <div class="customer-info">
            <div class="customer-name">
              {{ customerFullName }}
            </div>
            <div class="customer-contact">
              <a
                :href="`mailto:${customer?.email}`"
                class="contact-link"
              >
                <EnvelopeIcon class="w-4 h-4" />
                {{ customer?.email }}
              </a>
              <a
                :href="`tel:${customer?.phone}`"
                class="contact-link"
              >
                <PhoneIcon class="w-4 h-4" />
                {{ customer?.phone }}
              </a>
            </div>
            <div
              v-if="customer?.notes"
              class="customer-notes"
            >
              <h5 class="notes-title">Bemærkninger:</h5>
              <p class="notes-text">{{ customer.notes }}</p>
            </div>
          </div>
        </div>
      </div>

      <!-- Pricing Information -->
      <div class="detail-section pricing-section">
        <h3 class="detail-title">
          <CurrencyDollarIcon class="w-5 h-5" />
          Pris
        </h3>
        <div class="detail-content">
          <div class="pricing-breakdown">
            <div class="pricing-item">
              <span class="pricing-label">{{ selectedService?.name }}</span>
              <span class="pricing-value">{{ selectedService?.price_formatted }}</span>
            </div>
            <!-- Add any additional fees here if needed -->
            <div class="pricing-total">
              <span class="total-label">I alt at betale</span>
              <span class="total-value">{{ selectedService?.price_formatted }}</span>
            </div>
          </div>
          <div class="pricing-note">
            <InformationCircleIcon class="w-4 h-4 text-blue-500" />
            <span class="note-text">
              Betaling sker ved fremmøde. Alle priser er inkl. moms.
            </span>
          </div>
        </div>
      </div>
    </div>

    <!-- Important Information -->
    <div class="important-info">
      <h3 class="info-title">
        <ExclamationTriangleIcon class="w-5 h-5 text-amber-600" />
        Vigtigt at læse
      </h3>
      <div class="info-content">
        <div class="info-item">
          <h4 class="info-item-title">Afbestilling</h4>
          <p class="info-item-text">
            Du kan afbestille eller ændre din booking indtil
            {{ cancellationDeadline }} før det planlagte tidspunkt.
          </p>
        </div>
        <div class="info-item">
          <h4 class="info-item-title">Fremmøde</h4>
          <p class="info-item-text">
            Mød venligst op 5-10 minutter før dit planlagte tidspunkt.
          </p>
        </div>
        <div class="info-item">
          <h4 class="info-item-title">Påklædning</h4>
          <p class="info-item-text">
            Kom i behageligt tøj, og husk at medbringe eventuelle produkter
            hvis det er aftalt på forhånd.
          </p>
        </div>
      </div>
    </div>

    <!-- Terms and Conditions -->
    <div class="terms-section">
      <div class="terms-content">
        <p class="terms-text">
          Ved at bekræfte accepterer du vores
          <a
            v-if="tenantConfig?.booking_settings.terms_url"
            :href="tenantConfig.booking_settings.terms_url"
            target="_blank"
            rel="noopener noreferrer"
            class="terms-link"
          >
            vilkår og betingelser
          </a>
          <span v-else>vilkår og betingelser</span>
          samt vores
          <a
            :href="tenantConfig?.booking_settings.gdpr_policy_url || '#'"
            target="_blank"
            rel="noopener noreferrer"
            class="terms-link"
          >
            privatlivspolitik
          </a>.
        </p>
      </div>
    </div>

    <!-- Error Display -->
    <ErrorAlert
      v-if="submissionError"
      type="error"
      title="Booking fejlede"
      :message="submissionError.message"
      :retry-action="handleRetryBooking"
      dismissible
      @dismiss="clearSubmissionError"
    />

    <!-- Navigation Buttons -->
    <div class="section-actions">
      <button
        type="button"
        class="btn btn-secondary"
        :disabled="isSubmitting"
        @click="handleBack"
      >
        <ChevronLeftIcon class="w-5 h-5 mr-2" />
        Tilbage til oplysninger
      </button>

      <button
        type="button"
        class="btn btn-primary btn-lg"
        :disabled="isSubmitting || !canSubmit"
        @click="handleConfirmBooking"
      >
        <LoadingSpinner
          v-if="isSubmitting"
          size="sm"
          color="white"
          inline
        />
        <template v-else>
          <CheckIcon class="w-5 h-5 mr-2" />
          Bekræft booking
        </template>
      </button>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import {
  WrenchScrewdriverIcon,
  MapPinIcon,
  CalendarDaysIcon,
  UserIcon,
  CurrencyDollarIcon,
  ClockIcon,
  PhoneIcon,
  EnvelopeIcon,
  InformationCircleIcon,
  ExclamationTriangleIcon,
  ChevronLeftIcon,
  CheckIcon
} from '@heroicons/vue/24/outline'
import { useBookingStore } from '@/stores/booking'
import LoadingSpinner from '@/components/base/LoadingSpinner.vue'
import ErrorAlert from '@/components/base/ErrorAlert.vue'
import { formatDate, formatTime, formatDateTime } from '@/utils/datetime'
import type { Location } from '@/types/booking'

const bookingStore = useBookingStore()

// Computed properties
const selectedService = computed(() => bookingStore.selectedService)
const selectedLocation = computed(() => bookingStore.selectedLocation)
const selectedDate = computed(() => bookingStore.selectedDate)
const selectedTime = computed(() => bookingStore.selectedTime)
const selectedSlot = computed(() => bookingStore.selectedSlot)
const customer = computed(() => bookingStore.customer)
const tenantConfig = computed(() => bookingStore.tenantConfig)
const isSubmitting = computed(() => bookingStore.isSubmitting)
const submissionError = computed(() => bookingStore.submissionError)

const customerFullName = computed(() => {
  if (!customer.value?.first_name || !customer.value?.last_name) return ''
  return `${customer.value.first_name} ${customer.value.last_name}`
})

const estimatedEndTime = computed(() => {
  if (!selectedTime.value || !selectedService.value?.duration) return null

  const [hours, minutes] = selectedTime.value.split(':').map(Number)
  const startTime = new Date()
  startTime.setHours(hours, minutes, 0, 0)

  const endTime = new Date(startTime.getTime() + selectedService.value.duration * 60000)
  return formatTime(endTime.toISOString())
})

const cancellationDeadline = computed(() => {
  const hours = tenantConfig.value?.booking_settings.cancellation_window_hours || 24
  return `${hours} timer`
})

const canSubmit = computed(() => {
  return !!(
    selectedService.value &&
    selectedDate.value &&
    selectedTime.value &&
    customer.value?.first_name &&
    customer.value?.last_name &&
    customer.value?.email &&
    customer.value?.phone &&
    customer.value?.gdpr_consent
  )
})

// Methods
function formatAddress(location: Location): string {
  const parts = [location.address]

  if (location.postal_code && location.city) {
    parts.push(`${location.postal_code} ${location.city}`)
  } else if (location.city) {
    parts.push(location.city)
  }

  return parts.join(', ')
}

function formatBookingDate(): string {
  if (!selectedDate.value) return ''
  return formatDate(selectedDate.value, 'EEEE d. MMMM yyyy')
}

function formatBookingTime(): string {
  if (!selectedTime.value) return ''
  return `Kl. ${selectedTime.value}`
}

function handleBack() {
  bookingStore.previousStep()
}

async function handleConfirmBooking() {
  try {
    await bookingStore.submitBooking()
    bookingStore.nextStep() // Go to confirmation page
  } catch (error) {
    console.error('Booking submission failed:', error)
    // Error is already stored in the booking store
  }
}

async function handleRetryBooking() {
  await handleConfirmBooking()
}

function clearSubmissionError() {
  // This would clear the submission error in the store
  // bookingStore.clearSubmissionError()
}
</script>

<style scoped>
.booking-summary {
  @apply space-y-8 max-w-4xl mx-auto;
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

.booking-details {
  @apply space-y-6;
}

.detail-section {
  @apply bg-white border border-neutral-200 rounded-lg overflow-hidden;
}

.detail-title {
  @apply flex items-center gap-2 px-6 py-4 bg-neutral-50 border-b border-neutral-200 font-semibold text-neutral-900;
}

.detail-content {
  @apply p-6;
}

/* Service Information */
.service-info {
  @apply space-y-3;
}

.service-name {
  @apply text-lg font-semibold text-neutral-900;
}

.service-description {
  @apply text-neutral-600;
}

.service-meta {
  @apply flex gap-4;
}

.meta-item {
  @apply flex items-center gap-1 text-sm text-neutral-600;
}

/* Location Information */
.location-info {
  @apply space-y-3;
}

.location-name {
  @apply text-lg font-semibold text-neutral-900;
}

.location-address {
  @apply text-neutral-600;
}

.location-contact {
  @apply flex gap-4;
}

.contact-link {
  @apply flex items-center gap-1 text-primary-600 hover:text-primary-700 transition-colors duration-200 text-sm;
}

/* DateTime Information */
.datetime-info {
  @apply space-y-3;
}

.datetime-main {
  @apply border-b border-neutral-200 pb-3;
}

.datetime-date {
  @apply text-lg font-semibold text-neutral-900;
}

.datetime-time {
  @apply text-primary-600 font-medium;
}

.datetime-meta {
  @apply space-y-1;
}

/* Customer Information */
.customer-info {
  @apply space-y-3;
}

.customer-name {
  @apply text-lg font-semibold text-neutral-900;
}

.customer-contact {
  @apply flex gap-4;
}

.customer-notes {
  @apply bg-neutral-50 border border-neutral-200 rounded-lg p-4;
}

.notes-title {
  @apply font-medium text-neutral-900 mb-2;
}

.notes-text {
  @apply text-neutral-700 text-sm;
}

/* Pricing Information */
.pricing-section {
  @apply border-primary-200 bg-primary-50;
}

.pricing-breakdown {
  @apply space-y-3;
}

.pricing-item {
  @apply flex justify-between items-center;
}

.pricing-label {
  @apply text-neutral-700;
}

.pricing-value {
  @apply font-medium text-neutral-900;
}

.pricing-total {
  @apply flex justify-between items-center border-t border-primary-200 pt-3 text-lg font-semibold text-primary-900;
}

.total-label,
.total-value {
  @apply text-primary-900;
}

.pricing-note {
  @apply flex items-start gap-2 mt-4 text-sm text-blue-700 bg-blue-50 border border-blue-200 rounded-lg p-3;
}

.note-text {
  @apply leading-relaxed;
}

/* Important Information */
.important-info {
  @apply bg-amber-50 border border-amber-200 rounded-lg p-6;
}

.info-title {
  @apply flex items-center gap-2 font-semibold text-amber-900 mb-4;
}

.info-content {
  @apply space-y-4;
}

.info-item {
  @apply space-y-1;
}

.info-item-title {
  @apply font-medium text-amber-900;
}

.info-item-text {
  @apply text-amber-800 text-sm;
}

/* Terms Section */
.terms-section {
  @apply bg-neutral-50 border border-neutral-200 rounded-lg p-4;
}

.terms-text {
  @apply text-sm text-neutral-600 text-center;
}

.terms-link {
  @apply text-primary-600 hover:text-primary-700 underline;
}

.section-actions {
  @apply flex justify-between items-center pt-6;
}

/* Responsive adjustments */
@media (max-width: 640px) {
  .service-meta,
  .location-contact,
  .customer-contact {
    @apply flex-col gap-2;
  }

  .section-actions {
    @apply flex-col gap-4;
  }

  .section-actions .btn {
    @apply w-full;
  }
}

/* Print styles */
@media print {
  .booking-summary {
    @apply space-y-4;
  }

  .detail-section {
    @apply shadow-none border border-neutral-400;
  }

  .section-actions,
  .important-info {
    @apply hidden;
  }

  .pricing-note {
    @apply border border-neutral-400;
  }
}

/* High contrast mode */
@media (prefers-contrast: high) {
  .detail-section {
    @apply border-2;
  }

  .contact-link,
  .terms-link {
    @apply text-blue-800 underline;
  }
}
</style>