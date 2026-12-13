import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

// It runs in the Lando PHP container: listen on every interface, on the port the environment
// publishes on the host (VITE_PORT, set by Lenv; http://localhost:__VITE_PORT__ here).
export default defineConfig({
    plugins: [react()],
    server: {
        host: true,
        port: Number(process.env.VITE_PORT ?? 5173),
        strictPort: true,
    },
});
