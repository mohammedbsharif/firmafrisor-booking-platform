<template>
  <Teleport to="body">
    <Transition name="slide-up">
      <div
        v-if="show"
        class="cookie-consent"
        role="dialog"
        aria-modal="true"
        aria-labelledby="cookie-consent-title"
        aria-describedby="cookie-consent-description"
      >
        <div class="cookie-content">
          <div class="cookie-text">
            <h3
              id="cookie-consent-title"
              class="cookie-title"
            >
              Vi bruger cookies
            </h3>
            <p
              id="cookie-consent-description"
              class="cookie-description"
            >
              Vi bruger cookies for at forbedre din oplevelse på vores hjemmeside
              og til at analysere trafik. Du kan vælge hvilke cookies du vil acceptere.
            </p>
          </div>

          <div class="cookie-actions">
            <button
              type="button"
              class="cookie-button cookie-accept"
              @click="handleAccept"
            >
              Accepter alle
            </button>
            <button
              type="button"
              class="cookie-button cookie-essential"
              @click="handleEssentialOnly"
            >
              Kun nødvendige
            </button>
            <button
              type="button"
              class="cookie-button cookie-settings"
              @click="showSettings = true"
            >
              Indstillinger
            </button>
          </div>
        </div>

        <!-- Detailed Settings -->
        <Transition name="fade">
          <div
            v-if="showSettings"
            class="cookie-settings"
          >
            <h4 class="settings-title">
              Cookie indstillinger
            </h4>

            <div class="cookie-categories">
              <!-- Essential Cookies -->
              <div class="cookie-category">
                <div class="category-header">
                  <h5 class="category-title">
                    Nødvendige cookies
                  </h5>
                  <span class="category-status essential">
                    Altid aktive
                  </span>
                </div>
                <p class="category-description">
                  Disse cookies er nødvendige for at hjemmesiden kan fungere korrekt
                  og kan ikke deaktiveres.
                </p>
              </div>

              <!-- Analytics Cookies -->
              <div class="cookie-category">
                <div class="category-header">
                  <h5 class="category-title">
                    Analyse cookies
                  </h5>
                  <label class="category-toggle">
                    <input
                      v-model="preferences.analytics"
                      type="checkbox"
                      class="toggle-input"
                    />
                    <span class="toggle-slider" />
                    <span class="sr-only">Tillad analyse cookies</span>
                  </label>
                </div>
                <p class="category-description">
                  Hjælper os med at forstå hvordan besøgende bruger hjemmesiden
                  ved at indsamle og rapportere information anonymt.
                </p>
              </div>

              <!-- Marketing Cookies -->
              <div class="cookie-category">
                <div class="category-header">
                  <h5 class="category-title">
                    Marketing cookies
                  </h5>
                  <label class="category-toggle">
                    <input
                      v-model="preferences.marketing"
                      type="checkbox"
                      class="toggle-input"
                    />
                    <span class="toggle-slider" />
                    <span class="sr-only">Tillad marketing cookies</span>
                  </label>
                </div>
                <p class="category-description">
                  Bruges til at vise relevante annoncer og måle effektiviteten
                  af vores marketingkampagner.
                </p>
              </div>
            </div>

            <div class="settings-actions">
              <button
                type="button"
                class="cookie-button cookie-save"
                @click="handleSavePreferences"
              >
                Gem indstillinger
              </button>
              <button
                type="button"
                class="cookie-button cookie-cancel"
                @click="showSettings = false"
              >
                Annuller
              </button>
            </div>
          </div>
        </Transition>

        <!-- Privacy Policy Link -->
        <div class="cookie-footer">
          <a
            href="/privacy-policy"
            target="_blank"
            rel="noopener noreferrer"
            class="privacy-link"
          >
            Læs vores privatlivspolitik
          </a>
        </div>
      </div>
    </Transition>
  </Teleport>
</template>

<script setup lang="ts">
import { ref, onMounted } from 'vue'

interface CookiePreferences {
  essential: boolean
  analytics: boolean
  marketing: boolean
}

const emit = defineEmits<{
  accept: [preferences: CookiePreferences]
  decline: []
}>()

// Component state
const show = ref(true)
const showSettings = ref(false)
const preferences = ref<CookiePreferences>({
  essential: true, // Always true
  analytics: false,
  marketing: false
})

// Methods
function handleAccept() {
  const allAccepted: CookiePreferences = {
    essential: true,
    analytics: true,
    marketing: true
  }

  saveCookiePreferences(allAccepted)
  emit('accept', allAccepted)
  show.value = false
}

function handleEssentialOnly() {
  const essentialOnly: CookiePreferences = {
    essential: true,
    analytics: false,
    marketing: false
  }

  saveCookiePreferences(essentialOnly)
  emit('decline')
  show.value = false
}

function handleSavePreferences() {
  saveCookiePreferences(preferences.value)

  if (preferences.value.analytics || preferences.value.marketing) {
    emit('accept', preferences.value)
  } else {
    emit('decline')
  }

  show.value = false
}

function saveCookiePreferences(prefs: CookiePreferences) {
  const expiryDate = new Date()
  expiryDate.setFullYear(expiryDate.getFullYear() + 1) // 1 year

  document.cookie = `cookie_preferences=${JSON.stringify(prefs)}; expires=${expiryDate.toUTCString()}; path=/; SameSite=Strict`
}

