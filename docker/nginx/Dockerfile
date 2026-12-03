FROM node:22-bookworm-slim AS frontend
WORKDIR /app
COPY frontend-v3/package.json frontend-v3/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY frontend-v3/ ./
ARG VITE_LR_ESTIMATE_INTEGRATION=0
ENV VITE_LR_ESTIMATE_INTEGRATION=${VITE_LR_ESTIMATE_INTEGRATION}
RUN npm run build

FROM nginx:1.28.3
RUN apt-get update && apt-get install -y --no-install-recommends openssl && rm -rf /var/lib/apt/lists/* && mkdir -p /var/www/lirocha
COPY --from=frontend /app/dist/ /var/www/lirocha/
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY docker/nginx/start.sh /docker-entrypoint.d/40-lirocha-local-tls.sh
RUN chmod 0755 /docker-entrypoint.d/40-lirocha-local-tls.sh
