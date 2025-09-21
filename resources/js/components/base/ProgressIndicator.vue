<template>
  <div
    class="progress-indicator"
    :class="orientationClasses"
    role="progressbar"
    :aria-valuenow="currentStepIndex + 1"
    :aria-valuemin="1"
    :aria-valuemax="steps.length"
    :aria-label="ariaLabel"
  >
    <!-- Steps list -->
    <ol class="steps-list" :class="stepsListClasses">
      <li
        v-for="(step, index) in steps"
        :key="step.key"
        class="step-item"
        :class="[
          getStepClasses(step, index),
          { 'step-optional': step.is_optional }
        ]"
      >
        <!-- Connector line (before step) -->
        <div
          v-if="index > 0"
          class="step-connector"
          :class="getConnectorClasses(index)"
          aria-hidden="true"
        />

        <!-- Step content -->
        <div class="step-content">
          <!-- Step circle/icon -->
          <div
            class="step-circle"
            :class="getStepCircleClasses(step, index)"
          >
            <!-- Completed icon -->
            <CheckIcon
              v-if="step.is_completed"
              class="step-icon w-4 h-4"
              aria-hidden="true"
            />
            <!-- Current step icon -->
            <div
              v-else-if="step.is_active"
              class="step-current-dot"
              aria-hidden="true"
            />
            <!-- Step number -->
            <span
              v-else
              class="step-number"
              :class="getStepNumberClasses(step)"
            >
              {{ getVisibleStepNumber(index) }}
            </span>
          </div>

          <!-- Step details -->
          <div
            v-if="showLabels"
            class="step-details"
            :class="detailsClasses"
          >
            <div class="step-title" :class="titleClasses">
              {{ step.title }}
              <span
                v-if="step.is_optional"
                class="step-optional-label"
              >
                (valgfri)
              </span>
            </div>
            <div
              v-if="showDescriptions && step.description"
              class="step-description"
              :class="descriptionClasses"
            >
              {{ step.description }}
            </div>
          </div>
        </div>
      </li>
    </ol>

    <!-- Progress bar (alternative visualization) -->
    <div
      v-if="showProgressBar"
      class="progress-bar"
      :class="progressBarClasses"
    >
      <div
        class="progress-fill"
        :class="progressFillClasses"
        :style="{ width: `${progressPercentage}%` }"
      />
    </div>

    <!-- Progress text -->
    <div
      v-if="showProgressText"
      class="progress-text"
      :class="progressTextClasses"
    >
      <span class="progress-current">Trin {{ currentStepIndex + 1 }}</span>
      <span class="progress-separator">af</span>
      <span class="progress-total">{{ totalSteps }}</span>
      <span
        v-if="progressPercentage > 0"
        class="progress-percentage"
      >
        ({{ Math.round(progressPercentage) }}%)
      </span>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { CheckIcon } from '@heroicons/vue/24/solid'
import type { BookingStep } from '@/types/booking'

interface Props {
  steps: BookingStep[]
  currentStep: number
  orientation?: 'horizontal' | 'vertical'
  size?: 'sm' | 'md' | 'lg'
  showLabels?: boolean
  showDescriptions?: boolean
  showProgressBar?: boolean
  showProgressText?: boolean
  clickable?: boolean
  ariaLabel?: string
}

const props = withDefaults(defineProps<Props>(), {
  orientation: 'horizontal',
  size: 'md',
  showLabels: true,
  showDescriptions: false,
  showProgressBar: false,
  showProgressText: false,
  clickable: false,
  ariaLabel: 'Booking fremskridt'
})

const emit = defineEmits<{
  stepClick: [stepIndex: number]
}>()

const currentStepIndex = computed(() => props.currentStep)

const totalSteps = computed(() => {
  return props.steps.filter(step => !step.is_optional).length
})

const completedSteps = computed(() => {
  return props.steps.filter(step => step.is_completed && !step.is_optional).length
})

const progressPercentage = computed(() => {
  if (totalSteps.value === 0) return 0
  return (completedSteps.value / totalSteps.value) * 100
})

const orientationClasses = computed(() => {
  return props.orientation === 'vertical' ? 'flex-col' : 'flex-row'
})

const stepsListClasses = computed(() => {
  const baseClasses = 'flex'
  const orientationClasses = props.orientation === 'vertical'
    ? 'flex-col space-y-6'
    : 'flex-row items-center justify-between w-full'

  return `${baseClasses} ${orientationClasses}`
})

