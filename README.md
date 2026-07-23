# Bima — PHP Insurance Claims System

Baseline for refactor. Multi-role web app (member, admin, assessor, police, doctor, fire brigade, local gov, company admin, official).

## Stack
- PHP + PDO (MySQL via XAMPP)
- PHPMailer (`composer`)
- Role-based dashboards under named folders

## Setup
1. Place under `C:\xampp\htdocs\Bima\Bima`
2. Create MySQL database (see `includes/db.php`)
3. `composer install`
4. Open `http://localhost/Bima/Bima/`

## Refactor goals (next)
- Clear MVC / service layout
- Central config (no hardcoded DB in includes)
- Shared auth + routing
- Safer uploads and env-based secrets
