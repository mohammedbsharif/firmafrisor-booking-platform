<template>
  <div class="accessible-datepicker">
    <!-- Label -->
    <label
      v-if="label"
      :id="labelId"
      :for="inputId"
      class="datepicker-label"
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
    <div class="datepicker-wrapper">
      <div class="input-container">
        <!-- Date input -->
        <input
          :id="inputId"
          ref="inputRef"
          :value="formattedValue"
          type="text"
          class="datepicker-input"
          :class="inputClasses"
          :placeholder="placeholder"
          :disabled="disabled"
          :readonly="readonly || !allowTyping"
          :required="required"
          :aria-labelledby="ariaLabelledBy"
          :aria-describedby="ariaDescribedBy"
          :aria-invalid="hasError"
          :aria-expanded="isOpen"
          :aria-haspopup="true"
          autocomplete="off"
          @input="handleInput"
          @blur="handleBlur"
          @focus="handleFocus"
          @keydown="handleInputKeydown"
          @click="toggleCalendar"
        />

        <!-- Calendar toggle button -->
        <AccessibleButton
          type="button"
          variant="ghost"
          size="sm"
          icon-only
          class="calendar-toggle"
          :aria-label="toggleButtonLabel"
          :disabled="disabled"
          @click="toggleCalendar"
        >
          <template #icon>
            <CalendarDaysIcon class="w-5 h-5" />
          </template>
        </AccessibleButton>
      </div>

      <!-- Clear button -->
      <AccessibleButton
        v-if="clearable && modelValue"
        type="button"
        variant="ghost"
        size="sm"
        icon-only
        class="clear-button"
        :aria-label="clearButtonLabel"
        :disabled="disabled"
        @click="clearValue"
      >
        <template #icon>
          <XMarkIcon class="w-4 h-4" />
        </template>
      </AccessibleButton>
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

    <!-- Calendar dropdown -->
    <Transition name="calendar-fade">
      <div
        v-if="isOpen"
        ref="calendarRef"
        class="calendar-dropdown"
        role="dialog"
        :aria-label="calendarAriaLabel"
        @keydown="handleCalendarKeydown"
      >
        <!-- Calendar header -->
        <div class="calendar-header">
          <!-- Previous month button -->
          <AccessibleButton
            type="button"
            variant="ghost"
            size="sm"
            icon-only
            :aria-label="previousMonthLabel"
            @click="previousMonth"
          >
            <template #icon>
              <ChevronLeftIcon class="w-5 h-5" />
            </template>
          </AccessibleButton>

          <!-- Month/Year display -->
          <div class="month-year-selector">
            <button
              type="button"
              class="month-button"
              :aria-label="`Skift måned, nuværende måned: ${currentMonthName}`"
              @click="toggleMonthPicker"
            >
              {{ currentMonthName }}
            </button>
            <button
              type="button"
              class="year-button"
              :aria-label="`Skift år, nuværende år: ${currentYear}`"
              @click="toggleYearPicker"
            >
              {{ currentYear }}
            </button>
          </div>

          <!-- Next month button -->
          <AccessibleButton
            type="button"
            variant="ghost"
            size="sm"
            icon-only
            :aria-label="nextMonthLabel"
            @click="nextMonth"
          >
            <template #icon>
              <ChevronRightIcon class="w-5 h-5" />
            </template>
          </AccessibleButton>
        </div>

        <!-- Weekday headers -->
        <div class="weekday-headers">
          <div
            v-for="weekday in weekdayNames"
            :key="weekday.short"
            class="weekday-header"
            :title="weekday.long"
          >
            {{ weekday.short }}
          </div>
        </div>

        <!-- Calendar grid -->
        <div
          class="calendar-grid"
          role="grid"
          :aria-label="gridAriaLabel"
        >
          <button
            v-for="day in calendarDays"
            :key="`${day.date.getFullYear()}-${day.date.getMonth()}-${day.date.getDate()}`"
            type="button"
            class="calendar-day"
            :class="getDayClasses(day)"
            :aria-label="getDayAriaLabel(day)"
            :aria-selected="isSelected(day.date)"
            :tabindex="isFocusedDay(day.date) ? 0 : -1"
            :disabled="isDisabled(day.date)"
            @click="selectDate(day.date)"
            @keydown="handleDayKeydown($event, day.date)"
          >
            {{ day.date.getDate() }}
          </button>
        </div>

        <!-- Today button -->
        <div class="calendar-footer">
          <AccessibleButton
            type="button"
            variant="outline"
            size="sm"
            @click="selectToday"
          >
            I dag
          </AccessibleButton>
        </div>
      </div>
    </Transition>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, watch, nextTick, onMounted, onUnmounted } from 'vue'
