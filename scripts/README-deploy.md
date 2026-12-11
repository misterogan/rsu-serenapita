# Auto-deploy

- Cron (`crontab -e` sebagai user `rs-serenapita`): `*/2 * * * * /home/rs-serenapita/rsu-serenapita/scripts/deploy.sh >/dev/null 2>&1`
- Log: `tail -f ~/deploy.log` — cari `DEPLOY FAILED` / `ABORT`.
- Rollback kode: `git reset --hard <commit-lama>` lalu `docker compose up -d --build` (cron akan deploy ulang selama origin/main masih di commit baru — revert & push di origin, atau matikan cron dulu).
- Rollback DB: `gunzip -c ~/backups/db-<tanggal>.sql.gz | docker compose exec -T mysql sh -c 'mysql -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE"'` (7 backup terakhir disimpan).
- Testing deploy v2-1
