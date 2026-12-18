# Livestream spam moderation

Laravel web app with a FastAPI moderation-service contract and space for an
external integration demo. See [the shared contract](docs/CONTRACT.md) and
[web app setup guide](apps/web-php/README.md).

## Monorepo layout

- `apps/web-php/` — Laravel 12 web/core platform.
- `apps/ai-service/` — FastAPI contract placeholder (AI implementation is a
  separate workstream).
- `apps/external-demo/` — reserved for the external API demonstration.
- `infra/db/` — PostgreSQL reference schema.
- `datasets/` — reserved for moderation datasets.
- `docs/` — contracts and cross-team documentation.
