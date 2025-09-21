<template>
  <header class="bg-white shadow-sm border-b border-gray-200">
    <div class="flex items-center justify-between h-16 px-6">
      <!-- Mobile menu button -->
      <button
        @click="$emit('toggleSidebar')"
        class="p-2 rounded-md text-gray-400 hover:text-gray-500 hover:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-blue-500 lg:hidden"
      >
        <span class="sr-only">Åbn sidebar</span>
        <Menu class="w-6 h-6" />
      </button>

      <!-- Search bar -->
      <div class="hidden md:block flex-1 max-w-lg mx-4">
        <div class="relative">
          <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
            <Search class="h-5 w-5 text-gray-400" />
          </div>
          <input
            v-model="searchQuery"
            type="text"
            placeholder="Søg bookinger, kunder..."
            class="block w-full pl-10 pr-3 py-2 border border-gray-300 rounded-md leading-5 bg-white placeholder-gray-500 focus:outline-none focus:placeholder-gray-400 focus:ring-1 focus:ring-blue-500 focus:border-blue-500"
            @keyup.enter="performSearch"
          />
        </div>
      </div>

      <!-- Right side -->
      <div class="flex items-center space-x-4">
        <!-- Notifications -->
        <div class="relative">
          <button
            @click="showNotifications = !showNotifications"
            class="p-2 text-gray-400 hover:text-gray-500 focus:outline-none focus:text-gray-500"
          >
            <span class="sr-only">Se notifikationer</span>
            <Bell class="w-6 h-6" />
            <span
              v-if="unreadNotifications > 0"
              class="absolute top-0 right-0 block h-2 w-2 rounded-full bg-red-400 ring-2 ring-white"
            ></span>
          </button>

          <!-- Notifications dropdown -->
          <Transition
            enter-active-class="transition ease-out duration-100"
            enter-from-class="transform opacity-0 scale-95"
            enter-to-class="transform opacity-100 scale-100"
            leave-active-class="transition ease-in duration-75"
            leave-from-class="transform opacity-100 scale-100"
            leave-to-class="transform opacity-0 scale-95"
          >
            <div
              v-if="showNotifications"
              class="absolute right-0 mt-2 w-80 bg-white rounded-md shadow-lg py-1 z-50"
            >
              <div class="px-4 py-2 text-sm text-gray-700 border-b border-gray-200">
                <h3 class="font-medium">Notifikationer</h3>
              </div>
              <div v-if="notifications.length === 0" class="px-4 py-3 text-sm text-gray-500">
                Ingen nye notifikationer
              </div>
              <div v-else class="max-h-64 overflow-y-auto">
                <div
                  v-for="notification in notifications"
                  :key="notification.id"
                  class="px-4 py-3 hover:bg-gray-50 cursor-pointer border-b border-gray-100 last:border-b-0"
                  @click="markAsRead(notification.id)"
                >
                  <div class="flex items-start">
                    <div class="flex-shrink-0">
                      <div class="w-2 h-2 bg-blue-500 rounded-full mt-2" v-if="!notification.read"></div>
                    </div>
                    <div class="ml-3 flex-1">
                      <p class="text-sm font-medium text-gray-900">{{ notification.title }}</p>
                      <p class="text-sm text-gray-500">{{ notification.message }}</p>
                      <p class="text-xs text-gray-400 mt-1">{{ formatRelativeTime(notification.created_at) }}</p>
                    </div>
                  </div>
                </div>
              </div>
              <div class="px-4 py-2 border-t border-gray-200">
                <button
                  @click="markAllAsRead"
                  class="text-sm text-blue-600 hover:text-blue-500"
                >
                  Marker alle som læst
                </button>
              </div>
            </div>
          </Transition>
        </div>

        <!-- Quick actions -->
        <div class="relative">
          <button
            @click="showQuickActions = !showQuickActions"
            class="p-2 text-gray-400 hover:text-gray-500 focus:outline-none focus:text-gray-500"
          >
            <span class="sr-only">Hurtige handlinger</span>
            <Plus class="w-6 h-6" />
          </button>

          <!-- Quick actions dropdown -->
          <Transition
            enter-active-class="transition ease-out duration-100"
            enter-from-class="transform opacity-0 scale-95"
            enter-to-class="transform opacity-100 scale-100"
            leave-active-class="transition ease-in duration-75"
            leave-from-class="transform opacity-100 scale-100"
            leave-to-class="transform opacity-0 scale-95"
          >
            <div
              v-if="showQuickActions"
              class="absolute right-0 mt-2 w-56 bg-white rounded-md shadow-lg py-1 z-50"
            >
              <RouterLink
                :to="{ name: 'admin-bookings' }"
                class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100"
                @click="showQuickActions = false"
              >
                <Calendar class="w-4 h-4 inline mr-2" />
                Ny booking
              </RouterLink>
              <RouterLink
                :to="{ name: 'admin-services' }"
                class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100"
                @click="showQuickActions = false"
              >
                <Scissors class="w-4 h-4 inline mr-2" />
                Ny ydelse
              </RouterLink>
              <RouterLink
                :to="{ name: 'admin-customers' }"
                class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100"
                @click="showQuickActions = false"
              >
                <Users class="w-4 h-4 inline mr-2" />
                Ny kunde
              </RouterLink>
            </div>
          </Transition>
        </div>

        <!-- User menu -->
        <div class="relative">
          <button
            @click="showUserMenu = !showUserMenu"
            class="flex items-center max-w-xs bg-white rounded-full focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500"
          >
            <span class="sr-only">Åbn brugermenu</span>
            <div class="w-8 h-8 bg-blue-600 rounded-full flex items-center justify-center">
              <span class="text-sm font-medium text-white">
                {{ authStore.user?.name?.charAt(0).toUpperCase() }}
              </span>
            </div>
          </button>

          <!-- User dropdown -->
          <Transition
            enter-active-class="transition ease-out duration-100"
            enter-from-class="transform opacity-0 scale-95"
            enter-to-class="transform opacity-100 scale-100"
            leave-active-class="transition ease-in duration-75"
            leave-from-class="transform opacity-100 scale-100"
            leave-to-class="transform opacity-0 scale-95"
          >
            <div
              v-if="showUserMenu"
              class="absolute right-0 mt-2 w-48 bg-white rounded-md shadow-lg py-1 z-50"
            >
              <div class="px-4 py-2 text-sm text-gray-700 border-b border-gray-200">
                <p class="font-medium">{{ authStore.user?.name }}</p>
                <p class="text-gray-500">{{ authStore.user?.email }}</p>
              </div>
              <RouterLink
                :to="{ name: 'admin-settings' }"
                class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100"
                @click="showUserMenu = false"
              >
                <User class="w-4 h-4 inline mr-2" />
                Profil
              </RouterLink>
              <RouterLink
                :to="{ name: 'admin-settings' }"
                class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100"
                @click="showUserMenu = false"
              >
                <Settings class="w-4 h-4 inline mr-2" />
                Indstillinger
              </RouterLink>
              <div class="border-t border-gray-200"></div>
              <button
                @click="logout"
                class="block w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-100"
              >
                <LogOut class="w-4 h-4 inline mr-2" />
                Log ud
              </button>
            </div>
          </Transition>
        </div>
      </div>
    </div>
  </header>
