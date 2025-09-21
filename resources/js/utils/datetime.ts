import {
  format,
  parseISO,
  addDays,
  startOfWeek,
  endOfWeek,
  startOfMonth,
  endOfMonth,
  eachDayOfInterval,
  isSameDay,
  isToday,
  isBefore,
  isAfter,
  addWeeks,
  subWeeks,
  addMonths,
  subMonths,
  getDay,
  getDaysInMonth
} from 'date-fns'
import { da } from 'date-fns/locale'
import { zonedTimeToUtc, utcToZonedTime } from 'date-fns-tz'
import type { CalendarDay, CalendarWeek, CalendarMonth } from '@/types/booking'

const TIMEZONE = 'Europe/Copenhagen'

/**
 * Format a date to Danish locale
 */
export function formatDate(date: Date | string, formatString: string = 'dd/MM/yyyy'): string {
  const dateObj = typeof date === 'string' ? parseISO(date) : date
  return format(dateObj, formatString, { locale: da })
}

/**
 * Format time to Danish locale
 */
export function formatTime(time: string | Date, formatString: string = 'HH:mm'): string {
  const timeObj = typeof time === 'string' ? parseISO(time) : time
  return format(timeObj, formatString, { locale: da })
}

/**
 * Format datetime with timezone awareness
 */
export function formatDateTime(
  datetime: string | Date,
  formatString: string = 'dd/MM/yyyy HH:mm'
): string {
  const dateObj = typeof datetime === 'string' ? parseISO(datetime) : datetime
  const zonedDate = utcToZonedTime(dateObj, TIMEZONE)
  return format(zonedDate, formatString, { locale: da })
}

/**
 * Get the current date in Danish timezone
 */
export function getCurrentDate(): Date {
  return utcToZonedTime(new Date(), TIMEZONE)
}

/**
 * Get the current date as YYYY-MM-DD string
 */
export function getCurrentDateString(): string {
  return format(getCurrentDate(), 'yyyy-MM-dd')
}

/**
 * Convert a date to YYYY-MM-DD format
 */
export function toDateString(date: Date): string {
  return format(date, 'yyyy-MM-dd')
}

/**
 * Convert a time to HH:mm format
 */
export function toTimeString(time: Date): string {
  return format(time, 'HH:mm')
}

/**
 * Parse a date string in YYYY-MM-DD format
 */
export function parseDate(dateString: string): Date {
  return parseISO(dateString)
}

/**
 * Parse a datetime string with timezone awareness
 */
export function parseDateTime(datetimeString: string): Date {
  const utcDate = parseISO(datetimeString)
  return utcToZonedTime(utcDate, TIMEZONE)
}

/**
 * Check if a date is in the past (relative to current Danish time)
 */
export function isDateInPast(date: Date | string): boolean {
  const dateObj = typeof date === 'string' ? parseDate(date) : date
  const currentDate = getCurrentDate()
  return isBefore(dateObj, currentDate)
}

/**
 * Check if a date is today
 */
export function isDateToday(date: Date | string): boolean {
  const dateObj = typeof date === 'string' ? parseDate(date) : date
  const currentDate = getCurrentDate()
  return isSameDay(dateObj, currentDate)
}

/**
 * Check if a date is within the booking window
 */
export function isDateWithinBookingWindow(
  date: Date | string,
  maxAdvanceDays: number = 90
): boolean {
  const dateObj = typeof date === 'string' ? parseDate(date) : date
  const currentDate = getCurrentDate()
  const maxDate = addDays(currentDate, maxAdvanceDays)

  return !isBefore(dateObj, currentDate) && !isAfter(dateObj, maxDate)
}

/**
 * Get the Danish day name
 */
export function getDayName(date: Date, short: boolean = false): string {
  const formatString = short ? 'eee' : 'eeee'
  return format(date, formatString, { locale: da })
}

/**
 * Get the Danish month name
 */
export function getMonthName(date: Date, short: boolean = false): string {
  const formatString = short ? 'MMM' : 'MMMM'
  return format(date, formatString, { locale: da })
}

/**
 * Generate calendar data for a given month
 */
export function generateCalendarMonth(date: Date): CalendarMonth {
  const year = date.getFullYear()
  const month = date.getMonth()
  const monthStart = startOfMonth(date)
  const monthEnd = endOfMonth(date)
  const calendarStart = startOfWeek(monthStart, { weekStartsOn: 1 }) // Monday
  const calendarEnd = endOfWeek(monthEnd, { weekStartsOn: 1 })

  const days = eachDayOfInterval({ start: calendarStart, end: calendarEnd })

  const weeks: CalendarWeek[] = []
  for (let i = 0; i < days.length; i += 7) {
    const weekDays = days.slice(i, i + 7).map((day): CalendarDay => ({
      date: day,
      day_number: day.getDate(),
      is_current_month: day.getMonth() === month,
      is_today: isToday(day),
      is_selected: false,
      is_available: true,
      is_disabled: isDateInPast(day)
    }))

    weeks.push({ days: weekDays })
  }

  return {
    year,
    month,
    weeks,
    month_name: getMonthName(date)
  }
}

/**
 * Get the day names for calendar headers
 */
