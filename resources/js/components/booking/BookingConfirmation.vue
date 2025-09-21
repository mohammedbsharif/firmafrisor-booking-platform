<template>
  <div class="booking-confirmation">
    <!-- Success Header -->
    <div class="confirmation-header">
      <div class="success-icon">
        <CheckCircleIcon class="w-16 h-16 text-green-600" />
      </div>
      <h1 class="confirmation-title">
        Din booking er bekræftet!
      </h1>
      <p class="confirmation-subtitle">
        Vi har sendt en bekræftelse til {{ finalBooking?.customer.email }}
      </p>
    </div>

    <!-- Booking Details Card -->
    <div class="booking-card">
      <div class="booking-header">
        <h2 class="booking-title">
          Booking detaljer
        </h2>
        <div class="booking-id">
          <span class="id-label">Booking ID:</span>
          <span class="id-value">{{ finalBooking?.uuid }}</span>
        </div>
      </div>

      <div class="booking-content">
        <!-- Service Information -->
        <div class="booking-section">
          <h3 class="section-title">
            <WrenchScrewdriverIcon class="w-5 h-5" />
            Service
          </h3>
          <div class="section-content">
            <div class="service-details">
              <h4 class="service-name">{{ finalBooking?.service.name }}</h4>
              <div class="service-meta">
                <span class="meta-item">
                  <ClockIcon class="w-4 h-4" />
                  {{ finalBooking?.service.duration_formatted }}
                </span>
                <span class="meta-item">
                  <CurrencyDollarIcon class="w-4 h-4" />
                  {{ finalBooking?.service.price_formatted }}
                </span>
              </div>
            </div>
          </div>
        </div>

        <!-- Location Information -->
        <div
          v-if="finalBooking?.location"
          class="booking-section"
        >
          <h3 class="section-title">
            <MapPinIcon class="w-5 h-5" />
            Lokation
          </h3>
          <div class="section-content">
            <div class="location-details">
              <h4 class="location-name">{{ finalBooking.location.name }}</h4>
              <p class="location-address">
                {{ formatAddress(finalBooking.location) }}
              </p>
              <div
                v-if="finalBooking.location.phone"
                class="location-contact"
              >
                <a
                  :href="`tel:${finalBooking.location.phone}`"
                  class="contact-link"
                >
                  <PhoneIcon class="w-4 h-4" />
                  {{ finalBooking.location.phone }}
                </a>
              </div>
            </div>
          </div>
        </div>

        <!-- Date & Time Information -->
        <div class="booking-section">
          <h3 class="section-title">
            <CalendarDaysIcon class="w-5 h-5" />
            Dato og tid
          </h3>
          <div class="section-content">
            <div class="datetime-details">
              <div class="datetime-main">
                <h4 class="datetime-date">{{ formatBookingDate() }}</h4>
                <p class="datetime-time">{{ formatBookingTime() }}</p>
              </div>
              <div class="datetime-countdown">
                <ClockIcon class="w-4 h-4" />
                <span>{{ timeUntilBooking }}</span>
              </div>
            </div>
          </div>
        </div>

        <!-- Customer Information -->
        <div class="booking-section">
          <h3 class="section-title">
            <UserIcon class="w-5 h-5" />
            Kunde
          </h3>
          <div class="section-content">
            <div class="customer-details">
              <h4 class="customer-name">{{ customerFullName }}</h4>
              <div class="customer-contact">
                <span class="contact-item">
                  <EnvelopeIcon class="w-4 h-4" />
                  {{ finalBooking?.customer.email }}
                </span>
                <span class="contact-item">
                  <PhoneIcon class="w-4 h-4" />
                  {{ finalBooking?.customer.phone }}
                </span>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Action Buttons -->
    <div class="confirmation-actions">
      <!-- Add to Calendar -->
      <div class="calendar-actions">
        <h3 class="actions-title">
          Tilføj til kalender
        </h3>
        <div class="calendar-buttons">
          <a
            :href="googleCalendarUrl"
            target="_blank"
            rel="noopener noreferrer"
            class="calendar-btn google-calendar"
          >
            <CalendarDaysIcon class="w-5 h-5" />
            Google Calendar
          </a>
          <a
            :href="outlookCalendarUrl"
            target="_blank"
            rel="noopener noreferrer"
            class="calendar-btn outlook-calendar"
          >
            <CalendarDaysIcon class="w-5 h-5" />
            Outlook
          </a>
          <button
            type="button"
            class="calendar-btn ics-download"
            @click="downloadICSFile"
          >
            <ArrowDownTrayIcon class="w-5 h-5" />
            Download .ics
          </button>
        </div>
      </div>

      <!-- Management Actions -->
      <div class="management-actions">
        <h3 class="actions-title">
          Administrer booking
        </h3>
        <div class="management-buttons">
          <button
            v-if="canReschedule"
            type="button"
            class="management-btn reschedule-btn"
            @click="handleReschedule"
          >
            <ArrowPathIcon class="w-5 h-5" />
            Flyt booking
          </button>
          <button
            v-if="canCancel"
            type="button"
            class="management-btn cancel-btn"
            @click="handleCancel"
          >
            <XMarkIcon class="w-5 h-5" />
            Aflys booking
          </button>
        </div>
      </div>
    </div>

    <!-- Next Steps Information -->
    <div class="next-steps">
      <h3 class="next-steps-title">
        <InformationCircleIcon class="w-5 h-5" />
        Næste skridt
      </h3>
      <div class="next-steps-content">
        <div class="step-item">
          <div class="step-icon">
            <EnvelopeIcon class="w-5 h-5 text-blue-600" />
          </div>
          <div class="step-content">
            <h4 class="step-title">Bekræftelse sendt</h4>
            <p class="step-description">
              Du modtager en bekræftelsesmail med alle detaljer om din booking.
            </p>
          </div>
        </div>

        <div class="step-item">
          <div class="step-icon">
            <BellIcon class="w-5 h-5 text-yellow-600" />
          </div>
          <div class="step-content">
            <h4 class="step-title">Påmindelse</h4>
            <p class="step-description">
              Vi sender dig en påmindelse {{ reminderTime }} før din aftale.
            </p>
          </div>
        </div>

        <div class="step-item">
          <div class="step-icon">
            <MapPinIcon class="w-5 h-5 text-green-600" />
          </div>
          <div class="step-content">
            <h4 class="step-title">Fremmøde</h4>
            <p class="step-description">
              Mød op 5-10 minutter før dit planlagte tidspunkt på den valgte lokation.
            </p>
          </div>
        </div>
      </div>
    </div>

    <!-- Contact Information -->
    <div class="contact-info">
      <h3 class="contact-title">
        Spørgsmål til din booking?
      </h3>
      <p class="contact-description">
        Kontakt os hvis du har spørgsmål eller har brug for at ændre noget.
      </p>
      <div class="contact-methods">
        <a
          v-if="tenantConfig?.contact_phone"
          :href="`tel:${tenantConfig.contact_phone}`"
          class="contact-method"
        >
          <PhoneIcon class="w-5 h-5" />
          {{ tenantConfig.contact_phone }}
        </a>
        <a
          :href="`mailto:${tenantConfig?.contact_email}`"
          class="contact-method"
        >
          <EnvelopeIcon class="w-5 h-5" />
          {{ tenantConfig?.contact_email }}
        </a>
      </div>
    </div>

    <!-- New Booking Button -->
    <div class="new-booking-section">
      <button
        type="button"
        class="btn btn-primary btn-lg"
        @click="handleNewBooking"
      >
        <PlusIcon class="w-5 h-5 mr-2" />
        Book en ny tid
      </button>
    </div>

    <!-- Cancellation Modal -->
    <CancellationModal
      v-if="showCancelModal"
      :booking="finalBooking"
      @cancel="handleCancelConfirm"
      @close="showCancelModal = false"
    />

    <!-- Reschedule Modal -->
    <RescheduleModal
      v-if="showRescheduleModal"
      :booking="finalBooking"
      @reschedule="handleRescheduleConfirm"
      @close="showRescheduleModal = false"
    />
  </div>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import {
  CheckCircleIcon,
  WrenchScrewdriverIcon,
  MapPinIcon,
  CalendarDaysIcon,
  UserIcon,
  CurrencyDollarIcon,
  ClockIcon,
  PhoneIcon,
  EnvelopeIcon,
  InformationCircleIcon,
  BellIcon,
  ArrowDownTrayIcon,
  ArrowPathIcon,
  XMarkIcon,
  PlusIcon
} from '@heroicons/vue/24/outline'
import { useBookingStore } from '@/stores/booking'
import { formatDate, formatTime, formatDateTime, getRelativeTime } from '@/utils/datetime'
import type { Location } from '@/types/booking'

