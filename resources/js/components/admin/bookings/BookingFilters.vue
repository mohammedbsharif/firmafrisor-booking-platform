<template>
  <div class="bg-white shadow rounded-lg p-6 mb-8">
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
      <!-- Search -->
      <div>
        <label for="search" class="block text-sm font-medium text-gray-700 mb-1">
          Søg
        </label>
        <div class="relative">
          <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
            <Search class="h-4 w-4 text-gray-400" />
          </div>
          <input
            id="search"
            v-model="localFilters.search"
            type="text"
            placeholder="Kunde, email, service..."
            class="block w-full pl-10 pr-3 py-2 border border-gray-300 rounded-md text-sm placeholder-gray-500 focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500"
          />
        </div>
      </div>

      <!-- Status -->
      <div>
        <label for="status" class="block text-sm font-medium text-gray-700 mb-1">
          Status
        </label>
        <select
          id="status"
          v-model="localFilters.status"
          class="block w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500"
        >
          <option value="">Alle statusser</option>
          <option value="confirmed">Bekræftet</option>
          <option value="pending">Afventer</option>
          <option value="completed">Fuldført</option>
          <option value="cancelled">Aflyst</option>
          <option value="no_show">Udeblevet</option>
        </select>
      </div>

      <!-- Service -->
      <div>
        <label for="service" class="block text-sm font-medium text-gray-700 mb-1">
          Ydelse
        </label>
        <select
          id="service"
          v-model="localFilters.service"
          class="block w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500"
        >
          <option value="">Alle ydelser</option>
          <option v-for="service in services" :key="service.id" :value="service.name">
            {{ service.name }}
          </option>
        </select>
      </div>

      <!-- Location -->
      <div v-if="locations.length > 1">
        <label for="location" class="block text-sm font-medium text-gray-700 mb-1">
          Lokation
        </label>
        <select
          id="location"
          v-model="localFilters.location"
          class="block w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500"
        >
          <option value="">Alle lokationer</option>
          <option v-for="location in locations" :key="location.id" :value="location.name">
            {{ location.name }}
          </option>
        </select>
      </div>
    </div>

    <!-- Date range -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mt-4">
      <div>
        <label for="date-from" class="block text-sm font-medium text-gray-700 mb-1">
          Fra dato
        </label>
        <input
          id="date-from"
          v-model="localFilters.dateFrom"
          type="date"
          class="block w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500"
        />
      </div>

      <div>
        <label for="date-to" class="block text-sm font-medium text-gray-700 mb-1">
          Til dato
        </label>
        <input
          id="date-to"
          v-model="localFilters.dateTo"
          type="date"
          class="block w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500"
        />
      </div>

      <div class="flex items-end space-x-2">
        <button
          @click="setQuickDateRange('today')"
          class="px-3 py-2 text-xs font-medium text-gray-700 bg-gray-100 rounded-md hover:bg-gray-200"
        >
          I dag
        </button>
        <button
          @click="setQuickDateRange('tomorrow')"
          class="px-3 py-2 text-xs font-medium text-gray-700 bg-gray-100 rounded-md hover:bg-gray-200"
        >
          I morgen
        </button>
        <button
          @click="setQuickDateRange('week')"
          class="px-3 py-2 text-xs font-medium text-gray-700 bg-gray-100 rounded-md hover:bg-gray-200"
        >
          Denne uge
        </button>
        <button
          @click="setQuickDateRange('month')"
          class="px-3 py-2 text-xs font-medium text-gray-700 bg-gray-100 rounded-md hover:bg-gray-200"
        >
          Denne måned
        </button>
      </div>
    </div>

    <!-- Staff filter (if multiple staff) -->
    <div v-if="staff.length > 1" class="mt-4">
      <label for="staff" class="block text-sm font-medium text-gray-700 mb-1">
        Medarbejder
      </label>
      <select
        id="staff"
        v-model="localFilters.staff"
        class="block w-full md:w-64 px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500"
      >
        <option value="">Alle medarbejdere</option>
        <option v-for="member in staff" :key="member.id" :value="member.name">
          {{ member.name }}
        </option>
      </select>
    </div>

    <!-- Filter actions -->
    <div class="flex items-center justify-between mt-6 pt-4 border-t border-gray-200">
      <div class="flex items-center space-x-4">
        <button
          @click="applyFilters"
          class="inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-md text-white bg-blue-600 hover:bg-blue-700"
        >
          <Filter class="w-4 h-4 mr-2" />
          Anvend filtre
        </button>
        <button
          @click="resetFilters"
          class="inline-flex items-center px-4 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50"
        >
          <X class="w-4 h-4 mr-2" />
          Nulstil
        </button>
      </div>

      <div class="text-sm text-gray-500">
        {{ activeFiltersCount }} aktive filtre
      </div>
    </div>

    <!-- Active filters display -->
    <div v-if="activeFilters.length > 0" class="mt-4">
      <div class="flex flex-wrap gap-2">
        <span
          v-for="filter in activeFilters"
          :key="filter.key"
          class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800"
        >
          {{ filter.label }}: {{ filter.value }}
          <button
            @click="removeFilter(filter.key)"
            class="ml-1.5 inline-flex items-center justify-center w-4 h-4 rounded-full text-blue-400 hover:bg-blue-200 hover:text-blue-600"
          >
            <X class="w-3 h-3" />
          </button>
        </span>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, watch, onMounted } from 'vue'
