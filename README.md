# NURA AI Labs — Polyglot Authentication & User Profile System

A production-ready, containerized full-stack web application featuring a strict **polyglot persistence architecture** across **MySQL (PDO)**, **MongoDB**, and **Redis**, built with clean separation of concerns between static frontend assets and stateless PHP REST endpoints.

---

## Architecture Overview

| Layer | Technology | Responsibility |
| :--- | :--- | :--- |
| **Frontend Tier** | HTML5, CSS3, Bootstrap 5.3, jQuery 3.7 (`$.ajax`) | Responsive UI (`index.html`, `register.html`, `login.html`, `profile.html`), client-side validation, Bearer token persistence in `localStorage['nura_auth_token']`. |
| **API Tier** | PHP 8.2 (Apache 2.4 + `mod_rewrite` + `mod_headers`) | Stateless REST endpoints (`php/register.php`, `php/login.php`, `php/profile.php`) using Composer dependencies (`mongodb/mongodb`, `predis/predis`, `vlucas/phpdotenv`). |
| **Relational Store** | MySQL 8.0 (InnoDB, `utf8mb4_unicode_ci`) | Authoritative identity & authentication store (`users` table: `id`, `username`, `email`, `password_hash`, `created_at`). |
| **Document Store** | MongoDB 7.0 (`nura_auth.profiles`) | Flexible user profile attributes (`full_name`, `age`, `bio`, `interests`, `location`, `updated_at`) linked via a unique `mysql_user_id` index. |
| **Session Store** | Redis 7 (`session:<64-char-hex-token>`) | Ephemeral Bearer session state (`{user_id, username, email}`) with configurable TTL (`SESSION_TTL=86400`), sliding refresh on profile activity, and immediate revocation on logout. |

### Polyglot Request Flow

1. **Registration (`POST php/register.php`)**: Validates input, inserts the account into MySQL `users`, and initializes a linked profile document in MongoDB `nura_auth.profiles` (rolling back the MySQL row if the MongoDB insert fails).
2. **Login (`POST php/login.php`)**: Verifies credentials against MySQL, generates a 64-character cryptographic hex token (`bin2hex(random_bytes(32))`), stores `session:<token>` in Redis via `SETEX`, and returns the Bearer token to the browser.
3. **Profile & Logout (`GET`/`POST`/`PUT`/`DELETE php/profile.php`)**: Validates `Authorization: Bearer <token>` against Redis, merges MySQL account metadata with MongoDB profile fields, refreshes Redis TTL (`EXPIRE`) on reads/updates, and deletes the Redis key (`DEL`) on logout.

---

## Repository Structure

```text
.
├── .gitignore                 # Excludes php/.env, php/vendor/, submission_deliverables/, IDE & log files
├── .htaccess                  # Disables directory listing, forwards Authorization header, blocks sensitive PHP/config files
├── Dockerfile                 # php:8.2-apache + pdo_mysql, mongodb, redis + Composer 2 + dynamic $PORT binding
├── README.md                  # Architecture, API reference, local Docker setup, and free cloud deployment guide
├── docker-compose.yml         # Multi-service stack: app (8080:80), mysql (8.0), mongo (7.0), redis (7-alpine)
├── index.html                 # Polyglot architecture landing page
├── register.html              # Account registration page
├── login.html                 # User authentication page
├── profile.html               # Authenticated account & MongoDB profile dashboard
├── assets/
│   ├── css/
│   │   └── style.css          # Dark-slate/indigo SaaS theme & responsive styles
│   └── js/
│       ├── login.js           # Index auth detection, login AJAX flow & token validation
│       ├── profile.js         # Profile hydration, interactive interest tags, update & logout AJAX flows
│       └── register.js        # Registration validation, password strength meter & AJAX submit
└── php/
    ├── .env.example           # Environment variable template (MySQL, MongoDB, Redis, TTL)
    ├── composer.json          # PHP dependencies (mongodb/mongodb, predis/predis, vlucas/phpdotenv)
    ├── db.php                 # Connection factories, dotenv loader, sanitization, Bearer auth & JSON response helper
    ├── login.php              # POST authentication & Redis session issuance
    ├── profile.php            # GET/POST/PUT profile merge & upsert, DELETE/logout token revocation
    ├── register.php           # POST registration across MySQL + MongoDB with rollback guard
    └── schema.sql             # MySQL DDL for users table
```

---

## Security & Separation of Concerns

