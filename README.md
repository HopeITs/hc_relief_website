# F2F Web

## Requirements

- PHP 8.3 or newer
- Composer
- Node.js and npm
- MySQL or MariaDB

## Quick Install

Install dependencies:

```bash
composer install
npm install
```

Create the environment file:

On Windows PowerShell:

```powershell
Copy-Item .env.example .env
php artisan key:generate
```

Create the MySQL database:

Update `.env` with your database settings:

Run migrations and seed the required reference data:

```bash
php artisan migrate --seed
```

Generate permissions, create an admin user, and assign super admin:

```bash
php artisan shield:generate --all --panel=admin
php artisan make:filament-user --panel=admin
php artisan shield:super-admin --user=1 --panel=admin
```

If your admin user is not ID `1`, replace `1` with the correct user ID.

Build frontend assets:

```bash
npm run build
```

Start the app:

```bash
composer run dev
```

Open the admin panel:

```text
http://127.0.0.1:8000/admin
```
