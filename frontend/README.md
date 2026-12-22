# Frontend de DocentRate

- `npm ci && npm run dev`: http://localhost:5173, con la API en `VITE_API_BASE_URL` (`.env.development`).
- `npm test` y `npm run test:coverage`: Vitest sobre una API falsa (`tests/support/`), sin red.
- `npm run build`: comprueba tipos (también los de los tests) y genera `dist/`.
- `src/api/` habla con el backend, `src/stores/auth.ts` guarda la sesión y `src/views/` tiene una vista por ruta.
- Reglas de negocio en `../docs/funcionamiento.md`; puesta en marcha completa en `../README.md`.
