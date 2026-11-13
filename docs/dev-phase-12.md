# Фаза 12 — Production deployment

> Источник: [`TZ_DEVELOPER.md`](../TZ_DEVELOPER.md), раздел 2 (ФАЗА 12). Это выжимка фазы; при расхождении прав мастер-документ.
> Роль-владелец и связь с AI-фазами — в [`docs/README.md`](README.md).

### ФАЗА 12. Production deployment

- [ ] Multi-stage Docker-образ (без dev-зависимостей, PHP 8.3+, с медиа-бинарниками)
- [ ] Nginx: gzip/brotli, WebSocket-proxy, кэш статики
- [ ] Supervisor: Horizon + Reverb + queue workers
- [ ] **Backup PostgreSQL:** `pg_dump` ежедневно + WAL-архивация (или managed PG с авто-бэкапами)
- [ ] Backup `storage/app/media` — rsync / rclone
- [ ] `docs/deploy.md` + runbook инцидентов
- [ ] Sentry + health-check + алерты
- [ ] SSL: Let's Encrypt (certbot) или Traefik auto-TLS

**Приёмка фазы 12:** staging идентичен prod, деплой из CI одной командой, откат — по тегу.

---
