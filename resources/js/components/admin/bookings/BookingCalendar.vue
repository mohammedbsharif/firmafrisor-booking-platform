<template>
  <div class="bg-white shadow rounded-lg">
    <!-- Calendar header -->
    <div class="px-6 py-4 border-b border-gray-200">
      <div class="flex items-center justify-between">
        <div class="flex items-center space-x-4">
          <button
            @click="previousMonth"
            class="p-2 text-gray-400 hover:text-gray-600"
          >
            <ChevronLeft class="w-5 h-5" />
          </button>
          <h3 class="text-lg font-medium text-gray-900">
            {{ formatMonthYear(currentDate) }}
          </h3>
          <button
            @click="nextMonth"
            class="p-2 text-gray-400 hover:text-gray-600"
          >
            <ChevronRight class="w-5 h-5" />
          </button>
        </div>

        <div class="flex items-center space-x-2">
          <button
            @click="goToToday"
            class="px-3 py-1.5 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-md hover:bg-gray-50"
          >
            I dag
          </button>
          <div class="flex space-x-1">
            <button
              @click="viewMode = 'month'"
              :class="[
                'px-3 py-1.5 text-sm font-medium rounded-md',
                viewMode === 'month'
                  ? 'bg-blue-100 text-blue-700'
                  : 'text-gray-700 hover:bg-gray-100'
              ]"
            >
              Måned
            </button>
            <button
              @click="viewMode = 'week'"
              :class="[
                'px-3 py-1.5 text-sm font-medium rounded-md',
                viewMode === 'week'
                  ? 'bg-blue-100 text-blue-700'
                  : 'text-gray-700 hover:bg-gray-100'
              ]"
            >
              Uge
            </button>
            <button
              @click="viewMode = 'day'"
              :class="[
                'px-3 py-1.5 text-sm font-medium rounded-md',
                viewMode === 'day'
                  ? 'bg-blue-100 text-blue-700'
                  : 'text-gray-700 hover:bg-gray-100'
              ]"
            >
              Dag
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Calendar content -->
    <div class="p-6">
      <!-- Month view -->
      <div v-if="viewMode === 'month'" class="grid grid-cols-7 gap-1">
        <!-- Day headers -->
        <div
          v-for="day in dayHeaders"
          :key="day"
          class="p-2 text-center text-sm font-medium text-gray-500"
        >
          {{ day }}
        </div>

        <!-- Calendar days -->
        <div
          v-for="day in calendarDays"
          :key="day.date"
          @click="handleDayClick(day.date)"
          :class="[
            'min-h-[100px] p-2 border border-gray-200 cursor-pointer hover:bg-gray-50',
            {
              'bg-gray-50 text-gray-400': !day.isCurrentMonth,
              'bg-blue-50 border-blue-200': day.isToday,
              'bg-white': day.isCurrentMonth && !day.isToday
            }
          ]"
        >
          <div class="flex items-center justify-between mb-1">
            <span
              :class="[
                'text-sm font-medium',
                {
                  'text-blue-600': day.isToday,
                  'text-gray-900': day.isCurrentMonth && !day.isToday,
                  'text-gray-400': !day.isCurrentMonth
                }
              ]"
            >
              {{ day.dayNumber }}
            </span>
            <span
              v-if="day.bookingsCount > 0"
              class="inline-flex items-center justify-center w-5 h-5 text-xs font-medium text-white bg-blue-600 rounded-full"
            >
              {{ day.bookingsCount }}
            </span>
          </div>

          <!-- Bookings preview -->
          <div class="space-y-1">
            <div
              v-for="booking in day.bookings.slice(0, 3)"
              :key="booking.id"
              @click.stop="handleBookingClick(booking.id)"
              :class="[
                'p-1 text-xs rounded truncate cursor-pointer',
                getBookingStatusClass(booking.status)
              ]"
            >
              {{ formatTime(booking.start_time) }} {{ booking.customer_name }}
            </div>
            <div
              v-if="day.bookings.length > 3"
              class="p-1 text-xs text-gray-500 font-medium"
            >
              +{{ day.bookings.length - 3 }} flere
            </div>
          </div>
        </div>
      </div>

      <!-- Week view -->
      <div v-else-if="viewMode === 'week'" class="grid grid-cols-8 gap-1">
        <!-- Time column header -->
        <div class="p-2"></div>

        <!-- Day headers -->
        <div
          v-for="day in weekDays"
          :key="day.date"
          class="p-2 text-center"
        >
          <div class="text-sm font-medium text-gray-900">{{ day.dayName }}</div>
          <div
            :class="[
              'text-sm mt-1',
              day.isToday ? 'text-blue-600 font-medium' : 'text-gray-500'
            ]"
          >
            {{ day.dayNumber }}
          </div>
        </div>

        <!-- Time slots -->
        <template v-for="hour in timeSlots" :key="hour">
          <!-- Time label -->
          <div class="p-2 text-sm text-gray-500 border-t border-gray-200">
            {{ hour }}:00
          </div>

          <!-- Day columns -->
          <div
            v-for="day in weekDays"
            :key="`${day.date}-${hour}`"
            @click="handleTimeSlotClick(day.date, hour)"
            class="min-h-[60px] p-1 border-t border-gray-200 cursor-pointer hover:bg-gray-50"
          >
            <!-- Bookings in this time slot -->
            <div
              v-for="booking in getBookingsForTimeSlot(day.date, hour)"
              :key="booking.id"
              @click.stop="handleBookingClick(booking.id)"
              :class="[
                'p-1 mb-1 text-xs rounded cursor-pointer truncate',
                getBookingStatusClass(booking.status)
              ]"
            >
              <div class="font-medium">{{ booking.customer_name }}</div>
              <div>{{ booking.service_name }}</div>
            </div>
          </div>
        </template>
      </div>

      <!-- Day view -->
      <div v-else-if="viewMode === 'day'">
        <div class="space-y-1">
          <div
            v-for="hour in timeSlots"
            :key="hour"
            class="flex border-t border-gray-200"
          >
            <!-- Time label -->
            <div class="w-20 p-2 text-sm text-gray-500">
              {{ hour }}:00
            </div>

            <!-- Time slot content -->
            <div
              @click="handleTimeSlotClick(selectedDate, hour)"
              class="flex-1 min-h-[60px] p-2 cursor-pointer hover:bg-gray-50"
            >
              <!-- Bookings in this time slot -->
              <div
                v-for="booking in getBookingsForTimeSlot(selectedDate, hour)"
                :key="booking.id"
                @click.stop="handleBookingClick(booking.id)"
                :class="[
                  'p-2 mb-2 rounded-lg cursor-pointer shadow-sm',
                  getBookingStatusClass(booking.status)
                ]"
              >
                <div class="flex items-center justify-between">
                  <div>
                    <div class="font-medium">{{ booking.customer_name }}</div>
                    <div class="text-sm">{{ booking.service_name }}</div>
                    <div class="text-xs">
                      {{ formatTime(booking.start_time) }} - {{ formatTime(booking.end_time) }}
                    </div>
                  </div>
                  <div class="text-right">
                    <div class="text-sm font-medium">{{ formatCurrency(booking.service_price) }}</div>
                    <div class="text-xs">{{ formatDuration(booking.service_duration) }}</div>
                  </div>
                </div>
                <div v-if="booking.notes" class="text-xs mt-1 opacity-75">
                  {{ booking.notes }}
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, watch } from 'vue'
import {
  format,
  startOfMonth,
  endOfMonth,
  startOfWeek,
  endOfWeek,
  eachDayOfInterval,
  isSameMonth,
  isToday,
  addMonths,
  subMonths,
  getHours,
  parseISO,
  isSameDay
} from 'date-fns'
import { da } from 'date-fns/locale'
import { ChevronLeft, ChevronRight } from 'lucide-vue-next'

