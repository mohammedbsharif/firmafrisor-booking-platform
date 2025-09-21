<template>
  <div class="fixed inset-y-0 left-0 z-50 w-64 bg-white shadow-lg transform transition-transform duration-300 ease-in-out lg:translate-x-0 lg:static lg:inset-0"
       :class="{ '-translate-x-full': !isOpen, 'translate-x-0': isOpen }">
    <div class="flex items-center justify-center h-16 bg-blue-600">
      <h1 class="text-xl font-bold text-white">Firmafrisør</h1>
    </div>

    <nav class="mt-8">
      <div class="px-4 space-y-2">
        <!-- Dashboard -->
        <RouterLink
          :to="{ name: 'admin-dashboard' }"
          class="flex items-center px-4 py-2 text-gray-700 rounded-lg hover:bg-gray-100 transition-colors"
          :class="{ 'bg-blue-50 text-blue-700 border-r-2 border-blue-700': $route.name === 'admin-dashboard' }"
        >
          <LayoutDashboard class="w-5 h-5 mr-3" />
          Dashboard
        </RouterLink>

        <!-- Bookings -->
        <div>
          <RouterLink
            :to="{ name: 'admin-bookings' }"
            class="flex items-center px-4 py-2 text-gray-700 rounded-lg hover:bg-gray-100 transition-colors"
            :class="{ 'bg-blue-50 text-blue-700 border-r-2 border-blue-700': $route.name?.toString().startsWith('admin-booking') }"
          >
            <Calendar class="w-5 h-5 mr-3" />
            Bookinger
          </RouterLink>
        </div>

        <!-- Services -->
        <RouterLink
          :to="{ name: 'admin-services' }"
          class="flex items-center px-4 py-2 text-gray-700 rounded-lg hover:bg-gray-100 transition-colors"
          :class="{ 'bg-blue-50 text-blue-700 border-r-2 border-blue-700': $route.name === 'admin-services' }"
        >
          <Scissors class="w-5 h-5 mr-3" />
          Ydelser
        </RouterLink>

        <!-- Availability -->
        <RouterLink
          :to="{ name: 'admin-availability' }"
          class="flex items-center px-4 py-2 text-gray-700 rounded-lg hover:bg-gray-100 transition-colors"
          :class="{ 'bg-blue-50 text-blue-700 border-r-2 border-blue-700': $route.name === 'admin-availability' }"
        >
          <Clock class="w-5 h-5 mr-3" />
          Tilgængelighed
        </RouterLink>

        <!-- Customers -->
        <RouterLink
          :to="{ name: 'admin-customers' }"
          class="flex items-center px-4 py-2 text-gray-700 rounded-lg hover:bg-gray-100 transition-colors"
          :class="{ 'bg-blue-50 text-blue-700 border-r-2 border-blue-700': $route.name?.toString().startsWith('admin-customer') }"
        >
          <Users class="w-5 h-5 mr-3" />
          Kunder
        </RouterLink>

        <!-- Locations (admin only) -->
        <RouterLink
          v-if="authStore.isAdmin"
          :to="{ name: 'admin-locations' }"
          class="flex items-center px-4 py-2 text-gray-700 rounded-lg hover:bg-gray-100 transition-colors"
          :class="{ 'bg-blue-50 text-blue-700 border-r-2 border-blue-700': $route.name === 'admin-locations' }"
        >
          <MapPin class="w-5 h-5 mr-3" />
          Lokationer
        </RouterLink>

        <!-- Reports -->
        <RouterLink
          :to="{ name: 'admin-reports' }"
          class="flex items-center px-4 py-2 text-gray-700 rounded-lg hover:bg-gray-100 transition-colors"
          :class="{ 'bg-blue-50 text-blue-700 border-r-2 border-blue-700': $route.name === 'admin-reports' }"
        >
          <BarChart3 class="w-5 h-5 mr-3" />
          Rapporter
        </RouterLink>

        <!-- Divider -->
        <div class="border-t border-gray-200 my-4"></div>

        <!-- Settings -->
        <RouterLink
          :to="{ name: 'admin-settings' }"
          class="flex items-center px-4 py-2 text-gray-700 rounded-lg hover:bg-gray-100 transition-colors"
          :class="{ 'bg-blue-50 text-blue-700 border-r-2 border-blue-700': $route.name === 'admin-settings' }"
        >
          <Settings class="w-5 h-5 mr-3" />
          Indstillinger
        </RouterLink>
      </div>
    </nav>

    <!-- User info at bottom -->
    <div class="absolute bottom-0 w-full p-4 border-t border-gray-200">
      <div class="flex items-center">
        <div class="flex-shrink-0">
          <div class="w-8 h-8 bg-blue-600 rounded-full flex items-center justify-center">
            <span class="text-sm font-medium text-white">
              {{ authStore.user?.name?.charAt(0).toUpperCase() }}
            </span>
          </div>
        </div>
        <div class="ml-3">
          <p class="text-sm font-medium text-gray-700">{{ authStore.user?.name }}</p>
          <p class="text-xs text-gray-500">{{ authStore.user?.role === 'admin' ? 'Administrator' : 'Medarbejder' }}</p>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { useAuthStore } from '@/stores/auth'
import {
  LayoutDashboard,
  Calendar,
  Scissors,
  Clock,
  Users,
  MapPin,
  BarChart3,
  Settings
} from 'lucide-vue-next'

interface Props {
  isOpen: boolean
}

defineProps<Props>()
defineEmits<{
  close: []
}>()

const authStore = useAuthStore()
</script>