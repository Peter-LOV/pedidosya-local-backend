# PostgreSQL 16 con el script de inicialización incluido en la imagen
# (sin bind mounts: la imagen es autocontenida y reproducible en cualquier máquina).
FROM postgres:16-alpine

COPY --chmod=0755 init/ /docker-entrypoint-initdb.d/
# Quita CRLF si Git los agregó en Windows
RUN sed -i 's/\r$//' /docker-entrypoint-initdb.d/*.sh
