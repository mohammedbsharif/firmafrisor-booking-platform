<template>
  <div>
    <!-- Page header -->
    <div class="md:flex md:items-center md:justify-between mb-8">
      <div class="flex-1 min-w-0">
        <h2 class="text-2xl font-bold leading-7 text-gray-900 sm:text-3xl sm:truncate">
          Dashboard
        </h2>
        <p class="mt-1 text-sm text-gray-500">
          Velkommen tilbage, {{ authStore.user?.name }}
        </p>
      </div>
      <div class="mt-4 flex md:mt-0 md:ml-4">
        <RouterLink
          :to="{ name: 'admin-bookings' }"
          class="inline-flex items-center px-4 py-2 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500"
        >
          <Plus class="w-4 h-4 mr-2" />
          Ny booking
        </RouterLink>
      </div>
    </div>

    <!-- Stats overview -->
    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4 mb-8">
      <div class="bg-white overflow-hidden shadow rounded-lg">
        <div class="p-5">
          <div class="flex items-center">
            <div class="flex-shrink-0">
              <Calendar class="h-6 w-6 text-gray-400" />
            </div>
            <div class="ml-5 w-0 flex-1">
              <dl>
                <dt class="text-sm font-medium text-gray-500 truncate">I dag</dt>
                <dd class="text-lg font-medium text-gray-900">{{ stats.todayBookings }}</dd>
              </dl>
            </div>
          </div>
        </div>
        <div class="bg-gray-50 px-5 py-3">
          <div class="text-sm">
            <RouterLink
              :to="{ name: 'admin-bookings', query: { date: today } }"
              class="font-medium text-blue-700 hover:text-blue-900"
            >
              Se alle
            </RouterLink>
          </div>
        </div>
      </div>

      <div class="bg-white overflow-hidden shadow rounded-lg">
        <div class="p-5">
          <div class="flex items-center">
            <div class="flex-shrink-0">
              <TrendingUp class="h-6 w-6 text-gray-400" />
            </div>
            <div class="ml-5 w-0 flex-1">
              <dl>
                <dt class="text-sm font-medium text-gray-500 truncate">Denne uge</dt>
                <dd class="text-lg font-medium text-gray-900">{{ stats.weekBookings }}</dd>
              </dl>
            </div>
          </div>
        </div>
        <div class="bg-gray-50 px-5 py-3">
          <div class="text-sm">
            <span class="font-medium text-green-600">+{{ stats.weekGrowth }}%</span>
            <span class="text-gray-500"> fra sidste uge</span>
          </div>
        </div>
      </div>

      <div class="bg-white overflow-hidden shadow rounded-lg">
        <div class="p-5">
          <div class="flex items-center">
            <div class="flex-shrink-0">
              <DollarSign class="h-6 w-6 text-gray-400" />
            </div>
            <div class="ml-5 w-0 flex-1">
              <dl>
                <dt class="text-sm font-medium text-gray-500 truncate">Omsætning</dt>
                <dd class="text-lg font-medium text-gray-900">{{ formatCurrency(stats.revenue) }}</dd>
              </dl>
            </div>
          </div>
        </div>
        <div class="bg-gray-50 px-5 py-3">
          <div class="text-sm">
            <span class="text-gray-500">Denne måned</span>
          </div>
        </div>
      </div>

      <div class="bg-white overflow-hidden shadow rounded-lg">
        <div class="p-5">
          <div class="flex items-center">
            <div class="flex-shrink-0">
              <Users class="h-6 w-6 text-gray-400" />
            </div>
            <div class="ml-5 w-0 flex-1">
              <dl>
                <dt class="text-sm font-medium text-gray-500 truncate">Nye kunder</dt>
                <dd class="text-lg font-medium text-gray-900">{{ stats.newCustomers }}</dd>
              </dl>
            </div>
          </div>
        </div>
        <div class="bg-gray-50 px-5 py-3">
          <div class="text-sm">
            <span class="text-gray-500">Denne måned</span>
          </div>
        </div>
      </div>
    </div>

    <!-- Main content grid -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
      <!-- Today's bookings -->
      <div class="lg:col-span-2">
        <div class="bg-white shadow rounded-lg">
          <div class="px-6 py-4 border-b border-gray-200">
            <h3 class="text-lg font-medium text-gray-900">Dagens bookinger</h3>
          </div>
          <div class="p-6">
            <div v-if="todayBookings.length === 0" class="text-center py-8">
              <Calendar class="mx-auto h-12 w-12 text-gray-400" />
              <h3 class="mt-2 text-sm font-medium text-gray-900">Ingen bookinger i dag</h3>
              <p class="mt-1 text-sm text-gray-500">Du har ingen planlagte bookinger for i dag.</p>
              <div class="mt-6">
                <RouterLink
                  :to="{ name: 'admin-bookings' }"
                  class="inline-flex items-center px-4 py-2 border border-transparent shadow-sm text-sm font-medium rounded-md text-white bg-blue-600 hover:bg-blue-700"
                >
                  <Plus class="w-4 h-4 mr-2" />
                  Tilføj booking
                </RouterLink>
              </div>
            </div>

            <div v-else class="space-y-4">
              <div
                v-for="booking in todayBookings"
                :key="booking.id"
                class="flex items-center justify-between p-4 border border-gray-200 rounded-lg hover:bg-gray-50"
              >
                <div class="flex items-center space-x-4">
                  <div class="flex-shrink-0">
                    <div class="w-10 h-10 bg-blue-100 rounded-full flex items-center justify-center">
                      <span class="text-sm font-medium text-blue-600">
                        {{ booking.customer_name?.charAt(0).toUpperCase() }}
                      </span>
                    </div>
                  </div>
                  <div>
                    <p class="text-sm font-medium text-gray-900">{{ booking.customer_name }}</p>
                    <p class="text-sm text-gray-500">{{ booking.service_name }}</p>
                  </div>
                </div>
                <div class="flex items-center space-x-4">
                  <div class="text-right">
                    <p class="text-sm font-medium text-gray-900">{{ formatTime(booking.start_time) }}</p>
                    <p class="text-sm text-gray-500">{{ formatDuration(booking.duration) }}</p>
                  </div>
                  <div class="flex space-x-2">
                    <button
                      v-if="booking.status === 'confirmed'"
                      @click="markAsCompleted(booking.id)"
                      class="inline-flex items-center px-2.5 py-1.5 border border-transparent text-xs font-medium rounded text-white bg-green-600 hover:bg-green-700"
                    >
                      Færdig
                    </button>
                    <RouterLink
                      :to="{ name: 'admin-booking-details', params: { id: booking.id } }"
                      class="inline-flex items-center px-2.5 py-1.5 border border-gray-300 text-xs font-medium rounded text-gray-700 bg-white hover:bg-gray-50"
                    >
                      Detaljer
                    </RouterLink>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Right sidebar -->
      <div class="space-y-6">
        <!-- Quick actions -->
        <div class="bg-white shadow rounded-lg">
          <div class="px-6 py-4 border-b border-gray-200">
            <h3 class="text-lg font-medium text-gray-900">Hurtige handlinger</h3>
          </div>
          <div class="p-6 space-y-3">
            <RouterLink
              :to="{ name: 'admin-bookings' }"
              class="flex items-center px-3 py-2 text-sm font-medium text-gray-700 rounded-md hover:bg-gray-50"
            >
              <Plus class="w-4 h-4 mr-3 text-gray-400" />
              Opret booking
            </RouterLink>
            <RouterLink
              :to="{ name: 'admin-services' }"
              class="flex items-center px-3 py-2 text-sm font-medium text-gray-700 rounded-md hover:bg-gray-50"
            >
              <Scissors class="w-4 h-4 mr-3 text-gray-400" />
              Administrer ydelser
            </RouterLink>
            <RouterLink
              :to="{ name: 'admin-availability' }"
              class="flex items-center px-3 py-2 text-sm font-medium text-gray-700 rounded-md hover:bg-gray-50"
            >
              <Clock class="w-4 h-4 mr-3 text-gray-400" />
              Opdater åbningstider
            </RouterLink>
            <RouterLink
              :to="{ name: 'admin-customers' }"
              class="flex items-center px-3 py-2 text-sm font-medium text-gray-700 rounded-md hover:bg-gray-50"
            >
              <Users class="w-4 h-4 mr-3 text-gray-400" />
              Se kunder
            </RouterLink>
          </div>
        </div>

        <!-- Recent activity -->
        <div class="bg-white shadow rounded-lg">
          <div class="px-6 py-4 border-b border-gray-200">
            <h3 class="text-lg font-medium text-gray-900">Seneste aktivitet</h3>
          </div>
          <div class="p-6">
            <div class="space-y-4">
              <div
                v-for="activity in recentActivity"
                :key="activity.id"
                class="flex items-start space-x-3"
              >
                <div class="flex-shrink-0">
                  <div class="w-2 h-2 bg-blue-400 rounded-full mt-2"></div>
                </div>
                <div class="flex-1">
                  <p class="text-sm text-gray-900">{{ activity.description }}</p>
                  <p class="text-xs text-gray-500">{{ formatRelativeTime(activity.created_at) }}</p>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Performance metrics -->
        <div class="bg-white shadow rounded-lg">
          <div class="px-6 py-4 border-b border-gray-200">
            <h3 class="text-lg font-medium text-gray-900">Performance</h3>
          </div>
          <div class="p-6">
            <div class="space-y-4">
              <div>
                <div class="flex justify-between text-sm">
                  <span class="text-gray-500">Booking rate</span>
                  <span class="font-medium">{{ stats.bookingRate }}%</span>
                </div>
                <div class="mt-1 bg-gray-200 rounded-full h-2">
                  <div
                    class="bg-blue-600 h-2 rounded-full"
                    :style="{ width: `${stats.bookingRate}%` }"
                  ></div>
                </div>
              </div>
              <div>
                <div class="flex justify-between text-sm">
                  <span class="text-gray-500">Gennemsnit rating</span>
                  <span class="font-medium">{{ stats.averageRating }}/5</span>
                </div>
                <div class="mt-1 bg-gray-200 rounded-full h-2">
                  <div
                    class="bg-green-600 h-2 rounded-full"
                    :style="{ width: `${(stats.averageRating / 5) * 100}%` }"
                  ></div>
                </div>
              </div>
              <div>
                <div class="flex justify-between text-sm">
                  <span class="text-gray-500">Aflysningsrate</span>
                  <span class="font-medium">{{ stats.cancellationRate }}%</span>
                </div>
                <div class="mt-1 bg-gray-200 rounded-full h-2">
                  <div
                    class="bg-red-600 h-2 rounded-full"
                    :style="{ width: `${stats.cancellationRate}%` }"
                  ></div>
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
import { ref, computed, onMounted } from 'vue'
import { useAuthStore } from '@/stores/auth'
import { format, formatDistanceToNow } from 'date-fns'
import { da } from 'date-fns/locale'
import {
  Plus,
  Calendar,
  TrendingUp,
  DollarSign,
  Users,
  Scissors,
  Clock
} from 'lucide-vue-next'

