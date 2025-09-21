export interface Service {
  id: number
  name: string
  description: string
  duration: number // in minutes
  price: number // in øre (Danish currency)
  price_formatted: string
  duration_formatted: string
  is_active: boolean
  category?: string
  image_url?: string
}

export interface Location {
  id: number
  name: string
  address: string
  city: string
  postal_code: string
  phone?: string
  email?: string
  description?: string
  is_active: boolean
  coordinates?: {
    lat: number
    lng: number
  }
}

export interface TimeSlot {
  start_time: string // ISO 8601 format
  end_time: string
  is_available: boolean
  is_blocked: boolean
  duration: number
  staff_id?: number
  staff_name?: string
}

export interface AvailabilityData {
  date: string // YYYY-MM-DD format
  slots: TimeSlot[]
  is_blocked: boolean
  block_reason?: string
}

export interface Customer {
  first_name: string
  last_name: string
  email: string
  phone: string
  notes?: string
  gdpr_consent: boolean
  marketing_consent?: boolean
}

export interface BookingData {
  service_id: number
  location_id?: number
  date: string // YYYY-MM-DD
  time: string // HH:mm format
  customer: Customer
  notes?: string
  estimated_end_time?: string
  total_price: number
}

export interface Booking {
  id: string
  uuid: string
  service: Service
  location?: Location
  customer: Customer
  scheduled_at: string // ISO 8601
  estimated_end_at: string
  status: BookingStatus
  total_price: number
  notes?: string
  created_at: string
  updated_at: string
  cancellation_token?: string
  reschedule_token?: string
  staff_member?: {
    id: number
    name: string
  }
}

export type BookingStatus =
  | 'confirmed'
  | 'pending'
  | 'cancelled'
  | 'completed'
  | 'no_show'
  | 'rescheduled'

export interface BookingStep {
  key: string
  title: string
  description: string
  is_completed: boolean
  is_active: boolean
  is_optional: boolean
}

export interface TenantConfig {
  name: string
  domain: string
  logo_url?: string
  primary_color?: string
  secondary_color?: string
  contact_email: string
  contact_phone?: string
  address?: string
  business_hours: BusinessHours
  booking_settings: BookingSettings
  branding: BrandingConfig
}

export interface BusinessHours {
  [key: string]: {
    is_open: boolean
    open_time?: string // HH:mm
    close_time?: string // HH:mm
    break_start?: string
    break_end?: string
  }
}

export interface BookingSettings {
  advance_booking_days: number
  cancellation_window_hours: number
  reschedule_window_hours: number
  require_phone: boolean
  allow_notes: boolean
  max_note_length: number
  gdpr_policy_url: string
  terms_url?: string
  booking_confirmation_enabled: boolean
  reminder_enabled: boolean
  reminder_hours_before: number[]
}

export interface BrandingConfig {
  primary_color: string
  secondary_color: string
  logo_url?: string
  favicon_url?: string
  custom_css?: string
  font_family?: string
}

export interface ApiResponse<T> {
  success: boolean
  data?: T
  message?: string
  errors?: Record<string, string[]>
  meta?: {
    current_page?: number
    last_page?: number
    per_page?: number
    total?: number
  }
}

export interface ValidationError {
  field: string
  message: string
}

export interface BookingError {
  type: 'validation' | 'conflict' | 'availability' | 'system'
  message: string
  field?: string
  details?: any
}

// Form state types
export interface ServiceSelectionState {
  selected_service: Service | null
  services: Service[]
  loading: boolean
  error: string | null
}

export interface LocationSelectionState {
  selected_location: Location | null
  locations: Location[]
  loading: boolean
  error: string | null
}

export interface DateTimeSelectionState {
  selected_date: string | null
  selected_time: string | null
  selected_slot: TimeSlot | null
  availability: Record<string, AvailabilityData>
  loading_availability: boolean
  current_month: Date
  error: string | null
}

export interface CustomerFormState {
  customer: Partial<Customer>
  validation_errors: Record<string, string>
  is_valid: boolean
  gdpr_consent: boolean
  marketing_consent: boolean
}

export interface BookingState {
  current_step: number
  steps: BookingStep[]
  service_selection: ServiceSelectionState
  location_selection: LocationSelectionState
  datetime_selection: DateTimeSelectionState
  customer_form: CustomerFormState
  booking_data: Partial<BookingData>
  final_booking: Booking | null
  is_submitting: boolean
  submission_error: BookingError | null
  tenant_config: TenantConfig | null
}

// Calendar types
export interface CalendarDay {
  date: Date
  day_number: number
  is_current_month: boolean
  is_today: boolean
  is_selected: boolean
  is_available: boolean
  is_disabled: boolean
  has_availability?: boolean
}

export interface CalendarWeek {
  days: CalendarDay[]
}

export interface CalendarMonth {
  year: number
  month: number
  weeks: CalendarWeek[]
  month_name: string
}