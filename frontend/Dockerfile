# syntax=docker/dockerfile:1
# ======================================================================
# Frontend PedidosYa Local · Sprint 7 · build multi-etapa
#
#   build    node:22-alpine     instala dependencias y compila la SPA (Vite)
#   runtime  nginx-unprivileged solo los archivos estáticos + nginx.conf
#
# La imagen final no lleva Node, node_modules ni el código fuente, y corre
# como el usuario "nginx" (uid 101) en el puerto 8080 (sin root).
# ======================================================================

FROM node:22-alpine AS build
WORKDIR /src

# Capa de dependencias: solo se invalida si cambia package*.json
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY . .
RUN npm run build


FROM nginxinc/nginx-unprivileged:1.27-alpine AS runtime

# La configuración por defecto se reemplaza por la nuestra
COPY nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=build /src/dist /usr/share/nginx/html

USER 101
EXPOSE 8080

HEALTHCHECK --interval=15s --timeout=3s --start-period=10s --retries=3 \
  CMD wget -q -O /dev/null http://127.0.0.1:8080/healthz || exit 1
