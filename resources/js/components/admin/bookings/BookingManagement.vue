<template>
  <div>
    <!-- Page header -->
    <div class="md:flex md:items-center md:justify-between mb-8">
      <div class="flex-1 min-w-0">
        <h2 class="text-2xl font-bold leading-7 text-gray-900 sm:text-3xl sm:truncate">
          Bookinger
        </h2>
        <p class="mt-1 text-sm text-gray-500">
          Administrer alle dine bookinger og aftaler
        </p>
      </div>
      <div class="mt-4 flex space-x-3 md:mt-0 md:ml-4">
        <button
          @click="showCalendarView = !showCalendarView"
          class="inline-flex items-center px-4 py-2 border border-gray-300 rounded-md shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50"
        >
          <component :is="showCalendarView ? List : CalendarIcon" class="w-4 h-4 mr-2" />
          {{ showCalendarView ? 'Listevisning' : 'Kalendervisning' }}
        </button>
        <button
          @click="showNewBookingModal = true"
          class="inline-flex items-center px-4 py-2 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-blue-600 hover:bg-blue-700"
        >
          <Plus class="w-4 h-4 mr-2" />
          Ny booking
        </button>
      </div>
    </div>

    <!-- Filters -->
    <BookingFilters
      v-model:filters="filters"
      @update:filters="handleFiltersUpdate"
      @reset="resetFilters"
    />

    <!-- Calendar view -->
    <BookingCalendar
      v-if="showCalendarView"
      :bookings="filteredBookings"
      @booking-click="handleBookingClick"
      @date-click="handleDateClick"
    />

    <!-- List view -->
    <div v-else>
      <!-- Bulk actions -->
      <div v-if="selectedBookings.length > 0" class="mb-4 p-4 bg-blue-50 rounded-lg">
        <div class="flex items-center justify-between">
          <div class="flex items-center">
            <span class="text-sm font-medium text-blue-900">
              {{ selectedBookings.length }} booking{{ selectedBookings.length > 1 ? 'er' : '' }} valgt
            </span>
          </div>
          <div class="flex space-x-2">
            <button
              @click="bulkCancel"
              class="inline-flex items-center px-3 py-1.5 border border-transparent text-xs font-medium rounded text-red-700 bg-red-100 hover:bg-red-200"
            >
              Aflys valgte
            </button>
            <button
              @click="bulkReschedule"
              class="inline-flex items-center px-3 py-1.5 border border-transparent text-xs font-medium rounded text-blue-700 bg-blue-100 hover:bg-blue-200"
            >
              Flyt valgte
            </button>
            <button
              @click="clearSelection"
              class="inline-flex items-center px-3 py-1.5 border border-gray-300 text-xs font-medium rounded text-gray-700 bg-white hover:bg-gray-50"
            >
              Ryd valg
            </button>
          </div>
        </div>
      </div>

      <!-- Bookings table -->
      <div class="bg-white shadow overflow-hidden sm:rounded-md">
        <BookingList
          :bookings="paginatedBookings"
          :loading="loading"
          :selected-bookings="selectedBookings"
          @update:selected="handleSelectionUpdate"
          @booking-click="handleBookingClick"
          @status-change="handleStatusChange"
        />

        <!-- Pagination -->
        <div class="bg-white px-4 py-3 flex items-center justify-between border-t border-gray-200 sm:px-6">
          <div class="flex-1 flex justify-between sm:hidden">
            <button
              @click="previousPage"
              :disabled="currentPage === 1"
              class="relative inline-flex items-center px-4 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50 disabled:opacity-50"
            >
              Forrige
            </button>
            <button
              @click="nextPage"
              :disabled="currentPage === totalPages"
              class="ml-3 relative inline-flex items-center px-4 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50 disabled:opacity-50"
            >
              Næste
            </button>
          </div>
          <div class="hidden sm:flex-1 sm:flex sm:items-center sm:justify-between">
            <div>
              <p class="text-sm text-gray-700">
                Viser
                <span class="font-medium">{{ startIndex }}</span>
                til
                <span class="font-medium">{{ endIndex }}</span>
                af
                <span class="font-medium">{{ totalBookings }}</span>
                resultater
              </p>
            </div>
            <div>
              <nav class="relative z-0 inline-flex rounded-md shadow-sm -space-x-px" aria-label="Pagination">
                <button
                  @click="previousPage"
                  :disabled="currentPage === 1"
                  class="relative inline-flex items-center px-2 py-2 rounded-l-md border border-gray-300 bg-white text-sm font-medium text-gray-500 hover:bg-gray-50 disabled:opacity-50"
                >
                  <ChevronLeft class="h-5 w-5" />
                </button>
                <button
                  v-for="page in visiblePages"
                  :key="page"
                  @click="goToPage(page)"
                  :class="[
                    'relative inline-flex items-center px-4 py-2 border text-sm font-medium',
                    page === currentPage
                      ? 'z-10 bg-blue-50 border-blue-500 text-blue-600'
                      : 'bg-white border-gray-300 text-gray-500 hover:bg-gray-50'
                  ]"
                >
                  {{ page }}
                </button>
                <button
                  @click="nextPage"
                  :disabled="currentPage === totalPages"
                  class="relative inline-flex items-center px-2 py-2 rounded-r-md border border-gray-300 bg-white text-sm font-medium text-gray-500 hover:bg-gray-50 disabled:opacity-50"
                >
                  <ChevronRight class="h-5 w-5" />
                </button>
              </nav>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- New booking modal -->
    <NewBookingModal
      v-if="showNewBookingModal"
      @close="showNewBookingModal = false"
      @created="handleBookingCreated"
    />

    <!-- Bulk reschedule modal -->
    <BulkRescheduleModal
      v-if="showBulkRescheduleModal"
      :booking-ids="selectedBookings"
      @close="showBulkRescheduleModal = false"
      @rescheduled="handleBulkRescheduled"
    />
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import BookingFilters from './BookingFilters.vue'
import BookingCalendar from './BookingCalendar.vue'
import BookingList from './BookingList.vue'
import NewBookingModal from './NewBookingModal.vue'
import BulkRescheduleModal from './BulkRescheduleModal.vue'
import {
  Plus,
  Calendar as CalendarIcon,
  List,
  ChevronLeft,
  ChevronRight
} from 'lucide-vue-next'

