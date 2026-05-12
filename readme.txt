=== KennelFlow Vet ===
Contributors: landtechwebdesigns, brelandr
Tags: pets, veterinary, clinic, bookings
Requires at least: 6.2
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Veterinary foundation: patients, rooms, locations, and bookings with availability checks and REST API. Requires KennelFlow Core.

== Description ==

KennelFlow Vet provides clinical scheduling and record-keeping building blocks that integrate with KennelFlow shared pets and locations. Use it alongside **Kennel Press** when you need boarding plus clinic workflows on one site.

== Installation ==

1. Install and activate **KennelFlow Core** first.
2. Upload the plugin to `/wp-content/plugins/kennelflow-vet`, or install the zip from the Plugins screen.
3. Activate KennelFlow Vet through the Plugins menu.
4. Configure rooms, locations, and staff roles per your clinic workflow.

== JavaScript source and build (developers) ==

The admin UI bundles under `assets/dist/` are built from the sources in `assets/src/` using Vite. Unminified sources and build configuration are in the public repository:

https://github.com/brelandr/kennelflow-vet

From a checkout of that repository, in the plugin directory run:

1. `npm install`
2. `npm run build`

The `build` script runs `npm run vendor:cornerstone` first (DICOM viewer vendor assets), then builds all Vite entry points. Use Node.js LTS compatible with the `package.json` engines if specified.

== User guide ==

Platform-wide instructions (activation order, KennelFlow Vet vs KennelPress kennels, provider roles, clinic booking → encounter behavior, shortcodes) are in **docs/PLATFORM_GUIDE.md** at the KennelFlow repository root.

== Frequently Asked Questions ==

= Does this require Kennel Press? =

Not always. KennelFlow Vet requires KennelFlow Core. Kennel Press is needed for shared boarding/calendar booking flows when you use those features together.

== Changelog ==

= 0.1.0 =
* Initial release.
* WordPress.org: contributor slug, public source repository link, and JavaScript rebuild notes; require WordPress 6.2+; install SQL uses prepared statements; hub calendar capability defers to KennelFlow Core when loaded; distribution zip includes `assets/src/` with bundles.
