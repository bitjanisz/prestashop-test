# prestashop-test

Sklep PrestaShop 9.2.1 uruchamiany przez Docker Compose, z podstawowymi produktami-kolorami do łatwego śledzenia identyfikatorów (`id_product` / `reference`).

Nazwy produktów są po polsku. Instalator używa języka `en` (paczki XLF pobierane lokalnie na hoście — kontenery Docker często nie mają egress do CDN i18n).

## Wymagania

- Docker Engine + Docker Compose v2
- `curl` (do pobrania paczek językowych)

## Szybki start

```bash
cp .env.example .env
./scripts/bootstrap.sh
```

Skrypt:
1. pobiera paczki `en-US` / `pl-PL` do `language-packs/`
2. startuje MySQL + PrestaShop
3. instaluje sklep CLI bez produktów demo
4. seeduje kategorię **Kolory** i produkty `COLOR-*`

## Dostęp

| | URL / wartość |
| --- | --- |
| Front office | http://localhost:8080/ |
| Back office | http://localhost:8080/admin-dev/ |
| Admin email | `admin@example.com` |
| Admin hasło | `PrestaShop1!` (zmień w `.env`) |

## Produkty-kolory

Kategoria: **Kolory** (`id_category=3` po czystej instalacji). Seed jest idempotentny (upsert po `reference`).

| id_product (czysta instalacja) | reference | nazwa |
| --- | --- | --- |
| 1 | COLOR-RED | Czerwony |
| 2 | COLOR-BLUE | Niebieski |
| 3 | COLOR-GREEN | Zielony |
| 4 | COLOR-YELLOW | Żółty |
| 5 | COLOR-BLACK | Czarny |
| 6 | COLOR-WHITE | Biały |
| 7 | COLOR-ORANGE | Pomarańczowy |
| 8 | COLOR-PURPLE | Fioletowy |

Po seedzie skrypt wypisuje mapę `id_product → reference → name`.

## Przydatne komendy

```bash
docker compose logs -f prestashop
docker compose exec -T prestashop php /opt/seed/seed-colors.php
docker compose down          # zatrzymaj (dane w wolumenach zostają)
docker compose down -v       # zatrzymaj i skasuj dane (reinstalacja)
./scripts/bootstrap.sh       # ponowny seed / dokończenie instalacji
```

## Uwagi środowiskowe

- `DB_SERVER=host.docker.internal` + opublikowany port MySQL omija blokady ICC na niektórych bridge’ach Dockera (np. w podach Kubernetes). Na typowym Docker Desktop możesz ustawić `DB_SERVER=mysql`.
- Paczki językowe nie są commitowane (`language-packs/*.zip` w `.gitignore`).
- URL sklepu jest zablokowany na `localhost:8080` (`scripts/fix-shop-url.php`). Dzięki temu FO działa przez port-forward Cursor; dynamiczny updater domen Dockera jest wyłączony (powodował pętlę przekierowań).
- Jeśli FO znów zacznie przekierowywać w kółko: `docker compose exec -T prestashop php /opt/seed/fix-shop-url.php localhost:8080`

## Struktura

- `docker-compose.yml` — MySQL 8.4 + PrestaShop 9.2.1
- `.env.example` — szablon konfiguracji
- `scripts/bootstrap.sh` — start + instalacja + seed
- `scripts/fetch-language-packs.sh` — download XLF
- `scripts/seed-colors.php` — kategoria Kolory + produkty COLOR-*
