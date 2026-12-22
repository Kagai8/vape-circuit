-- Runs once when the Postgres volume is first initialised.
-- Creates the dedicated database PHPUnit uses (see phpunit.xml); tests run with
-- RefreshDatabase and never touch the development database.
SELECT format('CREATE DATABASE %I', 'vape-circuit-testing')
WHERE NOT EXISTS (
    SELECT 1 FROM pg_database WHERE datname = 'vape-circuit-testing'
)\gexec
