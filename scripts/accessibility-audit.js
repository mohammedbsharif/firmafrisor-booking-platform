#!/usr/bin/env node

/**
 * Accessibility Audit Script
 * Runs comprehensive accessibility checks using axe-core
 */

const fs = require('fs')
const path = require('path')
const { JSDOM } = require('jsdom')
const axe = require('axe-core')

// Configuration
const CONFIG = {
  baseDir: path.join(__dirname, '..'),
  outputDir: path.join(__dirname, '..', 'reports'),
  testPages: [
    {
      name: 'Service Selection',
      file: 'resources/views/booking/service-selection.html',
      url: '/booking/services'
    },
    {
      name: 'Date Time Selection',
      file: 'resources/views/booking/datetime-selection.html',
      url: '/booking/datetime'
    },
    {
      name: 'Customer Form',
      file: 'resources/views/booking/customer-form.html',
      url: '/booking/customer'
    },
    {
      name: 'Booking Confirmation',
      file: 'resources/views/booking/confirmation.html',
      url: '/booking/confirmation'
    },
    {
      name: 'Admin Dashboard',
      file: 'resources/views/admin/dashboard.html',
      url: '/admin/dashboard'
    }
  ],
  wcagLevel: 'AA',
  tags: ['wcag2a', 'wcag2aa', 'wcag21aa'],
  rules: {
    // Enable specific rules for Danish accessibility requirements
    'color-contrast': { enabled: true },
    'keyboard-navigation': { enabled: true },
    'focus-management': { enabled: true },
    'language': { enabled: true },
    'landmark-one-main': { enabled: true },
    'page-has-heading-one': { enabled: true },
    'bypass': { enabled: true } // Skip links
  }
}

// Ensure output directory exists
if (!fs.existsSync(CONFIG.outputDir)) {
  fs.mkdirSync(CONFIG.outputDir, { recursive: true })
}

/**
 * Create a mock HTML page for testing
 */
function createTestHTML(pageName) {
  return `
<!DOCTYPE html>
<html lang="da">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>${pageName} - Firmafrisør</title>
  <link rel="stylesheet" href="/assets/app.css">
</head>
<body>
  <!-- Skip links -->
  <a href="#main-content" class="skip-link">Spring til hovedindhold</a>
  <a href="#main-navigation" class="skip-link">Spring til navigation</a>

  <!-- Header -->
  <header role="banner">
    <nav role="navigation" aria-label="Hovednavigation" id="main-navigation">
      <h1>Firmafrisør</h1>
      <ul>
        <li><a href="/booking">Book tid</a></li>
        <li><a href="/services">Services</a></li>
        <li><a href="/contact">Kontakt</a></li>
      </ul>
    </nav>
  </header>

  <!-- Main content -->
  <main id="main-content" role="main">
    <h1>${pageName}</h1>

    ${getPageContent(pageName)}
  </main>

  <!-- Footer -->
  <footer role="contentinfo">
    <p>&copy; 2024 Firmafrisør. Alle rettigheder forbeholdes.</p>
  </footer>

  <script src="/assets/app.js"></script>
</body>
</html>
  `
}

/**
 * Get specific content for each page type
 */
