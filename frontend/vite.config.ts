import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import tailwindcss from '@tailwindcss/vite'
import icons from 'unplugin-icons/vite'

// https://vite.dev/config/
export default defineConfig({
  // Los iconos se compilan como componentes: nada se pide a terceros en ejecución.
  plugins: [vue(), tailwindcss(), icons({ compiler: 'vue3', scale: 1.25, defaultClass: 'shrink-0' })],
  server: {
    port: 5173,
  },
})
