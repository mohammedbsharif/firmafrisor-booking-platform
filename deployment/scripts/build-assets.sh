#!/bin/bash

# Firmafrisør Booking Platform - Asset Build Script
# Version: 1.0.0
# Description: Build and optimize frontend assets for production

set -euo pipefail

# Configuration
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_ROOT="$(dirname "$(dirname "$SCRIPT_DIR")")"
APP_DIR="$HOME/firmafrisor_app"
PUBLIC_DIR="$HOME/public_html/firmafrisor"

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m'

log() {
    echo -e "${BLUE}[$(date '+%Y-%m-%d %H:%M:%S')]${NC} $1"
}

error() {
    echo -e "${RED}[ERROR $(date '+%Y-%m-%d %H:%M:%S')]${NC} $1"
    exit 1
}

warning() {
    echo -e "${YELLOW}[WARNING $(date '+%Y-%m-%d %H:%M:%S')]${NC} $1"
}

success() {
    echo -e "${GREEN}[SUCCESS $(date '+%Y-%m-%d %H:%M:%S')]${NC} $1"
}

# Check if Node.js is available
check_nodejs() {
    log "Checking Node.js availability..."

    if command -v node &> /dev/null; then
        NODE_VERSION=$(node --version)
        log "Node.js version: $NODE_VERSION"
    else
        error "Node.js not found. Please install Node.js for asset compilation."
    fi

    if command -v npm &> /dev/null; then
        NPM_VERSION=$(npm --version)
        log "npm version: $NPM_VERSION"
    else
        error "npm not found. Please install npm for package management."
    fi

    success "Node.js environment validated"
}

# Install dependencies
install_dependencies() {
    log "Installing Node.js dependencies..."

    cd "$PROJECT_ROOT"

    if [[ -f "package.json" ]]; then
        npm ci --production=false
        success "Dependencies installed"
    else
        error "package.json not found"
    fi
}

# Build assets for production
build_production_assets() {
    log "Building production assets..."

    cd "$PROJECT_ROOT"

    # Clean previous builds
    rm -rf public/build 2>/dev/null || true

    # Build assets using Vite
    if command -v npx &> /dev/null; then
        npx vite build --mode production
        success "Assets built successfully"
    else
        npm run build
        success "Assets built using npm script"
    fi
}

# Optimize images
optimize_images() {
    log "Optimizing images..."

    cd "$PROJECT_ROOT"

    # Find and optimize images if tools are available
    if command -v optipng &> /dev/null; then
        find public -name "*.png" -exec optipng -o2 {} \; 2>/dev/null || true
        log "PNG images optimized"
    fi

    if command -v jpegoptim &> /dev/null; then
        find public -name "*.jpg" -o -name "*.jpeg" -exec jpegoptim --max=85 {} \; 2>/dev/null || true
        log "JPEG images optimized"
    fi

    success "Image optimization completed"
}

# Create asset manifest for cache busting
create_asset_manifest() {
    log "Creating asset manifest..."

    cd "$PROJECT_ROOT"

    # Generate asset manifest if not created by build process
    if [[ ! -f "public/build/manifest.json" ]] && [[ -d "public/build" ]]; then
        cat > "public/build/manifest.json" << EOF
{
    "resources/css/app.css": {
        "file": "assets/app.css",
        "isEntry": true,
        "src": "resources/css/app.css"
    },
    "resources/js/app.js": {
        "file": "assets/app.js",
        "isEntry": true,
        "src": "resources/js/app.js"
    }
}
EOF
        success "Basic asset manifest created"
    else
        log "Asset manifest already exists"
    fi
}

# Copy assets to public directory
copy_assets_to_public() {
    log "Copying assets to public directory..."

    # Ensure public directory exists
    mkdir -p "$PUBLIC_DIR"

    # Copy built assets
    if [[ -d "$PROJECT_ROOT/public/build" ]]; then
        rsync -av "$PROJECT_ROOT/public/build/" "$PUBLIC_DIR/build/"
        success "Built assets copied"
    fi

    # Copy other public assets
    rsync -av --exclude='build' "$PROJECT_ROOT/public/" "$PUBLIC_DIR/"

    success "All assets copied to public directory"
}

