<template>
  <div class="datetime-picker">
    <!-- Header -->
    <div class="section-header">
      <h2 class="section-title">
        Vælg dato og tid
      </h2>
      <p class="section-description">
        Vælg hvornår du ønsker din behandling
      </p>
    </div>

    <div class="datetime-content">
      <!-- Date Selection -->
      <div class="date-section">
        <h3 class="subsection-title">
          Vælg dato
        </h3>

        <!-- Calendar Navigation -->
        <div class="calendar-navigation">
          <button
            type="button"
            class="nav-button"
            :disabled="!canGoToPreviousMonth"
            :aria-label="`Gå til ${previousMonthName}`"
            @click="goToPreviousMonth"
          >
            <ChevronLeftIcon class="w-5 h-5" />
          </button>

          <h4 class="calendar-title">
            {{ currentMonthName }} {{ currentYear }}
          </h4>

          <button
            type="button"
            class="nav-button"
            :disabled="!canGoToNextMonth"
            :aria-label="`Gå til ${nextMonthName}`"
            @click="goToNextMonth"
          >
            <ChevronRightIcon class="w-5 h-5" />
          </button>
        </div>

        <!-- Calendar -->
        <div class="calendar">
          <!-- Day headers -->
          <div class="calendar-headers">
            <div
              v-for="dayName in dayHeaders"
              :key="dayName"
              class="calendar-header"
            >
              {{ dayName }}
            </div>
          </div>

          <!-- Calendar grid -->
          <div
            class="calendar-grid"
            role="grid"
            :aria-label="`Kalender for ${currentMonthName} ${currentYear}`"
          >
            <div
              v-for="week in calendarMonth.weeks"
              :key="`week-${week.days[0].date.getTime()}`"
              class="calendar-week"
              role="row"
            >
              <button
                v-for="day in week.days"
                :key="day.date.getTime()"
                type="button"
                class="calendar-day"
                :class="getDayClasses(day)"
                :disabled="day.is_disabled"
                :aria-selected="day.is_selected"
                :aria-label="getDayAriaLabel(day)"
                :data-date="toDateString(day.date)"
                role="gridcell"
                @click="selectDate(day)"
                @keydown="handleCalendarKeydown"
              >
                {{ day.day_number }}
                <span
                  v-if="day.has_availability && !day.is_selected"
                  class="availability-indicator"
                  aria-hidden="true"
                />
              </button>
            </div>
          </div>
        </div>

        <!-- Loading indicator for availability -->
        <div
          v-if="availabilityLoading"
          class="availability-loading"
        >
          <LoadingSpinner
            size="sm"
            text="Indlæser ledige tider..."
            inline
          />
        </div>
      </div>

      <!-- Time Selection -->
      <div class="time-section">
        <h3 class="subsection-title">
          <span>Vælg tidspunkt</span>
          <span
            v-if="selectedDate"
            class="selected-date-display"
          >
            {{ formatSelectedDate() }}
          </span>
        </h3>

        <!-- Time slots loading -->
        <LoadingSpinner
          v-if="availabilityLoading && selectedDate"
          size="md"
          text="Indlæser tilgængelige tider..."
          :full-height="true"
        />

        <!-- No date selected -->
        <div
          v-else-if="!selectedDate"
          class="no-date-selected"
        >
          <ClockIcon class="w-12 h-12 text-neutral-400 mx-auto mb-3" />
          <p class="no-date-text">
            Vælg en dato for at se tilgængelige tider
          </p>
        </div>

        <!-- No availability for selected date -->
        <div
          v-else-if="!availabilityLoading && availableSlots.length === 0"
          class="no-availability"
        >
          <ExclamationCircleIcon class="w-12 h-12 text-neutral-400 mx-auto mb-3" />
          <h4 class="no-availability-title">
            Ingen ledige tider
          </h4>
          <p class="no-availability-text">
            Der er desværre ingen ledige tider på denne dato.
            Vælg venligst en anden dato.
          </p>
        </div>

        <!-- Available time slots -->
        <div
          v-else
          class="time-slots"
        >
          <div class="time-slots-grid">
            <button
              v-for="slot in availableSlots"
              :key="`${slot.start_time}-${slot.end_time}`"
              type="button"
              class="time-slot"
              :class="getTimeSlotClasses(slot)"
              :disabled="!slot.is_available"
              :aria-selected="isSlotSelected(slot)"
              :aria-label="getTimeSlotAriaLabel(slot)"
              @click="selectTimeSlot(slot)"
            >
              <span class="slot-time">
                {{ formatTime(slot.start_time) }}
              </span>
              <span
                v-if="slot.staff_name"
                class="slot-staff"
              >
                {{ slot.staff_name }}
              </span>
            </button>
          </div>

          <!-- Slot legend -->
          <div class="time-slot-legend">
            <div class="legend-item">
              <div class="legend-indicator available" />
              <span class="legend-text">Ledig</span>
            </div>
            <div class="legend-item">
              <div class="legend-indicator selected" />
              <span class="legend-text">Valgt</span>
            </div>
            <div class="legend-item">
              <div class="legend-indicator unavailable" />
              <span class="legend-text">Optaget</span>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Selected datetime summary -->
    <Transition name="slide-up">
      <div
        v-if="selectedDate && selectedTime"
        class="selected-datetime-summary"
      >
        <div class="summary-content">
          <div class="summary-info">
            <h4 class="summary-title">
              Valgt tid
            </h4>
            <div class="summary-details">
              <span class="summary-datetime">
                {{ formatSelectedDateTime() }}
              </span>
              <span
                v-if="selectedSlot?.staff_name"
                class="summary-staff"
              >
                med {{ selectedSlot.staff_name }}
              </span>
            </div>
          </div>

          <button
            type="button"
            class="summary-change-btn"
            @click="clearSelection"
          >
            Skift
          </button>
        </div>
      </div>
    </Transition>

    <!-- Error alert -->
    <ErrorAlert
      v-if="availabilityError"
      type="error"
      title="Kunne ikke indlæse tilgængelighed"
      :message="availabilityError"
      :retry-action="retryLoadAvailability"
      dismissible
      @dismiss="clearError"
    />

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
        Fortsæt til kontaktoplysninger
        <ChevronRightIcon class="w-5 h-5 ml-2" />
      </button>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, watch, onMounted } from 'vue'
