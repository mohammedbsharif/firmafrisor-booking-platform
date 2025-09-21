<template>
  <div>
    <!-- Page header -->
    <div class="md:flex md:items-center md:justify-between mb-8">
      <div class="flex-1 min-w-0">
        <h2 class="text-2xl font-bold leading-7 text-gray-900 sm:text-3xl sm:truncate">
          Ydelser
        </h2>
        <p class="mt-1 text-sm text-gray-500">
          Administrer dine salon ydelser og priser
        </p>
      </div>
      <div class="mt-4 flex space-x-3 md:mt-0 md:ml-4">
        <button
          @click="showImportModal = true"
          class="inline-flex items-center px-4 py-2 border border-gray-300 rounded-md shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50"
        >
          <Upload class="w-4 h-4 mr-2" />
          Importer
        </button>
        <button
          @click="showServiceModal = true"
          class="inline-flex items-center px-4 py-2 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-blue-600 hover:bg-blue-700"
        >
          <Plus class="w-4 h-4 mr-2" />
          Ny ydelse
        </button>
      </div>
    </div>

    <!-- Search and filters -->
    <div class="bg-white shadow rounded-lg p-6 mb-8">
      <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div>
          <label for="search" class="block text-sm font-medium text-gray-700 mb-1">
            Søg ydelser
          </label>
          <div class="relative">
            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
              <Search class="h-4 w-4 text-gray-400" />
            </div>
            <input
              id="search"
              v-model="searchQuery"
              type="text"
              placeholder="Navn, beskrivelse..."
              class="block w-full pl-10 pr-3 py-2 border border-gray-300 rounded-md text-sm placeholder-gray-500 focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500"
            />
          </div>
        </div>

        <div>
          <label for="category" class="block text-sm font-medium text-gray-700 mb-1">
            Kategori
          </label>
          <select
            id="category"
            v-model="selectedCategory"
            class="block w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500"
          >
            <option value="">Alle kategorier</option>
            <option v-for="category in categories" :key="category" :value="category">
              {{ category }}
            </option>
          </select>
        </div>

        <div>
          <label for="status" class="block text-sm font-medium text-gray-700 mb-1">
            Status
          </label>
          <select
            id="status"
            v-model="selectedStatus"
            class="block w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500"
          >
            <option value="">Alle statusser</option>
            <option value="active">Aktiv</option>
            <option value="inactive">Inaktiv</option>
          </select>
        </div>
      </div>
    </div>

    <!-- Bulk actions -->
    <div v-if="selectedServices.length > 0" class="mb-4 p-4 bg-blue-50 rounded-lg">
      <div class="flex items-center justify-between">
        <div class="flex items-center">
          <span class="text-sm font-medium text-blue-900">
            {{ selectedServices.length }} ydelse{{ selectedServices.length > 1 ? 'r' : '' }} valgt
          </span>
        </div>
        <div class="flex space-x-2">
          <button
            @click="bulkActivate"
            class="inline-flex items-center px-3 py-1.5 border border-transparent text-xs font-medium rounded text-green-700 bg-green-100 hover:bg-green-200"
          >
            Aktiver valgte
          </button>
          <button
            @click="bulkDeactivate"
            class="inline-flex items-center px-3 py-1.5 border border-transparent text-xs font-medium rounded text-red-700 bg-red-100 hover:bg-red-200"
          >
            Deaktiver valgte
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

    <!-- Services table -->
    <div class="bg-white shadow overflow-hidden sm:rounded-md">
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
              @click="sort('name')"
            >
              <div class="flex items-center">
                Ydelse
                <ArrowUpDown class="ml-1 h-4 w-4" />
              </div>
            </th>
            <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
              Kategori
            </th>
            <th
              scope="col"
              class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer hover:bg-gray-100"
              @click="sort('duration')"
            >
              <div class="flex items-center">
                Varighed
                <ArrowUpDown class="ml-1 h-4 w-4" />
              </div>
            </th>
            <th
              scope="col"
              class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer hover:bg-gray-100"
              @click="sort('price')"
            >
              <div class="flex items-center">
                Pris
                <ArrowUpDown class="ml-1 h-4 w-4" />
              </div>
            </th>
            <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
              Status
            </th>
            <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
              Popularitet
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
                <span class="ml-2 text-sm text-gray-500">Henter ydelser...</span>
              </div>
            </td>
          </tr>
          <tr v-else-if="filteredServices.length === 0">
            <td colspan="8" class="px-6 py-12 text-center">
              <Scissors class="mx-auto h-12 w-12 text-gray-400" />
              <h3 class="mt-2 text-sm font-medium text-gray-900">Ingen ydelser fundet</h3>
              <p class="mt-1 text-sm text-gray-500">Kom i gang ved at oprette din første ydelse.</p>
            </td>
          </tr>
          <tr
            v-else
            v-for="service in paginatedServices"
            :key="service.id"
            class="hover:bg-gray-50"
          >
            <td class="px-6 py-4 whitespace-nowrap">
              <input
                type="checkbox"
                :checked="selectedServices.includes(service.id)"
                @change="toggleSelect(service.id)"
                class="h-4 w-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500"
              />
            </td>
            <td class="px-6 py-4 whitespace-nowrap">
              <div class="flex items-center">
                <div class="flex-shrink-0 h-10 w-10">
                  <div class="h-10 w-10 bg-blue-100 rounded-lg flex items-center justify-center">
                    <Scissors class="h-5 w-5 text-blue-600" />
                  </div>
                </div>
                <div class="ml-4">
                  <div class="text-sm font-medium text-gray-900">{{ service.name }}</div>
                  <div class="text-sm text-gray-500">{{ service.description }}</div>
                </div>
              </div>
            </td>
            <td class="px-6 py-4 whitespace-nowrap">
              <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-800">
                {{ service.category }}
              </span>
            </td>
            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
              {{ formatDuration(service.duration) }}
            </td>
            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
              {{ formatCurrency(service.price) }}
            </td>
            <td class="px-6 py-4 whitespace-nowrap">
              <span
                :class="[
                  'inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium',
                  service.is_active
                    ? 'bg-green-100 text-green-800'
                    : 'bg-red-100 text-red-800'
                ]"
              >
                {{ service.is_active ? 'Aktiv' : 'Inaktiv' }}
              </span>
            </td>
            <td class="px-6 py-4 whitespace-nowrap">
              <div class="flex items-center">
                <div class="w-16 bg-gray-200 rounded-full h-2 mr-2">
                  <div
                    class="bg-blue-600 h-2 rounded-full"
                    :style="{ width: `${service.popularity}%` }"
                  ></div>
                </div>
                <span class="text-sm text-gray-500">{{ service.bookings_count || 0 }}</span>
              </div>
            </td>
            <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
              <div class="flex items-center space-x-2">
                <button
                  @click="editService(service)"
                  class="text-blue-600 hover:text-blue-900"
                  title="Rediger ydelse"
                >
                  <Edit class="h-4 w-4" />
                </button>
                <button
                  @click="duplicateService(service)"
                  class="text-gray-600 hover:text-gray-900"
                  title="Kopier ydelse"
                >
                  <Copy class="h-4 w-4" />
                </button>
                <button
                  @click="toggleServiceStatus(service)"
                  :class="[
                    'hover:text-opacity-75',
                    service.is_active ? 'text-red-600' : 'text-green-600'
                  ]"
                  :title="service.is_active ? 'Deaktiver ydelse' : 'Aktiver ydelse'"
                >
                  <component :is="service.is_active ? EyeOff : Eye" class="h-4 w-4" />
                </button>
              </div>
            </td>
          </tr>
        </tbody>
      </table>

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
              <span class="font-medium">{{ totalServices }}</span>
              resultater
            </p>
          </div>
          <div>
            <nav class="relative z-0 inline-flex rounded-md shadow-sm -space-x-px">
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

    <!-- Service modal -->
    <ServiceModal
      v-if="showServiceModal"
      :service="editingService"
      @close="closeServiceModal"
      @saved="handleServiceSaved"
    />

    <!-- Import modal -->
    <ImportModal
      v-if="showImportModal"
      @close="showImportModal = false"
      @imported="handleServicesImported"
    />
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import ServiceModal from './ServiceModal.vue'
import ImportModal from './ImportModal.vue'
import {
  Plus,
  Search,
  Upload,
  ArrowUpDown,
  Scissors,
  Edit,
  Copy,
  Eye,
  EyeOff,
  ChevronLeft,
  ChevronRight
} from 'lucide-vue-next'

