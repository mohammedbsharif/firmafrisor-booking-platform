import { AxeResults, Result } from 'axe-core'

/**
 * Accessibility testing and validation utilities
 */

// Color contrast validation
export function validateColorContrast(
  foreground: string,
  background: string,
  level: 'AA' | 'AAA' = 'AA',
  isLargeText: boolean = false
): { isValid: boolean; ratio: number; required: number } {
  const ratio = calculateContrastRatio(foreground, background)
  const required = getRequiredContrastRatio(level, isLargeText)

  return {
    isValid: ratio >= required,
    ratio,
    required
  }
}

function calculateContrastRatio(color1: string, color2: string): number {
  const lum1 = getLuminance(color1)
  const lum2 = getLuminance(color2)
  const lighter = Math.max(lum1, lum2)
  const darker = Math.min(lum1, lum2)

  return (lighter + 0.05) / (darker + 0.05)
}

function getLuminance(color: string): number {
  // Convert color to RGB
  const rgb = hexToRgb(color)
  if (!rgb) return 0

  // Convert to relative luminance
  const rsRGB = rgb.r / 255
  const gsRGB = rgb.g / 255
  const bsRGB = rgb.b / 255

  const r = rsRGB <= 0.03928 ? rsRGB / 12.92 : Math.pow((rsRGB + 0.055) / 1.055, 2.4)
  const g = gsRGB <= 0.03928 ? gsRGB / 12.92 : Math.pow((gsRGB + 0.055) / 1.055, 2.4)
  const b = bsRGB <= 0.03928 ? bsRGB / 12.92 : Math.pow((bsRGB + 0.055) / 1.055, 2.4)

  return 0.2126 * r + 0.7152 * g + 0.0722 * b
}

function hexToRgb(hex: string): { r: number; g: number; b: number } | null {
  const result = /^#?([a-f\d]{2})([a-f\d]{2})([a-f\d]{2})$/i.exec(hex)
  return result ? {
    r: parseInt(result[1], 16),
    g: parseInt(result[2], 16),
    b: parseInt(result[3], 16)
  } : null
}

function getRequiredContrastRatio(level: 'AA' | 'AAA', isLargeText: boolean): number {
  if (level === 'AA') {
    return isLargeText ? 3 : 4.5
  } else {
    return isLargeText ? 4.5 : 7
  }
}

// Keyboard navigation helpers
export function isElementFocusable(element: HTMLElement): boolean {
  const focusableSelectors = [
    'a[href]',
    'button:not([disabled])',
    'input:not([disabled])',
    'select:not([disabled])',
    'textarea:not([disabled])',
    '[tabindex]:not([tabindex="-1"])',
    '[contenteditable="true"]'
  ]

  return focusableSelectors.some(selector => element.matches(selector)) &&
         isElementVisible(element)
}

function isElementVisible(element: HTMLElement): boolean {
  const rect = element.getBoundingClientRect()
  const style = window.getComputedStyle(element)

  return !!(
    rect.width &&
    rect.height &&
    style.visibility !== 'hidden' &&
    style.display !== 'none' &&
    style.opacity !== '0'
  )
}

export function getFocusableElements(container: HTMLElement = document.body): HTMLElement[] {
  const focusableSelectors = [
    'a[href]',
    'button:not([disabled])',
    'input:not([disabled])',
    'select:not([disabled])',
    'textarea:not([disabled])',
    '[tabindex]:not([tabindex="-1"])',
    '[contenteditable="true"]'
  ].join(', ')

  const elements = Array.from(container.querySelectorAll(focusableSelectors)) as HTMLElement[]
  return elements.filter(isElementVisible)
}

// ARIA helpers
export function validateAriaAttributes(element: HTMLElement): string[] {
  const errors: string[] = []

  // Check for required ARIA attributes
  const role = element.getAttribute('role')
  const ariaLabel = element.getAttribute('aria-label')
  const ariaLabelledBy = element.getAttribute('aria-labelledby')
  const ariaDescribedBy = element.getAttribute('aria-describedby')

  // Button without accessible name
  if (element.tagName === 'BUTTON' && !ariaLabel && !ariaLabelledBy && !element.textContent?.trim()) {
    errors.push('Button must have an accessible name')
  }

  // Input without label
  if (element.tagName === 'INPUT' && element.type !== 'hidden') {
    const id = element.id
    const hasLabel = id && document.querySelector(`label[for="${id}"]`)

    if (!hasLabel && !ariaLabel && !ariaLabelledBy) {
      errors.push('Input must have an associated label')
    }
  }

  // Invalid ARIA references
  if (ariaLabelledBy) {
    const ids = ariaLabelledBy.split(' ')
    ids.forEach(id => {
      if (!document.getElementById(id)) {
        errors.push(`aria-labelledby references non-existent element: ${id}`)
      }
    })
  }

  if (ariaDescribedBy) {
    const ids = ariaDescribedBy.split(' ')
    ids.forEach(id => {
      if (!document.getElementById(id)) {
        errors.push(`aria-describedby references non-existent element: ${id}`)
      }
    })
  }

  return errors
}