- **Zero PHP Server Sessions**: `session_start()` and `$_SESSION` are never used anywhere in `php/`. Authentication is 100% stateless via `Authorization: Bearer <64-char-hex-token>` backed by Redis.
- **Zero Inline JS or CSS**: All HTML pages contain zero inline `<script>` blocks, zero `<style>` tags, zero `style=` attributes, and zero inline `on*=` event handlers. Every form calls `e.preventDefault()` and communicates via `$.ajax()`.
- **SQL Injection Defense**: All MySQL queries use native PDO prepared statements (`PDO::ATTR_EMULATE_PREPARES => false`, `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`).
- **Password Hashing**: Passwords are hashed using `password_hash(..., PASSWORD_BCRYPT, ['cost' => 12])` and verified with `password_verify()`.
- **Token Lifecycle & Revocation**: Tokens use 256-bit CSPRNG entropy (`random_bytes(32)`), expire automatically in Redis (`SESSION_TTL=86400`), refresh on `GET`/`POST`/`PUT` profile requests, and are immediately revoked via Redis `DEL` on `DELETE php/profile.php` (or `POST php/profile.php` with `action=logout`).
- **HTTP Security & Access Controls**:
  - JSON endpoints emit `Content-Type: application/json; charset=utf-8`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, and `Cache-Control: no-store`.
  - `.htaccess` sets `Options -Indexes`, forwards the `Authorization` header to PHP under Apache (`mod_rewrite` + `mod_setenvif`), and denies direct HTTP access (`Require all denied`) to `.env`, `composer.json`, `composer.lock`, `schema.sql`, and `db.php`.

---

## API Endpoint Reference

All endpoints return a consistent JSON envelope:

```json
{
  "status": "success | error",
  "message": "Human-readable status message",
  "data": {}
}
```

### 1. Register Account — `POST php/register.php`

- **Request Body (`application/json`)**:
  ```json
  {
    "username": "nura_dev",
    "email": "dev@example.com",
    "password": "Password123"
  }
  ```
- **Validation**:
  - `username`: matches `^[a-zA-Z0-9_]{3,30}$`
  - `email`: valid email format, max 120 characters
  - `password`: 8–128 characters, at least one letter (`[A-Za-z]`) and one digit (`[0-9]`)
- **Responses**:
  - `201 Created`: `{ "status": "success", "message": "Account created successfully.", "data": { "user_id": 1, "username": "nura_dev", "email": "dev@example.com" } }`
  - `400 Bad Request`: validation error
  - `409 Conflict`: duplicate email or username
  - `405 Method Not Allowed`: non-`POST` request
  - `500 Internal Server Error`: database error (automatically rolls back MySQL insert if MongoDB initialization fails)

### 2. Login — `POST php/login.php`

- **Request Body (`application/json`)**:
  ```json
  {
    "identifier": "dev@example.com",
    "password": "Password123"
  }
  ```
  *(Also accepts `email` or `username` as fallback keys for `identifier`.)*
- **Responses**:
  - `200 OK`:
    ```json
    {
      "status": "success",
      "message": "Login successful.",
      "data": {
        "token": "<64-char-hex-token>",
        "expires_in": 86400,
        "user": {
          "user_id": 1,
          "username": "nura_dev",
          "email": "dev@example.com"
        }
      }
    }
    ```
  - `400 Bad Request`: missing identifier or password
  - `401 Unauthorized`: invalid credentials
  - `405 Method Not Allowed`: non-`POST` request

### 3. Get Profile — `GET php/profile.php`

- **Headers**: `Authorization: Bearer <64-char-hex-token>`
- **Behavior**: Verifies Redis `session:<token>`, refreshes TTL (`EXPIRE`), queries MySQL `users` and MongoDB `nura_auth.profiles`, and returns the merged profile.
- **Responses**:
  - `200 OK`:
    ```json
    {
      "status": "success",
      "message": "Profile retrieved successfully.",
      "data": {
        "user_id": 1,
        "username": "nura_dev",
        "email": "dev@example.com",
        "created_at": "2026-12-16 18:00:00",
        "full_name": "Ada Lovelace",
        "age": 28,
        "bio": "Polyglot systems engineer.",
        "interests": ["Distributed Systems", "AI"],
        "location": "Bengaluru, IN",
        "updated_at": "2026-12-16T18:05:00+00:00",
        "session_ttl": 86400
      }
    }
    ```
  - `401 Unauthorized`: missing, malformed, or expired Bearer token

### 4. Update Profile — `POST php/profile.php` or `PUT php/profile.php`

- **Headers**: `Authorization: Bearer <64-char-hex-token>`
- **Request Body (`application/json`)**:
  ```json
  {
    "full_name": "Ada Lovelace",
    "age": 28,
    "bio": "Polyglot systems engineer.",
    "location": "Bengaluru, IN",
    "interests": ["Distributed Systems", "AI"]
  }
  ```
  - `full_name`: max 100 chars
  - `age`: `null`/empty or integer `13`–`120`
  - `bio`: max 500 chars
  - `location`: max 100 chars
  - `interests`: array or comma-separated string (trimmed, deduplicated case-insensitively, max 20 items, each max 40 chars)
  - *Note*: Passing `"action": "logout"` in the body or `?action=logout` revokes the session identically to `DELETE`.
- **Responses**:
  - `200 OK`: returns the updated merged profile in `data`
  - `400 Bad Request`: invalid field type or bounds
  - `401 Unauthorized`: invalid/expired token

### 5. Logout — `DELETE php/profile.php`