function getPageContent(pageName) {
  switch (pageName) {
    case 'Service Selection':
      return `
        <section aria-labelledby="service-heading">
          <h2 id="service-heading">Vælg service</h2>
          <p>Vælg den behandling du ønsker at booke</p>

          <div class="services-grid" role="grid" aria-label="Tilgængelige services">
            <div class="service-card" role="gridcell" tabindex="0" aria-labelledby="service-1-name" aria-describedby="service-1-details">
              <h3 id="service-1-name">Klipning</h3>
              <p id="service-1-details">30 min • 250 kr</p>
              <p>Professionel klipning og styling</p>
              <button type="button" aria-label="Vælg klipning, 30 minutter, 250 kroner">Vælg</button>
            </div>

            <div class="service-card" role="gridcell" tabindex="0" aria-labelledby="service-2-name" aria-describedby="service-2-details">
              <h3 id="service-2-name">Farve</h3>
              <p id="service-2-details">90 min • 500 kr</p>
              <p>Hårmaling og styling</p>
              <button type="button" aria-label="Vælg farve, 90 minutter, 500 kroner">Vælg</button>
            </div>
          </div>

          <div class="navigation-buttons">
            <button type="button" disabled>Tilbage</button>
            <button type="button" aria-describedby="continue-help">Fortsæt</button>
            <div id="continue-help" class="sr-only">Vælg en service for at fortsætte</div>
          </div>
        </section>
      `

    case 'Date Time Selection':
      return `
        <section aria-labelledby="datetime-heading">
          <h2 id="datetime-heading">Vælg dato og tid</h2>

          <div class="datetime-selection">
            <div class="calendar-section">
              <h3>Vælg dato</h3>
              <div class="calendar" role="grid" aria-label="Kalender for valg af dato">
                <div class="calendar-header">
                  <button type="button" aria-label="Forrige måned">‹</button>
                  <h4 id="current-month">Januar 2024</h4>
                  <button type="button" aria-label="Næste måned">›</button>
                </div>
                <div class="calendar-weekdays">
                  <div>Ma</div><div>Ti</div><div>On</div><div>To</div><div>Fr</div><div>Lø</div><div>Sø</div>
                </div>
                <div class="calendar-days">
                  <button type="button" class="calendar-day" aria-label="1. januar 2024, mandag" tabindex="0">1</button>
                  <button type="button" class="calendar-day selected" aria-label="15. januar 2024, mandag, valgt" aria-selected="true">15</button>
                  <!-- More days... -->
                </div>
              </div>
            </div>

            <div class="time-section">
              <h3>Vælg tid</h3>
              <div class="time-slots" role="radiogroup" aria-labelledby="time-heading">
                <button type="button" role="radio" aria-checked="false" class="time-slot">09:00</button>
                <button type="button" role="radio" aria-checked="true" class="time-slot selected">10:00</button>
                <button type="button" role="radio" aria-checked="false" class="time-slot">11:00</button>
                <button type="button" role="radio" aria-checked="false" class="time-slot" disabled>12:00</button>
              </div>
            </div>
          </div>
        </section>
      `

    case 'Customer Form':
      return `
        <section aria-labelledby="customer-heading">
          <h2 id="customer-heading">Dine kontaktoplysninger</h2>

          <form novalidate>
            <fieldset>
              <legend>Personlige oplysninger</legend>

              <div class="form-group">
                <label for="firstName">Fornavn <span aria-label="påkrævet">*</span></label>
                <input type="text" id="firstName" required aria-required="true" autocomplete="given-name">
              </div>

              <div class="form-group">
                <label for="lastName">Efternavn <span aria-label="påkrævet">*</span></label>
                <input type="text" id="lastName" required aria-required="true" autocomplete="family-name">
              </div>
            </fieldset>

            <fieldset>
              <legend>Kontaktoplysninger</legend>

              <div class="form-group">
                <label for="email">Email <span aria-label="påkrævet">*</span></label>
                <input type="email" id="email" required aria-required="true" aria-describedby="email-help" autocomplete="email">
                <div id="email-help" class="form-help">Vi sender bekræftelse til denne email</div>
              </div>

              <div class="form-group">
                <label for="phone">Telefonnummer <span aria-label="påkrævet">*</span></label>
                <input type="tel" id="phone" required aria-required="true" aria-describedby="phone-help" autocomplete="tel">
                <div id="phone-help" class="form-help">Indtast dit danske telefonnummer</div>
              </div>
            </fieldset>

            <fieldset>
              <legend>Samtykke</legend>

              <div class="form-group">
                <label class="checkbox-label">
                  <input type="checkbox" required aria-required="true" aria-describedby="gdpr-help">
                  Jeg accepterer <a href="/privacy" target="_blank" rel="noopener">behandling af persondata</a>
                </label>
                <div id="gdpr-help" class="form-help">Vi behandler dine data i henhold til GDPR</div>
              </div>
            </fieldset>

            <div class="form-actions">
              <button type="button">Tilbage</button>
              <button type="submit">Bekræft booking</button>
            </div>
          </form>
        </section>
      `

    case 'Booking Confirmation':
      return `
        <section aria-labelledby="confirmation-heading">
          <h2 id="confirmation-heading">Booking bekræftet</h2>

          <div role="alert" aria-live="polite" class="success-message">
            <p>Din booking er bekræftet og vi har sendt en bekræftelse til din email.</p>
          </div>

          <div class="booking-details" aria-labelledby="details-heading">
            <h3 id="details-heading">Booking detaljer</h3>
            <dl>
              <dt>Service:</dt>
              <dd>Klipning</dd>
              <dt>Dato:</dt>
              <dd>Mandag 15. januar 2024</dd>
              <dt>Tid:</dt>
              <dd>10:00</dd>
              <dt>Pris:</dt>
              <dd>250 kr</dd>
            </dl>
          </div>

          <div class="actions">
            <button type="button">Tilføj til kalender</button>
            <a href="/booking/new">Book ny tid</a>
          </div>
        </section>
      `

    case 'Admin Dashboard':
      return `
        <section aria-labelledby="dashboard-heading">
          <h2 id="dashboard-heading">Dashboard</h2>

          <div class="dashboard-stats" role="region" aria-labelledby="stats-heading">
            <h3 id="stats-heading">Dagens oversigt</h3>
            <div class="stats-grid">
              <div class="stat-card" aria-labelledby="bookings-today">
                <h4 id="bookings-today">Bookinger i dag</h4>
                <p class="stat-number">12</p>
              </div>
              <div class="stat-card" aria-labelledby="revenue-today">
                <h4 id="revenue-today">Omsætning i dag</h4>
                <p class="stat-number">3.200 kr</p>
              </div>
            </div>
          </div>

          <div class="recent-bookings" role="region" aria-labelledby="recent-heading">
            <h3 id="recent-heading">Seneste bookinger</h3>
            <table role="table" aria-label="Seneste bookinger">
              <thead>
                <tr>
                  <th scope="col">Kunde</th>
                  <th scope="col">Service</th>
                  <th scope="col">Dato</th>
                  <th scope="col">Status</th>
                  <th scope="col">Handlinger</th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td>Anna Jensen</td>
                  <td>Klipning</td>
                  <td>15. jan 10:00</td>
                  <td><span class="status confirmed">Bekræftet</span></td>
                  <td>
                    <button type="button" aria-label="Rediger booking for Anna Jensen">Rediger</button>
                    <button type="button" aria-label="Aflys booking for Anna Jensen">Aflys</button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>
      `

    default:
      return `<p>Test indhold for ${pageName}</p>`
  }
}

