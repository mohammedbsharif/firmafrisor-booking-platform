<template>
  <div class="min-h-screen flex items-center justify-center bg-gray-50 py-12 px-4 sm:px-6 lg:px-8">
    <div class="max-w-md w-full space-y-8">
      <div>
        <div class="mx-auto h-12 w-12 flex items-center justify-center rounded-full bg-blue-600">
          <Scissors class="h-6 w-6 text-white" />
        </div>
        <h2 class="mt-6 text-center text-3xl font-extrabold text-gray-900">
          Log ind til din konto
        </h2>
        <p class="mt-2 text-center text-sm text-gray-600">
          Administrer din Firmafrisør virksomhed
        </p>
      </div>

      <!-- Error message -->
      <div v-if="authStore.error" class="rounded-md bg-red-50 p-4">
        <div class="flex">
          <div class="flex-shrink-0">
            <AlertTriangle class="h-5 w-5 text-red-400" />
          </div>
          <div class="ml-3">
            <h3 class="text-sm font-medium text-red-800">
              Login fejlede
            </h3>
            <div class="mt-2 text-sm text-red-700">
              {{ authStore.error }}
            </div>
          </div>
          <div class="ml-auto pl-3">
            <div class="-mx-1.5 -my-1.5">
              <button
                @click="authStore.clearError"
                class="inline-flex rounded-md bg-red-50 p-1.5 text-red-500 hover:bg-red-100"
              >
                <X class="h-5 w-5" />
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- Two-factor authentication form -->
      <form v-if="authStore.requiresTwoFactor" @submit.prevent="submitTwoFactor" class="mt-8 space-y-6">
        <div>
          <h3 class="text-lg font-medium text-gray-900 mb-4">
            To-faktor autentifikation
          </h3>
          <p class="text-sm text-gray-600 mb-6">
            Indtast den 6-cifrede kode fra din autentifikator app.
          </p>

          <div>
            <label for="two-factor-code" class="sr-only">To-faktor kode</label>
            <input
              id="two-factor-code"
              v-model="twoFactorCode"
              type="text"
              maxlength="6"
              pattern="[0-9]{6}"
              required
              class="appearance-none relative block w-full px-3 py-2 border border-gray-300 placeholder-gray-500 text-gray-900 rounded-md focus:outline-none focus:ring-blue-500 focus:border-blue-500 focus:z-10 sm:text-sm text-center text-2xl tracking-widest"
              placeholder="000000"
              :disabled="authStore.loading"
            />
          </div>
        </div>

        <div>
          <button
            type="submit"
            :disabled="authStore.loading || twoFactorCode.length !== 6"
            class="group relative w-full flex justify-center py-2 px-4 border border-transparent text-sm font-medium rounded-md text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 disabled:opacity-50 disabled:cursor-not-allowed"
          >
            <span v-if="authStore.loading" class="absolute left-0 inset-y-0 flex items-center pl-3">
              <div class="animate-spin rounded-full h-5 w-5 border-b-2 border-white"></div>
            </span>
            {{ authStore.loading ? 'Verificerer...' : 'Verificer kode' }}
          </button>
        </div>

        <div class="text-center">
          <button
            @click="backToLogin"
            type="button"
            class="text-sm text-blue-600 hover:text-blue-500"
          >
            Tilbage til login
          </button>
        </div>
      </form>

      <!-- Login form -->
      <form v-else @submit.prevent="submitLogin" class="mt-8 space-y-6">
        <input type="hidden" name="remember" :value="form.remember" />
        <div class="rounded-md shadow-sm -space-y-px">
          <div>
            <label for="email-address" class="sr-only">Email adresse</label>
            <input
              id="email-address"
              v-model="form.email"
              name="email"
              type="email"
              autocomplete="email"
              required
              class="appearance-none rounded-none relative block w-full px-3 py-2 border border-gray-300 placeholder-gray-500 text-gray-900 rounded-t-md focus:outline-none focus:ring-blue-500 focus:border-blue-500 focus:z-10 sm:text-sm"
              placeholder="Email adresse"
              :disabled="authStore.loading"
            />
          </div>
          <div>
            <label for="password" class="sr-only">Adgangskode</label>
            <input
              id="password"
              v-model="form.password"
              name="password"
              type="password"
              autocomplete="current-password"
              required
              class="appearance-none rounded-none relative block w-full px-3 py-2 border border-gray-300 placeholder-gray-500 text-gray-900 rounded-b-md focus:outline-none focus:ring-blue-500 focus:border-blue-500 focus:z-10 sm:text-sm"
              placeholder="Adgangskode"
              :disabled="authStore.loading"
            />
          </div>
        </div>

        <div class="flex items-center justify-between">
          <div class="flex items-center">
            <input
              id="remember-me"
              v-model="form.remember"
              name="remember-me"
              type="checkbox"
              class="h-4 w-4 text-blue-600 focus:ring-blue-500 border-gray-300 rounded"
            />
            <label for="remember-me" class="ml-2 block text-sm text-gray-900">
              Husk mig
            </label>
          </div>

          <div class="text-sm">
            <a href="#" class="font-medium text-blue-600 hover:text-blue-500">
              Glemt din adgangskode?
            </a>
          </div>
        </div>

        <div>
          <button
            type="submit"
            :disabled="authStore.loading || !form.email || !form.password"
            class="group relative w-full flex justify-center py-2 px-4 border border-transparent text-sm font-medium rounded-md text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 disabled:opacity-50 disabled:cursor-not-allowed"
          >
            <span v-if="authStore.loading" class="absolute left-0 inset-y-0 flex items-center pl-3">
              <div class="animate-spin rounded-full h-5 w-5 border-b-2 border-white"></div>
            </span>
            <span v-if="!authStore.loading" class="absolute left-0 inset-y-0 flex items-center pl-3">
              <Lock class="h-5 w-5 text-blue-500 group-hover:text-blue-400" />
            </span>
            {{ authStore.loading ? 'Logger ind...' : 'Log ind' }}
          </button>
        </div>

        <div class="text-center">
          <p class="text-sm text-gray-600">
            Har du ikke en konto?
            <a href="#" class="font-medium text-blue-600 hover:text-blue-500">
              Kontakt os for at komme i gang
            </a>
          </p>
        </div>
      </form>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { Scissors, Lock, AlertTriangle, X } from 'lucide-vue-next'

