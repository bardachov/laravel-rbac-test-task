# API ролей і прав

Тестове завдання на позицію backend-розробника (Laravel): користувачі, ролі, права, REST API для призначення і журнал змін.

- Laravel 13, PHP 8.3 або новіший.
- Бази даних: SQLite і MySQL 8.4.
- 16 маршрутів для даних, перелік маршрутів на `/` і `/api`, перевірка стану на `/up`.
- 102 тести, колекція Postman на 60 запитів.
- Автентифікації немає.

Підсумок на одну сторінку: [DECISIONS.md](DECISIONS.md). Схема бази у форматі draw.io: [docs/er-diagram.drawio](docs/er-diagram.drawio).

## Вимоги завдання

| Вимога | Де виконано |
|---|---|
| Структура Users, Roles, Permissions зі зв'язками Eloquent | `app/Models`, `database/migrations` |
| Користувач має ролі й права, роль має права | Три pivot-таблиці: `role_user`, `permission_user`, `permission_role` |
| Сидер тестових користувачів із ролями та правами | `database/seeders/DatabaseSeeder.php` |
| Без фронтенду | Лише JSON API |
| API призначення ролей і прав користувачу | `POST`, `PUT`, `DELETE` на `/api/users/{user}/roles` і `/api/users/{user}/permissions` |
| API: усі ролі користувача | `GET /api/users/{user}/roles` |
| API: усі права користувача | `GET /api/users/{user}/permissions` |
| Бонус: listener, що пише зміни в лог | `app/Listeners/RecordAccessChange.php`, таблиця `access_logs` |

## Запуск

### Docker

```bash
docker compose up --build
```

- API: <http://localhost:8000>. MySQL: порт 3307.
- Обидва порти опубліковано лише на `127.0.0.1`.
- Перший запуск створює схему MySQL і демо-дані.

```bash
docker compose exec app php artisan test   # SQLite в пам'яті, демо-дані не змінюються
```

### Локально: PHP 8.3+ і Composer

```bash
composer setup        # залежності, .env, ключ, міграції, сидер (SQLite)
php artisan serve     # http://localhost:8000
composer test
```

MySQL замість SQLite: `docker compose up -d mysql` (порт 3307), у `.env` замінити рядки `DB_*` закоментованими значеннями поруч, виконати `php artisan migrate --seed`.

## Демо-дані

Сидер виконується в одній транзакції і нічого не робить, якщо користувачі вже є.

| id | Роль | Права |
|---|---|---|
| 1 | `admin` | усі вісім |
| 2 | `manager` | `orders.view`, `orders.create`, `orders.update`, `products.manage`, `warehouse.view` |
| 3 | `operator` | `orders.view`, `orders.update`, `warehouse.view`, `warehouse.manage` |

Права за id: 1 `orders.view`, 2 `orders.create`, 3 `orders.update`, 4 `orders.delete`, 5 `products.manage`, 6 `warehouse.view`, 7 `warehouse.manage`, 8 `team.manage`.

| id | email | Ролі | Прямі права | Випадок |
|---|---|---|---|---|
| 1 | admin@example.com | admin | | усе через одну роль |
| 2 | manager@example.com | manager | team.manage | роль і одне пряме право |
| 3 | operator@example.com | operator | orders.view | те саме право напряму і через роль |
| 4 | lead@example.com | manager, operator | | дві ролі, що перетинаються |
| 5 | freelancer@example.com | | orders.view, orders.create | лише прямі права |
| 6 | newcomer@example.com | | | нічого |

## API

Усі маршрути лежать під `/api`. Формат обміну: JSON.

| Метод | Шлях | Дія |
|---|---|---|
| GET | `/users/{user}/roles` | **Усі ролі користувача** |
| GET | `/users/{user}/permissions` | **Усі права користувача**: прямі й успадковані, з джерелом кожного |
| POST | `/users/{user}/roles` | Додати ролі до наявних. Тіло: `{"role_ids": [1, 2]}` |
| PUT | `/users/{user}/roles` | Замінити ролі переданим списком (`[]` знімає всі) |
| DELETE | `/users/{user}/roles/{role}` | Забрати одну роль |
| POST | `/users/{user}/permissions` | Додати прямі права. Тіло: `{"permission_ids": [4]}` |
| PUT | `/users/{user}/permissions` | Замінити прямі права |
| DELETE | `/users/{user}/permissions/{permission}` | Забрати одне пряме право |
| GET, POST, PUT, DELETE | `/roles/{role}/permissions[/{permission}]` | Ті самі чотири дії для прав ролі |
| GET | `/users`, `/roles`, `/permissions` | Довідкові списки з id |
| GET | `/access-logs` | Журнал змін, найновіші записи першими |
| GET | `/` | Перелік маршрутів (також на `http://localhost:8000/`) |

Списки `/users` і `/access-logs` поділено на сторінки по 15 записів.

### Приклади

