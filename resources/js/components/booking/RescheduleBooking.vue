<template>
  <div class="min-h-screen bg-gray-50 py-4 px-4 sm:px-6 lg:px-8">
    <!-- Header -->
    <div class="max-w-2xl mx-auto text-center mb-8">
      <h1 class="text-3xl font-bold text-gray-900 mb-2">
        Flyt din booking
      </h1>
      <p class="text-gray-600">
        Vælg en ny tid for din booking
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

    <!-- Success State -->
    <div v-else-if="success" class="max-w-2xl mx-auto">
      <div class="bg-green-50 border border-green-200 rounded-lg p-6">
        <div class="flex items-center mb-4">
          <svg class="h-6 w-6 text-green-500 mr-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
          </svg>
          <h3 class="text-lg font-medium text-green-800">Booking flyttet!</h3>
        </div>
        <p class="text-green-700 mb-4">{{ success.message }}</p>
        <div class="bg-white rounded-md p-4 mb-4">
          <h4 class="font-medium text-gray-900 mb-2">Ny bookingdetaljer:</h4>
          <div class="text-sm text-gray-600">
            <p><strong>Booking nr:</strong> {{ success.booking.booking_number }}</p>
            <p><strong>Service:</strong> {{ success.booking.service_name }}</p>
            <p><strong>Ny tid:</strong> {{ success.booking.start_time }}</p>
          </div>
        </div>
        <p class="text-sm text-green-600">
          Du vil modtage en bekræftelse på email med de nye detaljer.
        </p>
      </div>
    </div>

    <!-- Main Interface -->
    <div v-else class="max-w-2xl mx-auto space-y-6">
      <!-- Current Booking Info -->
      <div class="bg-white rounded-lg shadow p-6">
        <h2 class="text-lg font-medium text-gray-900 mb-4">Nuværende booking</h2>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div>
            <p class="text-sm text-gray-500">Booking nummer</p>
            <p class="font-medium">{{ booking.booking_number }}</p>
          </div>
          <div>
            <p class="text-sm text-gray-500">Service</p>
            <p class="font-medium">{{ booking.service.name }}</p>
          </div>
          <div>
            <p class="text-sm text-gray-500">Nuværende tid</p>
            <p class="font-medium">{{ formatDateTime(booking.start_time) }}</p>
          </div>
          <div>
            <p class="text-sm text-gray-500">Varighed</p>
            <p class="font-medium">{{ booking.duration_minutes }} minutter</p>
          </div>
        </div>
      </div>

      <!-- Restrictions Info -->
      <div v-if="restrictions" class="bg-blue-50 border border-blue-200 rounded-lg p-4">
        <h3 class="text-sm font-medium text-blue-800 mb-2">Vigtig information</h3>
        <ul class="text-sm text-blue-700 space-y-1">
          <li>• Du kan flytte denne booking {{ restrictions.remaining_reschedules }} gange mere</li>
          <li>• Flytning skal ske senest {{ restrictions.hours_before_deadline }} timer før tiden</li>
          <li>• Du kan flytte til senest {{ formatDate(restrictions.latest_reschedule_date) }}</li>
        </ul>
      </div>

      <!-- Date Selection -->
      <div class="bg-white rounded-lg shadow p-6">
        <h2 class="text-lg font-medium text-gray-900 mb-4">Vælg ny dato</h2>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 mb-6">
          <button
            v-for="date in availableDates"
            :key="date.date"
            @click="selectDate(date.date)"
            :class="[
              'p-4 text-left border rounded-lg transition',
              selectedDate === date.date
                ? 'border-blue-500 bg-blue-50 text-blue-700'
                : 'border-gray-200 hover:border-gray-300 hover:bg-gray-50'
            ]"
          >
            <div class="font-medium">{{ date.formatted_date }}</div>
            <div class="text-sm text-gray-500">{{ date.day_name }}</div>
            <div class="text-xs text-green-600">{{ date.available_count }} ledige tider</div>
          </button>
        </div>

        <div v-if="availableDates.length === 0" class="text-center py-8">
          <svg class="h-12 w-12 text-gray-400 mx-auto mb-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
          </svg>
          <p class="text-gray-500">Ingen ledige datoer fundet</p>
          <p class="text-sm text-gray-400 mt-1">Prøv at kontakte os direkte for at finde en anden tid</p>
        </div>
      </div>

      <!-- Time Selection -->
      <div v-if="selectedDate" class="bg-white rounded-lg shadow p-6">
        <h2 class="text-lg font-medium text-gray-900 mb-4">
          Vælg tid for {{ formatDate(selectedDate) }}
        </h2>

        <div v-if="loadingSlots" class="text-center py-8">
          <div class="animate-spin rounded-full h-8 w-8 border-b-2 border-blue-500 mx-auto mb-4"></div>
          <p class="text-gray-600">Henter ledige tider...</p>
        </div>

        <div v-else-if="timeSlots.length === 0" class="text-center py-8">
          <p class="text-gray-500">Ingen ledige tider på denne dag</p>
        </div>

        <div v-else class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3">
          <button
            v-for="slot in timeSlots"
            :key="slot.start_time"
            @click="selectTimeSlot(slot)"
            :class="[
              'p-3 text-center border rounded-lg transition',
              selectedTimeSlot && selectedTimeSlot.start_time === slot.start_time
                ? 'border-blue-500 bg-blue-50 text-blue-700'
                : 'border-gray-200 hover:border-gray-300 hover:bg-gray-50'
            ]"
          >
            <div class="font-medium">{{ slot.start_time }}</div>
            <div class="text-xs text-gray-500">{{ slot.end_time }}</div>
          </button>
        </div>
      </div>

      <!-- Preview and Confirm -->
      <div v-if="selectedTimeSlot" class="bg-white rounded-lg shadow p-6">
        <h2 class="text-lg font-medium text-gray-900 mb-4">Bekræft flytning</h2>

        <div class="bg-gray-50 rounded-lg p-4 mb-6">
          <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
              <p class="text-sm text-gray-500 mb-1">Fra:</p>
              <p class="font-medium text-red-600">{{ formatDateTime(booking.start_time) }}</p>
            </div>
            <div>
              <p class="text-sm text-gray-500 mb-1">Til:</p>
              <p class="font-medium text-green-600">{{ getNewDateTime() }}</p>
            </div>
          </div>
        </div>

        <!-- Honeypot field for bot protection -->
        <input v-model="honeypot" type="text" style="display: none;" name="honeypot" />

        <div class="flex flex-col sm:flex-row gap-3">
          <button
            @click="confirmReschedule"
            :disabled="processing"
            class="flex-1 bg-blue-600 text-white px-6 py-3 rounded-lg hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed transition"
          >
            <span v-if="processing" class="flex items-center justify-center">
              <svg class="animate-spin h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
              </svg>
              Flytter booking...
            </span>
            <span v-else>Bekræft flytning</span>
          </button>
          <button
            @click="cancelReschedule"
            :disabled="processing"
            class="flex-1 bg-gray-600 text-white px-6 py-3 rounded-lg hover:bg-gray-700 disabled:opacity-50 disabled:cursor-not-allowed transition"
          >
            Annullér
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
const success = ref(null)
const processing = ref(false)
const loadingSlots = ref(false)