const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()

// Form state
const form = ref({
  email: '',
  password: '',
  remember: false
})

const twoFactorCode = ref('')

// Methods
async function submitLogin() {
  try {
    const result = await authStore.login(form.value)

    if (result.requires_two_factor) {
      // Two-factor challenge required
      return
    }

    // Redirect to intended page or dashboard
    const redirectTo = route.query.redirect as string || '/admin'
    router.push(redirectTo)
  } catch (error) {
    // Error is handled by the store
    console.error('Login error:', error)
  }
}

async function submitTwoFactor() {
  try {
    await authStore.verifyTwoFactor(twoFactorCode.value)

    // Redirect to intended page or dashboard
    const redirectTo = route.query.redirect as string || '/admin'
    router.push(redirectTo)
  } catch (error) {
    // Error is handled by the store
    console.error('Two-factor verification error:', error)
    twoFactorCode.value = ''
  }
}

function backToLogin() {
  authStore.requiresTwoFactor = false
  authStore.twoFactorToken = null
  authStore.clearError()
  twoFactorCode.value = ''
}

onMounted(() => {
  // Clear any existing errors
  authStore.clearError()

  // Redirect if already authenticated
  if (authStore.isAuthenticated) {
    const redirectTo = route.query.redirect as string || '/admin'
    router.push(redirectTo)
  }
})
</script>