# Budget Planner

A VILT application built with Laravel, Inertia, Vue, and Tailwind CSS.

## Requirements

- PHP 8.3 or newer with the SQLite extension
- Composer
- Node.js and npm

## Setup

```bash
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate
npm install
```

Run the backend and frontend in separate terminals:

```bash
php artisan serve
```

```bash
npm run dev
```

Open the local URL printed by `php artisan serve`. The starter page is served from `resources/js/Pages/Home.vue`; Laravel routes live in `routes/web.php`.

For a production asset bundle, run `npm run build`.