function loadCookiePreferences(): CookiePreferences | null {
  const cookies = document.cookie.split(';')
  const prefCookie = cookies.find(cookie => cookie.trim().startsWith('cookie_preferences='))

  if (prefCookie) {
    try {
      const prefValue = prefCookie.split('=')[1]
      return JSON.parse(decodeURIComponent(prefValue))
    } catch (error) {
      console.error('Failed to parse cookie preferences:', error)
    }
  }

  return null
}

function checkExistingConsent() {
  const existingPrefs = loadCookiePreferences()
  if (existingPrefs) {
    show.value = false
    preferences.value = existingPrefs
  }
}

// Handle keyboard navigation
function handleKeydown(event: KeyboardEvent) {
  if (!show.value) return

  if (event.key === 'Escape') {
    if (showSettings.value) {
      showSettings.value = false
    } else {
      handleEssentialOnly()
    }
  }
}

// Lifecycle
onMounted(() => {
  checkExistingConsent()

  // Add keyboard listener
  document.addEventListener('keydown', handleKeydown)

  // Cleanup
  return () => {
    document.removeEventListener('keydown', handleKeydown)
  }
})
</script>

<style scoped>
.cookie-consent {
  @apply fixed bottom-0 left-0 right-0 bg-white border-t border-neutral-200 shadow-strong z-50 p-6;
}

.cookie-content {
  @apply container mx-auto flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between;
}

.cookie-text {
  @apply flex-1;
}

.cookie-title {
  @apply text-lg font-semibold text-neutral-900 mb-2;
}

.cookie-description {
  @apply text-neutral-600 text-sm leading-relaxed;
}

.cookie-actions {
  @apply flex flex-col gap-2 sm:flex-row lg:flex-shrink-0;
}

.cookie-button {
  @apply px-4 py-2 text-sm font-medium rounded-lg transition-colors duration-200 focus:outline-none focus:ring-2 focus:ring-offset-2;
}

.cookie-accept {
  @apply bg-primary-600 text-white hover:bg-primary-700 focus:ring-primary-500;
}

.cookie-essential {
  @apply bg-neutral-200 text-neutral-900 hover:bg-neutral-300 focus:ring-neutral-500;
}

.cookie-settings {
  @apply text-primary-600 hover:text-primary-700 border border-primary-600 hover:bg-primary-50 focus:ring-primary-500;
}

.cookie-save {
  @apply bg-green-600 text-white hover:bg-green-700 focus:ring-green-500;
}

.cookie-cancel {
  @apply bg-neutral-200 text-neutral-900 hover:bg-neutral-300 focus:ring-neutral-500;
}

/* Settings Panel */
.cookie-settings {
  @apply container mx-auto mt-6 pt-6 border-t border-neutral-200;
}

.settings-title {
  @apply text-lg font-semibold text-neutral-900 mb-4;
}

.cookie-categories {
  @apply space-y-4 mb-6;
}

.cookie-category {
  @apply bg-neutral-50 rounded-lg p-4;
}

.category-header {
  @apply flex items-center justify-between mb-2;
}

.category-title {
  @apply font-medium text-neutral-900;
}

.category-status {
  @apply text-xs font-medium px-2 py-1 rounded;
}

.category-status.essential {
  @apply bg-green-100 text-green-800;
}

.category-toggle {
  @apply relative inline-flex items-center cursor-pointer;
}

.toggle-input {
  @apply sr-only;
}

.toggle-slider {
  @apply w-11 h-6 bg-neutral-200 rounded-full relative transition-colors duration-200 ease-in-out;
}

.toggle-slider::before {
  @apply absolute top-0.5 left-0.5 w-5 h-5 bg-white rounded-full transition-transform duration-200 ease-in-out;
  content: '';
}

.toggle-input:checked + .toggle-slider {
  @apply bg-primary-600;
}

.toggle-input:checked + .toggle-slider::before {
  @apply transform translate-x-5;
}

.toggle-input:focus + .toggle-slider {
  @apply ring-2 ring-offset-2 ring-primary-500;
}

.category-description {
  @apply text-neutral-600 text-sm;
}

.settings-actions {
  @apply flex gap-2;
}

.cookie-footer {
  @apply container mx-auto mt-4 pt-4 border-t border-neutral-200 text-center;
}

.privacy-link {
  @apply text-primary-600 hover:text-primary-700 text-sm underline transition-colors duration-200;
}

/* Transitions */
.slide-up-enter-active {
  @apply transition-transform duration-300 ease-out;
}

.slide-up-leave-active {
  @apply transition-transform duration-300 ease-in;
}

.slide-up-enter-from,
.slide-up-leave-to {
  @apply transform translate-y-full;
}

.fade-enter-active,
.fade-leave-active {
  @apply transition-opacity duration-200;
}

.fade-enter-from,
.fade-leave-to {
  @apply opacity-0;
}

/* Responsive adjustments */
@media (max-width: 640px) {
  .cookie-consent {
    @apply p-4;
  }

  .cookie-actions {
    @apply mt-4;
  }

  .cookie-button {
    @apply w-full;
  }

  .settings-actions {
    @apply flex-col;
  }
}

/* High contrast mode */
@media (prefers-contrast: high) {
  .cookie-consent {
    @apply border-2 border-black;
  }

  .cookie-category {
    @apply border border-neutral-400;
  }
}

/* Reduced motion */
@media (prefers-reduced-motion: reduce) {
  .slide-up-enter-active,
  .slide-up-leave-active,
  .fade-enter-active,
  .fade-leave-active {
    transition: none;
  }

  .toggle-slider,
  .toggle-slider::before {
    transition: none;
  }
}

/* Print styles */
@media print {
  .cookie-consent {
    @apply hidden;
  }
}
</style>