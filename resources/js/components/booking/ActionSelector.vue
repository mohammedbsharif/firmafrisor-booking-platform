<template>
  <div class="min-h-screen bg-gray-50 py-4 px-4 sm:px-6 lg:px-8">
    <!-- Header -->
    <div class="max-w-2xl mx-auto text-center mb-8">
      <h1 class="text-3xl font-bold text-gray-900 mb-2">
        Administrer din booking
      </h1>
      <p class="text-gray-600">
        Vælg hvad du vil gøre med din booking
      </p>
    </div>

    <!-- Loading State -->
    <div v-if="loading" class="max-w-2xl mx-auto">
      <div class="bg-white rounded-lg shadow p-8 text-center">
        <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-blue-500 mx-auto mb-4"></div>
        <p class="text-gray-600">Indlæser...</p>
      </div>
    </div>

    <!-- Error State -->
    <div v-else-if="error" class="max-w-2xl mx-auto">
      <div class="bg-red-50 border border-red-200 rounded-lg p-6">
        <div class="flex items-center mb-4">
          <svg class="h-6 w-6 text-red-500 mr-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.962-.833-2.732 0L3.082 16.5c-.77.833.192 2.5 1.732 2.5z" />
          </svg>
          <h3 class="text-lg font-medium text-red-800">Fejl</h3>
        </div>
        <p class="text-red-700 mb-4">{{ error.message }}</p>
        <div class="flex space-x-3">
          <button
            @click="loadBookingData"
            class="bg-red-600 text-white px-4 py-2 rounded-md hover:bg-red-700 transition"
          >
            Prøv igen
          </button>
          <a
            href="#"
            class="bg-gray-600 text-white px-4 py-2 rounded-md hover:bg-gray-700 transition"
            @click="contactSupport"
          >
            Kontakt support
          </a>
        </div>
      </div>
    </div>

    <!-- Main Interface -->
    <div v-else class="max-w-2xl mx-auto space-y-6">
      <!-- Current Booking Info -->
      <div class="bg-white rounded-lg shadow p-6">
        <h2 class="text-lg font-medium text-gray-900 mb-4">Din booking</h2>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div>
            <p class="text-sm text-gray-500">Booking nummer</p>
            <p class="font-medium">{{ booking.booking_number }}</p>
          </div>
          <div>
            <p class="text-sm text-gray-500">Service</p>
            <p class="font-medium">{{ booking.service?.name }}</p>
          </div>
          <div>
            <p class="text-sm text-gray-500">Tid</p>
            <p class="font-medium">{{ formatDateTime(booking.start_time) }}</p>
          </div>
          <div>
            <p class="text-sm text-gray-500">Status</p>
            <span :class="getStatusClasses(booking.status)" class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium">
              {{ getStatusText(booking.status) }}
            </span>
          </div>
          <div v-if="booking.location">
            <p class="text-sm text-gray-500">Lokation</p>
            <p class="font-medium">{{ booking.location.name }}</p>
          </div>
          <div v-if="booking.assigned_staff">
            <p class="text-sm text-gray-500">Medarbejder</p>
            <p class="font-medium">{{ booking.assigned_staff.name }}</p>
          </div>
        </div>
      </div>

      <!-- Action Options -->
      <div class="grid grid-cols-1 md:grid-cols-2 gap-6">

        <!-- Reschedule Option -->
        <div class="bg-white rounded-lg shadow overflow-hidden">
          <div class="p-6">
            <div class="flex items-center mb-4">
              <div class="flex-shrink-0">
                <svg class="h-8 w-8 text-blue-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                </svg>
              </div>
              <div class="ml-4">
                <h3 class="text-lg font-medium text-gray-900">Flyt booking</h3>
                <p class="text-sm text-gray-500">Vælg en ny tid for din booking</p>
              </div>
            </div>

            <div v-if="canReschedule.allowed" class="space-y-3">
              <div class="text-sm text-gray-600">
                <p>• Du kan flytte bookingen {{ rescheduleInfo.remaining }} gange mere</p>
                <p>• Skal ske senest {{ rescheduleInfo.deadline }}</p>
              </div>
              <button
                @click="goToReschedule"
                class="w-full bg-blue-600 text-white px-4 py-2 rounded-md hover:bg-blue-700 transition"
              >
                Flyt booking
              </button>
            </div>

            <div v-else class="space-y-3">
              <div class="bg-gray-50 rounded-md p-3">
                <p class="text-sm text-gray-600">{{ canReschedule.reason }}</p>
              </div>
              <button
                disabled
                class="w-full bg-gray-300 text-gray-500 px-4 py-2 rounded-md cursor-not-allowed"
              >
                Kan ikke flyttes
              </button>
            </div>
          </div>
        </div>

        <!-- Cancel Option -->
        <div class="bg-white rounded-lg shadow overflow-hidden">
          <div class="p-6">
            <div class="flex items-center mb-4">
              <div class="flex-shrink-0">
                <svg class="h-8 w-8 text-red-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
              </div>
              <div class="ml-4">
                <h3 class="text-lg font-medium text-gray-900">Aflys booking</h3>
                <p class="text-sm text-gray-500">Aflys din booking permanent</p>
              </div>
            </div>

            <div v-if="canCancel.allowed" class="space-y-3">
              <div class="text-sm text-gray-600">
                <p v-if="cancellationInfo.refund_applicable">
                  • Refusion: {{ cancellationInfo.refund_amount }} DKK
                </p>
                <p v-else>• Ingen refusion</p>
                <p v-if="cancellationInfo.deadline">
                  • Deadline: {{ cancellationInfo.deadline }}
                </p>
              </div>
              <button
                @click="goToCancel"
                class="w-full bg-red-600 text-white px-4 py-2 rounded-md hover:bg-red-700 transition"
              >
                Aflys booking
              </button>
            </div>

            <div v-else class="space-y-3">
              <div class="bg-gray-50 rounded-md p-3">
                <p class="text-sm text-gray-600">{{ canCancel.reason }}</p>
              </div>
              <button
                disabled
                class="w-full bg-gray-300 text-gray-500 px-4 py-2 rounded-md cursor-not-allowed"
              >
                Kan ikke aflyses
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- Additional Information -->
      <div class="bg-blue-50 border border-blue-200 rounded-lg p-4">
        <div class="flex items-start">
          <svg class="h-5 w-5 text-blue-500 mt-0.5 mr-3 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
          </svg>
          <div class="text-sm text-blue-700">
            <p class="font-medium mb-1">Hjælp og support</p>
            <p>Har du spørgsmål eller problemer med din booking? Kontakt os gerne på telefon eller email.</p>
            <button
              @click="contactSupport"
              class="text-blue-600 hover:text-blue-800 underline mt-1"
            >
              Kontakt support
            </button>
          </div>
        </div>
      </div>

      <!-- Quick Actions -->
      <div class="bg-white rounded-lg shadow p-6">
        <h3 class="text-lg font-medium text-gray-900 mb-4">Andre handlinger</h3>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <button
            @click="addToCalendar"
            class="flex items-center justify-center px-4 py-2 border border-gray-300 rounded-md shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50"
          >
            <svg class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
            </svg>
            Tilføj til kalender
          </button>
          <button
            @click="shareBooking"
            class="flex items-center justify-center px-4 py-2 border border-gray-300 rounded-md shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50"
          >
            <svg class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.684 13.342C8.886 12.938 9 12.482 9 12c0-.482-.114-.938-.316-1.342m0 2.684a3 3 0 110-2.684m0 2.684l6.632 3.316m-6.632-6l6.632-3.316m0 0a3 3 0 105.367-2.684 3 3 0 00-5.367 2.684zm0 9.316a3 3 0 105.367 2.684 3 3 0 00-5.367-2.684z" />
            </svg>
            Del booking
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted, computed } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import axios from 'axios'

