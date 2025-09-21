import { ref, onMounted, onUnmounted, nextTick } from 'vue'

/**
 * Accessibility utilities and helpers for WCAG 2.1 AA compliance
 */

// Focus management
export function useFocusManagement() {
  const focusHistory = ref<HTMLElement[]>([])
  let lastActiveElement: HTMLElement | null = null

  function saveFocus() {
    lastActiveElement = document.activeElement as HTMLElement
    if (lastActiveElement) {
      focusHistory.value.push(lastActiveElement)
    }
  }

  function restoreFocus() {
    if (lastActiveElement && lastActiveElement.focus) {
      lastActiveElement.focus()
    } else if (focusHistory.value.length > 0) {
      const element = focusHistory.value.pop()
      if (element && element.focus) {
        element.focus()
      }
    }
  }

  function focusElement(element: HTMLElement | string, preventScroll = false) {
    const el = typeof element === 'string'
      ? document.querySelector(element) as HTMLElement
      : element

    if (el) {
      el.focus({ preventScroll })
      return true
    }
    return false
  }

  function focusFirstElement(container: HTMLElement | string) {
    const containerEl = typeof container === 'string'
      ? document.querySelector(container) as HTMLElement
      : container

    if (!containerEl) return false

    const focusableElements = getFocusableElements(containerEl)
    if (focusableElements.length > 0) {
      focusableElements[0].focus()
      return true
    }
    return false
  }

  function focusLastElement(container: HTMLElement | string) {
    const containerEl = typeof container === 'string'
      ? document.querySelector(container) as HTMLElement
      : container

    if (!containerEl) return false

    const focusableElements = getFocusableElements(containerEl)
    if (focusableElements.length > 0) {
      focusableElements[focusableElements.length - 1].focus()
      return true
    }
    return false
  }

  return {
    focusHistory,
    saveFocus,
    restoreFocus,
    focusElement,
    focusFirstElement,
    focusLastElement
  }
}

// Screen reader announcements
export function useScreenReaderAnnouncements() {
  const liveRegionId = 'sr-live-region'

  function createLiveRegion() {
    if (!document.getElementById(liveRegionId)) {
      const liveRegion = document.createElement('div')
      liveRegion.id = liveRegionId
      liveRegion.setAttribute('aria-live', 'polite')
      liveRegion.setAttribute('aria-atomic', 'true')
      liveRegion.className = 'sr-only'
      document.body.appendChild(liveRegion)
    }
  }

  function announce(message: string, priority: 'polite' | 'assertive' = 'polite') {
    createLiveRegion()
    const liveRegion = document.getElementById(liveRegionId)

    if (liveRegion) {
      liveRegion.setAttribute('aria-live', priority)
      liveRegion.textContent = message

      // Clear after announcement
      setTimeout(() => {
        liveRegion.textContent = ''
      }, 1000)
    }
  }

  function announceNavigation(pageName: string) {
    announce(`Navigeret til ${pageName}`)
  }

  function announceError(error: string) {
    announce(`Fejl: ${error}`, 'assertive')
  }

  function announceSuccess(message: string) {
    announce(`Succes: ${message}`)
  }

  function announceLoading(message: string = 'Indlæser...') {
    announce(message)
  }

  onMounted(() => {
    createLiveRegion()
  })

  return {
    announce,
    announceNavigation,
    announceError,
    announceSuccess,
    announceLoading
  }
}

// Keyboard navigation
export function useKeyboardNavigation() {
  function handleArrowNavigation(
    event: KeyboardEvent,
    elements: HTMLElement[],
    currentIndex: number,
    orientation: 'horizontal' | 'vertical' | 'both' = 'both'
  ) {
    const { key } = event
    let newIndex = currentIndex

    if (orientation === 'horizontal' || orientation === 'both') {
      if (key === 'ArrowRight') {
        newIndex = (currentIndex + 1) % elements.length
        event.preventDefault()
      } else if (key === 'ArrowLeft') {
        newIndex = currentIndex === 0 ? elements.length - 1 : currentIndex - 1
        event.preventDefault()
      }
    }

    if (orientation === 'vertical' || orientation === 'both') {
      if (key === 'ArrowDown') {
        newIndex = (currentIndex + 1) % elements.length
        event.preventDefault()
      } else if (key === 'ArrowUp') {
        newIndex = currentIndex === 0 ? elements.length - 1 : currentIndex - 1
        event.preventDefault()
      }
    }

    if (key === 'Home') {
      newIndex = 0
      event.preventDefault()
    } else if (key === 'End') {
      newIndex = elements.length - 1
      event.preventDefault()
    }

    if (newIndex !== currentIndex && elements[newIndex]) {
      elements[newIndex].focus()
      return newIndex
    }

    return currentIndex
  }

  function trapFocus(container: HTMLElement, event: KeyboardEvent) {
    if (event.key !== 'Tab') return

    const focusableElements = getFocusableElements(container)
    if (focusableElements.length === 0) return

    const firstElement = focusableElements[0]
    const lastElement = focusableElements[focusableElements.length - 1]

    if (event.shiftKey) {
      if (document.activeElement === firstElement) {
        event.preventDefault()
        lastElement.focus()
      }
    } else {
      if (document.activeElement === lastElement) {
        event.preventDefault()
        firstElement.focus()
      }
    }
  }

  return {
    handleArrowNavigation,
    trapFocus
  }
}

