import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

// Em desenvolvimento o Vite corre em :5173 e reencaminha /api para o PHP em :8080.
// Em produção o build vai para server/public/app e é servido pelo próprio PHP.
export default defineConfig({
  plugins: [react()],
  server: {
    proxy: {
      '/api': process.env.API_URL ?? 'http://127.0.0.1:8080',
    },
  },
  build: {
    outDir: '../server/public/app',
    emptyOutDir: true,
  },
});
