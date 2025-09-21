<template>
  <div class="fixed inset-0 z-50 overflow-y-auto">
    <div class="flex items-center justify-center min-h-screen p-4">
      <div class="fixed inset-0 bg-gray-500 bg-opacity-75" @click="$emit('close')"></div>
      <div class="bg-white rounded-lg p-6 max-w-lg w-full relative">
        <h3 class="text-lg font-medium text-gray-900 mb-4">Flyt Valgte Bookinger</h3>
        <p class="text-gray-600">Denne funktion er under udvikling.</p>
        <div class="mt-4">
          <button
            @click="$emit('close')"
            class="px-4 py-2 bg-gray-300 text-gray-700 rounded-md hover:bg-gray-400"
          >
            Luk
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
interface Props {
  bookingIds: number[]
}

defineProps<Props>()

defineEmits<{
  close: []
  rescheduled: []
}>()
</script>