/**
 * Frontend Performance Tracking Service
 * Monitors client-side performance metrics and reports to the backend
 */

import { getCLS, getFCP, getFID, getLCP, getTTFB } from 'web-vitals';

interface PerformanceMetric {
  name: string;
  value: number;
  rating: 'good' | 'needs-improvement' | 'poor';
  timestamp: number;
  url: string;
  userAgent: string;
  connectionType?: string;
  deviceMemory?: number;
  navigationType?: string;
}

interface PerformanceData {
  metrics: PerformanceMetric[];
  pageLoad: PageLoadMetrics;
  userInteraction: InteractionMetrics;
  resourceLoading: ResourceMetrics;
  errors: ErrorMetrics[];
}

interface PageLoadMetrics {
  domContentLoaded: number;
  windowLoad: number;
  firstPaint: number;
  firstContentfulPaint: number;
  largestContentfulPaint: number;
  timeToInteractive: number;
  cumulativeLayoutShift: number;
  firstInputDelay: number;
}

interface InteractionMetrics {
  totalClicks: number;
  totalKeystrokes: number;
  averageResponseTime: number;
  slowInteractions: number;
}

interface ResourceMetrics {
  totalResources: number;
  slowResources: ResourceTiming[];
  totalSize: number;
  cacheHitRatio: number;
}

interface ResourceTiming {
  name: string;
  duration: number;
  size: number;
  type: string;
}

interface ErrorMetrics {
  type: 'javascript' | 'network' | 'resource';
  message: string;
  stack?: string;
  url: string;
  line?: number;
  column?: number;
  timestamp: number;
}

class PerformanceTracker {
  private metrics: PerformanceMetric[] = [];
  private errors: ErrorMetrics[] = [];
  private interactions: number[] = [];
  private slowResourceThreshold = 2000; // 2 seconds
  private slowInteractionThreshold = 100; // 100ms
  private reportingInterval = 30000; // 30 seconds
  private isTracking = false;
  private reportingTimer?: number;

  constructor() {
    this.init();
  }

  /**
   * Initialize performance tracking
   */
  private init(): void {
    if (typeof window === 'undefined') {
      return; // Don't track in SSR environment
    }

    this.setupWebVitalsTracking();
    this.setupCustomMetricsTracking();
    this.setupErrorTracking();
    this.setupUserInteractionTracking();
    this.setupResourceTracking();
    this.startReporting();

    this.isTracking = true;
  }

  /**
   * Setup Web Vitals tracking
   */
  private setupWebVitalsTracking(): void {
    // Cumulative Layout Shift
    getCLS((metric) => {
      this.recordMetric({
        name: 'CLS',
        value: metric.value,
        rating: metric.rating,
        timestamp: Date.now(),
        url: window.location.href,
        userAgent: navigator.userAgent
      });
    });

    // First Contentful Paint
    getFCP((metric) => {
      this.recordMetric({
        name: 'FCP',
        value: metric.value,
        rating: metric.rating,
        timestamp: Date.now(),
        url: window.location.href,
        userAgent: navigator.userAgent
      });
    });

    // First Input Delay
    getFID((metric) => {
      this.recordMetric({
        name: 'FID',
        value: metric.value,
        rating: metric.rating,
        timestamp: Date.now(),
        url: window.location.href,
        userAgent: navigator.userAgent
      });
    });

    // Largest Contentful Paint
    getLCP((metric) => {
      this.recordMetric({
        name: 'LCP',
        value: metric.value,
        rating: metric.rating,
        timestamp: Date.now(),
        url: window.location.href,
        userAgent: navigator.userAgent
      });
    });

    // Time to First Byte
    getTTFB((metric) => {
      this.recordMetric({
        name: 'TTFB',
        value: metric.value,
        rating: metric.rating,
        timestamp: Date.now(),
        url: window.location.href,
        userAgent: navigator.userAgent
      });
    });
  }

