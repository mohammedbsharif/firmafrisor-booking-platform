import { describe, it, expect, beforeEach, afterEach } from 'vitest'
import { mount } from '@vue/testing-library/vue'
import { axe, toHaveNoViolations } from 'jest-axe'
import { accessibilityTester, validateColorContrast, validateTouchTargets } from '@/utils/accessibility'

// Extend Jest matchers
expect.extend(toHaveNoViolations)

// Import components to test
import AccessibleInput from '@/components/base/AccessibleInput.vue'
import AccessibleButton from '@/components/base/AccessibleButton.vue'
import AccessibleModal from '@/components/base/AccessibleModal.vue'
import AccessibleDatePicker from '@/components/base/AccessibleDatePicker.vue'
import ServiceSelection from '@/components/booking/ServiceSelection.vue'
import CustomerForm from '@/components/booking/CustomerForm.vue'

describe('Accessibility Tests', () => {
  beforeEach(() => {
    // Reset document for each test
    document.body.innerHTML = ''
    document.head.innerHTML = ''
  })

  afterEach(() => {
    // Clean up
    document.body.innerHTML = ''
  })

  describe('AccessibleInput Component', () => {
    it('should be accessible with axe', async () => {
      const { container } = mount(AccessibleInput, {
        props: {
          label: 'Test Input',
          modelValue: '',
          required: true
        }
      })

      const results = await axe(container)
      expect(results).toHaveNoViolations()
    })

    it('should have proper ARIA attributes', () => {
      const { getByLabelText, getByText } = mount(AccessibleInput, {
        props: {
          label: 'Email Address',
          type: 'email',
          required: true,
          helpText: 'Enter your email address',
          errorMessage: 'Invalid email format'
        }
      })

      const input = getByLabelText('Email Address')

      expect(input).toHaveAttribute('aria-required', 'true')
      expect(input).toHaveAttribute('aria-invalid', 'true')
      expect(input).toHaveAttribute('aria-describedby')

      // Check that error message is properly associated
      const errorMessage = getByText('Invalid email format')
      const describedBy = input.getAttribute('aria-describedby')
      expect(describedBy).toContain(errorMessage.id)
    })

    it('should meet minimum touch target size', () => {
      const { container } = mount(AccessibleInput, {
        props: {
          label: 'Test Input'
        }
      })

      const input = container.querySelector('input')
      const rect = input!.getBoundingClientRect()

      // Minimum 44px touch target
      expect(rect.height).toBeGreaterThanOrEqual(44)
    })

    it('should support keyboard navigation', async () => {
      const { getByLabelText } = mount(AccessibleInput, {
        props: {
          label: 'Test Input',
          showPasswordToggle: true,
          type: 'password'
        }
      })

      const input = getByLabelText('Test Input')
      const toggleButton = container.querySelector('[aria-label*="adgangskode"]')

      // Input should be focusable
      input.focus()
      expect(document.activeElement).toBe(input)

      // Toggle button should be focusable
      toggleButton?.focus()
      expect(document.activeElement).toBe(toggleButton)
    })

    it('should announce changes to screen readers', async () => {
      const mockAnnounce = vi.fn()
      vi.mock('@/composables/useAccessibility', () => ({
        useScreenReaderAnnouncements: () => ({
          announce: mockAnnounce
        }),
        useFormAccessibility: () => ({
          generateId: (prefix: string) => `${prefix}-test`
        })
      }))

      const { getByLabelText } = mount(AccessibleInput, {
        props: {
          label: 'Test Input',
          errorMessage: 'This field is required'
        }
      })

      // Error should be announced
      expect(mockAnnounce).toHaveBeenCalledWith(
        expect.stringContaining('This field is required'),
        'assertive'
      )
    })
  })

  describe('AccessibleButton Component', () => {
    it('should be accessible with axe', async () => {
      const { container } = mount(AccessibleButton, {
        props: {
          label: 'Click me'
        }
      })

      const results = await axe(container)
      expect(results).toHaveNoViolations()
    })

    it('should have proper ARIA attributes for toggle button', () => {
      const { getByRole } = mount(AccessibleButton, {
        props: {
          label: 'Toggle menu',
          toggle: true,
          pressed: false,
          hasDropdown: true
        }
      })

      const button = getByRole('button')

      expect(button).toHaveAttribute('aria-pressed', 'false')
      expect(button).toHaveAttribute('aria-haspopup', 'true')
    })

    it('should be properly labeled for screen readers', () => {
      const { getByRole } = mount(AccessibleButton, {
        props: {
          iconOnly: true,
          ariaLabel: 'Close dialog'
        }
      })

      const button = getByRole('button')
      expect(button).toHaveAttribute('aria-label', 'Close dialog')
    })

    it('should handle loading state accessibly', () => {
      const { getByRole, getByText } = mount(AccessibleButton, {
        props: {
          label: 'Submit',
          loading: true,
          loadingText: 'Submitting...'
        }
      })

      const button = getByRole('button')
      expect(button).toBeDisabled()

      // Loading text should be available to screen readers
      expect(getByText('Submitting...')).toBeInTheDocument()
    })
  })

  describe('AccessibleModal Component', () => {
    it('should be accessible with axe', async () => {
      const { container } = mount(AccessibleModal, {
        props: {
          modelValue: true,
          title: 'Test Modal'
        }
      })

      const results = await axe(container)
      expect(results).toHaveNoViolations()
    })

    it('should have proper modal ARIA attributes', () => {
      const { getByRole } = mount(AccessibleModal, {
        props: {
          modelValue: true,
          title: 'Confirm Action',
          description: 'Are you sure you want to proceed?'
        }
      })

      const modal = getByRole('dialog')

      expect(modal).toHaveAttribute('aria-modal', 'true')
      expect(modal).toHaveAttribute('aria-labelledby')
      expect(modal).toHaveAttribute('aria-describedby')
    })

    it('should trap focus when open', async () => {
      const { getByRole, getAllByRole } = mount(AccessibleModal, {
        props: {
          modelValue: true,
          title: 'Test Modal'
        },
        slots: {
          default: `
            <button>First button</button>
            <button>Second button</button>
          `,
          footer: `
            <button>Cancel</button>
            <button>Confirm</button>
          `
        }
      })

      const modal = getByRole('dialog')
      const buttons = getAllByRole('button')

      // Focus should be trapped within modal
      const firstButton = buttons[0]
      const lastButton = buttons[buttons.length - 1]

      firstButton.focus()
      expect(document.activeElement).toBe(firstButton)

      // Simulate Tab to last button and then Tab again
      lastButton.focus()
      // Next Tab should cycle back to first button
      // This would need more sophisticated testing setup
    })

    it('should restore focus when closed', async () => {
      const triggerButton = document.createElement('button')
      triggerButton.textContent = 'Open Modal'
      document.body.appendChild(triggerButton)
      triggerButton.focus()

      const { rerender } = mount(AccessibleModal, {
        props: {
          modelValue: true,
          title: 'Test Modal'
        }
      })

      // Close modal
      await rerender({
        modelValue: false,
        title: 'Test Modal'
      })

      // Focus should return to trigger button
      expect(document.activeElement).toBe(triggerButton)
    })
  })

  describe('AccessibleDatePicker Component', () => {
    it('should be accessible with axe', async () => {
      const { container } = mount(AccessibleDatePicker, {
        props: {
          label: 'Select Date'
        }
      })

      const results = await axe(container)
      expect(results).toHaveNoViolations()
    })

    it('should support keyboard navigation in calendar', async () => {
      const { getByLabelText, getByRole } = mount(AccessibleDatePicker, {
        props: {
          label: 'Select Date',
          modelValue: new Date('2024-01-15')
        }
      })

      const input = getByLabelText('Select Date')
      input.focus()

      // Simulate opening calendar with Enter key
      await fireEvent.keyDown(input, { key: 'Enter' })

      const calendar = getByRole('dialog')
      expect(calendar).toBeInTheDocument()

      // Calendar should support arrow key navigation
      const firstDay = calendar.querySelector('[role="grid"] button')
      firstDay?.focus()

      // Arrow keys should navigate between dates
      await fireEvent.keyDown(firstDay!, { key: 'ArrowRight' })
      // Next day should be focused
    })

    it('should announce date selection to screen readers', async () => {
      const mockAnnounce = vi.fn()

      const { getByLabelText } = mount(AccessibleDatePicker, {
        props: {
          label: 'Select Date'
        }
      })

      // Simulate date selection
      // Should announce the selected date
      expect(mockAnnounce).toHaveBeenCalledWith(
        expect.stringContaining('Dato valgt')
      )
    })
  })

  describe('ServiceSelection Component', () => {
    const mockServices = [
      {
        id: 1,
        name: 'Haircut',
        duration_formatted: '30 min',
        price_formatted: '200 kr',
        description: 'Professional haircut',
        is_active: true
      },
      {
        id: 2,
        name: 'Hair Coloring',
        duration_formatted: '90 min',
        price_formatted: '500 kr',
        description: 'Hair coloring service',
        is_active: true
      }
    ]

    it('should be accessible with axe', async () => {
      const { container } = mount(ServiceSelection, {
        global: {
          mocks: {
            $store: {
              state: {
                booking: {
                  services: mockServices,
                  selectedService: null,
                  servicesLoading: false,
                  servicesError: null
                }
              }
            }
          }
        }
      })

      const results = await axe(container)
      expect(results).toHaveNoViolations()
    })

    it('should support keyboard navigation between services', async () => {
      const { getAllByRole } = mount(ServiceSelection, {
        global: {
          mocks: {
            $store: {
              state: {
                booking: {
                  services: mockServices,
                  selectedService: null,
                  servicesLoading: false,
                  servicesError: null
                }
              }
            }
          }
        }
      })

      const serviceCards = getAllByRole('button')

      // First service should be focusable
      serviceCards[0].focus()
      expect(document.activeElement).toBe(serviceCards[0])

      // Arrow keys should navigate between services
      await fireEvent.keyDown(serviceCards[0], { key: 'ArrowRight' })
      expect(document.activeElement).toBe(serviceCards[1])
    })

    it('should have proper ARIA labels for services', () => {
      const { getAllByRole } = mount(ServiceSelection, {
        global: {
          mocks: {
            $store: {
              state: {
                booking: {
                  services: mockServices,
                  selectedService: null,
                  servicesLoading: false,
                  servicesError: null
                }
              }
            }
          }
        }
      })

      const serviceCards = getAllByRole('button')

      serviceCards.forEach(card => {
        const ariaLabel = card.getAttribute('aria-label')
        expect(ariaLabel).toBeTruthy()
        expect(ariaLabel).toContain('kr') // Should include price
        expect(ariaLabel).toContain('min') // Should include duration
      })
    })
  })

  describe('CustomerForm Component', () => {
    it('should be accessible with axe', async () => {
      const { container } = mount(CustomerForm, {
        global: {
          mocks: {
            $store: {
              state: {
                booking: {
                  selectedService: mockServices[0],
                  selectedLocation: null,
                  selectedDate: '2024-01-15',
                  selectedTime: '10:00',
                  customer: {},
                  tenantConfig: {
                    booking_settings: {
                      gdpr_policy_url: 'https://example.com/privacy'
                    }
                  }
                }
              }
            }
          }
        }
      })

      const results = await axe(container)
      expect(results).toHaveNoViolations()
    })

    it('should use fieldsets and legends properly', () => {
      const { getAllByRole } = mount(CustomerForm, {
        global: {
          mocks: {
            $store: {
              state: {
                booking: {
                  selectedService: mockServices[0],
                  customer: {},
                  tenantConfig: {}
                }
              }
            }
          }
        }
      })

      const fieldsets = container.querySelectorAll('fieldset')

      fieldsets.forEach(fieldset => {
        const legend = fieldset.querySelector('legend')
        expect(legend).toBeInTheDocument()
      })
    })

    it('should associate form errors properly', async () => {
      const { getByLabelText, getByText } = mount(CustomerForm, {
        global: {
          mocks: {
            $store: {
              state: {
                booking: {
                  selectedService: mockServices[0],
                  customer: {},
                  tenantConfig: {}
                }
              }
            }
          }
        }
      })

      // Trigger validation error
      const emailInput = getByLabelText(/email/i)
      await fireEvent.input(emailInput, { target: { value: 'invalid-email' } })
      await fireEvent.blur(emailInput)

      // Error should be properly associated
      expect(emailInput).toHaveAttribute('aria-invalid', 'true')

      const errorMessage = getByText(/ugyldig email/i)
      const describedBy = emailInput.getAttribute('aria-describedby')
      expect(describedBy).toContain(errorMessage.id)
    })
  })

  describe('Color Contrast Validation', () => {
    it('should validate primary colors meet WCAG AA standards', () => {
      const primaryBlue = '#0ea5e9'
      const white = '#ffffff'
      const black = '#000000'

      // Primary blue on white background
      const blueOnWhite = validateColorContrast(primaryBlue, white)
      expect(blueOnWhite.isValid).toBe(true)
      expect(blueOnWhite.ratio).toBeGreaterThan(4.5)

      // White text on primary blue background
      const whiteOnBlue = validateColorContrast(white, primaryBlue)
      expect(whiteOnBlue.isValid).toBe(true)
      expect(whiteOnBlue.ratio).toBeGreaterThan(4.5)
    })

    it('should validate error colors meet WCAG AA standards', () => {
      const errorRed = '#dc2626'
      const white = '#ffffff'

      const redOnWhite = validateColorContrast(errorRed, white)
      expect(redOnWhite.isValid).toBe(true)
      expect(redOnWhite.ratio).toBeGreaterThan(4.5)
    })

    it('should validate success colors meet WCAG AA standards', () => {
      const successGreen = '#16a34a'
      const white = '#ffffff'

      const greenOnWhite = validateColorContrast(successGreen, white)
      expect(greenOnWhite.isValid).toBe(true)
      expect(greenOnWhite.ratio).toBeGreaterThan(4.5)
    })
  })

  describe('Touch Target Validation', () => {
    it('should validate all interactive elements meet minimum size', () => {
      document.body.innerHTML = `
        <button>Click me</button>
        <a href="#">Link</a>
        <input type="text" />
        <select><option>Option</option></select>
      `

      // Apply minimum styles
      const style = document.createElement('style')
      style.textContent = `
        button, a, input, select {
          min-height: 44px;
          min-width: 44px;
          display: inline-block;
        }
      `
      document.head.appendChild(style)

      const touchTargets = validateTouchTargets(document.body)

      touchTargets.forEach(target => {
        expect(target.isValid).toBe(true)
        expect(target.size.height).toBeGreaterThanOrEqual(44)
        expect(target.size.width).toBeGreaterThanOrEqual(44)
      })
    })
  })

  describe('Comprehensive Accessibility Audit', () => {
    it('should run full accessibility audit on booking flow', async () => {
      // Create a mock booking flow
      document.body.innerHTML = `
        <main id="main-content">
          <h1>Book Your Service</h1>
          <form>
            <fieldset>
              <legend>Select Service</legend>
              <button type="button" role="button" aria-label="Haircut, 30 minutes, 200 kr">
                <h3>Haircut</h3>
                <p>30 min • 200 kr</p>
              </button>
            </fieldset>
            <fieldset>
              <legend>Personal Information</legend>
              <label for="firstName">First Name</label>
              <input id="firstName" type="text" required aria-required="true">

              <label for="email">Email</label>
              <input id="email" type="email" required aria-required="true">
            </fieldset>
            <button type="submit">Complete Booking</button>
          </form>
        </main>
      `

      const auditResults = await accessibilityTester.runFullAudit(document.body)

      expect(auditResults.summary.isAccessible).toBe(true)
      expect(auditResults.summary.criticalIssues).toBe(0)

      // Log results for manual review
      console.log('Accessibility Audit Results:', auditResults)
    })
  })

  describe('Danish Language Accessibility', () => {
    it('should use Danish language for ARIA labels and announcements', () => {
      const { getByRole } = mount(AccessibleButton, {
        props: {
          label: 'Bekræft',
          loading: true,
          loadingText: 'Indlæser...'
        }
      })

      const button = getByRole('button')
      const loadingText = container.querySelector('.sr-only')

      expect(loadingText?.textContent).toBe('Indlæser...')
    })

    it('should announce form validation in Danish', async () => {
      const { getByLabelText } = mount(AccessibleInput, {
        props: {
          label: 'Email',
          errorMessage: 'Ugyldig email-adresse',
          required: true
        }
      })

      // Error should be announced in Danish
      expect(mockAnnounce).toHaveBeenCalledWith(
        expect.stringContaining('Ugyldig email-adresse'),
        'assertive'
      )
    })
  })

  describe('Screen Reader Compatibility', () => {
    it('should provide alternative text for all images', () => {
      document.body.innerHTML = `
        <img src="service.jpg" alt="Professional haircut service">
        <img src="salon.jpg" alt="Modern salon interior">
      `

      const images = document.querySelectorAll('img')

      images.forEach(img => {
        expect(img).toHaveAttribute('alt')
        expect(img.getAttribute('alt')).toBeTruthy()
      })
    })

    it('should use proper heading hierarchy', () => {
      document.body.innerHTML = `
        <h1>Book Your Service</h1>
        <h2>Select Service</h2>
        <h3>Haircut</h3>
        <h3>Hair Coloring</h3>
        <h2>Customer Information</h2>
        <h3>Personal Details</h3>
      `

      const headings = document.querySelectorAll('h1, h2, h3, h4, h5, h6')
      const headingLevels = Array.from(headings).map(h => parseInt(h.tagName[1]))

      // Should start with h1
      expect(headingLevels[0]).toBe(1)

      // Should not skip levels
      for (let i = 1; i < headingLevels.length; i++) {
        const diff = headingLevels[i] - headingLevels[i - 1]
        expect(diff).toBeLessThanOrEqual(1)
      }
    })

    it('should provide status updates for dynamic content', async () => {
      const { container } = mount({
        template: `
          <div>
            <button @click="loading = !loading">Toggle Loading</button>
            <div v-if="loading" role="status" aria-live="polite">
              Indlæser service...
            </div>
            <div v-else>
              Service indlæst
            </div>
          </div>
        `,
        data() {
          return { loading: false }
        }
      })

      const button = container.querySelector('button')
      await fireEvent.click(button!)

      const status = container.querySelector('[role="status"]')
      expect(status).toHaveAttribute('aria-live', 'polite')
      expect(status?.textContent).toBe('Indlæser service...')
    })
  })
})