import {
  CalendarDaysIcon,
  XMarkIcon,
  ChevronLeftIcon,
  ChevronRightIcon,
  ExclamationCircleIcon
} from '@heroicons/vue/24/outline'
import { format, startOfMonth, endOfMonth, eachDayOfInterval, isSameDay, isToday, addMonths, subMonths, isWithinInterval, isBefore, isAfter, parseISO, isValid } from 'date-fns'
import { da } from 'date-fns/locale'
import {
  useFormAccessibility,
  useScreenReaderAnnouncements,
  useKeyboardNavigation
} from '@/composables/useAccessibility'
import AccessibleButton from './AccessibleButton.vue'

// Props
interface Props {
  modelValue?: Date | string | null
  label?: string
  placeholder?: string
  helpText?: string
  errorMessage?: string
  disabled?: boolean
  readonly?: boolean
  required?: boolean
  clearable?: boolean
  allowTyping?: boolean
  minDate?: Date | string
  maxDate?: Date | string
  disabledDates?: Date[]
  highlightedDates?: Date[]
  format?: string
}

const props = withDefaults(defineProps<Props>(), {
  placeholder: 'Vælg dato',
  clearable: true,
  allowTyping: true,
  format: 'dd/MM/yyyy'
})

// Emits
const emit = defineEmits<{
  'update:modelValue': [value: Date | null]
  'change': [value: Date | null]
  'open': []
  'close': []
}>()

// Composables
const { generateId, announceValidationError } = useFormAccessibility()
const { announce } = useScreenReaderAnnouncements()
const { handleArrowNavigation } = useKeyboardNavigation()

// Refs
const inputRef = ref<HTMLInputElement>()
const calendarRef = ref<HTMLElement>()
const isOpen = ref(false)
const currentMonth = ref(new Date())
const focusedDate = ref<Date | null>(null)

// Generated IDs
const inputId = generateId('datepicker')
const labelId = generateId('datepicker-label')
const helpTextId = generateId('datepicker-help')
const errorId = generateId('datepicker-error')

// Computed
const hasError = computed(() => Boolean(props.errorMessage))

const formattedValue = computed(() => {
  if (!props.modelValue) return ''

  const date = typeof props.modelValue === 'string'
    ? parseISO(props.modelValue)
    : props.modelValue

  if (!isValid(date)) return ''

  return format(date, props.format, { locale: da })
})

const ariaLabelledBy = computed(() => {
  const ids = []
  if (props.label) ids.push(labelId)
  return ids.join(' ') || undefined
})

const ariaDescribedBy = computed(() => {
  const ids = []
  if (props.helpText) ids.push(helpTextId)
  if (hasError.value) ids.push(errorId)
  return ids.join(' ') || undefined
})

const inputClasses = computed(() => [
  'flex-1 min-w-0',
  {
    'border-red-300 focus:border-red-500 focus:ring-red-500/20': hasError.value,
    'border-neutral-300 focus:border-primary-500 focus:ring-primary-500/20': !hasError.value
  }
])

const toggleButtonLabel = computed(() =>
  isOpen.value ? 'Luk kalender' : 'Åbn kalender'
)

const clearButtonLabel = computed(() => 'Ryd dato')

const calendarAriaLabel = computed(() =>
  `Kalender for valg af dato, nuværende måned: ${currentMonthName.value} ${currentYear.value}`
)

const gridAriaLabel = computed(() =>
  `Datoer for ${currentMonthName.value} ${currentYear.value}`
)

const currentMonthName = computed(() =>
  format(currentMonth.value, 'MMMM', { locale: da })
)

const currentYear = computed(() =>
  currentMonth.value.getFullYear()
)

const previousMonthLabel = computed(() =>
  `Gå til forrige måned`
)

const nextMonthLabel = computed(() =>
  `Gå til næste måned`
)

const weekdayNames = computed(() => [
  { short: 'Ma', long: 'Mandag' },
  { short: 'Ti', long: 'Tirsdag' },
  { short: 'On', long: 'Onsdag' },
  { short: 'To', long: 'Torsdag' },
  { short: 'Fr', long: 'Fredag' },
  { short: 'Lø', long: 'Lørdag' },
  { short: 'Sø', long: 'Søndag' }
])

