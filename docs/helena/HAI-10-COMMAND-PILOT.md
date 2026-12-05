# HAI-10 · Administrative read pilot

Approved seven-file scope. Base commit aec6b74134034d0a656abd330f9de11abeaae2a9. The pilot runs from local PHP with synthetic fixtures and the HAI-09 briefing and source validity contracts. It displays executive metrics, coverage, sources, capture and validity timestamps, and alerts in English, Brazilian Portuguese and Spanish.

The model binds a trusted fixture actor to the exact tenant, owner and role. The local preview supplies its own synthetic actor and accepts only a locale from the browser. Launch it on a developer machine with `php -S 127.0.0.1:8100 -t helena/command-pilot/lab` and open `http://127.0.0.1:8100`. The preview has no connection to real data, authentication, a database, or the write-capable command router. Current fixture status is calculated at read time. Historical metrics retain their source status. The gate checks scope, PHP syntax, role and fixture isolation, freshness boundaries, localized rendering, HTML escaping, and the existing HAI-09 integration laboratory.

## Approved paths

- `.github/workflows/helena-command-pilot-quality-gate.yml`
- `docs/helena/HAI-10-COMMAND-PILOT.md`
- `helena/command-pilot/lab/index.php`
- `helena/command-pilot/lab/pilot.css`
- `helena/command-pilot/src/ReadModel.php`
- `helena/command-pilot/tests/pilot-render.php`
- `helena/command-pilot/tests/read-model.php`

For rollback, abandon the isolated branch and stop the local preview. The lab owns its disposable test resources. A stage pass requires the dedicated pilot and existing general gates for the same commit. Preserve HAI-09 and the work of other agents. Public repository changes require the stage-specific owner authorization.
