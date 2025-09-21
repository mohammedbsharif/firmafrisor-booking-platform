<template>
  <div class="relative">
    <button
      @click="showDropdown = !showDropdown"
      :class="[
        'inline-flex items-center px-2.5 py-1.5 rounded-full text-xs font-medium focus:outline-none focus:ring-2 focus:ring-offset-2',
        statusClasses[status] || statusClasses.default
      ]"
    >
      <component :is="statusIcon" class="w-3 h-3 mr-1" />
      {{ statusLabels[status] || status }}
      <ChevronDown class="w-3 h-3 ml-1" />
    </button>

    <!-- Status dropdown -->
    <Transition
      enter-active-class="transition ease-out duration-100"
      enter-from-class="transform opacity-0 scale-95"
      enter-to-class="transform opacity-100 scale-100"
      leave-active-class="transition ease-in duration-75"
      leave-from-class="transform opacity-100 scale-100"
      leave-to-class="transform opacity-0 scale-95"
    >
      <div
        v-if="showDropdown"
        class="absolute right-0 mt-2 w-48 bg-white rounded-md shadow-lg py-1 z-50 border border-gray-200"
      >
        <button
          v-for="(label, statusKey) in statusLabels"
          :key="statusKey"
          @click="changeStatus(statusKey)"
          :class="[
            'block w-full text-left px-4 py-2 text-sm hover:bg-gray-100',
            status === statusKey ? 'bg-gray-50 font-medium' : 'text-gray-700'
          ]"
        >
          <div class="flex items-center">
            <component :is="getStatusIcon(statusKey)" class="w-4 h-4 mr-2" />
            {{ label }}
          </div>
        </button>
      </div>
    </Transition>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted } from 'vue'
import {
  Clock,
  CheckCircle,
  XCircle,
  AlertTriangle,
  Calendar,
  ChevronDown
} from 'lucide-vue-next'

interface Props {
  status: string
}

interface Emits {
  change: [newStatus: string]
}

const props = defineProps<Props>()
const emit = defineEmits<Emits>()

const showDropdown = ref(false)

const statusLabels: Record<string, string> = {
  pending: 'Afventer',
  confirmed: 'Bekræftet',
  completed: 'Fuldført',
  cancelled: 'Aflyst',
  no_show: 'Udeblevet'
}

const statusClasses: Record<string, string> = {
  pending: 'bg-yellow-100 text-yellow-800 hover:bg-yellow-200 focus:ring-yellow-500',
  confirmed: 'bg-blue-100 text-blue-800 hover:bg-blue-200 focus:ring-blue-500',
  completed: 'bg-green-100 text-green-800 hover:bg-green-200 focus:ring-green-500',
  cancelled: 'bg-red-100 text-red-800 hover:bg-red-200 focus:ring-red-500',
  no_show: 'bg-gray-100 text-gray-800 hover:bg-gray-200 focus:ring-gray-500',
  default: 'bg-gray-100 text-gray-800 hover:bg-gray-200 focus:ring-gray-500'
}

const statusIcons: Record<string, any> = {
  pending: Clock,
  confirmed: Calendar,
  completed: CheckCircle,
  cancelled: XCircle,
  no_show: AlertTriangle
}

const statusIcon = computed(() => {
  return statusIcons[props.status] || Clock
})

function getStatusIcon(status: string) {
  return statusIcons[status] || Clock
}

function changeStatus(newStatus: string) {
  if (newStatus !== props.status) {
    emit('change', newStatus)
  }
  showDropdown.value = false
}

function handleClickOutside(event: Event) {
  const target = event.target as Element
  if (!target.closest('[data-status-dropdown]')) {
    showDropdown.value = false
  }
}

onMounted(() => {
  document.addEventListener('click', handleClickOutside)
})

onUnmounted(() => {
  document.removeEventListener('click', handleClickOutside)
})
</script>

<style scoped>
/* Add data attribute for click outside detection */
[data-status-dropdown] {
  position: relative;
}
</style>