# Roles and permissions API

A test task for a Laravel backend position: users, roles and permissions with clean Eloquent relationships, a small REST API to assign them, and an event listener that keeps an audit log of every change.

Built with Laravel 13 (PHP 8.3 or newer). Tested on SQLite and MySQL 8.4.

A one-page summary of the requirements, decisions and limits, in Ukrainian: [DECISIONS.md](DECISIONS.md).

## The task

> Create the structure: Users, Roles, Permissions. A user can have roles and can have permissions. A role can have permissions. Good Eloquent relationships matter.
> Seed several test users with roles and permissions. No front end. Provide an API that assigns roles and permissions to a user, and an API that lists **all roles** and **all permissions** of a selected user.
> Bonus: a listener for role and permission assignment that writes the changes to a log (a database table or a file).

Everything above is implemented, including the bonus.

## Quick start

### With Docker

```bash
docker compose up --build
```

Open <http://localhost:8000> for the list of endpoints, then try <http://localhost:8000/api/users> or <http://localhost:8000/api/users/3/permissions>. The first start creates the MySQL schema and the demo data. Both ports (8000 for the API, 3307 for MySQL) are published on `127.0.0.1` only, because the demo has no authentication and uses demo credentials.

```bash
docker compose exec app php artisan test   # runs on in-memory SQLite, the demo data is not touched
```

### With local PHP 8.3+ and Composer

```bash
composer setup        # install, create .env, generate the key, migrate and seed (SQLite)
php artisan serve     # http://localhost:8000
composer test
```

To use MySQL instead of SQLite, start one with `docker compose up -d mysql` (it listens on host port 3307), switch the `DB_*` lines in `.env` to the commented-out values next to them, and run `php artisan migrate --seed`.

## Demo data

Three roles (`admin` = 1, `manager` = 2, `operator` = 3), eight permissions, six users. Every user shows a different way permissions can add up. The seeder runs in one transaction and does nothing when users already exist, so an interrupted first start leaves an empty database rather than half of the demo data.

| id | email | roles | direct permissions | what it shows |
|---|---|---|---|---|
| 1 | admin@example.com | admin | | everything through one role |
| 2 | manager@example.com | manager | team.manage | a role plus one extra permission |
| 3 | operator@example.com | operator | orders.view | the same permission both directly and through a role |
| 4 | lead@example.com | manager, operator | | two overlapping roles |
| 5 | freelancer@example.com | | orders.view, orders.create | no roles, direct permissions only |
| 6 | newcomer@example.com | | | nothing at all |

## API

