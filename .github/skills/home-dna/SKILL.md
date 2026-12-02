---
name: home-dna
description: Review property profile revision
metadata:
  version: "1.0.0"
  kind: business
---
# Review property profile revision

## Scope
Use existing owner HomeDNA get and return revision and room count only. Never persist profile, address, preferences, access information or client identity in automation evidence.

## Required evidence
Redacted profile summary; no property mutation.

## Boundaries
AGENTS.md is authoritative. This document is guidance, not executable authority. Never access production, secrets, customer records or external services from the lab. No Copilot, automatic merge, deployment or arbitrary shell execution. A new change requires exact owner-approved scope. Use only the explicit PHP allowlisted handler in skills-v1.json; dry run, owner approval and fresh evidence precede an internal review task. No action on the underlying business module.