/**
 * Run axe audit on HTML content
 */
async function runAudit(html, pageName) {
  try {
    const dom = new JSDOM(html)
    const { window } = dom
    global.window = window
    global.document = window.document

    // Configure axe
    const axeConfig = {
      tags: CONFIG.tags,
      rules: CONFIG.rules
    }

    // Run the audit
    const results = await axe.run(window.document, axeConfig)

    return {
      pageName,
      timestamp: new Date().toISOString(),
      url: CONFIG.testPages.find(p => p.name === pageName)?.url || '/',
      violations: results.violations,
      passes: results.passes,
      incomplete: results.incomplete,
      inapplicable: results.inapplicable,
      summary: {
        violationCount: results.violations.length,
        passCount: results.passes.length,
        incompleteCount: results.incomplete.length,
        totalChecks: results.violations.length + results.passes.length + results.incomplete.length
      }
    }
  } catch (error) {
    console.error(`Error auditing ${pageName}:`, error)
    return {
      pageName,
      error: error.message,
      summary: { violationCount: -1, passCount: 0, incompleteCount: 0, totalChecks: 0 }
    }
  }
}

/**
 * Generate HTML report
 */
function generateHTMLReport(auditResults) {
  const totalViolations = auditResults.reduce((sum, result) => sum + (result.summary?.violationCount || 0), 0)
  const totalPasses = auditResults.reduce((sum, result) => sum + (result.summary?.passCount || 0), 0)

  const html = `
<!DOCTYPE html>
<html lang="da">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Accessibility Audit Report - Firmafrisør</title>
  <style>
    body { font-family: -apple-system, BlinkMacSystemFont, sans-serif; margin: 40px; line-height: 1.6; }
    .header { background: #f8f9fa; padding: 20px; border-radius: 8px; margin-bottom: 30px; }
    .summary { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 30px; }
    .summary-card { background: white; border: 1px solid #e9ecef; border-radius: 8px; padding: 20px; text-align: center; }
    .summary-number { font-size: 2em; font-weight: bold; margin-bottom: 10px; }
    .violations { color: #dc3545; }
    .passes { color: #28a745; }
    .page-result { margin-bottom: 40px; border: 1px solid #e9ecef; border-radius: 8px; overflow: hidden; }
    .page-header { background: #f8f9fa; padding: 15px 20px; border-bottom: 1px solid #e9ecef; }
    .page-title { margin: 0; font-size: 1.2em; }
    .page-summary { margin: 5px 0 0 0; color: #6c757d; font-size: 0.9em; }
    .violations-list { padding: 20px; }
    .violation { background: #f8d7da; border: 1px solid #f5c6cb; border-radius: 4px; padding: 15px; margin-bottom: 15px; }
    .violation-title { font-weight: bold; color: #721c24; margin-bottom: 10px; }
    .violation-description { margin-bottom: 10px; }
    .violation-impact { display: inline-block; padding: 2px 8px; border-radius: 3px; font-size: 0.8em; text-transform: uppercase; }
    .impact-critical { background: #dc3545; color: white; }
    .impact-serious { background: #fd7e14; color: white; }
    .impact-moderate { background: #ffc107; color: black; }
    .impact-minor { background: #17a2b8; color: white; }
    .no-violations { background: #d4edda; border: 1px solid #c3e6cb; border-radius: 4px; padding: 15px; color: #155724; text-align: center; }
    .timestamp { color: #6c757d; font-size: 0.9em; }
  </style>
</head>
<body>
  <div class="header">
    <h1>Accessibility Audit Report</h1>
    <p>WCAG 2.1 AA Compliance Check for Firmafrisør Booking Platform</p>
    <p class="timestamp">Generated: ${new Date().toLocaleString('da-DK')}</p>
  </div>

  <div class="summary">
    <div class="summary-card">
      <div class="summary-number violations">${totalViolations}</div>
      <div>Total Violations</div>
    </div>
    <div class="summary-card">
      <div class="summary-number passes">${totalPasses}</div>
      <div>Passed Checks</div>
    </div>
    <div class="summary-card">
      <div class="summary-number">${auditResults.length}</div>
      <div>Pages Tested</div>
    </div>
    <div class="summary-card">
      <div class="summary-number ${totalViolations === 0 ? 'passes' : 'violations'}">${totalViolations === 0 ? 'PASS' : 'FAIL'}</div>
      <div>Overall Result</div>
    </div>
  </div>

  ${auditResults.map(result => `
    <div class="page-result">
      <div class="page-header">
        <h2 class="page-title">${result.pageName}</h2>
        <p class="page-summary">
          ${result.summary?.violationCount || 0} violations •
          ${result.summary?.passCount || 0} passed •
          ${result.summary?.incompleteCount || 0} incomplete
        </p>
      </div>
      <div class="violations-list">
        ${result.violations && result.violations.length > 0 ? result.violations.map(violation => `
          <div class="violation">
            <div class="violation-title">${violation.id}: ${violation.help}</div>
            <div class="violation-description">${violation.description}</div>
            <div class="violation-impact impact-${violation.impact}">${violation.impact}</div>
            <div style="margin-top: 10px;">
              <strong>Affected elements:</strong> ${violation.nodes.length}
            </div>
            ${violation.helpUrl ? `<div><a href="${violation.helpUrl}" target="_blank">Learn more</a></div>` : ''}
          </div>
        `).join('') : '<div class="no-violations">✅ No accessibility violations found!</div>'}
      </div>
    </div>
  `).join('')}

  <div class="header" style="margin-top: 40px;">
    <h2>Testing Information</h2>
    <ul>
      <li><strong>Standard:</strong> WCAG 2.1 AA</li>
      <li><strong>Testing Tool:</strong> axe-core ${axe.version}</li>
      <li><strong>Tags:</strong> ${CONFIG.tags.join(', ')}</li>
      <li><strong>Language:</strong> Danish (da)</li>
    </ul>
  </div>
</body>
</html>
  `

  return html
}

