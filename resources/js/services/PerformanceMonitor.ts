import { getCLS, getFID, getFCP, getLCP, getTTFB } from 'web-vitals'
import type { Metric } from 'web-vitals'
import Perfume from 'perfume.js'

interface PerformanceConfig {
  enabled: boolean
  apiEndpoint: string
  batchSize: number
  flushInterval: number
  debug: boolean
}

interface CustomMetric {
  name: string
  value: number
  timestamp: number
  metadata?: Record<string, any>
}

class PerformanceMonitor {
  private config: PerformanceConfig
  private metricsBuffer: CustomMetric[] = []
  private flushTimer: number | null = null
  private perfume: any

  constructor(config: Partial<PerformanceConfig> = {}) {
    this.config = {
      enabled: true,
      apiEndpoint: '/api/performance/web-vitals',
      batchSize: 10,
      flushInterval: 30000, // 30 seconds
      debug: false,
      ...config,
    }

    if (this.config.enabled) {
      this.initializeMonitoring()
    }
  }

  /**
   * Initialize performance monitoring
   */
  private initializeMonitoring(): void {
    // Initialize Web Vitals tracking
    this.initializeWebVitals()

    // Initialize Perfume.js for advanced metrics
    this.initializePerfume()

    // Track custom performance metrics
    this.initializeCustomMetrics()

    // Setup periodic flushing
    this.setupPeriodicFlush()

    // Track page lifecycle events
    this.trackPageLifecycle()
  }

  /**
   * Initialize Web Vitals tracking
   */
  private initializeWebVitals(): void {
    // Core Web Vitals
    getCLS(this.handleMetric.bind(this))
    getFID(this.handleMetric.bind(this))
    getFCP(this.handleMetric.bind(this))
    getLCP(this.handleMetric.bind(this))
    getTTFB(this.handleMetric.bind(this))

    if (this.config.debug) {
      console.log('🚀 Web Vitals monitoring initialized')
    }
  }

  /**
   * Initialize Perfume.js for advanced performance tracking
   */
  private initializePerfume(): void {
    this.perfume = new Perfume({
      resourceTiming: true,
      elementTiming: true,
      analyticsTracker: (options: any) => {
        this.trackCustomMetric('perfume_' + options.metricName, options.data, {
          type: 'perfume',
          details: options,
        })
      },
      firstPaint: true,
      firstContentfulPaint: true,
      firstInputDelay: true,
      largestContentfulPaint: true,
      navigationTiming: true,
      storageEstimate: true,
    })
  }

  /**
   * Initialize custom performance metrics
   */
  private initializeCustomMetrics(): void {
    // Track Vue component rendering times
    this.trackVuePerformance()

    // Track API request performance
    this.trackAPIPerformance()

    // Track user interactions
    this.trackUserInteractions()

    // Track resource loading
    this.trackResourceLoading()
  }

  /**
   * Handle Web Vitals metrics
   */
  private handleMetric(metric: Metric): void {
    const customMetric: CustomMetric = {
      name: metric.name,
      value: metric.value,
      timestamp: Date.now(),
      metadata: {
        id: metric.id,
        rating: this.getMetricRating(metric.name, metric.value),
        navigationType: metric.navigationType,
        url: window.location.href,
        userAgent: navigator.userAgent,
      },
    }

    this.addToBuffer(customMetric)

    if (this.config.debug) {
      console.log(`📊 ${metric.name}: ${metric.value}`, metric)
    }
  }

  /**
   * Track custom metric
   */
  public trackCustomMetric(
    name: string,
    value: number,
    metadata?: Record<string, any>
  ): void {
    const metric: CustomMetric = {
      name,
      value,
      timestamp: Date.now(),
      metadata: {
        url: window.location.href,
        ...metadata,
      },
    }

    this.addToBuffer(metric)
  }

