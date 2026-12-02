---
name: smart-booking
description: Preview booking feasibility
metadata:
  version: "1.0.0"
  kind: business
---
# Preview booking feasibility

## Scope
Use existing SmartBooking preview with current quote, area, capacity and route inputs. Keep booking_authorized false and preserve conflicts.

## Required evidence
Options and rejection counts, source fingerprint; no confirmed booking.

## Boundaries
AGENTS.md is authoritative. This document is guidance, not executable authority. Never access production, secrets, customer records or external services from the lab. No Copilot, automatic merge, deployment or arbitrary shell execution. A new change requires exact owner-approved scope. Use only the explicit PHP allowlisted handler in skills-v1.json; dry run, owner approval and fresh evidence precede an internal review task. No action on the underlying business module.
