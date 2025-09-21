import { defineConfig, loadEnv } from 'vite'
import vue from '@vitejs/plugin-vue'
import { resolve } from 'path'
import { visualizer } from 'rollup-plugin-visualizer'
import { compression } from 'vite-plugin-compression'
import { createHtmlPlugin } from 'vite-plugin-html'

/// <reference types="vitest" />

export default defineConfig(({ command, mode }) => {
  // Load env file based on `mode` in the current working directory.
  const env = loadEnv(mode, process.cwd(), '')
  const isProduction = mode === 'production'

  return {
    plugins: [
      vue({
        // Enable script setup and other optimizations
        script: {
          defineModel: true,
          propsDestructure: true,
        },
      }),

      // HTML processing with minification
      createHtmlPlugin({
        minify: isProduction,
        inject: {
          data: {
            title: 'Firmafrisør Booking Platform',
          },
        },
      }),

      // Bundle analyzer (only in build mode)
      ...(command === 'build' ? [
        visualizer({
          filename: 'dist/bundle-analysis.html',
          open: false,
          gzipSize: true,
          brotliSize: true,
        }),
      ] : []),

      // Compression for production builds
      ...(isProduction ? [
        compression({
          algorithm: 'gzip',
          ext: '.gz',
        }),
        compression({
          algorithm: 'brotliCompress',
          ext: '.br',
        }),
      ] : []),
    ],

    root: 'resources',
    base: '/assets/',

    build: {
      outDir: '../public/assets',
      emptyOutDir: true,
      manifest: true,

      // Optimize chunk size and splitting
      rollupOptions: {
        input: {
          app: resolve(__dirname, 'resources/js/app.ts'),
          booking: resolve(__dirname, 'resources/js/booking.ts')
        },
        output: {
          // Create separate chunks for vendor libraries
          manualChunks: {
            vendor: ['vue', 'vue-router', 'pinia'],
            ui: ['@headlessui/vue', '@heroicons/vue'],
            utils: ['date-fns', 'zod'],
            charts: ['chart.js', 'vue-chartjs'],
          },
          // Optimize chunk file names for caching
          chunkFileNames: (chunkInfo) => {
            const facadeModuleId = chunkInfo.facadeModuleId
              ? chunkInfo.facadeModuleId.split('/').pop().replace('.ts', '')
              : 'chunk'
            return `chunks/${facadeModuleId}-[hash].js`
          },
          assetFileNames: (assetInfo) => {
            const name = assetInfo.name || 'asset'
            const ext = name.split('.').pop()

            // Organize assets by type
            if (['png', 'jpg', 'jpeg', 'gif', 'webp', 'svg'].includes(ext)) {
              return `images/[name]-[hash].${ext}`
            }
            if (['woff', 'woff2', 'ttf', 'eot'].includes(ext)) {
              return `fonts/[name]-[hash].${ext}`
            }
            if (ext === 'css') {
              return `styles/[name]-[hash].${ext}`
            }
            return `assets/[name]-[hash].${ext}`
          },
        },
      },

      // Performance optimizations
      target: 'es2020',
      minify: isProduction ? 'terser' : false,
      terserOptions: isProduction ? {
        compress: {
          drop_console: true,
          drop_debugger: true,
          pure_funcs: ['console.log', 'console.info'],
        },
        mangle: {
          safari10: true,
        },
        format: {
          comments: false,
        },
      } : undefined,

      // Source maps for debugging
      sourcemap: !isProduction,

      // Chunk size warnings
      chunkSizeWarningLimit: 1000, // KB

      // CSS code splitting
      cssCodeSplit: true,

      // Minify CSS
      cssMinify: isProduction,
    },

    resolve: {
      alias: {
        '@': resolve(__dirname, 'resources/js'),
        '~': resolve(__dirname, 'resources'),
        'vue': 'vue/dist/vue.esm-bundler.js',
      },
      dedupe: ['vue'],
    },

    server: {
      origin: 'http://localhost:5173',
      hmr: {
        overlay: true,
      },
      // Performance optimizations for dev server
      fs: {
        allow: ['..'],
      },
    },

    // CSS preprocessing optimizations
    css: {
      devSourcemap: !isProduction,
      preprocessorOptions: {
        scss: {
          additionalData: `@import "@/styles/variables.scss";`,
        },
      },
      postcss: {
        plugins: isProduction ? [
          require('autoprefixer'),
          require('cssnano')({
            preset: ['default', {
              discardComments: {
                removeAll: true,
              },
              minifySelectors: true,
              minifyParams: true,
            }],
          }),
        ] : [
          require('autoprefixer'),
        ],
      },
    },

    // Dependency optimization
    optimizeDeps: {
      include: [
        'vue',
        'vue-router',
        'pinia',
        '@vueuse/core',
        'date-fns',
        'zod',
      ],
      exclude: [
        // Exclude large dependencies that should be loaded dynamically
        'chart.js',
      ],
    },

    // Performance monitoring
    define: {
      __APP_VERSION__: JSON.stringify(process.env.npm_package_version),
      __BUILD_TIME__: JSON.stringify(new Date().toISOString()),
      __PERFORMANCE_MONITORING__: JSON.stringify(env.VITE_PERFORMANCE_MONITORING === 'true'),
    },

    test: {
      globals: true,
      environment: 'jsdom',
      setupFiles: ['./tests/setup.ts'],
      include: ['tests/**/*.test.ts', 'resources/**/*.test.ts'],
      coverage: {
        provider: 'v8',
        reporter: ['text', 'json', 'html'],
        exclude: [
          'node_modules/',
          'tests/setup.ts',
          'dist/',
        ],
        thresholds: {
          global: {
            branches: 80,
            functions: 80,
            lines: 80,
            statements: 80,
          },
        },
      },
    },
  }
})