  /**
   * Track Vue component performance
   */
  private trackVuePerformance(): void {
    // This would integrate with Vue's performance hooks
    // For now, we'll create a simple wrapper for component timing

    window.addEventListener('vue:component:render:start', ((event: CustomEvent) => {
      const componentName = event.detail.name
      performance.mark(`vue-component-${componentName}-start`)
    }) as EventListener)

    window.addEventListener('vue:component:render:end', ((event: CustomEvent) => {
      const componentName = event.detail.name
      performance.mark(`vue-component-${componentName}-end`)

      try {
        performance.measure(
          `vue-component-${componentName}`,
          `vue-component-${componentName}-start`,
          `vue-component-${componentName}-end`
        )

        const measure = performance.getEntriesByName(`vue-component-${componentName}`)[0]
        if (measure) {
          this.trackCustomMetric('vue_component_render', measure.duration, {
            component: componentName,
            type: 'vue_performance',
          })
        }
      } catch (error) {
        // Ignore measurement errors
      }
    }) as EventListener)
  }

  /**
   * Track API request performance
   */
  private trackAPIPerformance(): void {
    // Intercept fetch requests
    const originalFetch = window.fetch
    window.fetch = async (...args) => {
      const startTime = performance.now()
      const url = args[0] instanceof Request ? args[0].url : args[0]

      try {
        const response = await originalFetch(...args)
        const endTime = performance.now()
        const duration = endTime - startTime

        this.trackCustomMetric('api_request', duration, {
          url: typeof url === 'string' ? url : url?.toString(),
          status: response.status,
          ok: response.ok,
          type: 'api_performance',
        })

        return response
      } catch (error) {
        const endTime = performance.now()
        const duration = endTime - startTime

        this.trackCustomMetric('api_request', duration, {
          url: typeof url === 'string' ? url : url?.toString(),
          error: true,
          type: 'api_performance',
        })

        throw error
      }
    }
  }

  /**
   * Track user interactions
   */
  private trackUserInteractions(): void {
    // Track click interactions
    document.addEventListener('click', (event) => {
      const target = event.target as HTMLElement
      const elementType = target.tagName.toLowerCase()
      const elementId = target.id
      const elementClass = target.className

      this.trackCustomMetric('user_interaction', Date.now(), {
        type: 'click',
        elementType,
        elementId,
        elementClass,
        timestamp: Date.now(),
      })
    })

    // Track form submissions
    document.addEventListener('submit', (event) => {
      const form = event.target as HTMLFormElement
      const formId = form.id
      const formAction = form.action

      this.trackCustomMetric('form_submission', Date.now(), {
        type: 'form_submit',
        formId,
        formAction,
        timestamp: Date.now(),
      })
    })
  }

  /**
   * Track resource loading performance
   */
  private trackResourceLoading(): void {
    // Use Performance Observer to track resource timing
    if ('PerformanceObserver' in window) {
      const observer = new PerformanceObserver((list) => {
        for (const entry of list.getEntries()) {
          if (entry.entryType === 'resource') {
            const resourceEntry = entry as PerformanceResourceTiming

            this.trackCustomMetric('resource_loading', resourceEntry.duration, {
              type: 'resource',
              name: resourceEntry.name,
              initiatorType: resourceEntry.initiatorType,
              transferSize: resourceEntry.transferSize,
              encodedBodySize: resourceEntry.encodedBodySize,
              decodedBodySize: resourceEntry.decodedBodySize,
            })
          }
        }
      })

      observer.observe({ entryTypes: ['resource'] })
    }
  }

  /**
   * Track page lifecycle events
   */
  private trackPageLifecycle(): void {
    // Track page visibility changes
    document.addEventListener('visibilitychange', () => {
      this.trackCustomMetric('page_visibility', Date.now(), {
        type: 'lifecycle',
        visible: !document.hidden,
        timestamp: Date.now(),
      })
    })

    // Track page unload
    window.addEventListener('beforeunload', () => {
      this.flush() // Ensure metrics are sent before page unload
    })

    // Track page load complete
    window.addEventListener('load', () => {
      this.trackCustomMetric('page_load_complete', Date.now(), {
        type: 'lifecycle',
        timestamp: Date.now(),
      })
    })
  }

