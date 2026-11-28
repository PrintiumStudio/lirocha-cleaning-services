# Home hero proposal

Scope: homepage hero only. Approved navy #081d70 and green #087c13; original header logo unchanged. Original decorative vector interior, no external images or claims about insurance. Existing H1 wording and quote/phone destinations preserved. No runtime or backend changes.

Review the standalone preview at `proposals/home-hero-preview.html`. For an isolated copy of the current live frontend (not production), apply `patch --dry-run -p1 < proposals/home-hero.patch` from the copy's root, then apply after checking context. The patch is based on the live index inspected 2026-11-28; main currently has documentation only. Keep existing logo.jpg and backend intact.

Checks completed: source anchors found; exact equality of all content from Services through end of document, including quote form and JavaScript; responsive CSS breakpoints at 760 and 420 px; inline SVG has no external dependencies. Visual browser/device tests, staging quote flow and security review remain pending. Before deployment, require approval, a verified off-server backup, and a tested restoration of the original index. No Nginx restart is needed for a static HTML-only change. Rollback: restore the exact prior index.html from the verified backup. Do not touch other projects.