# Generate CSS for critical path
generate_critical_css() {
    log "Generating critical CSS..."

    cd "$PROJECT_ROOT"

    # Create critical CSS inline styles for faster loading
    if [[ -f "public/build/assets/app.css" ]]; then
        # Extract critical CSS (first 14KB typically)
        head -c 14336 "public/build/assets/app.css" > "public/build/critical.css" 2>/dev/null || true
        success "Critical CSS generated"
    else
        warning "Main CSS file not found for critical CSS generation"
    fi
}

# Setup progressive web app assets
setup_pwa_assets() {
    log "Setting up PWA assets..."

    cd "$PROJECT_ROOT"

    # Create service worker if it doesn't exist
    if [[ ! -f "public/sw.js" ]]; then
        cat > "public/sw.js" << 'EOF'
// Firmafrisør Service Worker
const CACHE_NAME = 'firmafrisor-v1';
const STATIC_CACHE_URLS = [
    '/',
    '/build/assets/app.css',
    '/build/assets/app.js',
    '/favicon.ico'
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then((cache) => cache.addAll(STATIC_CACHE_URLS))
    );
});

self.addEventListener('fetch', (event) => {
    event.respondWith(
        caches.match(event.request)
            .then((response) => {
                return response || fetch(event.request);
            })
    );
});
EOF
        success "Service worker created"
    fi

    # Create manifest.json for PWA
    if [[ ! -f "public/manifest.json" ]]; then
        cat > "public/manifest.json" << 'EOF'
{
    "name": "Firmafrisør Booking Platform",
    "short_name": "Firmafrisør",
    "description": "Professional booking platform for hairdressing businesses",
    "start_url": "/",
    "display": "standalone",
    "background_color": "#ffffff",
    "theme_color": "#3B82F6",
    "icons": [
        {
            "src": "/android-chrome-192x192.png",
            "sizes": "192x192",
            "type": "image/png"
        },
        {
            "src": "/android-chrome-512x512.png",
            "sizes": "512x512",
            "type": "image/png"
        }
    ]
}
EOF
        success "PWA manifest created"
    fi
}

# Compress assets
compress_assets() {
    log "Compressing assets..."

    cd "$PUBLIC_DIR"

    # Create gzipped versions for better caching
    if command -v gzip &> /dev/null; then
        find build -name "*.css" -o -name "*.js" | while read -r file; do
            gzip -c "$file" > "$file.gz" 2>/dev/null || true
        done
        success "Assets compressed with gzip"
    fi

    # Create brotli versions if available
    if command -v brotli &> /dev/null; then
        find build -name "*.css" -o -name "*.js" | while read -r file; do
            brotli -c "$file" > "$file.br" 2>/dev/null || true
        done
        log "Assets compressed with brotli"
    fi
}

# Update htaccess for asset caching
update_htaccess_for_assets() {
    log "Updating .htaccess for asset caching..."

    # Add asset-specific rules to .htaccess
    cat >> "$PUBLIC_DIR/.htaccess" << 'EOF'

# Asset-specific caching rules
<IfModule mod_expires.c>
    # Cache built assets for 1 year
    <FilesMatch "\.(css|js)$">
        ExpiresDefault "access plus 1 year"
        Header append Cache-Control "immutable"
    </FilesMatch>

    # Cache images for 1 month
    <FilesMatch "\.(png|jpg|jpeg|gif|svg|webp)$">
        ExpiresDefault "access plus 1 month"
    </FilesMatch>

    # Cache fonts for 1 year
    <FilesMatch "\.(woff|woff2|ttf|eot)$">
        ExpiresDefault "access plus 1 year"
    </FilesMatch>
</IfModule>

# Serve pre-compressed files
<IfModule mod_rewrite.c>
    # Check for gzipped version
    RewriteCond %{HTTP:Accept-Encoding} gzip
    RewriteCond %{REQUEST_FILENAME}\.gz -f
    RewriteRule ^(.*)$ $1.gz [L]

    # Check for brotli version
    RewriteCond %{HTTP:Accept-Encoding} br
    RewriteCond %{REQUEST_FILENAME}\.br -f
    RewriteRule ^(.*)$ $1.br [L]
</IfModule>

# Set correct MIME types for compressed files
<IfModule mod_mime.c>
    AddType text/css .css.gz
    AddType application/javascript .js.gz
    AddType text/css .css.br
    AddType application/javascript .js.br
    AddEncoding gzip .gz
    AddEncoding br .br
</IfModule>
EOF

    success ".htaccess updated for asset optimization"
}

