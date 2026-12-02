---
name: smart-quote
description: Preview price and profitability
metadata:
  version: "1.0.0"
  kind: business
---
# Preview price and profitability

## Scope
Use existing SmartQuote calculate endpoint with owner-scoped property and policy revisions, exact input contract and canonical pricing. Return minimized USD-cent and basis-point summary; no quote save or booking.

## Required evidence
Current price, margin and review decision only; requires owner review.

## Boundaries
AGENTS.md is authoritative. This document is guidance, not executable authority. Never access production, secrets, customer records or external services from the lab. No Copilot, automatic merge, deployment or arbitrary shell execution. A new change requires exact owner-approved scope. Use only the explicit PHP allowlisted handler in skills-v1.json; dry run, owner approval and fresh evidence precede an internal review task. No action on the underlying business module.
