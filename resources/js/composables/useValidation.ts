import { ref, reactive, computed, watch } from 'vue'
import {
  validateCustomer,
  validateEmail,
  validatePhone,
  validateName,
  validateNotes,
  validateDate,
  validateTime,
  validateGdprConsent,
  fieldValidators
} from '@/utils/validation'
import type { Customer } from '@/types/booking'

interface ValidationRule {
  required?: boolean
  validator?: (value: any) => { isValid: boolean; error?: string }
  debounceMs?: number
}

interface ValidationState {
  [key: string]: {
    value: any
    error: string | null
    isValid: boolean
    isTouched: boolean
    isValidating: boolean
  }
}

export function useValidation() {
  // Form validation state
  const validationState = reactive<ValidationState>({})
  const isSubmitting = ref(false)

  // Create field validation
  function createField(
    key: string,
    initialValue: any = '',
    rules: ValidationRule = {}
  ) {
    validationState[key] = {
      value: initialValue,
      error: null,
      isValid: true,
      isTouched: false,
      isValidating: false
    }

    // Debounced validation
    let debounceTimer: NodeJS.Timeout

    const validateField = (value: any, showError: boolean = true) => {
      const state = validationState[key]
      state.isValidating = true

      // Clear previous timer
      if (debounceTimer) {
        clearTimeout(debounceTimer)
      }

      debounceTimer = setTimeout(() => {
        let isValid = true
        let error: string | null = null

        // Required validation
        if (rules.required && (!value || (typeof value === 'string' && !value.trim()))) {
          isValid = false
          error = 'Dette felt er påkrævet'
        }

        // Custom validation
        if (isValid && rules.validator && value) {
          const result = rules.validator(value)
          isValid = result.isValid
          error = result.error || null
        }

        state.isValid = isValid
        state.error = showError ? error : null
        state.isValidating = false
      }, rules.debounceMs || 300)
    }

    return {
      get value() {
        return validationState[key].value
      },
      set value(newValue: any) {
        validationState[key].value = newValue
        if (validationState[key].isTouched) {
          validateField(newValue)
        }
      },
      get error() {
        return validationState[key].error
      },
      get isValid() {
        return validationState[key].isValid
      },
      get isTouched() {
        return validationState[key].isTouched
      },
      get isValidating() {
        return validationState[key].isValidating
      },
      touch() {
        validationState[key].isTouched = true
        validateField(validationState[key].value)
      },
      validate(showError: boolean = true) {
        validateField(validationState[key].value, showError)
      },
      reset() {
        validationState[key] = {
          value: initialValue,
          error: null,
          isValid: true,
          isTouched: false,
          isValidating: false
        }
      }
    }
  }

  // Get all errors
  const errors = computed(() => {
    const errorObj: Record<string, string> = {}
    Object.keys(validationState).forEach(key => {
      if (validationState[key].error) {
        errorObj[key] = validationState[key].error
      }
    })
    return errorObj
  })

  // Check if form is valid
  const isValid = computed(() => {
    return Object.keys(validationState).every(key =>
      validationState[key].isValid
    )
  })

  // Check if any field is validating
  const isValidating = computed(() => {
    return Object.keys(validationState).some(key =>
      validationState[key].isValidating
    )
  })

  // Check if form has been touched
  const isTouched = computed(() => {
    return Object.keys(validationState).some(key =>
      validationState[key].isTouched
    )
  })

  // Validate all fields
  function validateAll(showErrors: boolean = true) {
    Object.keys(validationState).forEach(key => {
      validationState[key].isTouched = true
      const field = getField(key)
      if (field) {
        field.validate(showErrors)
      }
    })
  }

  // Get field by key
  function getField(key: string) {
    if (!validationState[key]) return null

    return {
      get value() {
        return validationState[key].value
      },
      set value(newValue: any) {
        validationState[key].value = newValue
      },
      get error() {
        return validationState[key].error
      },
      get isValid() {
        return validationState[key].isValid
      },
      get isTouched() {
        return validationState[key].isTouched
      },
      get isValidating() {
        return validationState[key].isValidating
      },
      touch() {
        validationState[key].isTouched = true
      },
      validate(showError: boolean = true) {
        // Implementation would be similar to createField
      },
      reset() {
        validationState[key] = {
          value: '',
          error: null,
          isValid: true,
          isTouched: false,
          isValidating: false
        }
      }
    }
  }

  // Reset all fields
  function resetAll() {
    Object.keys(validationState).forEach(key => {
      const field = getField(key)
      if (field) {
        field.reset()
      }
    })
  }

  // Set external errors (from API)
  function setErrors(apiErrors: Record<string, string[]>) {
    Object.keys(apiErrors).forEach(key => {
      if (validationState[key]) {
        validationState[key].error = apiErrors[key][0] || null
        validationState[key].isValid = false
        validationState[key].isTouched = true
      }
    })
  }

  // Clear all errors
  function clearErrors() {
    Object.keys(validationState).forEach(key => {
      validationState[key].error = null
      validationState[key].isValid = true
    })
  }

  return {
    // State
    validationState: readonly(validationState),
    isSubmitting: readonly(isSubmitting),

    // Computed
    errors,
    isValid,
    isValidating,
    isTouched,

    // Methods
    createField,
    validateAll,
    getField,
    resetAll,
    setErrors,
    clearErrors
  }
}

