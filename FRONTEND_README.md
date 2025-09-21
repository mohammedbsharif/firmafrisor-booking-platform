# Firmafrisør Customer Booking Frontend

A modern, accessible, and responsive customer booking interface built with Vue.js 3, TypeScript, and Tailwind CSS.

## Features

- **Modern Vue.js 3** with Composition API and TypeScript
- **Responsive Design** with mobile-first approach
- **WCAG 2.1 AA Accessibility** compliant
- **Danish Localization** with proper date/time formatting
- **Multi-tenant Support** with dynamic branding
- **Progressive Web App** capabilities
- **Performance Optimized** with lazy loading and code splitting
- **Real-time Validation** with user-friendly error handling

## Project Structure

```
resources/js/
├── components/
│   ├── base/                 # Reusable base components
│   │   ├── LoadingSpinner.vue
│   │   ├── ErrorAlert.vue
│   │   ├── ProgressIndicator.vue
│   │   ├── ErrorBoundary.vue
│   │   ├── NotificationCenter.vue
│   │   └── CookieConsent.vue
│   └── booking/              # Booking flow components
│       ├── ServiceSelection.vue
│       ├── LocationSelector.vue
│       ├── DateTimePicker.vue
│       ├── CustomerForm.vue
│       ├── BookingSummary.vue
│       └── BookingConfirmation.vue
├── composables/              # Reusable composition functions
│   ├── useCalendar.ts
│   └── useValidation.ts
├── stores/                   # Pinia state management
│   ├── booking.ts
│   └── notifications.ts
├── services/                 # API and external services
│   └── api.ts
├── types/                    # TypeScript type definitions
│   ├── booking.ts
│   └── notifications.ts
├── utils/                    # Utility functions
│   ├── datetime.ts
│   ├── validation.ts
│   └── currency.ts
├── router/                   # Vue Router configuration
│   └── index.ts
├── App.vue                   # Root component
├── main.ts                   # Main app entry point
├── booking.ts                # Booking-specific entry point
└── app.ts                    # Generic app entry point
```

## Booking Flow Steps

1. **Service Selection** - Choose from available services
2. **Location Selection** - Pick location (if multiple available)
3. **Date & Time** - Interactive calendar with real-time availability
4. **Customer Details** - Contact information with validation
5. **Booking Summary** - Review and confirm booking
6. **Confirmation** - Success page with booking details

## Key Components

### ServiceSelection.vue
- Grid/list view of available services
- Service cards with pricing and duration
- Accessibility-friendly selection

### DateTimePicker.vue
- Interactive calendar component
- Real-time availability checking
- Keyboard navigation support
- Mobile-optimized time slot selection

### CustomerForm.vue
- Comprehensive form validation
- GDPR compliance features
- Danish phone number formatting
- Accessibility form controls

### BookingConfirmation.vue
- Calendar integration (Google, Outlook, ICS)
- Booking management actions
- Contact information display

## State Management

The application uses Pinia for state management with the following stores:

- **BookingStore** - Manages the entire booking flow state
- **NotificationStore** - Handles user notifications and alerts

## Accessibility Features

- **WCAG 2.1 AA Compliant** - Meets accessibility standards
- **Keyboard Navigation** - Full keyboard support
- **Screen Reader Support** - Proper ARIA labels and announcements
- **High Contrast Mode** - Respects user preferences
- **Reduced Motion** - Supports prefers-reduced-motion
- **Focus Management** - Proper focus handling throughout the flow

## Responsive Design

- **Mobile-First** - Optimized for mobile devices
- **Progressive Enhancement** - Works without JavaScript
- **Touch-Friendly** - Appropriate touch targets
- **Flexible Layouts** - Adapts to all screen sizes

## Development

### Prerequisites

- Node.js 18+ and npm
- PHP 8.1+ with Laravel (for backend)

### Setup

```bash
# Install dependencies
npm install

# Start development server
npm run dev

# Build for production
npm run build

# Type checking
npm run type-check

# Linting
npm run lint
```

### Code Style

The project follows Vue.js and TypeScript best practices:

- **ESLint Configuration** - Strict linting rules
- **TypeScript** - Full type safety
- **Vue 3 Composition API** - Modern Vue patterns
- **Single File Components** - Scoped styles and logic

### Testing

```bash
# Run unit tests
npm run test

# Run tests with coverage
npm run test:coverage

# Run e2e tests
npm run test:e2e
```

## API Integration

The frontend communicates with the Laravel backend through a RESTful API:

### Endpoints

- `GET /api/tenant/config` - Tenant configuration and branding
- `GET /api/services` - Available services
- `GET /api/locations` - Available locations
- `GET /api/availability` - Available time slots
- `POST /api/bookings` - Create new booking
- `GET /api/bookings/{uuid}` - Get booking details

### Error Handling

- **Graceful Degradation** - Works when API is unavailable
- **User-Friendly Messages** - Clear error communication
- **Retry Mechanisms** - Automatic retry for failed requests
- **Offline Support** - Basic offline functionality

## Performance

### Optimization Techniques

- **Code Splitting** - Lazy-loaded routes and components
- **Tree Shaking** - Eliminates unused code
- **Asset Optimization** - Compressed images and fonts
- **Caching Strategy** - Intelligent cache management
- **Bundle Analysis** - Regular bundle size monitoring

### Core Web Vitals

Target metrics:
- **LCP** < 2.5s (Largest Contentful Paint)
- **FID** < 100ms (First Input Delay)
- **CLS** < 0.1 (Cumulative Layout Shift)

## Browser Support

- **Modern Browsers** - Chrome 90+, Firefox 88+, Safari 14+, Edge 90+
- **Mobile Browsers** - iOS Safari 14+, Chrome Mobile 90+
- **Progressive Enhancement** - Basic functionality in older browsers

## Deployment

### Production Build

```bash
# Build for production
npm run build

# Preview production build
npm run preview
```

### Environment Variables

```env
VITE_API_BASE_URL=https://api.firmafrisor.dk
VITE_APP_NAME=Firmafrisør
VITE_TENANT_DOMAIN=demo.firmafrisor.dk
```

## Security

- **Content Security Policy** - Strict CSP headers
- **XSS Protection** - Input sanitization and validation
- **CSRF Protection** - Laravel CSRF tokens
- **Secure Headers** - Security-focused HTTP headers

## Internationalization

Currently supports Danish (da-DK) with infrastructure for additional languages:

- **Date/Time Formatting** - Danish locale
- **Currency** - Danish Kroner (DKK)
- **Validation Messages** - Danish error messages
- **Content** - Danish UI text

## Contributing

1. Follow Vue.js and TypeScript conventions
2. Write accessible components
3. Include unit tests for new features
4. Update documentation as needed
5. Test on multiple devices and browsers

## License

This project is proprietary software developed for Firmafrisør.