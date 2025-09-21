import { vi } from 'vitest'
import '@testing-library/jest-dom'

// Mock window.matchMedia
Object.defineProperty(window, 'matchMedia', {
  writable: true,
  value: vi.fn().mockImplementation(query => ({
    matches: false,
    media: query,
    onchange: null,
    addListener: vi.fn(), // deprecated
    removeListener: vi.fn(), // deprecated
    addEventListener: vi.fn(),
    removeEventListener: vi.fn(),
    dispatchEvent: vi.fn(),
  })),
})

// Mock IntersectionObserver
global.IntersectionObserver = vi.fn().mockImplementation(() => ({
  observe: vi.fn(),
  unobserve: vi.fn(),
  disconnect: vi.fn(),
}))

// Mock ResizeObserver
global.ResizeObserver = vi.fn().mockImplementation(() => ({
  observe: vi.fn(),
  unobserve: vi.fn(),
  disconnect: vi.fn(),
}))

// Mock scrollTo
Object.defineProperty(window, 'scrollTo', {
  writable: true,
  value: vi.fn(),
})

// Mock getBoundingClientRect
Element.prototype.getBoundingClientRect = vi.fn(() => ({
  width: 100,
  height: 44,
  top: 0,
  left: 0,
  bottom: 44,
  right: 100,
  x: 0,
  y: 0,
  toJSON: vi.fn(),
}))

// Mock focus and blur methods
HTMLElement.prototype.focus = vi.fn()
HTMLElement.prototype.blur = vi.fn()
HTMLElement.prototype.scrollIntoView = vi.fn()

// Set up DOM for accessibility testing
beforeEach(() => {
  // Create a basic HTML structure
  document.documentElement.lang = 'da'
  document.body.innerHTML = ''

  // Add viewport meta tag for responsive testing
  const viewport = document.createElement('meta')
  viewport.name = 'viewport'
  viewport.content = 'width=device-width, initial-scale=1'
  document.head.appendChild(viewport)
})

// Clean up after each test
afterEach(() => {
  document.body.innerHTML = ''
  document.head.innerHTML = ''
  vi.clearAllMocks()
})

// Global test utilities
global.fireEvent = {
  click: (element: Element) => {
    element.dispatchEvent(new MouseEvent('click', { bubbles: true }))
  },
  keyDown: (element: Element, options: { key: string }) => {
    element.dispatchEvent(new KeyboardEvent('keydown', { ...options, bubbles: true }))
  },
  input: (element: Element, options: { target: { value: string } }) => {
    const inputElement = element as HTMLInputElement
    inputElement.value = options.target.value
    element.dispatchEvent(new Event('input', { bubbles: true }))
  },
  blur: (element: Element) => {
    element.dispatchEvent(new FocusEvent('blur', { bubbles: true }))
  },
  focus: (element: Element) => {
    element.dispatchEvent(new FocusEvent('focus', { bubbles: true }))
  }
}

// Mock console methods for testing
global.console = {
  ...console,
  error: vi.fn(),
  warn: vi.fn(),
  log: vi.fn(),
}