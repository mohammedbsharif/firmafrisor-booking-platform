import { ref, computed, watch } from 'vue'
import {
  generateCalendarMonth,
  getCalendarDayHeaders,
  getPreviousMonth,
  getNextMonth,
  canNavigateToPreviousMonth,
  canNavigateToNextMonth,
  getCurrentDate,
  toDateString,
  isDateWithinBookingWindow
} from '@/utils/datetime'
import type { CalendarMonth, CalendarDay } from '@/types/booking'

export function useCalendar(options: {
  selectedDate?: string | null
  maxAdvanceDays?: number
  onDateSelect?: (date: string) => void
  availableDates?: string[]
}) {
  const currentMonth = ref(new Date())
  const selectedDate = ref<string | null>(options.selectedDate || null)
  const maxAdvanceDays = options.maxAdvanceDays || 90

  // Calendar data
  const calendarMonth = computed<CalendarMonth>(() => {
    const month = generateCalendarMonth(currentMonth.value)

    // Update calendar days with selection and availability
    month.weeks.forEach(week => {
      week.days.forEach(day => {
        const dateString = toDateString(day.date)

        // Update selection state
        day.is_selected = selectedDate.value === dateString

        // Update availability based on props
        if (options.availableDates) {
          day.is_available = options.availableDates.includes(dateString)
        } else {
          day.is_available = isDateWithinBookingWindow(day.date, maxAdvanceDays)
        }

        // Disable past dates and dates outside booking window
        day.is_disabled = !day.is_available || !day.is_current_month
      })
    })

    return month
  })

  const dayHeaders = computed(() => getCalendarDayHeaders(true))

  const canGoToPreviousMonth = computed(() =>
    canNavigateToPreviousMonth(currentMonth.value)
  )

  const canGoToNextMonth = computed(() =>
    canNavigateToNextMonth(currentMonth.value, maxAdvanceDays)
  )

  const currentMonthName = computed(() => calendarMonth.value.month_name)
  const currentYear = computed(() => calendarMonth.value.year)

  // Navigation methods
  function goToPreviousMonth() {
    if (canGoToPreviousMonth.value) {
      currentMonth.value = getPreviousMonth(currentMonth.value)
    }
  }

  function goToNextMonth() {
    if (canGoToNextMonth.value) {
      currentMonth.value = getNextMonth(currentMonth.value)
    }
  }

  function goToMonth(month: number, year: number) {
    currentMonth.value = new Date(year, month, 1)
  }

  function goToToday() {
    const today = getCurrentDate()
    currentMonth.value = new Date(today.getFullYear(), today.getMonth(), 1)
  }

  // Date selection
  function selectDate(day: CalendarDay) {
    if (day.is_disabled || !day.is_available) {
      return
    }

    const dateString = toDateString(day.date)
    selectedDate.value = dateString

    // Call callback if provided
    if (options.onDateSelect) {
      options.onDateSelect(dateString)
    }
  }

  function clearSelection() {
    selectedDate.value = null
  }

  function isDateSelected(date: string): boolean {
    return selectedDate.value === date
  }

  function isDateAvailable(date: string): boolean {
    if (options.availableDates) {
      return options.availableDates.includes(date)
    }
    return isDateWithinBookingWindow(date, maxAdvanceDays)
  }

  // Keyboard navigation
  function handleKeydown(event: KeyboardEvent) {
    if (!selectedDate.value) return

    const currentDate = new Date(selectedDate.value)
    let newDate: Date | null = null

    switch (event.key) {
      case 'ArrowLeft':
        newDate = new Date(currentDate)
        newDate.setDate(currentDate.getDate() - 1)
        break
      case 'ArrowRight':
        newDate = new Date(currentDate)
        newDate.setDate(currentDate.getDate() + 1)
        break
      case 'ArrowUp':
        newDate = new Date(currentDate)
        newDate.setDate(currentDate.getDate() - 7)
        break
      case 'ArrowDown':
        newDate = new Date(currentDate)
        newDate.setDate(currentDate.getDate() + 7)
        break
      case 'Home':
        newDate = new Date(currentDate.getFullYear(), currentDate.getMonth(), 1)
        break
      case 'End':
        newDate = new Date(currentDate.getFullYear(), currentDate.getMonth() + 1, 0)
        break
      case 'PageUp':
        if (event.shiftKey) {
          newDate = new Date(currentDate.getFullYear() - 1, currentDate.getMonth(), currentDate.getDate())
        } else {
          newDate = new Date(currentDate.getFullYear(), currentDate.getMonth() - 1, currentDate.getDate())
        }
        break
      case 'PageDown':
        if (event.shiftKey) {
          newDate = new Date(currentDate.getFullYear() + 1, currentDate.getMonth(), currentDate.getDate())
        } else {
          newDate = new Date(currentDate.getFullYear(), currentDate.getMonth() + 1, currentDate.getDate())
        }
        break
    }

    if (newDate) {
      event.preventDefault()
      const newDateString = toDateString(newDate)

      if (isDateAvailable(newDateString)) {
        selectedDate.value = newDateString

        // Update current month if needed
        if (newDate.getMonth() !== currentMonth.value.getMonth() ||
            newDate.getFullYear() !== currentMonth.value.getFullYear()) {
          currentMonth.value = new Date(newDate.getFullYear(), newDate.getMonth(), 1)
        }

        // Call callback if provided
        if (options.onDateSelect) {
          options.onDateSelect(newDateString)
        }
      }
    }
  }

  // Watch for external date changes
  watch(
    () => options.selectedDate,
    (newDate) => {
      selectedDate.value = newDate || null

      // Update current month to show selected date
      if (newDate) {
        const date = new Date(newDate)
        currentMonth.value = new Date(date.getFullYear(), date.getMonth(), 1)
      }
    },
    { immediate: true }
  )

  // Focus management
  function focusDate(date: string) {
    const dateElement = document.querySelector(`[data-date="${date}"]`) as HTMLElement
    if (dateElement) {
      dateElement.focus()
    }
  }

  function focusToday() {
    const today = toDateString(getCurrentDate())
    focusDate(today)
  }

  function focusSelectedDate() {
    if (selectedDate.value) {
      focusDate(selectedDate.value)
    }
  }

  return {
    // State
    currentMonth: readonly(currentMonth),
    selectedDate: readonly(selectedDate),

    // Computed
    calendarMonth,
    dayHeaders,
    canGoToPreviousMonth,
    canGoToNextMonth,
    currentMonthName,
    currentYear,

    // Methods
    goToPreviousMonth,
    goToNextMonth,
    goToMonth,
    goToToday,
    selectDate,
    clearSelection,
    isDateSelected,
    isDateAvailable,
    handleKeydown,
    focusDate,
    focusToday,
    focusSelectedDate
  }
}