const route = useRoute()
const router = useRouter()

// State
const loading = ref(false)
const showCalendarView = ref(false)
const showNewBookingModal = ref(false)
const showBulkRescheduleModal = ref(false)
const selectedBookings = ref<number[]>([])
const currentPage = ref(1)
const itemsPerPage = ref(25)

// Filters
const filters = ref({
  search: '',
  status: '',
  service: '',
  location: '',
  dateFrom: '',
  dateTo: '',
  staff: ''
})

// Mock data - in real app, this would come from API
const allBookings = ref([
  {
    id: 1,
    customer_name: 'Maria Hansen',
    customer_email: 'maria@example.com',
    customer_phone: '+45 12 34 56 78',
    service_name: 'Klipning & Føn',
    service_duration: 60,
    service_price: 450,
    staff_name: 'Anna Sørensen',
    location_name: 'Hovedsalon',
    start_time: '2024-01-15T10:00:00Z',
    end_time: '2024-01-15T11:00:00Z',
    status: 'confirmed',
    notes: 'Ønsker kort klipning',
    created_at: '2024-01-10T14:30:00Z'
  },
  {
    id: 2,
    customer_name: 'Lars Petersen',
    customer_email: 'lars@example.com',
    customer_phone: '+45 23 45 67 89',
    service_name: 'Farving',
    service_duration: 120,
    service_price: 850,
    staff_name: 'Anna Sørensen',
    location_name: 'Hovedsalon',
    start_time: '2024-01-15T14:30:00Z',
    end_time: '2024-01-15T16:30:00Z',
    status: 'confirmed',
    notes: '',
    created_at: '2024-01-12T09:15:00Z'
  },
  {
    id: 3,
    customer_name: 'Anna Kristensen',
    customer_email: 'anna@example.com',
    customer_phone: '+45 34 56 78 90',
    service_name: 'Permanent',
    service_duration: 90,
    service_price: 650,
    staff_name: 'Anna Sørensen',
    location_name: 'Hovedsalon',
    start_time: '2024-01-15T16:00:00Z',
    end_time: '2024-01-15T17:30:00Z',
    status: 'cancelled',
    notes: 'Aflyst af kunde',
    created_at: '2024-01-11T16:45:00Z'
  }
])

