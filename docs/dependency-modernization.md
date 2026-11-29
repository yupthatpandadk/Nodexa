# Nodexa dependency modernization – candidate 1.9

Do not install this branch on production. Main remains 1.8.2 until the exact candidate revision passes CI and is reviewed.

## Compatible upgrade phase
Resolve Composer and Yarn lockfiles within declared version ranges, test both backend suites, typecheck, build, and audit the resolved dependency graph. Save only validated dependency manifests to this candidate branch, never to main. If the audit or tests fail, inspect the workflow log and the generated artifact; do not bypass advisories or freeze a known vulnerable version without review.

## Major migration phases
- Laravel 13: migrate separately, raise PHP minimum and Composer platform to at least 8.3, review framework upgrade guide and every dependency constraint. Test PHP 8.3 and 8.5, real database migrations and queue workers.
- Node: test Node 26 LTS as well as currently supported Node 22; update installer and runtime requirement only after validated.
- React / router: remove react-hot-loader and its react-dom alias, migrate React render and routing APIs, state management, peer dependencies, and browser tests incrementally. Do not mechanically change all version constraints.
- Tailwind: migrate twin.macro/styled-components and CSS configuration with visual regression tests.
- TypeScript, Chart.js, CodeMirror, xterm, ESLint, Jest: separate tested migrations. Keep features, themes and customers' data intact.
- Pterodactyl: v1.15.2 addresses PHP2Shell primarily with updated PHP and disabling PHP-FPM session upload progress. For non-Docker systems, follow the upstream release advisory and distribution security updates, including all PHP packages together. Do not change the upstream version label until all relevant changes have been verified. The PHP-FPM directive is a mitigation, not a replacement for the patched runtime.
- Wings: verify exact installed version and current security release on each node; do not restart live game nodes without a maintenance window.

## Production checks
Inspect actual installed PHP CLI/FPM, Nginx, MariaDB, Redis, Docker, Wings, Composer, OpenSSL and Proxmox versions on the hosts. Take backups and verify a restore before applying upgrades. Never run a blanket distribution upgrade or change runtime versions from the panel updater. CI cannot confirm Stripe, Flax, Wings, SMTP or production compatibility.

References:
- https://github.com/pterodactyl/panel/releases/tag/v1.15.2
- https://github.com/pterodactyl/wings/releases
- https://laravel.com/docs/13.x/upgrade
- https://tailwindcss.com/docs/upgrade-guide
