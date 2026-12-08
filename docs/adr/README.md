# Architecture Decision Records

The source of truth is the shared document "Hamma Shift Backend — Step 2: Architecture Decision Records".
`step-2-architecture-decision-records.md` is its export as of 8 Dec 2026 (8 Approved, 3 Partly approved).

| ADR | Topic | Status (8 Dec 2026) |
| --- | --- | --- |
| 001 | Architecture style and module folder layout | Approved |
| 002 | MySQL 8.4 database design and geo search | Approved |
| 003 | Authentication and token strategy | Approved |
| 004 | Authorization: roles, permissions, policies | Approved |
| 005 | API conventions | Approved |
| 006 | Arabic and English localisation | Approved |
| 007 | Health data protection | Partly approved (retention periods: legal review) |
| 008 | Integrations, queues, domain events | Partly approved (vendors) |
| 009 | Hosting, environments, CI/CD, observability | Partly approved (provider, error tracking, release approvals) |
| 010 | Testing strategy and API documentation | Approved |
| 011 | Laravel, PHP and package versions | Approved |

Rule (ADR-001): any new abstraction layer, package or deviation from these decisions needs a new ADR, approved before implementation.
