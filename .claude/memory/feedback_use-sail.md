---
name: feedback_use-sail
description: Always use Laravel Sail (./vendor/bin/sail) instead of docker compose exec for running artisan, tinker, and other Laravel commands in this workspace
metadata:
  type: feedback
---

Use `./vendor/bin/sail artisan ...` (or `sail tinker`, `sail php`, etc.) instead of `docker compose exec laravel.test php artisan ...`.

**Why:** The user explicitly prefers Sail's CLI wrapper for this workspace — it handles the correct container, user, and environment automatically.

**How to apply:** Any time you need to run `php artisan`, `php`, or similar commands, use `./vendor/bin/sail artisan` or `./vendor/bin/sail php` instead of shelling into the container manually.
