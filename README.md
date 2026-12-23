<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## Authentication API

The sign-in page uses same-origin Laravel session authentication. JSON endpoints
are available under `/api/auth`; the browser frontend sends the session cookie
and Laravel's CSRF token with state-changing requests.

| Method | Endpoint | Success |
| --- | --- | --- |
| `POST` | `/api/auth/register` | `201` with `{ "user": { "id", "name", "email", "role" } }` |
| `POST` | `/api/auth/login` | `200` with `{ "user": { "id", "name", "email", "role" } }` |
| `GET` | `/api/auth/me` | `200` with the current user, or `401` if signed out |
| `POST` | `/api/auth/logout` | `204` |

Registration accepts `name`, `email`, `password`, and `password_confirmation`.
Passwords must be at least eight characters. Invalid input and login credentials
return `422` JSON validation errors. Registration is limited to 10 attempts per
minute and login to 5 attempts per minute.

## Local database (XAMPP)

The project is configured for the XAMPP MySQL/MariaDB server at
`127.0.0.1:3306`, using the `ccs_equipment_borrowing` database and XAMPP's
default `root` account with an empty password. Start MySQL in the XAMPP Control
Panel before running Artisan commands. If your root account has a password,
set `DB_PASSWORD` in `.env` to that value.

For a fresh setup, create the database in phpMyAdmin or MySQL, then run:

```powershell
php artisan migrate
php artisan db:seed --class=EquipmentSeeder
```

The equipment seeder adds the sample catalog entries. Existing SQLite data is
not removed when switching databases.

## Equipment and borrowing API

Equipment and borrowing endpoints require the authenticated same-origin session.
They accept and return JSON. Lists are paginated (`data`, `links`, and `meta`).
New accounts always receive the `user` role; the role cannot be set during
registration. Admins use the separate admin request list and cannot create,
cancel, or return user borrowing requests.

| Method | Endpoint | Access | Purpose |
| --- | --- | --- | --- |
| `GET` | `/api/equipment` | User/admin | List active equipment and availability |
| `GET` | `/api/equipment/{id}` | User/admin | View an equipment item |
| `GET` | `/api/requests` | User | List the signed-in user's requests |
| `POST` | `/api/requests` | User | Request equipment |
| `GET` | `/api/requests/{id}` | User/owner | View an owned request |
| `DELETE` | `/api/requests/{id}` | User/owner | Cancel a pending request |
| `POST` | `/api/requests/{id}/return` | User/owner | Record return of approved equipment |
| `POST` | `/api/admin/equipment` | Admin | Add equipment |
| `PUT/PATCH` | `/api/admin/equipment/{id}` | Admin | Edit equipment |
| `DELETE` | `/api/admin/equipment/{id}` | Admin | Deactivate equipment |
| `GET` | `/api/admin/requests?status=pending` | Admin | List all requests, optionally filtered |
| `PATCH` | `/api/admin/requests/{id}/status` | Admin | Approve/reject a request or record a return |

Create a request with `equipment_id`, `borrow_date` (`YYYY-MM-DD`),
`return_date` (`YYYY-MM-DD`), and `purpose`. It returns `201` with a `data`
object containing the request ID, equipment details, dates, purpose, `status`,
`is_overdue`, and timestamps. New requests start as `pending`.

Example request:

```json
{
  "equipment_id": 1,
  "borrow_date": "2026-12-10",
  "return_date": "2026-12-12",
  "purpose": "Course project"
}
```

Example response:

```json
{
  "data": {
    "id": 42,
    "equipment_id": 1,
    "equipment": {
      "id": 1,
      "name": "Laptop",
      "category": "Computer",
      "icon": "💻"
    },
    "borrow_date": "2026-12-10",
    "return_date": "2026-12-12",
    "purpose": "Course project",
    "status": "pending",
    "is_overdue": false,
    "requested_at": "2026-12-08T10:00:00.000000Z",
    "approved_by": null,
    "returned_at": null,
    "borrower": {
      "id": 7,
      "name": "Ada Lovelace",
      "email": "ada@example.com"
    }
  }
}
```

Request statuses are `pending`, `approved`, `rejected`, and `returned`.
Admins approve or reject pending requests using `{"status":"approved"}` or
`{"status":"rejected"}`. An approved request can be marked returned by its
borrower through the return endpoint or by an admin using
`{"status":"returned"}`. Approved requests make the equipment unavailable;
pending requests do not reserve it. If two pending requests compete for the
same item, only one can be approved. The server validates availability and
date order and returns `422` for invalid input or conflicts, `401` for missing
authentication, `403` for non-admin access, `404` for missing or unowned
requests, and `409` for invalid cancellation/return state transitions.

Equipment responses use `data` with `id`, `name`, `category`, `icon`,
`is_active`, and computed `available`. Admin equipment creation accepts
`name`, `category`, optional `icon`, and optional `is_active`. Deleting an item
deactivates it, preserving its borrowing history.

To create a new admin account, run this from a trusted terminal in the project
folder and follow the prompts. The password is entered without being echoed:

```powershell
php artisan admin:create
```

Public registration cannot grant admin access. To promote an existing user
instead, use Tinker from a trusted operator environment:

```php
App\Models\User::where('email', 'user@example.com')->firstOrFail()
    ->forceFill(['role' => 'admin'])->save();
```

`php artisan db:seed --class=EquipmentSeeder` adds the sample equipment used by the current frontend.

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