</template>

<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { formatDistanceToNow } from 'date-fns'
import { da } from 'date-fns/locale'
import {
  Menu,
  Search,
  Bell,
  Plus,
  Calendar,
  Scissors,
  Users,
  User,
  Settings,
  LogOut
} from 'lucide-vue-next'

defineEmits<{
  toggleSidebar: []
}>()

const router = useRouter()
const authStore = useAuthStore()

// State
const searchQuery = ref('')
const showNotifications = ref(false)
const showQuickActions = ref(false)
const showUserMenu = ref(false)
const notifications = ref<any[]>([])

// Mock notifications for now
const mockNotifications = [
  {
    id: 1,
    title: 'Ny booking',
    message: 'Maria Hansen har booket klipning i morgen kl. 10:00',
    created_at: new Date(Date.now() - 30000),
    read: false
  },
  {
    id: 2,
    title: 'Aflyst booking',
    message: 'Lars Petersen har aflyst sin booking i dag',
    created_at: new Date(Date.now() - 3600000),
    read: false
  }
]

// Computed
const unreadNotifications = computed(() =>
  notifications.value.filter(n => !n.read).length
)

// Methods
function performSearch() {
  if (searchQuery.value.trim()) {
    router.push({
      name: 'admin-bookings',
      query: { search: searchQuery.value.trim() }
    })
  }
}

function formatRelativeTime(date: Date) {
  return formatDistanceToNow(date, { addSuffix: true, locale: da })
}

function markAsRead(notificationId: number) {
  const notification = notifications.value.find(n => n.id === notificationId)
  if (notification) {
    notification.read = true
  }
}

function markAllAsRead() {
  notifications.value.forEach(n => n.read = true)
  showNotifications.value = false
}

async function logout() {
  showUserMenu.value = false
  await authStore.logout()
}

// Close dropdowns when clicking outside
function handleClickOutside(event: Event) {
  const target = event.target as Element

  if (!target.closest('[data-dropdown]')) {
    showNotifications.value = false
    showQuickActions.value = false
    showUserMenu.value = false
  }
}

onMounted(() => {
  notifications.value = mockNotifications
  document.addEventListener('click', handleClickOutside)
})

onUnmounted(() => {
  document.removeEventListener('click', handleClickOutside)
})
</script>