interface Service {
  id: number
  name: string
  description: string
  category: string
  duration: number
  price: number
  is_active: boolean
  popularity: number
  bookings_count: number
  created_at: string
  updated_at: string
}

// State
const loading = ref(false)
const searchQuery = ref('')
const selectedCategory = ref('')
const selectedStatus = ref('')
const selectedServices = ref<number[]>([])
const showServiceModal = ref(false)
const showImportModal = ref(false)
const editingService = ref<Service | null>(null)
const currentPage = ref(1)
const itemsPerPage = ref(10)
const sortField = ref('name')
const sortDirection = ref<'asc' | 'desc'>('asc')

// Mock data
const services = ref<Service[]>([
  {
    id: 1,
    name: 'Klipning & Føn',
    description: 'Almindelig dameklipning med føn',
    category: 'Klipning',
    duration: 60,
    price: 450,
    is_active: true,
    popularity: 85,
    bookings_count: 127,
    created_at: '2024-01-01T00:00:00Z',
    updated_at: '2024-01-01T00:00:00Z'
  },
  {
    id: 2,
    name: 'Farving',
    description: 'Helfarve af håret',
    category: 'Farve',
    duration: 120,
    price: 850,
    is_active: true,
    popularity: 70,
    bookings_count: 89,
    created_at: '2024-01-01T00:00:00Z',
    updated_at: '2024-01-01T00:00:00Z'
  },
  {
    id: 3,
    name: 'Permanent',
    description: 'Permanent krøller',
    category: 'Behandling',
    duration: 90,
    price: 650,
    is_active: false,
    popularity: 25,
    bookings_count: 12,
    created_at: '2024-01-01T00:00:00Z',
    updated_at: '2024-01-01T00:00:00Z'
  }
])