const detailsClasses = computed(() => {
  const sizeClasses = {
    sm: 'ml-3',
    md: 'ml-4',
    lg: 'ml-5'
  }

  const orientationClasses = props.orientation === 'vertical'
    ? sizeClasses[props.size]
    : 'mt-2 text-center'

  return orientationClasses
})

const titleClasses = computed(() => {
  const sizeClasses = {
    sm: 'text-xs',
    md: 'text-sm',
    lg: 'text-base'
  }

  return `font-medium ${sizeClasses[props.size]}`
})

const descriptionClasses = computed(() => {
  const sizeClasses = {
    sm: 'text-xs',
    md: 'text-xs',
    lg: 'text-sm'
  }

  return `text-neutral-500 mt-1 ${sizeClasses[props.size]}`
})

const progressBarClasses = computed(() => {
  const sizeClasses = {
    sm: 'h-1',
    md: 'h-2',
    lg: 'h-3'
  }

  return `w-full bg-neutral-200 rounded-full overflow-hidden ${sizeClasses[props.size]}`
})

const progressFillClasses = computed(() => {
  return 'h-full bg-primary-600 transition-all duration-500 ease-out'
})

const progressTextClasses = computed(() => {
  const sizeClasses = {
    sm: 'text-xs',
    md: 'text-sm',
    lg: 'text-base'
  }

  return `text-center text-neutral-600 mt-4 ${sizeClasses[props.size]}`
})

function getStepClasses(step: BookingStep, index: number) {
  const baseClasses = 'relative flex items-center'

  if (props.clickable && (step.is_completed || index <= currentStepIndex.value)) {
    return `${baseClasses} cursor-pointer hover:opacity-80 transition-opacity duration-200`
  }

  return baseClasses
}

function getStepCircleClasses(step: BookingStep, index: number) {
  const sizeClasses = {
    sm: 'w-6 h-6',
    md: 'w-8 h-8',
    lg: 'w-10 h-10'
  }

  const baseClasses = `flex items-center justify-center rounded-full border-2 transition-all duration-200 ${sizeClasses[props.size]}`

  if (step.is_completed) {
    return `${baseClasses} bg-green-600 border-green-600 text-white`
  } else if (step.is_active) {
    return `${baseClasses} bg-primary-600 border-primary-600 text-white`
  } else {
    return `${baseClasses} bg-white border-neutral-300 text-neutral-400`
  }
}

function getStepNumberClasses(step: BookingStep) {
  const sizeClasses = {
    sm: 'text-xs',
    md: 'text-sm',
    lg: 'text-base'
  }

  return `font-medium ${sizeClasses[props.size]}`
}

function getConnectorClasses(index: number) {
  const isCompleted = props.steps[index - 1]?.is_completed
  const colorClasses = isCompleted
    ? 'bg-green-600'
    : 'bg-neutral-300'

  if (props.orientation === 'vertical') {
    return `absolute left-3 top-0 w-0.5 h-6 -translate-y-6 ${colorClasses}`
  } else {
    return `absolute left-0 top-1/2 w-full h-0.5 -translate-y-1/2 -translate-x-full ${colorClasses}`
  }
}

function getVisibleStepNumber(index: number): number {
  // Count only non-optional steps before this one
  let visibleIndex = 1
  for (let i = 0; i < index; i++) {
    if (!props.steps[i].is_optional) {
      visibleIndex++
    }
  }
  return props.steps[index].is_optional ? index + 1 : visibleIndex
}

function handleStepClick(stepIndex: number) {
  if (!props.clickable) return

  const step = props.steps[stepIndex]
  if (step.is_completed || stepIndex <= currentStepIndex.value) {
    emit('stepClick', stepIndex)
  }
}
</script>

<style scoped>
.progress-indicator {
  @apply flex;
}

.steps-list {
  @apply relative;
}

.step-item {
  @apply flex-1;
}

.step-content {
  @apply flex items-center;
}

.step-current-dot {
  @apply w-2 h-2 bg-white rounded-full;
}

.step-optional-label {
  @apply text-xs text-neutral-500 font-normal ml-1;
}

.progress-separator {
  @apply mx-1;
}

.progress-percentage {
  @apply text-neutral-500 ml-1;
}

/* Accessibility improvements */
.step-item:focus-within .step-circle {
  @apply ring-2 ring-primary-500 ring-offset-2;
}

/* High contrast mode support */
@media (prefers-contrast: high) {
  .step-circle {
    @apply border-2;
  }

  .progress-fill {
    @apply bg-black;
  }
}

/* Reduced motion support */
@media (prefers-reduced-motion: reduce) {
  .step-circle,
  .progress-fill {
    transition: none;
  }
}
</style>