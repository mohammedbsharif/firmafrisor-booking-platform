<template>
  <Transition
    name="fade"
    appear
  >
    <div
      v-if="show"
      class="error-alert"
      :class="[
        typeClasses,
        sizeClasses,
        { 'rounded-lg': !inline, 'rounded': inline }
      ]"
      role="alert"
      :aria-live="ariaLive"
    >
      <div class="error-content">
        <!-- Icon -->
        <div class="error-icon">
          <component
            :is="iconComponent"
            class="icon"
            :class="iconSizeClasses"
            aria-hidden="true"
          />
        </div>

        <!-- Content -->
        <div class="error-text">
          <h3
            v-if="title"
            class="error-title"
            :class="titleSizeClasses"
          >
            {{ title }}
          </h3>

          <div
            class="error-message"
            :class="messageSizeClasses"
          >
            <slot>
              {{ message }}
            </slot>
          </div>

          <!-- Action links/buttons -->
          <div
            v-if="$slots.actions || retryAction || dismissible"
            class="error-actions"
            :class="actionsSizeClasses"
          >
            <slot name="actions">
              <button
                v-if="retryAction"
                type="button"
                class="retry-button"
                :class="buttonClasses"
                @click="handleRetry"
              >
                Prøv igen
              </button>
            </slot>

            <button
              v-if="dismissible"
              type="button"
              class="dismiss-button"
              :class="dismissButtonClasses"
              :aria-label="dismissLabel"
              @click="handleDismiss"
            >
              <XMarkIcon class="w-4 h-4" />
            </button>
          </div>
        </div>
      </div>
    </div>
  </Transition>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import {
  ExclamationTriangleIcon,
  XCircleIcon,
  InformationCircleIcon,
  CheckCircleIcon,
  XMarkIcon
} from '@heroicons/vue/24/outline'

interface Props {
  type?: 'error' | 'warning' | 'info' | 'success'
  size?: 'sm' | 'md' | 'lg'
  title?: string
  message?: string
  dismissible?: boolean
  retryAction?: () => void | Promise<void>
  inline?: boolean
  show?: boolean
  ariaLive?: 'polite' | 'assertive'
  dismissLabel?: string
}

const props = withDefaults(defineProps<Props>(), {
  type: 'error',
  size: 'md',
  title: '',
  message: '',
  dismissible: false,
  retryAction: undefined,
  inline: false,
  show: true,
  ariaLive: 'polite',
  dismissLabel: 'Luk besked'
})

const emit = defineEmits<{
  dismiss: []
  retry: []
}>()

const isRetrying = ref(false)

const iconComponent = computed(() => {
  const icons = {
    error: XCircleIcon,
    warning: ExclamationTriangleIcon,
    info: InformationCircleIcon,
    success: CheckCircleIcon
  }
  return icons[props.type]
})

const typeClasses = computed(() => {
  const classes = {
    error: 'bg-red-50 border-red-200 text-red-800',
    warning: 'bg-yellow-50 border-yellow-200 text-yellow-800',
    info: 'bg-blue-50 border-blue-200 text-blue-800',
    success: 'bg-green-50 border-green-200 text-green-800'
  }
  return classes[props.type]
})

const sizeClasses = computed(() => {
  const classes = {
    sm: 'p-3',
    md: 'p-4',
    lg: 'p-6'
  }
  return classes[props.size]
})

const iconSizeClasses = computed(() => {
  const classes = {
    sm: 'w-4 h-4',
    md: 'w-5 h-5',
    lg: 'w-6 h-6'
  }
  return classes[props.size]
})

const titleSizeClasses = computed(() => {
  const classes = {
    sm: 'text-sm',
    md: 'text-sm',
    lg: 'text-base'
  }
  return classes[props.size]
})

const messageSizeClasses = computed(() => {
  const classes = {
    sm: 'text-xs',
    md: 'text-sm',
    lg: 'text-sm'
  }
  return classes[props.size]
})

const actionsSizeClasses = computed(() => {
  const classes = {
    sm: 'mt-2',
    md: 'mt-3',
    lg: 'mt-4'
  }
  return classes[props.size]
})

const buttonClasses = computed(() => {
  const colorClasses = {
    error: 'text-red-700 bg-red-100 hover:bg-red-200 focus:ring-red-500',
    warning: 'text-yellow-700 bg-yellow-100 hover:bg-yellow-200 focus:ring-yellow-500',
    info: 'text-blue-700 bg-blue-100 hover:bg-blue-200 focus:ring-blue-500',
    success: 'text-green-700 bg-green-100 hover:bg-green-200 focus:ring-green-500'
  }

  const sizeClasses = {
    sm: 'px-2 py-1 text-xs',
    md: 'px-3 py-1.5 text-sm',
    lg: 'px-4 py-2 text-sm'
  }

  return `${colorClasses[props.type]} ${sizeClasses[props.size]} font-medium rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 transition-colors duration-200 disabled:opacity-50 disabled:cursor-not-allowed`
})

const dismissButtonClasses = computed(() => {
  const colorClasses = {
    error: 'text-red-400 hover:text-red-600',
    warning: 'text-yellow-400 hover:text-yellow-600',
    info: 'text-blue-400 hover:text-blue-600',
    success: 'text-green-400 hover:text-green-600'
  }

  return `${colorClasses[props.type]} hover:bg-white hover:bg-opacity-20 rounded-md p-1 transition-colors duration-200 focus:outline-none focus:ring-2 focus:ring-offset-2`
})

async function handleRetry() {
  if (!props.retryAction || isRetrying.value) return

  isRetrying.value = true
  try {
    await props.retryAction()
    emit('retry')
  } catch (error) {
    console.error('Retry action failed:', error)
  } finally {
    isRetrying.value = false
  }
}

function handleDismiss() {
  emit('dismiss')
}
</script>

<style scoped>
.error-alert {
  @apply border;
}

.error-content {
  @apply flex items-start;
}

.error-icon {
  @apply flex-shrink-0;
}

.error-text {
  @apply ml-3 flex-1;
}

.error-title {
  @apply font-medium;
}

.error-message {
  @apply mt-1;
}

.error-actions {
  @apply flex items-center justify-between;
}

.retry-button {
  @apply disabled:opacity-50 disabled:cursor-not-allowed;
}

.dismiss-button {
  @apply ml-auto;
}

/* Transitions */
.fade-enter-active,
.fade-leave-active {
  transition: opacity 0.3s ease;
}

.fade-enter-from,
.fade-leave-to {
  opacity: 0;
}

/* High contrast mode support */
@media (prefers-contrast: high) {
  .error-alert {
    @apply border-2;
  }
}

/* Reduced motion support */
@media (prefers-reduced-motion: reduce) {
  .fade-enter-active,
  .fade-leave-active {
    transition: none;
  }
}
</style>