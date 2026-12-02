# Push KennelFlow Vet

## GitHub

```bash
cd /Users/randy/wordpress-plugins/KennelPress/kennelflow-vet
git push -u origin main
git push origin v0.2.13
gh release create v0.2.13 --title "KennelFlow Vet 0.2.13" --notes-file .release/0.2.13.md
```

## WordPress.org

```bash
npm run build
VERSION=0.2.13 ./deploy-to-wordpress-org.sh --commit
```

Security release: staff-only gate for Vet rooms/bookings core REST. Last published notes may lag; this release publishes **0.2.13**.
