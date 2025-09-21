<template>
  <component
    :is="tag"
    :type="tag === 'button' ? type : undefined"
    :href="tag === 'a' ? href : undefined"
    :to="tag === 'router-link' ? to : undefined"
    :disabled="disabled || loading"
    :aria-pressed="toggle ? pressed : undefined"
    :aria-expanded="toggle && hasDropdown ? expanded : undefined"
    :aria-haspopup="hasDropdown"
    :aria-label="ariaLabel"
    :aria-describedby="ariaDescribedBy"
    class="accessible-button"
    :class="buttonClasses"
    @click="handleClick"
    @keydown="handleKeydown"
  >
    <!-- Loading state -->
    <span
      v-if="loading"
      class="loading-wrapper"
      aria-hidden="true"
    >
      <svg
        class="loading-spinner"
        viewBox="0 0 24 24"
        fill="none"
      >
        <circle
          cx="12"
          cy="12"
          r="10"
          stroke="currentColor"
          stroke-width="2"
          stroke-linecap="round"
          stroke-dasharray="32"
          stroke-dashoffset="32"
        />
      </svg>
    </span>

    <!-- Icon (prefix) -->
    <span
      v-if="$slots.icon || icon"
      class="button-icon"
      :class="{ 'icon-only': !$slots.default && !label }"
      aria-hidden="true"
    >
      <slot name="icon">
        <component
          v-if="icon"
          :is="icon"
          :class="iconSize"
        />
      </slot>
    </span>

    <!-- Button content -->
    <span
      v-if="$slots.default || label"
      class="button-content"
      :class="{ 'sr-only': iconOnly }"
    >
      <slot>{{ label }}</slot>
    </span>

    <!-- Loading text for screen readers -->
    <span
      v-if="loading"
      class="sr-only"
    >
      {{ loadingText }}
    </span>

    <!-- Suffix icon -->
    <span
      v-if="$slots.suffix || suffixIcon"
      class="button-suffix"
      aria-hidden="true"
    >
      <slot name="suffix">
        <component
          v-if="suffixIcon"
          :is="suffixIcon"
          :class="iconSize"
        />
      </slot>
    </span>
  </component>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useScreenReaderAnnouncements } from '@/composables/useAccessibility'

// Props
interface Props {
  // Content
  label?: string
  icon?: any
  suffixIcon?: any
  iconOnly?: boolean

  // Behavior
  type?: 'button' | 'submit' | 'reset'
  tag?: 'button' | 'a' | 'router-link'
  href?: string
  to?: string | object
  disabled?: boolean
  loading?: boolean
  loadingText?: string

  // Visual
  variant?: 'primary' | 'secondary' | 'outline' | 'ghost' | 'danger' | 'success'
  size?: 'xs' | 'sm' | 'md' | 'lg' | 'xl'
  rounded?: boolean
  fullWidth?: boolean

  // Interactive states
  toggle?: boolean
  pressed?: boolean
  expanded?: boolean
  hasDropdown?: boolean

  // Accessibility
  ariaLabel?: string
  ariaDescribedBy?: string
}

const props = withDefaults(defineProps<Props>(), {
  type: 'button',
  tag: 'button',
  variant: 'primary',
  size: 'md',
  loadingText: 'Indlæser...',
  toggle: false,
  pressed: false,
  expanded: false,
  hasDropdown: false,
  rounded: false,
  fullWidth: false,
  iconOnly: false
})

// Emits
const emit = defineEmits<{
  click: [event: MouseEvent]
  keydown: [event: KeyboardEvent]
}>()

// Composables
const { announce } = useScreenReaderAnnouncements()