All endpoints are under `/api` and speak JSON. There is no authentication (see [Limitations](#limitations)).

| Method | Path | What it does |
|---|---|---|
| GET | `/users/{user}/roles` | **All roles of the user** |
| GET | `/users/{user}/permissions` | **All permissions of the user**, direct and inherited, with their origin |
| POST | `/users/{user}/roles` | Assign roles, keeping the existing ones. Body: `{"role_ids": [1, 2]}` |
| PUT | `/users/{user}/roles` | Replace the roles with exactly the given list (`[]` removes all) |
| DELETE | `/users/{user}/roles/{role}` | Take one role away |
| POST | `/users/{user}/permissions` | Grant direct permissions. Body: `{"permission_ids": [4]}` |
| PUT | `/users/{user}/permissions` | Replace the direct permissions |
| DELETE | `/users/{user}/permissions/{permission}` | Take one direct permission away |
| GET, POST, PUT, DELETE | `/roles/{role}/permissions[/{permission}]` | The same four operations for the permissions of a role |
| GET | `/users`, `/roles`, `/permissions` | Reference lists (ids for the calls above) |
| GET | `/access-logs` | The audit log, newest first |
| GET | `/` | The list of endpoints (also served at the bare host, `http://localhost:8000/`) |

### Examples

```bash
# All permissions of user 3, with where each one comes from
curl localhost:8000/api/users/3/permissions
```

```json
{
  "data": [
    { "id": 3, "name": "orders.update", "description": "Edit orders and change their status", "direct": false, "via_roles": ["operator"] },
    { "id": 1, "name": "orders.view", "description": "View orders", "direct": true, "via_roles": ["operator"] },
    { "id": 7, "name": "warehouse.manage", "description": "Adjust stock levels", "direct": false, "via_roles": ["operator"] },
    { "id": 6, "name": "warehouse.view", "description": "View stock levels", "direct": false, "via_roles": ["operator"] }
  ]
}
```

```bash
# Give user 6 the manager role, then look at the audit log
curl -X POST localhost:8000/api/users/6/roles -H 'Content-Type: application/json' -d '{"role_ids": [2]}'
curl localhost:8000/api/access-logs
```

```json
{
  "data": [
    {
      "id": 27,
      "action": "granted",
      "subject": { "type": "user", "id": 6, "name": "Maksym Newcomer" },
      "target": { "type": "role", "id": 2, "name": "manager" },
      "actor": null,
      "created_at": "2026-12-13T19:14:53.000000Z"
    }
  ]
}
```

### Postman collection

[`postman/roles-and-permissions.postman_collection.json`](postman/roles-and-permissions.postman_collection.json) has a request for every route: 60 requests, the calls that must work and, next to them, the ones that must fail. Import the file into Postman. The collection variable `baseUrl` is `http://localhost:8000`.

Every request carries tests, so the collection is also an end-to-end check over real HTTP:

```bash
npx newman run postman/roles-and-permissions.postman_collection.json
```

The tests expect the demo data. Requests that change something work on user 6 and on the operator role, and each folder puts back what it changed: a full run leaves the assignments as they were seeded, only the audit log grows. CI runs the collection against MySQL, and a PHPUnit test fails when a route has no request in it.

### Behaviour worth knowing

- **POST is idempotent.** Assigning a role the user already has changes nothing, returns 200 and writes nothing to the log.
- **PUT logs only the difference.** Replacing `[1, 2]` with `[2, 3]` logs "revoked 1" and "granted 3".
- **DELETE answers 404 for something that is not assigned.** That includes a permission the user only inherits from a role: it has to be removed from the role, or the role from the user. The rule holds under concurrency too: of two simultaneous DELETEs for the same assignment one answers 204 and the other 404, and the audit log gets one entry.
- **Validation rejects the whole request** (422) if any id is unknown, duplicated or not an integer, or if the ids arrive as a JSON object (`{"role_ids": {}}`) instead of an array. Nothing is half-applied. Ids have to be JSON integers: `"1"`, `"+1"`, `true` and `1.0` are rejected, because PHP's loose integer check would read every one of them as 1.
- An unknown user or role is a 404 with `{"message": "Resource not found."}`. So is an id that is not a number: the routes accept digits only, because MySQL would otherwise read `/api/users/1abc/roles` as user 1.

## Data model

```mermaid
erDiagram
    users ||--o{ role_user : "has roles"
    roles ||--o{ role_user : ""
    users ||--o{ permission_user : "has direct permissions"
    permissions ||--o{ permission_user : ""
    roles ||--o{ permission_role : "has permissions"
    permissions ||--o{ permission_role : ""
    users |o--o{ access_logs : "actor"

    roles { bigint id PK
            string name UK
            string description }
    permissions { bigint id PK
                  string name UK
                  string description }
    role_user { bigint user_id PK,FK
                bigint role_id PK,FK }
    permission_user { bigint user_id PK,FK
                      bigint permission_id PK,FK }
    permission_role { bigint role_id PK,FK
                      bigint permission_id PK,FK }
    access_logs { bigint id PK
                  string action "granted | revoked"
                  string subject_type "user | role"
                  bigint subject_id
                  string target_type "role | permission"
                  bigint target_id
                  bigint actor_id FK "nullable"
                  timestamp created_at }
```

| Model | Relationships |
|---|---|
| `User` | `roles()` and `permissions()` (direct only) are `belongsToMany`; `effectivePermissions()` returns direct plus inherited |
| `Role` | `users()`, `permissions()` |
| `Permission` | `roles()`, `users()`; the `grantedTo($user)` scope selects what a user effectively holds |
| `AccessLog` | `subject()` and `target()` are polymorphic (`morphTo`), `actor()` is `belongsTo` |

## How a change travels through the code

```mermaid
sequenceDiagram
    autonumber
    participant C as Client
    participant V as Route + FormRequest
    participant Ctl as Controller
    participant AM as AccessManager
    participant DB as Database
    participant L as RecordAccessChange (listener)

    C->>V: POST /api/users/6/roles {"role_ids": [2]}
    V->>V: resolve the user (404), validate the body (422)
    V->>Ctl: store(request, user)
    Ctl->>AM: grant($user->roles(), [2])
    AM->>DB: BEGIN
    AM->>DB: SELECT the user row FOR UPDATE
    AM->>DB: read current roles, INSERT only the missing ones
    AM-->>L: AccessChanged (only if something changed)
    L->>DB: INSERT INTO access_logs
    AM->>DB: COMMIT
    Ctl-->>C: 200 with the user's current roles
```

Where to look:

| Path | Responsibility |
|---|---|
| `app/Models` | Data and relationships. No business rules besides the definition of "effective permission" |
| `app/Services/AccessManager.php` | The only place that changes assignments: transaction, lock, event |
| `app/Events/AccessChanged.php` | What changed: subject, kind of target, granted ids, revoked ids, actor |
| `app/Listeners/RecordAccessChange.php` | Writes the audit log |
| `app/Http` | Thin controllers, validation in form requests, JSON shape in resources |
| `app/Rules/JsonList.php` | Rejects a JSON object where a list of ids is expected (PHP decodes `{}` and `[]` to the same empty array) |
| `app/Http/Middleware/RefuseCrossOriginWrites.php` | Answers 403 to a write that a web page from another origin sent (CORS alone does not stop those) |
| `app/Http/Middleware/RefuseUnknownHosts.php` | Answers 400 to a host name the application is not known by, which is what DNS rebinding relies on |
| `routes/api.php` | All routes on one page |
| `database/migrations`, `database/seeders` | Schema and demo data |
| `tests/Feature` | 102 tests: relationships, effective permissions, every endpoint, the audit log, the seeder, the Postman collection |
| `postman` | The Postman collection: every route, with tests |

## Design decisions

**Hand-written instead of `spatie/laravel-permission`.** The task asks to show Eloquent relationships, and a package would hide exactly that. In a real product I would start with the Spatie package: it is the de-facto standard and adds caching, guards and wildcard permissions.

**Three plain pivot tables instead of one polymorphic table.** With only two kinds of holders (users and roles), separate tables keep real foreign keys, cascade deletes and composite primary keys that make a duplicate assignment impossible. A polymorphic `model_has_permissions` table pays off when many model types can hold permissions.

**"All permissions of a user" means effective permissions.** The endpoint returns direct and inherited permissions in one list without duplicates, and each entry says where it comes from (`direct`, `via_roles`). The stricter reading (direct only) is still visible in the same response.

**One definition of "effective".** The `Permission::grantedTo($user)` scope is used both for the listing and for `User::hasPermission()`, so the two cannot disagree. The listing takes two queries however many roles and permissions are involved, and a test pins that number. Both run in one transaction so that they read the same snapshot: in an experiment with a second MySQL connection revoking the user's only role between the two queries, the listing without the transaction showed a permission with `"direct": false` and no roles.

**One service for every change.** `AccessManager` takes the relation to change (`$user->roles()`, `$user->permissions()`, `$role->permissions()`), so the same three methods (`grant`, `revoke`, `replace`) cover all three relationships. It builds on Eloquent's `sync()`, which already reports what was attached and detached.

**The audit log is written in the same transaction as the change.** The listener is synchronous and the event is dispatched inside `DB::transaction()`. Either both the assignment and its log rows are committed, or neither is. A test proves the rollback. A queued listener would be faster for the request but could lose the log entry or log a change that was rolled back.

**Concurrent requests are serialised per user.** `AccessManager` locks the user (or role) row with `SELECT ... FOR UPDATE` before reading the current assignments. In an experiment on MySQL 8.4 with 8 parallel processes granting the same role, 275 of 320 requests failed with a duplicate-key error without the lock, and none failed with it. SQLite has no row locks and ignores `FOR UPDATE`, so its connection is configured with `transaction_mode = IMMEDIATE` and a 5 second `busy_timeout`: a transaction takes the write lock when it begins and the next writer waits for it. The same experiment on SQLite went from 136 of 320 requests failing with "database is locked" to none. Laravel applies the transaction mode on PHP 8.4 and newer only; on PHP 8.3 concurrent writes to SQLite can still fail with "database is locked", which loses the request but never the consistency of the data.

**One generic event instead of many specific ones.** `AccessChanged` carries the subject, the kind of target and the ids that were granted and revoked. It is dispatched only when something really changed.

**Polymorphic log with a morph map.** `access_logs` stores `user` / `role` / `permission` in its `*_type` columns instead of PHP class names, so renaming a class does not break old rows. The log has no foreign keys to the things it describes, so its rows outlive them.

**Permissions plug into Laravel's own authorization.** A three-line `Gate::before` hook makes `$user->can('orders.view')`, the `can:` middleware and policies understand these permissions.

**Strict models outside production.** `Model::shouldBeStrict()` turns lazy loading (N+1), silently discarded attributes and access to missing attributes into exceptions in development and tests.

## Quality checks

```bash
composer test      # 102 feature tests
composer lint      # Laravel Pint
composer analyse   # Larastan (PHPStan) at level 8
```

GitHub Actions runs all three on every push, runs the test suite a second time against MySQL 8.4, and then runs the Postman collection against a server started on that MySQL.

## Limitations

These are deliberate omissions for a test task, not oversights.

- **No authentication or authorization on the endpoints.** The task did not ask for it. The seam is there: every `AccessManager` method accepts the acting user, the controllers already pass `$request->user()`, and the log has an `actor_id` column. Adding Sanctum and a `can:team.manage` middleware would complete it.
- **Web pages from other origins are kept out, which is hardening and not authentication.** Without authentication, any page open in a browser on the same machine could otherwise reach `http://localhost:8000`. Reading is closed by CORS: no origin is allowed unless it is listed in `CORS_ALLOWED_ORIGINS` (Laravel's default allows every origin). Writing is not something CORS can close, because some requests are sent without a preflight: an HTML form with `_method=DELETE`, or a `fetch()` whose JSON body is labelled `text/plain; x=/json`, which Laravel still parses as JSON. So the `RefuseCrossOriginWrites` middleware answers 403 to a POST, PUT or DELETE whose `Origin` is neither on that list nor the address the request itself was sent to. The list is read by the same service that answers CORS, so an entry such as `https://*.example.com` means the same for reading and for writing. `APP_URL` earns an origin nothing: it keeps its value when `APP_PORT` moves the API, and would then vouch for whatever else runs at the old address. Behind a proxy that ends TLS, either trust the proxy or list the public origin in `CORS_ALLOWED_ORIGINS`. The second half matters for a page the API serves itself: it may write whether it was opened at `localhost:8000`, at `127.0.0.1:8000` or at another `APP_PORT`. That comparison would be worthless if the API answered to any host name, because a page that points its own domain at `127.0.0.1` (DNS rebinding) has an `Origin` equal to its `Host`, and could also read everything as a same-origin page. So `RefuseUnknownHosts` answers 400 unless the host is `localhost`, `127.0.0.1`, `[::1]` or the host of `APP_URL`. Laravel's own `TrustHosts` would do this, but it switches itself off in the `local` environment and in tests. curl, Postman and server-to-server clients send no `Origin` and are not affected.
- **No permission cache.** `hasPermission()` is one indexed query per call. A product would cache a user's permission set and invalidate it from an `AccessChanged` listener.
- **The listing scans the `permissions` table.** That is the right trade for a table with tens or hundreds of rows. With about 1,000 permissions and 275 effective ones per user the listing took about 30 ms on MySQL 8.4, most of it PHP hydration. A `UNION` starting from the user's pivot rows was about five times faster but cannot report the origin.
- **Validation runs one `exists` query per id.** Fine for a handful of ids; a custom rule with a single `WHERE id IN (...)` would fix it.
- **The log stores ids, not names.** After a role is deleted its log entries remain but show `"name": null`.
- **No CRUD for users, roles and permissions themselves.** They come from the seeder.
- **Whether two names are the same name is up to the database.** MySQL's default collation refuses `Manager` next to `manager` in the unique index, SQLite accepts both. The checks `hasRole()` and `hasPermission()` do not follow it: they compare the name exactly on both engines, so `can('ORDERS.VIEW')` is false everywhere. Names are created only by the seeder, so nothing in the API runs into the difference.
- **SQLite is the convenience database, not the target.** With `transaction_mode = IMMEDIATE` every transaction takes SQLite's single write lock, including the read-only one around the permission listing. On PHP 8.4+ concurrent requests against a SQLite file therefore queue up behind each other, and one that waits longer than the 5 second busy timeout fails. MySQL, which the Docker demo and the second CI job use, has neither limit.
- **The Docker image runs PHP's built-in server.** It is a demo environment, not a production setup.