export function getCalendarDayHeaders(short: boolean = true): string[] {
  const startDate = startOfWeek(new Date(), { weekStartsOn: 1 }) // Monday
  const days = []

  for (let i = 0; i < 7; i++) {
    const day = addDays(startDate, i)
    days.push(getDayName(day, short))
  }

  return days
}

/**
 * Navigate to previous month
 */
export function getPreviousMonth(date: Date): Date {
  return subMonths(date, 1)
}

/**
 * Navigate to next month
 */
export function getNextMonth(date: Date): Date {
  return addMonths(date, 1)
}

/**
 * Check if navigation to previous month is allowed
 */
export function canNavigateToPreviousMonth(date: Date): boolean {
  const previousMonth = getPreviousMonth(date)
  const currentDate = getCurrentDate()
  return !isBefore(endOfMonth(previousMonth), startOfMonth(currentDate))
}

/**
 * Check if navigation to next month is allowed
 */
export function canNavigateToNextMonth(date: Date, maxAdvanceDays: number = 90): boolean {
  const nextMonth = getNextMonth(date)
  const currentDate = getCurrentDate()
  const maxDate = addDays(currentDate, maxAdvanceDays)
  return !isAfter(startOfMonth(nextMonth), maxDate)
}

/**
 * Convert local time to UTC for API submission
 */
export function toUtcDateTime(date: string, time: string): string {
  const localDateTime = parseISO(`${date}T${time}:00`)
  const utcDateTime = zonedTimeToUtc(localDateTime, TIMEZONE)
  return utcDateTime.toISOString()
}

/**
 * Convert UTC datetime to local timezone
 */
export function fromUtcDateTime(utcDatetime: string): { date: string; time: string } {
  const utcDate = parseISO(utcDatetime)
  const localDate = utcToZonedTime(utcDate, TIMEZONE)

  return {
    date: toDateString(localDate),
    time: toTimeString(localDate)
  }
}

/**
 * Calculate booking end time
 */
export function calculateEndTime(startDateTime: string, durationMinutes: number): string {
  const startDate = parseISO(startDateTime)
  const endDate = new Date(startDate.getTime() + durationMinutes * 60000)
  return endDate.toISOString()
}

/**
 * Format duration in minutes to human readable format
 */
export function formatDuration(minutes: number): string {
  const hours = Math.floor(minutes / 60)
  const remainingMinutes = minutes % 60

  if (hours > 0 && remainingMinutes > 0) {
    return `${hours}t ${remainingMinutes}min`
  } else if (hours > 0) {
    return `${hours}t`
  } else {
    return `${remainingMinutes}min`
  }
}

/**
 * Check if a time slot conflicts with another
 */
export function timeSlotsConflict(
  slot1: { start: string; end: string },
  slot2: { start: string; end: string }
): boolean {
  const start1 = parseISO(slot1.start)
  const end1 = parseISO(slot1.end)
  const start2 = parseISO(slot2.start)
  const end2 = parseISO(slot2.end)

  return start1 < end2 && start2 < end1
}

/**
 * Generate time slots for a given day
 */
export function generateTimeSlots(
  date: string,
  startTime: string,
  endTime: string,
  slotDuration: number,
  breakStart?: string,
  breakEnd?: string
): { start_time: string; end_time: string; duration: number }[] {
  const slots: { start_time: string; end_time: string; duration: number }[] = []
  const dateObj = parseDate(date)

  let currentTime = parseISO(`${date}T${startTime}:00`)
  const dayEndTime = parseISO(`${date}T${endTime}:00`)
  const breakStartTime = breakStart ? parseISO(`${date}T${breakStart}:00`) : null
  const breakEndTime = breakEnd ? parseISO(`${date}T${breakEnd}:00`) : null

  while (currentTime < dayEndTime) {
    const slotEndTime = new Date(currentTime.getTime() + slotDuration * 60000)

    // Skip if slot overlaps with break time
    if (
      breakStartTime &&
      breakEndTime &&
      timeSlotsConflict(
        { start: currentTime.toISOString(), end: slotEndTime.toISOString() },
        { start: breakStartTime.toISOString(), end: breakEndTime.toISOString() }
      )
    ) {
      currentTime = breakEndTime
      continue
    }

    // Add slot if it fits within working hours
    if (slotEndTime <= dayEndTime) {
      slots.push({
        start_time: currentTime.toISOString(),
        end_time: slotEndTime.toISOString(),
        duration: slotDuration
      })
    }

    currentTime = slotEndTime
  }

  return slots
}

/**
 * Get relative time description (Danish)
 */
export function getRelativeTime(date: Date | string): string {
  const dateObj = typeof date === 'string' ? parseISO(date) : date
  const now = getCurrentDate()
  const diffDays = Math.round((dateObj.getTime() - now.getTime()) / (1000 * 60 * 60 * 24))

  if (diffDays === 0) {
    return 'I dag'
  } else if (diffDays === 1) {
    return 'I morgen'
  } else if (diffDays === -1) {
    return 'I går'
  } else if (diffDays > 1 && diffDays <= 7) {
    return `Om ${diffDays} dage`
  } else if (diffDays < -1 && diffDays >= -7) {
    return `${Math.abs(diffDays)} dage siden`
  } else {
    return formatDate(dateObj, 'dd. MMM yyyy')
  }
}