# Live deployment checklist — 2026-12-03

Tested against a copy of the live dump `u125644160_edu (1).sql` (96 tables, exported
2026-12-03 17:53) on an isolated MySQL 8.4 instance, using the current codebase.

## Result of the dry run

| Step | Result |
|---|---|
| Import live dump | OK — 96 tables |
| `php artisan db:alter --apply` (0047–0056) | FAILED at the first tracking insert — see blocker A |
| After fixing `schema_alters` | OK — 10/10 applied |
| `0057_2026_12_03_remote_support.sql` (new) | OK after removing foreign keys — see blocker B |
| Tables after alters | 219 (same as trial) |
| App smoke test (public + admin pages) | 200 OK — dashboard, users, messages, chat, finance, HR, DM, database |

## Blockers found

### A. `schema_alters` cannot record an applied file

The live table has **no primary key and no AUTO_INCREMENT** on `id`. The admin
Database page inserts without `id`, so every apply fails with:

```
SQLSTATE[HY000]: General error: 1364 Field 'id' doesn't have a default value
```

Fix once on live **before** applying any alter:

```sql
ALTER TABLE `schema_alters` ADD PRIMARY KEY (`id`);
ALTER TABLE `schema_alters` MODIFY `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT;
```

(Check there are no duplicate ids first: `SELECT id, COUNT(*) FROM schema_alters GROUP BY id HAVING COUNT(*) > 1;`)

### B. Many imported tables have no primary key / AUTO_INCREMENT

58 tables in the dump have no primary key — including `users`, `orders`, `payments`,
`products`, `migrations`, `notifications`. Check the real live database with
`SHOW CREATE TABLE users\G` before deploying:

- If live really has no primary key on `users`, fix it (`ALTER TABLE users ADD PRIMARY KEY (id);`
  and add AUTO_INCREMENT) before any new inserts.
- If live has the keys, then only the dump lost them and no action is needed.
  In that case `0057` can keep its foreign keys; they were removed only because the
  test copy could not accept them.

### C. `migrations` is out of sync

`php artisan migrate:status` shows 40+ migrations “Pending” even though their tables
already exist. **Never run a blanket `php artisan migrate` on live** — it will try to
recreate `users`, `orders`, etc.

Use instead:

```bash
php artisan db:alter --pending     # shows the additive SQL files
php artisan db:alter --apply       # or use Admin → Database → Apply
```

The only genuinely new tables for this release are covered by
`database/alters/0057_2026_12_03_remote_support.sql`.

## Deployment order

1. **Backup** live database and `storage/` + `.env`.
2. Fix `schema_alters` (blocker A).
3. Confirm keys on `users` / `orders` (blocker B).
4. Apply alters 0047–0059 (Admin → Database). 0057 must run **before** the new chat
   code is live, otherwise the chat page queries missing tables.
5. Seed the Finance chart of accounts once (safe to re-run):
   ```bash
   php artisan db:seed --class=FinanceMasterSeeder --force
   ```
   Without it, “Link to ledger” fails with
   `Posting account “Cash and bank (header)” is not set up`.
6. Upload the code (translation, status badges, remote support, 3-minute delete,
   customer renewal, profile edits, etc.).
7. Set env keys:
   ```env
   REMOTE_SUPPORT_ENABLED=true
   REMOTE_SUPPORT_SESSION_MINUTES=30
   MESHCENTRAL_URL=            # after the VPS is ready
   MESHCENTRAL_ASSISTANT_URL=
   ```
8. `php artisan optimize:clear` (and restart the queue if it runs).
9. Smoke test: `/`, `/login`, `/admin`, `/admin/users`, `/admin/messages`,
   `/admin/messages/{id}`, `/admin/finance`, `/hr`, `/digital`, `/my-orders`.

## Alipay data correction (finance, not schema)

Live Alipay is an online wallet with `opening_balance = 0` and `currency = TZS`.
The real wallet holds **CNY 267.98**. Recorded on trial as:

```sql
INSERT INTO finance_currencies (code, name, rate_to_base, is_base, is_active, created_at, updated_at)
SELECT 'CNY', 'Chinese yuan', 401.937969, 0, 1, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM finance_currencies WHERE code = 'CNY');

UPDATE finance_money_accounts
SET currency = 'CNY',
    opening_balance = 107711.34,          -- 267.98 × 401.937969 (03 Dec 2026)
    opening_date = '2026-12-03',
    notes = 'CNY 267.98 at 401.937969 TZS/CNY (03 Dec 2026). Opening balance only. Ledger reconciliation pending.'
WHERE id = 1;
```

(On live this was applied by `0058_2026_12_03_alipay_cny_balance.sql`. Never put a
`;` inside the quoted note: the alter runner splits on every semicolon.)

### Live finance go-live (done 2026-12-03)

- Ran `FinanceMasterSeeder` (chart of accounts, tax codes, currencies, approval rule).
- Applied `0059_2026_12_03_zero_other_wallet_openings.sql`: every non-Alipay
  account opening balance is 0 (the old Vodacom 62,151 was stale).
- Linked all four money accounts to the ledger:
  - Alipay → GL 1101, ledger **TZS 107,711.34**
  - WeChat Pay → GL 1102, TZS 0
  - MIX by YAS → GL 1103, TZS 0
  - Vodacom → GL 1104, TZS 0
- Money accounts total on live: **TZS 107,711.34**.

### Old transfers — do not post yet

The dry-run copy (which still had the old sales ledger) showed Alipay at
**TZS 1,237,999.30**. Live never had the money accounts linked, so its ledger starts
clean at **TZS 107,711.34** — the real float.

There are **39 `finance_money_transfers`** rows in the old production table marked
`posted` with `journal_entry_id = NULL` (none has a journal entry). Posting them now
would push Alipay negative, because the sales/receipts that funded those transfers are
not in the new ledger.

Leave them unposted until the old sales history is imported, then post the real
transfers and reconcile any remainder against owner drawings/expenses.
