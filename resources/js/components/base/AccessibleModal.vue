<template>
  <Teleport to="body">
    <!-- Backdrop -->
    <Transition
      name="backdrop"
      appear
    >
      <div
        v-if="modelValue"
        class="modal-backdrop"
        :aria-hidden="!modelValue"
        @click="handleBackdropClick"
      />
    </Transition>

    <!-- Modal -->
    <Transition
      name="modal"
      appear
      @enter="onEnter"
      @leave="onLeave"
    >
      <div
        v-if="modelValue"
        ref="modalRef"
        class="modal-container"
        role="dialog"
        :aria-modal="true"
        :aria-labelledby="titleId"
        :aria-describedby="descriptionId"
        @keydown="handleKeydown"
      >
        <div
          class="modal-content"
          :class="modalClasses"
        >
          <!-- Header -->
          <header
            v-if="$slots.header || title"
            class="modal-header"
          >
            <div class="modal-title-section">
              <h2
                v-if="title"
                :id="titleId"
                class="modal-title"
              >
                {{ title }}
              </h2>
              <slot
                v-else
                name="header"
                :title-id="titleId"
              />
            </div>

            <AccessibleButton
              v-if="showCloseButton"
              icon-only
              variant="ghost"
              size="sm"
              :aria-label="closeButtonLabel"
              @click="close"
            >
              <template #icon>
                <XMarkIcon class="w-5 h-5" />
              </template>
            </AccessibleButton>
          </header>

          <!-- Description (hidden, for screen readers) -->
          <div
            v-if="description"
            :id="descriptionId"
            class="sr-only"
          >
            {{ description }}
          </div>

          <!-- Content -->
          <main class="modal-body">
            <slot :close="close" />
          </main>

          <!-- Footer -->
          <footer
            v-if="$slots.footer"
            class="modal-footer"
          >
            <slot
              name="footer"
              :close="close"
            />
          </footer>
        </div>
      </div>
    </Transition>
  </Teleport>
</template>

<script setup lang="ts">
import { ref, computed, watch, nextTick, onMounted, onUnmounted } from 'vue'
import { XMarkIcon } from '@heroicons/vue/24/outline'
import {
  useModalAccessibility,
  useFocusManagement,
  useScreenReaderAnnouncements,
  useFormAccessibility
} from '@/composables/useAccessibility'
import AccessibleButton from './AccessibleButton.vue'

// Props
interface Props {
  modelValue: boolean
  title?: string
  description?: string
  size?: 'sm' | 'md' | 'lg' | 'xl' | 'full'
  persistent?: boolean
  showCloseButton?: boolean
  closeButtonLabel?: string
  closeOnBackdrop?: boolean
  closeOnEscape?: boolean
  preventBodyScroll?: boolean
}

const props = withDefaults(defineProps<Props>(), {
  size: 'md',
  persistent: false,
  showCloseButton: true,
  closeButtonLabel: 'Luk dialog',
  closeOnBackdrop: true,
  closeOnEscape: true,
  preventBodyScroll: true
})

// Emits
const emit = defineEmits<{
  'update:modelValue': [value: boolean]
  'close': []
  'opened': []
  'closed': []
}>()

// Composables
const { openModal, closeModal, handleModalKeydown } = useModalAccessibility()
const { saveFocus, restoreFocus } = useFocusManagement()
const { announce } = useScreenReaderAnnouncements()
const { generateId } = useFormAccessibility()

// Refs
const modalRef = ref<HTMLElement>()

// Generated IDs
const titleId = generateId('modal-title')
const descriptionId = generateId('modal-description')

// State
const isBodyScrollLocked = ref(false)

// Computed
const modalClasses = computed(() => [
  'w-full max-h-full overflow-auto',
  'bg-white rounded-lg shadow-xl',
  'mx-4 my-8',
  {
    'max-w-sm': props.size === 'sm',
    'max-w-md': props.size === 'md',
    'max-w-2xl': props.size === 'lg',
    'max-w-6xl': props.size === 'xl',
    'max-w-none mx-0 my-0 h-screen rounded-none': props.size === 'full'
  }
])

// Methods
function close() {
  if (props.persistent) return

  emit('update:modelValue', false)
  emit('close')
}

function handleBackdropClick() {
  if (props.closeOnBackdrop) {
    close()
  }
}