  /**
   * Setup custom metrics tracking
   */
  private setupCustomMetricsTracking(): void {
    // Track page load events
    window.addEventListener('load', () => {
      const timing = performance.timing;
      const navigation = performance.navigation;

      this.recordMetric({
        name: 'page_load_time',
        value: timing.loadEventEnd - timing.navigationStart,
        rating: this.calculateRating(timing.loadEventEnd - timing.navigationStart, 2000, 4000),
        timestamp: Date.now(),
        url: window.location.href,
        userAgent: navigator.userAgent,
        navigationType: this.getNavigationType(navigation.type)
      });

      this.recordMetric({
        name: 'dom_content_loaded',
        value: timing.domContentLoadedEventEnd - timing.navigationStart,
        rating: this.calculateRating(timing.domContentLoadedEventEnd - timing.navigationStart, 1500, 3000),
        timestamp: Date.now(),
        url: window.location.href,
        userAgent: navigator.userAgent
      });
    });

    // Track Vue component mounting time
    this.trackVuePerformance();

    // Track API response times
    this.trackApiPerformance();
  }

  /**
   * Setup error tracking
   */
  private setupErrorTracking(): void {
    // JavaScript errors
    window.addEventListener('error', (event) => {
      this.recordError({
        type: 'javascript',
        message: event.message,
        stack: event.error?.stack,
        url: event.filename || window.location.href,
        line: event.lineno,
        column: event.colno,
        timestamp: Date.now()
      });
    });

    // Unhandled promise rejections
    window.addEventListener('unhandledrejection', (event) => {
      this.recordError({
        type: 'javascript',
        message: `Unhandled promise rejection: ${event.reason}`,
        url: window.location.href,
        timestamp: Date.now()
      });
    });

    // Resource loading errors
    window.addEventListener('error', (event) => {
      if (event.target !== window) {
        this.recordError({
          type: 'resource',
          message: `Failed to load resource: ${(event.target as any)?.src || (event.target as any)?.href}`,
          url: window.location.href,
          timestamp: Date.now()
        });
      }
    }, true);
  }

  /**
   * Setup user interaction tracking
   */
  private setupUserInteractionTracking(): void {
    let clickCount = 0;
    let keystrokeCount = 0;

    // Track clicks
    document.addEventListener('click', (event) => {
      const startTime = performance.now();
      clickCount++;

      // Measure interaction response time
      requestAnimationFrame(() => {
        const responseTime = performance.now() - startTime;
        this.interactions.push(responseTime);

        if (responseTime > this.slowInteractionThreshold) {
          this.recordMetric({
            name: 'slow_interaction',
            value: responseTime,
            rating: 'poor',
            timestamp: Date.now(),
            url: window.location.href,
            userAgent: navigator.userAgent
          });
        }
      });
    });

    // Track keystrokes
    document.addEventListener('keydown', () => {
      keystrokeCount++;
    });

    // Report interaction stats periodically
    setInterval(() => {
      if (this.interactions.length > 0) {
        const avgResponseTime = this.interactions.reduce((a, b) => a + b, 0) / this.interactions.length;
        const slowInteractions = this.interactions.filter(time => time > this.slowInteractionThreshold).length;

        this.recordMetric({
          name: 'interaction_stats',
          value: avgResponseTime,
          rating: this.calculateRating(avgResponseTime, 50, 100),
          timestamp: Date.now(),
          url: window.location.href,
          userAgent: navigator.userAgent
        });

        // Reset for next interval
        this.interactions = [];
      }
    }, 60000); // Every minute
  }

  /**
   * Setup resource loading tracking
   */
  private setupResourceTracking(): void {
    // Use PerformanceObserver to track resource timing
    if ('PerformanceObserver' in window) {
      const observer = new PerformanceObserver((list) => {
        const entries = list.getEntries();

        entries.forEach((entry) => {
          if (entry.entryType === 'resource') {
            const resourceEntry = entry as PerformanceResourceTiming;
            const duration = resourceEntry.responseEnd - resourceEntry.requestStart;

            if (duration > this.slowResourceThreshold) {
              this.recordMetric({
                name: 'slow_resource',
                value: duration,
                rating: 'poor',
                timestamp: Date.now(),
                url: window.location.href,
                userAgent: navigator.userAgent
              });
            }
          }
        });
      });

      observer.observe({ entryTypes: ['resource'] });
    }
  }

