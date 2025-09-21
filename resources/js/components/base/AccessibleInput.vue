<template>
  <div
    class="accessible-input"
    :class="containerClasses"
  >
    <!-- Label -->
    <label
      v-if="label"
      :id="labelId"
      :for="inputId"
      class="input-label"
      :class="labelClasses"
    >
      {{ label }}
      <span
        v-if="required"
        class="required-indicator"
        aria-label="påkrævet felt"
      >
        *
      </span>
    </label>

    <!-- Input wrapper -->
    <div class="input-wrapper">
      <!-- Prefix icon -->
      <div
        v-if="$slots.prefix || prefixIcon"
        class="input-prefix"
        :aria-hidden="true"
      >
        <slot name="prefix">
          <component
            v-if="prefixIcon"
            :is="prefixIcon"
            class="w-5 h-5"
          />
        </slot>
      </div>

      <!-- Input field -->
      <input
        :id="inputId"
        ref="inputRef"
        :type="type"
        :value="modelValue"
        :placeholder="placeholder"
        :disabled="disabled"
        :readonly="readonly"
        :required="required"
        :autocomplete="autocomplete"
        :aria-labelledby="ariaLabelledBy"
        :aria-describedby="ariaDescribedBy"
        :aria-invalid="hasError"
        :aria-required="required"
        class="input-field"
        :class="inputClasses"
        @input="handleInput"
        @blur="handleBlur"
        @focus="handleFocus"
        @keydown="handleKeydown"
      />

      <!-- Suffix content -->
      <div
        v-if="$slots.suffix || suffixIcon || showPasswordToggle"
        class="input-suffix"
      >
        <!-- Password toggle -->
        <button
          v-if="showPasswordToggle"
          type="button"
          class="password-toggle"
          :aria-label="passwordToggleLabel"
          @click="togglePasswordVisibility"
        >
          <EyeIcon v-if="type === 'password'" class="w-5 h-5" />
          <EyeSlashIcon v-else class="w-5 h-5" />
        </button>

        <!-- Custom suffix -->
        <slot name="suffix">
          <component
            v-if="suffixIcon"
            :is="suffixIcon"
            class="w-5 h-5"
          />
        </slot>
      </div>
    </div>

    <!-- Help text -->
    <p
      v-if="helpText"
      :id="helpTextId"
      class="help-text"
    >
      {{ helpText }}
    </p>

    <!-- Error message -->
    <Transition name="error-fade">
      <div
        v-if="hasError"
        :id="errorId"
        class="error-message"
        role="alert"
        aria-live="polite"
      >
        <ExclamationCircleIcon class="error-icon" />
        <span>{{ errorMessage }}</span>
      </div>
    </Transition>

    <!-- Success message -->
    <Transition name="success-fade">
      <div
        v-if="hasSuccess"
        :id="successId"
        class="success-message"
        role="status"
        aria-live="polite"
      >
        <CheckCircleIcon class="success-icon" />
        <span>{{ successMessage }}</span>
      </div>
    </Transition>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, watch, nextTick, onMounted } from 'vue'
import {
  EyeIcon,
  EyeSlashIcon,
  ExclamationCircleIcon,
  CheckCircleIcon
} from '@heroicons/vue/24/outline'
import { useFormAccessibility, useScreenReaderAnnouncements } from '@/composables/useAccessibility'

// Props
interface Props {
  modelValue?: string | number
  type?: 'text' | 'email' | 'password' | 'tel' | 'url' | 'search' | 'number'
  label?: string
  placeholder?: string
  helpText?: string
  errorMessage?: string
  successMessage?: string
  disabled?: boolean
  readonly?: boolean
  required?: boolean
  size?: 'sm' | 'md' | 'lg'
  variant?: 'default' | 'outlined' | 'filled'
  autocomplete?: string
  prefixIcon?: any
  suffixIcon?: any
  showPasswordToggle?: boolean
}

const props = withDefaults(defineProps<Props>(), {
  type: 'text',
  size: 'md',
  variant: 'default',
  showPasswordToggle: false
})

// Emits
const emit = defineEmits<{
  'update:modelValue': [value: string | number]
  'blur': [event: FocusEvent]
  'focus': [event: FocusEvent]
  'keydown': [event: KeyboardEvent]
}>()

// Composables
const { generateId, announceValidationError, announceValidationSuccess } = useFormAccessibility()
const { announce } = useScreenReaderAnnouncements()

// Refs
const inputRef = ref<HTMLInputElement>()
const internalType = ref(props.type)

// Generated IDs
const inputId = generateId('input')
const labelId = generateId('label')
const helpTextId = generateId('help')
const errorId = generateId('error')
const successId = generateId('success')

// Computed
const hasError = computed(() => Boolean(props.errorMessage))
const hasSuccess = computed(() => Boolean(props.successMessage))

const ariaLabelledBy = computed(() => {
  const ids = []
  if (props.label) ids.push(labelId)
  return ids.join(' ') || undefined
})

const ariaDescribedBy = computed(() => {
  const ids = []
  if (props.helpText) ids.push(helpTextId)
  if (hasError.value) ids.push(errorId)
  if (hasSuccess.value) ids.push(successId)
  return ids.join(' ') || undefined
})

const passwordToggleLabel = computed(() =>
  internalType.value === 'password' ? 'Vis adgangskode' : 'Skjul adgangskode'
)

const containerClasses = computed(() => [
  'w-full',
  {
    'opacity-60': props.disabled,
    'has-error': hasError.value,
    'has-success': hasSuccess.value
  }
])

