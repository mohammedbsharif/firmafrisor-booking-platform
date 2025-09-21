import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { format, addDays, startOfMonth, endOfMonth } from 'date-fns'
import { da } from 'date-fns/locale'
import apiService from '@/services/api'
import type {
  BookingState,
  BookingStep,
  Service,
  Location,
  TimeSlot,
  AvailabilityData,
  Customer,
  BookingData,
  Booking,
  TenantConfig,
  BookingError
} from '@/types/booking'

export const useBookingStore = defineStore('booking', () => {
  // State
  const currentStep = ref(0)
  const tenantConfig = ref<TenantConfig | null>(null)

  // Service selection
  const services = ref<Service[]>([])
  const selectedService = ref<Service | null>(null)
  const servicesLoading = ref(false)
  const servicesError = ref<string | null>(null)

  // Location selection
  const locations = ref<Location[]>([])
  const selectedLocation = ref<Location | null>(null)
  const locationsLoading = ref(false)
  const locationsError = ref<string | null>(null)

  // Date & time selection
  const selectedDate = ref<string | null>(null)
  const selectedTime = ref<string | null>(null)
  const selectedSlot = ref<TimeSlot | null>(null)
  const availability = ref<Record<string, AvailabilityData>>({})
  const availabilityLoading = ref(false)
  const availabilityError = ref<string | null>(null)
  const currentMonth = ref(new Date())

  // Customer form
  const customer = ref<Partial<Customer>>({
    first_name: '',
    last_name: '',
    email: '',
    phone: '',
    notes: '',
    gdpr_consent: false,
    marketing_consent: false
  })
  const customerValidationErrors = ref<Record<string, string>>({})
  const gdprConsent = ref(false)
  const marketingConsent = ref(false)

  // Booking submission
  const finalBooking = ref<Booking | null>(null)
  const isSubmitting = ref(false)
  const submissionError = ref<BookingError | null>(null)

  // Steps configuration
  const steps = computed<BookingStep[]>(() => [
    {
      key: 'service',
      title: 'Vælg service',
      description: 'Vælg den ønskede behandling',
      is_completed: !!selectedService.value,
      is_active: currentStep.value === 0,
      is_optional: false
    },
    {
      key: 'location',
      title: 'Vælg lokation',
      description: 'Vælg hvor behandlingen skal foregå',
      is_completed: !requiresLocation.value || !!selectedLocation.value,
      is_active: currentStep.value === 1,
      is_optional: !requiresLocation.value
    },
    {
      key: 'datetime',
      title: 'Vælg tid',
      description: 'Vælg dato og tidspunkt',
      is_completed: !!selectedDate.value && !!selectedTime.value,
      is_active: currentStep.value === 2,
      is_optional: false
    },
    {
      key: 'customer',
      title: 'Dine oplysninger',
      description: 'Indtast kontaktoplysninger',
      is_completed: isCustomerFormValid.value,
      is_active: currentStep.value === 3,
      is_optional: false
    },
    {
      key: 'summary',
      title: 'Bekræft booking',
      description: 'Gennemgå og bekræft din booking',
      is_completed: !!finalBooking.value,
      is_active: currentStep.value === 4,
      is_optional: false
    }
  ])

  // Computed properties
  const requiresLocation = computed(() => {
    return locations.value.length > 1
  })

  const canProceedToNextStep = computed(() => {
    const step = steps.value[currentStep.value]
    if (!step) return false

    return step.is_completed || step.is_optional
  })

  const isCustomerFormValid = computed(() => {
    const hasRequiredFields = !!(
      customer.value.first_name?.trim() &&
      customer.value.last_name?.trim() &&
      customer.value.email?.trim() &&
      customer.value.phone?.trim()
    )

    const hasNoValidationErrors = Object.keys(customerValidationErrors.value).length === 0
    const hasGdprConsent = gdprConsent.value

    return hasRequiredFields && hasNoValidationErrors && hasGdprConsent
  })

  const bookingData = computed<Partial<BookingData>>(() => ({
    service_id: selectedService.value?.id,
    location_id: selectedLocation.value?.id,
    date: selectedDate.value || undefined,
    time: selectedTime.value || undefined,
    customer: customer.value as Customer,
    notes: customer.value.notes,
    total_price: selectedService.value?.price || 0
  }))

  const totalSteps = computed(() => {
    return steps.value.filter(step => !step.is_optional).length
  })

  const completedSteps = computed(() => {
    return steps.value.filter(step => step.is_completed && !step.is_optional).length
  })

  const progressPercentage = computed(() => {
    return Math.round((completedSteps.value / totalSteps.value) * 100)
  })

  // Actions
  async function initializeBookingFlow() {
    try {
      await loadTenantConfig()
      await loadServices()
      await loadLocations()
    } catch (error) {
      console.error('Failed to initialize booking flow:', error)
    }
  }

  async function loadTenantConfig() {
    try {
      tenantConfig.value = await apiService.getTenantConfig()
    } catch (error) {
      console.error('Failed to load tenant config:', error)
      throw error
    }
  }

  async function loadServices() {
    servicesLoading.value = true
    servicesError.value = null

    try {
      services.value = await apiService.getServices()
    } catch (error: any) {
      servicesError.value = error.message || 'Failed to load services'
      throw error
    } finally {
      servicesLoading.value = false
    }
  }

  async function loadLocations() {
    locationsLoading.value = true
    locationsError.value = null

    try {
      locations.value = await apiService.getLocations()

      // Auto-select location if only one is available
      if (locations.value.length === 1) {
        selectedLocation.value = locations.value[0]
      }
    } catch (error: any) {
      locationsError.value = error.message || 'Failed to load locations'
      throw error
    } finally {
      locationsLoading.value = false
    }
  }

  function selectService(service: Service) {
    selectedService.value = service

    // Reset downstream selections
    selectedDate.value = null
    selectedTime.value = null
    selectedSlot.value = null
    availability.value = {}
  }

  function selectLocation(location: Location) {
    selectedLocation.value = location

    // Reset availability data
    selectedDate.value = null
    selectedTime.value = null
    selectedSlot.value = null
    availability.value = {}
  }

  async function loadAvailabilityForMonth(month: Date) {
    if (!selectedService.value) return

    availabilityLoading.value = true
    availabilityError.value = null

    try {
      const startDate = format(startOfMonth(month), 'yyyy-MM-dd')
      const endDate = format(endOfMonth(month), 'yyyy-MM-dd')

      const availabilityData = await apiService.getAvailabilityRange({
        service_id: selectedService.value.id,
        location_id: selectedLocation.value?.id,
        start_date: startDate,
        end_date: endDate
      })

      // Merge with existing availability data
      availability.value = { ...availability.value, ...availabilityData }
    } catch (error: any) {
      availabilityError.value = error.message || 'Failed to load availability'
    } finally {
      availabilityLoading.value = false
    }
  }

  async function loadAvailabilityForDate(date: string) {
    if (!selectedService.value) return

    availabilityLoading.value = true
    availabilityError.value = null

    try {
      const availabilityData = await apiService.getAvailability({
        service_id: selectedService.value.id,
        location_id: selectedLocation.value?.id,
        date
      })

      availability.value[date] = availabilityData
    } catch (error: any) {
      availabilityError.value = error.message || 'Failed to load availability'
    } finally {
      availabilityLoading.value = false
    }
  }

  function selectDate(date: string) {
    selectedDate.value = date
    selectedTime.value = null
    selectedSlot.value = null

    // Load availability for this date if not already loaded
    if (!availability.value[date]) {
      loadAvailabilityForDate(date)
    }
  }

  function selectTimeSlot(slot: TimeSlot) {
    if (!slot.is_available) return

    selectedSlot.value = slot
    selectedTime.value = slot.start_time.split('T')[1]?.substring(0, 5) || ''
  }

  function updateCustomer(updates: Partial<Customer>) {
    customer.value = { ...customer.value, ...updates }

    // Clear related validation errors
    Object.keys(updates).forEach(key => {
      if (customerValidationErrors.value[key]) {
        delete customerValidationErrors.value[key]
      }
    })
  }

  function setCustomerValidationErrors(errors: Record<string, string>) {
    customerValidationErrors.value = errors
  }

  function setGdprConsent(consent: boolean) {
    gdprConsent.value = consent
    if (customer.value) {
      customer.value.gdpr_consent = consent
    }
  }

  function setMarketingConsent(consent: boolean) {
    marketingConsent.value = consent
    if (customer.value) {
      customer.value.marketing_consent = consent
    }
  }

  async function submitBooking(): Promise<Booking> {
    if (!canProceedToNextStep.value) {
      throw new Error('Cannot submit booking with incomplete data')
    }

    isSubmitting.value = true
    submissionError.value = null

    try {
      const booking = await apiService.createBooking(bookingData.value as BookingData)
      finalBooking.value = booking
      return booking
    } catch (error: any) {
      const bookingError: BookingError = {
        type: error.response?.status === 422 ? 'validation' : 'system',
        message: error.message || 'Failed to create booking',
        details: error.response?.data
      }
      submissionError.value = bookingError
      throw bookingError
    } finally {
      isSubmitting.value = false
    }
  }

  function nextStep() {
    if (canProceedToNextStep.value && currentStep.value < steps.value.length - 1) {
      currentStep.value++

      // Skip optional steps that are not applicable
      while (
        currentStep.value < steps.value.length &&
        steps.value[currentStep.value].is_optional &&
        !isStepRequired(currentStep.value)
      ) {
        currentStep.value++
      }
    }
  }

  function previousStep() {
    if (currentStep.value > 0) {
      currentStep.value--

      // Skip optional steps that are not applicable
      while (
        currentStep.value >= 0 &&
        steps.value[currentStep.value].is_optional &&
        !isStepRequired(currentStep.value)
      ) {
        currentStep.value--
      }
    }
  }

  function goToStep(stepIndex: number) {
    if (stepIndex >= 0 && stepIndex < steps.value.length) {
      currentStep.value = stepIndex
    }
  }

  function isStepRequired(stepIndex: number): boolean {
    const step = steps.value[stepIndex]
    if (!step) return false

    // Location step is required only if there are multiple locations
    if (step.key === 'location') {
      return requiresLocation.value
    }

    return !step.is_optional
  }

  function resetBookingFlow() {
    currentStep.value = 0
    selectedService.value = null
    selectedLocation.value = null
    selectedDate.value = null
    selectedTime.value = null
    selectedSlot.value = null
    availability.value = {}
    customer.value = {
      first_name: '',
      last_name: '',
      email: '',
      phone: '',
      notes: '',
      gdpr_consent: false,
      marketing_consent: false
    }
    customerValidationErrors.value = {}
    gdprConsent.value = false
    marketingConsent.value = false
    finalBooking.value = null
    submissionError.value = null
  }

  function getAvailabilityForDate(date: string): AvailabilityData | null {
    return availability.value[date] || null
  }

  function getAvailableTimeSlotsForDate(date: string): TimeSlot[] {
    const dayAvailability = getAvailabilityForDate(date)
    if (!dayAvailability) return []

    return dayAvailability.slots.filter(slot => slot.is_available)
  }

  return {
    // State
    currentStep: readonly(currentStep),
    tenantConfig: readonly(tenantConfig),

    // Service selection
    services: readonly(services),
    selectedService: readonly(selectedService),
    servicesLoading: readonly(servicesLoading),
    servicesError: readonly(servicesError),

    // Location selection
    locations: readonly(locations),
    selectedLocation: readonly(selectedLocation),
    locationsLoading: readonly(locationsLoading),
    locationsError: readonly(locationsError),

    // Date & time selection
    selectedDate: readonly(selectedDate),
    selectedTime: readonly(selectedTime),
    selectedSlot: readonly(selectedSlot),
    availability: readonly(availability),
    availabilityLoading: readonly(availabilityLoading),
    availabilityError: readonly(availabilityError),
    currentMonth: readonly(currentMonth),

    // Customer form
    customer: readonly(customer),
    customerValidationErrors: readonly(customerValidationErrors),
    gdprConsent: readonly(gdprConsent),
    marketingConsent: readonly(marketingConsent),

    // Booking submission
    finalBooking: readonly(finalBooking),
    isSubmitting: readonly(isSubmitting),
    submissionError: readonly(submissionError),

    // Computed
    steps,
    requiresLocation,
    canProceedToNextStep,
    isCustomerFormValid,
    bookingData,
    totalSteps,
    completedSteps,
    progressPercentage,

    // Actions
    initializeBookingFlow,
    loadTenantConfig,
    loadServices,
    loadLocations,
    selectService,
    selectLocation,
    loadAvailabilityForMonth,
    loadAvailabilityForDate,
    selectDate,
    selectTimeSlot,
    updateCustomer,
    setCustomerValidationErrors,
    setGdprConsent,
    setMarketingConsent,
    submitBooking,
    nextStep,
    previousStep,
    goToStep,
    resetBookingFlow,
    getAvailabilityForDate,
    getAvailableTimeSlotsForDate
  }
})