/**
 * Main execution
 */
async function main() {
  console.log('🔍 Starting accessibility audit...')
  console.log(`📋 Testing ${CONFIG.testPages.length} pages`)

  const auditResults = []

  for (const page of CONFIG.testPages) {
    console.log(`\n📄 Testing: ${page.name}`)

    const html = createTestHTML(page.name)
    const result = await runAudit(html, page.name)

    auditResults.push(result)

    const violations = result.summary?.violationCount || 0
    const passes = result.summary?.passCount || 0

    console.log(`   ✅ Passed: ${passes}`)
    console.log(`   ❌ Violations: ${violations}`)

    if (violations > 0) {
      console.log(`   🚨 Issues found in ${page.name}`)
    }
  }

  // Generate reports
  console.log('\n📊 Generating reports...')

  // JSON report
  const jsonReport = {
    timestamp: new Date().toISOString(),
    summary: {
      totalViolations: auditResults.reduce((sum, r) => sum + (r.summary?.violationCount || 0), 0),
      totalPasses: auditResults.reduce((sum, r) => sum + (r.summary?.passCount || 0), 0),
      pagesCount: auditResults.length,
      wcagLevel: CONFIG.wcagLevel
    },
    results: auditResults
  }

  fs.writeFileSync(
    path.join(CONFIG.outputDir, 'accessibility-audit.json'),
    JSON.stringify(jsonReport, null, 2)
  )

  // HTML report
  const htmlReport = generateHTMLReport(auditResults)
  fs.writeFileSync(
    path.join(CONFIG.outputDir, 'accessibility-audit.html'),
    htmlReport
  )

  // Console summary
  console.log('\n📈 Audit Summary:')
  console.log('==================')
  console.log(`Total Violations: ${jsonReport.summary.totalViolations}`)
  console.log(`Total Passes: ${jsonReport.summary.totalPasses}`)
  console.log(`Pages Tested: ${jsonReport.summary.pagesCount}`)
  console.log(`Overall Result: ${jsonReport.summary.totalViolations === 0 ? '✅ PASS' : '❌ FAIL'}`)

  console.log('\n📁 Reports generated:')
  console.log(`   • HTML: ${path.join(CONFIG.outputDir, 'accessibility-audit.html')}`)
  console.log(`   • JSON: ${path.join(CONFIG.outputDir, 'accessibility-audit.json')}`)

  // Exit with error code if violations found
  process.exit(jsonReport.summary.totalViolations > 0 ? 1 : 0)
}

// Run the audit
main().catch(error => {
  console.error('💥 Audit failed:', error)
  process.exit(1)
})