const bookingStore = useBookingStore()

// Component state
const showCancelModal = ref(false)
const showRescheduleModal = ref(false)

// Computed properties
const finalBooking = computed(() => bookingStore.finalBooking)
const tenantConfig = computed(() => bookingStore.tenantConfig)

const customerFullName = computed(() => {
  if (!finalBooking.value?.customer) return ''
  const { first_name, last_name } = finalBooking.value.customer
  return `${first_name} ${last_name}`
})

const timeUntilBooking = computed(() => {
  if (!finalBooking.value?.scheduled_at) return ''
  return getRelativeTime(finalBooking.value.scheduled_at)
})

const reminderTime = computed(() => {
  const hours = tenantConfig.value?.booking_settings.reminder_hours_before?.[0] || 24
  return `${hours} timer`
})

const canCancel = computed(() => {
  if (!finalBooking.value || !tenantConfig.value) return false

  const bookingTime = new Date(finalBooking.value.scheduled_at)
  const now = new Date()
  const cancelWindowHours = tenantConfig.value.booking_settings.cancellation_window_hours || 24
  const cancelDeadline = new Date(bookingTime.getTime() - cancelWindowHours * 60 * 60 * 1000)

  return now < cancelDeadline && finalBooking.value.status === 'confirmed'
})

const canReschedule = computed(() => {
  if (!finalBooking.value || !tenantConfig.value) return false

  const bookingTime = new Date(finalBooking.value.scheduled_at)
  const now = new Date()
  const rescheduleWindowHours = tenantConfig.value.booking_settings.reschedule_window_hours || 24
  const rescheduleDeadline = new Date(bookingTime.getTime() - rescheduleWindowHours * 60 * 60 * 1000)

  return now < rescheduleDeadline && finalBooking.value.status === 'confirmed'
})

