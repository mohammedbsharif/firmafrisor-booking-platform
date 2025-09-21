import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import type { Notification, CreateNotificationOptions } from '@/types/notifications'

export const useNotificationStore = defineStore('notifications', () => {
  // State
  const notifications = ref<Notification[]>([])
  const maxNotifications = ref(5)
  const defaultDuration = ref(5000) // 5 seconds

  // Computed
  const activeNotifications = computed(() => {
    return notifications.value.slice(0, maxNotifications.value)
  })

  const notificationCount = computed(() => {
    return notifications.value.length
  })

  // Actions
  function generateId(): string {
    return Math.random().toString(36).substr(2, 9)
  }

  function addNotification(
    message: string,
    options: CreateNotificationOptions = {}
  ): string {
    const id = generateId()

    const notification: Notification = {
      id,
      type: options.type || 'info',
      title: options.title,
      message,
      duration: options.duration !== undefined ? options.duration : defaultDuration.value,
      dismissible: options.dismissible !== false,
      actions: options.actions,
      createdAt: new Date()
    }

    // Add to beginning of array
    notifications.value.unshift(notification)

    // Auto-dismiss if duration is set
    if (notification.duration && notification.duration > 0) {
      setTimeout(() => {
        removeNotification(id)
      }, notification.duration)
    }

    // Limit total notifications
    if (notifications.value.length > maxNotifications.value * 2) {
      notifications.value = notifications.value.slice(0, maxNotifications.value * 2)
    }

    return id
  }

  function removeNotification(id: string): void {
    const index = notifications.value.findIndex(n => n.id === id)
    if (index > -1) {
      notifications.value.splice(index, 1)
    }
  }

  function clearAll(): void {
    notifications.value = []
  }

  function clearByType(type: Notification['type']): void {
    notifications.value = notifications.value.filter(n => n.type !== type)
  }

  // Convenience methods
  function success(message: string, options?: Omit<CreateNotificationOptions, 'type'>): string {
    return addNotification(message, { ...options, type: 'success' })
  }

  function error(message: string, options?: Omit<CreateNotificationOptions, 'type'>): string {
    return addNotification(message, {
      ...options,
      type: 'error',
      duration: options?.duration !== undefined ? options.duration : 0 // Errors don't auto-dismiss by default
    })
  }

  function warning(message: string, options?: Omit<CreateNotificationOptions, 'type'>): string {
    return addNotification(message, { ...options, type: 'warning' })
  }

  function info(message: string, options?: Omit<CreateNotificationOptions, 'type'>): string {
    return addNotification(message, { ...options, type: 'info' })
  }

  // Booking-specific convenience methods
  function bookingSuccess(bookingId: string): string {
    return success('Din booking er bekræftet!', {
      title: 'Booking bekræftet',
      duration: 8000,
      actions: [
        {
          label: 'Se detaljer',
          handler: () => {
            // Navigate to booking details
            window.location.href = `/confirmation/${bookingId}`
          }
        }
      ]
    })
  }

  function bookingError(error: string): string {
    return addNotification('Der opstod en fejl under oprettelse af din booking. Prøv venligst igen.', {
      type: 'error',
      title: 'Booking fejlede',
      duration: 0,
      actions: [
        {
          label: 'Prøv igen',
          handler: () => {
            // Retry booking logic would go here
          }
        },
        {
          label: 'Kontakt support',
          handler: () => {
            window.location.href = 'mailto:support@firmafrisor.dk'
          }
        }
      ]
    })
  }

  function validationError(message: string): string {
    return warning(message, {
      title: 'Indtastningsfejl',
      duration: 6000
    })
  }

  function networkError(): string {
    return error('Kunne ikke oprette forbindelse til serveren. Tjek din internetforbindelse og prøv igen.', {
      title: 'Netværksfejl',
      actions: [
        {
          label: 'Prøv igen',
          handler: () => {
            window.location.reload()
          }
        }
      ]
    })
  }

  function maintenanceMode(): string {
    return warning('Systemet er midlertidigt utilgængeligt på grund af vedligeholdelse. Prøv igen senere.', {
      title: 'Vedligeholdelse',
      duration: 0,
      actions: [
        {
          label: 'Opdater side',
          handler: () => {
            window.location.reload()
          }
        }
      ]
    })
  }

  return {
    // State
    notifications: readonly(notifications),
    maxNotifications: readonly(maxNotifications),
    defaultDuration: readonly(defaultDuration),

    // Computed
    activeNotifications,
    notificationCount,

    // Actions
    addNotification,
    removeNotification,
    clearAll,
    clearByType,

    // Convenience methods
    success,
    error,
    warning,
    info,

    // Booking-specific methods
    bookingSuccess,
    bookingError,
    validationError,
    networkError,
    maintenanceMode
  }
})