  /**
   * Setup periodic metric flushing
   */
  private setupPeriodicFlush(): void {
    this.flushTimer = window.setInterval(() => {
      this.flush()
    }, this.config.flushInterval)
  }

  /**
   * Add metric to buffer
   */
  private addToBuffer(metric: CustomMetric): void {
    this.metricsBuffer.push(metric)

    if (this.metricsBuffer.length >= this.config.batchSize) {
      this.flush()
    }
  }

  /**
   * Flush metrics to server
   */
  public async flush(): Promise<void> {
    if (this.metricsBuffer.length === 0) {
      return
    }

    const metricsToSend = [...this.metricsBuffer]
    this.metricsBuffer = []

    try {
      const response = await fetch(this.config.apiEndpoint, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify({
          metrics: metricsToSend,
          timestamp: Date.now(),
          url: window.location.href,
          userAgent: navigator.userAgent,
        }),
      })

      if (!response.ok) {
        throw new Error(`HTTP ${response.status}: ${response.statusText}`)
      }

      if (this.config.debug) {
        console.log(`📤 Sent ${metricsToSend.length} performance metrics`)
      }
    } catch (error) {
      if (this.config.debug) {
        console.error('❌ Failed to send performance metrics:', error)
      }

      // Re-add metrics to buffer for retry (with a limit to prevent memory issues)
      if (this.metricsBuffer.length < 100) {
        this.metricsBuffer.unshift(...metricsToSend)
      }
    }
  }

  /**
   * Get metric rating based on Web Vitals thresholds
   */
  private getMetricRating(name: string, value: number): 'good' | 'needs-improvement' | 'poor' {
    const thresholds = {
      CLS: { good: 0.1, poor: 0.25 },
      FID: { good: 100, poor: 300 },
      FCP: { good: 1800, poor: 3000 },
      LCP: { good: 2500, poor: 4000 },
      TTFB: { good: 800, poor: 1800 },
    }

    const threshold = thresholds[name as keyof typeof thresholds]
    if (!threshold) return 'good'

    if (value <= threshold.good) return 'good'
    if (value <= threshold.poor) return 'needs-improvement'
    return 'poor'
  }

  /**
   * Start monitoring (if not already started)
   */
  public start(): void {
    if (!this.config.enabled) {
      this.config.enabled = true
      this.initializeMonitoring()
    }
  }

  /**
   * Stop monitoring
   */
  public stop(): void {
    this.config.enabled = false

    if (this.flushTimer) {
      clearInterval(this.flushTimer)
      this.flushTimer = null
    }

    // Flush any remaining metrics
    this.flush()
  }

  /**
   * Get current performance summary
   */
  public getPerformanceSummary(): Record<string, any> {
    const navigation = performance.getEntriesByType('navigation')[0] as PerformanceNavigationTiming

    return {
      loadTime: navigation?.loadEventEnd - navigation?.loadEventStart,
      domContentLoaded: navigation?.domContentLoadedEventEnd - navigation?.domContentLoadedEventStart,
      timeToFirstByte: navigation?.responseStart - navigation?.requestStart,
      memoryUsage: (performance as any).memory ? {
        used: (performance as any).memory.usedJSHeapSize,
        total: (performance as any).memory.totalJSHeapSize,
        limit: (performance as any).memory.jsHeapSizeLimit,
      } : null,
      connectionType: (navigator as any).connection?.effectiveType,
      bufferSize: this.metricsBuffer.length,
    }
  }
}

// Create singleton instance
const performanceMonitor = new PerformanceMonitor({
  enabled: import.meta.env.VITE_PERFORMANCE_MONITORING === 'true',
  debug: import.meta.env.DEV,
})

export default performanceMonitor
export { PerformanceMonitor, type PerformanceConfig, type CustomMetric }