<template>
  <nav class="flex mb-6" aria-label="Breadcrumb">
    <ol class="flex items-center space-x-2">
      <li>
        <RouterLink
          :to="{ name: 'admin-dashboard' }"
          class="text-gray-400 hover:text-gray-500"
        >
          <Home class="w-4 h-4" />
          <span class="sr-only">Dashboard</span>
        </RouterLink>
      </li>

      <li v-for="(breadcrumb, index) in breadcrumbs" :key="index">
        <div class="flex items-center">
          <ChevronRight class="w-4 h-4 text-gray-400 mx-2" />
          <RouterLink
            v-if="breadcrumb.to && index < breadcrumbs.length - 1"
            :to="breadcrumb.to"
            class="text-sm font-medium text-gray-500 hover:text-gray-700"
          >
            {{ breadcrumb.title }}
          </RouterLink>
          <span
            v-else
            class="text-sm font-medium text-gray-900"
            :aria-current="index === breadcrumbs.length - 1 ? 'page' : undefined"
          >
            {{ breadcrumb.title }}
          </span>
        </div>
      </li>
    </ol>
  </nav>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import { Home, ChevronRight } from 'lucide-vue-next'

interface Breadcrumb {
  title: string
  to?: { name: string } | string
}

const route = useRoute()

const breadcrumbs = computed<Breadcrumb[]>(() => {
  const routeName = route.name as string
  const params = route.params

  switch (routeName) {
    case 'admin-dashboard':
      return []

    case 'admin-bookings':
      return [{ title: 'Bookinger' }]

    case 'admin-booking-details':
      return [
        { title: 'Bookinger', to: { name: 'admin-bookings' } },
        { title: `Booking #${params.id}` }
      ]

    case 'admin-services':
      return [{ title: 'Ydelser' }]

    case 'admin-availability':
      return [{ title: 'Tilgængelighed' }]

    case 'admin-customers':
      return [{ title: 'Kunder' }]

    case 'admin-customer-details':
      return [
        { title: 'Kunder', to: { name: 'admin-customers' } },
        { title: 'Kunde Profil' }
      ]

    case 'admin-locations':
      return [{ title: 'Lokationer' }]

    case 'admin-reports':
      return [{ title: 'Rapporter' }]

    case 'admin-settings':
      return [{ title: 'Indstillinger' }]

    default:
      return [{ title: 'Ukendt side' }]
  }
})
</script>