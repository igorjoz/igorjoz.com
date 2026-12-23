# igorjozefowicz

## Local development

Start the local environment with:

```bash
docker compose up --build
```

The application is available at <http://localhost:8080>. Vite runs at
<http://localhost:5174> and automatically reloads React and CSS changes. PHP
source files are mounted into the application container and are available
without rebuilding the image.

After the first build, use `docker compose up` for normal development. Run
`docker compose up --build` again only after changing Docker dependencies or
the Dockerfile.

## VPS deployment

Production runs on the VPS. DNS for igorjoz.com is hosted by Hostinger
(nameservers ns1/ns2.dns-parking.com; the registrar is Porkbun, whose own DNS
records are not used): `@` has A 178.32.39.182 and AAAA
2001:41d0:305:2100::1:aca1, `www` is a CNAME to igorjoz.com, and the MX, SPF,
DKIM and Google verification records belong to Titan mail. The former Hostinger
deployment workflow was removed after the cutover on 2026-12-23.

The VPS workflow calls ci.yml on main. Branch pushes and pull requests run CI
without VPS access. CI runs PHP, JavaScript and deployment tests, builds the
tracked source with Docker and runs Playwright against that image. After CI,
Actions publishes the same image to GHCR as sha-<commit> and deploys by digest.
A manual run of deploy-vps.yml on main retries the pipeline.

### Host setup

The root-owned /opt/igorjoz contains compose.prod.yaml, a private .env
(mode 600, APP_KEY only), history and the deployment scripts. Refresh the
host files explicitly after reviewing infrastructure changes:

```bash
sudo install -m 644 compose.prod.yaml /opt/igorjoz/
sudo install -m 755 scripts/{deploy-vps,receive-vps,ssh-vps,cleanup-releases,healthcheck}.sh /opt/igorjoz/
```

Never run a blanket Compose up on the live project. The switch script
selects one service at a time. Blue uses 192.168.48.2 and green 192.168.48.3
on an internal network. Only the gateway 192.168.48.1 is trusted for proxy
headers. Both slots share file sessions. Assets are bundled. There is no
persistent database, upload volume or outbound SMTP.

GitHub environment vps is restricted to main. It holds VPS_HOST, VPS_PORT,
VPS_USER, VPS_KNOWN_HOSTS and VPS_SSH_KEY. The igorjoz-deploy account uses a
root-managed authorized_keys entry with restrict,command="/opt/igorjoz/ssh-vps.sh"
and docker/igorjoz-deploy.sudoers. It has no Docker group membership.
A short-lived job token with packages read access travels over SSH stdin.
GHCR must allow the repository to publish, read and manage its own package.

### Switching and recovery

Caddy imports /etc/caddy/igorjoz.caddy once. It serves both names publicly
from the docker/igorjoz.caddy template; Caddy obtains and renews the Let's
Encrypt certificates automatically. Deployments only rewrite its
reverse_proxy address. When editing it by hand, preserve the active
reverse_proxy address, take /opt/igorjoz/deploy.lock, validate the complete
Caddyfile and then reload. Avoid changing Caddy mid-deploy.

docker/igorjoz-preview.caddy is the loopback preview on port 18443 for a new
host before DNS points to it; healthcheck.sh proxy detects it automatically.
A certificate cannot be issued before DNS points to the host, and the preview
and public blocks cannot coexist for the same names, so activate the public
template only once authoritative DNS answers with the VPS addresses.

```bash
sudo /opt/igorjoz/healthcheck.sh proxy
sudo cat /opt/igorjoz/history
grep reverse_proxy /etc/caddy/igorjoz.caddy
docker compose -f compose.prod.yaml ps -a
```

A failed candidate leaves the existing slot active. If proxy checks fail,
the script restores the previous Caddy configuration. For later regressions,
run rollback-vps.yml on main or use the following on the host:

```bash
sudo /opt/igorjoz/deploy-vps.sh rollback
```

History lists the current release first, followed by up to two previous
local releases. The initial local version is named bootstrap. Rollback
swaps the first two entries after successful checks. GHCR retention covers
the ten newest versions with a single commit tag. Local cleanup targets only
igorjoz-release tags. A deployment needs at least 3 GiB free before pulling.
If recovery fails, inspect both running slots and restore the known-good
upstream before retrying. DNS is independent of VPS rollback.

## Portfolio and content