// Computed
const filteredBookings = computed(() => {
  let bookings = allBookings.value

  if (filters.value.search) {
    const search = filters.value.search.toLowerCase()
    bookings = bookings.filter(booking =>
      booking.customer_name.toLowerCase().includes(search) ||
      booking.customer_email.toLowerCase().includes(search) ||
      booking.service_name.toLowerCase().includes(search)
    )
  }

  if (filters.value.status) {
    bookings = bookings.filter(booking => booking.status === filters.value.status)
  }

  if (filters.value.service) {
    bookings = bookings.filter(booking => booking.service_name === filters.value.service)
  }

  if (filters.value.location) {
    bookings = bookings.filter(booking => booking.location_name === filters.value.location)
  }

  if (filters.value.dateFrom) {
    bookings = bookings.filter(booking =>
      new Date(booking.start_time) >= new Date(filters.value.dateFrom)
    )
  }

  if (filters.value.dateTo) {
    bookings = bookings.filter(booking =>
      new Date(booking.start_time) <= new Date(filters.value.dateTo)
    )
  }

  return bookings
})

const totalBookings = computed(() => filteredBookings.value.length)
const totalPages = computed(() => Math.ceil(totalBookings.value / itemsPerPage.value))

const paginatedBookings = computed(() => {
  const start = (currentPage.value - 1) * itemsPerPage.value
  const end = start + itemsPerPage.value
  return filteredBookings.value.slice(start, end)
})

const startIndex = computed(() => {
  return totalBookings.value === 0 ? 0 : (currentPage.value - 1) * itemsPerPage.value + 1
})

const endIndex = computed(() => {
  const end = currentPage.value * itemsPerPage.value
  return end > totalBookings.value ? totalBookings.value : end
})

const visiblePages = computed(() => {
  const pages = []
  const maxVisible = 5
  let start = Math.max(1, currentPage.value - Math.floor(maxVisible / 2))
  let end = Math.min(totalPages.value, start + maxVisible - 1)

  if (end - start + 1 < maxVisible) {
    start = Math.max(1, end - maxVisible + 1)
  }

  for (let i = start; i <= end; i++) {
    pages.push(i)
  }

  return pages
})

// Methods
function handleFiltersUpdate(newFilters: any) {
  filters.value = { ...newFilters }
  currentPage.value = 1
}

function resetFilters() {
  filters.value = {
    search: '',
    status: '',
    service: '',
    location: '',
    dateFrom: '',
    dateTo: '',
    staff: ''
  }
  currentPage.value = 1
}

function handleSelectionUpdate(newSelection: number[]) {
  selectedBookings.value = newSelection
}

function clearSelection() {
  selectedBookings.value = []
}

function handleBookingClick(bookingId: number) {
  router.push({ name: 'admin-booking-details', params: { id: bookingId } })
}

function handleDateClick(date: Date) {
  filters.value.dateFrom = date.toISOString().split('T')[0]
  filters.value.dateTo = date.toISOString().split('T')[0]
  showCalendarView.value = false
}

function handleStatusChange(bookingId: number, newStatus: string) {
  const booking = allBookings.value.find(b => b.id === bookingId)
  if (booking) {
    booking.status = newStatus
  }
}

function handleBookingCreated(booking: any) {
  allBookings.value.unshift(booking)
  showNewBookingModal.value = false
}

async function bulkCancel() {
  // In real app, call API
  console.log('Bulk cancelling bookings:', selectedBookings.value)

  selectedBookings.value.forEach(id => {
    const booking = allBookings.value.find(b => b.id === id)
    if (booking) {
      booking.status = 'cancelled'
    }
  })

  clearSelection()
}

function bulkReschedule() {
  showBulkRescheduleModal.value = true
}

function handleBulkRescheduled() {
  showBulkRescheduleModal.value = false
  clearSelection()
}

// Pagination
function previousPage() {
  if (currentPage.value > 1) {
    currentPage.value--
  }
}

function nextPage() {
  if (currentPage.value < totalPages.value) {
    currentPage.value++
  }
}

function goToPage(page: number) {
  currentPage.value = page
}

// Watch route params for filters
watch(() => route.query, (newQuery) => {
  if (newQuery.search && typeof newQuery.search === 'string') {
    filters.value.search = newQuery.search
  }
  if (newQuery.date && typeof newQuery.date === 'string') {
    filters.value.dateFrom = newQuery.date
    filters.value.dateTo = newQuery.date
  }
}, { immediate: true })

onMounted(() => {
  // In real app, fetch bookings from API
  console.log('BookingManagement mounted')
})
</script>