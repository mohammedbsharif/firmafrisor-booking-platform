<template>
  <div class="overflow-x-auto">
    <table class="min-w-full divide-y divide-gray-200">
      <thead class="bg-gray-50">
        <tr>
          <th scope="col" class="relative px-6 py-3">
            <input
              type="checkbox"
              :checked="allSelected"
              :indeterminate="someSelected"
              @change="toggleSelectAll"
              class="absolute left-4 top-1/2 -mt-2 h-4 w-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500"
            />
          </th>
          <th
            scope="col"
            class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer hover:bg-gray-100"
            @click="sort('customer_name')"
          >
            <div class="flex items-center">
              Kunde
              <ArrowUpDown class="ml-1 h-4 w-4" />
            </div>
          </th>
          <th
            scope="col"
            class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer hover:bg-gray-100"
            @click="sort('service_name')"
          >
            <div class="flex items-center">
              Ydelse
              <ArrowUpDown class="ml-1 h-4 w-4" />
            </div>
          </th>
          <th
            scope="col"
            class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer hover:bg-gray-100"
            @click="sort('start_time')"
          >
            <div class="flex items-center">
              Dato & tid
              <ArrowUpDown class="ml-1 h-4 w-4" />
            </div>
          </th>
          <th
            scope="col"
            class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider"
          >
            Varighed
          </th>
          <th
            scope="col"
            class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider"
          >
            Pris
          </th>
          <th
            scope="col"
            class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer hover:bg-gray-100"
            @click="sort('status')"
          >
            <div class="flex items-center">
              Status
              <ArrowUpDown class="ml-1 h-4 w-4" />
            </div>
          </th>
          <th scope="col" class="relative px-6 py-3">
            <span class="sr-only">Handlinger</span>
          </th>
        </tr>
      </thead>
      <tbody class="bg-white divide-y divide-gray-200">
        <tr v-if="loading">
          <td colspan="8" class="px-6 py-12 text-center">
            <div class="flex items-center justify-center">
              <div class="animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600"></div>
              <span class="ml-2 text-sm text-gray-500">Henter bookinger...</span>
            </div>
          </td>
        </tr>
        <tr v-else-if="sortedBookings.length === 0">
          <td colspan="8" class="px-6 py-12 text-center">
            <Calendar class="mx-auto h-12 w-12 text-gray-400" />
            <h3 class="mt-2 text-sm font-medium text-gray-900">Ingen bookinger fundet</h3>
            <p class="mt-1 text-sm text-gray-500">Prøv at justere dine søgekriterier.</p>
          </td>
        </tr>
        <tr
          v-else
          v-for="booking in sortedBookings"
          :key="booking.id"
          class="hover:bg-gray-50 cursor-pointer"
          @click="handleRowClick(booking.id, $event)"
        >
          <td class="px-6 py-4 whitespace-nowrap">
            <input
              type="checkbox"
              :checked="selectedBookings.includes(booking.id)"
              @change="toggleSelect(booking.id)"
              @click.stop
              class="h-4 w-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500"
            />
          </td>
          <td class="px-6 py-4 whitespace-nowrap">
            <div class="flex items-center">
              <div class="flex-shrink-0 h-10 w-10">
                <div class="h-10 w-10 bg-blue-100 rounded-full flex items-center justify-center">
                  <span class="text-sm font-medium text-blue-600">
                    {{ booking.customer_name.charAt(0).toUpperCase() }}
                  </span>
                </div>
              </div>
              <div class="ml-4">
                <div class="text-sm font-medium text-gray-900">{{ booking.customer_name }}</div>
                <div class="text-sm text-gray-500">{{ booking.customer_email }}</div>
                <div class="text-sm text-gray-500">{{ formatPhone(booking.customer_phone) }}</div>
              </div>
            </div>
          </td>
          <td class="px-6 py-4 whitespace-nowrap">
            <div class="text-sm text-gray-900">{{ booking.service_name }}</div>
            <div v-if="booking.staff_name" class="text-sm text-gray-500">{{ booking.staff_name }}</div>
          </td>
          <td class="px-6 py-4 whitespace-nowrap">
            <div class="text-sm text-gray-900">{{ formatDate(booking.start_time) }}</div>
            <div class="text-sm text-gray-500">{{ formatTime(booking.start_time) }} - {{ formatTime(booking.end_time) }}</div>
          </td>
          <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
            {{ formatDuration(booking.service_duration) }}
          </td>
          <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
            {{ formatCurrency(booking.service_price) }}
          </td>
          <td class="px-6 py-4 whitespace-nowrap">
            <StatusBadge
              :status="booking.status"
              @change="handleStatusChange(booking.id, $event)"
              @click.stop
            />
          </td>
          <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
            <div class="flex items-center space-x-2">
              <button
                v-if="booking.status === 'confirmed'"
                @click.stop="markAsCompleted(booking.id)"
                class="text-green-600 hover:text-green-900"
                title="Marker som fuldført"
              >
                <Check class="h-4 w-4" />
              </button>
              <button
                @click.stop="rescheduleBooking(booking.id)"
                class="text-blue-600 hover:text-blue-900"
                title="Flyt booking"
              >
                <Clock class="h-4 w-4" />
              </button>
              <button
                @click.stop="editBooking(booking.id)"
                class="text-gray-600 hover:text-gray-900"
                title="Rediger booking"
              >
                <Edit class="h-4 w-4" />
              </button>
              <button
                @click.stop="cancelBooking(booking.id)"
                class="text-red-600 hover:text-red-900"
                title="Aflys booking"
              >
                <X class="h-4 w-4" />
              </button>
            </div>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<script setup lang="ts">