// Color contrast and theme utilities
export function useColorContrast() {
  const isHighContrast = ref(false)
  const prefersReducedMotion = ref(false)
  const prefersDarkMode = ref(false)

  function checkHighContrast() {
    if (typeof window !== 'undefined') {
      isHighContrast.value = window.matchMedia('(prefers-contrast: high)').matches
    }
  }

  function checkReducedMotion() {
    if (typeof window !== 'undefined') {
      prefersReducedMotion.value = window.matchMedia('(prefers-reduced-motion: reduce)').matches
    }
  }

  function checkDarkMode() {
    if (typeof window !== 'undefined') {
      prefersDarkMode.value = window.matchMedia('(prefers-color-scheme: dark)').matches
    }
  }

  function calculateContrastRatio(color1: string, color2: string): number {
    // Basic contrast ratio calculation
    // This is a simplified version - for production, use a proper color library
    const getLuminance = (color: string) => {
      // Remove # if present
      const hex = color.replace('#', '')
      const r = parseInt(hex.substr(0, 2), 16) / 255
      const g = parseInt(hex.substr(2, 2), 16) / 255
      const b = parseInt(hex.substr(4, 2), 16) / 255

      const sRGB = [r, g, b].map(c => {
        return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4)
      })

      return 0.2126 * sRGB[0] + 0.7152 * sRGB[1] + 0.0722 * sRGB[2]
    }

    const lum1 = getLuminance(color1)
    const lum2 = getLuminance(color2)
    const lighter = Math.max(lum1, lum2)
    const darker = Math.min(lum1, lum2)

    return (lighter + 0.05) / (darker + 0.05)
  }

  function meetWCAGStandard(contrastRatio: number, level: 'AA' | 'AAA' = 'AA', isLargeText = false): boolean {
    if (level === 'AA') {
      return isLargeText ? contrastRatio >= 3 : contrastRatio >= 4.5
    } else {
      return isLargeText ? contrastRatio >= 4.5 : contrastRatio >= 7
    }
  }

  onMounted(() => {
    checkHighContrast()
    checkReducedMotion()
    checkDarkMode()

    // Listen for changes
    if (typeof window !== 'undefined') {
      const highContrastMedia = window.matchMedia('(prefers-contrast: high)')
      const reducedMotionMedia = window.matchMedia('(prefers-reduced-motion: reduce)')
      const darkModeMedia = window.matchMedia('(prefers-color-scheme: dark)')

      highContrastMedia.addEventListener('change', checkHighContrast)
      reducedMotionMedia.addEventListener('change', checkReducedMotion)
      darkModeMedia.addEventListener('change', checkDarkMode)

      onUnmounted(() => {
        highContrastMedia.removeEventListener('change', checkHighContrast)
        reducedMotionMedia.removeEventListener('change', checkReducedMotion)
        darkModeMedia.removeEventListener('change', checkDarkMode)
      })
    }
  })

  return {
    isHighContrast,
    prefersReducedMotion,
    prefersDarkMode,
    calculateContrastRatio,
    meetWCAGStandard
  }
}

// Form accessibility utilities
export function useFormAccessibility() {
  function generateId(prefix: string = 'field'): string {
    return `${prefix}-${Math.random().toString(36).substr(2, 9)}`
  }

  function associateLabel(inputId: string, labelId: string, descriptionId?: string, errorId?: string) {
    const input = document.getElementById(inputId)
    if (!input) return

    let ariaLabelledBy = labelId
    let ariaDescribedBy = ''

    if (descriptionId) {
      ariaDescribedBy += descriptionId
    }

    if (errorId) {
      if (ariaDescribedBy) ariaDescribedBy += ' '
      ariaDescribedBy += errorId
    }

    input.setAttribute('aria-labelledby', ariaLabelledBy)
    if (ariaDescribedBy) {
      input.setAttribute('aria-describedby', ariaDescribedBy)
    }
  }

  function announceValidationError(fieldName: string, error: string) {
    const { announce } = useScreenReaderAnnouncements()
    announce(`Fejl i ${fieldName}: ${error}`, 'assertive')
  }

  function announceValidationSuccess(fieldName: string) {
    const { announce } = useScreenReaderAnnouncements()
    announce(`${fieldName} er gyldigt`)
  }

  return {
    generateId,
    associateLabel,
    announceValidationError,
    announceValidationSuccess
  }
}