// Calendar URLs
const googleCalendarUrl = computed(() => {
  if (!finalBooking.value) return ''

  const startTime = new Date(finalBooking.value.scheduled_at)
  const endTime = new Date(finalBooking.value.estimated_end_at)

  const formatDateForGoogle = (date: Date) => {
    return date.toISOString().replace(/[-:]/g, '').split('.')[0] + 'Z'
  }

  const params = new URLSearchParams({
    action: 'TEMPLATE',
    text: `${tenantConfig.value?.name} - ${finalBooking.value.service.name}`,
    dates: `${formatDateForGoogle(startTime)}/${formatDateForGoogle(endTime)}`,
    details: `Booking hos ${tenantConfig.value?.name}\n\nService: ${finalBooking.value.service.name}\nPris: ${finalBooking.value.service.price_formatted}\nBooking ID: ${finalBooking.value.uuid}`,
    location: finalBooking.value.location ? formatAddress(finalBooking.value.location) : ''
  })

  return `https://calendar.google.com/calendar/render?${params.toString()}`
})

const outlookCalendarUrl = computed(() => {
  if (!finalBooking.value) return ''

  const startTime = new Date(finalBooking.value.scheduled_at)
  const endTime = new Date(finalBooking.value.estimated_end_at)

  const params = new URLSearchParams({
    path: '/calendar/action/compose',
    rru: 'addevent',
    subject: `${tenantConfig.value?.name} - ${finalBooking.value.service.name}`,
    startdt: startTime.toISOString(),
    enddt: endTime.toISOString(),
    body: `Booking hos ${tenantConfig.value?.name}\n\nService: ${finalBooking.value.service.name}\nPris: ${finalBooking.value.service.price_formatted}\nBooking ID: ${finalBooking.value.uuid}`,
    location: finalBooking.value.location ? formatAddress(finalBooking.value.location) : ''
  })

  return `https://outlook.live.com/calendar/0/deeplink/compose?${params.toString()}`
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
  if (!finalBooking.value?.scheduled_at) return ''
  return formatDate(finalBooking.value.scheduled_at, 'EEEE d. MMMM yyyy')
}

function formatBookingTime(): string {
  if (!finalBooking.value?.scheduled_at) return ''
  return `Kl. ${formatTime(finalBooking.value.scheduled_at)}`
}

function downloadICSFile() {
  if (!finalBooking.value) return

  const startTime = new Date(finalBooking.value.scheduled_at)
  const endTime = new Date(finalBooking.value.estimated_end_at)

  const formatDateForICS = (date: Date) => {
    return date.toISOString().replace(/[-:]/g, '').split('.')[0] + 'Z'
  }

  const icsContent = [
    'BEGIN:VCALENDAR',
    'VERSION:2.0',
    'PRODID:-//firmafrisor//booking//EN',
    'BEGIN:VEVENT',
    `UID:${finalBooking.value.uuid}@firmafrisor.dk`,
    `DTSTART:${formatDateForICS(startTime)}`,
    `DTEND:${formatDateForICS(endTime)}`,
    `SUMMARY:${tenantConfig.value?.name} - ${finalBooking.value.service.name}`,
    `DESCRIPTION:Booking hos ${tenantConfig.value?.name}\\n\\nService: ${finalBooking.value.service.name}\\nPris: ${finalBooking.value.service.price_formatted}\\nBooking ID: ${finalBooking.value.uuid}`,
    finalBooking.value.location ? `LOCATION:${formatAddress(finalBooking.value.location)}` : '',
    'END:VEVENT',
    'END:VCALENDAR'
  ].filter(Boolean).join('\r\n')

  const blob = new Blob([icsContent], { type: 'text/calendar' })
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = `booking-${finalBooking.value.uuid}.ics`
  document.body.appendChild(link)
  link.click()
  document.body.removeChild(link)
  URL.revokeObjectURL(url)
}

function handleReschedule() {
  showRescheduleModal.value = true
}

function handleCancel() {
  showCancelModal.value = true
}

function handleCancelConfirm() {
  showCancelModal.value = false
  // Handle cancellation logic
}

function handleRescheduleConfirm() {
  showRescheduleModal.value = false
  // Handle rescheduling logic
}

function handleNewBooking() {
  bookingStore.resetBookingFlow()
}
</script>

<style scoped>
.booking-confirmation {
  @apply space-y-8 max-w-4xl mx-auto;
}

.confirmation-header {
  @apply text-center space-y-4;
}

.success-icon {
  @apply flex justify-center;
}

.confirmation-title {
  @apply text-3xl font-heading font-bold text-neutral-900;
}

.confirmation-subtitle {
  @apply text-lg text-neutral-600;
}

.booking-card {
  @apply bg-white border border-neutral-200 rounded-xl shadow-soft overflow-hidden;
}

.booking-header {
  @apply px-6 py-4 bg-green-50 border-b border-green-200 flex justify-between items-center;
}

.booking-title {
  @apply text-lg font-semibold text-green-900;
}

.booking-id {
  @apply text-sm;
}

.id-label {
  @apply text-green-700;
}

.id-value {
  @apply font-mono font-medium text-green-900;
}

.booking-content {
  @apply p-6 space-y-6;
}

.booking-section {
  @apply border-b border-neutral-200 pb-6 last:border-b-0 last:pb-0;
}

.section-title {
  @apply flex items-center gap-2 font-semibold text-neutral-900 mb-3;
}

.section-content {
  @apply ml-7;
}

/* Service Details */
.service-details {
  @apply space-y-2;
}

.service-name {
  @apply text-lg font-semibold text-neutral-900;
}

.service-meta {
  @apply flex gap-4;
}

.meta-item {
  @apply flex items-center gap-1 text-sm text-neutral-600;
}

/* Location Details */
.location-details {
  @apply space-y-2;
}

.location-name {
  @apply text-lg font-semibold text-neutral-900;
}

.location-address {
  @apply text-neutral-600;
}

.location-contact {
  @apply mt-2;
}

.contact-link {
  @apply inline-flex items-center gap-1 text-primary-600 hover:text-primary-700 transition-colors duration-200 text-sm;
}

/* DateTime Details */
.datetime-details {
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

.datetime-countdown {
  @apply flex items-center gap-2 text-green-600 font-medium;
}

/* Customer Details */
.customer-details {
  @apply space-y-2;
}

.customer-name {
  @apply text-lg font-semibold text-neutral-900;
}

.customer-contact {
  @apply space-y-1;
}

.contact-item {
  @apply flex items-center gap-2 text-sm text-neutral-600;
}

/* Confirmation Actions */
.confirmation-actions {
  @apply grid gap-8 lg:grid-cols-2;
}

.calendar-actions,
.management-actions {
  @apply space-y-4;
}

.actions-title {
  @apply font-semibold text-neutral-900;
}

.calendar-buttons,
.management-buttons {
  @apply space-y-3;
}

.calendar-btn,
.management-btn {
  @apply flex items-center gap-2 px-4 py-3 border border-neutral-300 rounded-lg text-neutral-700 hover:bg-neutral-50 hover:border-neutral-400 transition-colors duration-200 w-full;
}

.google-calendar:hover {
  @apply bg-blue-50 border-blue-300 text-blue-700;
}

.outlook-calendar:hover {
  @apply bg-indigo-50 border-indigo-300 text-indigo-700;
}

.ics-download:hover {
  @apply bg-green-50 border-green-300 text-green-700;
}

.reschedule-btn:hover {
  @apply bg-yellow-50 border-yellow-300 text-yellow-700;
}

.cancel-btn:hover {
  @apply bg-red-50 border-red-300 text-red-700;
}

/* Next Steps */
.next-steps {
  @apply bg-blue-50 border border-blue-200 rounded-lg p-6;
}

.next-steps-title {
  @apply flex items-center gap-2 font-semibold text-blue-900 mb-4;
}

.next-steps-content {
  @apply space-y-4;
}

.step-item {
  @apply flex gap-4;
}

.step-icon {
  @apply flex-shrink-0 w-10 h-10 rounded-full bg-white flex items-center justify-center;
}

.step-content {
  @apply flex-1;
}

.step-title {
  @apply font-medium text-blue-900 mb-1;
}

.step-description {
  @apply text-blue-800 text-sm;
}

/* Contact Info */
.contact-info {
  @apply text-center space-y-4;
}

.contact-title {
  @apply text-lg font-semibold text-neutral-900;
}

.contact-description {
  @apply text-neutral-600;
}

.contact-methods {
  @apply flex justify-center gap-6;
}

.contact-method {
  @apply flex items-center gap-2 text-primary-600 hover:text-primary-700 transition-colors duration-200;
}

.new-booking-section {
  @apply text-center border-t border-neutral-200 pt-8;
}

/* Responsive adjustments */
@media (max-width: 1023px) {
  .confirmation-actions {
    @apply grid-cols-1;
  }
}

@media (max-width: 640px) {
  .booking-header {
    @apply flex-col gap-2 items-start;
  }

  .service-meta,
  .contact-methods {
    @apply flex-col gap-2;
  }
}

/* Print styles */
@media print {
  .booking-confirmation {
    @apply space-y-4;
  }

  .confirmation-actions,
  .new-booking-section {
    @apply hidden;
  }

  .booking-card {
    @apply shadow-none border border-neutral-400;
  }
}
</style>