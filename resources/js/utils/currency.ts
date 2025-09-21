/**
 * Currency utilities for Danish Kroner (DKK)
 * Handles conversion between øre (smallest unit) and kroner
 */

/**
 * Convert øre to kroner (Danish currency)
 * @param ore Amount in øre (1/100 of a krone)
 * @returns Formatted string in kroner
 */
export function formatPrice(ore: number): string {
  const kroner = ore / 100
  return new Intl.NumberFormat('da-DK', {
    style: 'currency',
    currency: 'DKK',
    minimumFractionDigits: 0,
    maximumFractionDigits: 2
  }).format(kroner)
}

/**
 * Convert øre to kroner as a number
 * @param ore Amount in øre
 * @returns Amount in kroner
 */
export function oreToKroner(ore: number): number {
  return ore / 100
}

/**
 * Convert kroner to øre
 * @param kroner Amount in kroner
 * @returns Amount in øre
 */
export function kronerToOre(kroner: number): number {
  return Math.round(kroner * 100)
}

/**
 * Format price without currency symbol
 * @param ore Amount in øre
 * @returns Formatted number string
 */
export function formatPriceValue(ore: number): string {
  const kroner = ore / 100
  return new Intl.NumberFormat('da-DK', {
    minimumFractionDigits: 0,
    maximumFractionDigits: 2
  }).format(kroner)
}

/**
 * Parse a price string to øre
 * @param priceString Price string (e.g., "125,50" or "125.50")
 * @returns Amount in øre
 */
export function parsePriceToOre(priceString: string): number {
  // Handle both comma and dot as decimal separator
  const normalizedPrice = priceString.replace(',', '.')
  const kroner = parseFloat(normalizedPrice)

  if (isNaN(kroner)) {
    throw new Error('Invalid price format')
  }

  return kronerToOre(kroner)
}

/**
 * Validate price input
 * @param priceString Price string to validate
 * @returns Validation result
 */
export function validatePrice(priceString: string): {
  isValid: boolean
  error?: string
  value?: number
} {
  try {
    // Remove currency symbols and spaces
    const cleanPrice = priceString
      .replace(/kr\.?|DKK|\s/gi, '')
      .trim()

    if (!cleanPrice) {
      return { isValid: false, error: 'Pris er påkrævet' }
    }

    // Check format (numbers, comma, or dot)
    if (!/^\d+([,.]\d{1,2})?$/.test(cleanPrice)) {
      return { isValid: false, error: 'Ugyldig prisformat' }
    }

    const oreValue = parsePriceToOre(cleanPrice)

    if (oreValue < 0) {
      return { isValid: false, error: 'Prisen kan ikke være negativ' }
    }

    if (oreValue > 1000000) { // Max 10,000 DKK
      return { isValid: false, error: 'Prisen er for høj' }
    }

    return { isValid: true, value: oreValue }
  } catch (error) {
    return { isValid: false, error: 'Ugyldig prisformat' }
  }
}

/**
 * Calculate total with optional discount
 * @param basePrice Base price in øre
 * @param discountPercent Discount percentage (0-100)
 * @returns Total price in øre
 */
export function calculateTotal(
  basePrice: number,
  discountPercent: number = 0
): number {
  const discount = (basePrice * discountPercent) / 100
  return Math.round(basePrice - discount)
}

/**
 * Format discount percentage
 * @param percent Discount percentage
 * @returns Formatted discount string
 */
export function formatDiscount(percent: number): string {
  return `${percent}%`
}

/**
 * Calculate savings amount
 * @param originalPrice Original price in øre
 * @param finalPrice Final price in øre
 * @returns Savings amount in øre
 */
export function calculateSavings(originalPrice: number, finalPrice: number): number {
  return Math.max(0, originalPrice - finalPrice)
}

/**
 * Check if prices are equal (with floating point tolerance)
 * @param price1 First price in øre
 * @param price2 Second price in øre
 * @returns True if prices are equal
 */
export function pricesEqual(price1: number, price2: number): boolean {
  return Math.abs(price1 - price2) < 1 // Less than 1 øre difference
}

/**
 * Get currency symbol for DKK
 * @returns Currency symbol
 */
export function getCurrencySymbol(): string {
  return 'kr.'
}

/**
 * Format price range
 * @param minPrice Minimum price in øre
 * @param maxPrice Maximum price in øre
 * @returns Formatted price range string
 */
export function formatPriceRange(minPrice: number, maxPrice: number): string {
  if (pricesEqual(minPrice, maxPrice)) {
    return formatPrice(minPrice)
  }

  return `${formatPrice(minPrice)} - ${formatPrice(maxPrice)}`
}

/**
 * Round price to nearest øre
 * @param ore Price in øre (may have decimal places)
 * @returns Rounded price in øre
 */
export function roundToOre(ore: number): number {
  return Math.round(ore)
}

/**
 * Calculate VAT amount (Danish VAT is 25%)
 * @param priceIncludingVat Price including VAT in øre
 * @returns VAT amount in øre
 */
export function calculateVat(priceIncludingVat: number): number {
  // Danish VAT is 25%, so VAT amount = price * (25/125)
  return Math.round(priceIncludingVat * 0.2)
}

/**
 * Calculate price excluding VAT
 * @param priceIncludingVat Price including VAT in øre
 * @returns Price excluding VAT in øre
 */
export function calculatePriceExcludingVat(priceIncludingVat: number): number {
  // Price excluding VAT = price including VAT / 1.25
  return Math.round(priceIncludingVat / 1.25)
}

/**
 * Add VAT to price
 * @param priceExcludingVat Price excluding VAT in øre
 * @returns Price including VAT in øre
 */
export function addVat(priceExcludingVat: number): number {
  return Math.round(priceExcludingVat * 1.25)
}