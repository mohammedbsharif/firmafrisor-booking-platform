<template>
  <div class="customer-form">
    <!-- Header -->
    <div class="section-header">
      <h2 class="section-title">
        Dine kontaktoplysninger
      </h2>
      <p class="section-description">
        Indtast dine oplysninger for at fuldføre bookingen
      </p>
    </div>

    <!-- Form -->
    <form
      class="customer-form-content"
      @submit.prevent="handleSubmit"
    >
      <!-- Personal Information -->
      <div class="form-section">
        <h3 class="form-section-title">
          Personlige oplysninger
        </h3>

        <div class="form-grid">
          <!-- First Name -->
          <div class="form-field">
            <label
              for="firstName"
              class="form-label"
            >
              Fornavn *
            </label>
            <input
              id="firstName"
              v-model="firstName.value"
              type="text"
              class="form-input"
              :class="{
                'form-input-error': firstName.error,
                'form-input-valid': firstName.isTouched && firstName.isValid
              }"
              :aria-invalid="!!firstName.error"
              :aria-describedby="firstName.error ? 'firstName-error' : undefined"
              autocomplete="given-name"
              required
              @blur="firstName.touch()"
              @input="handleFirstNameInput"
            />
            <div
              v-if="firstName.error"
              id="firstName-error"
              class="form-error"
              role="alert"
            >
              {{ firstName.error }}
            </div>
          </div>

          <!-- Last Name -->
          <div class="form-field">
            <label
              for="lastName"
              class="form-label"
            >
              Efternavn *
            </label>
            <input
              id="lastName"
              v-model="lastName.value"
              type="text"
              class="form-input"
              :class="{
                'form-input-error': lastName.error,
                'form-input-valid': lastName.isTouched && lastName.isValid
              }"
              :aria-invalid="!!lastName.error"
              :aria-describedby="lastName.error ? 'lastName-error' : undefined"
              autocomplete="family-name"
              required
              @blur="lastName.touch()"
              @input="handleLastNameInput"
            />
            <div
              v-if="lastName.error"
              id="lastName-error"
              class="form-error"
              role="alert"
            >
              {{ lastName.error }}
            </div>
          </div>
        </div>
      </div>

      <!-- Contact Information -->
      <div class="form-section">
        <h3 class="form-section-title">
          Kontaktoplysninger
        </h3>

        <div class="form-grid">
          <!-- Email -->
          <div class="form-field">
            <label
              for="email"
              class="form-label"
            >
              Email *
            </label>
            <input
              id="email"
              v-model="email.value"
              type="email"
              class="form-input"
              :class="{
                'form-input-error': email.error,
                'form-input-valid': email.isTouched && email.isValid
              }"
              :aria-invalid="!!email.error"
              :aria-describedby="email.error ? 'email-error' : 'email-help'"
              autocomplete="email"
              required
              @blur="email.touch()"
              @input="handleEmailInput"
            />
            <div
              v-if="email.error"
              id="email-error"
              class="form-error"
              role="alert"
            >
              {{ email.error }}
            </div>
            <div
              v-else
              id="email-help"
              class="form-help"
            >
              Vi sender en bekræftelse til denne email
            </div>
          </div>

          <!-- Phone -->
          <div class="form-field">
            <label
              for="phone"
              class="form-label"
            >
              Telefonnummer *
            </label>
            <input
              id="phone"
              v-model="phone.value"
              type="tel"
              class="form-input"
              :class="{
                'form-input-error': phone.error,
                'form-input-valid': phone.isTouched && phone.isValid
              }"
              :aria-invalid="!!phone.error"
              :aria-describedby="phone.error ? 'phone-error' : 'phone-help'"
              autocomplete="tel"
              placeholder="12 34 56 78"
              required
              @blur="phone.touch()"
              @input="handlePhoneInput"
            />
            <div
              v-if="phone.error"
              id="phone-error"
              class="form-error"
              role="alert"
            >
              {{ phone.error }}
            </div>
            <div
              v-else
              id="phone-help"
              class="form-help"
            >
              Indtast dit danske telefonnummer
            </div>
          </div>
        </div>
      </div>

      <!-- Additional Information -->
      <div class="form-section">
        <h3 class="form-section-title">
          Yderligere oplysninger
        </h3>

        <!-- Notes -->
        <div class="form-field">
          <label
            for="notes"
            class="form-label"
          >
            Bemærkninger (valgfrit)
          </label>
          <textarea
            id="notes"
            v-model="notes.value"
            class="form-input form-textarea"
            :class="{
              'form-input-error': notes.error
            }"
            :aria-invalid="!!notes.error"
            :aria-describedby="notes.error ? 'notes-error' : 'notes-help'"
            rows="3"
            maxlength="500"
            placeholder="Har du specielle ønsker eller bemærkninger til behandlingen?"
            @blur="notes.touch()"
            @input="handleNotesInput"
          />
          <div
            v-if="notes.error"
            id="notes-error"
            class="form-error"
            role="alert"
          >
            {{ notes.error }}
          </div>
          <div
            v-else
            id="notes-help"
            class="form-help"
          >
            Maks. 500 tegn. {{ notesCharacterCount }}/500
          </div>
        </div>
      </div>

      <!-- Consent Section -->
      <div class="form-section consent-section">
        <h3 class="form-section-title">
          Samtykke og vilkår
        </h3>

        <!-- GDPR Consent -->
        <div class="consent-field">
          <label class="consent-label">
            <input
              id="gdprConsent"
              v-model="gdprConsent.value"
              type="checkbox"
              class="consent-checkbox"
              :class="{ 'consent-checkbox-error': gdprConsent.error }"
              :aria-invalid="!!gdprConsent.error"
              :aria-describedby="gdprConsent.error ? 'gdpr-error' : 'gdpr-help'"
              required
              @change="gdprConsent.touch()"
            />
            <span class="consent-text">
              Jeg accepterer
              <a
                :href="tenantConfig?.booking_settings.gdpr_policy_url || '#'"
                target="_blank"
                rel="noopener noreferrer"
                class="consent-link"
              >
                behandling af persondata
              </a>
              *
            </span>
          </label>
          <div
            v-if="gdprConsent.error"
            id="gdpr-error"
            class="form-error"
            role="alert"
          >
            {{ gdprConsent.error }}
          </div>
          <div
            v-else
            id="gdpr-help"
            class="form-help"
          >
            Vi behandler dine data i henhold til gældende databeskyttelsesregler
          </div>
        </div>

        <!-- Marketing Consent -->
        <div class="consent-field">
          <label class="consent-label">
            <input
              id="marketingConsent"
              v-model="marketingConsent.value"
              type="checkbox"
              class="consent-checkbox"
            />
            <span class="consent-text">
              Jeg ønsker at modtage tilbud og nyheder via email (valgfrit)
            </span>
          </label>
          <div class="form-help">
            Du kan til enhver tid afmelde dig vores nyhedsbreve
          </div>
        </div>

        <!-- Terms and Conditions -->
        <div
          v-if="tenantConfig?.booking_settings.terms_url"
          class="consent-field"
        >
          <div class="terms-info">
            Ved at fortsætte accepterer du vores
            <a
              :href="tenantConfig.booking_settings.terms_url"
              target="_blank"
              rel="noopener noreferrer"
              class="consent-link"
            >
              vilkår og betingelser
            </a>
          </div>
        </div>
      </fieldset>

      <!-- Form Validation Summary -->
      <div
        v-if="hasValidationErrors"
        class="validation-summary"
        role="alert"
        aria-live="polite"
      >
        <ExclamationTriangleIcon class="w-5 h-5 text-red-600" />
        <div>
          <h4 class="validation-summary-title">
            Ret venligst følgende fejl:
          </h4>
          <ul class="validation-summary-list">
            <li
              v-for="(error, field) in validationErrors"
              :key="field"
            >
              {{ getFieldLabel(field) }}: {{ error }}
            </li>
          </ul>
        </div>
      </div>
    </form>

    <!-- Selected information summary -->
    <div class="booking-summary">
      <h4 class="summary-title">
        Din booking
      </h4>
      <div class="summary-details">
        <div class="summary-item">
          <span class="summary-label">Service:</span>
          <span class="summary-value">{{ selectedService?.name }}</span>
        </div>
        <div
          v-if="selectedLocation"
          class="summary-item"
        >
          <span class="summary-label">Lokation:</span>
          <span class="summary-value">{{ selectedLocation.name }}</span>
        </div>
        <div class="summary-item">
          <span class="summary-label">Dato og tid:</span>
          <span class="summary-value">{{ formatBookingDateTime() }}</span>
        </div>
        <div class="summary-item">
          <span class="summary-label">Varighed:</span>
          <span class="summary-value">{{ selectedService?.duration_formatted }}</span>
        </div>
        <div class="summary-item summary-price">
          <span class="summary-label">Pris:</span>
          <span class="summary-value">{{ selectedService?.price_formatted }}</span>
        </div>
      </div>
    </div>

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
        Fortsæt til bekræftelse
        <ChevronRightIcon class="w-5 h-5 ml-2" />
      </button>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, watch, nextTick } from 'vue'
