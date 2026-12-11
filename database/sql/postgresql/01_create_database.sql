-- Jalankan dari database postgres dengan akun yang berwenang membuat database.
-- Aktifkan auto-commit untuk langkah ini.
-- Role nala_helpdesk_app harus sudah tersedia di VM PostgreSQL.
-- Sesuaikan nama database dan role dengan nilai DB_DATABASE dan DB_USERNAME.

CREATE DATABASE nala_helpdesk
    WITH OWNER = nala_helpdesk_app
         TEMPLATE = template0
         ENCODING = 'UTF8';
