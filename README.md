# Wallet and Ledger API

A Laravel REST API where users hold wallets (in Naira) and send money to each other. Every movement of money is recorded in a ledger, and the design protects against common payment bugs such as double spending and double charging.

## Features
- Token login with Laravel Sanctum
- Check balance and view paginated transaction history
- Wallet-to-wallet transfers
- Safe retries using an `Idempotency-Key` header
- Ledger entries protected from edits and deletes in the application model
- Reconciliation command to verify balances against the ledger
- Rate limiting on login and wallet endpoints

## Tech stack
PHP, Laravel 13, MySQL, Laravel Sanctum, PHPUnit, k6

## How it works

```text
Request -> Sanctum + throttle -> WalletController -> WalletService -> MySQL
           (who are you?)        (validate input)    (money rules)
```

A transfer runs inside one database transaction:

1. Lock both wallets, lowest ID first.
2. Check whether this reference was already processed. If so, return the original entry.
3. Check the sender has enough money.
4. Update both balances.
5. Write a `debit` entry for the sender and a `credit` entry for the receiver, sharing one reference.

If any step fails, nothing is saved.

## Design decisions
| Problem | Solution | Why |
|---|---|---|
| Money lost halfway | Database transaction | Both sides change, or neither does |
| Double spending | `lockForUpdate()` row lock | Only one request changes a wallet at a time |
| Double charging | Idempotency key + unique `(wallet_id, reference)` | A retried request counts once |
| Deadlocks | Lock wallets in ID order | Opposite transfers can't block each other in a circle |
| Rounding errors | Whole numbers in kobo | ₦500 is stored as `50000` |
| Spending from another wallet | Sender is taken from the token | A user can't choose whose money is sent |
| Unexplained balances | Ledger with `balance_after` | Every change can be traced |

## Database

**wallets**
| Column | Notes |
|---|---|
| id | Wallet ID, used when sending money |
| user_id | Unique: one wallet per user |
| balance | Unsigned, in kobo |

**ledger_entries**
| Column | Notes |
|---|---|
| wallet_id | Owner of the entry |
| type | `credit` or `debit` |
| amount | In kobo |
| balance_after | Balance right after this entry |
| reference | UUID, shared by both sides of a transfer |
| created_at | Time of the entry (no `updated_at`) |

## Setup

Requirements: PHP, Composer, MySQL, and k6 for the load test.

```bash
git clone https://github.com/YOUR_USERNAME/wallet-ledger.git
cd wallet-ledger
composer install
cp .env.example .env
php artisan key:generate
```

Set your MySQL details in `.env`:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=wallet_ledger
DB_USERNAME=root
DB_PASSWORD=your_mysql_password
```

Then build the database and start the server. **`migrate:fresh` erases all data in this database.**

```bash
php artisan migrate:fresh --seeder=WalletSeeder
php artisan serve
```

Demo users (local use only):

| Email | Password | Starting balance |
|---|---|---|
| ada@test.com | password | ₦1,000 |
| tunde@test.com | password | ₦0 |

## API

Send `Accept: application/json` with every request. All routes except login need `Authorization: Bearer YOUR_TOKEN`.

| Method | URL | Purpose | Limit |
|---|---|---|---|
| POST | /api/login | Get a token | 5 per minute |
| GET | /api/wallet | Balance | 60 per minute |
| GET | /api/wallet/history | Ledger, 20 per page | 60 per minute |
| POST | /api/wallet/transfer | Send money | 60 per minute |
| POST | /api/wallet/deposit | Test funding (local and testing only) | 60 per minute |

### Log in
```http
POST /api/login
Content-Type: application/json

{ "email": "ada@test.com", "password": "password" }
```
```json
{ "token": "1|abc123..." }
```

### Check balance
```http
GET /api/wallet
```
```json
{ "balance": 100000 }
```

### Send money
```http
POST /api/wallet/transfer
Content-Type: application/json
Idempotency-Key: 3f1c9a52-8b0e-4d6a-9c47-2a5f1e7b9d10

{ "to_wallet_id": 2, "amount": 20000 }
```

The response is the sender's ledger entry: `201` for a new payment, `200` for a repeat of the same one. Use a new key for each new payment, and the same key when retrying.

### Errors
| Status | Meaning |
|---|---|
| 401 | Missing or wrong login details or token |
| 422 | Invalid input, insufficient funds, same-wallet transfer, or reused key |
| 429 | Too many requests |

## Testing

```bash
php artisan test
```

The feature tests cover deposits, transfers, repeated requests, insufficient funds and API access.

Concurrency is tested separately with k6 against MySQL. Seed a fresh database, run servers on ports 8000 to 8004 (one per terminal, `php artisan serve --port=8000` and so on), then:

```bash
k6 run load-test.js
```

Results:
- The same payment sent 10 times at once was charged once.
- 20 transfers raced for money enough for 9: exactly 9 succeeded and 11 were refused.
- The final balance was 0.

Check the books at any time:

```bash
php artisan wallet:reconcile
```

## Project structure
```text
app/Services/WalletService.php               money rules
app/Http/Controllers/WalletController.php    API input and output
app/Models/                                  Wallet, LedgerEntry, User
app/Console/Commands/ReconcileWallets.php    balance check
routes/api.php                               endpoints
tests/Feature/                               automated tests
load-test.js                                 concurrency test
```

## Limitations
- No real payment provider: deposits are simulated.
- No registration or withdrawal endpoints.
- Ledger protection is at the model level. Direct database queries can still change rows.
- Load testing was small and run on one local machine.