// Customer form validation composable
export function useCustomerValidation(initialCustomer: Partial<Customer> = {}) {
  const validation = useValidation()

  // Create form fields
  const firstName = validation.createField(
    'firstName',
    initialCustomer.first_name || '',
    {
      required: true,
      validator: fieldValidators.firstName
    }
  )

  const lastName = validation.createField(
    'lastName',
    initialCustomer.last_name || '',
    {
      required: true,
      validator: fieldValidators.lastName
    }
  )

  const email = validation.createField(
    'email',
    initialCustomer.email || '',
    {
      required: true,
      validator: fieldValidators.email
    }
  )

  const phone = validation.createField(
    'phone',
    initialCustomer.phone || '',
    {
      required: true,
      validator: fieldValidators.phone
    }
  )

  const notes = validation.createField(
    'notes',
    initialCustomer.notes || '',
    {
      required: false,
      validator: fieldValidators.notes
    }
  )

  const gdprConsent = validation.createField(
    'gdprConsent',
    initialCustomer.gdpr_consent || false,
    {
      required: true,
      validator: (value: boolean) => validateGdprConsent(value)
    }
  )

  const marketingConsent = validation.createField(
    'marketingConsent',
    initialCustomer.marketing_consent || false
  )

  // Get customer data
  const customerData = computed<Partial<Customer>>(() => ({
    first_name: firstName.value,
    last_name: lastName.value,
    email: email.value,
    phone: phone.value,
    notes: notes.value,
    gdpr_consent: gdprConsent.value,
    marketing_consent: marketingConsent.value
  }))

  // Validate complete customer object
  function validateCustomerData() {
    const result = validateCustomer(customerData.value)

    if (!result.isValid) {
      validation.setErrors(
        Object.fromEntries(
          Object.entries(result.errors).map(([key, error]) => [key, [error]])
        )
      )
    }

    return result
  }

  return {
    // Fields
    firstName,
    lastName,
    email,
    phone,
    notes,
    gdprConsent,
    marketingConsent,

    // Computed
    customerData,

    // Validation methods
    ...validation,
    validateCustomerData
  }
}

// Date and time validation composable
export function useDateTimeValidation(initialDate?: string, initialTime?: string) {
  const validation = useValidation()

  const selectedDate = validation.createField(
    'selectedDate',
    initialDate || '',
    {
      required: true,
      validator: (value: string) => validateDate(value)
    }
  )

  const selectedTime = validation.createField(
    'selectedTime',
    initialTime || '',
    {
      required: true,
      validator: (value: string) => validateTime(value)
    }
  )

  return {
    selectedDate,
    selectedTime,
    ...validation
  }
}