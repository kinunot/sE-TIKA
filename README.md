# E-TIKA Police

**Ethics and professional-standards training for police personnel: scenario-based practice, knowledge checks, and a private record of your own reflections.**

> **Research prototype. Not an official PNP system.** This tool is for learning, reflection and pilot testing. It is not used for personnel evaluation. Scenario content and feedback require expert validation and alignment with current policies and law before any field use.

## What it does

E-TIKA Police lets a trainee work through realistic ethical scenarios, see an immediate debrief, and keep a private record of their reasoning.

- **Five modules**, each with 20 scenarios: Integrity, Accountability, Service, Professionalism and Courage (100 scenarios in total, at Foundation, Intermediate and Advanced levels).
- **Scenario training:** choose an action, then see the outcome, the guiding principle and the recommended action. Reflections (up to 500 characters) can be added, edited and deleted.
- **Knowledge check:** 8 questions with an explanation for each answer. The first answer to each question is locked.
- **Dashboard:** progress, first-try best-practice rate, reflections saved, the next scenario and the next milestone.
- **My Training Records:** every attempt, reflection and knowledge result, with data export.
- **Achievements:** a certificate for each completed module (printable) and eight milestones.
- **Accounts:** registration with an emailed 6-digit verification code, sign-in, and a Settings page (profile, privacy and data, account deletion).
- **Privacy:** an in-app privacy notice, consent recorded at registration, download-my-data, and delete-my-account.
- **About and safeguards**, **Send feedback**, scenario search, and a responsive layout with collapsible sidebar.

## Tech stack

| Layer | Technology |
|---|---|
| Backend | Laravel (PHP 8.4), REST API under `/api/v1`, Laravel Sanctum cookie-based SPA authentication |
| Database | MySQL (XAMPP for local development) |
| Frontend | Vite, React, TypeScript, React Router, TanStack Query, Axios, React Hook Form, Zod |
| Styling | Plain CSS design tokens (no CSS framework), Inter and Source Serif 4 fonts |

## Project structure

```
sE-TIKA/
  backend/    Laravel API (controllers, services, seeders, migrations)
  frontend/   Vite + React + TypeScript single-page app
```

## Getting started (Windows, XAMPP)

### Requirements

- PHP 8.4 and Composer
- Node.js (current LTS) and npm
- XAMPP with MySQL running (or any MySQL server)
- Git

### 1. Backend

```powershell
cd backend
composer install
copy .env.example .env
php artisan key:generate
```

Create an empty MySQL database named `etika` (for example in phpMyAdmin), then open `backend\.env` and check these settings:

```
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=etika
DB_USERNAME=root
DB_PASSWORD=

SESSION_DOMAIN=localhost
SANCTUM_STATEFUL_DOMAINS=localhost:5173
```

Then:

```powershell
php artisan migrate
php artisan db:seed
php artisan serve
```

The API runs at `http://localhost:8000`.

> Do not run `php artisan migrate:fresh` on a database that holds real data. The seeders use `updateOrCreate`, so they are safe to run again.

### 2. Email (needed for registration codes)

Registration sends a 6-digit code by email. For local testing you can set `MAIL_MAILER=log`, and the code is written to `backend/storage/logs/laravel.log` instead of being sent. To send real email, configure SMTP in `backend\.env`, for example with Gmail and an App Password:

```
MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=<your address>
MAIL_PASSWORD=<your app password>
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=<your address>
MAIL_FROM_NAME="E-TIKA Police"
```

Then run `php artisan config:clear`. Never commit `.env` or share these values.

### 3. Frontend

```powershell
cd frontend
npm install
npm run dev
```

Open **http://localhost:5173**. Use `localhost`, not `127.0.0.1`, because the session cookie is configured for `localhost`. The Vite dev server proxies `/api` and `/sanctum` to the backend on port 8000.

## Scenario content

Scenario content lives in `backend/database/seed-data/`:

- `scenarios/<module>.json` holds the full scenarios (summary, situation, options with outcomes and principles, and the recommended action).
- `scenario-briefs.json` holds the titles, levels and short summaries for all 100 scenarios.

Re-run the scenario seeder after editing:

```powershell
php artisan db:seed --class=ScenarioSeeder
```

## Security notes

- Cookie-based Sanctum authentication with CSRF protection.
- Rate limits on sign-in, registration, verification, answers, feedback and data export or delete.
- Correct answers are never sent to the browser before the user answers.
- Passwords and verification codes are stored hashed. Text input is sanitised.
- Admin endpoints return aggregate counts only, never individual reflections.
- Security headers are set by middleware.

Before any public deployment: use HTTPS, set `APP_ENV=production` and `APP_DEBUG=false`, lock down CORS and `SANCTUM_STATEFUL_DOMAINS`, use secure session cookies, keep dependencies updated (`composer audit`, `npm audit`), and set up logging, alerts and tested backups.

## Privacy

The app collects a name, email, hashed password, scenario attempts, reflections, knowledge results, certificates and feedback. Users can read the privacy notice in the app, download their data, and delete their account from **Settings**. Users are asked not to enter real names, real incident details or confidential records. Review the privacy notice and fill in its placeholders (`frontend/src/content/privacyNotice.ts`) before real participants use the system.

## Contributing and contact

This is a research project. For questions or privacy requests, contact the E-TIKA Team at etikateam1@gmail.com.

## Disclaimer

E-TIKA Police is a research prototype and is **not** an official Philippine National Police application. It does not provide legal advice, and its scenarios are training exercises only.