import {
  ChevronLeftIcon,
  ChevronRightIcon,
  ClockIcon,
  ExclamationCircleIcon
} from '@heroicons/vue/24/outline'
import { useBookingStore } from '@/stores/booking'
import { useCalendar } from '@/composables/useCalendar'
import LoadingSpinner from '@/components/base/LoadingSpinner.vue'
import ErrorAlert from '@/components/base/ErrorAlert.vue'
import {
  formatDate,
  formatTime,
  formatDateTime,
  toDateString,
  getCurrentDate,
  getMonthName,
  getCalendarDayHeaders
} from '@/utils/datetime'
import type { CalendarDay, TimeSlot } from '@/types/booking'

const bookingStore = useBookingStore()

// Calendar composable
const {
  calendarMonth,
  selectedDate,
  currentMonthName,
  currentYear,
  canGoToPreviousMonth,
  canGoToNextMonth,
  goToPreviousMonth,
  goToNextMonth,
  selectDate,
  handleKeydown: handleCalendarKeydown
} = useCalendar({
  selectedDate: bookingStore.selectedDate,
  onDateSelect: (date: string) => {
    bookingStore.selectDate(date)
  }
})

// Computed properties
const selectedTime = computed(() => bookingStore.selectedTime)
const selectedSlot = computed(() => bookingStore.selectedSlot)
const availabilityLoading = computed(() => bookingStore.availabilityLoading)
const availabilityError = computed(() => bookingStore.availabilityError)

const dayHeaders = computed(() => getCalendarDayHeaders(true))

const previousMonthName = computed(() => {
  const prevMonth = new Date(currentYear.value, calendarMonth.value.month - 1)
  return getMonthName(prevMonth)
})

const nextMonthName = computed(() => {
  const nextMonth = new Date(currentYear.value, calendarMonth.value.month + 1)
  return getMonthName(nextMonth)
})

const availableSlots = computed(() => {
  if (!selectedDate.value) return []
  return bookingStore.getAvailableTimeSlotsForDate(selectedDate.value)
})

const canContinue = computed(() => {
  return !!(selectedDate.value && selectedTime.value)
})

// Methods
function getDayClasses(day: CalendarDay) {
  const classes = ['calendar-cell']

  if (!day.is_current_month) {
    classes.push('other-month')
  }

  if (day.is_today) {
    classes.push('today')
  }

  if (day.is_selected) {
    classes.push('selected')
  }

  if (day.is_disabled) {
    classes.push('disabled')
  }

  if (day.has_availability) {
    classes.push('has-availability')
  }

  return classes
}

