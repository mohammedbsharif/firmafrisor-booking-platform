import { z } from 'zod'
import type { Customer } from '@/types/booking'

// Danish phone number regex (supports various formats)
const DANISH_PHONE_REGEX = /^(\+45\s?)?(\d{2}\s?\d{2}\s?\d{2}\s?\d{2}|\d{8})$/

// Email validation schema
const emailSchema = z
  .string()
  .min(1, 'Email er påkrævet')
  .email('Ugyldig email adresse')
  .max(255, 'Email må ikke være længere end 255 tegn')

// Phone validation schema
const phoneSchema = z
  .string()
  .min(1, 'Telefonnummer er påkrævet')
  .regex(DANISH_PHONE_REGEX, 'Ugyldigt dansk telefonnummer')
  .transform((phone) => {
    // Normalize phone number format
    return phone.replace(/\s/g, '').replace(/^\+45/, '')
  })

// Name validation schema
const nameSchema = z
  .string()
  .min(1, 'Dette felt er påkrævet')
  .min(2, 'Navnet skal være mindst 2 tegn')
  .max(50, 'Navnet må ikke være længere end 50 tegn')
  .regex(/^[a-zA-ZæøåÆØÅ\s\-']+$/, 'Navnet må kun indeholde bogstaver, mellemrum, bindestreg og apostrof')

// Notes validation schema
const notesSchema = z
  .string()
  .max(500, 'Bemærkninger må ikke være længere end 500 tegn')
  .optional()

// Customer validation schema
export const customerSchema = z.object({
  first_name: nameSchema,
  last_name: nameSchema,
  email: emailSchema,
  phone: phoneSchema,
  notes: notesSchema,
  gdpr_consent: z.boolean().refine((val) => val === true, {
    message: 'Du skal acceptere behandling af persondata'
  }),
  marketing_consent: z.boolean().optional()
})

// Individual field validation functions
export function validateEmail(email: string): { isValid: boolean; error?: string } {
  try {
    emailSchema.parse(email)
    return { isValid: true }
  } catch (error) {
    if (error instanceof z.ZodError) {
      return { isValid: false, error: error.errors[0]?.message }
    }
    return { isValid: false, error: 'Ugyldig email' }
  }
}

export function validatePhone(phone: string): { isValid: boolean; error?: string; normalizedPhone?: string } {
  try {
    const normalizedPhone = phoneSchema.parse(phone)
    return { isValid: true, normalizedPhone }
  } catch (error) {
    if (error instanceof z.ZodError) {
      return { isValid: false, error: error.errors[0]?.message }
    }
    return { isValid: false, error: 'Ugyldigt telefonnummer' }
  }
}

export function validateName(name: string): { isValid: boolean; error?: string } {
  try {
    nameSchema.parse(name)
    return { isValid: true }
  } catch (error) {
    if (error instanceof z.ZodError) {
      return { isValid: false, error: error.errors[0]?.message }
    }
    return { isValid: false, error: 'Ugyldigt navn' }
  }
}

export function validateNotes(notes: string): { isValid: boolean; error?: string } {
  try {
    notesSchema.parse(notes)
    return { isValid: true }
  } catch (error) {
    if (error instanceof z.ZodError) {
      return { isValid: false, error: error.errors[0]?.message }
    }
    return { isValid: false, error: 'Ugyldige bemærkninger' }
  }
}

// Full customer validation
export function validateCustomer(customer: Partial<Customer>): {
  isValid: boolean
  errors: Record<string, string>
  validatedCustomer?: Customer
} {
  try {
    const validatedCustomer = customerSchema.parse(customer)
    return { isValid: true, errors: {}, validatedCustomer }
  } catch (error) {
    if (error instanceof z.ZodError) {
      const errors: Record<string, string> = {}
      error.errors.forEach((err) => {
        if (err.path.length > 0) {
          errors[err.path[0].toString()] = err.message
        }
      })
      return { isValid: false, errors }
    }
    return { isValid: false, errors: { general: 'Valideringsfejl' } }
  }
}

// Real-time field validation for forms
export function createFieldValidator<T>(
  schema: z.ZodSchema<T>
): (value: string) => { isValid: boolean; error?: string } {
  return (value: string) => {
    try {
      schema.parse(value)
      return { isValid: true }
    } catch (error) {
      if (error instanceof z.ZodError) {
        return { isValid: false, error: error.errors[0]?.message }
      }
      return { isValid: false, error: 'Valideringsfejl' }
    }
  }
}

// Field validators for components
export const fieldValidators = {
  firstName: createFieldValidator(nameSchema),
  lastName: createFieldValidator(nameSchema),
  email: createFieldValidator(emailSchema),
  phone: createFieldValidator(phoneSchema),
  notes: createFieldValidator(notesSchema)
}

// Date validation
export function validateDate(date: string): { isValid: boolean; error?: string } {
  const dateRegex = /^\d{4}-\d{2}-\d{2}$/

  if (!dateRegex.test(date)) {
    return { isValid: false, error: 'Ugyldig datoformat (YYYY-MM-DD påkrævet)' }
  }

  const dateObj = new Date(date)
  const today = new Date()
  today.setHours(0, 0, 0, 0)

  if (isNaN(dateObj.getTime())) {
    return { isValid: false, error: 'Ugyldig dato' }
  }

  if (dateObj < today) {
    return { isValid: false, error: 'Datoen kan ikke være i fortiden' }
  }

  // Check if date is not too far in the future (max 6 months)
  const maxDate = new Date()
  maxDate.setMonth(maxDate.getMonth() + 6)

  if (dateObj > maxDate) {
    return { isValid: false, error: 'Datoen er for langt ude i fremtiden' }
  }

  return { isValid: true }
}

// Time validation
export function validateTime(time: string): { isValid: boolean; error?: string } {
  const timeRegex = /^([01]?[0-9]|2[0-3]):[0-5][0-9]$/

  if (!timeRegex.test(time)) {
    return { isValid: false, error: 'Ugyldigt tidsformat (HH:MM påkrævet)' }
  }

  const [hours, minutes] = time.split(':').map(Number)

  // Basic business hours check (can be customized based on tenant settings)
  if (hours < 6 || hours > 22) {
    return { isValid: false, error: 'Tiden skal være mellem 06:00 og 22:00' }
  }

  return { isValid: true }
}

// GDPR consent validation
export function validateGdprConsent(consent: boolean): { isValid: boolean; error?: string } {
  if (!consent) {
    return { isValid: false, error: 'Du skal acceptere behandling af persondata for at fortsætte' }
  }
  return { isValid: true }
}

// Utility function to clean and format phone numbers
export function formatPhoneNumber(phone: string): string {
  // Remove all non-digit characters except +
  const cleaned = phone.replace(/[^\d+]/g, '')

  // Remove +45 prefix if present
  const withoutPrefix = cleaned.replace(/^\+45/, '')

  // Format as XX XX XX XX
  if (withoutPrefix.length === 8) {
    return withoutPrefix.replace(/(\d{2})(\d{2})(\d{2})(\d{2})/, '$1 $2 $3 $4')
  }

  return withoutPrefix
}

// Utility function to sanitize input
export function sanitizeInput(input: string): string {
  return input
    .trim()
    .replace(/\s+/g, ' ') // Replace multiple spaces with single space
    .replace(/[<>]/g, '') // Remove potential HTML characters for security
}

// Check if email domain is valid (basic check)
export function isValidEmailDomain(email: string): boolean {
  const domain = email.split('@')[1]
  if (!domain) return false

  // Basic domain validation
  const domainRegex = /^[a-zA-Z0-9][a-zA-Z0-9-]{0,61}[a-zA-Z0-9]?\.[a-zA-Z]{2,}$/
  return domainRegex.test(domain)
}

// Password strength validation (for potential future use)
export function validatePasswordStrength(password: string): {
  isValid: boolean
  score: number
  feedback: string[]
} {
  const feedback: string[] = []
  let score = 0

  if (password.length >= 8) {
    score += 25
  } else {
    feedback.push('Mindst 8 tegn påkrævet')
  }

  if (/[a-z]/.test(password)) {
    score += 25
  } else {
    feedback.push('Mindst ét lille bogstav påkrævet')
  }

  if (/[A-Z]/.test(password)) {
    score += 25
  } else {
    feedback.push('Mindst ét stort bogstav påkrævet')
  }

  if (/[\d]/.test(password)) {
    score += 25
  } else {
    feedback.push('Mindst ét tal påkrævet')
  }

  return {
    isValid: score === 100,
    score,
    feedback
  }
}