import { format, startOfDay, endOfDay, startOfWeek, endOfWeek, startOfMonth, endOfMonth, addDays } from 'date-fns'
import { Search, Filter, X } from 'lucide-vue-next'

interface Props {
  filters: {
    search: string
    status: string
    service: string
    location: string
    dateFrom: string
    dateTo: string
    staff: string
  }
}

interface Emits {
  'update:filters': [filters: any]
  reset: []
}

const props = defineProps<Props>()
const emit = defineEmits<Emits>()

// Local state
const localFilters = ref({ ...props.filters })

// Mock data - in real app, these would come from API
const services = ref([
  { id: 1, name: 'Klipning & Føn' },
  { id: 2, name: 'Farving' },
  { id: 3, name: 'Permanent' },
  { id: 4, name: 'Highlights' },
  { id: 5, name: 'Øjenbryn' }
])

const locations = ref([
  { id: 1, name: 'Hovedsalon' },
  { id: 2, name: 'Filial City' }
])

const staff = ref([
  { id: 1, name: 'Anna Sørensen' },
  { id: 2, name: 'Maria Hansen' }
])

// Computed
const activeFiltersCount = computed(() => {
  return Object.values(localFilters.value).filter(value => value !== '').length
})

const activeFilters = computed(() => {
  const filters = []

  if (localFilters.value.search) {
    filters.push({
      key: 'search',
      label: 'Søgning',
      value: localFilters.value.search
    })
  }

  if (localFilters.value.status) {
    const statusLabels: Record<string, string> = {
      confirmed: 'Bekræftet',
      pending: 'Afventer',
      completed: 'Fuldført',
      cancelled: 'Aflyst',
      no_show: 'Udeblevet'
    }
    filters.push({
      key: 'status',
      label: 'Status',
      value: statusLabels[localFilters.value.status] || localFilters.value.status
    })
  }

  if (localFilters.value.service) {
    filters.push({
      key: 'service',
      label: 'Ydelse',
      value: localFilters.value.service
    })
  }

  if (localFilters.value.location) {
    filters.push({
      key: 'location',
      label: 'Lokation',
      value: localFilters.value.location
    })
  }

  if (localFilters.value.dateFrom) {
    filters.push({
      key: 'dateFrom',
      label: 'Fra',
      value: formatDisplayDate(localFilters.value.dateFrom)
    })
  }

  if (localFilters.value.dateTo) {
    filters.push({
      key: 'dateTo',
      label: 'Til',
      value: formatDisplayDate(localFilters.value.dateTo)
    })
  }

  if (localFilters.value.staff) {
    filters.push({
      key: 'staff',
      label: 'Medarbejder',
      value: localFilters.value.staff
    })
  }

  return filters
})

// Methods
function formatDisplayDate(dateString: string): string {
  return format(new Date(dateString), 'dd/MM/yyyy')
}

function setQuickDateRange(range: string) {
  const today = new Date()

  switch (range) {
    case 'today':
      localFilters.value.dateFrom = format(today, 'yyyy-MM-dd')
      localFilters.value.dateTo = format(today, 'yyyy-MM-dd')
      break

    case 'tomorrow':
      const tomorrow = addDays(today, 1)
      localFilters.value.dateFrom = format(tomorrow, 'yyyy-MM-dd')
      localFilters.value.dateTo = format(tomorrow, 'yyyy-MM-dd')
      break

    case 'week':
      localFilters.value.dateFrom = format(startOfWeek(today, { weekStartsOn: 1 }), 'yyyy-MM-dd')
      localFilters.value.dateTo = format(endOfWeek(today, { weekStartsOn: 1 }), 'yyyy-MM-dd')
      break

    case 'month':
      localFilters.value.dateFrom = format(startOfMonth(today), 'yyyy-MM-dd')
      localFilters.value.dateTo = format(endOfMonth(today), 'yyyy-MM-dd')
      break
  }

  applyFilters()
}

function applyFilters() {
  emit('update:filters', { ...localFilters.value })
}

function resetFilters() {
  localFilters.value = {
    search: '',
    status: '',
    service: '',
    location: '',
    dateFrom: '',
    dateTo: '',
    staff: ''
  }
  emit('reset')
}

function removeFilter(key: string) {
  (localFilters.value as any)[key] = ''
  applyFilters()
}

// Watch for prop changes
watch(() => props.filters, (newFilters) => {
  localFilters.value = { ...newFilters }
}, { deep: true })

onMounted(() => {
  // Auto-apply filters on component mount if any are set
  if (activeFiltersCount.value > 0) {
    applyFilters()
  }
})
</script>