# Taskora

Taskora is a Laravel application. It runs in Docker (PHP-FPM and Nginx) and uses a PostgreSQL database on the shared posbizcore server.

- Developer setup: [docs/developer-setup.md](docs/developer-setup.md)
- Project brain (decisions, release notes, knowledge): [.brain/README.md](.brain/README.md), rules in [docs/brain-setup.md](docs/brain-setup.md)

Quick start, once the posbizcore stack is running and `.env` is set up:

```bash
docker compose up -d --build
docker compose exec app php artisan migrate
```

The app is served at http://localhost:8083. Run the tests with `docker compose exec app php artisan test`.
