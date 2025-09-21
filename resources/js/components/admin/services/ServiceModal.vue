<template>
  <div class="fixed inset-0 z-50 overflow-y-auto">
    <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
      <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" @click="$emit('close')"></div>

      <span class="hidden sm:inline-block sm:align-middle sm:h-screen">&#8203;</span>

      <div class="inline-block align-bottom bg-white rounded-lg px-4 pt-5 pb-4 text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full sm:p-6">
        <div>
          <div class="mx-auto flex items-center justify-center h-12 w-12 rounded-full bg-blue-100">
            <Scissors class="h-6 w-6 text-blue-600" />
          </div>
          <div class="mt-3 text-center sm:mt-5">
            <h3 class="text-lg leading-6 font-medium text-gray-900">
              {{ isEditing ? 'Rediger ydelse' : 'Ny ydelse' }}
            </h3>
            <div class="mt-2">
              <p class="text-sm text-gray-500">
                {{ isEditing ? 'Opdater ydelsens information' : 'Opret en ny salon ydelse' }}
              </p>
            </div>
          </div>
        </div>

        <form @submit.prevent="save" class="mt-6 space-y-4">
          <div>
            <label for="name" class="block text-sm font-medium text-gray-700">Navn</label>
            <input
              id="name"
              v-model="form.name"
              type="text"
              required
              class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 sm:text-sm"
              placeholder="f.eks. Klipning & Føn"
            />
          </div>

          <div>
            <label for="description" class="block text-sm font-medium text-gray-700">Beskrivelse</label>
            <textarea
              id="description"
              v-model="form.description"
              rows="3"
              class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 sm:text-sm"
              placeholder="Kort beskrivelse af ydelsen..."
            ></textarea>
          </div>

          <div class="grid grid-cols-2 gap-4">
            <div>
              <label for="duration" class="block text-sm font-medium text-gray-700">Varighed (minutter)</label>
              <input
                id="duration"
                v-model.number="form.duration"
                type="number"
                min="15"
                max="480"
                step="15"
                required
                class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 sm:text-sm"
              />
            </div>

            <div>
              <label for="price" class="block text-sm font-medium text-gray-700">Pris (DKK)</label>
              <input
                id="price"
                v-model.number="form.price"
                type="number"
                min="0"
                step="1"
                required
                class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 sm:text-sm"
              />
            </div>
          </div>

          <div>
            <label for="category" class="block text-sm font-medium text-gray-700">Kategori</label>
            <input
              id="category"
              v-model="form.category"
              type="text"
              required
              class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 sm:text-sm"
              placeholder="f.eks. Klipning, Farve, Behandling"
            />
          </div>

          <div class="flex items-center">
            <input
              id="is_active"
              v-model="form.is_active"
              type="checkbox"
              class="h-4 w-4 text-blue-600 focus:ring-blue-500 border-gray-300 rounded"
            />
            <label for="is_active" class="ml-2 block text-sm text-gray-900">
              Aktiv (tilgængelig for booking)
            </label>
          </div>

          <div class="mt-5 sm:mt-6 sm:grid sm:grid-cols-2 sm:gap-3 sm:grid-flow-row-dense">
            <button
              type="submit"
              :disabled="saving"
              class="w-full inline-flex justify-center rounded-md border border-transparent shadow-sm px-4 py-2 bg-blue-600 text-base font-medium text-white hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 sm:col-start-2 sm:text-sm disabled:opacity-50"
            >
              {{ saving ? 'Gemmer...' : (isEditing ? 'Opdater' : 'Opret') }}
            </button>
            <button
              type="button"
              @click="$emit('close')"
              class="mt-3 w-full inline-flex justify-center rounded-md border border-gray-300 shadow-sm px-4 py-2 bg-white text-base font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 sm:mt-0 sm:col-start-1 sm:text-sm"
            >
              Annuller
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { Scissors } from 'lucide-vue-next'

interface Service {
  id: number
  name: string
  description: string
  category: string
  duration: number
  price: number
  is_active: boolean
  popularity?: number
  bookings_count?: number
  created_at?: string
  updated_at?: string
}

interface Props {
  service?: Service | null
}

interface Emits {
  close: []
  saved: [service: Service]
}

const props = defineProps<Props>()
const emit = defineEmits<Emits>()

const saving = ref(false)

const form = ref({
  name: '',
  description: '',
  category: '',
  duration: 60,
  price: 0,
  is_active: true
})

const isEditing = computed(() => !!props.service && props.service.id > 0)

async function save() {
  saving.value = true

  try {
    // In real app, call API
    await new Promise(resolve => setTimeout(resolve, 1000))

    const serviceData: Service = {
      id: props.service?.id || 0,
      name: form.value.name,
      description: form.value.description,
      category: form.value.category,
      duration: form.value.duration,
      price: form.value.price,
      is_active: form.value.is_active,
      popularity: props.service?.popularity || 0,
      bookings_count: props.service?.bookings_count || 0,
      created_at: props.service?.created_at || new Date().toISOString(),
      updated_at: new Date().toISOString()
    }

    emit('saved', serviceData)
  } catch (error) {
    console.error('Error saving service:', error)
  } finally {
    saving.value = false
  }
}

onMounted(() => {
  if (props.service) {
    form.value = {
      name: props.service.name,
      description: props.service.description,
      category: props.service.category,
      duration: props.service.duration,
      price: props.service.price,
      is_active: props.service.is_active
    }
  }
})
</script>