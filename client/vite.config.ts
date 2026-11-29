import { defineConfig, loadEnv } from 'vite'
import vue from '@vitejs/plugin-vue'

// The dev server proxies API calls to the Symfony app, so the browser sees a single origin
// (no CORS setup needed for the demo).
export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), '')
  const target = env.VITE_API_TARGET || 'http://localhost:8080'

  return {
    plugins: [vue()],
    server: {
      port: 5173,
      proxy: {
        '/v1': { target, changeOrigin: true },
        '/health': { target, changeOrigin: true },
      },
    },
  }
})