const router = useRouter()
const route = useRoute()

// Reactive data
const loading = ref(true)
const error = ref(null)

const booking = ref(null)
const canReschedule = ref({ allowed: false, reason: '' })
const canCancel = ref({ allowed: false, reason: '' })
const rescheduleInfo = ref({})
const cancellationInfo = ref({})

const token = computed(() => route.params.token)

// Load initial data
onMounted(() => {
  loadBookingData()
})

async function loadBookingData() {
  loading.value = true
  error.value = null

  try {
    const response = await axios.get(`/action/${token.value}`)

    if (response.data.booking) {
      booking.value = response.data.booking
      canReschedule.value = response.data.can_reschedule || { allowed: false, reason: 'Ikke tilladt' }
      canCancel.value = response.data.can_cancel || { allowed: false, reason: 'Ikke tilladt' }
      rescheduleInfo.value = response.data.reschedule_info || {}
      cancellationInfo.value = response.data.cancellation_info || {}
    } else {
      throw new Error('Booking data not found')
    }
  } catch (err) {
    console.error('Error loading booking data:', err)
    error.value = {
      message: err.response?.data?.message || 'Kunne ikke indlæse booking data'
    }
  } finally {
    loading.value = false
  }
}

function goToReschedule() {
  // Navigate using the current token to the reschedule interface
  window.location.href = `/r/${token.value}`
}

