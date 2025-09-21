<template>
  <div class="min-h-screen bg-gray-50 py-4 px-4 sm:px-6 lg:px-8">
    <!-- Header -->
    <div class="max-w-2xl mx-auto text-center mb-8">
      <h1 class="text-3xl font-bold text-gray-900 mb-2">
        Aflys din booking
      </h1>
      <p class="text-gray-600">
        Bekræft aflysning af din booking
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
          <h3 class="text-lg font-medium text-green-800">Booking aflyst!</h3>
        </div>
        <p class="text-green-700 mb-4">{{ success.message }}</p>

        <div class="bg-white rounded-md p-4 mb-4">
          <h4 class="font-medium text-gray-900 mb-2">Aflyst booking:</h4>
          <div class="text-sm text-gray-600">
            <p><strong>Booking nr:</strong> {{ success.booking.booking_number }}</p>
            <p><strong>Status:</strong> {{ getStatusText(success.booking.status) }}</p>
          </div>
        </div>

        <!-- Refund Information -->
        <div v-if="success.refund_info && success.refund_info.applicable" class="bg-blue-50 rounded-md p-4 mb-4">
          <h4 class="font-medium text-blue-900 mb-2">Refusion</h4>
          <div class="text-sm text-blue-800">
            <p><strong>Beløb:</strong> {{ success.refund_info.amount }} DKK</p>
            <p><strong>Type:</strong> {{ getRefundTypeText(success.refund_info.type) }}</p>
            <p><strong>Behandlingstid:</strong> {{ success.refund_info.processing_time }}</p>
            <p v-if="success.refund_info.reference" class="mt-2">
              <strong>Reference:</strong> {{ success.refund_info.reference }}
            </p>
          </div>
        </div>

        <p class="text-sm text-green-600">
          Du vil modtage en bekræftelse på email.
        </p>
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
            <p class="font-medium">{{ booking.service.name }}</p>
          </div>
          <div>
            <p class="text-sm text-gray-500">Tid</p>
            <p class="font-medium">{{ formatDateTime(booking.start_time) }}</p>
          </div>
          <div>
            <p class="text-sm text-gray-500">Pris</p>
            <p class="font-medium">{{ booking.total_amount }} DKK</p>
          </div>
        </div>
      </div>

      <!-- Cancellation Policy Info -->
      <div v-if="cancellationInfo.policy" class="bg-yellow-50 border border-yellow-200 rounded-lg p-4">
        <h3 class="text-sm font-medium text-yellow-800 mb-2">Aflysningsbetingelser</h3>
        <ul class="text-sm text-yellow-700 space-y-1">
          <li v-if="cancellationInfo.deadline">
            • Deadline for aflysning: {{ formatDateTime(cancellationInfo.deadline) }}
          </li>
          <li v-if="cancellationInfo.refund">
            • {{ getRefundPolicyText() }}
          </li>
        </ul>
      </div>

      <!-- Refund Information Preview -->
      <div v-if="cancellationInfo.refund && cancellationInfo.refund.applicable" class="bg-green-50 border border-green-200 rounded-lg p-4">
        <h3 class="text-sm font-medium text-green-800 mb-2">Refusion</h3>
        <div class="text-sm text-green-700">
          <p><strong>Du vil få refunderet:</strong> {{ cancellationInfo.refund.amount }} DKK ({{ getRefundTypeText(cancellationInfo.refund.type) }})</p>
          <p><strong>Behandlingstid:</strong> {{ cancellationInfo.refund.processing_time }}</p>
        </div>
      </div>

      <div v-else-if="cancellationInfo.refund && !cancellationInfo.refund.applicable" class="bg-red-50 border border-red-200 rounded-lg p-4">
        <h3 class="text-sm font-medium text-red-800 mb-2">Ingen refusion</h3>
        <p class="text-sm text-red-700">{{ cancellationInfo.refund.reason }}</p>
      </div>

      <!-- Cancellation Form -->
      <div v-if="cancellationInfo.can_cancel" class="bg-white rounded-lg shadow p-6">
        <h2 class="text-lg font-medium text-gray-900 mb-4">Bekræft aflysning</h2>

        <form @submit.prevent="confirmCancellation">
          <!-- Cancellation Reason -->
          <div class="mb-6">
            <label for="reason" class="block text-sm font-medium text-gray-700 mb-2">
              Årsag til aflysning (valgfrit)
            </label>
            <select
              id="reason"
              v-model="cancellationReason"
              class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500"
            >
              <option v-for="(label, value) in cancellationReasons" :key="value" :value="value">
                {{ label }}
              </option>
            </select>
          </div>

          <!-- Confirmation checkbox -->
          <div class="mb-6">
            <label class="flex items-start">
              <input
                v-model="confirmationChecked"
                type="checkbox"
                class="mt-1 h-4 w-4 text-blue-600 focus:ring-blue-500 border-gray-300 rounded"
                required
              />
              <span class="ml-2 text-sm text-gray-700">
                Jeg bekræfter, at jeg vil aflyse denne booking. Jeg forstår, at denne handling ikke kan fortrydes.
                <span v-if="cancellationInfo.refund && !cancellationInfo.refund.applicable" class="text-red-600 font-medium">
                  Jeg forstår også, at der ikke vil blive refunderet penge for denne aflysning.
                </span>
              </span>
            </label>
          </div>

          <!-- Honeypot field for bot protection -->
          <input v-model="honeypot" type="text" style="display: none;" name="honeypot" />

          <div class="flex flex-col sm:flex-row gap-3">
            <button
              type="submit"
              :disabled="processing || !confirmationChecked"
              class="flex-1 bg-red-600 text-white px-6 py-3 rounded-lg hover:bg-red-700 disabled:opacity-50 disabled:cursor-not-allowed transition"
            >
              <span v-if="processing" class="flex items-center justify-center">
                <svg class="animate-spin h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
                Aflyser booking...
              </span>
              <span v-else>Aflys booking</span>
            </button>
            <button
              type="button"
              @click="goBack"
              :disabled="processing"
              class="flex-1 bg-gray-600 text-white px-6 py-3 rounded-lg hover:bg-gray-700 disabled:opacity-50 disabled:cursor-not-allowed transition"
            >
              Annullér
            </button>
          </div>
        </form>
      </div>

      <!-- Cannot Cancel Message -->
      <div v-else class="bg-red-50 border border-red-200 rounded-lg p-6">
        <div class="flex items-center mb-4">
          <svg class="h-6 w-6 text-red-500 mr-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.962-.833-2.732 0L3.082 16.5c-.77.833.192 2.5 1.732 2.5z" />
          </svg>
          <h3 class="text-lg font-medium text-red-800">Kan ikke aflyse</h3>
        </div>
        <p class="text-red-700">{{ cancellationInfo.reason }}</p>
        <button
          @click="contactSupport"
          class="mt-4 bg-red-600 text-white px-4 py-2 rounded-md hover:bg-red-700 transition"
        >
          Kontakt support
        </button>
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

