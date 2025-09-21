<template>
  <div class="min-h-screen flex items-center justify-center bg-gray-50 py-12 px-4 sm:px-6 lg:px-8">
    <div class="max-w-md w-full space-y-8 text-center">
      <div>
        <div class="mx-auto h-24 w-24 flex items-center justify-center rounded-full bg-red-100">
          <AlertTriangle class="h-12 w-12 text-red-600" />
        </div>
        <h2 class="mt-6 text-3xl font-extrabold text-gray-900">
          404 - Side ikke fundet
        </h2>
        <p class="mt-2 text-sm text-gray-600">
          Beklager, den side du leder efter eksisterer ikke.
        </p>
      </div>

      <div class="mt-8 space-y-4">
        <RouterLink
          :to="{ name: 'booking' }"
          class="w-full flex justify-center py-2 px-4 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500"
        >
          Gå til booking
        </RouterLink>

        <button
          @click="goBack"
          class="w-full flex justify-center py-2 px-4 border border-gray-300 rounded-md shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500"
        >
          Gå tilbage
        </button>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { useRouter } from 'vue-router'
import { AlertTriangle } from 'lucide-vue-next'

const router = useRouter()

function goBack() {
  router.back()
}
</script>