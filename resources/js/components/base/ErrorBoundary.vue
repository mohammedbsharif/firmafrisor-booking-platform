<template>
  <div class="error-boundary">
    <!-- Error State -->
    <div
      v-if="hasError"
      class="error-state"
      role="alert"
      aria-live="assertive"
    >
      <div class="error-content">
        <div class="error-icon">
          <ExclamationTriangleIcon class="w-16 h-16 text-red-500" />
        </div>

        <div class="error-details">
          <h2 class="error-title">
            Der opstod en uventet fejl
          </h2>

          <p class="error-message">
            Vi beklager, men der skete en fejl under indlæsning af siden.
            Prøv venligst at genindlæse siden eller kontakt support hvis problemet fortsætter.
          </p>

          <div
            v-if="showErrorDetails && errorDetails"
            class="error-technical"
          >
            <details class="error-details-toggle">
              <summary class="error-details-summary">
                Tekniske detaljer
              </summary>
              <div class="error-details-content">
                <pre class="error-stack">{{ errorDetails }}</pre>
              </div>
            </details>
          </div>

          <div class="error-actions">
            <button
              type="button"
              class="btn btn-primary"
              @click="handleReload"
            >
              <ArrowPathIcon class="w-4 h-4 mr-2" />
              Genindlæs siden
            </button>

            <button
              type="button"
              class="btn btn-secondary"
              @click="handleRetry"
            >
              Prøv igen
            </button>

            <button
              v-if="!showErrorDetails"
              type="button"
              class="btn btn-ghost"
              @click="showErrorDetails = true"
            >
              Vis tekniske detaljer
            </button>
          </div>

          <div class="error-support">
            <p class="support-text">
              Har du brug for hjælp? Kontakt os på:
            </p>
            <div class="support-contacts">
              <a
                href="mailto:support@firmafrisor.dk"
                class="support-link"
              >
                <EnvelopeIcon class="w-4 h-4" />
                support@firmafrisor.dk
              </a>
              <a
                href="tel:+4570123456"
                class="support-link"
              >
                <PhoneIcon class="w-4 h-4" />
                +45 70 12 34 56
              </a>
            </div>
          </div>
        </div>
      </div>

      <!-- Error ID for support -->
      <div class="error-footer">
        <span class="error-id">
          Fejl ID: {{ errorId }}
        </span>
        <span class="error-timestamp">
          {{ errorTimestamp }}
        </span>
      </div>
    </div>

    <!-- Normal Content -->
    <slot v-else />
  </div>
</template>

<script setup lang="ts">
import { ref, onErrorCaptured, computed } from 'vue'
import {
  ExclamationTriangleIcon,
  ArrowPathIcon,
  EnvelopeIcon,
  PhoneIcon
} from '@heroicons/vue/24/outline'

// Component state
const hasError = ref(false)
const errorDetails = ref<string | null>(null)
const errorId = ref<string>('')
const errorTimestamp = ref<string>('')
const showErrorDetails = ref(false)

// Environment-based error detail visibility
const isDevelopment = computed(() => import.meta.env.DEV)

// Error capture
onErrorCaptured((error: Error, vm, info: string) => {
  console.error('Error boundary caught an error:', error)
  console.error('Component instance:', vm)
  console.error('Error info:', info)

  // Set error state
  hasError.value = true
  errorDetails.value = `${error.message}\n\nStack trace:\n${error.stack}`
  errorId.value = generateErrorId()
  errorTimestamp.value = new Date().toLocaleString('da-DK')

  // Show details in development
  if (isDevelopment.value) {
    showErrorDetails.value = true
  }

  // Report error to external service
  reportError(error, vm, info)

  // Prevent the error from propagating further
  return false
})

// Methods
function generateErrorId(): string {
  return Math.random().toString(36).substr(2, 9).toUpperCase()
}

