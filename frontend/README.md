# OMS Frontend

The frontend application for the **Order Management System (OMS)**, built using Vue 3, Vite, Pinia, Vue Router, Axios and Tailwind CSS.

It provides a responsive interface for managing organizations, customers, products, inventory, orders, notifications, dashboards and reports through the Laravel REST API.

---

## Technology Stack

| Technology | Purpose |
|---|---|
| Vue 3 | Component-based frontend framework |
| Composition API | Component logic and reactivity |
| Vite | Development server and production bundler |
| Pinia | Global state management |
| Vue Router | Client-side routing and navigation guards |
| Axios | HTTP client for Laravel API integration |
| Tailwind CSS | Utility-first styling |
| Vitest | Frontend unit and component testing |
| Vue Test Utils | Vue component testing utilities |

---

## Features

- Authentication with Laravel Sanctum bearer tokens.
- Role-based navigation and route protection.
- Platform Admin organization management.
- Organization-specific dashboards.
- Customer management.
- Product and inventory management.
- Order creation using a multi-step wizard.
- Order assignment and status management.
- Order details, notes and status history.
- Activity and audit log views.
- In-app notifications with read/unread functionality.
- Sales and inventory reports.
- Reusable UI components.
- Loading, error and empty states.
- Responsive application layout.

---

## Project Structure

```text
frontend/
├── public/
├── src/
│   ├── __tests__/             # Vitest component and view tests
│   ├── assets/                # Static assets
│   ├── components/
│   │   ├── ui/                # Reusable UI components
│   │   └── NotificationBell.vue
│   ├── composables/           # Reusable composition logic
│   ├── layouts/               # Application layouts
│   ├── router/                # Routes and navigation guards
│   ├── services/              # Axios API configuration
│   ├── stores/                 # Pinia stores
│   ├── views/                  # Application pages
│   ├── App.vue
│   └── main.js
├── .env.example
├── index.html
├── package.json
├── vite.config.js
└── README.md
```

---

## Prerequisites

Make sure you have installed:

- Node.js 20 or later
- npm
- Laravel OMS backend running locally

---

## Installation

Clone the repository and navigate to the frontend directory:

```bash
cd frontend
```

Install dependencies:

```bash
npm install
```

---

## Environment Configuration

Create a `.env` file inside the frontend directory:

```env
VITE_API_BASE_URL=http://127.0.0.1:8000/api
```

This variable configures the Laravel REST API base URL.

For a different backend environment, update the URL accordingly.

**Note:** Vite exposes variables prefixed with `VITE_` to the client-side application. Never store private credentials or secrets in frontend environment variables.

---

## Running the Application

Start the development server:

```bash
npm run dev
```

Open the local URL displayed by Vite, usually:

```text
http://localhost:5173
```

Make sure the Laravel backend is running and the database has been migrated and seeded.

---

## Available Scripts

| Command | Description |
|---|---|
| `npm run dev` | Start the Vite development server |
| `npm run build` | Create an optimized production build |
| `npm run preview` | Preview the production build locally |
| `npm test` | Run frontend tests |

---

## Authentication & State Management

The frontend uses Pinia to manage authentication and application state.

The authentication flow includes:

1. User submits login credentials.
2. Frontend sends the login request to the Laravel API.
3. Laravel returns an authentication token.
4. The token is used for authenticated API requests.
5. Vue Router navigation guards protect restricted routes.
6. Role-based permissions control access to application features.

Axios provides centralized API configuration and token handling.

### Supported Roles

| Role | Access |
|---|---|
| Platform Admin | Organization management |
| Admin | Organization-level administration |
| Manager | Operational management |
| Staff | Assigned operational tasks |

---

## Reusable UI Components

The application uses reusable components to maintain consistent styling and behavior.

Examples include:

- `BaseButton`
- `BaseInput`
- `BaseSelect`
- `BaseModal`
- `ConfirmDialog`
- `StatusBadge`
- `PaginationBar`
- `SkeletonLoader`
- `EmptyState`
- `ErrorState`
- `NotificationBell`

These components help reduce duplication and keep the application maintainable.

---

## Running Tests

Run the frontend test suite:

```bash
npm test
```

The project uses **Vitest** and **Vue Test Utils** for component and view testing.

---

## Production Build

Generate an optimized production build:

```bash
npm run build
```

Vite generates the production assets in:

```text
dist/
```

Preview the production build locally:

```bash
npm run preview
```

---

## Backend Integration

The frontend communicates with the Laravel OMS REST API.

Default local API endpoint:

```text
http://127.0.0.1:8000/api
```

For API endpoint details and example requests, refer to:

- [Main Project README](../README.md)
- [API Documentation](../docs/api-documentation.md)
- [Postman Collection](../docs/oms-postman-collection.json)

---

## Related Documentation

For overall application architecture, database design and business workflows, see the documentation in the root `docs/` directory.