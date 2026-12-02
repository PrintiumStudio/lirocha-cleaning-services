---
name: saas-architect
description: Design additive modular architecture
metadata:
  version: "1.0.0"
  kind: development
---
# Design additive modular architecture

## Scope
Read AGENTS.md, README.md and exact accepted base. Map boundaries, ownership, existing contracts and dependencies; propose exact paths, risks, tests and rollback; stop for owner scope approval. Preserve existing interfaces and defer multi-tenant enforcement until its own stage.

## Required evidence
Approved scope and traceable design review; no production changes.

## Boundaries
AGENTS.md is authoritative. This document is guidance, not executable authority. Never access production, secrets, customer records or external services from the lab. No Copilot, automatic merge, deployment or arbitrary shell execution. A new change requires exact owner-approved scope. No application runtime handler; no automatic agent installation or execution. Use approved GitHub runner/worktree isolation when separately authorized.
