# Push KennelFlow Vet

## GitHub

```bash
cd /Users/randy/wordpress-plugins/KennelPress/kennelflow-vet
git push -u origin main
git push origin v0.2.9
gh release create v0.2.9 --title "KennelFlow Vet 0.2.9" --notes-file .release/0.2.9.md
```

## WordPress.org

```bash
npm run build
./deploy-to-wordpress-org.sh --commit
```

Last published on WordPress.org: **0.1.2**. This release publishes **0.2.9**.