import {
  ExclamationTriangleIcon,
  ChevronLeftIcon,
  ChevronRightIcon
} from '@heroicons/vue/24/outline'
import { useBookingStore } from '@/stores/booking'
import { useCustomerValidation } from '@/composables/useValidation'
import { formatDateTime, formatDate, formatTime } from '@/utils/datetime'
import { sanitizeInput, formatPhoneNumber } from '@/utils/validation'
import { useScreenReaderAnnouncements, useFocusManagement } from '@/composables/useAccessibility'
import AccessibleInput from '@/components/base/AccessibleInput.vue'
import AccessibleButton from '@/components/base/AccessibleButton.vue'

const bookingStore = useBookingStore()

// Accessibility composables
const { announce, announceError } = useScreenReaderAnnouncements()
const { focusElement } = useFocusManagement()

// Form validation
const {
  firstName,
  lastName,
  email,
  phone,
  notes,
  gdprConsent,
  marketingConsent,
  customerData,
  errors: validationErrors,
  isValid,
  validateCustomerData
} = useCustomerValidation(bookingStore.customer)

// Computed properties
const selectedService = computed(() => bookingStore.selectedService)
const selectedLocation = computed(() => bookingStore.selectedLocation)
const selectedDate = computed(() => bookingStore.selectedDate)
const selectedTime = computed(() => bookingStore.selectedTime)
const tenantConfig = computed(() => bookingStore.tenantConfig)

