# Bima — PHP Insurance Claims System

Baseline for refactor. Multi-role web app (member, admin, assessor, police, doctor, fire brigade, local gov, company admin, official).

## Stack
- PHP + PDO (MySQL via XAMPP)
- PHPMailer (`composer`)
- Role-based dashboards under named folders

## Setup (Windows / XAMPP)
1. Place under `C:\xampp\htdocs\Bima\Bima`
2. Create MySQL database (see `includes/db.php`)
3. `composer install`
4. Open `http://localhost/Bima/Bima/`

## Setup (Linux / Cloud Agent)
One-shot bootstrap (installs PHP/Composer/MariaDB if missing, installs
dependencies, and creates + seeds the database):

```
bash scripts/install.sh   # idempotent
bash scripts/start.sh      # starts MariaDB, serves on http://localhost:8000
```

Or run the steps manually (requires PHP 8.x with `pdo_mysql`/`mbstring`/`curl`,
Composer, and MariaDB/MySQL already installed):

1. `composer install --no-interaction`
2. `bash scripts/setup-db.sh` — starts MariaDB, creates the `baraka` database,
   loads `scripts/schema.sql` (schema + dev seed data), and seeds the admin user.
3. `php -S 0.0.0.0:8000 -t .`
4. Open `http://localhost:8000/`

`scripts/schema.sql` is the database schema, reverse-engineered from the app's
queries (the project historically shipped without one). It also seeds demo
accounts for local use:

| Username       | Password       | Role          |
| -------------- | -------------- | ------------- |
| `admin`        | `admin123`     | admin         |
| `companyadmin` | `Password123!` | company_admin |
| `assessor`     | `Password123!` | assessor      |
| `member`       | `Password123!` | member        |

## Refactor goals (next)
- Clear MVC / service layout
- Central config (no hardcoded DB in includes)
- Shared auth + routing
- Safer uploads and env-based secrets