The bilingual portfolio is available at `/pl` and `/en`; `/` permanently redirects
to `/pl`. Each language includes services, projects, about, articles and contact.
The sitemap is served at `/sitemap.xml`. Legacy portfolio URLs redirect to the
Polish equivalents; teaching material URLs are preserved.

Page content lives in `resources/content/{pl,en}.json`. Articles are Markdown
files with a JSON metadata line followed by `---`. Both language versions must
have `status: published` to become public. See [the content roadmap](docs/content-roadmap.md)
for the editorial schedule, fact verification notes and LinkedIn drafts.

The offer addresses growing SMEs, especially B2B trade, distribution and services.
The home page opens with a concrete integration benefit, followed by Vento and
Forcen, three workflow problems and service choices, collaboration, process,
biography, a compact LarynxAI introduction, articles and direct contact.
All three projects remain in the project catalogue.
The two existing service URLs are preserved: applications and system integrations
share `custom-applications` (automation links to `#automation-details`), while
practical AI uses `ai-integrations`. Detail pages have distinct content and no
"read more" links back to themselves.

Locale data groups workflow problem and collaboration cards under `business`, service
entry points under `offerings`, detailed service sections under `services[].details`
and page SEO overrides under `meta`. `metaTitle` in the Inertia props allows a
search title distinct from the visible H1. Both React and Blade consume the same
controller-built sections, including cards and contact prompts. See
[the positioning notes](docs/sme-positioning.md) for editorial decisions.

The Laravel view renders readable initial HTML and metadata; React mounts the
same page data once JavaScript loads. No separate Node SSR service is required.

Published article metadata includes a manually maintained `publishedAt`
(`YYYY-MM-DD`) and optional `updatedAt` (the same date or later). Drafts do not
require dates. `ArticleMetadata` validates and localises dates centrally; lists
sort by publication date descending, then slug ascending. Dates appear on home,
the article index and detail pages. `presentation.article` carries detail metadata
and the `BlogPosting` schema; `articleHtml` remains unchanged. Both renderers use
the same date values, and Inertia replaces or removes the article schema on visits.
See the content roadmap for publication and update-date rules.

Verification in the local Docker environment:

```bash
docker compose exec app composer install
docker compose exec app php artisan test
docker compose exec vite npm test -- --run
docker compose exec vite npm run build
```

## Portfolio appearance

The active PL/EN portfolio uses `Pages/Site.jsx`; `Pages/Home/Index.jsx` is the
legacy portfolio. The controller supplies section kinds and project presentation
metadata to both React and the server-rendered Blade view. Update both renderers
when changing page structure. Interface translations live under `ui.studio` in
the existing locale JSON files.

Internal portfolio links use the shared `SiteLink` component and Inertia. The
persistent `SiteLayout` keeps the header, footer and animated background mounted
across visits. The header scrolls with the document and includes the small IJ
mark beside the name. Article HTML delegates portfolio link clicks locally to the same
router. Hash links, external URLs, downloads and teaching pages remain native.
Normal visits focus the main content; Inertia handles history and scroll restore.
The Blade renderer still serves the initial page and the no-JavaScript fallback.

Inter and Space Grotesk are bundled locally, including Polish glyphs. The hero
links to the featured projects and direct contact. The featured projects have
descriptive headlines, with a captioned public storefront screenshot for Vento.
Pink, cyan and violet background glows and two
spotlight beams move slowly using CSS transforms; reduced motion freezes them.
The artistic portrait appears only with the biography on the home and about pages. Its
responsive WebP variants preserve transparency; CSS fades the lower edge.
The original `igor-portrait.png` is preserved as the source asset.

The active site's type scale is defined by `--text-body` (18 px desktop / 16 px
mobile), `--text-control` (16 px) and `--text-meta` (14 px). The hero description
uses 20 px desktop / 18 px mobile; articles use 19 px desktop / 18 px mobile.
The global rem conversion remains unchanged. Navigation collapses at 1100 px.

Run the browser readability regression tests against the running local app:

```bash
docker compose exec vite npx playwright install --with-deps chromium
docker compose exec vite npm run test:browser
```

These check PL/EN at 360–1920 px, minimum computed font sizes, desktop hero
buttons, portrait placement and image loading, mobile navigation, reflow and the
server-rendered page without JavaScript.
The navigation suite also checks that the document and animated shell survive
visits, history restores scrolling, metadata and locale update, and modified
clicks keep native behavior. Set `PORTFOLIO_BASE_URL` to test another server.