import { ref, computed } from 'vue'
import { format } from 'date-fns'
import { da } from 'date-fns/locale'
import StatusBadge from './StatusBadge.vue'
import {
  ArrowUpDown,
  Calendar,
  Check,
  Clock,
  Edit,
  X
} from 'lucide-vue-next'

interface Booking {
  id: number
  customer_name: string
  customer_email: string
  customer_phone: string
  service_name: string
  service_duration: number
  service_price: number
  staff_name?: string
  location_name: string
  start_time: string
  end_time: string
  status: string
  notes?: string
  created_at: string
}

interface Props {
  bookings: Booking[]
  loading: boolean
  selectedBookings: number[]
}

interface Emits {
  'update:selected': [bookingIds: number[]]
  'booking-click': [bookingId: number]
  'status-change': [bookingId: number, newStatus: string]
}

const props = defineProps<Props>()
const emit = defineEmits<Emits>()

// State
const sortField = ref<string>('start_time')
const sortDirection = ref<'asc' | 'desc'>('desc')

// Computed
const allSelected = computed(() => {
  return props.bookings.length > 0 && props.selectedBookings.length === props.bookings.length
})

const someSelected = computed(() => {
  return props.selectedBookings.length > 0 && props.selectedBookings.length < props.bookings.length
})

const sortedBookings = computed(() => {
  if (!sortField.value) return props.bookings

  return [...props.bookings].sort((a, b) => {
    const aValue = (a as any)[sortField.value]
    const bValue = (b as any)[sortField.value]

    let comparison = 0
    if (aValue < bValue) comparison = -1
    if (aValue > bValue) comparison = 1

    return sortDirection.value === 'desc' ? -comparison : comparison
  })
})

// Methods
function sort(field: string) {
  if (sortField.value === field) {
    sortDirection.value = sortDirection.value === 'asc' ? 'desc' : 'asc'
  } else {
    sortField.value = field
    sortDirection.value = 'asc'
  }
}

function toggleSelectAll() {
  if (allSelected.value) {
    emit('update:selected', [])
  } else {
    emit('update:selected', props.bookings.map(b => b.id))
  }
}

function toggleSelect(bookingId: number) {
  const newSelection = props.selectedBookings.includes(bookingId)
    ? props.selectedBookings.filter(id => id !== bookingId)
    : [...props.selectedBookings, bookingId]

  emit('update:selected', newSelection)
}

function handleRowClick(bookingId: number, event: Event) {
  // Don't navigate if clicking on interactive elements
  const target = event.target as HTMLElement
  if (target.tagName === 'INPUT' || target.tagName === 'BUTTON' || target.closest('button')) {
    return
  }

  emit('booking-click', bookingId)
}

function handleStatusChange(bookingId: number, newStatus: string) {
  emit('status-change', bookingId, newStatus)
}

function markAsCompleted(bookingId: number) {
  emit('status-change', bookingId, 'completed')
}

function rescheduleBooking(bookingId: number) {
  // In real app, open reschedule modal
  console.log('Reschedule booking:', bookingId)
}

function editBooking(bookingId: number) {
  emit('booking-click', bookingId)
}

function cancelBooking(bookingId: number) {
  // In real app, show confirmation dialog
  if (confirm('Er du sikker på, at du vil aflyse denne booking?')) {
    emit('status-change', bookingId, 'cancelled')
  }
}

function formatDate(dateString: string): string {
  return format(new Date(dateString), 'dd. MMM yyyy', { locale: da })
}

function formatTime(dateString: string): string {
  return format(new Date(dateString), 'HH:mm')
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

function formatPhone(phone: string): string {
  // Format Danish phone numbers
  return phone.replace(/(\+45\s?)(\d{2})(\d{2})(\d{2})(\d{2})/, '$1$2 $3 $4 $5')
}
</script>