const labelClasses = computed(() => [
  'block text-sm font-medium mb-2',
  {
    'text-neutral-700': !hasError.value && !hasSuccess.value,
    'text-red-700': hasError.value,
    'text-green-700': hasSuccess.value,
    'cursor-not-allowed': props.disabled
  }
])

const inputClasses = computed(() => [
  'w-full transition-colors duration-200',
  'focus:outline-none focus:ring-2 focus:ring-offset-1',
  'disabled:cursor-not-allowed disabled:opacity-60',
  'placeholder:text-neutral-400',
  // Size classes
  {
    'px-3 py-2 text-sm': props.size === 'sm',
    'px-4 py-3 text-base': props.size === 'md',
    'px-5 py-4 text-lg': props.size === 'lg'
  },
  // Variant classes
  {
    'border border-neutral-300 rounded-md bg-white': props.variant === 'default',
    'border-2 border-neutral-300 rounded-lg bg-transparent': props.variant === 'outlined',
    'border-0 rounded-md bg-neutral-100': props.variant === 'filled'
  },
  // State classes
  {
    'border-red-300 focus:border-red-500 focus:ring-red-500/20': hasError.value,
    'border-green-300 focus:border-green-500 focus:ring-green-500/20': hasSuccess.value && !hasError.value,
    'border-neutral-300 focus:border-primary-500 focus:ring-primary-500/20': !hasError.value && !hasSuccess.value
  },
  // Padding adjustments for icons
  {
    'pl-10': props.prefixIcon || $slots.prefix,
    'pr-10': props.suffixIcon || $slots.suffix || props.showPasswordToggle
  }
])

// Methods
function handleInput(event: Event) {
  const target = event.target as HTMLInputElement
  emit('update:modelValue', target.value)
}

function handleBlur(event: FocusEvent) {
  emit('blur', event)
}

function handleFocus(event: FocusEvent) {
  emit('focus', event)
}

function handleKeydown(event: KeyboardEvent) {
  emit('keydown', event)
}

function togglePasswordVisibility() {
  internalType.value = internalType.value === 'password' ? 'text' : 'password'

  // Announce to screen readers
  announce(passwordToggleLabel.value)

  // Maintain focus
  nextTick(() => {
    inputRef.value?.focus()
  })
}

function focus() {
  inputRef.value?.focus()
}

function blur() {
  inputRef.value?.blur()
}

// Watch for validation changes
watch(() => props.errorMessage, (newError, oldError) => {
  if (newError && newError !== oldError) {
    announceValidationError(props.label || 'Felt', newError)
  }
})

watch(() => props.successMessage, (newSuccess, oldSuccess) => {
  if (newSuccess && newSuccess !== oldSuccess) {
    announceValidationSuccess(props.label || 'Felt')
  }
})

// Expose methods for parent components
defineExpose({
  focus,
  blur,
  inputRef
})
</script>

<style scoped>
.accessible-input {
  @apply relative;
}

.input-label {
  @apply transition-colors duration-200;
}

.required-indicator {
  @apply text-red-500 ml-1;
}

.input-wrapper {
  @apply relative;
}

.input-prefix,
.input-suffix {
  @apply absolute top-1/2 transform -translate-y-1/2 flex items-center justify-center;
  @apply text-neutral-400 pointer-events-none;
}

.input-prefix {
  @apply left-3;
}

.input-suffix {
  @apply right-3;
}

.password-toggle {
  @apply pointer-events-auto p-1 rounded-md transition-colors duration-200;
  @apply hover:bg-neutral-100 focus:outline-none focus:ring-2 focus:ring-primary-500/20;
  @apply text-neutral-500 hover:text-neutral-700;
}

.input-field {
  @apply min-h-[44px]; /* Minimum touch target size */
}

.help-text {
  @apply text-sm text-neutral-600 mt-1;
}

.error-message,
.success-message {
  @apply flex items-center gap-2 text-sm mt-1;
}

.error-message {
  @apply text-red-700;
}

.success-message {
  @apply text-green-700;
}

.error-icon,
.success-icon {
  @apply w-4 h-4 flex-shrink-0;
}

/* Animations */
.error-fade-enter-active,
.error-fade-leave-active,
.success-fade-enter-active,
.success-fade-leave-active {
  @apply transition-all duration-200 ease-in-out;
}

.error-fade-enter-from,
.error-fade-leave-to,
.success-fade-enter-from,
.success-fade-leave-to {
  @apply opacity-0 transform -translate-y-1;
}

/* High contrast mode */
@media (prefers-contrast: high) {
  .input-field {
    @apply border-2;
  }

  .has-error .input-field {
    @apply border-red-600;
  }

  .has-success .input-field {
    @apply border-green-600;
  }
}

/* Reduced motion */
@media (prefers-reduced-motion: reduce) {
  .input-field,
  .error-fade-enter-active,
  .error-fade-leave-active,
  .success-fade-enter-active,
  .success-fade-leave-active,
  .password-toggle {
    @apply transition-none;
  }
}

/* Dark mode support */
@media (prefers-color-scheme: dark) {
  .input-label {
    @apply text-neutral-300;
  }

  .input-field {
    @apply bg-neutral-800 border-neutral-600 text-white;
    @apply placeholder:text-neutral-400;
  }

  .help-text {
    @apply text-neutral-400;
  }
}

/* Print styles */
@media print {
  .input-suffix,
  .password-toggle {
    @apply hidden;
  }

  .input-field {
    @apply border-neutral-400 bg-transparent;
  }
}
</style>