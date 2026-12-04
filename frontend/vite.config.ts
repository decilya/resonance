import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

// Dev-сервер: проксируем /api на nginx, чтобы не держать отдельный CORS.
export default defineConfig({
    plugins: [react()],
    server: {host: true, port: 5173, proxy: {'/api': 'http://nginx:80'}},
});
