# F2F Web

## Requirements

- PHP 8.3 or newer
- Composer
- Node.js and npm
- MySQL or MariaDB

## Quick Install

Clone the project:

```bash
git clone git@gitlab.com:hope_newapps2026/hc_relief.git
cd hc_relief
```

Install dependencies:

```bash
composer install
npm install
```

Create the environment file:

On Windows PowerShell:

```powershell
cp .env.example .env
php artisan key:generate
```

Create the MySQL database:

Update `.env` with your database settings:

```
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=hc_relief
DB_USERNAME=root
DB_PASSWORD=
```

Run migrations and seed the required reference data:

```bash
php artisan migrate --seed
```

Generate permissions, create an admin user, and assign super admin:

```bash
php artisan shield:generate --all --panel=admin
php artisan make:filament-user
php artisan shield:super-admin
```

If your admin user is not ID `1`, replace `1` with the correct user ID.

Build frontend assets:

```bash
npm run build
```

Start the app:

```bash
php artisan serve
```

Open the admin panel:

```text
http://127.0.0.1:8000/admin
```