// Modal accessibility
export function useModalAccessibility() {
  const { saveFocus, restoreFocus } = useFocusManagement()
  const { trapFocus } = useKeyboardNavigation()

  function openModal(modalElement: HTMLElement) {
    saveFocus()

    // Set modal attributes
    modalElement.setAttribute('role', 'dialog')
    modalElement.setAttribute('aria-modal', 'true')

    // Focus first focusable element in modal
    nextTick(() => {
      const focusableElements = getFocusableElements(modalElement)
      if (focusableElements.length > 0) {
        focusableElements[0].focus()
      }
    })

    // Add body scroll lock
    document.body.style.overflow = 'hidden'
    document.body.setAttribute('aria-hidden', 'true')
  }

  function closeModal(modalElement: HTMLElement) {
    restoreFocus()

    // Remove body scroll lock
    document.body.style.overflow = ''
    document.body.removeAttribute('aria-hidden')
  }

  function handleModalKeydown(event: KeyboardEvent, modalElement: HTMLElement, onClose: () => void) {
    if (event.key === 'Escape') {
      event.preventDefault()
      onClose()
    } else if (event.key === 'Tab') {
      trapFocus(modalElement, event)
    }
  }

  return {
    openModal,
    closeModal,
    handleModalKeydown
  }
}

// Utility functions
export function getFocusableElements(container: HTMLElement): HTMLElement[] {
  const focusableSelectors = [
    'a[href]',
    'button:not([disabled])',
    'input:not([disabled])',
    'select:not([disabled])',
    'textarea:not([disabled])',
    '[tabindex]:not([tabindex="-1"])',
    '[contenteditable="true"]'
  ].join(', ')

  return Array.from(container.querySelectorAll(focusableSelectors)) as HTMLElement[]
}

export function isElementVisible(element: HTMLElement): boolean {
  const rect = element.getBoundingClientRect()
  return (
    rect.width > 0 &&
    rect.height > 0 &&
    window.getComputedStyle(element).visibility !== 'hidden' &&
    window.getComputedStyle(element).display !== 'none'
  )
}

export function generateAriaLabel(parts: (string | undefined | null)[]): string {
  return parts.filter(Boolean).join(', ')
}

// Skip links utilities
export function useSkipLinks() {
  function addSkipLink(target: string, text: string, position: 'first' | 'before-target' = 'first') {
    const skipLink = document.createElement('a')
    skipLink.href = `#${target}`
    skipLink.className = 'skip-link'
    skipLink.textContent = text
    skipLink.addEventListener('click', (e) => {
      e.preventDefault()
      const targetElement = document.getElementById(target)
      if (targetElement) {
        targetElement.setAttribute('tabindex', '-1')
        targetElement.focus()
        setTimeout(() => {
          targetElement.removeAttribute('tabindex')
        }, 100)
      }
    })

    if (position === 'first') {
      document.body.insertBefore(skipLink, document.body.firstChild)
    } else {
      const targetElement = document.getElementById(target)
      if (targetElement) {
        targetElement.parentNode?.insertBefore(skipLink, targetElement)
      }
    }
  }

  function createSkipNavigation() {
    const skipLinks = [
      { target: 'main-content', text: 'Spring til hovedindhold' },
      { target: 'main-navigation', text: 'Spring til navigation' },
      { target: 'search', text: 'Spring til søgning' }
    ]

    skipLinks.forEach(link => {
      if (document.getElementById(link.target)) {
        addSkipLink(link.target, link.text)
      }
    })
  }

  return {
    addSkipLink,
    createSkipNavigation
  }
}

// Resize text utilities
export function useTextResize() {
  const textScale = ref(1)
  const maxScale = 2 // 200% as per WCAG
  const minScale = 0.8
  const scaleStep = 0.1

  function increaseTextSize() {
    if (textScale.value < maxScale) {
      textScale.value = Math.min(textScale.value + scaleStep, maxScale)
      applyTextScale()
    }
  }

  function decreaseTextSize() {
    if (textScale.value > minScale) {
      textScale.value = Math.max(textScale.value - scaleStep, minScale)
      applyTextScale()
    }
  }

  function resetTextSize() {
    textScale.value = 1
    applyTextScale()
  }

  function applyTextScale() {
    document.documentElement.style.fontSize = `${textScale.value * 100}%`
    localStorage.setItem('text-scale', textScale.value.toString())
  }

  function loadSavedTextScale() {
    const saved = localStorage.getItem('text-scale')
    if (saved) {
      textScale.value = parseFloat(saved)
      applyTextScale()
    }
  }

  onMounted(() => {
    loadSavedTextScale()
  })

  return {
    textScale,
    increaseTextSize,
    decreaseTextSize,
    resetTextSize
  }
}