// Touch target validation
export function validateTouchTargets(container: HTMLElement = document.body): Array<{
  element: HTMLElement
  size: { width: number; height: number }
  isValid: boolean
}> {
  const minSize = 44 // 44px minimum touch target size
  const interactiveElements = getFocusableElements(container)

  return interactiveElements.map(element => {
    const rect = element.getBoundingClientRect()
    const size = {
      width: rect.width,
      height: rect.height
    }

    return {
      element,
      size,
      isValid: size.width >= minSize && size.height >= minSize
    }
  })
}

// Form accessibility validation
export function validateFormAccessibility(form: HTMLFormElement): {
  errors: string[]
  warnings: string[]
  isValid: boolean
} {
  const errors: string[] = []
  const warnings: string[] = []

  // Check for form labels
  const inputs = form.querySelectorAll('input, select, textarea')
  inputs.forEach(input => {
    const element = input as HTMLElement
    const id = element.id
    const type = (element as HTMLInputElement).type

    if (type === 'hidden') return

    const hasLabel = id && form.querySelector(`label[for="${id}"]`)
    const hasAriaLabel = element.getAttribute('aria-label')
    const hasAriaLabelledBy = element.getAttribute('aria-labelledby')

    if (!hasLabel && !hasAriaLabel && !hasAriaLabelledBy) {
      errors.push(`Form control missing label: ${element.tagName}${id ? `#${id}` : ''}`)
    }
  })

  // Check for fieldsets with legends
  const fieldsets = form.querySelectorAll('fieldset')
  fieldsets.forEach(fieldset => {
    const legend = fieldset.querySelector('legend')
    if (!legend) {
      warnings.push('Fieldset should have a legend')
    }
  })

  // Check for error associations
  const errorElements = form.querySelectorAll('[role="alert"], .error, .form-error')
  errorElements.forEach(error => {
    const errorId = error.id
    if (errorId) {
      const referencingElements = form.querySelectorAll(`[aria-describedby*="${errorId}"]`)
      if (referencingElements.length === 0) {
        warnings.push(`Error message not associated with any form control: ${errorId}`)
      }
    }
  })

  return {
    errors,
    warnings,
    isValid: errors.length === 0
  }
}

// Screen reader text validation
export function validateScreenReaderContent(element: HTMLElement): {
  hasAccessibleText: boolean
  accessibleText: string
  issues: string[]
} {
  const issues: string[] = []

  // Get accessible name computation
  const accessibleText = getAccessibleName(element)
  const hasAccessibleText = !!accessibleText.trim()

  // Check for common issues
  if (element.tagName === 'IMG' && !element.getAttribute('alt')) {
    issues.push('Image missing alt attribute')
  }

  if (element.tagName === 'A' && !hasAccessibleText) {
    issues.push('Link missing accessible text')
  }

  if (element.tagName === 'BUTTON' && !hasAccessibleText) {
    issues.push('Button missing accessible text')
  }

  // Check for placeholder-only labels (anti-pattern)
  if (element.tagName === 'INPUT' && element.getAttribute('placeholder') && !hasAccessibleText) {
    issues.push('Input using placeholder as label (not accessible)')
  }

  return {
    hasAccessibleText,
    accessibleText,
    issues
  }
}

function getAccessibleName(element: HTMLElement): string {
  // Simplified accessible name computation
  // In a real implementation, this would follow the full ARIA specification

  const ariaLabel = element.getAttribute('aria-label')
  if (ariaLabel) return ariaLabel

  const ariaLabelledBy = element.getAttribute('aria-labelledby')
  if (ariaLabelledBy) {
    const referencedElements = ariaLabelledBy.split(' ')
      .map(id => document.getElementById(id))
      .filter(Boolean)

    return referencedElements.map(el => el!.textContent || '').join(' ')
  }

  // For form controls, check for associated label
  if (['INPUT', 'SELECT', 'TEXTAREA'].includes(element.tagName)) {
    const id = element.id
    if (id) {
      const label = document.querySelector(`label[for="${id}"]`)
      if (label) return label.textContent || ''
    }
  }

  // For images, check alt attribute
  if (element.tagName === 'IMG') {
    return element.getAttribute('alt') || ''
  }

  // Fallback to text content
  return element.textContent || ''
}

// Danish language specific accessibility helpers
export const danishA11yMessages = {
  // Screen reader announcements
  loading: 'Indlæser',
  loaded: 'Indlæst',
  error: 'Fejl',
  success: 'Succes',
  required: 'påkrævet',
  optional: 'valgfrit',
  invalid: 'ugyldig',
  valid: 'gyldig',

  // Navigation
  navigatedTo: 'Navigeret til',
  openedDialog: 'Dialog åbnet',
  closedDialog: 'Dialog lukket',
  expandedSection: 'Sektion udvidet',
  collapsedSection: 'Sektion sammenklappet',

  // Form interactions
  fieldCleared: 'Felt ryddet',
  selectionChanged: 'Valg ændret',
  passwordShown: 'Adgangskode vist',
  passwordHidden: 'Adgangskode skjult',

  // Validation
  validationError: 'Valideringsfejl',
  requiredField: 'Dette felt er påkrævet',
  invalidEmail: 'Ugyldig email-adresse',
  invalidPhone: 'Ugyldigt telefonnummer',

  // Booking specific
  serviceSelected: 'Service valgt',
  dateSelected: 'Dato valgt',
  timeSelected: 'Tid valgt',
  bookingConfirmed: 'Booking bekræftet',
  bookingCancelled: 'Booking aflyst'
}

// Live region management
export class LiveRegionManager {
  private politeRegion: HTMLElement | null = null
  private assertiveRegion: HTMLElement | null = null

  constructor() {
    this.createLiveRegions()
  }

  private createLiveRegions() {
    // Polite region for general announcements
    this.politeRegion = document.createElement('div')
    this.politeRegion.id = 'live-region-polite'
    this.politeRegion.setAttribute('aria-live', 'polite')
    this.politeRegion.setAttribute('aria-atomic', 'true')
    this.politeRegion.className = 'sr-only'
    document.body.appendChild(this.politeRegion)

    // Assertive region for urgent announcements
    this.assertiveRegion = document.createElement('div')
    this.assertiveRegion.id = 'live-region-assertive'
    this.assertiveRegion.setAttribute('aria-live', 'assertive')
    this.assertiveRegion.setAttribute('aria-atomic', 'true')
    this.assertiveRegion.className = 'sr-only'
    document.body.appendChild(this.assertiveRegion)
  }

  announce(message: string, priority: 'polite' | 'assertive' = 'polite') {
    const region = priority === 'polite' ? this.politeRegion : this.assertiveRegion

    if (region) {
      // Clear and set new message
      region.textContent = ''
      setTimeout(() => {
        region.textContent = message
      }, 10)

      // Clear after announcement
      setTimeout(() => {
        region.textContent = ''
      }, 1000)
    }
  }

  cleanup() {
    if (this.politeRegion) {
      document.body.removeChild(this.politeRegion)
    }
    if (this.assertiveRegion) {
      document.body.removeChild(this.assertiveRegion)
    }
  }
}

// Export singleton instance
export const liveRegionManager = new LiveRegionManager()

// Axe-core integration
export async function runAxeAudit(
  element: HTMLElement = document.body,
  options?: any
): Promise<AxeResults> {
  if (typeof window === 'undefined') {
    throw new Error('Axe audit can only be run in browser environment')
  }

  const axe = await import('axe-core')
  return axe.default.run(element, options)
}

export function formatAxeResults(results: AxeResults): {
  violations: Array<{ rule: string; impact: string; description: string; nodes: number }>
  passes: number
  incomplete: number
} {
  return {
    violations: results.violations.map(violation => ({
      rule: violation.id,
      impact: violation.impact || 'unknown',
      description: violation.description,
      nodes: violation.nodes.length
    })),
    passes: results.passes.length,
    incomplete: results.incomplete.length
  }
}

// Automated accessibility testing
export class AccessibilityTester {
  private issues: string[] = []

  async runFullAudit(container: HTMLElement = document.body): Promise<{
    axeResults: AxeResults
    customChecks: {
      colorContrast: any[]
      touchTargets: any[]
      formAccessibility: any
      screenReaderContent: any[]
    }
    summary: {
      totalIssues: number
      criticalIssues: number
      isAccessible: boolean
    }
  }> {
    // Run axe-core audit
    const axeResults = await runAxeAudit(container)

    // Run custom checks
    const customChecks = {
      colorContrast: this.checkColorContrasts(container),
      touchTargets: validateTouchTargets(container),
      formAccessibility: this.checkForms(container),
      screenReaderContent: this.checkScreenReaderContent(container)
    }

    // Calculate summary
    const axeIssues = axeResults.violations.length
    const customIssues = Object.values(customChecks).flat().length
    const totalIssues = axeIssues + customIssues
    const criticalIssues = axeResults.violations.filter(v => v.impact === 'critical').length

    return {
      axeResults,
      customChecks,
      summary: {
        totalIssues,
        criticalIssues,
        isAccessible: totalIssues === 0
      }
    }
  }

  private checkColorContrasts(container: HTMLElement): any[] {
    // This would implement color contrast checking
    // For now, return empty array
    return []
  }

  private checkForms(container: HTMLElement): any {
    const forms = container.querySelectorAll('form')
    const results: any[] = []

    forms.forEach(form => {
      const validation = validateFormAccessibility(form as HTMLFormElement)
      if (!validation.isValid) {
        results.push({
          form: form,
          errors: validation.errors,
          warnings: validation.warnings
        })
      }
    })

    return results
  }

  private checkScreenReaderContent(container: HTMLElement): any[] {
    const interactiveElements = getFocusableElements(container)
    const results: any[] = []

    interactiveElements.forEach(element => {
      const validation = validateScreenReaderContent(element)
      if (validation.issues.length > 0) {
        results.push({
          element,
          issues: validation.issues,
          accessibleText: validation.accessibleText
        })
      }
    })

    return results
  }
}

export const accessibilityTester = new AccessibilityTester()