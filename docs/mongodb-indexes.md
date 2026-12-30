# Provisional MongoDB indexes

The source-versioned `v1` baseline implements [project plan §5.2](project-plan.md#52-indexing-baseline). All nine indexes are provisional until the booking-lock spike and ADR-008. The supported commands and database targets are in [local reset and seed](local-setup.md#reset-and-seed).

Run `php artisan slotlock:indexes --no-interaction` to apply the baseline. MongoDB reuses matching definitions on repeat runs. Conflicting definitions, duplicate indexed values, and multiple records with missing or null unique keys can prevent installation. The command identifies the affected collection for known definition or uniqueness conflicts. Inspect and resolve the existing data or index explicitly, then rerun the command. A failed run can leave indexes successfully created on earlier collections.

## Indexes and query shapes

Every key below is ascending. MongoDB also creates the unique `_id_` index when it creates each collection, including `customers`. That index serves direct ID lookups and fixture upserts.

| Collection | Index | Ordered keys | Query served |
| --- | --- | --- | --- |
| `users` | `users_email_unique` | `email` (unique) | Look up an account by exact normalized email. |
| `spaces` | `spaces_slug_unique` | `slug` (unique) | Look up a public listing by its globally unique slug, then check its active state. |
| `spaces` | `spaces_operator_id` | `operator_id` | List spaces owned by one operator. |
| `bookings` | `bookings_space_interval` | `space_id`, `start_utc`, `end_utc` | Find interval candidates for a space where `start_utc < requested_end` and `end_utc > requested_start`. Availability also filters for approved or unexpired pending bookings. |
| `bookings` | `bookings_reference_code_unique` | `reference_code` (unique) | Find the booking for a reference. Guest access still requires verification. |
| `bookings` | `bookings_status` | `status` | Filter status queues such as pending review. Operator access also requires ownership filtering. |
| `bookings` | `bookings_customer_id` | `customer_id` | Find booking history for one guest customer. |
| `bookings` | `bookings_status_expires_at` | `status`, `expires_at` | Find pending bookings with `expires_at <= as_of` for a future status update that preserves history. |
| `blocked_periods` | `blocked_periods_space_interval` | `space_id`, `start_utc`, `end_utc` | Find blocked periods for a space using the same strict overlap predicates. |

The expiry index is an ordinary compound index and preserves records. Intervals are half-open and use native BSON UTC dates. Interval indexes help select overlap candidates. The booking-lock spike will evaluate index selectivity, effective-window representation, and the operation that serializes availability changes.

From a healthy local Compose stack, inspect the installed keys and options without printing documents or connection settings.

```bash
sh scripts/compose.sh exec -T mongo mongosh slotlock --quiet --eval '
for (const name of ["users", "spaces", "bookings", "blocked_periods"]) {
  printjson({ collection: name, indexes: db.getCollection(name).getIndexes() });
}'
```
