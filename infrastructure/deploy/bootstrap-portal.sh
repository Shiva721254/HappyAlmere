#!/usr/bin/env bash
set -euo pipefail

# Bootstrap least-privilege PostgreSQL roles, apply idempotent Identity & Portal EF migrations,
# and lock exact grants for happy_identity_app and happy_portal_app over VerifyFull TLS.
#
# Required environment (load from root-owned 0600 file outside Git):
#   POSTGRES_CONTAINER          Docker container name (default: happyalmere-r1-postgres-1)
#   IDENTITY_MIGRATION_SQL      Path to generated EF Core Identity idempotent SQL script
#   PORTAL_MIGRATION_SQL        Path to generated EF Core Portal idempotent SQL script
#   IDENTITY_MIGRATOR_SECRET    Strong secret for happy_identity_migrator
#   IDENTITY_APP_SECRET         Strong secret for happy_identity_app
#   PORTAL_MIGRATOR_SECRET      Strong secret for happy_portal_migrator
#   PORTAL_APP_SECRET           Strong secret for happy_portal_app

POSTGRES_CONTAINER="${POSTGRES_CONTAINER:-happyalmere-r1-postgres-1}"
IDENTITY_MIGRATION_SQL="${IDENTITY_MIGRATION_SQL:?Set IDENTITY_MIGRATION_SQL}"
PORTAL_MIGRATION_SQL="${PORTAL_MIGRATION_SQL:?Set PORTAL_MIGRATION_SQL}"
IDENTITY_MIGRATOR_SECRET="${IDENTITY_MIGRATOR_SECRET:?Set IDENTITY_MIGRATOR_SECRET}"
IDENTITY_APP_SECRET="${IDENTITY_APP_SECRET:?Set IDENTITY_APP_SECRET}"
PORTAL_MIGRATOR_SECRET="${PORTAL_MIGRATOR_SECRET:?Set PORTAL_MIGRATOR_SECRET}"
PORTAL_APP_SECRET="${PORTAL_APP_SECRET:?Set PORTAL_APP_SECRET}"
CATALOG_MODERATOR_SECRET="${CATALOG_MODERATOR_SECRET:-}"

docker exec -i "$POSTGRES_CONTAINER" psql -X -v ON_ERROR_STOP=1 -U happy_migrator -d happyalmere \
  --set=id_mig="$IDENTITY_MIGRATOR_SECRET" \
  --set=id_app="$IDENTITY_APP_SECRET" \
  --set=pt_mig="$PORTAL_MIGRATOR_SECRET" \
  --set=pt_app="$PORTAL_APP_SECRET" <<'SQL'
DO $$
BEGIN
  IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'happy_identity_owner') THEN
    CREATE ROLE happy_identity_owner NOLOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'happy_portal_owner') THEN
    CREATE ROLE happy_portal_owner NOLOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS;
  END IF;
END $$;
SELECT format('CREATE ROLE happy_identity_migrator LOGIN PASSWORD %L NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS', :'id_mig')
WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'happy_identity_migrator') \gexec
SELECT format('CREATE ROLE happy_identity_app LOGIN PASSWORD %L NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS', :'id_app')
WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'happy_identity_app') \gexec
SELECT format('CREATE ROLE happy_portal_migrator LOGIN PASSWORD %L NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS', :'pt_mig')
WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'happy_portal_migrator') \gexec
SELECT format('CREATE ROLE happy_portal_app LOGIN PASSWORD %L NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS', :'pt_app')
WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'happy_portal_app') \gexec

GRANT happy_identity_owner TO happy_identity_migrator;
GRANT happy_portal_owner TO happy_portal_migrator;
GRANT CONNECT ON DATABASE happyalmere TO happy_identity_migrator, happy_identity_app, happy_portal_migrator, happy_portal_app;

CREATE SCHEMA IF NOT EXISTS identity AUTHORIZATION happy_identity_owner;
CREATE SCHEMA IF NOT EXISTS portal AUTHORIZATION happy_portal_owner;
REVOKE ALL ON SCHEMA identity FROM PUBLIC;
REVOKE ALL ON SCHEMA portal FROM PUBLIC;
GRANT USAGE, CREATE ON SCHEMA identity TO happy_identity_owner;
GRANT USAGE ON SCHEMA identity TO happy_identity_app;
GRANT USAGE, CREATE ON SCHEMA portal TO happy_portal_owner;
GRANT USAGE ON SCHEMA portal TO happy_portal_app;
SQL

export PGPASSWORD="$IDENTITY_MIGRATOR_SECRET"
docker exec -i -e PGPASSWORD -e "PGOPTIONS=-c role=happy_identity_owner" "$POSTGRES_CONTAINER" \
  psql -X -v ON_ERROR_STOP=1 \
  --dbname="host=localhost dbname=happyalmere user=happy_identity_migrator sslmode=verify-full sslrootcert=/var/lib/postgresql-tls/server.crt" \
  < "$IDENTITY_MIGRATION_SQL"
unset PGPASSWORD

export PGPASSWORD="$PORTAL_MIGRATOR_SECRET"
docker exec -i -e PGPASSWORD -e "PGOPTIONS=-c role=happy_portal_owner" "$POSTGRES_CONTAINER" \
  psql -X -v ON_ERROR_STOP=1 \
  --dbname="host=localhost dbname=happyalmere user=happy_portal_migrator sslmode=verify-full sslrootcert=/var/lib/postgresql-tls/server.crt" \
  < "$PORTAL_MIGRATION_SQL"
unset PGPASSWORD

docker exec -i "$POSTGRES_CONTAINER" psql -X -v ON_ERROR_STOP=1 -U happy_migrator -d happyalmere <<'SQL'
GRANT SELECT, INSERT, UPDATE, DELETE ON
  identity.users, identity.roles, identity.user_roles,
  identity.user_claims, identity.role_claims, identity.user_logins, identity.user_tokens
  TO happy_identity_app;
GRANT USAGE ON SEQUENCE identity.user_claims_id_seq, identity.role_claims_id_seq TO happy_identity_app;
REVOKE ALL ON identity."__EFMigrationsHistory" FROM happy_identity_app;

GRANT SELECT, INSERT, UPDATE, DELETE ON
  portal.user_favorites, portal.business_submissions, portal.business_claims, portal.portal_audit_events
  TO happy_portal_app;
REVOKE ALL ON portal."__EFMigrationsHistory" FROM happy_portal_app;
SQL

if [ -n "$CATALOG_MODERATOR_SECRET" ]; then
  docker exec -i "$POSTGRES_CONTAINER" psql -X -v ON_ERROR_STOP=1 -U happy_migrator -d happyalmere \
    --set=mod_secret="$CATALOG_MODERATOR_SECRET" <<'SQL'
SELECT format('CREATE ROLE happy_catalog_moderator LOGIN PASSWORD %L NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS', :'mod_secret')
WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'happy_catalog_moderator') \gexec
GRANT CONNECT ON DATABASE happyalmere TO happy_catalog_moderator;
GRANT USAGE ON SCHEMA catalog, discovery TO happy_catalog_moderator;
GRANT SELECT ON catalog.cities, catalog.categories TO happy_catalog_moderator;
GRANT SELECT, INSERT ON discovery.discovery_entries TO happy_catalog_moderator;
SQL
fi

echo "Identity and Portal least-privilege bootstrap complete."
