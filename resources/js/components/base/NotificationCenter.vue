<template>
  <Teleport to="body">
    <div
      v-if="notifications.length > 0"
      class="notification-center"
      aria-live="polite"
      aria-label="Beskeder"
    >
      <TransitionGroup
        name="notification"
        tag="div"
        class="notifications-container"
      >
        <div
          v-for="notification in notifications"
          :key="notification.id"
          class="notification"
          :class="getNotificationClasses(notification)"
          role="alert"
          :aria-describedby="`notification-${notification.id}`"
        >
          <div class="notification-content">
            <!-- Icon -->
            <div class="notification-icon">
              <component
                :is="getIconComponent(notification.type)"
                class="w-5 h-5"
                aria-hidden="true"
              />
            </div>

            <!-- Message -->
            <div
              :id="`notification-${notification.id}`"
              class="notification-message"
            >
              <h4
                v-if="notification.title"
                class="notification-title"
              >
                {{ notification.title }}
              </h4>
              <p class="notification-text">
                {{ notification.message }}
              </p>
            </div>

            <!-- Actions -->
            <div
              v-if="notification.actions?.length"
              class="notification-actions"
            >
              <button
                v-for="action in notification.actions"
                :key="action.label"
                type="button"
                class="notification-action"
                @click="handleAction(notification, action)"
              >
                {{ action.label }}
              </button>
            </div>

            <!-- Close button -->
            <button
              v-if="notification.dismissible !== false"
              type="button"
              class="notification-close"
              :aria-label="`Luk besked: ${notification.title || notification.message}`"
              @click="dismissNotification(notification.id)"
            >
              <XMarkIcon class="w-4 h-4" />
            </button>
          </div>

          <!-- Progress bar for auto-dismiss -->
          <div
            v-if="notification.duration && notification.duration > 0"
            class="notification-progress"
          >
            <div
              class="notification-progress-bar"
              :style="{ animationDuration: `${notification.duration}ms` }"
            />
          </div>
        </div>
      </TransitionGroup>
    </div>
  </Teleport>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import {
  CheckCircleIcon,
  ExclamationCircleIcon,
  ExclamationTriangleIcon,
  InformationCircleIcon,
  XMarkIcon
} from '@heroicons/vue/24/outline'
import { useNotificationStore } from '@/stores/notifications'
import type { Notification, NotificationAction } from '@/types/notifications'

const notificationStore = useNotificationStore()

// Computed
const notifications = computed(() => notificationStore.notifications)

// Methods
function getNotificationClasses(notification: Notification) {
  const baseClasses = 'notification'
  const typeClasses = {
    success: 'notification-success',
    error: 'notification-error',
    warning: 'notification-warning',
    info: 'notification-info'
  }

  return `${baseClasses} ${typeClasses[notification.type]}`
}

function getIconComponent(type: Notification['type']) {
  const icons = {
    success: CheckCircleIcon,
    error: ExclamationCircleIcon,
    warning: ExclamationTriangleIcon,
    info: InformationCircleIcon
  }
  return icons[type]
}

function handleAction(notification: Notification, action: NotificationAction) {
  if (action.handler) {
    action.handler()
  }

  if (action.dismissOnClick !== false) {
    dismissNotification(notification.id)
  }
}

function dismissNotification(id: string) {
  notificationStore.removeNotification(id)
}
</script>

<style scoped>
.notification-center {
  @apply fixed top-4 right-4 z-50 pointer-events-none;
}

.notifications-container {
  @apply space-y-3;
}

.notification {
  @apply pointer-events-auto relative bg-white border rounded-lg shadow-medium overflow-hidden max-w-sm w-full;
}

.notification-success {
  @apply border-green-200 bg-green-50;
}

.notification-error {
  @apply border-red-200 bg-red-50;
}

.notification-warning {
  @apply border-yellow-200 bg-yellow-50;
}

.notification-info {
  @apply border-blue-200 bg-blue-50;
}

.notification-content {
  @apply p-4 pr-10 flex gap-3;
}

.notification-icon {
  @apply flex-shrink-0 mt-0.5;
}

.notification-success .notification-icon {
  @apply text-green-600;
}

.notification-error .notification-icon {
  @apply text-red-600;
}

.notification-warning .notification-icon {
  @apply text-yellow-600;
}

.notification-info .notification-icon {
  @apply text-blue-600;
}

.notification-message {
  @apply flex-1 min-w-0;
}

.notification-title {
  @apply font-medium text-sm mb-1;
}

.notification-success .notification-title {
  @apply text-green-900;
}

.notification-error .notification-title {
  @apply text-red-900;
}

.notification-warning .notification-title {
  @apply text-yellow-900;
}

.notification-info .notification-title {
  @apply text-blue-900;
}

.notification-text {
  @apply text-sm;
}

.notification-success .notification-text {
  @apply text-green-800;
}

.notification-error .notification-text {
  @apply text-red-800;
}

.notification-warning .notification-text {
  @apply text-yellow-800;
}

.notification-info .notification-text {
  @apply text-blue-800;
}

.notification-actions {
  @apply mt-3 flex gap-2;
}

.notification-action {
  @apply text-xs font-medium px-2 py-1 rounded transition-colors duration-200;
}

.notification-success .notification-action {
  @apply text-green-700 bg-green-100 hover:bg-green-200;
}

.notification-error .notification-action {
  @apply text-red-700 bg-red-100 hover:bg-red-200;
}

.notification-warning .notification-action {
  @apply text-yellow-700 bg-yellow-100 hover:bg-yellow-200;
}

.notification-info .notification-action {
  @apply text-blue-700 bg-blue-100 hover:bg-blue-200;
}

.notification-close {
  @apply absolute top-3 right-3 p-1 rounded-md transition-colors duration-200;
}

.notification-success .notification-close {
  @apply text-green-400 hover:text-green-600 hover:bg-green-100;
}

.notification-error .notification-close {
  @apply text-red-400 hover:text-red-600 hover:bg-red-100;
}

.notification-warning .notification-close {
  @apply text-yellow-400 hover:text-yellow-600 hover:bg-yellow-100;
}

.notification-info .notification-close {
  @apply text-blue-400 hover:text-blue-600 hover:bg-blue-100;
}

.notification-progress {
  @apply absolute bottom-0 left-0 right-0 h-1 bg-black bg-opacity-10;
}

.notification-progress-bar {
  @apply h-full bg-current opacity-30;
  animation: notification-progress linear forwards;
}

/* Animations */
.notification-enter-active {
  @apply transition-all duration-300 ease-out;
}

.notification-leave-active {
  @apply transition-all duration-300 ease-in;
}

.notification-enter-from {
  @apply transform translate-x-full opacity-0;
}

.notification-leave-to {
  @apply transform translate-x-full opacity-0;
}

.notification-move {
  @apply transition-transform duration-300 ease-out;
}

@keyframes notification-progress {
  from {
    width: 100%;
  }
  to {
    width: 0%;
  }
}

/* Responsive adjustments */
@media (max-width: 640px) {
  .notification-center {
    @apply left-4 right-4 top-4;
  }

  .notification {
    @apply max-w-none;
  }
}

/* High contrast mode */
@media (prefers-contrast: high) {
  .notification {
    @apply border-2;
  }
}

/* Reduced motion */
@media (prefers-reduced-motion: reduce) {
  .notification-enter-active,
  .notification-leave-active,
  .notification-move {
    transition: none;
  }

  .notification-progress-bar {
    animation: none;
  }
}

/* Print styles */
@media print {
  .notification-center {
    @apply hidden;
  }
}
</style>