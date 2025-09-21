import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import { useRouter } from 'vue-router'
import axios from 'axios'

export interface User {
  id: number
  name: string
  email: string
  role: 'admin' | 'staff'
  tenant_id: number
  tenant: {
    id: number
    name: string
    slug: string
    settings: Record<string, any>
  }
  permissions: string[]
  two_factor_enabled: boolean
  email_verified_at: string | null
  created_at: string
  updated_at: string
}

export interface LoginCredentials {
  email: string
  password: string
  two_factor_code?: string
  remember?: boolean
}

export interface RegistrationData {
  name: string
  email: string
  password: string
  password_confirmation: string
  tenant_name: string
  terms_accepted: boolean
}

export const useAuthStore = defineStore('auth', () => {
  const router = useRouter()

  // State
  const user = ref<User | null>(null)
  const token = ref<string | null>(localStorage.getItem('auth_token'))
  const loading = ref(false)
  const error = ref<string | null>(null)
  const requiresTwoFactor = ref(false)
  const twoFactorToken = ref<string | null>(null)

  // Computed
  const isAuthenticated = computed(() => !!user.value && !!token.value)
  const isAdmin = computed(() => user.value?.role === 'admin')
  const hasPermission = computed(() => (permission: string) => {
    return user.value?.permissions?.includes(permission) || false
  })

  // Actions
  async function login(credentials: LoginCredentials) {
    loading.value = true
    error.value = null

    try {
      const response = await axios.post('/api/auth/login', credentials)

      if (response.data.requires_two_factor) {
        requiresTwoFactor.value = true
        twoFactorToken.value = response.data.two_factor_token
        return { requires_two_factor: true }
      }

      await handleSuccessfulLogin(response.data)
      return { success: true }
    } catch (err: any) {
      error.value = err.response?.data?.message || 'Login fejlede'
      throw err
    } finally {
      loading.value = false
    }
  }

  async function verifyTwoFactor(code: string) {
    loading.value = true
    error.value = null

    try {
      const response = await axios.post('/api/auth/two-factor-challenge', {
        two_factor_token: twoFactorToken.value,
        code
      })

      await handleSuccessfulLogin(response.data)
      return { success: true }
    } catch (err: any) {
      error.value = err.response?.data?.message || 'Ugyldig kode'
      throw err
    } finally {
      loading.value = false
    }
  }

  async function register(data: RegistrationData) {
    loading.value = true
    error.value = null

    try {
      const response = await axios.post('/api/auth/register', data)
      await handleSuccessfulLogin(response.data)
      return { success: true }
    } catch (err: any) {
      error.value = err.response?.data?.message || 'Registrering fejlede'
      throw err
    } finally {
      loading.value = false
    }
  }

  async function logout() {
    loading.value = true

    try {
      if (token.value) {
        await axios.post('/api/auth/logout')
      }
    } catch (err) {
      // Ignore logout errors
    } finally {
      clearAuth()
      router.push({ name: 'login' })
      loading.value = false
    }
  }

  async function refreshUser() {
    if (!token.value) return

    try {
      const response = await axios.get('/api/auth/user')
      user.value = response.data
    } catch (err) {
      // Token likely expired
      clearAuth()
      router.push({ name: 'login' })
    }
  }

  async function updateProfile(data: Partial<User>) {
    loading.value = true
    error.value = null

    try {
      const response = await axios.put('/api/auth/profile', data)
      user.value = response.data
      return { success: true }
    } catch (err: any) {
      error.value = err.response?.data?.message || 'Opdatering fejlede'
      throw err
    } finally {
      loading.value = false
    }
  }

  async function changePassword(data: { current_password: string; password: string; password_confirmation: string }) {
    loading.value = true
    error.value = null

    try {
      await axios.put('/api/auth/password', data)
      return { success: true }
    } catch (err: any) {
      error.value = err.response?.data?.message || 'Adgangskode ændring fejlede'
      throw err
    } finally {
      loading.value = false
    }
  }

  async function enableTwoFactor() {
    loading.value = true
    error.value = null

    try {
      const response = await axios.post('/api/auth/two-factor-authentication')
      return response.data
    } catch (err: any) {
      error.value = err.response?.data?.message || 'To-faktor aktivering fejlede'
      throw err
    } finally {
      loading.value = false
    }
  }

  async function confirmTwoFactor(code: string) {
    loading.value = true
    error.value = null

    try {
      const response = await axios.post('/api/auth/confirmed-two-factor-authentication', { code })
      if (user.value) {
        user.value.two_factor_enabled = true
      }
      return response.data
    } catch (err: any) {
      error.value = err.response?.data?.message || 'To-faktor bekræftelse fejlede'
      throw err
    } finally {
      loading.value = false
    }
  }

  async function disableTwoFactor() {
    loading.value = true
    error.value = null

    try {
      await axios.delete('/api/auth/two-factor-authentication')
      if (user.value) {
        user.value.two_factor_enabled = false
      }
      return { success: true }
    } catch (err: any) {
      error.value = err.response?.data?.message || 'To-faktor deaktivering fejlede'
      throw err
    } finally {
      loading.value = false
    }
  }

  // Helper functions
  function handleSuccessfulLogin(data: any) {
    user.value = data.user
    token.value = data.token
    localStorage.setItem('auth_token', data.token)

    // Set default authorization header
    axios.defaults.headers.common['Authorization'] = `Bearer ${data.token}`

    // Clear 2FA state
    requiresTwoFactor.value = false
    twoFactorToken.value = null

    // Redirect to admin dashboard
    router.push({ name: 'admin-dashboard' })
  }

  function clearAuth() {
    user.value = null
    token.value = null
    localStorage.removeItem('auth_token')
    delete axios.defaults.headers.common['Authorization']
    requiresTwoFactor.value = false
    twoFactorToken.value = null
  }

  function clearError() {
    error.value = null
  }

  // Initialize auth state
  function init() {
    if (token.value) {
      axios.defaults.headers.common['Authorization'] = `Bearer ${token.value}`
      refreshUser()
    }
  }

  return {
    // State
    user,
    token,
    loading,
    error,
    requiresTwoFactor,
    twoFactorToken,

    // Computed
    isAuthenticated,
    isAdmin,
    hasPermission,

    // Actions
    login,
    verifyTwoFactor,
    register,
    logout,
    refreshUser,
    updateProfile,
    changePassword,
    enableTwoFactor,
    confirmTwoFactor,
    disableTwoFactor,
    clearError,
    init
  }
})