const hasValidationErrors = computed(() => {
  return Object.keys(validationErrors.value).length > 0
})

const notesCharacterCount = computed(() => {
  return notes.value?.length || 0
})

const canContinue = computed(() => {
  return isValid.value && gdprConsent.value
})

// Input handlers with sanitization
function handleFirstNameInput() {
  firstName.value = sanitizeInput(firstName.value)
  updateCustomerData()
}

function handleLastNameInput() {
  lastName.value = sanitizeInput(lastName.value)
  updateCustomerData()
}

function handleEmailInput() {
  email.value = sanitizeInput(email.value)
  updateCustomerData()
}

function handlePhoneInput() {
  phone.value = formatPhoneNumber(phone.value)
  updateCustomerData()
}

function handleNotesInput() {
  notes.value = sanitizeInput(notes.value)
  updateCustomerData()
}

function updateCustomerData() {
  bookingStore.updateCustomer(customerData.value)
}

function formatBookingDateTime(): string {
  if (!selectedDate.value || !selectedTime.value) return ''

  const date = formatDate(selectedDate.value, 'EEEE d. MMMM yyyy')
  return `${date} kl. ${selectedTime.value}`
}

function getFieldLabel(field: string): string {
  const labels: Record<string, string> = {
    firstName: 'Fornavn',
    lastName: 'Efternavn',
    email: 'Email',
    phone: 'Telefonnummer',
    notes: 'Bemærkninger',
    gdprConsent: 'GDPR samtykke'
  }
  return labels[field] || field
}

