-- ------------------------------------------------------------------
-- Se ejecuta UNA vez al crear el volumen de PostgreSQL (docker compose).
-- También puedes correrlo a mano en tu PostgreSQL local (pgAdmin / psql)
-- conectado como superusuario "postgres":
--
--     psql -U postgres -f docker/postgres/init/01-roles.sql
--
-- Por qué un rol propio: los SUPERUSER (y los roles con BYPASSRLS) ignoran
-- las políticas de Row Level Security. La aplicación debe conectarse con un
-- rol normal para que PostgreSQL haga cumplir el aislamiento por tenant.
-- ------------------------------------------------------------------

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'pedidosya') THEN
        CREATE ROLE pedidosya LOGIN PASSWORD 'secret' NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS;
    END IF;
END
$$;

SELECT 'CREATE DATABASE pedidosya OWNER pedidosya ENCODING ''UTF8'' TEMPLATE template0'
WHERE NOT EXISTS (SELECT 1 FROM pg_database WHERE datname = 'pedidosya')\gexec

SELECT 'CREATE DATABASE pedidosya_test OWNER pedidosya ENCODING ''UTF8'' TEMPLATE template0'
WHERE NOT EXISTS (SELECT 1 FROM pg_database WHERE datname = 'pedidosya_test')\gexec
