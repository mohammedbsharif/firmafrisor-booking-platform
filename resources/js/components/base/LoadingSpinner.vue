<template>
  <div
    class="loading-spinner"
    :class="[
      sizeClasses,
      colorClasses,
      { 'inline': inline }
    ]"
    role="status"
    :aria-label="ariaLabel"
  >
    <svg
      class="animate-spin"
      :class="spinnerClasses"
      xmlns="http://www.w3.org/2000/svg"
      fill="none"
      viewBox="0 0 24 24"
    >
      <circle
        class="opacity-25"
        cx="12"
        cy="12"
        r="10"
        stroke="currentColor"
        stroke-width="4"
      />
      <path
        class="opacity-75"
        fill="currentColor"
        d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"
      />
    </svg>

    <span
      v-if="text"
      class="loading-text"
      :class="textClasses"
    >
      {{ text }}
    </span>

    <!-- Screen reader text -->
    <span class="sr-only">
      {{ srText }}
    </span>
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'

interface Props {
  size?: 'xs' | 'sm' | 'md' | 'lg' | 'xl'
  color?: 'primary' | 'secondary' | 'neutral' | 'white'
  text?: string
  inline?: boolean
  fullHeight?: boolean
  ariaLabel?: string
}

const props = withDefaults(defineProps<Props>(), {
  size: 'md',
  color: 'primary',
  text: '',
  inline: false,
  fullHeight: false,
  ariaLabel: 'Indlæser'
})

const srText = computed(() => {
  if (props.text) {
    return `${props.ariaLabel}: ${props.text}`
  }
  return props.ariaLabel
})

const sizeClasses = computed(() => {
  const classes = {
    'xs': 'gap-1',
    'sm': 'gap-2',
    'md': 'gap-3',
    'lg': 'gap-4',
    'xl': 'gap-5'
  }

  return `${classes[props.size]} ${props.fullHeight ? 'min-h-[200px]' : ''}`
})

const spinnerClasses = computed(() => {
  const sizes = {
    'xs': 'w-3 h-3',
    'sm': 'w-4 h-4',
    'md': 'w-6 h-6',
    'lg': 'w-8 h-8',
    'xl': 'w-12 h-12'
  }

  return sizes[props.size]
})

const colorClasses = computed(() => {
  const colors = {
    'primary': 'text-primary-600',
    'secondary': 'text-secondary-600',
    'neutral': 'text-neutral-600',
    'white': 'text-white'
  }

  return colors[props.color]
})

const textClasses = computed(() => {
  const sizes = {
    'xs': 'text-xs',
    'sm': 'text-sm',
    'md': 'text-sm',
    'lg': 'text-base',
    'xl': 'text-lg'
  }

  return `${sizes[props.size]} font-medium`
})
</script>

<style scoped>
.loading-spinner {
  @apply flex items-center justify-center;
}

.loading-spinner.inline {
  @apply inline-flex;
}

.loading-text {
  @apply text-neutral-700;
}

/* High contrast mode support */
@media (prefers-contrast: high) {
  .loading-spinner {
    @apply text-black;
  }
}

/* Reduced motion support */
@media (prefers-reduced-motion: reduce) {
  .animate-spin {
    animation: spin 2s linear infinite;
  }
}
</style>