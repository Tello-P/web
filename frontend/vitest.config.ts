import { defineConfig, mergeConfig } from 'vitest/config'
import viteConfig from './vite.config.ts'

export default mergeConfig(
  viteConfig,
  defineConfig({
    test: {
      environment: 'jsdom',
      include: ['tests/**/*.test.ts'],
      setupFiles: ['tests/support/setup.ts'],
      restoreMocks: true,
      env: { VITE_API_BASE_URL: 'http://api.test', TZ: 'UTC' },
      coverage: {
        provider: 'v8',
        include: ['src/**/*.{ts,vue}'],
        // src/dev se prueba (tests/design/pages), pero no llega a producción ni sube la nota.
        exclude: ['src/types/**', 'src/dev/**'],
        reporter: ['text', 'html', 'lcov'],
        thresholds: { statements: 96, branches: 95, functions: 98, lines: 98 },
      },
    },
  }),
)
