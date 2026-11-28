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
