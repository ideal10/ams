# 📁 Project Folder Structure Documentation

## Overview

This Laravel application follows a **modular architecture** that separates responsibilities and frontends into three distinct domains:

1. **Admin** – Internal tools for platform providers and developers.
2. **Organization** – Tenant-specific dashboards and interfaces.
3. **Public** – End-user-facing interfaces for general access.

This structure promotes **separation of concerns**, **scalability**, and **independent development** of each module and interface.

---

## 📦 Laravel `app/` Structure

```text
app/
├── Admin/           # Internal logic for platform maintainers
├── Organization/    # Logic and services for tenant dashboards
├── Public/          # Controllers and services for public-facing content
├── Helpers/         # Global helpers and utility classes
├── Services/        # Cross-cutting service classes
├── Providers/       # Laravel service providers
```

### 🔹 Admin/

Used for managing tenants, system settings, and platform diagnostics. This folder contains:

- Controllers for managing tenants and roles
- Middleware for admin-only access
- Service classes for system-level features

### 🔹 Organization/

Contains business logic, models, controllers, and services tied to each tenant's dashboard and operations.

- Module-specific directories (e.g., `Billing`, `Inventory`, `Settings`)
- Scoped authentication and middleware
- Logic for role-based access within a tenant

### 🔹 Public/

Houses controllers and services for general users—like clients or citizens—who interact with public-facing data (e.g., tax status, receipts, documents).

---

## 🌐 `resources/` – Vue Frontend by Domain

```text
resources/
├── js/
│   ├── admin/          # Vue SPA for Admin
│   ├── organization/   # Vue SPA for Organization dashboard
│   ├── public/         # Vue SPA for Public-facing frontend
│   └── shared/         # Shared components, mixins, composables
├── views/
│   ├── admin.blade.php
│   ├── organization.blade.php
│   └── public.blade.php
├── css/
│   ├── admin.css
│   ├── organization.css
│   └── public.css
└── vite.config.js       # Vite config for multiple entrypoints
````

### 🔹 `js/admin/`

SPA for system administrators and developers. Contains:

- `pages/`: Vue views per route (e.g., Tenants, Logs, Users)
- `layouts/`: Dashboard layout with sidebars, navs, etc.
- `components/`: Reusable UI elements
- `main.js`: Vite entrypoint for the Admin app

### 🔹 `js/organization/`

SPA for tenant clients to manage internal operations (e.g., tax records, documents). Mirrors structure of `admin/`.

### 🔹 `js/public/`

SPA or multipage frontend for end-users to check their data. May re-use organization views via `@shared`.

### 🔹 `js/shared/`

Components, utilities, and composables shared across SPAs.

---

## 🖼️ `resources/views/`

Blade templates serve as **entry points** for Vue SPAs. Each template should load a specific Vite JS + CSS entry:

- `admin.blade.php` → mounts `#admin-app`
- `organization.blade.php` → mounts `#org-app`
- `public.blade.php` → mounts `#public-app`

Example:

```blade
<!-- resources/views/admin.blade.php -->
<!DOCTYPE html>
<html lang="en">
<head>
    @vite(['resources/js/admin/main.js', 'resources/css/admin.css'])
</head>
<body>
    <div id="admin-app"></div>
</body>
</html>
```

---

## 🧪 Testing & Extensibility

Each domain's backend and frontend logic can be independently tested and deployed.

- Backend unit/feature tests can be organized under:
  - `tests/Feature/Admin/`
  - `tests/Feature/Organization/`
  - `tests/Feature/Public/`

- Vue components can be tested with Vitest or Jest under each module.

---

## ✅ Benefits of This Structure

- **Modularity**: Each domain is isolated in logic, assets, and views.
- **Scalability**: Easy to grow independently (e.g., split into microservices if needed).
- **Maintainability**: Clear responsibilities per folder.
- **Team Collaboration**: Teams can work in parallel on Admin, Org, or Public modules.

---
