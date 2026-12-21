# Unimark Techsol backend

This directory is deployed separately from the static frontend.

## Server setup
1. Upload/deploy this directory to the FTP account's document root under `backend/`.
2. In cPanel File Manager, copy `config/local.example.php` to `config/local.php`.
3. Edit `config/local.php` on the server with the real database password. Never commit that file.
4. In phpMyAdmin, select the Unimark database and import `database/schema.sql`.
5. Visit `/backend/api/health.php` to verify the API and database connection.

## Contact endpoint
POST JSON to `/backend/api/contact.php`:
```json
{"name":"Example Person","email":"person@example.com","phone":"+91...","company":"Example Ltd","message":"Please contact me."}
```

Admin dashboard, SMTP notifications and rate limiting are the next implementation phase. Do not expose database credentials in the public repository.