# Create asset build report
create_build_report() {
    log "Creating build report..."

    cd "$PUBLIC_DIR"

    # Calculate asset sizes
    local css_size=0
    local js_size=0
    local image_size=0

    if [[ -d "build" ]]; then
        css_size=$(find build -name "*.css" -exec stat -f%z {} \; 2>/dev/null | awk '{sum+=$1} END {print sum+0}')
        js_size=$(find build -name "*.js" -exec stat -f%z {} \; 2>/dev/null | awk '{sum+=$1} END {print sum+0}')
        image_size=$(find . -name "*.png" -o -name "*.jpg" -o -name "*.jpeg" -o -name "*.gif" -o -name "*.svg" -exec stat -f%z {} \; 2>/dev/null | awk '{sum+=$1} END {print sum+0}')
    fi

    cat > "build_report.txt" << EOF
Firmafrisør Asset Build Report
==============================
Build Date: $(date)

Asset Sizes:
- CSS: $(echo "scale=2; $css_size/1024" | bc 2>/dev/null || echo "0")KB
- JavaScript: $(echo "scale=2; $js_size/1024" | bc 2>/dev/null || echo "0")KB
- Images: $(echo "scale=2; $image_size/1024" | bc 2>/dev/null || echo "0")KB

Build Assets:
$(find build -type f 2>/dev/null | sort || echo "No build assets found")

Optimization Status:
- Gzip compression: $(ls build/*.gz 2>/dev/null >/dev/null && echo "✓ Enabled" || echo "✗ Disabled")
- Brotli compression: $(ls build/*.br 2>/dev/null >/dev/null && echo "✓ Enabled" || echo "✗ Disabled")
- Critical CSS: $(test -f build/critical.css && echo "✓ Generated" || echo "✗ Not generated")
- PWA assets: $(test -f manifest.json && echo "✓ Available" || echo "✗ Not available")
EOF

    success "Build report created: $PUBLIC_DIR/build_report.txt"
}

# Clean up development assets
cleanup_dev_assets() {
    log "Cleaning up development assets..."

    cd "$PROJECT_ROOT"

    # Remove source maps in production
    find public/build -name "*.map" -delete 2>/dev/null || true

    # Remove development dependencies from node_modules if needed
    if [[ "$1" == "--clean-dev" ]]; then
        npm prune --production
        log "Development dependencies removed"
    fi

    success "Development assets cleaned up"
}

# Display usage
usage() {
    echo "Usage: $0 [build|optimize|clean|report]"
    echo ""
    echo "Commands:"
    echo "  build     - Build production assets (default)"
    echo "  optimize  - Build and optimize for maximum performance"
    echo "  clean     - Clean development assets"
    echo "  report    - Generate build report only"
    echo ""
    echo "Options:"
    echo "  --clean-dev  - Remove development dependencies after build"
    echo ""
    echo "Examples:"
    echo "  $0 build           # Standard production build"
    echo "  $0 optimize        # Full optimization build"
    echo "  $0 build --clean-dev  # Build and clean dev dependencies"
}

# Main function
main() {
    local command="${1:-build}"
    local clean_dev=""

    # Check for clean-dev flag
    if [[ "${2:-}" == "--clean-dev" ]]; then
        clean_dev="--clean-dev"
    fi

    case "$command" in
        "build")
            check_nodejs
            install_dependencies
            build_production_assets
            create_asset_manifest
            copy_assets_to_public
            setup_pwa_assets
            cleanup_dev_assets "$clean_dev"
            create_build_report
            ;;
        "optimize")
            check_nodejs
            install_dependencies
            build_production_assets
            optimize_images
            create_asset_manifest
            copy_assets_to_public
            generate_critical_css
            setup_pwa_assets
            compress_assets
            update_htaccess_for_assets
            cleanup_dev_assets "$clean_dev"
            create_build_report
            ;;
        "clean")
            cleanup_dev_assets "--clean-dev"
            ;;
        "report")
            create_build_report
            ;;
        *)
            usage
            exit 1
            ;;
    esac

    success "Asset build process completed successfully!"
}

# Run main function
main "$@"