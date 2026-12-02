---
name: github-debugger
description: Diagnose exact GitHub workflow failure
metadata:
  version: "1.0.0"
  kind: development
---
# Diagnose exact GitHub workflow failure

## Scope
Identify exact branch HEAD and run SHA; inspect failed job and real logs; identify root cause rather than retry blindly. Fix only approved paths, preserve assertions, run fresh CI and verify all required jobs.

## Required evidence
Failed step, causal evidence, atomic correction and exact successful run.

## Boundaries
AGENTS.md is authoritative. This document is guidance, not executable authority. Never access production, secrets, customer records or external services from the lab. No Copilot, automatic merge, deployment or arbitrary shell execution. A new change requires exact owner-approved scope. No application runtime handler; no automatic agent installation or execution. Use approved GitHub runner/worktree isolation when separately authorized.
