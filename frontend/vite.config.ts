import react from '@vitejs/plugin-react';
import { defineConfig } from 'vitest/config';

// Dev-сервер: проксируем /api на nginx, чтобы не держать отдельный CORS.
export default defineConfig({
    plugins: [react()],
    server: { host: true, port: 5173, proxy: { '/api': 'http://nginx:80' } },
    test: {
        environment: 'jsdom',
        setupFiles: ['./src/tests/setup.ts'],
        include: ['src/**/*.test.{ts,tsx}'],
        coverage: { provider: 'v8', include: ['src/**'], exclude: ['src/tests/**', 'src/main.tsx'] },
    },
});