const booking = ref(null)
const restrictions = ref(null)
const availableDates = ref([])
const timeSlots = ref([])

const selectedDate = ref(null)
const selectedTimeSlot = ref(null)
const honeypot = ref('') // Bot protection

const token = computed(() => route.params.token)

// Load initial data
onMounted(() => {
  loadBookingData()
})

async function loadBookingData() {
  loading.value = true
  error.value = null

  try {
    const response = await axios.get(`/r/${token.value}`)

    if (response.data.booking) {
      booking.value = response.data.booking
      restrictions.value = response.data.restrictions
      availableDates.value = response.data.available_dates || []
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

async function selectDate(date) {
  selectedDate.value = date
  selectedTimeSlot.value = null
  timeSlots.value = []
  loadingSlots.value = true

  try {
    const response = await axios.get(`/r/${token.value}/slots`, {
      params: { date }
    })

    timeSlots.value = response.data.slots || []
  } catch (err) {
    console.error('Error loading time slots:', err)
    timeSlots.value = []
  } finally {
    loadingSlots.value = false
  }
}

function selectTimeSlot(slot) {
  selectedTimeSlot.value = slot
}

function getNewDateTime() {
  if (!selectedDate.value || !selectedTimeSlot.value) return ''

  const date = new Date(selectedDate.value + 'T' + selectedTimeSlot.value.start_time)
  return formatDateTime(date)
}

async function confirmReschedule() {
  if (!selectedDate.value || !selectedTimeSlot.value) return

  processing.value = true

  try {
    const newStartTime = selectedDate.value + 'T' + selectedTimeSlot.value.start_time + ':00'

    const response = await axios.post(`/r/${token.value}`, {
      new_start_time: newStartTime,
      honeypot: honeypot.value
    })

    success.value = response.data
  } catch (err) {
    console.error('Error rescheduling booking:', err)
    error.value = {
      message: err.response?.data?.message || 'Kunne ikke flytte booking'
    }
  } finally {
    processing.value = false
  }
}

function cancelReschedule() {
  selectedDate.value = null
  selectedTimeSlot.value = null
  timeSlots.value = []
}

function contactSupport() {
  // This would typically open a contact form or redirect to support
  alert('Kontakt support på telefon eller email')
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

function formatDate(date) {
  if (!date) return ''
  const d = new Date(date)
  return d.toLocaleDateString('da-DK', {
    weekday: 'long',
    year: 'numeric',
    month: 'long',
    day: 'numeric'
  })
}
</script>