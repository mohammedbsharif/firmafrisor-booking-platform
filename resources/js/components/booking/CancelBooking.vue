<template>
  <div class="min-h-screen flex items-center justify-center bg-gray-50 py-12 px-4 sm:px-6 lg:px-8">
    <div class="max-w-md w-full space-y-8">
      <div class="text-center">
        <h2 class="mt-6 text-3xl font-extrabold text-gray-900">
          Aflys Booking
        </h2>
        <p class="mt-2 text-sm text-gray-600">
          Token: {{ $route.params.token }}
        </p>
      </div>

      <div class="bg-white shadow rounded-lg p-6">
        <p class="text-gray-600">
          Denne side er under udvikling. Her vil kunder kunne aflyse deres bookinger via et sikkert link.
        </p>
      </div>
    </div>
  </div>
</template>