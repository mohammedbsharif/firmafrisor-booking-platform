<template>
  <div class="min-h-screen bg-gray-50 py-12 px-4 sm:px-6 lg:px-8">
    <div class="max-w-md mx-auto">
      <div class="bg-white rounded-lg shadow p-8 text-center">
        <!-- Error Icon -->
        <div class="mx-auto flex items-center justify-center h-16 w-16 rounded-full bg-red-100 mb-6">
          <svg class="h-8 w-8 text-red-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.962-.833-2.732 0L3.082 16.5c-.77.833.192 2.5 1.732 2.5z" />
          </svg>
        </div>

        <!-- Error Message -->
        <h2 class="text-2xl font-bold text-gray-900 mb-4">
          {{ getErrorTitle() }}
        </h2>

        <p class="text-gray-600 mb-6">
          {{ getErrorMessage() }}
        </p>

        <!-- Additional Info -->
        <div v-if="showAdditionalInfo()" class="bg-gray-50 rounded-lg p-4 mb-6 text-left">
          <h3 class="font-medium text-gray-900 mb-2">Mulige årsager:</h3>
          <ul class="text-sm text-gray-600 space-y-1">
            <li v-for="reason in getErrorReasons()" :key="reason">• {{ reason }}</li>
          </ul>
        </div>

        <!-- Token Info (if available) -->
        <div v-if="token && showTokenInfo()" class="bg-blue-50 rounded-lg p-4 mb-6">
          <h3 class="font-medium text-blue-900 mb-2">Link information:</h3>
          <div class="text-sm text-blue-800 space-y-1">
            <p v-if="token.booking"><strong>Booking:</strong> {{ token.booking.booking_number }}</p>
            <p v-if="token.type"><strong>Type:</strong> {{ getTokenTypeText(token.type) }}</p>
            <p v-if="token.expires_at"><strong>Udløber:</strong> {{ formatDateTime(token.expires_at) }}</p>
            <p v-if="token.used_at"><strong>Brugt:</strong> {{ formatDateTime(token.used_at) }}</p>
          </div>
        </div>

        <!-- Actions -->
        <div class="space-y-3">
          <!-- Retry button for temporary errors -->
          <button
            v-if="canRetry()"
            @click="retry"
            class="w-full bg-blue-600 text-white px-6 py-3 rounded-lg hover:bg-blue-700 transition"
          >
            Prøv igen
          </button>

          <!-- Contact support -->
          <button
            @click="contactSupport"
            class="w-full bg-gray-600 text-white px-6 py-3 rounded-lg hover:bg-gray-700 transition"
          >
            Kontakt support
          </button>

          <!-- Go to booking page -->
          <a
            href="/"
            class="block w-full bg-green-600 text-white px-6 py-3 rounded-lg hover:bg-green-700 transition text-center"
          >
            Lav ny booking
          </a>
        </div>

        <!-- Help Text -->
        <div class="mt-8 text-sm text-gray-500">
          <p>
            Har du problemer? Kontakt os på telefon eller email,
            så hjælper vi dig gerne med din booking.
          </p>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useRouter } from 'vue-router'

const router = useRouter()

const props = defineProps({
  error: {
    type: String,
    required: true
  },
  message: {
    type: String,
    default: ''
  },
  token: {
    type: Object,
    default: null
  }
})

function getErrorTitle() {
  const titles = {
    'not_found': 'Link ikke fundet',
    'expired': 'Link udløbet',
    'invalid': 'Ugyldigt link',
    'already_used': 'Link allerede brugt',
    'rate_limited': 'For mange forsøg',
    'invalid_action': 'Handling ikke tilladt',
    'token_use_failed': 'Link kunne ikke bruges',
    'already_cancelled': 'Booking allerede aflyst',
    'already_completed': 'Booking allerede gennemført',
    'booking_started': 'Booking allerede startet',
    'too_late': 'For sent',
    'max_reschedules_reached': 'Maksimum flytninger nået',
    'network_error': 'Netværksfejl',
    'server_error': 'Serverfejl'
  }
  return titles[props.error] || 'Der opstod en fejl'
}

function getErrorMessage() {
  if (props.message) {
    return props.message
  }

  const messages = {
    'not_found': 'Linket du har klikket på er ikke gyldigt eller er blevet slettet.',
    'expired': 'Linket er udløbet og kan ikke længere bruges.',
    'invalid': 'Linket er ikke gyldigt. Det kan være beskadiget eller forkert.',
    'already_used': 'Dette link er allerede blevet brugt og kan ikke bruges igen.',
    'rate_limited': 'Der er lavet for mange forsøg fra din forbindelse. Prøv igen senere.',
    'invalid_action': 'Den ønskede handling kan ikke udføres med dette link.',
    'token_use_failed': 'Linket kunne ikke bruges. Prøv igen eller kontakt support.',
    'already_cancelled': 'Denne booking er allerede aflyst.',
    'already_completed': 'Denne booking er allerede gennemført.',
    'booking_started': 'Bookingen er allerede startet og kan ikke ændres.',
    'too_late': 'Det er for sent at ændre denne booking.',
    'max_reschedules_reached': 'Du har nået det maksimale antal flytninger for denne booking.',
    'network_error': 'Der opstod et netværksproblem. Check din internetforbindelse.',
    'server_error': 'Der opstod en serverfejl. Prøv igen senere.'
  }
  return messages[props.error] || 'Der opstod en uventet fejl.'
}

function getErrorReasons() {
  const reasons = {
    'not_found': [
      'Linket er skrevet forkert',
      'Linket er for gammelt',
      'Bookingen er slettet'
    ],
    'expired': [
      'Linket har en tidsbegrænset gyldighed',
      'Booking tidspunktet er passeret',
      'Aflysnings- eller flytningsfristen er overskredet'
    ],
    'invalid': [
      'Linket er blevet beskadiget under kopiering',
      'Teknisk fejl i systemet'
    ],
    'already_used': [
      'Handlingen er allerede blevet udført',
      'Linket kan kun bruges én gang'
    ],
    'rate_limited': [
      'For mange klik på linket',
      'Sikkerhedsforanstaltning mod misbrug'
    ]
  }
  return reasons[props.error] || []
}

function showAdditionalInfo() {
  return ['not_found', 'expired', 'invalid', 'already_used', 'rate_limited'].includes(props.error)
}

function showTokenInfo() {
  return props.token && ['expired', 'already_used', 'invalid_action'].includes(props.error)
}

function canRetry() {
  return ['rate_limited', 'network_error', 'server_error'].includes(props.error)
}

function retry() {
  // Reload the current page
  window.location.reload()
}

function contactSupport() {
  // This would typically open a contact form or redirect to support
  const bookingNumber = props.token?.booking?.booking_number || 'Ukendt'
  const errorDetails = `Fejl: ${props.error}, Booking: ${bookingNumber}`

  alert(`Kontakt support med følgende information:\n\n${errorDetails}\n\nTelefon: [telefonnummer]\nEmail: [email]`)
}

function formatDateTime(date) {
  if (!date) return ''
  const d = new Date(date)
  return d.toLocaleDateString('da-DK', {
    year: 'numeric',
    month: 'long',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit'
  })
}

function getTokenTypeText(type) {
  const types = {
    'booking_confirmation': 'Bookingbekræftelse',
    'booking_cancellation': 'Aflysning',
    'booking_reschedule': 'Flytning',
    'combined_action': 'Flyt eller aflys',
    'feedback_request': 'Feedback',
    'check_in': 'Check-in',
    'payment_link': 'Betaling'
  }
  return types[type] || type
}
</script>