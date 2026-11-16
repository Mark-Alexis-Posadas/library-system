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

Create an account at `/register` or sign in at `/login`. The API issues Sanctum personal access tokens; send them as `Authorization: Bearer <token>`. Protected API routes include books, members, categories, borrowings, returns, reports, settings, and profile management.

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
