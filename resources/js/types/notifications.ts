export interface NotificationAction {
  label: string
  handler?: () => void
  dismissOnClick?: boolean
}

export interface Notification {
  id: string
  type: 'success' | 'error' | 'warning' | 'info'
  title?: string
  message: string
  duration?: number // in milliseconds, 0 for persistent
  dismissible?: boolean
  actions?: NotificationAction[]
  createdAt: Date
}

export interface CreateNotificationOptions {
  type?: Notification['type']
  title?: string
  duration?: number
  dismissible?: boolean
  actions?: NotificationAction[]
}

export type NotificationStore = {
  notifications: Notification[]
  maxNotifications: number
  defaultDuration: number
}