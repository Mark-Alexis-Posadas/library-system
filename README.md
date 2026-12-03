<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## React application

The React single-page application is in the sibling `../client/` folder; Laravel in this folder serves the JSON API and database-backed data. The client uses React Router for navigation and loads data from the authenticated `/api` endpoints. Its screens are organized by feature under `client/src/features/`, with shared API and UI code under `client/src/shared/`.

The client uses TanStack Query for API data and Zustand for UI state and the bearer token. Tokens are kept in `sessionStorage`, so they survive page reloads but are cleared when the browser tab session ends. JavaScript running on this origin can access that storage. Sanctum tokens expire after 120 minutes by default; configure `SANCTUM_EXPIRATION` to change this.

To run the application locally, start the Laravel API from this folder:

1. Configure `.env` with the database connection and application key.
2. Install backend dependencies with `composer install`.
3. Run `php artisan migrate` and `php artisan storage:link`.
4. Start Laravel with `php artisan serve`.

In another terminal, start the client:

1. Change to `../client/` and run `npm install`.
2. Copy `.env.example` to `.env.local` if you need to change the API proxy target.
3. Run `npm run dev` and open the Vite URL (normally `http://localhost:5173`).

The client uses Vite and TypeScript. Run `npm run typecheck` to check TypeScript and `npm run build` to create the production bundle. It proxies `/api` and `/storage` requests to `http://127.0.0.1:8000` by default. Set `VITE_API_PROXY_TARGET` in `../client/.env.local` to use another backend address. When hosting the built client on a different origin, set `VITE_API_URL` to the Laravel server's base URL and configure the server's `CORS_ALLOWED_ORIGINS` with the client origin.

## Management access rollout

1. Identify the first admin and approved staff independently of the old signup list. Verify control of an existing account before granting it access. An email in the old database alone is insufficient.
2. Take all old API instances out of traffic before migration. Deploy the role-enforcing backend, clear or rebuild cached routes, and run `php artisan migrate --force` from `server/`. All existing users start with a null role. Public registration is closed.
3. From a trusted server shell, run `php artisan library:access operator@example.com admin` for a verified existing account. For a fresh installation or a new operator, append `--create` and enter the name and password at the prompts. Creation refuses an existing email.
4. Run `php artisan library:access staff@example.com staff` for each verified staff account. Use `none` to withdraw management access. Role changes through the command revoke existing bearer tokens. Keep at least one administrator available.
5. Deploy the matching frontend, restart long-lived application processes, then bring the new API into traffic. Verify admin and staff login at `/login`, staff circulation access, and admin-only settings. Keep the old API offline during a rollback until equivalent restrictions are in place.

Admins and staff can manage books, categories, member records, borrowings, and returns, view the dashboard and reports, and update their own profiles. Only admins can read or change settings or provision accounts through `POST /api/accounts` with `name`, `email`, `password`, `password_confirmation`, and `role` (`admin` or `staff`). The endpoint returns the created account. The operator signs in separately. Unassigned accounts cannot obtain a new login token or access management endpoints. Existing valid tokens can still identify their own account and sign out. Laravel checks the current database role on every management request.

## Member portal rollout and enrollment

Run `php artisan migrate --force` from the server directory before deploying code that uses the new link. Refresh cached routes, deploy the matching React build, and restart long-lived API processes. Existing roles stay as assigned. The migration adds a nullable unique foreign key from `users.member_id` to `members.id` and leaves every existing account unlinked. Deleting a member clears that link.

An admin opens the selected record at `/members/:id` and uses **Member portal access**. Verify the person's identity and control of the account email, choose create or link, enter the account email explicitly, and confirm verification. Creation also requires a password and confirmation. Linking accepts an existing unassigned account or an unlinked member account and revokes its old API tokens. Management accounts cannot be enrolled. The equivalent API is `POST /api/members/{member}/enrollment` with `mode` (`create` or `link`), `email`, and `verified`; creation additionally requires `password` and `password_confirmation`. Public registration stays closed.

Members sign in at `/login`. The portal opens at `/portal/loans`, with separate `/portal/history` and `/portal/fines` views. Each uses the corresponding paginated GET endpoint under `/api/portal`. History includes current and returned loans. Recorded fines use the fine ledger when present, otherwise the amount recorded on the borrowing at return. A borrowing-only charge has no recorded payment status. The portal offers no member write operations.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