  /**
   * Track Vue.js component performance
   */
  private trackVuePerformance(): void {
    // This would be integrated with Vue DevTools or custom Vue performance hooks
    // For now, we'll track route changes and component mounting
    if (typeof window !== 'undefined' && (window as any).Vue) {
      const startTime = performance.now();

      // Track route changes (assuming Vue Router)
      window.addEventListener('popstate', () => {
        const routeChangeTime = performance.now() - startTime;

        this.recordMetric({
          name: 'route_change_time',
          value: routeChangeTime,
          rating: this.calculateRating(routeChangeTime, 500, 1000),
          timestamp: Date.now(),
          url: window.location.href,
          userAgent: navigator.userAgent
        });
      });
    }
  }

  /**
   * Track API performance
   */
  private trackApiPerformance(): void {
    // Intercept fetch requests
    const originalFetch = window.fetch;

    window.fetch = async (...args) => {
      const startTime = performance.now();
      const url = typeof args[0] === 'string' ? args[0] : args[0].url;

      try {
        const response = await originalFetch(...args);
        const endTime = performance.now();
        const duration = endTime - startTime;

        this.recordMetric({
          name: 'api_response_time',
          value: duration,
          rating: this.calculateRating(duration, 200, 500),
          timestamp: Date.now(),
          url: window.location.href,
          userAgent: navigator.userAgent
        });

        return response;
      } catch (error) {
        this.recordError({
          type: 'network',
          message: `API request failed: ${url}`,
          url: window.location.href,
          timestamp: Date.now()
        });
        throw error;
      }
    };

    // Intercept XMLHttpRequest
    const originalXHROpen = XMLHttpRequest.prototype.open;
    const originalXHRSend = XMLHttpRequest.prototype.send;

    XMLHttpRequest.prototype.open = function(method, url, ...args) {
      (this as any)._startTime = performance.now();
      (this as any)._url = url;
      return originalXHROpen.call(this, method, url, ...args);
    };

    XMLHttpRequest.prototype.send = function(...args) {
      this.addEventListener('loadend', () => {
        const duration = performance.now() - (this as any)._startTime;

        if ((this as any)._url) {
          window.performanceTracker?.recordMetric({
            name: 'xhr_response_time',
            value: duration,
            rating: window.performanceTracker?.calculateRating(duration, 200, 500) || 'good',
            timestamp: Date.now(),
            url: window.location.href,
            userAgent: navigator.userAgent
          });
        }
      });

      return originalXHRSend.call(this, ...args);
    };
  }

  /**
   * Record a performance metric
   */
  public recordMetric(metric: PerformanceMetric): void {
    this.metrics.push(metric);

    // Log critical metrics immediately
    if (metric.rating === 'poor' && ['LCP', 'FID', 'CLS'].includes(metric.name)) {
      console.warn(`Poor ${metric.name} detected:`, metric.value);
    }
  }

  /**
   * Record an error
   */
  public recordError(error: ErrorMetrics): void {
    this.errors.push(error);
    console.error('Performance tracker recorded error:', error);
  }

  /**
   * Start periodic reporting
   */
  private startReporting(): void {
    this.reportingTimer = window.setInterval(() => {
      this.reportPerformanceData();
    }, this.reportingInterval);
  }

  /**
   * Report performance data to backend
   */
  private async reportPerformanceData(): Promise<void> {
    if (this.metrics.length === 0 && this.errors.length === 0) {
      return;
    }

    const performanceData: PerformanceData = {
      metrics: [...this.metrics],
      pageLoad: this.getPageLoadMetrics(),
      userInteraction: this.getUserInteractionMetrics(),
      resourceLoading: this.getResourceMetrics(),
      errors: [...this.errors]
    };

    try {
      await fetch('/api/admin/performance/report-frontend', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-Requested-With': 'XMLHttpRequest'
        },
        body: JSON.stringify(performanceData)
      });