function reportError(error: Error, vm: any, info: string) {
  // Report to error tracking service (Sentry, LogRocket, etc.)
  if (typeof window !== 'undefined' && (window as any).Sentry) {
    (window as any).Sentry.captureException(error, {
      contexts: {
        vue: {
          componentName: vm?.$options.name || 'Unknown',
          errorInfo: info,
          errorId: errorId.value
        }
      },
      tags: {
        errorBoundary: true
      }
    })
  }

  // Send to custom error endpoint
  if (import.meta.env.PROD) {
    fetch('/api/errors', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json'
      },
      body: JSON.stringify({
        error_id: errorId.value,
        message: error.message,
        stack: error.stack,
        component_info: info,
        component_name: vm?.$options.name || 'Unknown',
        url: window.location.href,
        user_agent: navigator.userAgent,
        timestamp: new Date().toISOString()
      })
    }).catch(console.error)
  }
}

function handleReload() {
  window.location.reload()
}

function handleRetry() {
  // Reset error state to try rendering again
  hasError.value = false
  errorDetails.value = null
  showErrorDetails.value = false

  // Announce retry to screen readers
  announceToScreenReader('Prøver at genindlæse indhold')
}

function announceToScreenReader(message: string) {
  const announcement = document.createElement('div')
  announcement.setAttribute('aria-live', 'polite')
  announcement.setAttribute('aria-atomic', 'true')
  announcement.className = 'sr-only'
  announcement.textContent = message

  document.body.appendChild(announcement)

  setTimeout(() => {
    document.body.removeChild(announcement)
  }, 1000)
}
</script>

<style scoped>
.error-boundary {
  @apply min-h-screen;
}

.error-state {
  @apply min-h-screen flex items-center justify-center p-4 bg-neutral-50;
}

.error-content {
  @apply max-w-lg w-full bg-white rounded-lg shadow-medium p-8 text-center space-y-6;
}

.error-icon {
  @apply flex justify-center;
}

.error-details {
  @apply space-y-4;
}

.error-title {
  @apply text-2xl font-bold text-neutral-900;
}

.error-message {
  @apply text-neutral-600 leading-relaxed;
}

.error-technical {
  @apply mt-6 border-t border-neutral-200 pt-6;
}

.error-details-toggle {
  @apply text-left;
}

.error-details-summary {
  @apply cursor-pointer text-sm font-medium text-neutral-700 hover:text-neutral-900 transition-colors duration-200;
}

.error-details-content {
  @apply mt-3 p-4 bg-neutral-100 rounded-md;
}

.error-stack {
  @apply text-xs font-mono text-neutral-600 whitespace-pre-wrap overflow-auto max-h-48;
}

.error-actions {
  @apply flex flex-col gap-3 sm:flex-row sm:justify-center;
}

.error-support {
  @apply border-t border-neutral-200 pt-6 space-y-3;
}

.support-text {
  @apply text-sm text-neutral-600;
}

.support-contacts {
  @apply flex flex-col gap-2 sm:flex-row sm:justify-center sm:gap-4;
}

.support-link {
  @apply inline-flex items-center gap-2 text-primary-600 hover:text-primary-700 transition-colors duration-200 text-sm;
}

.error-footer {
  @apply mt-6 pt-4 border-t border-neutral-200 flex justify-between items-center text-xs text-neutral-500;
}

.error-id {
  @apply font-mono;
}

/* Responsive adjustments */
@media (max-width: 640px) {
  .error-content {
    @apply p-6;
  }

  .error-actions {
    @apply space-y-2;
  }

  .error-actions .btn {
    @apply w-full;
  }

  .error-footer {
    @apply flex-col gap-1 items-start;
  }
}

/* High contrast mode */
@media (prefers-contrast: high) {
  .error-content {
    @apply border-2 border-neutral-400;
  }

  .error-details-content {
    @apply border border-neutral-400;
  }
}

/* Print styles */
@media print {
  .error-state {
    @apply bg-white;
  }

  .error-content {
    @apply shadow-none border border-neutral-400;
  }

  .error-actions {
    @apply hidden;
  }
}

/* Dark mode */
@media (prefers-color-scheme: dark) {
  .error-state {
    @apply bg-neutral-900;
  }

  .error-content {
    @apply bg-neutral-800 text-white;
  }

  .error-title {
    @apply text-white;
  }

  .error-message {
    @apply text-neutral-300;
  }

  .error-details-content {
    @apply bg-neutral-700;
  }

  .error-stack {
    @apply text-neutral-400;
  }
}
</style>