const authStore = useAuthStore()

// Mock data - in real app, these would come from API
const stats = ref({
  todayBookings: 8,
  weekBookings: 47,
  weekGrowth: 12,
  revenue: 24500,
  newCustomers: 15,
  bookingRate: 85,
  averageRating: 4.7,
  cancellationRate: 8
})

const todayBookings = ref([
  {
    id: 1,
    customer_name: 'Maria Hansen',
    service_name: 'Klipning & Føn',
    start_time: '2024-01-15T10:00:00Z',
    duration: 60,
    status: 'confirmed'
  },
  {
    id: 2,
    customer_name: 'Lars Petersen',
    service_name: 'Farving',
    start_time: '2024-01-15T14:30:00Z',
    duration: 120,
    status: 'confirmed'
  },
  {
    id: 3,
    customer_name: 'Anna Kristensen',
    service_name: 'Permanent',
    start_time: '2024-01-15T16:00:00Z',
    duration: 90,
    status: 'confirmed'
  }
])

const recentActivity = ref([
  {
    id: 1,
    description: 'Maria Hansen bookede Klipning & Føn til i morgen kl. 10:00',
    created_at: new Date(Date.now() - 30 * 60 * 1000)
  },
  {
    id: 2,
    description: 'Ny kunde Lars Petersen registreret',
    created_at: new Date(Date.now() - 2 * 60 * 60 * 1000)
  },
  {
    id: 3,
    description: 'Booking aflyst: Anna Sørensen (i dag kl. 15:00)',
    created_at: new Date(Date.now() - 4 * 60 * 60 * 1000)
  },
  {
    id: 4,
    description: 'Ny ydelse tilføjet: Øjenbryn',
    created_at: new Date(Date.now() - 24 * 60 * 60 * 1000)
  }
])

const today = computed(() => format(new Date(), 'yyyy-MM-dd'))

function formatCurrency(amount: number): string {
  return new Intl.NumberFormat('da-DK', {
    style: 'currency',
    currency: 'DKK'
  }).format(amount)
}

function formatTime(dateString: string): string {
  return format(new Date(dateString), 'HH:mm', { locale: da })
}

function formatDuration(minutes: number): string {
  const hours = Math.floor(minutes / 60)
  const mins = minutes % 60
  if (hours > 0) {
    return `${hours}t ${mins}m`
  }
  return `${mins}m`
}

function formatRelativeTime(date: Date): string {
  return formatDistanceToNow(date, { addSuffix: true, locale: da })
}

async function markAsCompleted(bookingId: number) {
  // In real app, this would call API
  console.log('Marking booking as completed:', bookingId)

  // Update local state
  const booking = todayBookings.value.find(b => b.id === bookingId)
  if (booking) {
    booking.status = 'completed'
  }
}

onMounted(() => {
  // In real app, fetch dashboard data here
  console.log('Dashboard mounted')
})
</script>