const booking = ref(null)
const cancellationInfo = ref(null)
const cancellationReasons = ref({})

const cancellationReason = ref('')
const confirmationChecked = ref(false)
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
    const response = await axios.get(`/c/${token.value}`)

    if (response.data.booking) {
      booking.value = response.data.booking
      cancellationInfo.value = response.data.cancellation_info
      cancellationReasons.value = response.data.cancellation_reasons || {}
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

async function confirmCancellation() {
  if (!confirmationChecked.value) return

  processing.value = true

  try {
    const response = await axios.post(`/c/${token.value}`, {
      reason: cancellationReason.value,
      honeypot: honeypot.value
    })

    success.value = response.data
  } catch (err) {
    console.error('Error cancelling booking:', err)
    error.value = {
      message: err.response?.data?.message || 'Kunne ikke aflyse booking'
    }
  } finally {
    processing.value = false
  }
}

function goBack() {
  // Go back to previous page or booking management
  history.back()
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

function getStatusText(status) {
  const statusTexts = {
    'pending': 'Afventer bekræftelse',
    'confirmed': 'Bekræftet',
    'cancelled': 'Aflyst',
    'completed': 'Gennemført',
    'no_show': 'Mødte ikke op'
  }
  return statusTexts[status] || status
}

function getRefundTypeText(type) {
  const typeTexts = {
    'full': 'Fuld refusion',
    'partial': 'Delvis refusion',
    'none': 'Ingen refusion'
  }
  return typeTexts[type] || type
}

function getRefundPolicyText() {
  if (!cancellationInfo.value?.refund) return ''

  const refund = cancellationInfo.value.refund
  if (refund.applicable) {
    return `Du vil få ${refund.amount} DKK refunderet (${getRefundTypeText(refund.type)})`
  } else {
    return refund.reason || 'Ingen refusion for denne aflysning'
  }
}
</script>