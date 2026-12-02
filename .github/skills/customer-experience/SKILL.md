---
name: customer-experience
description: Review customer request page
metadata:
  version: "1.0.0"
  kind: business
---
# Review customer request page

## Scope
Use existing owner customer portal requests endpoint with bounded page. Return kind counts and page completeness; never store labels, names or request contents.

## Required evidence
Review bounded page only, not a business-wide count; no outbound message.

## Boundaries
AGENTS.md is authoritative. This document is guidance, not executable authority. Never access production, secrets, customer records or external services from the lab. No Copilot, automatic merge, deployment or arbitrary shell execution. A new change requires exact owner-approved scope. Use only the explicit PHP allowlisted handler in skills-v1.json; dry run, owner approval and fresh evidence precede an internal review task. No action on the underlying business module.