function getDayAriaLabel(day: CalendarDay): string {
  const date = formatDate(day.date, 'EEEE d. MMMM yyyy')
  const parts = [date]

  if (day.is_today) {
    parts.push('i dag')
  }

  if (day.is_selected) {
    parts.push('valgt')
  }

  if (!day.is_current_month) {
    parts.push('anden måned')
  }

  if (day.is_disabled) {
    parts.push('ikke tilgængelig')
  } else if (day.has_availability) {
    parts.push('har ledige tider')
  } else {
    parts.push('ingen ledige tider')
  }

  return parts.join(', ')
}

function selectTimeSlot(slot: TimeSlot) {
  if (!slot.is_available) return
  bookingStore.selectTimeSlot(slot)
}

function getTimeSlotClasses(slot: TimeSlot) {
  const classes = ['time-slot']

  if (slot.is_available) {
    classes.push('available')
  } else {
    classes.push('unavailable')
  }

  if (isSlotSelected(slot)) {
    classes.push('selected')
  }

  return classes
}

function isSlotSelected(slot: TimeSlot): boolean {
  return selectedSlot.value?.start_time === slot.start_time &&
         selectedSlot.value?.end_time === slot.end_time
}

function getTimeSlotAriaLabel(slot: TimeSlot): string {
  const time = formatTime(slot.start_time)
  const parts = [time]

  if (slot.staff_name) {
    parts.push(`med ${slot.staff_name}`)
  }

  if (!slot.is_available) {
    parts.push('ikke tilgængelig')
  }

  if (isSlotSelected(slot)) {
    parts.push('valgt')
  }

  return parts.join(', ')
}

function formatSelectedDate(): string {
  if (!selectedDate.value) return ''
  return formatDate(selectedDate.value, 'EEEE d. MMMM')
}

function formatSelectedDateTime(): string {
  if (!selectedDate.value || !selectedTime.value) return ''
  return `${formatSelectedDate()} kl. ${selectedTime.value}`
}

function clearSelection() {
  bookingStore.selectDate(null)
  bookingStore.selectTimeSlot(null)
}

function handleBack() {
  bookingStore.previousStep()
}

function handleContinue() {
  if (canContinue.value) {
    bookingStore.nextStep()
  }
}

async function retryLoadAvailability() {
  if (selectedDate.value) {
    await bookingStore.loadAvailabilityForDate(selectedDate.value)
  }
}

function clearError() {
  // This would clear the error in the store if implemented
}

// Watch for date selection to load availability
watch(selectedDate, async (newDate) => {
  if (newDate) {
    const availability = bookingStore.getAvailabilityForDate(newDate)
    if (!availability) {
      await bookingStore.loadAvailabilityForDate(newDate)
    }
  }
})

// Watch for month changes to preload availability
watch(calendarMonth, async (newMonth) => {
  await bookingStore.loadAvailabilityForMonth(new Date(newMonth.year, newMonth.month))
})

// Load initial availability
onMounted(async () => {
  await bookingStore.loadAvailabilityForMonth(getCurrentDate())
})
</script>