interface Booking {
  id: number
  customer_name: string
  service_name: string
  start_time: string
  end_time: string
  service_duration: number
  service_price: number
  status: string
  notes?: string
}

interface Props {
  bookings: Booking[]
}

interface Emits {
  'booking-click': [bookingId: number]
  'date-click': [date: Date]
}

const props = defineProps<Props>()
const emit = defineEmits<Emits>()

// State
const currentDate = ref(new Date())
const selectedDate = ref(new Date())
const viewMode = ref<'month' | 'week' | 'day'>('month')

// Constants
const dayHeaders = ['Man', 'Tir', 'Ons', 'Tor', 'Fre', 'Lør', 'Søn']
const timeSlots = Array.from({ length: 12 }, (_, i) => i + 8) // 8:00 to 19:00

// Computed
const calendarDays = computed(() => {
  const start = startOfWeek(startOfMonth(currentDate.value), { weekStartsOn: 1 })
  const end = endOfWeek(endOfMonth(currentDate.value), { weekStartsOn: 1 })
  const days = eachDayOfInterval({ start, end })

  return days.map(day => {
    const dayBookings = getBookingsForDate(day)
    return {
      date: day,
      dayNumber: format(day, 'd'),
      isCurrentMonth: isSameMonth(day, currentDate.value),
      isToday: isToday(day),
      bookings: dayBookings,
      bookingsCount: dayBookings.length
    }
  })
})