const calendarDays = computed(() => {
  const start = startOfMonth(currentMonth.value)
  const end = endOfMonth(currentMonth.value)

  // Get all days in the month
  const daysInMonth = eachDayOfInterval({ start, end })

  // Add padding days from previous/next month for full weeks
  const startWeekday = start.getDay() === 0 ? 6 : start.getDay() - 1 // Monday = 0
  const paddingStart = Array.from({ length: startWeekday }, (_, i) => {
    const date = new Date(start)
    date.setDate(date.getDate() - (startWeekday - i))
    return { date, isCurrentMonth: false }
  })

  const totalDays = paddingStart.length + daysInMonth.length
  const paddingEnd = totalDays % 7 === 0 ? 0 : 7 - (totalDays % 7)
  const paddingEndDays = Array.from({ length: paddingEnd }, (_, i) => {
    const date = new Date(end)
    date.setDate(date.getDate() + i + 1)
    return { date, isCurrentMonth: false }
  })

  return [
    ...paddingStart,
    ...daysInMonth.map(date => ({ date, isCurrentMonth: true })),
    ...paddingEndDays
  ]
})

// Methods
function toggleCalendar() {
  if (props.disabled) return

  if (isOpen.value) {
    closeCalendar()
  } else {
    openCalendar()
  }
}

function openCalendar() {
  isOpen.value = true

  // Set current month to selected date or today
  const selectedDate = typeof props.modelValue === 'string'
    ? parseISO(props.modelValue)
    : props.modelValue

  if (selectedDate && isValid(selectedDate)) {
    currentMonth.value = new Date(selectedDate)
    focusedDate.value = selectedDate
  } else {
    currentMonth.value = new Date()
    focusedDate.value = new Date()
  }

  nextTick(() => {
    // Focus the selected date or today
    const dayButtons = calendarRef.value?.querySelectorAll('.calendar-day')
    const targetDate = selectedDate && isValid(selectedDate) ? selectedDate : new Date()

    dayButtons?.forEach((button: Element) => {
      if (button instanceof HTMLButtonElement) {
        const isTargetDay = isFocusedDay(targetDate)
        if (isTargetDay) {
          button.focus()
        }
      }
    })

    announce('Kalender åbnet')
    emit('open')
  })
}

function closeCalendar() {
  isOpen.value = false
  inputRef.value?.focus()
  announce('Kalender lukket')
  emit('close')
}

function selectDate(date: Date) {
  if (isDisabled(date)) return

  emit('update:modelValue', date)
  emit('change', date)

  announce(`Dato valgt: ${format(date, 'EEEE d. MMMM yyyy', { locale: da })}`)
  closeCalendar()
}

function selectToday() {
  selectDate(new Date())
}

function clearValue() {
  emit('update:modelValue', null)
  emit('change', null)
  announce('Dato ryddet')
}

function previousMonth() {
  currentMonth.value = subMonths(currentMonth.value, 1)
  announce(`Gået til ${format(currentMonth.value, 'MMMM yyyy', { locale: da })}`)
}

function nextMonth() {
  currentMonth.value = addMonths(currentMonth.value, 1)
  announce(`Gået til ${format(currentMonth.value, 'MMMM yyyy', { locale: da })}`)
}

function handleInput(event: Event) {
  if (!props.allowTyping) return

  const target = event.target as HTMLInputElement
  const value = target.value

  // Try to parse the input
  try {
    // Simple date parsing for DD/MM/YYYY format
    const parts = value.split('/')
    if (parts.length === 3) {
      const day = parseInt(parts[0], 10)
      const month = parseInt(parts[1], 10) - 1 // Month is 0-indexed
      const year = parseInt(parts[2], 10)

      const date = new Date(year, month, day)
      if (isValid(date) && !isDisabled(date)) {
        emit('update:modelValue', date)
        emit('change', date)
      }
    }
  } catch (error) {
    // Invalid date format
  }
}

function handleBlur(event: FocusEvent) {
  // Close calendar if focus moves outside
  setTimeout(() => {
    if (!calendarRef.value?.contains(document.activeElement)) {
      closeCalendar()
    }
  }, 100)
}

function handleFocus() {
  // Optional: auto-open on focus
}

function handleInputKeydown(event: KeyboardEvent) {
  if (event.key === 'ArrowDown' || event.key === 'Enter') {
    event.preventDefault()
    openCalendar()
  } else if (event.key === 'Escape') {
    closeCalendar()
  }
}