function goToCancel() {
  // Navigate using the current token to the cancellation interface
  window.location.href = `/c/${token.value}`
}

function contactSupport() {
  // This would typically open a contact form or redirect to support
  alert('Kontakt support på telefon eller email')
}

function addToCalendar() {
  // Generate ICS calendar event
  const event = generateICSEvent()
  downloadICS(event, `booking-${booking.value.booking_number}.ics`)
}

function shareBooking() {
  // Share booking details
  if (navigator.share) {
    navigator.share({
      title: 'Min booking',
      text: `Booking ${booking.value.booking_number} - ${booking.value.service?.name}`,
      url: window.location.href
    })
  } else {
    // Fallback: copy to clipboard
    navigator.clipboard.writeText(window.location.href)
    alert('Link kopieret til udklipsholder')
  }
}

function generateICSEvent() {
  const startTime = new Date(booking.value.start_time).toISOString().replace(/[-:]/g, '').split('.')[0] + 'Z'
  const endTime = new Date(booking.value.end_time).toISOString().replace(/[-:]/g, '').split('.')[0] + 'Z'
  const now = new Date().toISOString().replace(/[-:]/g, '').split('.')[0] + 'Z'

  return `BEGIN:VCALENDAR
VERSION:2.0
PRODID:-//Firmafrisør//Booking System//DA
BEGIN:VEVENT
UID:booking-${booking.value.id}@firmafrisoer.dk
DTSTAMP:${now}
DTSTART:${startTime}
DTEND:${endTime}
SUMMARY:${booking.value.service?.name}
DESCRIPTION:Booking ${booking.value.booking_number}
LOCATION:${booking.value.location?.name || ''}
END:VEVENT
END:VCALENDAR`
}

function downloadICS(content, filename) {
  const blob = new Blob([content], { type: 'text/calendar' })
  const url = window.URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = url
  a.download = filename
  document.body.appendChild(a)
  a.click()
  document.body.removeChild(a)
  window.URL.revokeObjectURL(url)
}

function formatDateTime(date) {
  if (!date) return ''
  const d = new Date(date)
  return d.toLocaleDateString('da-DK', {
    weekday: 'long',
    year: 'numeric',
    month: 'long',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit'
  })
}

function getStatusText(status) {
  const statusTexts = {
    'pending': 'Afventer bekræftelse',
    'confirmed': 'Bekræftet',
    'cancelled': 'Aflyst',
    'completed': 'Gennemført',
    'no_show': 'Mødte ikke op',
    'checked_in': 'Checket ind',
    'in_progress': 'I gang'
  }
  return statusTexts[status] || status
}

function getStatusClasses(status) {
  const classes = {
    'pending': 'bg-yellow-100 text-yellow-800',
    'confirmed': 'bg-green-100 text-green-800',
    'cancelled': 'bg-red-100 text-red-800',
    'completed': 'bg-blue-100 text-blue-800',
    'no_show': 'bg-gray-100 text-gray-800',
    'checked_in': 'bg-purple-100 text-purple-800',
    'in_progress': 'bg-indigo-100 text-indigo-800'
  }
  return classes[status] || 'bg-gray-100 text-gray-800'
}
</script>