const weekDays = computed(() => {
  const start = startOfWeek(selectedDate.value, { weekStartsOn: 1 })
  const end = endOfWeek(selectedDate.value, { weekStartsOn: 1 })
  const days = eachDayOfInterval({ start, end })

  return days.map(day => ({
    date: day,
    dayName: format(day, 'EEE', { locale: da }),
    dayNumber: format(day, 'd'),
    isToday: isToday(day)
  }))
})

// Methods
function formatMonthYear(date: Date): string {
  return format(date, 'MMMM yyyy', { locale: da })
}

function formatTime(dateString: string): string {
  return format(parseISO(dateString), 'HH:mm')
}

function formatDuration(minutes: number): string {
  const hours = Math.floor(minutes / 60)
  const mins = minutes % 60
  if (hours > 0) {
    return `${hours}t ${mins}m`
  }
  return `${mins}m`
}

function formatCurrency(amount: number): string {
  return new Intl.NumberFormat('da-DK', {
    style: 'currency',
    currency: 'DKK'
  }).format(amount)
}

function getBookingsForDate(date: Date): Booking[] {
  return props.bookings.filter(booking =>
    isSameDay(parseISO(booking.start_time), date)
  )
}

function getBookingsForTimeSlot(date: Date, hour: number): Booking[] {
  return getBookingsForDate(date).filter(booking => {
    const bookingHour = getHours(parseISO(booking.start_time))
    return bookingHour === hour
  })
}

function getBookingStatusClass(status: string): string {
  const classes = {
    pending: 'bg-yellow-100 text-yellow-800 border border-yellow-200',
    confirmed: 'bg-blue-100 text-blue-800 border border-blue-200',
    completed: 'bg-green-100 text-green-800 border border-green-200',
    cancelled: 'bg-red-100 text-red-800 border border-red-200',
    no_show: 'bg-gray-100 text-gray-800 border border-gray-200'
  }
  return classes[status as keyof typeof classes] || classes.pending
}

function previousMonth() {
  currentDate.value = subMonths(currentDate.value, 1)
}

function nextMonth() {
  currentDate.value = addMonths(currentDate.value, 1)
}

function goToToday() {
  const today = new Date()
  currentDate.value = today
  selectedDate.value = today
}

function handleDayClick(date: Date) {
  selectedDate.value = date
  emit('date-click', date)
}

function handleBookingClick(bookingId: number) {
  emit('booking-click', bookingId)
}

function handleTimeSlotClick(date: Date, hour: number) {
  const slotDate = new Date(date)
  slotDate.setHours(hour, 0, 0, 0)
  emit('date-click', slotDate)
}

// Watch for view mode changes
watch(viewMode, (newMode) => {
  if (newMode === 'week' || newMode === 'day') {
    selectedDate.value = currentDate.value
  }
})
</script>