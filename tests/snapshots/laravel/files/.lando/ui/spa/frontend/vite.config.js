import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

// It runs in the Lando PHP container: listen on every interface, on the port the environment
// publishes on the host (http://localhost:5173).
export default defineConfig({
    plugins: [react()],
    server: {
        host: true,
        port: 5173,
        strictPort: true,
    },
});