function handleSubmit() {
  validateCustomerData()
  if (canContinue.value) {
    handleContinue()
  }
}

function handleBack() {
  bookingStore.previousStep()
}

function handleContinue() {
  // Validate form before proceeding
  validateCustomerData()

  if (canContinue.value) {
    bookingStore.nextStep()
  } else {
    // Focus first error field
    const firstErrorField = Object.keys(validationErrors.value)[0]
    if (firstErrorField) {
      const element = document.getElementById(firstErrorField)
      element?.focus()
    }
  }
}

// Watch for changes in customer data and update store
watch(customerData, (newData) => {
  bookingStore.updateCustomer(newData)
}, { deep: true })

// Watch for GDPR consent changes
watch(() => gdprConsent.value, (consent) => {
  bookingStore.setGdprConsent(consent)
})

// Watch for marketing consent changes
watch(() => marketingConsent.value, (consent) => {
  bookingStore.setMarketingConsent(consent)
})
</script>

<style scoped>
.customer-form {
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

.customer-form-content {
  @apply space-y-8;
}

.form-section {
  @apply space-y-6;
}

.form-section-title {
  @apply text-lg font-semibold text-neutral-900 border-b border-neutral-200 pb-2;
}

.form-grid {
  @apply grid gap-6 sm:grid-cols-2;
}

.form-field {
  @apply space-y-1;
}

.form-textarea {
  @apply resize-none;
}

.form-input-error {
  @apply border-red-300 focus:border-red-500 focus:ring-red-500;
}

.form-input-valid {
  @apply border-green-300 focus:border-green-500 focus:ring-green-500;
}

/* Consent Section */
.consent-section {
  @apply bg-neutral-50 border border-neutral-200 rounded-lg p-6;
}

.consent-field {
  @apply space-y-2;
}

.consent-label {
  @apply flex items-start gap-3 cursor-pointer;
}

.consent-checkbox {
  @apply w-4 h-4 text-primary-600 border-neutral-300 rounded focus:ring-primary-500 focus:ring-offset-0 mt-0.5 flex-shrink-0;
}

.consent-checkbox-error {
  @apply border-red-300 focus:border-red-500 focus:ring-red-500;
}

.consent-text {
  @apply text-neutral-700 leading-relaxed;
}

.consent-link {
  @apply text-primary-600 hover:text-primary-700 underline;
}

.terms-info {
  @apply text-sm text-neutral-600 border-t border-neutral-200 pt-4;
}

/* Validation Summary */
.validation-summary {
  @apply bg-red-50 border border-red-200 rounded-lg p-4 flex gap-3;
}

.validation-summary-title {
  @apply font-medium text-red-900 mb-2;
}

.validation-summary-list {
  @apply list-disc list-inside space-y-1 text-sm text-red-800;
}

/* Booking Summary */
.booking-summary {
  @apply bg-primary-50 border border-primary-200 rounded-lg p-6;
}

.summary-title {
  @apply text-lg font-semibold text-primary-900 mb-4;
}

.summary-details {
  @apply space-y-3;
}

.summary-item {
  @apply flex justify-between items-center;
}

.summary-label {
  @apply text-primary-700 font-medium;
}

.summary-value {
  @apply text-primary-900;
}

.summary-price {
  @apply border-t border-primary-200 pt-3 text-lg font-semibold;
}

.section-actions {
  @apply flex justify-between items-center pt-4;
}

/* Accessibility improvements */
@media (prefers-reduced-motion: reduce) {
  .form-input {
    transition: none;
  }
}

/* High contrast mode */
@media (prefers-contrast: high) {
  .form-input,
  .consent-checkbox {
    @apply border-2;
  }

  .form-input-error,
  .consent-checkbox-error {
    @apply border-red-600;
  }

  .form-input-valid {
    @apply border-green-600;
  }
}

/* Print styles */
@media print {
  .customer-form {
    @apply space-y-4;
  }

  .form-grid {
    @apply grid-cols-1;
  }

  .section-actions {
    @apply hidden;
  }

  .booking-summary {
    @apply border border-neutral-400;
  }
}
</style>