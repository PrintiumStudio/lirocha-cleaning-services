---
name: database-migration
description: Add safe isolated migration
metadata:
  version: "1.0.0"
  kind: development
---
# Add safe isolated migration

## Scope
Use next migration number, immutable old checksums, composite owner scope, least privilege, constraints and transactional migration. Test duplicate application and invalid direct writes in disposable PostgreSQL.

## Required evidence
Idempotent migration, privilege checks and populated restore; no production migration.

## Boundaries
AGENTS.md is authoritative. This document is guidance, not executable authority. Never access production, secrets, customer records or external services from the lab. No Copilot, automatic merge, deployment or arbitrary shell execution. A new change requires exact owner-approved scope. No application runtime handler; no automatic agent installation or execution. Use approved GitHub runner/worktree isolation when separately authorized.
