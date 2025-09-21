import axios, { AxiosInstance, AxiosResponse } from 'axios'
import type {
  Service,
  Location,
  AvailabilityData,
  BookingData,
  Booking,
  TenantConfig,
  ApiResponse,
  TimeSlot
} from '@/types/booking'

class ApiService {
  private client: AxiosInstance
  private tenantDomain: string

  constructor() {
    this.tenantDomain = this.extractTenantFromDomain()

    this.client = axios.create({
      baseURL: '/api',
      timeout: 30000,
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-Tenant': this.tenantDomain
      }
    })

    this.setupInterceptors()
  }

  private extractTenantFromDomain(): string {
    const hostname = window.location.hostname

    // Extract tenant from subdomain (e.g., 'acme' from 'acme.firmafrisor.dk')
    if (hostname.includes('.firmafrisor.dk')) {
      return hostname.split('.')[0]
    }

    // For local development, check for tenant in query params or use default
    const urlParams = new URLSearchParams(window.location.search)
    return urlParams.get('tenant') || 'demo'
  }

  private setupInterceptors(): void {
    // Request interceptor
    this.client.interceptors.request.use(
      (config) => {
        // Add CSRF token if available
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
        if (csrfToken) {
          config.headers['X-CSRF-TOKEN'] = csrfToken
        }

        // Add tenant header
        config.headers['X-Tenant'] = this.tenantDomain

        return config
      },
      (error) => {
        return Promise.reject(error)
      }
    )

    // Response interceptor
    this.client.interceptors.response.use(
      (response: AxiosResponse) => {
        return response
      },
      (error) => {
        if (error.response) {
          // Handle different error status codes
          switch (error.response.status) {
            case 404:
              console.error('Resource not found:', error.response.config.url)
              break
            case 422:
              // Validation errors - these are handled by the calling component
              break
            case 429:
              console.error('Too many requests. Please try again later.')
              break
            case 500:
              console.error('Server error. Please try again later.')
              break
            default:
              console.error('API Error:', error.response.data?.message || 'Unknown error')
          }
        } else if (error.request) {
          console.error('Network error. Please check your connection.')
        } else {
          console.error('Request setup error:', error.message)
        }

        return Promise.reject(error)
      }
    )
  }

  // Tenant configuration
  async getTenantConfig(): Promise<TenantConfig> {
    const response = await this.client.get<ApiResponse<TenantConfig>>('/tenant/config')

    if (!response.data.success || !response.data.data) {
      throw new Error(response.data.message || 'Failed to load tenant configuration')
    }

    return response.data.data
  }

  // Services
  async getServices(): Promise<Service[]> {
    const response = await this.client.get<ApiResponse<Service[]>>('/services')

    if (!response.data.success || !response.data.data) {
      throw new Error(response.data.message || 'Failed to load services')
    }

    return response.data.data
  }

  async getService(id: number): Promise<Service> {
    const response = await this.client.get<ApiResponse<Service>>(`/services/${id}`)

    if (!response.data.success || !response.data.data) {
      throw new Error(response.data.message || 'Failed to load service')
    }

    return response.data.data
  }

  // Locations
  async getLocations(): Promise<Location[]> {
    const response = await this.client.get<ApiResponse<Location[]>>('/locations')

    if (!response.data.success || !response.data.data) {
      throw new Error(response.data.message || 'Failed to load locations')
    }

    return response.data.data
  }

  async getLocation(id: number): Promise<Location> {
    const response = await this.client.get<ApiResponse<Location>>(`/locations/${id}`)

    if (!response.data.success || !response.data.data) {
      throw new Error(response.data.message || 'Failed to load location')
    }

    return response.data.data
  }

  // Availability
  async getAvailability(params: {
    service_id: number
    location_id?: number
    date: string
  }): Promise<AvailabilityData> {
    const queryParams = new URLSearchParams({
      service_id: params.service_id.toString(),
      date: params.date
    })

    if (params.location_id) {
      queryParams.append('location_id', params.location_id.toString())
    }

    const response = await this.client.get<ApiResponse<AvailabilityData>>(
      `/availability?${queryParams.toString()}`
    )

    if (!response.data.success || !response.data.data) {
      throw new Error(response.data.message || 'Failed to load availability')
    }

    return response.data.data
  }

  async getAvailabilityRange(params: {
    service_id: number
    location_id?: number
    start_date: string
    end_date: string
  }): Promise<Record<string, AvailabilityData>> {
    const queryParams = new URLSearchParams({
      service_id: params.service_id.toString(),
      start_date: params.start_date,
      end_date: params.end_date
    })

    if (params.location_id) {
      queryParams.append('location_id', params.location_id.toString())
    }

    const response = await this.client.get<ApiResponse<Record<string, AvailabilityData>>>(
      `/availability/range?${queryParams.toString()}`
    )

    if (!response.data.success || !response.data.data) {
      throw new Error(response.data.message || 'Failed to load availability range')
    }

    return response.data.data
  }

  // Bookings
  async createBooking(bookingData: BookingData): Promise<Booking> {
    const response = await this.client.post<ApiResponse<Booking>>('/bookings', bookingData)

    if (!response.data.success || !response.data.data) {
      throw new Error(response.data.message || 'Failed to create booking')
    }

    return response.data.data
  }

  async getBooking(uuid: string): Promise<Booking> {
    const response = await this.client.get<ApiResponse<Booking>>(`/bookings/${uuid}`)

    if (!response.data.success || !response.data.data) {
      throw new Error(response.data.message || 'Failed to load booking')
    }

    return response.data.data
  }

  async cancelBooking(uuid: string, token: string): Promise<void> {
    const response = await this.client.delete<ApiResponse<void>>(
      `/bookings/${uuid}/cancel`,
      {
        data: { token }
      }
    )

    if (!response.data.success) {
      throw new Error(response.data.message || 'Failed to cancel booking')
    }
  }

  async rescheduleBooking(
    uuid: string,
    token: string,
    newDateTime: { date: string; time: string }
  ): Promise<Booking> {
    const response = await this.client.patch<ApiResponse<Booking>>(
      `/bookings/${uuid}/reschedule`,
      {
        token,
        new_date: newDateTime.date,
        new_time: newDateTime.time
      }
    )

    if (!response.data.success || !response.data.data) {
      throw new Error(response.data.message || 'Failed to reschedule booking')
    }

    return response.data.data
  }

  // Validation helpers
  async validateTimeSlot(params: {
    service_id: number
    location_id?: number
    date: string
    time: string
  }): Promise<boolean> {
    try {
      const response = await this.client.post<ApiResponse<{ is_available: boolean }>>(
        '/availability/validate',
        params
      )

      return response.data.data?.is_available ?? false
    } catch (error) {
      console.error('Time slot validation failed:', error)
      return false
    }
  }

  async validateCustomerData(customerData: any): Promise<{ is_valid: boolean; errors?: Record<string, string[]> }> {
    try {
      const response = await this.client.post<ApiResponse<{ is_valid: boolean }>>(
        '/customers/validate',
        customerData
      )

      return {
        is_valid: response.data.data?.is_valid ?? false,
        errors: response.data.errors
      }
    } catch (error: any) {
      if (error.response?.status === 422) {
        return {
          is_valid: false,
          errors: error.response.data.errors
        }
      }

      console.error('Customer validation failed:', error)
      return { is_valid: false }
    }
  }

  // Health check
  async healthCheck(): Promise<boolean> {
    try {
      const response = await this.client.get('/health')
      return response.status === 200
    } catch (error) {
      return false
    }
  }

  // Get current tenant domain
  getTenantDomain(): string {
    return this.tenantDomain
  }

  // Update tenant domain (useful for testing)
  setTenantDomain(domain: string): void {
    this.tenantDomain = domain
    this.client.defaults.headers['X-Tenant'] = domain
  }
}

// Create singleton instance
const apiService = new ApiService()

export default apiService
export { ApiService }