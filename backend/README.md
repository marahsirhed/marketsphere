> **Integration update:** The live frontend and backend have now been
> integrated and tested on Lab and Full. See the
> [main project README](../README.md) for current setup, supported
> features and verified results. Older checkpoint notes below are
> retained as historical development documentation.

# MarketSphere Backend

## Stack
- Laravel 13
- PHP 8.3
- MySQL
- Redis
- Raw SQL

## Local setup
1. Install PHP, Composer, MySQL and Redis.
2. Start MySQL and Redis.
3. Prepare the course shopdb database locally.
4. Run composer install --no-scripts.
5. Copy .env.example to .env if it does not exist.
6. Configure local database credentials in .env.
7. Run php artisan key:generate for first setup.
8. Run php artisan package:discover.
9. Run php artisan serve.

Health check:
GET http://127.0.0.1:8000/api/health

## Team responsibilities
- Shahd: routes/auth.php and routes/merchant.php
- Waad: routes/shopper.php

Do not commit .env, vendor or database backups.
Do not run migrate:fresh on the course database.

The health endpoint is working.
Authentication and marketplace endpoints are still under development.

## API documentation

See [API Documentation](docs/API.md) for authentication,
merchant endpoints, request fields and manual tests.

The authentication and merchant APIs have been tested
on the Lab database. Full database testing and frontend
integration are pending.
