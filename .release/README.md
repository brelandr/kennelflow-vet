# KennelFlow Vet — release artifacts

Build compiled admin assets before deploy:

```bash
cd /path/to/kennelflow-vet
npm ci
npm run build
./create-plugin-zip.sh
./deploy-to-wordpress-org.sh --commit
```

See `PUSH.md` for GitHub steps.