function handleKeydown(event: KeyboardEvent) {
  if (!modalRef.value) return

  if (props.closeOnEscape && event.key === 'Escape') {
    event.preventDefault()
    close()
    return
  }

  // Use modal accessibility helper
  handleModalKeydown(event, modalRef.value, close)
}

function lockBodyScroll() {
  if (props.preventBodyScroll && !isBodyScrollLocked.value) {
    document.body.style.overflow = 'hidden'
    document.body.setAttribute('aria-hidden', 'true')
    isBodyScrollLocked.value = true
  }
}

function unlockBodyScroll() {
  if (isBodyScrollLocked.value) {
    document.body.style.overflow = ''
    document.body.removeAttribute('aria-hidden')
    isBodyScrollLocked.value = false
  }
}

// Transition handlers
function onEnter() {
  if (!modalRef.value) return

  saveFocus()
  lockBodyScroll()
  openModal(modalRef.value)

  // Announce modal opening
  nextTick(() => {
    if (props.title) {
      announce(`Dialog åbnet: ${props.title}`)
    } else {
      announce('Dialog åbnet')
    }
    emit('opened')
  })
}

function onLeave() {
  unlockBodyScroll()
  closeModal(modalRef.value!)
  restoreFocus()

  // Announce modal closing
  announce('Dialog lukket')
  emit('closed')
}

// Watch for model value changes
watch(() => props.modelValue, (isOpen) => {
  if (isOpen) {
    nextTick(() => {
      onEnter()
    })
  } else {
    onLeave()
  }
})

// Cleanup on unmount
onUnmounted(() => {
  unlockBodyScroll()
})
</script>

<style scoped>
.modal-backdrop {
  @apply fixed inset-0 z-40 bg-black bg-opacity-50;
}

.modal-container {
  @apply fixed inset-0 z-50 flex items-center justify-center p-4;
  @apply overflow-y-auto;
}

.modal-content {
  @apply flex flex-col max-h-full;
  @apply animate-in fade-in-0 zoom-in-95 duration-200;
}

.modal-header {
  @apply flex items-center justify-between p-6 border-b border-neutral-200;
  @apply flex-shrink-0;
}

.modal-title-section {
  @apply flex-1 mr-4;
}

.modal-title {
  @apply text-xl font-semibold text-neutral-900;
}

.modal-body {
  @apply flex-1 p-6 overflow-y-auto;
}

.modal-footer {
  @apply flex-shrink-0 px-6 py-4 border-t border-neutral-200;
  @apply bg-neutral-50;
}

/* Transitions */
.backdrop-enter-active,
.backdrop-leave-active {
  @apply transition-opacity duration-200;
}

.backdrop-enter-from,
.backdrop-leave-to {
  @apply opacity-0;
}

.modal-enter-active,
.modal-leave-active {
  @apply transition-all duration-200;
}

.modal-enter-from,
.modal-leave-to {
  @apply opacity-0 scale-95;
}

/* Focus trap styling */
.modal-container:focus {
  @apply outline-none;
}

/* High contrast mode */
@media (prefers-contrast: high) {
  .modal-content {
    @apply border-2 border-black;
  }

  .modal-backdrop {
    @apply bg-black bg-opacity-80;
  }
}

/* Reduced motion */
@media (prefers-reduced-motion: reduce) {
  .backdrop-enter-active,
  .backdrop-leave-active,
  .modal-enter-active,
  .modal-leave-active {
    @apply transition-none;
  }

  .modal-content {
    @apply animate-none;
  }
}

/* Mobile responsive */
@media (max-width: 640px) {
  .modal-container {
    @apply p-2;
  }

  .modal-content {
    @apply mx-2 my-4;
    @apply min-h-0 max-h-[calc(100vh-2rem)];
  }

  .modal-header,
  .modal-body,
  .modal-footer {
    @apply px-4;
  }

  .modal-title {
    @apply text-lg;
  }
}

/* Dark mode support */
@media (prefers-color-scheme: dark) {
  .modal-content {
    @apply bg-neutral-800 text-white;
  }

  .modal-header {
    @apply border-neutral-700;
  }

  .modal-footer {
    @apply bg-neutral-700 border-neutral-600;
  }

  .modal-title {
    @apply text-white;
  }
}

/* Print styles */
@media print {
  .modal-backdrop,
  .modal-container {
    @apply hidden;
  }
}

/* Full size modal adjustments */
.modal-content:has(.modal-full) {
  @apply max-w-none mx-0 my-0 h-screen rounded-none;
}
</style>