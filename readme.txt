=== KennelFlow Vet ===
Contributors: brelandr
Tags: pets, veterinary, clinic, bookings
Requires at least: 6.2
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Veterinary foundation: patients, rooms, locations, and bookings with availability checks and REST API. Requires KennelFlow Core.

== Description ==

KennelFlow Vet provides clinical scheduling and record-keeping building blocks that integrate with KennelFlow shared pets and locations. Install **KennelFlow Core** first, then activate this add-on.

Primary development and listings use the WordPress.org profile **[@brelandr](https://profiles.wordpress.org/brelandr/).** Optional commercial services are available via **LandTech Web Designs**.

**Readable source vs. bundled JS/CSS:** The files WordPress loads from **assets/dist/** are built production bundles (minified/generated). Human-readable editable sources are in **assets/src/** (TypeScript/React and CSS entry files). Canonical public directories: browse **https://plugins.trac.wordpress.org/browser/kennelflow-vet/trunk/** — Subversion checkout **https://plugins.svn.wordpress.org/kennelflow-vet/trunk/**. From a full checkout at the plugin root, run **npm ci** then **npm run build** to regenerate **assets/dist/** after changing sources. **assets/src/README.txt** maps each dist file to its source tree; Developer notes repeat build steps and list bundled third-party libraries (React, FullCalendar, etc.).

== Installation ==

1. Install and activate **KennelFlow Core** from WordPress.org.
2. Install KennelFlow Vet (upload zip or install from the Plugins screen). The folder name should match the plugin slug `/wp-content/plugins/kennelflow-vet/`.
3. Activate KennelFlow Vet from the Plugins screen.
4. Configure rooms, locations, and roles for your clinic.

== Frequently Asked Questions ==

= Does this require another KennelFlow plugin besides Core? =

KennelFlow Vet requires KennelFlow Core. Other KennelFlow add-ons are optional.

= Does this send data to external services? =

Clinical and booking data stay on your WordPress site unless other plugins or custom code send it elsewhere (for example SMTP email). This plugin does not connect to third-party AI, DICOM hosting, or external lab APIs by default.

= Where is the non-minified JavaScript and CSS source? =

Human-readable sources live under **assets/src/** alongside **assets/src/README.txt** (dist-to-entry mapping). The same trees ship in every WordPress.org release alongside **assets/dist/**. Browse or fork from the plugin **SVN trunk** at **https://plugins.trac.wordpress.org/browser/kennelflow-vet/trunk/** or check out **https://plugins.svn.wordpress.org/kennelflow-vet/trunk/**. Run **npm ci** then **npm run build** from the plugin root after edits; see Developer notes for tool versions and bundled dependencies.

== Developer notes ==

= Frontend bundles (readable source and rebuild) =

**Public source repository:** browse the WordPress.org plugin Subversion **trunk** at https://plugins.trac.wordpress.org/browser/kennelflow-vet/trunk/ — Subversion checkout URL: https://plugins.svn.wordpress.org/kennelflow-vet/trunk/

**WordPress.org release package:** each **trunk** or **tag** revision shipped to WordPress.org should include **assets/src/**, **package.json**, **package-lock.json**, **tsconfig.json**, and **scripts/build-assets.mjs** alongside **assets/dist/** so shipped bundles remain reproducible from readable sources.

**Maintainer zip builds:** From a git checkout you can run **scripts/build-wordpress-org-zip.sh** locally; it stages **release/** and verifies the archive contains everything above. Shell scripts must not ship in the public plugin download (WordPress.org plugin checks), so that **.sh** file stays repo-only—you still use it yourself before SVN upload.

**assets/dist/** contains the production JavaScript and CSS files enqueued by WordPress. Those files are **not** edited by hand; they are **built from** the TypeScript/React/CSS sources in **assets/src/** via esbuild (`scripts/build-assets.mjs`). Entry points produce booking-wizard, facility-settings, and admin-calendar bundles plus their stylesheets.

Shipped readable sources map to enqueued files as follows (see **assets/src/README.txt**):

* **assets/dist/booking-wizard.js** / **booking-wizard.css** — TypeScript/React in **assets/src/booking-wizard/** (entry **main.tsx**), plus **booking-wizard.css**
* **assets/dist/admin-calendar.js** / **admin-calendar.css** — **assets/src/admin-calendar/** (**main.tsx**), plus **admin-calendar.css**
* **assets/dist/facility-settings.js** / **facility-settings.css** — **assets/src/facility-settings/** (**main.tsx**), plus **facility-settings.css**

To regenerate **assets/dist/** after changing sources, use a current LTS Node.js version from the plugin root (where package.json lives):

1. npm ci
2. npm run build

Use `npm run watch` during development for incremental rebuilds.

Dependency versions are pinned in **package.json** and **package-lock.json**.

= Third-party libraries included in the bundled JS/CSS =

The compiled assets vendor these runtime libraries into the distributed files (same major versions as in package.json):

* React and React DOM — https://react.dev/
* FullCalendar (core, React adapter, daygrid, timegrid, list, interaction) — https://fullcalendar.io/

Build-only tools used on a developer machine (not shipped as runtime inside the plugin bundles) include esbuild and TypeScript.

== Privacy ==

The plugin stores clinical and booking data in your WordPress database and media library per your configuration. Review your site privacy policy and any other active plugins for how data is shared.

== Changelog ==

= 0.1.0 =
* Initial release on WordPress.org.

== Developer Resources ==

The uncompiled source code, along with build tools and instructions for this plugin, is publicly available for review, study, and contribution on GitHub: https://github.com/brelandr/kennelflow-vet. Developers can clone the repository and use npm install followed by npm run build to compile the assets.
