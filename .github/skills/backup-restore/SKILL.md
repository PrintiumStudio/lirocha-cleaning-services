---
name: backup-restore
description: Validate recoverability
metadata:
  version: "1.0.0"
  kind: development
---
# Validate recoverability

## Scope
Use current lab backup role and approved backup tooling, restore to disposable isolated database, compare populated row digests and constraints. Never expose production backups or secrets.

## Required evidence
Restore evidence and rollback plan, not a production backup claim.

## Boundaries
AGENTS.md is authoritative. This document is guidance, not executable authority. Never access production, secrets, customer records or external services from the lab. No Copilot, automatic merge, deployment or arbitrary shell execution. A new change requires exact owner-approved scope. No application runtime handler; no automatic agent installation or execution. Use approved GitHub runner/worktree isolation when separately authorized.
