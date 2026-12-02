---
name: routing-cache
description: Verify routing inputs
metadata:
  version: "1.0.0"
  kind: development
---
# Verify routing inputs

## Scope
Use existing dated NH/MA snapshot contract, official publisher hashes, exact reviewed artifact, cache age/size checks and actual OSRM graph tests. Do not substitute fake routes or disable required map checks.

## Required evidence
Verified pair, real routing test and cache evidence; fail closed on mismatch.

## Boundaries
AGENTS.md is authoritative. This document is guidance, not executable authority. Never access production, secrets, customer records or external services from the lab. No Copilot, automatic merge, deployment or arbitrary shell execution. A new change requires exact owner-approved scope. No application runtime handler; no automatic agent installation or execution. Use approved GitHub runner/worktree isolation when separately authorized.