// Computed
const buttonClasses = computed(() => [
  // Base classes
  'inline-flex items-center justify-center font-medium transition-all duration-200',
  'focus:outline-none focus:ring-2 focus:ring-offset-2',
  'disabled:cursor-not-allowed disabled:opacity-60',
  'min-h-[44px]', // Minimum touch target size

  // Size classes
  {
    'px-2.5 py-1.5 text-xs': props.size === 'xs',
    'px-3 py-2 text-sm': props.size === 'sm',
    'px-4 py-2.5 text-sm': props.size === 'md',
    'px-5 py-3 text-base': props.size === 'lg',
    'px-6 py-3.5 text-lg': props.size === 'xl'
  },

  // Variant classes
  {
    // Primary
    'bg-primary-600 text-white border-primary-600': props.variant === 'primary' && !props.disabled,
    'hover:bg-primary-700 hover:border-primary-700': props.variant === 'primary' && !props.disabled && !props.loading,
    'focus:ring-primary-500': props.variant === 'primary',

    // Secondary
    'bg-neutral-600 text-white border-neutral-600': props.variant === 'secondary' && !props.disabled,
    'hover:bg-neutral-700 hover:border-neutral-700': props.variant === 'secondary' && !props.disabled && !props.loading,
    'focus:ring-neutral-500': props.variant === 'secondary',

    // Outline
    'bg-transparent text-primary-600 border border-primary-600': props.variant === 'outline' && !props.disabled,
    'hover:bg-primary-50': props.variant === 'outline' && !props.disabled && !props.loading,
    'focus:ring-primary-500': props.variant === 'outline',

    // Ghost
    'bg-transparent text-primary-600 border-transparent': props.variant === 'ghost' && !props.disabled,
    'hover:bg-primary-50': props.variant === 'ghost' && !props.disabled && !props.loading,
    'focus:ring-primary-500': props.variant === 'ghost',

    // Danger
    'bg-red-600 text-white border-red-600': props.variant === 'danger' && !props.disabled,
    'hover:bg-red-700 hover:border-red-700': props.variant === 'danger' && !props.disabled && !props.loading,
    'focus:ring-red-500': props.variant === 'danger',

    // Success
    'bg-green-600 text-white border-green-600': props.variant === 'success' && !props.disabled,
    'hover:bg-green-700 hover:border-green-700': props.variant === 'success' && !props.disabled && !props.loading,
    'focus:ring-green-500': props.variant === 'success'
  },

  // Shape classes
  {
    'rounded-md': !props.rounded,
    'rounded-full': props.rounded
  },

  // Width classes
  {
    'w-full': props.fullWidth,
    'w-auto': !props.fullWidth
  },

  // Icon only classes
  {
    'aspect-square': props.iconOnly,
    'px-0': props.iconOnly && (props.size === 'xs' || props.size === 'sm'),
    'px-0': props.iconOnly && props.size === 'md',
    'px-0': props.iconOnly && (props.size === 'lg' || props.size === 'xl')
  },

  // State classes
  {
    'opacity-60 cursor-wait': props.loading
  }
])

const iconSize = computed(() => {
  const sizeMap = {
    xs: 'w-3 h-3',
    sm: 'w-4 h-4',
    md: 'w-5 h-5',
    lg: 'w-6 h-6',
    xl: 'w-7 h-7'
  }
  return sizeMap[props.size]
})

// Methods
function handleClick(event: MouseEvent) {
  if (props.disabled || props.loading) {
    event.preventDefault()
    return
  }

  // Announce loading state if applicable
  if (props.loading) {
    announce(props.loadingText)
  }

  emit('click', event)
}

function handleKeydown(event: KeyboardEvent) {
  // Handle toggle behavior
  if (props.toggle && (event.key === 'Enter' || event.key === ' ')) {
    event.preventDefault()
    const newPressed = !props.pressed
    announce(newPressed ? 'Aktiveret' : 'Deaktiveret')
  }

  emit('keydown', event)
}
</script>

<style scoped>
.accessible-button {
  @apply relative overflow-hidden;
}

.loading-wrapper {
  @apply absolute inset-0 flex items-center justify-center;
}

.loading-spinner {
  @apply w-5 h-5 animate-spin;
}

.button-icon {
  @apply flex-shrink-0;
}

.button-icon:not(.icon-only) {
  @apply mr-2;
}

.button-content {
  @apply flex-1 text-center;
}

.button-suffix {
  @apply flex-shrink-0 ml-2;
}

/* Loading animation */
@keyframes spin {
  to {
    transform: rotate(360deg);
  }
}

.loading-spinner {
  animation: spin 1s linear infinite;
}

.loading-spinner circle {
  animation: dash 1.5s ease-in-out infinite;
}

@keyframes dash {
  0% {
    stroke-dasharray: 1, 32;
    stroke-dashoffset: 0;
  }
  50% {
    stroke-dasharray: 16, 32;
    stroke-dashoffset: -8;
  }
  100% {
    stroke-dasharray: 16, 32;
    stroke-dashoffset: -24;
  }
}

/* High contrast mode */
@media (prefers-contrast: high) {
  .accessible-button {
    @apply border-2;
  }

  .accessible-button[aria-pressed="true"] {
    @apply border-black bg-black text-white;
  }
}

/* Reduced motion */
@media (prefers-reduced-motion: reduce) {
  .accessible-button {
    @apply transition-none;
  }

  .loading-spinner,
  .loading-spinner circle {
    @apply animate-none;
  }
}

/* Dark mode support */
@media (prefers-color-scheme: dark) {
  .accessible-button {
    /* Dark mode styles will be handled by the variant classes */
  }
}

/* Print styles */
@media print {
  .accessible-button {
    @apply border border-neutral-400 bg-transparent text-black;
    @apply shadow-none;
  }

  .loading-wrapper,
  .loading-spinner {
    @apply hidden;
  }
}

/* Focus visible for better keyboard navigation */
.accessible-button:focus-visible {
  @apply ring-2 ring-offset-2;
}

/* Remove default button styles when using as different tags */
.accessible-button[href],
.accessible-button[to] {
  @apply no-underline;
}

/* Pressed state for toggle buttons */
.accessible-button[aria-pressed="true"] {
  @apply shadow-inner;
}
</style>