const categories = computed(() => {
  const cats = [...new Set(services.value.map(s => s.category))]
  return cats.sort()
})

// Computed
const filteredServices = computed(() => {
  let filtered = services.value

  if (searchQuery.value) {
    const search = searchQuery.value.toLowerCase()
    filtered = filtered.filter(service =>
      service.name.toLowerCase().includes(search) ||
      service.description.toLowerCase().includes(search)
    )
  }

  if (selectedCategory.value) {
    filtered = filtered.filter(service => service.category === selectedCategory.value)
  }

  if (selectedStatus.value) {
    filtered = filtered.filter(service =>
      selectedStatus.value === 'active' ? service.is_active : !service.is_active
    )
  }

  // Sort
  return filtered.sort((a, b) => {
    const aValue = (a as any)[sortField.value]
    const bValue = (b as any)[sortField.value]

    let comparison = 0
    if (aValue < bValue) comparison = -1
    if (aValue > bValue) comparison = 1

    return sortDirection.value === 'desc' ? -comparison : comparison
  })
})

const totalServices = computed(() => filteredServices.value.length)
const totalPages = computed(() => Math.ceil(totalServices.value / itemsPerPage.value))

const paginatedServices = computed(() => {
  const start = (currentPage.value - 1) * itemsPerPage.value
  const end = start + itemsPerPage.value
  return filteredServices.value.slice(start, end)
})

const startIndex = computed(() => {
  return totalServices.value === 0 ? 0 : (currentPage.value - 1) * itemsPerPage.value + 1
})

const endIndex = computed(() => {
  const end = currentPage.value * itemsPerPage.value
  return end > totalServices.value ? totalServices.value : end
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

const allSelected = computed(() => {
  return paginatedServices.value.length > 0 && selectedServices.value.length === paginatedServices.value.length
})

const someSelected = computed(() => {
  return selectedServices.value.length > 0 && selectedServices.value.length < paginatedServices.value.length
})

// Methods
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
    selectedServices.value = []
  } else {
    selectedServices.value = paginatedServices.value.map(s => s.id)
  }
}

function toggleSelect(serviceId: number) {
  const index = selectedServices.value.indexOf(serviceId)
  if (index > -1) {
    selectedServices.value.splice(index, 1)
  } else {
    selectedServices.value.push(serviceId)
  }
}

function clearSelection() {
  selectedServices.value = []
}

function editService(service: Service) {
  editingService.value = service
  showServiceModal.value = true
}

function duplicateService(service: Service) {
  editingService.value = {
    ...service,
    id: 0,
    name: `${service.name} (kopi)`,
    is_active: false
  }
  showServiceModal.value = true
}

function toggleServiceStatus(service: Service) {
  service.is_active = !service.is_active
  // In real app, call API to update
}

function closeServiceModal() {
  showServiceModal.value = false
  editingService.value = null
}

function handleServiceSaved(service: Service) {
  if (service.id === 0) {
    // New service
    service.id = Math.max(...services.value.map(s => s.id)) + 1
    services.value.unshift(service)
  } else {
    // Update existing
    const index = services.value.findIndex(s => s.id === service.id)
    if (index > -1) {
      services.value[index] = service
    }
  }
  closeServiceModal()
}

function handleServicesImported(importedServices: Service[]) {
  services.value.unshift(...importedServices)
  showImportModal.value = false
}

function bulkActivate() {
  selectedServices.value.forEach(id => {
    const service = services.value.find(s => s.id === id)
    if (service) {
      service.is_active = true
    }
  })
  clearSelection()
}

function bulkDeactivate() {
  selectedServices.value.forEach(id => {
    const service = services.value.find(s => s.id === id)
    if (service) {
      service.is_active = false
    }
  })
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

onMounted(() => {
  // In real app, fetch services from API
  console.log('ServiceManagement mounted')
})
</script>