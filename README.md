# Li Rocha Cleaning Services — Official Website

**Website:** https://lirochacleaningservices.com  
**Company:** Li Rocha Cleaning Services  
**Market:** Residential and commercial cleaning in southern New Hampshire, USA  
**Phone:** (603) 406-3799  
**WhatsApp:** [+1 (603) 406-3068](https://wa.me/16034063068) (owner-confirmed number; site integration pending)  
**Email:** contact@lirochacleaningservices.com

## Project purpose
A responsive, accessible, professional American-English website that describes the company’s cleaning services and receives requests for free quotes.

**Before developing:** read [AGENTS.md](AGENTS.md), which defines canonical rules for AI agents, Codex, SentinelX, contributors and deployment.

## Identity and service areas
The original customer-approved logo and navy-blue, green and white brand colors must be preserved. Serving Manchester, Bedford, Goffstown, Hooksett, Auburn, Derry, Nashua and Salem, New Hampshire.

The observed website lists Residential Cleaning, Deep Cleaning, Move In / Move Out Cleaning and Commercial Cleaning. Verify any additional service or claim before publishing. Business insurance is pending and must not be advertised as active.

## Known production architecture (reported; must verify)
```text
Hostinger VPS, Ubuntu Linux
└── Nginx with Let's Encrypt HTTPS
    ├── /var/www/lirocha/index.html   (responsive site)
    ├── /var/www/lirocha/logo.jpg     (approved branding)
    └── /var/www/lirocha/send-quote.php
        └── PHP-FPM 8.5
            └── PHPMailer in /opt/lirocha-mail/vendor/
                └── SMTP settings at /opt/lirocha-mail/smtp.php (PRIVATE)

Separate production project: /var/www/fernando/ (OUT OF SCOPE)
```
The current runtime code has not yet been imported or audited into this repository. These paths reflect previous configuration work and must not be used as authority to overwrite production.

## Quote request workflow
1. Customer submits the web form (name, phone, email, city, cleaning service, details).
2. Browser JavaScript sends POST data to `/send-quote.php` (mapping details to message).
3. PHP validates basic input and PHPMailer uses authenticated SMTP to send a request to the business email.
4. The visitor receives a success response only if sending is acknowledged; otherwise a friendly failure message.

A basic request-rate limit has reportedly been configured, but full anti-spam, privacy, logging and delivery robustness still need testing and hardening.

## Reported versus planned
**Previously reported as working:** live HTTPS site, professional email account, SMTP submission, on-site free-quote form. Those outcomes were confirmed conversationally; this GitHub repository is not yet an audited production baseline.

**Planned, not yet implemented or verified:** customer acknowledgment email, more advanced anti-spam, local SEO, Google Search Console, Google Business Profile, WhatsApp, authentic reviews, administrative quote dashboard, scheduling and encrypted off-site backups.

## Owner approval and protected systems
All implementations and alterations require explicit, prior, scope-specific owner approval, including code and staging changes. Production deployment requires separate approval. Critical or already configured and functioning components are frozen by default; prefer additive isolated work. Never alter a protected component without a separately authorized exact exception; never touch fernando. Follow the mandatory gate in AGENTS.md section 0. Roadmap entries do not constitute authorization.

## Development process
Keep the repository private. Work in branches and pull requests; verify tests, responsive behavior, privacy and security before changes. Require human approval for production deployment. Do not commit passwords, SMTP credentials, customer data, `vendor/`, backups or private material.

## First next steps
1. Connect SentinelX to the correct VPS under limited permissions and safely inspect live configuration, without printing secrets.
2. Import a sanitized copy of the existing website code, excluding credentials and customer data.
3. Set up staging, tests, branch protection, off-server backups and a tested restore procedure.
4. Track individual feature requests as reviewed PRs, without touching `/var/www/fernando/`.

## Frontend v3.0 — approved isolated development, NOT a production release
The owner approved React, TypeScript, Tailwind CSS, Styled Components and Vite in branch feature/frontend-v3 only, with separate production approval required. Current live frontend is legacy HTML/CSS/JS + two-image carousel v2.0, deployed 2026-11-29 using controller v1.1; pinned source 01b1ddeb53f6b1977cec4b5ac2679e055dc9a8be, PR #2 remains unmerged. New source is under frontend-v3/ in draft PR #3 (https://github.com/printium3dusa/lirocha-cleaning-services/pull/3), candidate 4412230c9a164ef34a85401cd8708dbe73cd0800. React components, Tailwind utilities without Preflight, Styled Components design tokens and static prerender/hydration build are implemented in source. Original content, branding, logo, photos, nav anchors and quote POST contract retained in source. Full build and visual/functional equivalence are NOT verified. Five local Node logic tests passed and standalone logic TypeScript check passed; local npm registry DNS blocked dependency install, lockfile, complete build, browser QA and dependency audit. Next: isolated install, lockfile review, typecheck/build and Playwright/visual/SEO/security QA, then separately approved deployment mechanism extension; current controller only accepts three v2 files. No installation on VPS, no changes to live files, permissions, PHP/SMTP, Nginx, other projects or controller. Do not merge or deploy without separate owner approval. Other roadmap features remain separate tasks.
