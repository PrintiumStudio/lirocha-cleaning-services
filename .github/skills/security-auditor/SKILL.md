---
name: security-auditor
description: Review trust boundaries
metadata:
  version: "1.0.0"
  kind: development
---
# Review trust boundaries

## Scope
Review access, input allowlists, bounded JSON, credentials, CSRF, no-store, log minimization and injection. Use synthetic data; inspect actual controls, do not bypass or weaken tests.

## Required evidence
Traceable denial tests and findings; approval before remediation.

## Boundaries
AGENTS.md is authoritative. This document is guidance, not executable authority. Never access production, secrets, customer records or external services from the lab. No Copilot, automatic merge, deployment or arbitrary shell execution. A new change requires exact owner-approved scope. No application runtime handler; no automatic agent installation or execution. Use approved GitHub runner/worktree isolation when separately authorized.
