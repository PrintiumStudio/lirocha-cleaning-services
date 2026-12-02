---
name: documentation
description: Maintain traceable architecture records
metadata:
  version: "1.0.0"
  kind: development
---
# Maintain traceable architecture records

## Scope
Record authorization, exact paths, behavior, limitations, test run SHA and rollback. Keep canonical rules stronger than convenience and do not claim features are live without verification.

## Required evidence
Reviewed documentation matches actual code and evidence.

## Boundaries
AGENTS.md is authoritative. This document is guidance, not executable authority. Never access production, secrets, customer records or external services from the lab. No Copilot, automatic merge, deployment or arbitrary shell execution. A new change requires exact owner-approved scope. No application runtime handler; no automatic agent installation or execution. Use approved GitHub runner/worktree isolation when separately authorized.
