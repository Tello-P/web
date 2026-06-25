#!/usr/bin/env bash
set -e

ROOT="$(cd "$(dirname "$0")" && pwd)"
BACKEND_DIR="$ROOT/backend"
FRONTEND_DIR="$ROOT/frontend"
BACKEND_PORT=8080
FRONTEND_PORT=5173

cleanup() {
  echo ""
  echo "Deteniendo servidores..."
  kill "$BACKEND_PID" "$FRONTEND_PID" 2>/dev/null || true
  wait "$BACKEND_PID" "$FRONTEND_PID" 2>/dev/null || true
}
trap cleanup EXIT INT TERM

# Backend — PHP built-in server apuntando a public/
cd "$BACKEND_DIR"
php -S "127.0.0.1:${BACKEND_PORT}" -t public/ > /tmp/docentrate-backend.log 2>&1 &
BACKEND_PID=$!

# Frontend — Vite dev server
cd "$FRONTEND_DIR"
npm run dev -- --port "$FRONTEND_PORT" --host > /tmp/docentrate-frontend.log 2>&1 &
FRONTEND_PID=$!

echo ""
echo "  DocentRate arrancando..."
echo ""

# Esperar a que ambos estén listos
for i in $(seq 1 20); do
  sleep 0.5
  BACK_OK=false
  FRONT_OK=false
  curl -s -o /dev/null "http://127.0.0.1:${BACKEND_PORT}/api" 2>/dev/null && BACK_OK=true
  curl -s -o /dev/null "http://127.0.0.1:${FRONTEND_PORT}" 2>/dev/null && FRONT_OK=true
  if $BACK_OK && $FRONT_OK; then break; fi
done

echo "  Backend  (API)     →  http://localhost:${BACKEND_PORT}/api"
echo "  Frontend (Web)     →  http://localhost:${FRONTEND_PORT}"
echo ""
echo "  Logs:"
echo "    Backend:  /tmp/docentrate-backend.log"
echo "    Frontend: /tmp/docentrate-frontend.log"
echo ""
echo "  Ctrl+C para parar ambos servidores."
echo ""

wait "$BACKEND_PID" "$FRONTEND_PID"