      // Clear reported data
      this.metrics = [];
      this.errors = [];

    } catch (error) {
      console.error('Failed to report performance data:', error);
    }
  }

  /**
   * Get page load metrics
   */
  private getPageLoadMetrics(): PageLoadMetrics {
    const timing = performance.timing;

    return {
      domContentLoaded: timing.domContentLoadedEventEnd - timing.navigationStart,
      windowLoad: timing.loadEventEnd - timing.navigationStart,
      firstPaint: this.getMetricValue('FP') || 0,
      firstContentfulPaint: this.getMetricValue('FCP') || 0,
      largestContentfulPaint: this.getMetricValue('LCP') || 0,
      timeToInteractive: this.estimateTimeToInteractive(),
      cumulativeLayoutShift: this.getMetricValue('CLS') || 0,
      firstInputDelay: this.getMetricValue('FID') || 0
    };
  }

  /**
   * Get user interaction metrics
   */
  private getUserInteractionMetrics(): InteractionMetrics {
    const totalInteractions = this.interactions.length;
    const averageResponseTime = totalInteractions > 0
      ? this.interactions.reduce((a, b) => a + b, 0) / totalInteractions
      : 0;
    const slowInteractions = this.interactions.filter(time => time > this.slowInteractionThreshold).length;

    return {
      totalClicks: 0, // Would be tracked separately
      totalKeystrokes: 0, // Would be tracked separately
      averageResponseTime,
      slowInteractions
    };
  }

  /**
   * Get resource loading metrics
   */
  private getResourceMetrics(): ResourceMetrics {
    const resources = performance.getEntriesByType('resource') as PerformanceResourceTiming[];
    const slowResources: ResourceTiming[] = [];
    let totalSize = 0;

    resources.forEach(resource => {
      const duration = resource.responseEnd - resource.requestStart;
      const size = resource.transferSize || 0;
      totalSize += size;

      if (duration > this.slowResourceThreshold) {
        slowResources.push({
          name: resource.name,
          duration,
          size,
          type: this.getResourceType(resource.name)
        });
      }
    });

    return {
      totalResources: resources.length,
      slowResources,
      totalSize,
      cacheHitRatio: this.calculateCacheHitRatio(resources)
    };
  }

  /**
   * Calculate rating based on thresholds
   */
  public calculateRating(value: number, goodThreshold: number, poorThreshold: number): 'good' | 'needs-improvement' | 'poor' {
    if (value <= goodThreshold) return 'good';
    if (value <= poorThreshold) return 'needs-improvement';
    return 'poor';
  }

  /**
   * Get metric value by name
   */
  private getMetricValue(name: string): number | undefined {
    const metric = this.metrics.find(m => m.name === name);
    return metric?.value;
  }

  /**
   * Estimate Time to Interactive
   */
  private estimateTimeToInteractive(): number {
    // Simplified TTI estimation
    const timing = performance.timing;
    return timing.domContentLoadedEventEnd - timing.navigationStart + 1000; // Rough estimate
  }

  /**
   * Get navigation type string
   */
  private getNavigationType(type: number): string {
    switch (type) {
      case 0: return 'navigate';
      case 1: return 'reload';
      case 2: return 'back_forward';
      default: return 'unknown';
    }
  }

  /**
   * Get resource type from URL
   */
  private getResourceType(url: string): string {
    if (url.includes('.js')) return 'script';
    if (url.includes('.css')) return 'stylesheet';
    if (url.match(/\.(jpg|jpeg|png|gif|webp|svg)$/i)) return 'image';
    if (url.includes('api/')) return 'api';
    return 'other';
  }

  /**
   * Calculate cache hit ratio
   */
  private calculateCacheHitRatio(resources: PerformanceResourceTiming[]): number {
    if (resources.length === 0) return 0;

    const cachedResources = resources.filter(resource => {
      // Resource was served from cache if transfer size is 0 but encoded body size > 0
      return resource.transferSize === 0 && resource.encodedBodySize > 0;
    });

    return (cachedResources.length / resources.length) * 100;
  }

  /**
   * Stop tracking and cleanup
   */
  public stop(): void {
    if (this.reportingTimer) {
      clearInterval(this.reportingTimer);
    }
    this.isTracking = false;
  }

  /**
   * Get current performance summary
   */
  public getPerformanceSummary(): object {
    return {
      metrics: this.metrics,
      errors: this.errors,
      pageLoad: this.getPageLoadMetrics(),
      userInteraction: this.getUserInteractionMetrics(),
      resourceLoading: this.getResourceMetrics()
    };
  }
}

// Create global instance
declare global {
  interface Window {
    performanceTracker?: PerformanceTracker;
  }
}

// Initialize global performance tracker
if (typeof window !== 'undefined') {
  window.performanceTracker = new PerformanceTracker();
}

export default PerformanceTracker;