- **Headers**: `Authorization: Bearer <64-char-hex-token>`
- **Behavior**: Deletes `session:<token>` from Redis.
- **Responses**:
  - `200 OK`: `{ "status": "success", "message": "Logged out successfully.", "data": null }`
  - `401 Unauthorized`: invalid/expired token

---

## Local Setup with Docker

### Prerequisites

- Docker Desktop / Docker Engine with Docker Compose v2 (`docker compose`)

### Run Locally

1. Clone or open the repository root and build/start all 4 services (`app`, `mysql`, `mongo`, `redis`):

   ```bash
   docker compose up -d --build
   ```

2. Wait for all healthchecks to report `healthy`:

   ```bash
   docker compose ps
   ```

   `mysql` automatically executes `php/schema.sql` on first startup via `/docker-entrypoint-initdb.d/schema.sql`. `php/vendor/` is installed inside the `app` Docker image during the image build.

3. Open the application in your browser:

   - **App URL**: [http://localhost:8080](http://localhost:8080)

4. Stop and tear down containers when finished:

   ```bash
   docker compose down
   ```

   *(Use `docker compose down -v` if you also want to wipe the `mysql_data`, `mongo_data`, and `redis_data` volumes.)*

---

## Free Cloud Deployment Guide

Because this project runs a **PHP 8.2 + Apache** backend with `ext-mongodb`, `ext-redis`, and `pdo_mysql`, deploy the application container using a **Docker-capable host** such as **Render.com** (or Railway). Static/serverless-only hosts such as **Vercel** do not natively run Apache + custom PECL PHP extensions (`ext-mongodb`) in a single container, so Render's Docker Web Service is the recommended free hosting path.

### Step 1: Provision Managed MySQL (Aiven or TiDB Cloud)

1. Create a free MySQL service on **Aiven for MySQL** or **TiDB Cloud Serverless**.
2. Create a database named `nura_auth` (or note your assigned database name) and run [`php/schema.sql`](php/schema.sql) using your SQL console or MySQL CLI:
   ```bash
   mysql -h <MYSQL_HOST> -P <MYSQL_PORT> -u <MYSQL_USER> -p<MYSQL_PASSWORD> --ssl-mode=REQUIRED <MYSQL_DATABASE> < php/schema.sql
   ```
3. If your provider requires TLS CA verification (e.g., Aiven `ca.pem`), note the path inside the container (e.g., `/etc/ssl/certs/ca-certificates.crt` for system CAs like TiDB Cloud, or mount/bundle your CA file and point `MYSQL_SSL_CA` to it) and set:
   - `MYSQL_HOST`, `MYSQL_PORT`, `MYSQL_DATABASE`, `MYSQL_USER`, `MYSQL_PASSWORD`
   - `MYSQL_SSL_CA=/etc/ssl/certs/ca-certificates.crt` (or provider CA path)
   - `MYSQL_SSL_VERIFY=true`

### Step 2: Provision Managed MongoDB (MongoDB Atlas)

1. Create a free **M0 Sandbox** cluster on **MongoDB Atlas**.
2. Create a database user with read/write access and allow network access (`0.0.0.0/0` for Render's dynamic outbound IPs, or Render's static outbound IPs if on a paid tier).
3. Copy your SRV connection string and set:
   - `MONGO_URI=mongodb+srv://<user>:<password>@<cluster>.mongodb.net/?retryWrites=true&w=majority`
   - `MONGO_DB=nura_auth`

### Step 3: Provision Managed Redis (Upstash)

1. Create a free Redis database on **Upstash**.
2. Copy the TLS Redis URL (`rediss://...`) from the Upstash dashboard and set:
   - `REDIS_URL=rediss://default:<password>@<endpoint>.upstash.io:6379`
   - `SESSION_TTL=86400`

   *(Notice `php/db.php` automatically enables TLS peer verification when `REDIS_URL` starts with `rediss://`.)*

### Step 4: Deploy Container on Render.com

1. Push this repository to a public GitHub repository (`.gitignore` already excludes `php/.env`, `php/vendor/`, and `submission_deliverables/`).
2. In the **Render Dashboard**, click **New + -> Web Service** and connect your GitHub repository.
3. Select **Runtime: Docker** (Render will automatically detect the root `Dockerfile`).
4. Choose the **Free** instance type and add your environment variables under **Environment**:
   - `MYSQL_HOST`, `MYSQL_PORT`, `MYSQL_DATABASE`, `MYSQL_USER`, `MYSQL_PASSWORD`, `MYSQL_SSL_CA`, `MYSQL_SSL_VERIFY`
   - `MONGO_URI`, `MONGO_DB`
   - `REDIS_URL`, `SESSION_TTL=86400`
5. Click **Create Web Service**. Render injects a dynamic `$PORT` environment variable at runtime, and the `Dockerfile` entrypoint automatically updates Apache's `ports.conf` and `000-default.conf` to listen on `$PORT` with zero manual edits.
