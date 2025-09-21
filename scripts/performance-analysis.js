#!/usr/bin/env node

/**
 * Performance Analysis Script
 * Analyzes build output and generates performance reports
 */

import fs from 'fs'
import path from 'path'
import { fileURLToPath } from 'url'
import { gzipSync, brotliCompressSync } from 'zlib'

const __filename = fileURLToPath(import.meta.url)
const __dirname = path.dirname(__filename)

class PerformanceAnalyzer {
  constructor() {
    this.buildDir = path.resolve(__dirname, '../public/assets')
    this.reportsDir = path.resolve(__dirname, '../reports')
    this.results = {
      bundles: [],
      assets: [],
      summary: {},
      recommendations: [],
      timestamp: new Date().toISOString(),
    }

    this.ensureReportsDir()
  }

  ensureReportsDir() {
    if (!fs.existsSync(this.reportsDir)) {
      fs.mkdirSync(this.reportsDir, { recursive: true })
    }
  }

  analyze() {
    console.log('🔍 Starting performance analysis...')

    if (!fs.existsSync(this.buildDir)) {
      console.error('❌ Build directory not found. Run "npm run build" first.')
      process.exit(1)
    }

    this.analyzeBundles()
    this.analyzeAssets()
    this.generateSummary()
    this.generateRecommendations()
    this.generateReports()

    console.log('✅ Performance analysis complete!')
    console.log(`📊 Reports saved to: ${this.reportsDir}`)
  }

  analyzeBundles() {
    console.log('📦 Analyzing JavaScript bundles...')

    const jsFiles = this.getFilesByExtension('.js')

    for (const file of jsFiles) {
      const stats = fs.statSync(file)
      const content = fs.readFileSync(file)

      const gzipSize = gzipSync(content).length
      const brotliSize = brotliCompressSync(content).length

      const bundle = {
        name: path.basename(file),
        path: path.relative(this.buildDir, file),
        size: stats.size,
        gzipSize,
        brotliSize,
        sizeKB: Math.round(stats.size / 1024 * 100) / 100,
        gzipKB: Math.round(gzipSize / 1024 * 100) / 100,
        brotliKB: Math.round(brotliSize / 1024 * 100) / 100,
        compressionRatio: Math.round((1 - gzipSize / stats.size) * 100),
      }

      this.results.bundles.push(bundle)
    }

    // Sort by size descending
    this.results.bundles.sort((a, b) => b.size - a.size)
  }

  analyzeAssets() {
    console.log('🖼️ Analyzing assets...')

    const assetExtensions = ['.css', '.png', '.jpg', '.jpeg', '.gif', '.webp', '.svg', '.woff', '.woff2']

    for (const ext of assetExtensions) {
      const files = this.getFilesByExtension(ext)

      for (const file of files) {
        const stats = fs.statSync(file)

        const asset = {
          name: path.basename(file),
          path: path.relative(this.buildDir, file),
          type: ext.slice(1),
          size: stats.size,
          sizeKB: Math.round(stats.size / 1024 * 100) / 100,
        }

        this.results.assets.push(asset)
      }
    }

    // Sort by size descending
    this.results.assets.sort((a, b) => b.size - a.size)
  }

  generateSummary() {
    console.log('📊 Generating summary...')

    const totalJS = this.results.bundles.reduce((sum, bundle) => sum + bundle.size, 0)
    const totalJSGzip = this.results.bundles.reduce((sum, bundle) => sum + bundle.gzipSize, 0)

    const totalCSS = this.results.assets
      .filter(asset => asset.type === 'css')
      .reduce((sum, asset) => sum + asset.size, 0)

    const totalImages = this.results.assets
      .filter(asset => ['png', 'jpg', 'jpeg', 'gif', 'webp', 'svg'].includes(asset.type))
      .reduce((sum, asset) => sum + asset.size, 0)

    const totalFonts = this.results.assets
      .filter(asset => ['woff', 'woff2', 'ttf', 'eot'].includes(asset.type))
      .reduce((sum, asset) => sum + asset.size, 0)

    const totalSize = totalJS + totalCSS + totalImages + totalFonts

    this.results.summary = {
      totalSize,
      totalSizeMB: Math.round(totalSize / 1024 / 1024 * 100) / 100,
      javascript: {
        size: totalJS,
        sizeKB: Math.round(totalJS / 1024 * 100) / 100,
        gzipSize: totalJSGzip,
        gzipKB: Math.round(totalJSGzip / 1024 * 100) / 100,
        count: this.results.bundles.length,
      },
      css: {
        size: totalCSS,
        sizeKB: Math.round(totalCSS / 1024 * 100) / 100,
        count: this.results.assets.filter(asset => asset.type === 'css').length,
      },
      images: {
        size: totalImages,
        sizeKB: Math.round(totalImages / 1024 * 100) / 100,
        count: this.results.assets.filter(asset => ['png', 'jpg', 'jpeg', 'gif', 'webp', 'svg'].includes(asset.type)).length,
      },
      fonts: {
        size: totalFonts,
        sizeKB: Math.round(totalFonts / 1024 * 100) / 100,
        count: this.results.assets.filter(asset => ['woff', 'woff2', 'ttf', 'eot'].includes(asset.type)).length,
      },
    }
  }