```bash
# Усі права користувача 3 із джерелом кожного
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
# Видати користувачу 6 роль manager і подивитися журнал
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

### Коди відповідей

| Ситуація | Відповідь |
|---|---|
| `POST` з роллю або правом, яке вже призначено | 200, без змін і без запису в журналі |
| `PUT` замінює `[1, 2]` на `[2, 3]` | 200, у журналі «revoked 1» і «granted 3» |
| `DELETE` призначення, якого немає, зокрема права, успадкованого лише через роль | 404 |
| Два одночасні `DELETE` того самого призначення | один 204, другий 404, у журналі один запис |
| id у тілі невідомий, повторюється або не ціле число JSON (`"1"`, `"+1"`, `true`, `1.0`) | 422, запит не застосовується навіть частково |
| ids передано об'єктом: `{"role_ids": {}}` | 422 |
| Невідомий користувач, роль чи право у шляху або нечисловий id (`/api/users/1abc/roles`) | 404 `{"message": "Resource not found."}` |
| `POST`, `PUT`, `DELETE` зі сторінки чужого origin | 403 |
| Заголовок `Host` не `localhost`, `127.0.0.1`, `[::1]` і не хост з `APP_URL` | 400 |

### Колекція Postman

- Файл: [`postman/roles-and-permissions.postman_collection.json`](postman/roles-and-permissions.postman_collection.json).
- 60 запитів, 141 перевірка, є запит на кожен маршрут.
- Змінна колекції `baseUrl`: `http://localhost:8000`.
- Потрібні демо-дані. Запити змінюють лише користувача 6 і роль `operator`. Після повного прогону призначення такі самі, як після сидера, росте тільки журнал.
- CI запускає колекцію на MySQL. Тест PHPUnit падає, якщо маршрут не має запиту в колекції.

```bash
npx newman run postman/roles-and-permissions.postman_collection.json
```

## Модель даних

```mermaid
erDiagram
    users ||--o{ role_user : "має ролі"
    roles ||--o{ role_user : ""
    users ||--o{ permission_user : "має прямі права"
    permissions ||--o{ permission_user : ""
    roles ||--o{ permission_role : "має права"
    permissions ||--o{ permission_role : ""
    users |o--o{ access_logs : "актор"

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

| Модель | Зв'язки |
|---|---|
| `User` | `roles()` і `permissions()` (лише прямі): `belongsToMany`. `effectivePermissions()` повертає прямі й успадковані |
| `Role` | `users()`, `permissions()` |
| `Permission` | `roles()`, `users()`. Scope `grantedTo($user)` вибирає ефективні права користувача |
| `AccessLog` | `subject()` і `target()`: поліморфні (`morphTo`). `actor()`: `belongsTo` |

## Шлях зміни в коді

```mermaid
sequenceDiagram
    autonumber
    participant C as Клієнт
    participant V as Маршрут і FormRequest
    participant Ctl as Контролер
    participant AM as AccessManager
    participant DB as База даних
    participant L as RecordAccessChange (listener)

    C->>V: POST /api/users/6/roles {"role_ids": [2]}
    V->>V: знайти користувача (404), перевірити тіло (422)
    V->>Ctl: store(request, user)
    Ctl->>AM: grant($user->roles(), [2])
    AM->>DB: BEGIN
    AM->>DB: SELECT рядка користувача FOR UPDATE
    AM->>DB: прочитати поточні ролі, INSERT лише відсутніх
    AM-->>L: AccessChanged (лише якщо щось змінилося)
    L->>DB: INSERT INTO access_logs
    AM->>DB: COMMIT
    Ctl-->>C: 200 з поточними ролями користувача