function handleCalendarKeydown(event: KeyboardEvent) {
  if (event.key === 'Escape') {
    event.preventDefault()
    closeCalendar()
    return
  }

  if (event.key === 'Tab') {
    // Allow tabbing within calendar
    return
  }
}

function handleDayKeydown(event: KeyboardEvent, date: Date) {
  const allDays = calendarDays.value.filter(day => day.isCurrentMonth)
  const currentIndex = allDays.findIndex(day => isSameDay(day.date, date))

  if (currentIndex === -1) return

  let newIndex = currentIndex

  if (event.key === 'ArrowRight') {
    newIndex = (currentIndex + 1) % allDays.length
    event.preventDefault()
  } else if (event.key === 'ArrowLeft') {
    newIndex = currentIndex === 0 ? allDays.length - 1 : currentIndex - 1
    event.preventDefault()
  } else if (event.key === 'ArrowDown') {
    newIndex = (currentIndex + 7) % allDays.length
    event.preventDefault()
  } else if (event.key === 'ArrowUp') {
    newIndex = (currentIndex - 7 + allDays.length) % allDays.length
    event.preventDefault()
  } else if (event.key === 'Home') {
    newIndex = 0
    event.preventDefault()
  } else if (event.key === 'End') {
    newIndex = allDays.length - 1
    event.preventDefault()
  } else if (event.key === 'Enter' || event.key === ' ') {
    event.preventDefault()
    selectDate(date)
    return
  }

  if (newIndex !== currentIndex) {
    focusedDate.value = allDays[newIndex].date

    // Focus the new day
    nextTick(() => {
      const dayButtons = calendarRef.value?.querySelectorAll('.calendar-day')
      dayButtons?.forEach((button: Element, index: number) => {
        if (button instanceof HTMLButtonElement && index === newIndex) {
          button.focus()
        }
      })
    })
  }
}

function getDayClasses(day: { date: Date; isCurrentMonth: boolean }) {
  return [
    'calendar-day-base',
    {
      'current-month': day.isCurrentMonth,
      'other-month': !day.isCurrentMonth,
      'selected': isSelected(day.date),
      'today': isToday(day.date),
      'disabled': isDisabled(day.date),
      'highlighted': isHighlighted(day.date)
    }
  ]
}

function getDayAriaLabel(day: { date: Date; isCurrentMonth: boolean }): string {
  const parts = [
    format(day.date, 'EEEE d. MMMM yyyy', { locale: da })
  ]

  if (isToday(day.date)) {
    parts.push('i dag')
  }

  if (isSelected(day.date)) {
    parts.push('valgt')
  }

  if (isDisabled(day.date)) {
    parts.push('utilgængelig')
  }

  return parts.join(', ')
}

function isSelected(date: Date): boolean {
  if (!props.modelValue) return false

  const selectedDate = typeof props.modelValue === 'string'
    ? parseISO(props.modelValue)
    : props.modelValue

  return selectedDate ? isSameDay(date, selectedDate) : false
}

function isFocusedDay(date: Date): boolean {
  return focusedDate.value ? isSameDay(date, focusedDate.value) : false
}

function isDisabled(date: Date): boolean {
  if (props.minDate) {
    const minDate = typeof props.minDate === 'string' ? parseISO(props.minDate) : props.minDate
    if (isBefore(date, minDate)) return true
  }

  if (props.maxDate) {
    const maxDate = typeof props.maxDate === 'string' ? parseISO(props.maxDate) : props.maxDate
    if (isAfter(date, maxDate)) return true
  }

  if (props.disabledDates) {
    return props.disabledDates.some(disabledDate => isSameDay(date, disabledDate))
  }

  return false
}

function isHighlighted(date: Date): boolean {
  if (!props.highlightedDates) return false
  return props.highlightedDates.some(highlightedDate => isSameDay(date, highlightedDate))
}

function toggleMonthPicker() {
  // TODO: Implement month picker
}

function toggleYearPicker() {
  // TODO: Implement year picker
}

// Click outside to close
function handleClickOutside(event: Event) {
  const target = event.target as Element
  if (!calendarRef.value?.contains(target) && !inputRef.value?.contains(target)) {
    closeCalendar()
  }
}

onMounted(() => {
  document.addEventListener('click', handleClickOutside)
})

onUnmounted(() => {
  document.removeEventListener('click', handleClickOutside)
})