  generateRecommendations() {
    console.log('💡 Generating recommendations...')

    const { summary } = this.results

    // JavaScript bundle recommendations
    if (summary.javascript.sizeKB > 500) {
      this.results.recommendations.push({
        type: 'javascript',
        priority: 'high',
        issue: 'Large JavaScript bundles',
        description: `Total JS size is ${summary.javascript.sizeKB}KB. Consider code splitting and lazy loading.`,
        actions: [
          'Implement route-based code splitting',
          'Use dynamic imports for large libraries',
          'Remove unused dependencies',
          'Enable tree shaking',
        ],
      })
    }

    // Large bundle files
    const largeBundles = this.results.bundles.filter(bundle => bundle.sizeKB > 250)
    if (largeBundles.length > 0) {
      this.results.recommendations.push({
        type: 'javascript',
        priority: 'medium',
        issue: 'Large bundle files detected',
        description: `${largeBundles.length} bundles exceed 250KB. Consider optimization.`,
        files: largeBundles.map(bundle => `${bundle.name} (${bundle.sizeKB}KB)`),
        actions: [
          'Split large bundles into smaller chunks',
          'Move vendor libraries to separate bundle',
          'Use compression',
        ],
      })
    }

    // Image optimization
    const largeImages = this.results.assets
      .filter(asset => ['png', 'jpg', 'jpeg', 'gif'].includes(asset.type) && asset.sizeKB > 100)

    if (largeImages.length > 0) {
      this.results.recommendations.push({
        type: 'images',
        priority: 'medium',
        issue: 'Large image files detected',
        description: `${largeImages.length} images exceed 100KB. Consider optimization.`,
        files: largeImages.map(image => `${image.name} (${image.sizeKB}KB)`),
        actions: [
          'Compress images using tools like imagemin',
          'Convert to modern formats (WebP, AVIF)',
          'Implement responsive images',
          'Use lazy loading for below-the-fold images',
        ],
      })
    }

    // CSS recommendations
    if (summary.css.sizeKB > 100) {
      this.results.recommendations.push({
        type: 'css',
        priority: 'low',
        issue: 'Large CSS files',
        description: `Total CSS size is ${summary.css.sizeKB}KB. Consider optimization.`,
        actions: [
          'Remove unused CSS',
          'Use PurgeCSS or similar tools',
          'Minify CSS in production',
          'Consider critical CSS extraction',
        ],
      })
    }

    // Performance budget recommendations
    if (summary.totalSizeMB > 2) {
      this.results.recommendations.push({
        type: 'general',
        priority: 'high',
        issue: 'Exceeds performance budget',
        description: `Total bundle size is ${summary.totalSizeMB}MB. This may impact loading performance.`,
        actions: [
          'Set up performance budgets',
          'Implement progressive loading',
          'Consider server-side rendering',
          'Use a Content Delivery Network (CDN)',
        ],
      })
    }
  }

  generateReports() {
    console.log('📄 Generating reports...')

    // JSON report
    const jsonReport = path.join(this.reportsDir, 'performance-analysis.json')
    fs.writeFileSync(jsonReport, JSON.stringify(this.results, null, 2))

    // HTML report
    this.generateHTMLReport()

    // Console summary
    this.printConsoleSummary()
  }

