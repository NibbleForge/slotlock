# SlotLock — Project Plan

| Document Control | Details                            |
| ---------------- | ---------------------------------- |
| Version          | 0.9                                |
| Last updated     | 2026-12-19                         |
| Project status   | Pre-MVP — Sprint 0 in progress     |
| Prepared by      | Brian Mara                         |
| Maintained by    | SlotLock Development Team          |
| Approver         | Team Lead                          |
| Document status  | Draft — Pending team lead approval |

This plan establishes SlotLock's product requirements, architecture, development standards, and implementation priorities. It consolidates the 16 approved planning sections and the subsequent reconciliation with the latest supplied development archive. It is a reconstruction of the approved decisions, not a verbatim transcript of all earlier drafts.

**Reading guide:** Requirements and approved targets describe intended behavior, not necessarily implemented functionality. Deferred decisions are identified explicitly. The repository's current files govern existing tooling; this plan records accepted product and architectural requirements. Where older documentation conflicts with an approved decision, reconcile the documentation through a Jira ticket and review rather than silently changing either requirement or implementation.

## Table of contents

1. [Project Overview](#1-project-overview)
2. [Product Scope](#2-product-scope)
3. [Technology Stack](#3-technology-stack)
4. [System Architecture](#4-system-architecture)
5. [Database Design](#5-database-design)
6. [Core Business Logic](#6-core-business-logic)
7. [Routing and API Design](#7-routing-and-api-design)
8. [Frontend Architecture](#8-frontend-architecture)
9. [Backend Architecture](#9-backend-architecture)
10. [Security and Data Protection](#10-security-and-data-protection)
11. [Testing and Quality Assurance](#11-testing-and-quality-assurance)
12. [Infrastructure and CI/CD](#12-infrastructure-and-cicd)
13. [Test Execution and Quality Gates](#13-test-execution-and-quality-gates)
14. [Development Workflow and Standards](#14-development-workflow-and-standards)
15. [Development Roadmap](#15-development-roadmap)
16. [Risk Management and Mitigation](#16-risk-management-and-mitigation)

- [Appendix A — Deferred Decisions and Follow-up Work](#appendix-a--deferred-decisions-and-follow-up-work)
- [Appendix B — Repository Baseline and References](#appendix-b--repository-baseline-and-references)

## 1. Project Overview

### 1.1 Project description

SlotLock is a web-based room and space rental management platform for small rental operators, including meeting rooms, coworking spaces, studios and other event or rental spaces. Customers discover spaces, check availability, and request hourly or daily bookings. Operators manage availability, reservations, customer records, payment status and operational reporting in a single application.

### 1.2 Problem statement

Manual booking through messages, spreadsheets and separate calendars makes it difficult to establish a consistent view of availability. Concurrent requests, delayed confirmation, inconsistent cancellation records and manual payment tracking can cause double-booking, lost information and unnecessary administrative work.

### 1.3 Project goals

- Prevent overlapping active reservations for the same space, including concurrent booking attempts.
- Provide customers with a clear, accessible search, availability and guest booking experience.
- Centralize space configuration, bookings and customer history for operators.
- Support reliable hourly and daily pricing, approval, rejection, cancellation and manual payment tracking.
- Provide useful operational reporting and maintainable, secure infrastructure.
- Deliver a complete, tested MVP without unnecessary architectural complexity.

### 1.4 Success principles

Booking correctness is a release requirement. Availability must be enforced on the server, not merely displayed correctly in the browser. Features should be testable, traceable to Jira acceptance criteria and documented. No reservation guarantee is claimed for functionality that has not yet been implemented or verified.

## 2. Product Scope

### 2.1 Users and access

| Actor           | MVP capabilities                                                                                                                                                                                                                    |
| --------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Guest customer  | Discover and search spaces, review details and availability, verify email, submit a booking request, receive a booking reference and access private booking information through verified email links. No customer account required. |
| Rental operator | Manage authorized spaces and blocked periods, review and act on bookings, maintain customer records, record manual payment information, and view relevant operational reports.                                                      |
| Administrator   | Manage operator accounts, authorized administrative functions, and application oversight. Administrator MFA is mandatory.                                                                                                           |

Operators must not access another operator's records without explicit authorization. Exact grants are implemented against a least-privilege authorization matrix.

### 2.2 Included MVP capabilities

| Capability         | Scope                                                                                                                                            |
| ------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------ |
| Space listings     | Searchable public listings, photos, amenities, capacity, description, hourly and daily rates, operating hours and relevant location information. |
| Availability       | Public availability view and operator calendar; configurable operating hours, timezone, buffers and blocked periods.                             |
| Guest bookings     | Hourly or daily requests, email verification before a blocking booking exists, unique reference code, status and private booking lookup.         |
| Booking management | Basic lifecycle: pending, approved, rejected, cancelled and expired; authorized actions and reasons where applicable.                            |
| Customer records   | Guest details and booking history; no customer login.                                                                                            |
| Payments           | Manual payment recording and status tracking; no payment gateway.                                                                                |
| Dashboard          | Today's bookings, pending approvals, recorded revenue and space utilization with clear reporting definitions.                                    |

### 2.3 Explicitly out of scope

- Online payments or payment gateways.
- Customer accounts and customer self-service account management.
- Recurring bookings.
- Self-service operator signup.
- Features beyond the approved MVP without team review and an agreed Jira scope.

### 2.4 Acceptance principles

Every feature must have a Jira ticket with testable acceptance criteria and relevant dependencies. Business requirements must be validated with the team before coding when their meaning is ambiguous.

## 3. Technology Stack

| Area                    | Approved technology / direction                                                                    |
| ----------------------- | -------------------------------------------------------------------------------------------------- |
| Application framework   | Laravel 13 on PHP 8.4                                                                              |
| Frontend                | Blade + Alpine.js                                                                                  |
| Styling                 | Tailwind CSS                                                                                       |
| Asset pipeline          | Laravel-compatible Vite setup, confirmed at initialization                                         |
| Persistent database     | MongoDB Atlas; replica set required for transactions, including local and CI environments          |
| Laravel integration     | Compatible official Laravel MongoDB package; confirm versions during initialization                |
| Cache, sessions, queues | Redis-compatible service; Redis locally, Render Key Value or compatible managed service in hosting |
| Containers              | Docker and Docker Compose                                                                          |
| CI/CD                   | GitHub Actions                                                                                     |
| Hosting                 | Render                                                                                             |
| Secrets                 | Infisical; isolated dev, staging and prod configurations                                           |
| Local email             | Mailpit                                                                                            |
| Test runner             | Pest, backed by PHPUnit                                                                            |
| PHP quality             | Laravel Pint and Larastan                                                                          |
| Git hooks               | Husky v9, Commitlint and pre-commit/Gitleaks                                                       |
| Node                    | Node.js 22 LTS and npm                                                                             |
| Work tracking           | Jira, SLK project                                                                                  |

The existing `package.json` provides Git hook tooling; it is not evidence that application frontend dependencies are installed. Vue and Inertia are not part of the selected stack. Confirm frontend package versions during application initialization.

## 4. System Architecture

### 4.1 Architectural direction

SlotLock is a layered modular monolith. Laravel serves Blade pages and handles routing, authentication, validation, authorization and orchestration. Alpine.js adds local interactivity. Business rules belong in focused services and domain actions; database operations use Laravel's MongoDB integration. Redis supports caching, sessions and queues. Workers and scheduled processes are separate operational responsibilities.

```mermaid
flowchart TD
    C[Guest customers] --> UI[Blade + Alpine.js + Tailwind]
    O[Operators and administrators] --> UI
    UI --> WEB[Laravel web routes and middleware]
    WEB --> CT[Controllers and request validation]
    CT --> SV[Feature services and business rules]
    SV --> DB[(MongoDB replica set)]
    SV --> R[(Redis: cache, sessions, queues)]
    DB --> COMMIT[Successful transaction commit]
    COMMIT --> JOB[Dispatch notification or job]
    JOB --> R
    R --> W[Queue worker]
    SCH[Scheduler / Cron] --> SV
    W --> MAIL[Email delivery]
```

### 4.2 Responsibilities and boundaries

| Layer                 | Responsibility                                                                                        |
| --------------------- | ----------------------------------------------------------------------------------------------------- |
| Presentation          | Accessible public and protected views, form interactions, calendars, loading/error states.            |
| HTTP                  | Routing, session authentication, CSRF, input validation, authorization, request/response translation. |
| Application/business  | Booking lifecycle, pricing, availability, customer association, payment recording, reporting.         |
| Persistence           | Model relationships, indexes, atomic writes, state transitions and transaction boundaries.            |
| Background processing | Expiration, queued notifications and other deferred work; retry and failure visibility.               |

### 4.3 Critical booking creation flow

1. Validate input and ensure the guest's email verification is valid and bound to the request or guest identity.
2. Apply pending booking limits and anti-abuse controls; validate timing, space state and operating schedule.
3. Convert the requested interval to UTC using the space's timezone; validate DST boundaries.
4. Begin the transaction and use the concurrency serialization strategy selected by the booking-lock spike.
5. Recheck availability, active bookings, buffers and blocked periods inside the protected booking operation.
6. Persist the pending booking, guest snapshot, pricing snapshot, reference, expiration and history.
7. Commit. Only after commit dispatch notifications or queue jobs.
8. Return the confirmed booking request or an appropriate validation, availability conflict or retryable contention response.

A read-only overlap query followed by an unprotected insert is insufficient. The final lock and transaction strategy must be demonstrated by ADR-008 evidence; do not treat the onboarding pseudocode as final production code.

## 5. Database Design

### 5.1 Document model

Use a hybrid embedding/reference model. Independently managed entities are referenced by ID; booking-specific snapshots, payment and activity history are embedded to preserve a historical view. Treat the schema below as a logical model; field types, exact naming and optionality must be reviewed in implementation.

| Collection        | Core information and relationships                                                                                                                                                                                               |
| ----------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `users`           | Unique email, identity, password hash, role, activation state and privileged security settings. Operator ownership links to spaces.                                                                                              |
| `spaces`          | Operator/owner ID, slug, listing details, capacity, amenities, images, pricing, IANA timezone, operating schedule, pre/post buffers, active/archive state.                                                                       |
| `customers`       | Guest customer identity/contact details and booking relationship; define normalization/deduplication with privacy controls.                                                                                                      |
| `bookings`        | `space_id`, `customer_id`, unique `reference_code`, booking type, `start_utc`, `end_utc`, status, `expires_at`, pricing snapshot, guest snapshot, payment information, activity history, timestamps and relevant action reasons. |
| `blocked_periods` | Space reference, UTC interval, reason, creator and timestamps.                                                                                                                                                                   |

Preserve booking history when a space is archived; do not delete a space merely to remove it from public listings. Snapshots represent information as recorded at booking time, rather than relying entirely on later-edited space or customer data.

### 5.2 Indexing baseline

| Collection      | Planned key(s)                                           | Purpose                                        |
| --------------- | -------------------------------------------------------- | ---------------------------------------------- |
| users           | email (unique)                                           | Identity and unique account lookup             |
| spaces          | slug (unique within selected routing scope), operator_id | Listing lookup and ownership filtering         |
| bookings        | (space_id, start_utc, end_utc)                           | Time-window/overlap queries                    |
| bookings        | reference_code (unique)                                  | Booking lookup and uniqueness                  |
| bookings        | status; customer_id; (status, expires_at)                | Operator views, history and pending expiration |
| blocked_periods | (space_id, start_utc, end_utc)                           | Availability conflicts                         |

Additional indexes, including effective blocking-window indexes, must follow real query patterns and ADR-008. Indexes help query performance but do not themselves prove non-overlap under concurrent arbitrary intervals. Confirm scope and uniqueness constraints, query plans, and production sizing through implementation and testing.

### 5.3 Data integrity

- Persist UTC datetimes as native BSON date values, not local-time strings.
- Enforce valid intervals, statuses, ownership, and reference uniqueness.
- Use atomic conditional updates where lifecycle transitions can race.
- Preserve agreed booking and payment activity history, including actor, action, timestamp and reasons where applicable.
- Protect personally identifiable customer data, restrict access and document retention/anonymization procedures.
- Use deterministic, environment-safe seed data. Never seed with real credentials or production customer records.
- Do not use a TTL deletion index as the booking expiration mechanism: expiry releases availability and preserves historical records.

## 6. Core Business Logic

### 6.1 SLK-24 — Booking Policy Decisions

This subsection records the previously discussed questions from `ONBOARDING.md` Section 4.1. It is the planned documentation location for SLK-24, rather than a separate booking-rules document. Jira acceptance criteria and review must be verified before the ticket is closed.

| Question                                                     | Approved decision                                                                                                                                                                                                                   |
| ------------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1. Do pending bookings hold the slot?                        | Yes. An unexpired pending booking blocks availability until it is approved, rejected, cancelled or expired (approval continues the hold). Default pending expiry is 24 hours, configurable system-wide and capped at booking start. |
| 2. What interval does a daily booking occupy?                | One operating day using the space's configured local opening and closing hours, converted into UTC.                                                                                                                                 |
| 3. Which timezone is used and how are DST days handled?      | Each space has its own IANA timezone. Display and validate schedules in that timezone, store UTC, reject nonexistent local times and resolve ambiguous times explicitly rather than silently guessing.                              |
| 4. How do buffers combine?                                   | For adjacent bookings use the maximum applicable after/before buffer, not the sum of both. Buffers are configured per space.                                                                                                        |
| 5. Can a blocked period be created over an existing booking? | No, when it overlaps an approved booking or an unexpired pending booking. Validate and serialize availability-changing operations consistently; cancellation or resolution must occur first through authorized workflow.            |
| 6. Which booking-lock approach is used?                      | Deferred to Sprint 0 booking-lock spike and ADR-008. Choose based on correctness and measured evidence, not assumptions.                                                                                                            |

**Repository reconciliation:** The existing onboarding example expands both bookings' effective intervals with their own buffers. This would sum adjacent buffers. Revise the example to respect the maximum rule when implementing ADR-008; do not copy it into production unmodified.

### 6.2 Time and availability

Bookings use half-open intervals `[start, end)`. A basic interval conflict exists when `existing.start < requested.end AND existing.end > requested.start`. Validate start before end and operating hours. After candidate bookings are checked in chronological order, require a gap of at least the maximum of the earlier booking's applicable after-buffer and later booking's applicable before-buffer. For example, 20 minutes after the previous booking and 10 minutes before the next booking requires a 20-minute gap, not 30 minutes. Zero-buffer back-to-back bookings are allowed. The spike must define the exact query/storage representation and ensure equivalent behavior across mixed booking types and blocked periods.

Hourly bookings use whole-hour increments; daily bookings cover one configured operating day rather than an arbitrary 24-hour interval. Handle overnight schedules and exact boundary representation explicitly in implementation; do not silently broaden the approved scope. Public calendar output is informative; server-side validation and the final protected write are authoritative.

Availability includes unexpired pending and approved bookings and blocked periods. Cancelled, rejected and expired bookings do not block a slot. Archived/inactive spaces are not publicly bookable.

### 6.3 Booking lifecycle

| Current state | Allowed next state                     |
| ------------- | -------------------------------------- |
| Pending       | Approved, Rejected, Cancelled, Expired |
| Approved      | Cancelled                              |
| Rejected      | Terminal                               |
| Cancelled     | Terminal                               |
| Expired       | Terminal                               |

```mermaid
stateDiagram-v2
    [*] --> Pending: verified guest request
    Pending --> Approved
    Pending --> Rejected
    Pending --> Cancelled
    Pending --> Expired
    Approved --> Cancelled: authorized operator action
    Rejected --> [*]
    Cancelled --> [*]
    Expired --> [*]
```

Only authorized actors may change a booking. Reject invalid or stale transitions and record the outcome. Capture action reasons as applicable for rejection and cancellation. Customer access to status is not equivalent to permission to cancel an approved reservation.

### 6.4 Pending expiration

Default duration: 24 hours, configurable system-wide. Compute `expires_at = min(created_at + configured_duration, start_utc)`. Expired pending bookings cease blocking as soon as time passes their expiry, even if scheduled status processing is delayed. Expiration processing marks records expired, is repeatable/idempotent and preserves history. Approval must verify pending and unexpired state atomically; a race with expiry must not resurrect a released booking. Configure and test scheduling and retry behavior.

### 6.5 Pricing and manual payments

Calculate the hourly or daily rate server-side, using validated booking duration, configured pricing and agreed currency/rounding conventions. Persist a pricing snapshot so later space price changes do not change the existing reservation. Track payment information manually with an authorized actor and activity history. A recorded payment does not itself override booking status or availability. Payment statuses and reporting conventions must be fully specified in implementation tickets; do not introduce online payment processing or store card details.

### 6.6 Customer records and notifications

Guest checkout requires no customer account. Capture verified email and the minimum necessary guest information. Associate bookings with customer records per the approved guest approach and preserve the guest snapshot. Generate a unique booking reference but do not treat that reference as a bearer credential. Notify customers and operators on significant booking events after commit; retries must not create duplicate bookings or duplicate irreversible side effects.

## 7. Routing and API Design

### 7.1 Design principles

Use Laravel web routes and session-based authentication for operator and administrator workflows. Public booking actions and verification endpoints use appropriate middleware, CSRF protection and throttling. Provide internal JSON responses when interactive Blade/Alpine components need them, behind session-based protection for private operations. No separate token-authenticated public SPA API is required for the MVP.

### 7.2 Route groups

| Group              | Representative responsibilities                                                                | Access                                                               |
| ------------------ | ---------------------------------------------------------------------------------------------- | -------------------------------------------------------------------- |
| Public             | Landing, searchable listings, space details, public availability, verified booking submission  | Guests; input validation, rate limits and verification as applicable |
| Guest verification | Email verification request and completion, private booking lookup                              | Guest with valid scoped verification; short-lived links              |
| Operator           | Dashboard, own spaces, calendars, blocked periods, bookings, customer history, manual payments | Authenticated authorized operator                                    |
| Administrator      | Operator account creation, admin oversight                                                     | Authenticated administrator with MFA                                 |

Exact URIs, HTTP verbs, parameters and response resources will be finalized per implementation ticket. Read-only actions must not mutate state.

### 7.3 Action and response design

Use dedicated approve, reject and cancel endpoints/actions, not an unrestricted status update supplied by a client. Validate request payloads before service execution; policy checks and scoped queries must protect resource ownership. Use appropriate redirects and validation feedback for normal web forms and consistent JSON messages/statuses for internal requests. Distinguish invalid input, unauthenticated/unverified access, forbidden access, not found, slot conflict and retryable contention without leaking private information. Reference code lookup must be email-verified, not publicly exposed.

## 8. Frontend Architecture

### 8.1 Selected approach

Laravel Blade provides server-rendered views and reusable components; Alpine.js provides lightweight interactivity and Tailwind CSS provides custom styling. No Vue or Inertia. Use Vite when the application is initialized and assets are configured.

### 8.2 Public interface

- Accessible landing page and searchable space listings with meaningful filters.
- Space detail page with images, amenities, capacity, pricing, schedule/timezone and availability.
- Single-page booking form with hourly/daily selection, validation, pricing summary and email verification.
- Clear confirmation, reference code, pending status and error recovery.
- Private booking detail access via scoped email verification.

### 8.3 Protected interface

- Operator dashboard with today's bookings, pending approvals, revenue and utilization.
- Space and blocked-period management.
- Daily and weekly calendar views; evaluate a lightweight calendar library rather than assuming one is already selected.
- Booking list/detail and dedicated lifecycle actions with reason prompts where relevant.
- Customer records, manual payment tracking and authorized administrative views.

### 8.4 UI principles

Use reusable custom Tailwind/Blade components, responsive layouts, consistent form errors, keyboard-friendly controls, semantic markup and meaningful loading/empty/error states. MVP uses a light theme. Show the space's timezone and server-authoritative availability, and refresh stale slot data on conflict. Browser validation and UI state do not substitute for backend security or availability checks.

## 9. Backend Architecture

### 9.1 Modular application responsibilities

A layered feature-oriented Laravel monolith should keep controllers focused on HTTP and move reusable business actions into dedicated services. Organize by feature where it improves clarity and follow Laravel conventions; introduce repository abstractions only when a concrete persistence or testing need justifies them.

| Feature                          | Responsibilities                                                            |
| -------------------------------- | --------------------------------------------------------------------------- |
| Identity and access              | Authentication, operator provisioning, policies, privileged MFA             |
| Spaces                           | CRUD, public listing/search, schedule, pricing, archiving, ownership        |
| Availability and blocked periods | Slot calculation, conflict rules, authorized availability changes           |
| Booking                          | CreateBooking, ApproveBooking, RejectBooking, CancelBooking, ExpireBookings |
| Customers                        | Guest records, verified lookup, booking associations                        |
| Payment                          | Manual payment updates and history                                          |
| Reporting                        | Booking summaries, revenue and utilization                                  |
| Notifications                    | Post-commit notifications and job processing                                |

Names above identify intended responsibilities, not existing code. Form requests, policies, models, services/actions, events/listeners, jobs and tests should be used where appropriate. Keep secrets in configuration, not business code.

### 9.2 Reliability

- Establish transaction boundaries around changes requiring atomicity.
- Recheck state and availability within the protected operation.
- Distinguish genuine slot conflicts from temporary contention; bounded retries and backoff are chosen in ADR-008.
- Use conditional lifecycle transitions, repeatable expiration jobs and safe queue retries.
- Dispatch significant event notifications after commit; avoid side effects inside retryable transactions.
- Use structured logs with correlation identifiers where appropriate; redact private data and secrets.
- Keep errors meaningful to users and actionable to developers.

## 10. Security and Data Protection

### 10.1 Approved policy decisions

| Decision                          | MVP policy                                                                                                                      |
| --------------------------------- | ------------------------------------------------------------------------------------------------------------------------------- |
| MFA                               | Required for administrators only; operator MFA deferred.                                                                        |
| Guest email verification          | Required before submission creates a blocking booking.                                                                          |
| Verification/private access links | Expire after 15 minutes; scoped to intended guest/action, not general access.                                                   |
| Pending-booking limits            | Configurable outstanding pending limits; exact threshold and identity-matching policy to be defined in security implementation. |
| Bot protection                    | Adaptive challenges for suspicious or excessive activity; not every public booking.                                             |
| Data retention                    | Exact customer retention period deferred; implement policy-aware minimization and review before production.                     |

### 10.2 Authentication and authorization

Use Laravel session authentication and secure password hashing. Protect all state-changing requests, rotate session identifiers as appropriate, and enforce authorization on each request including JSON routes. Operators are provisioned by authorized administration, not self-registration. Scope operator queries to permitted resources. Require administrator MFA and appropriate recovery procedures.

### 10.3 Guest and abuse prevention

Require verification before any slot-blocking booking is persisted. Bind links to intended identity/purpose, validate expiration, avoid reusable broad capabilities, and prevent token leakage. Guest private booking lookup requires email verification, not simply knowledge of the reference number. Rate limit public submission/verification routes, apply outstanding booking limits, and challenge suspicious activity. Define limits and matching policy in associated tickets; avoid creating unbounded slot holds.

### 10.4 Data and infrastructure safeguards

- Use TLS in hosted environments; secure cookie/session settings and CSRF protection.
- Validate all untrusted form input, avoid mass assignment of privileged fields, escape output and validate uploaded file type, content and size.
- Keep application and container credentials least-privileged and separate by environment.
- Store secrets in Infisical, not source, logs, test fixtures or chat/PR content; use Gitleaks and secret-safe commands.
- Minimize guest information, restrict access to records and avoid storing card details or unnecessary identifiable data. Do not assume indefinite retention; define precise retention and anonymization before launch.
- Audit significant actions with appropriate actor and timestamps without recording tokens or sensitive payloads.
- Review dependencies, patch known vulnerabilities and document security response procedures. Revoke/rotate exposed secrets before any history cleanup.
- Security gaps and release blockers follow Section 16.

## 11. Testing and Quality Assurance

### 11.1 Test strategy

Use Pest as the primary Laravel testing framework. Write tests alongside implementation, with test-first development preferred for critical booking rules. Use a dedicated isolated MongoDB test database configured as a replica set, not an in-memory relational substitute when verifying MongoDB transaction behavior. Tests must never point to staging or production data.

| Test category      | Coverage                                                                                                                 |
| ------------------ | ------------------------------------------------------------------------------------------------------------------------ |
| Unit               | Interval boundaries, buffer logic, pricing, expiry, state rules, scheduling/timezone helpers                             |
| Feature            | Public listings/search, validation, verified booking, authenticated/authorized actions, customer/space/payment workflows |
| Integration        | MongoDB queries, indexes, transactions, Redis/session/queue behavior, notifications and external service contracts       |
| Concurrency        | Parallel creation, overlap, expiration/approval races, blocked-period changes, mixed hourly/daily intervals              |
| Browser/end-to-end | Complete guest and operator flows; evaluate Playwright or a Laravel-compatible tool                                      |
| Manual acceptance  | Usability, calendar behavior, staging verification and acceptance criteria                                               |

Suggested test groups: Unit, Feature, Integration, Concurrency and Browser. Adopt structure as the app is initialized.

### 11.2 Booking correctness and spike evidence

The critical invariant is zero double-bookings. For identical simultaneous requests against an otherwise available slot, exactly one blocking booking may succeed; legitimate non-overlapping requests should be allowed. Verify persisted data and distinguish slot-unavailable outcomes from contention or infrastructure failures.

Include repeated parallel test runs, boundary cases, mixed intervals, buffers, blocked periods and transaction failures. The spike should compare locking candidates with representative worker counts (the onboarding guide proposes 10, 25 and 50), repeat runs and capture p50/p95 latency, retry/busy rates, data correctness and failure modes in ADR-008. Core concurrency tests must ultimately run in CI; extended stress testing runs on a selected schedule and for relevant releases. Do not claim a particular performance threshold until approved with evidence.

### 11.3 Coverage and acceptance

Prioritize critical invariants, authorization, acceptance criteria, regressions and failure cases over an arbitrary global numerical coverage target. Add regression tests for defects where practical. Automated smoke tests and manual staging acceptance supplement the automated suite. A flaky concurrency test is a correctness defect to diagnose, not a result to hide. Use synthetic test records and avoid exposing secrets. Test execution and gates are consolidated in Section 13 to avoid competing duplicate policies.

## 12. Infrastructure and CI/CD

### 12.1 Local environment

SLK-17 provides the local data services using `mongo:8.0.40`, `redis:7.4.12-alpine`, and `axllent/mailpit:v1.31.0`. They publish their ports only on IPv4 loopback and run without authentication for local development. See the [README](../README.md#start-the-local-data-services) for startup, readiness checks, endpoints, and MongoDB volume handling. The Laravel application container is a separate Sprint 0 deliverable. A separate worker and scheduler should be configured as the application work requires them. Transaction tests require replica-set readiness (PRIMARY). Update actual setup commands, URLs and ports as the stack becomes available. See `docs/configuration.md` and `docs/local-setup.md` for the existing configuration contract.

Infisical is the preferred secret source. Local-only `.env` is a fallback; never use real staging/production values in local fallback examples. Preserve existing local files when initializing; never commit `.env` or `.infisical.json`. Use the same secret source for all Compose commands in a session, and recreate containers after secret changes. New environment variable names belong in `.env.example` with corresponding values managed in Infisical dev, staging and prod according to the repository policy. Evaluate newly introduced administrative Jira credentials for least-privilege usage; the name-only template is not proof of provisioning.

### 12.2 Environments and promotion

| Branch  | Intended responsibility                    |
| ------- | ------------------------------------------ |
| dev     | Integration of reviewed feature PRs        |
| staging | Staging verification and promotion         |
| main    | Production release after required approval |

```mermaid
flowchart LR
    F[Working branch] -->|Feature PR| D[dev]
    D -->|Promotion PR| S[staging]
    S -->|Promotion PR| M[main]
```

The current PR base-check workflow enforces dev-to-staging and staging-to-main promotion; direct dev-to-main PRs are not permitted. A promotion source must not be behind its target. Render branch/environment deployment mapping and the production approval mechanism must be confirmed during infrastructure setup; the uploaded workflows do not prove a live deployment exists. Maintain isolated secrets and hosted service configurations.

### 12.3 Hosted services

Target Render hosting with MongoDB Atlas and Redis-compatible managed services. Configure separate worker and scheduled/Cron execution as needed; Redis-backed sessions support shared session state. Evaluate S3-compatible image storage and a dedicated transactional email provider rather than declaring vendors prematurely. Define health checks, logs, alerts and operational recovery in infrastructure tickets. Local Mailpit is not production email delivery.

### 12.4 CI foundation (SLK-16)

Retain `.github/workflows/ci.yml` as the initial CI skeleton. Current files configure shell syntax and ShellCheck for preflight, conditional Compose validation, explicit skipped-check reporting and a Node 22 Commitlint sample. `.github/workflows/secrets.yml` configures Gitleaks with a pinned image version and pull retries. PR base/metadata workflows implement promotion rules and assignment/labels.

Extend existing workflows with Pint, Larastan, Pest against a MongoDB replica set, core concurrency coverage and Docker build when prerequisites exist. Current application CI triggers on dev/main; staging promotion checks and branch protection requirements must be aligned explicitly. Scans and checks configured in a file are not proof that a live required check is active or passed.

### 12.5 Backup and recovery

| Requirement      | Target   |
| ---------------- | -------- |
| Backup frequency | Daily    |
| Retention        | 14 days  |
| RPO              | 24 hours |
| RTO              | 4 hours  |

Confirm selected Atlas/hosting capabilities and operational costs, enable secure backup storage, document restore steps, and verify recovery against the targets before production. These are requirements, not demonstrated service guarantees. Use staging/test recovery drills without exposing production data.

### 12.6 Deployment and rollback

Stage and verify a complete release before production promotion. Keep deployment credentials scoped; use environment-specific configuration and approval. Prepare rollback and data-compatibility procedures for each material release; never assume application rollback reverses a database change. Production deployment, destructive operations and secret changes need appropriate authorization.

## 13. Test Execution and Quality Gates

This section operationalizes the testing policy in Section 11. It retains the approved Section 13 content while distinguishing strategy from execution.

### 13.1 Current vs. target checks

| Check                              | Baseline in uploaded archive             | Target                                                                  |
| ---------------------------------- | ---------------------------------------- | ----------------------------------------------------------------------- |
| Shell syntax / ShellCheck          | Configured                               | Retain                                                                  |
| Gitleaks                           | Configured                               | Retain                                                                  |
| Commitlint sample / Node tooling   | Configured                               | Retain and validate hook enforcement                                    |
| Compose validation                  | Validates the SLK-17 Compose file        | Keep SLK-15 fixture validation                                          |
| Pint and Larastan                  | Not yet implemented                      | Required application checks when configured                             |
| Pest and MongoDB integration tests | Not yet implemented                      | Dedicated replica-set test DB; green application tests                  |
| Core concurrency tests             | Not yet implemented                      | Required for booking correctness                                        |
| Docker image build                 | Not yet implemented                      | Verify when Dockerfile exists                                           |
| Browser checks / smoke             | Not yet implemented                      | Evaluate tool; automate critical smoke checks and use manual acceptance |
| Staging verification               | Not verified                             | Validate release against Jira acceptance criteria                       |

### 13.2 Critical test cases and expected outcomes

| Scenario                                       | Expected outcome                                                                             |
| ---------------------------------------------- | -------------------------------------------------------------------------------------------- |
| Identical simultaneous booking requests        | One blocking booking succeeds; no duplicate or conflicting active records.                   |
| Overlapping hourly or daily interval           | Conflicting request rejected.                                                                |
| Zero-buffer adjacent intervals                 | Both accepted if otherwise valid.                                                            |
| Adjacent intervals with buffers                | Gap must satisfy maximum applicable buffer, not sum.                                         |
| Booking overlapping blocked period             | Rejected.                                                                                    |
| Creating a blocked period over active booking  | Rejected.                                                                                    |
| Unexpired pending booking                      | Blocks slot.                                                                                 |
| Past-expiry pending record and delayed worker  | Releases slot as soon as expiry is reached.                                                  |
| Approval racing expiry or competing write      | No invalid transition or overlapping booking.                                                |
| Nonexistent or ambiguous DST time              | Reject invalid local times or require explicit disambiguation; no incorrect UTC interval.    |
| Unverified or expired guest verification       | No new blocking booking and no unauthorized private booking disclosure.                      |
| Unauthorized operator access or state mutation | Denied; relevant data unchanged.                                                             |
| Failed transaction or exhausted retry          | No partial booking write; report retryable contention accurately; no premature notification. |
| Manual payment update                          | Authorized data and history only; no implicit availability override.                         |

### 13.3 Execution workflow and quality gates

1. Review ticket scope; write tests with implementation.
2. Run relevant local checks including booking concurrency tests when affected.
3. Commit and push a conforming working branch; open feature PR into dev.
4. Ensure required checks and code review pass. Do not weaken or bypass them.
5. Promote using the approved branch flow and verify in staging.
6. Run automated smoke and manual acceptance; document evidence.
7. Resolve release blockers and obtain production approval.

Use repository scripts and skill procedures as applicable. Once application prerequisites exist, the create-PR skill includes Compose service/replica-set readiness, Pint, Larastan, tests, Docker build and repeated concurrency runs for booking-related changes. Preserve the exact observed commands/results. Never report skipped checks as passed; before prerequisites exist state why application checks cannot yet run. Do not claim full CI or deployment verification based on static files alone.

## 14. Development Workflow and Standards

### 14.1 Jira-driven workflow

Choose and assign a Jira ticket, verify scope and dependencies, branch from current dev, implement only ticket scope, add tests, commit, open PR, pass review and checks, merge and verify staging where applicable, then close when the actual ticket acceptance criteria and Definition of Done are met. Existing completed tickets should not be recreated. Report screenshots or evidence in Jira when required.

### 14.2 Branch and commit standards

Follow `<name>/<type-or-ticket>/<short-desc>`; ticket branches should include their actual SLK key, e.g. `brian/SLK-123/add-booking-validation` (illustrative key). Non-ticket examples: `brian/fix/booking-date-validation`, `brian/docs/update-project-plan`. Husky pre-push validates three segments and a 175-character maximum, exempting protected branches/detached HEAD as documented. Never directly promote dev to main.

Conventional commit example: `feat: add availability calendar (SLK-123)`. Use the appropriate type (feat, fix, docs, refactor, test, chore, ci, style, etc.). Subject maximum is 74 characters. Commit-msg requires actual ticket key in the message if its branch has one, with a documented auto-commit exception; Commitlint validates format. Install Node 22, npm dependencies and required pre-commit CLI so Husky can invoke the Gitleaks scan. Follow `docs/husky.md`; do not assume an old standalone hook installation remains the effective hook after Husky setup.

### 14.3 PR and promotion requirements

Use the repository's `create-pr` workflow/skill and relevant current instructions. Include summary (why, what, impact), real Jira reference when applicable, changed files, breaking changes, exact tests/skips, config/secrets/infra changes, risks and optional evidence. The skill defines promotion-specific PR bodies and scope/guardrails. Assign/label only as appropriate to existing repo configuration. Obtain review, required green checks, and confirm staging/production promotion policy; do not bypass checks or directly push protected branches. Branch protection and GitHub permissions must be verified on the live service.

### 14.4 Code and AI-assisted standards

- Respect repository conventions; use Laravel validation, policies, transactions and feature services where justified.
- Keep scope small, secure and maintainable; document material architectural decisions via ADRs.
- AI assistants inspect actual current files, relevant docs and actual ticket before proposing changes; distinguish planned and implemented.
- Ask for clarification of material business ambiguity and approval before substantial/destructive or production changes.
- Never expose secrets, invent test results, fabricate ticket keys, silently change policy or claim unverified completion.
- Preserve existing automation rather than recreate it; comply with relevant repository skill rules and human review.

### 14.5 Definition of Done

- [ ] Acceptance criteria satisfied.
- [ ] Implementation and documentation follow project standards.
- [ ] Relevant tests pass; any legitimate skipped checks reported.
- [ ] Required CI checks pass and code review is complete.
- [ ] Config/secret requirements handled securely.
- [ ] Staging deployment and verification completed when applicable under the project's agreed workflow.
- [ ] Evidence provided in Jira where required.

The team's existing repository definition emphasizes staging verification. For foundation tasks without deployable application code, document applicability and obtain review rather than claiming a deployment occurred.

## 15. Development Roadmap

### 15.1 Planning decisions and scheduling

Retain the existing five Sprint 0 phases and organize subsequent MVP features into milestones. Proceed without formal time estimates or fixed dates. Prioritize work by dependency, business value, readiness, availability and risk. Independent tasks may be assigned to different developers in parallel when dependencies permit. Release the complete MVP after staging verification, not partial production releases.

### 15.2 Sprint 0 (existing onboarding structure)

| Phase                                   | Deliverables                                                                                                    |
| --------------------------------------- | --------------------------------------------------------------------------------------------------------------- |
| 1. Environment and prerequisites        | Tools, local setup, secrets, preflight, foundational workflows and configuration                                |
| 2. Local containers and replica set     | Laravel initialization, Docker Compose services, replica-set readiness, APP_KEY, database/indexes and seed data |
| 3. Testing and concurrency verification | Boundary and overlap tests, parallel test harness, isolated Mongo test environment                              |
| 4. Booking-lock spike                   | Compare approaches, collect repeatable evidence, settle technical details and finalize reviewed ADR-008         |
| 5. Contribution workflow and CI/CD      | Ticket/branch/review standards, expand existing CI, staging/production readiness                                |

Exit criteria: working local app/stack, replica-set PRIMARY verified, Infisical injection verified without printing secrets, initial schema and seed data, concurrency harness and validated locking strategy with reviewed ADR-008, relevant tooling and CI quality checks operational. Some phases may proceed in parallel; the spike must be complete before building production booking writes on its result.

### 15.3 MVP milestones

| Milestone                            | Deliverable                                                                                   |
| ------------------------------------ | --------------------------------------------------------------------------------------------- |
| 1. Authentication and access control | Secure operator/admin sessions, roles, MFA and account provisioning                           |
| 2. Space management                  | Public search/listings, space configuration, images, hours, rates, availability foundation    |
| 3. Booking management                | Guest verification, hourly/daily booking, concurrency, lifecycle, expiration and verification |
| 4. Operator management               | Calendar, booking management, customer history and manual payments                            |
| 5. Dashboard and reporting           | Current booking summaries, approvals, revenue and utilization                                 |
| 6. QA and MVP release                | Integrated tests, security, staging acceptance, production approval                           |

```mermaid
flowchart TD
  A[Sprint 0] --> B[Authentication and access]
  A --> C[Space management]
  B --> D[Booking management]
  C --> D
  D --> E[Operator management]
  D --> F[Customer records]
  E --> G[Manual payment tracking]
  E --> H[Dashboard and reporting]
  G --> H
  F --> I[Final MVP verification]
  H --> I
  I --> S[Staging verification]
  S --> P[Production approval and complete MVP release]
```

Milestones describe dependency targets, not a verified Jira schedule. Review exact ordering and ownership against existing tickets.

### 15.4 Backlog alignment

After repository review/commit of this plan, audit/revise existing Jira tickets and add missing tasks only where necessary. Review testable acceptance criteria, dependency links (including stale KAN references only after confirmed SLK mapping), current status, assignment and priorities. Preserve completed work such as the SLK-16 skeleton. Document SLK-24 here and verify its actual criteria before closing. Confirm SLK-20 indexing/seed dependencies on agreed booking policies. Do not invent new ticket numbers or claim live Jira changes.

### 15.5 Release readiness

- [ ] All approved MVP functionality and acceptance criteria complete.
- [ ] Critical booking/concurrency tests, security and release quality checks pass.
- [ ] No release-blocking risk under Section 16.
- [ ] Production secrets, infrastructure, monitoring and backup/recovery verified.
- [ ] Complete MVP verified in staging.
- [ ] Production deployment authorized through approved promotion workflow.

## 16. Risk Management and Mitigation

### 16.1 Method

Maintain a lightweight risk section in this plan. Track actionable risks in Jira with owner, mitigation, severity, status and linked ticket/ADR where applicable. Assign ownership by affected component or Jira ticket; coordinate cross-component risks with responsible developers. Review before milestone completion and whenever significant architectural, infrastructure, security, business requirement changes or incidents occur. No fixed weekly review or numerical matrix is required.

| Severity | Meaning                                                          |
| -------- | ---------------------------------------------------------------- |
| Critical | Threatens core reliability, security, or data integrity.         |
| High     | Could cause significant functionality or development disruption. |
| Medium   | May cause delays, maintenance burden or limited disruption.      |
| Low      | Minimal impact, addressable through ordinary maintenance.        |

### 16.2 Risk register baseline

Ratings below are preliminary assessments to be reviewed as work progresses; assign individual owners and actionable links in Jira rather than inventing assignments.

| Category       | Risk                                | Severity | Mitigation                                                           |
| -------------- | ----------------------------------- | -------- | -------------------------------------------------------------------- |
| Technical      | Concurrent double-booking           | Critical | Booking-lock spike, ADR-008, repeated replica-set concurrency tests  |
| Technical      | MongoDB transaction failures        | High     | Replica-set testing, controlled retries and atomic writes            |
| Technical      | Timezone/DST or buffer error        | High     | UTC storage, explicit DST validation, max-buffer boundary tests      |
| Technical      | Incorrect expiration                | High     | Idempotent expiration, expiry-aware availability even if job delayed |
| Technical      | Redis interruption                  | High     | Monitor service availability and define recovery                     |
| Technical      | Dependency compatibility            | Medium   | Lockfiles, controlled upgrades, CI                                   |
| Technical      | Performance degradation             | Medium   | Indexes, pagination, query plans, performance tests                  |
| Security       | Secret exposure                     | Critical | Infisical, Gitleaks, least privilege, revoke/rotate                  |
| Security       | Unauthorized privileged access      | Critical | Auth, MFA, policies, scoped ownership and tests                      |
| Security       | Unauthorized guest detail access    | High     | Scoped verified email links, short expiry                            |
| Security       | Fraudulent booking attempts         | High     | Throttling, verification, pending limits, adaptive challenges        |
| Security       | Vulnerable dependencies             | High     | Audit and controlled updates                                         |
| Security       | Malicious uploads                   | High     | Validation, size/type/content and access controls                    |
| Infrastructure | Database data loss or corruption    | Critical | Daily backups, 14-day retention, restore verification                |
| Infrastructure | Production deployment failure       | High     | Staging verification, promotion gates, rollback plan                 |
| Infrastructure | Worker failure                      | High     | Failed-job visibility, safe retries, recovery                        |
| Infrastructure | Incorrect environment configuration | High     | Configuration contract, preflight, isolated secrets                  |
| Infrastructure | Third-party outages                 | Medium   | Failure handling, monitoring and recovery                            |
| Infrastructure | Cost increases                      | Medium   | Resource and expense monitoring                                      |
| Project        | Inconsistent documentation          | High     | Align project plan, README, onboarding and ADRs                      |
| Project        | Incorrect task dependencies         | High     | Audit Jira before implementation                                     |
| Project        | Scope expansion                     | Medium   | Enforce MVP scope, review additions                                  |
| Project        | Conflicting parallel work           | Medium   | Explicit ownership and dependency coordination                       |
| Project        | Limited developer availability      | Medium   | Reprioritize readiness and capacity                                  |
| Project        | Incorrect AI-generated changes      | High     | Human review, tests, repository standards                            |

### 16.3 Risk management workflow

Identify risk → classify severity → document in plan → associate/create Jira ticket if action is required → assign ownership → implement and verify mitigation → monitor and reassess.

### 16.4 Production risk acceptance

| Severity | Release policy                                                          |
| -------- | ----------------------------------------------------------------------- |
| Critical | Release blocked until resolved.                                         |
| High     | Unresolved risk requires explicit authorized acceptance before release. |
| Medium   | May be accepted when documented and appropriately managed.              |
| Low      | May be addressed through routine maintenance.                           |

Record the reason and consequences, existing mitigations, owner, authorized decision-maker's explicit approval and follow-up action for any accepted unresolved high risk. Risk acceptance cannot bypass mandatory tests, security requirements, branch gates or other release conditions.

## Appendix A — Deferred Decisions and Follow-up Work

### A.1 Decisions still pending

| Decision                                                                                      | When resolved / dependency                                                                                  |
| --------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------- |
| Final concurrency serialization/locking method, backoff and retry tuning                      | Booking-lock spike and reviewed ADR-008                                                                     |
| Effective-window query/index design, blocked-period edge behavior and schedule representation | Database implementation and spike; preserve approved business rules                                         |
| Laravel MongoDB integration package version                                                   | Application initialization and compatibility checks                                                         |
| Exact pending limits and identity matching; verification token implementation                 | Security implementation                                                                                     |
| Customer retention/anonymization schedule                                                     | Privacy requirement review before launch                                                                    |
| S3-compatible image storage and transactional email providers                                 | Infrastructure evaluation                                                                                   |
| Calendar library and browser testing tool                                                     | Frontend and testing implementation                                                                         |
| Deployment mapping, required checks, branch protection, approval controls                     | Live GitHub/Render setup review                                                                             |
| Payment status details, currency/rounding and report computation conventions                  | Feature acceptance criteria review                                                                          |
| Jira estimates                                                                                | No formal task duration estimates or fixed milestone deadlines; dependencies and readiness guide scheduling |

### A.2 Repository alignment follow-up (not changes made by this document)

- Incorporate SLK-24 business policy answers here; review against actual Jira acceptance criteria, and update stale questions/examples in `ONBOARDING.md` as applicable.
- Replace additive effective-window pseudocode with validated maximum-buffer behavior when finalizing ADR-008.
- Correct README and onboarding deployment wording from direct dev-to-main / dev-as-staging assumptions to actual dev → staging → main promotion and verified Render mapping.
- Align onboarding commit examples, README/SETUP hook setup and preflight tooling requirements with Husky/Commitlint and Node 22; check Node version validation and documented pre-commit use.
- Clarify skipped vs. configured vs. future checks and staging promotion coverage; retain the SLK-16 skeleton and extend when prerequisites exist.
- Confirm actual Jira administrative variable needs, access and provisioning; do not commit real values.
- Reconcile project documentation status indicators and full source references after this plan is reviewed/committed.
- Audit and revise existing Jira tickets, carefully confirm stale KAN-to-SLK references, assign follow-up work, and do not mark tickets done without evidence.

## Appendix B — Repository Baseline and References

This plan was prepared against the latest supplied development snapshot, `slotlock-dev (1).zip`, compared with the prior `slotlock-dev(2).zip` archive and approved project planning discussions. The earlier SlotLock Project Blueprint was a working source, superseded where later approved decisions differ.

| Referenced path                                                            | Role                                                                                  |
| -------------------------------------------------------------------------- | ------------------------------------------------------------------------------------- |
| `README.md`                                                                | Product scope, stack, secret policy, contribution baseline                            |
| `ONBOARDING.md`                                                            | Sprint 0 phases, booking spike, transaction sketches, setup and contribution guidance |
| `SETUP.md`                                                                 | Developer tool installation                                                           |
| `docs/configuration.md`                                                    | Required Compose variables and secret-source contract                                 |
| `docs/local-setup.md`                                                      | Local-only fallback configuration                                                     |
| `docs/husky.md`                                                            | Hook tooling, conventions and troubleshooting                                         |
| `.github/workflows/ci.yml`                                                 | Initial CI checks and skipped-check reporting                                         |
| `.github/workflows/secrets.yml`                                            | Gitleaks scanning                                                                     |
| `.github/workflows/pr-base-check.yml`                                      | PR promotion enforcement                                                              |
| `.github/workflows/pr-promotion-meta.yml`                                  | PR assignment and labeling                                                            |
| `.husky/`, `commitlint.config.js`, `package.json`                          | Hook implementation and tooling                                                       |
| `scripts/preflight.sh`                                                     | Local preflight checks                                                                |
| `.agents/skills/create-pr/SKILL.md`, `.agents/skills/auto-commit/SKILL.md` | Repository workflow assistance                                                        |
| `docs/superpowers/plans/`                                                  | Development-tooling implementation plans                                              |
| ADR-008 (planned)                                                          | Final locking strategy and evidence                                                   |

**Observed baseline:** project documentation, environment template, preflight, Gitleaks, CI skeleton, Husky/Commitlint and PR promotion tooling exist. The supplied archive does not contain an initialized Laravel application, application asset implementation, Docker Compose stack, application database migrations/seeders, booking concurrency implementation/test suite, deployment manifests or ADR-008. Configured workflows do not establish live branch protection, deployment, service health or passed application checks.

**Change control:** This file documents the approved plan and known outstanding work. No implementation completion, GitHub commit, Jira edit or production deployment is implied by creating the document. Keep the plan current through reviewed repository changes and update the ADR where architectural decisions are finalized.