```

| Шлях | Відповідальність |
|---|---|
| `app/Models` | Дані, зв'язки і визначення ефективного права |
| `app/Services/AccessManager.php` | Єдине місце, що змінює призначення: транзакція, блокування, подія |
| `app/Events/AccessChanged.php` | Що змінилося: суб'єкт, тип цілі, видані id, забрані id, актор |
| `app/Listeners/RecordAccessChange.php` | Запис у журнал |
| `app/Http` | Контролери, валідація у FormRequest, форма JSON у ресурсах |
| `app/Rules/JsonList.php` | Відхиляє JSON-об'єкт там, де очікується список id |
| `app/Http/Middleware/RefuseCrossOriginWrites.php` | 403 на зміну, яку надіслала сторінка чужого origin |
| `app/Http/Middleware/RefuseUnknownHosts.php` | 400 на запит до невідомого імені хоста |
| `routes/api.php` | Усі маршрути |
| `database/migrations`, `database/seeders` | Схема і демо-дані |
| `tests/Feature` | 102 тести: зв'язки, ефективні права, кожен маршрут, журнал, сидер, колекція Postman |
| `postman` | Колекція Postman |
| `docs/er-diagram.drawio` | Схема бази з поясненнями |

## Рішення

| Рішення | Факти |
|---|---|
| Власна реалізація, без `spatie/laravel-permission` | Зв'язки Eloquent написано вручну. Кешу прав, guard-ів і wildcard-прав немає |
| Три pivot-таблиці замість однієї поліморфної | Зовнішні ключі, каскадне видалення. Складений первинний ключ не допускає дубля призначення |
| «Усі права користувача» означає ефективні права | Прямі й успадковані в одному списку без дублів, з полями `direct` і `via_roles` |
| Одне визначення ефективного права | Scope `Permission::grantedTo($user)` використовують і перелік, і `User::hasPermission()`. Перелік робить 2 запити за будь-якої кількості ролей і прав (число закріплено тестом), обидва в одній транзакції |
| Один сервіс для всіх змін | `AccessManager` має `grant`, `revoke`, `replace` і приймає зв'язок: `$user->roles()`, `$user->permissions()`, `$role->permissions()`. Побудовано на `sync()` |
| Журнал пишеться в тій самій транзакції | Listener синхронний, подія відправляється всередині `DB::transaction()`. Відкат скасовує і зміну, і запис журналу (є тест) |
| Блокування рядка перед зміною | `SELECT ... FOR UPDATE` на рядку користувача або ролі. MySQL 8.4, 8 процесів, 320 запитів: без блокування 275 помилок duplicate key, з блокуванням 0 |
| SQLite: `transaction_mode = IMMEDIATE`, `busy_timeout` 5 с | Той самий експеримент: 136 помилок «database is locked» без налаштування, 0 з ним. Laravel застосовує `transaction_mode` лише на PHP 8.4+ |
| Одна загальна подія | `AccessChanged` несе суб'єкт, тип цілі, видані й забрані id, актора. Відправляється лише за реальної зміни |
| Поліморфний журнал із morph map | У колонках `*_type` зберігаються `user`, `role`, `permission`, а не імена класів. Зовнішніх ключів на описані об'єкти немає |
| Інтеграція з авторизацією Laravel | `Gate::before`: працюють `$user->can('orders.view')`, middleware `can:` і policies |
| Імена порівнюються точно | `hasRole()` і `hasPermission()` порівнюють рядок строго на обох базах: `can('ORDERS.VIEW')` дає false |
| Суворі моделі поза production | `Model::shouldBeStrict()`: lazy loading, відкинуті й відсутні атрибути стають винятками |
| CORS закритий | Жоден origin не дозволено, поки його немає в `CORS_ALLOWED_ORIGINS`. Запис `https://*.example.com` діє однаково для читання і зміни |
| Зміни з чужих сторінок відхиляються | `RefuseCrossOriginWrites`: 403, якщо `Origin` немає в списку і він не дорівнює адресі запиту. Без `Origin` те саме для `Sec-Fetch-Site: cross-site` і `same-site` |
| Лише відомі імена хоста | `RefuseUnknownHosts`: 400, якщо хост не `localhost`, `127.0.0.1`, `[::1]` і не хост з `APP_URL`. `TrustHosts` із Laravel вимикається в середовищі `local` і в тестах |

## Перевірки

```bash
composer test      # 102 тести
composer lint      # Laravel Pint
composer analyse   # Larastan (PHPStan), рівень 8
```

GitHub Actions на кожен пуш запускає всі три команди, потім ті самі тести на MySQL 8.4 і колекцію Postman проти сервера на цьому MySQL.

## Обмеження

- Автентифікації й авторизації на маршрутах немає. Підготовлено: методи `AccessManager` приймають актора, контролери передають `$request->user()`, у журналі є колонка `actor_id`.
- Захист від чужих origin не є автентифікацією: `curl`, Postman і скрипти на тій самій машині проходять.
- За проксі, що завершує TLS, публічний origin треба вписати в `CORS_ALLOWED_ORIGINS` або довірити проксі.
- Кешу прав немає: `hasPermission()` робить один індексований запит на виклик.
- Перелік прав сканує таблицю `permissions`. 1 008 прав і 275 ефективних у користувача: близько 30 мс на MySQL 8.4. `UNION` від pivot-рядків був приблизно уп'ятеро швидший, але не повертає джерело права.
- Валідація робить один запит `exists` на кожен id.
- Журнал зберігає id, а не імена: після видалення ролі її записи показують `"name": null`.
- CRUD для користувачів, ролей і прав немає: їх створює сидер.
- Унікальність імен залежить від колації бази: MySQL не допускає `Manager` поруч із `manager`, SQLite допускає.
- SQLite з `transaction_mode = IMMEDIATE`: кожна транзакція бере єдине блокування запису, також і транзакція читання переліку прав. Запит, що чекає довше 5 с, завершується помилкою.
- SQLite на PHP 8.3: паралельний запис може завершитися помилкою «database is locked». Узгодженість даних при цьому зберігається.
- Docker-образ запускає вбудований сервер PHP. Це демо-середовище, не production.