  generateHTMLReport() {
    const htmlTemplate = `
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Performance Analysis Report</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; margin: 0; padding: 20px; background: #f5f5f5; }
        .container { max-width: 1200px; margin: 0 auto; }
        .header { background: white; padding: 20px; border-radius: 8px; margin-bottom: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        .card { background: white; padding: 20px; border-radius: 8px; margin-bottom: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        .metric { display: inline-block; margin: 10px 20px 10px 0; }
        .metric-value { font-size: 24px; font-weight: bold; color: #2563eb; }
        .metric-label { font-size: 14px; color: #6b7280; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { padding: 8px 12px; text-align: left; border-bottom: 1px solid #e5e7eb; }
        th { background: #f9fafb; font-weight: 600; }
        .recommendation { border-left: 4px solid #fbbf24; padding: 15px; margin: 10px 0; background: #fffbeb; }
        .recommendation.high { border-color: #ef4444; background: #fef2f2; }
        .recommendation.medium { border-color: #f59e0b; background: #fffbeb; }
        .recommendation.low { border-color: #10b981; background: #f0fdf4; }
        .file-size { font-family: monospace; }
        .progress-bar { width: 100%; background: #e5e7eb; border-radius: 4px; height: 8px; margin: 4px 0; }
        .progress-fill { height: 100%; background: #3b82f6; border-radius: 4px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🚀 Performance Analysis Report</h1>
            <p>Generated on ${new Date(this.results.timestamp).toLocaleString()}</p>
        </div>

        <div class="card">
            <h2>📊 Summary</h2>
            <div class="metric">
                <div class="metric-value">${this.results.summary.totalSizeMB} MB</div>
                <div class="metric-label">Total Size</div>
            </div>
            <div class="metric">
                <div class="metric-value">${this.results.summary.javascript.sizeKB} KB</div>
                <div class="metric-label">JavaScript</div>
            </div>
            <div class="metric">
                <div class="metric-value">${this.results.summary.css.sizeKB} KB</div>
                <div class="metric-label">CSS</div>
            </div>
            <div class="metric">
                <div class="metric-value">${this.results.summary.images.sizeKB} KB</div>
                <div class="metric-label">Images</div>
            </div>
            <div class="metric">
                <div class="metric-value">${this.results.summary.fonts.sizeKB} KB</div>
                <div class="metric-label">Fonts</div>
            </div>
        </div>

        <div class="card">
            <h2>📦 JavaScript Bundles</h2>
            <table>
                <thead>
                    <tr>
                        <th>File</th>
                        <th>Size</th>
                        <th>Gzipped</th>
                        <th>Brotli</th>
                        <th>Compression</th>
                    </tr>
                </thead>
                <tbody>
                    ${this.results.bundles.map(bundle => `
                        <tr>
                            <td>${bundle.name}</td>
                            <td class="file-size">${bundle.sizeKB} KB</td>
                            <td class="file-size">${bundle.gzipKB} KB</td>
                            <td class="file-size">${bundle.brotliKB} KB</td>
                            <td>${bundle.compressionRatio}%</td>
                        </tr>
                    `).join('')}
                </tbody>
            </table>
        </div>

        <div class="card">
            <h2>🎨 Assets</h2>
            <table>
                <thead>
                    <tr>
                        <th>File</th>
                        <th>Type</th>
                        <th>Size</th>
                    </tr>
                </thead>
                <tbody>
                    ${this.results.assets.slice(0, 20).map(asset => `
                        <tr>
                            <td>${asset.name}</td>
                            <td>${asset.type}</td>
                            <td class="file-size">${asset.sizeKB} KB</td>
                        </tr>
                    `).join('')}
                </tbody>
            </table>
            ${this.results.assets.length > 20 ? `<p><em>Showing top 20 assets. Total: ${this.results.assets.length}</em></p>` : ''}
        </div>

        <div class="card">
            <h2>💡 Recommendations</h2>
            ${this.results.recommendations.map(rec => `
                <div class="recommendation ${rec.priority}">
                    <h3>${rec.issue}</h3>
                    <p>${rec.description}</p>
                    ${rec.files ? `<p><strong>Affected files:</strong></p><ul>${rec.files.map(file => `<li>${file}</li>`).join('')}</ul>` : ''}
                    <p><strong>Recommended actions:</strong></p>
                    <ul>${rec.actions.map(action => `<li>${action}</li>`).join('')}</ul>
                </div>
            `).join('')}
            ${this.results.recommendations.length === 0 ? '<p>✅ No performance issues detected!</p>' : ''}
        </div>
    </div>
</body>
</html>
    `

    const htmlReport = path.join(this.reportsDir, 'performance-analysis.html')
    fs.writeFileSync(htmlReport, htmlTemplate)
  }

  printConsoleSummary() {
    console.log('\n📊 Performance Summary:')
    console.log(`Total Size: ${this.results.summary.totalSizeMB} MB`)
    console.log(`JavaScript: ${this.results.summary.javascript.sizeKB} KB (${this.results.bundles.length} files)`)
    console.log(`CSS: ${this.results.summary.css.sizeKB} KB`)
    console.log(`Images: ${this.results.summary.images.sizeKB} KB`)
    console.log(`Fonts: ${this.results.summary.fonts.sizeKB} KB`)

    if (this.results.recommendations.length > 0) {
      console.log('\n💡 Recommendations:')
      this.results.recommendations.forEach(rec => {
        const priority = rec.priority === 'high' ? '🔴' : rec.priority === 'medium' ? '🟡' : '🟢'
        console.log(`${priority} ${rec.issue}`)
      })
    } else {
      console.log('\n✅ No performance issues detected!')
    }
  }

  getFilesByExtension(extension) {
    const files = []

    const scanDirectory = (dir) => {
      const items = fs.readdirSync(dir)

      for (const item of items) {
        const fullPath = path.join(dir, item)
        const stat = fs.statSync(fullPath)

        if (stat.isDirectory()) {
          scanDirectory(fullPath)
        } else if (item.endsWith(extension)) {
          files.push(fullPath)
        }
      }
    }

    scanDirectory(this.buildDir)
    return files
  }
}

// Run analysis
const analyzer = new PerformanceAnalyzer()
analyzer.analyze()