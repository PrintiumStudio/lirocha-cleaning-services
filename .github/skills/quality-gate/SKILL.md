---
name: quality-gate
description: Verify mandatory Quality Gate
metadata:
  version: "1.0.0"
  kind: development
---
# Verify mandatory Quality Gate

## Scope
Check all seven inherited jobs on exact current SHA; require real frontend/backend/core/infrastructure/secrets/three-runtime evidence. Reject skipped, cancelled, stale or missing checks. Review security and rollback readiness.

## Required evidence
Exact run, seven success conclusions and test counts; no deployment.

## Boundaries
AGENTS.md is authoritative. This document is guidance, not executable authority. Never access production, secrets, customer records or external services from the lab. No Copilot, automatic merge, deployment or arbitrary shell execution. A new change requires exact owner-approved scope. No application runtime handler; no automatic agent installation or execution. Use approved GitHub runner/worktree isolation when separately authorized.
