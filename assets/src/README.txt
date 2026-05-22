Human-readable JavaScript/CSS bundle sources
============================================

The minified bundles under ../dist/ are built from this folder.

Enqueue target (production)          Source folder / entry
-----------------------------------------------------------
assets/dist/booking-wizard.js        assets/src/booking-wizard/main.tsx
assets/dist/booking-wizard.css       assets/src/booking-wizard/booking-wizard.css

assets/dist/admin-calendar.js         assets/src/admin-calendar/main.tsx
assets/dist/admin-calendar.css        assets/src/admin-calendar/admin-calendar.css

assets/dist/facility-settings.js      assets/src/facility-settings/main.tsx
assets/dist/facility-settings.css     assets/src/facility-settings/facility-settings.css

Rebuild ../dist from the plugin root:

  npm ci
  npm run build

Bundler: scripts/build-assets.mjs (esbuild)
