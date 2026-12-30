# ADR-008: Booking-Lock Strategy

## Status
Accepted — spike proof pending CI.

## Context
Check-then-insert inside a transaction is unsafe under concurrent writes. MongoDB transactions do not provide predicate locks across arbitrary intervals. We need a serialization point per space.

## Decision
Serialize all booking writes for one space through a dedicated `space_locks` collection. One document per space (`_id = space_id`). Acquire by `insertOne` (unique `_id`) with an owner token; release by `deleteOne` in `finally` only when the owner token matches. Inside the lock, run the overlap query and insert in the same transaction. Retry acquisition up to 10 times with 5 ms backoff; on exhaustion return `busy` (retryable, not "slot taken"). If a lock is older than `SLOTLOCK_LOCK_TTL_SECONDS` (default 30), a contender clears it before retry.

## Rejected alternatives
- Check-then-insert without lock: unsafe, proven by Task 4.
- Unique index on (space_id, start_utc, end_utc): misses overlapping but non-identical intervals.
- Per-document optimistic versioning on a space record: serializes correctly but couples lock lifetime to the space document and complicates retries.

## Consequences
- Throughput is bounded by per-space serialization; acceptable for MVP (one space, low concurrency).
- A crashed process can leave a stale lock. The guard clears locks older than `SLOTLOCK_LOCK_TTL_SECONDS`; production should still tune this and add monitoring.
- The spike proves the mechanism only. Buffers, status filtering, and expiry are added by later tickets.