// Watch for validation errors
watch(() => props.errorMessage, (newError, oldError) => {
  if (newError && newError !== oldError) {
    announceValidationError(props.label || 'Datofelt', newError)
  }
})
</script>

<style scoped>
.accessible-datepicker {
  @apply relative w-full;
}

.datepicker-label {
  @apply block text-sm font-medium text-neutral-700 mb-2;
}

.required-indicator {
  @apply text-red-500 ml-1;
}

.datepicker-wrapper {
  @apply flex items-center gap-2;
}

.input-container {
  @apply relative flex-1 flex items-center;
}

.datepicker-input {
  @apply w-full px-4 py-3 border rounded-md bg-white;
  @apply focus:outline-none focus:ring-2 focus:ring-offset-1;
  @apply disabled:opacity-60 disabled:cursor-not-allowed;
  @apply min-h-[44px];
}

.calendar-toggle {
  @apply absolute right-2 top-1/2 transform -translate-y-1/2;
}

.clear-button {
  @apply flex-shrink-0;
}

.help-text {
  @apply text-sm text-neutral-600 mt-1;
}

.error-message {
  @apply flex items-center gap-2 text-sm text-red-700 mt-1;
}

.error-icon {
  @apply w-4 h-4 flex-shrink-0;
}

.calendar-dropdown {
  @apply absolute top-full left-0 mt-2 bg-white border border-neutral-200 rounded-lg shadow-lg z-50;
  @apply p-4 min-w-80;
}

.calendar-header {
  @apply flex items-center justify-between mb-4;
}

.month-year-selector {
  @apply flex items-center gap-2;
}

.month-button,
.year-button {
  @apply px-3 py-1 text-sm font-medium rounded-md;
  @apply hover:bg-neutral-100 focus:outline-none focus:ring-2 focus:ring-primary-500/20;
  @apply transition-colors duration-200;
}

.weekday-headers {
  @apply grid grid-cols-7 gap-1 mb-2;
}

.weekday-header {
  @apply text-xs font-medium text-neutral-500 text-center py-2;
}

.calendar-grid {
  @apply grid grid-cols-7 gap-1 mb-4;
}

.calendar-day {
  @apply w-10 h-10 flex items-center justify-center text-sm rounded-md;
  @apply transition-all duration-200;
  @apply focus:outline-none focus:ring-2 focus:ring-primary-500/20;
}

.calendar-day-base {
  @apply hover:bg-neutral-100;
}

.current-month {
  @apply text-neutral-900;
}

.other-month {
  @apply text-neutral-400;
}

.selected {
  @apply bg-primary-600 text-white;
}

.selected:hover {
  @apply bg-primary-700;
}

.today {
  @apply font-bold border border-primary-600;
}

.today.selected {
  @apply border-primary-800;
}

.disabled {
  @apply opacity-40 cursor-not-allowed;
}

.disabled:hover {
  @apply bg-transparent;
}

.highlighted {
  @apply bg-yellow-100 text-yellow-800;
}

.calendar-footer {
  @apply flex justify-center pt-2 border-t border-neutral-200;
}

/* Transitions */
.error-fade-enter-active,
.error-fade-leave-active {
  @apply transition-all duration-200;
}

.error-fade-enter-from,
.error-fade-leave-to {
  @apply opacity-0 transform -translate-y-1;
}

.calendar-fade-enter-active,
.calendar-fade-leave-active {
  @apply transition-all duration-200;
}

.calendar-fade-enter-from,
.calendar-fade-leave-to {
  @apply opacity-0 transform scale-95;
}

/* High contrast mode */
@media (prefers-contrast: high) {
  .calendar-dropdown {
    @apply border-2 border-black;
  }

  .selected {
    @apply bg-black text-white;
  }

  .today {
    @apply border-2 border-black;
  }
}

/* Reduced motion */
@media (prefers-reduced-motion: reduce) {
  .calendar-day,
  .month-button,
  .year-button,
  .error-fade-enter-active,
  .error-fade-leave-active,
  .calendar-fade-enter-active,
  .calendar-fade-leave-active {
    @apply transition-none;
  }
}

/* Dark mode support */
@media (prefers-color-scheme: dark) {
  .datepicker-label {
    @apply text-neutral-300;
  }

  .datepicker-input {
    @apply bg-neutral-800 border-neutral-600 text-white;
  }

  .calendar-dropdown {
    @apply bg-neutral-800 border-neutral-600;
  }

  .current-month {
    @apply text-white;
  }

  .other-month {
    @apply text-neutral-500;
  }
}
</style>