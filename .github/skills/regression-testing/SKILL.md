---
name: regression-testing
description: Protect all accepted modules
metadata:
  version: "1.0.0"
  kind: development
---
# Protect all accepted modules

## Scope
Execute real existing tests and new negative/positive cases at exact SHA. Compare legacy table digests and contract behavior; never remove or skip assertions to obtain green CI.

## Required evidence
Mandatory full Quality Gate, browser and restore evidence.

## Boundaries
AGENTS.md is authoritative. This document is guidance, not executable authority. Never access production, secrets, customer records or external services from the lab. No Copilot, automatic merge, deployment or arbitrary shell execution. A new change requires exact owner-approved scope. No application runtime handler; no automatic agent installation or execution. Use approved GitHub runner/worktree isolation when separately authorized.