<style scoped>
.datetime-picker {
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

.datetime-content {
  @apply grid gap-8 lg:grid-cols-2;
}

.subsection-title {
  @apply text-lg font-semibold text-neutral-900 mb-4 flex items-center justify-between;
}

.selected-date-display {
  @apply text-sm font-normal text-primary-600;
}

/* Calendar Styles */
.calendar-navigation {
  @apply flex items-center justify-between mb-6;
}

.nav-button {
  @apply p-2 rounded-lg border border-neutral-300 text-neutral-600 hover:bg-neutral-50 hover:border-neutral-400 disabled:opacity-50 disabled:cursor-not-allowed transition-colors duration-200;
}

.calendar-title {
  @apply text-lg font-semibold text-neutral-900;
}

.calendar {
  @apply bg-white border border-neutral-200 rounded-lg overflow-hidden;
}

.calendar-headers {
  @apply grid grid-cols-7 bg-neutral-50 border-b border-neutral-200;
}

.calendar-header {
  @apply px-3 py-2 text-center text-sm font-medium text-neutral-700;
}

.calendar-grid {
  @apply grid;
}

.calendar-week {
  @apply grid grid-cols-7;
}

.calendar-day {
  @apply relative p-3 text-center border-r border-b border-neutral-200 hover:bg-neutral-50 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-inset transition-colors duration-150;
}

.calendar-day:last-child {
  @apply border-r-0;
}

.calendar-day.other-month {
  @apply text-neutral-400;
}

.calendar-day.today {
  @apply font-semibold text-primary-600;
}

.calendar-day.selected {
  @apply bg-primary-600 text-white;
}

.calendar-day.selected:hover {
  @apply bg-primary-700;
}

.calendar-day.disabled {
  @apply text-neutral-300 cursor-not-allowed;
}

.calendar-day.disabled:hover {
  @apply bg-transparent;
}

.calendar-day.has-availability:not(.selected):not(.disabled) {
  @apply bg-green-50 border-green-200;
}

.availability-indicator {
  @apply absolute bottom-1 right-1 w-2 h-2 bg-green-500 rounded-full;
}

.availability-loading {
  @apply flex justify-center py-4;
}

/* Time Section Styles */
.no-date-selected,
.no-availability {
  @apply text-center py-12;
}

.no-date-text,
.no-availability-text {
  @apply text-neutral-600;
}

.no-availability-title {
  @apply text-lg font-semibold text-neutral-900 mb-2;
}

.time-slots {
  @apply space-y-6;
}

.time-slots-grid {
  @apply grid gap-3 grid-cols-2 sm:grid-cols-3 lg:grid-cols-4;
}

.time-slot {
  @apply px-4 py-3 text-center border border-neutral-300 rounded-lg transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2;
}

.time-slot.available {
  @apply text-neutral-700 bg-white hover:border-primary-300 hover:bg-primary-50;
}

.time-slot.selected {
  @apply bg-primary-600 text-white border-primary-600;
}

.time-slot.unavailable {
  @apply text-neutral-400 bg-neutral-100 border-neutral-200 cursor-not-allowed;
}

.slot-time {
  @apply block font-medium;
}

.slot-staff {
  @apply block text-xs mt-1 opacity-75;
}

.time-slot-legend {
  @apply flex items-center justify-center gap-6 text-sm;
}

.legend-item {
  @apply flex items-center gap-2;
}

.legend-indicator {
  @apply w-3 h-3 rounded border;
}

.legend-indicator.available {
  @apply bg-white border-neutral-300;
}

.legend-indicator.selected {
  @apply bg-primary-600 border-primary-600;
}

.legend-indicator.unavailable {
  @apply bg-neutral-100 border-neutral-200;
}

.legend-text {
  @apply text-neutral-600;
}

/* Selected datetime summary */
.selected-datetime-summary {
  @apply bg-primary-50 border border-primary-200 rounded-lg p-4;
}

.summary-content {
  @apply flex items-center justify-between;
}

.summary-title {
  @apply text-sm font-medium text-primary-900 mb-1;
}

.summary-details {
  @apply flex flex-col;
}

.summary-datetime {
  @apply font-semibold text-primary-900;
}

.summary-staff {
  @apply text-sm text-primary-700;
}

.summary-change-btn {
  @apply text-sm font-medium text-primary-600 hover:text-primary-700 transition-colors duration-200;
}

.section-actions {
  @apply flex justify-between items-center pt-4;
}

/* Animations */
.slide-up-enter-active {
  @apply transition-all duration-300 ease-out;
}

.slide-up-enter-from {
  @apply transform translate-y-4 opacity-0;
}

/* Responsive adjustments */
@media (max-width: 1023px) {
  .datetime-content {
    @apply grid-cols-1;
  }
}

/* Accessibility improvements */
@media (prefers-reduced-motion: reduce) {
  .calendar-day,
  .time-slot,
  .slide-up-enter-active {
    transition: none;
  }
}

/* High contrast mode */
@media (prefers-contrast: high) {
  .calendar-day,
  .time-slot {
    @apply border-2;
  }

  .calendar-day.selected,
  .time-slot.selected {
    @apply border-black bg-black;
  }
}

/* Print styles */
@media print {
  .datetime-picker {
    @apply space-y-4;
  }

  .datetime-content {
    @apply grid-cols-1;
  }

  .calendar-navigation,
  .section-actions {
    @apply hidden;
  }

  .time-slots-grid {
    @apply grid-cols-2;
  }
}
</style>