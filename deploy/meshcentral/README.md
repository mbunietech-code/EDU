# Remote support (MeshCentral) — MbunieHub

Kitufe cha **Remote support** kwenye Support chat kinaomba udhibiti wa kompyuta ya mteja.
Mteja anafungua link ya mara moja, anasoma masharti na kubonyeza **Allow**. Kila hatua
inarekodiwa kwenye `remote_support_events` na `activity_logs`, na kipindi kinaisha muda
kiotomatiki (default dakika 30). Screen, mouse na keyboard vinaendeshwa na **MeshCentral**.

## Kilichowekwa (2026-12-03)

| Kitu | Thamani |
|---|---|
| Address | `https://remote.mbuniehub.com` |
| Server | VPS `srv2090110` (187.52.115.154), folda `/opt/meshcentral` |
| Version | MeshCentral 1.3.2, image imefungwa kwa digest |
| Port | `127.0.0.1:8087` (MeshCentral) na `127.0.0.1:8088` (token signer); Caddy ya live ndiyo inazifikia |
| DNS | Cloudflare `A remote` → VPS, **DNS only** |
| Device group | `Support` |
| Backup | Kila siku 02:25 UTC → `/opt/meshcentral/backups/daily` (siku 14) |

> **Usiweke nginx wala certbot kwenye VPS hii.** Port 80 ni ya Caddy na 443 ni ya OpenVPN
> (port-share kwenda Caddy 4443). Kuzichukua kunaangusha live classes na VPN.

## Files hapa

- `docker-compose.yml` — nakala ya ile iliyo kwenye VPS.
- `config.example.json` — `data/config.json` bila `sessionKey`.
- `Caddyfile.snippet` — block ya kuongeza kwenye Caddyfile ya VPS.
- `meshcentral-backup.sh` — `/usr/local/sbin/meshcentral-backup`, inaitwa na
  `/etc/cron.d/meshcentral-backup`.
- `signer/` — token signer wa screen ndani ya admin (`signer.cjs`), script ya kutengeneza user
  mwenye mipaka (`setup-support-user.cjs`) na tests (`node signer/signer.test.cjs`).

## Kuweka upya (server mpya)

1. Nakili `docker-compose.yml` kwenda `/opt/meshcentral/`, na `config.example.json` kwenda
   `/opt/meshcentral/data/config.json` ukiweka `sessionKey` mpya (`openssl rand -hex 48`).
   Kama una backup, rudisha `data/` na `files/` badala yake.
2. `docker compose up -d`.
3. Fungua account ya kwanza **kabla** ya kuiweka wazi kwa umma (SSH tunnel kwenye 8087,
   ukiongeza kwa muda `"allowedOrigin": ["localhost"]` kwenye domain). Account ya kwanza ni
   site admin, na `newAccounts: false` inafunga usajili baada yake.
4. Weka 2FA na backup codes.
5. Ondoa `allowedOrigin`, ongeza DNS na `Caddyfile.snippet`, validate kisha reload Caddy.

## `.env` ya app

```env
REMOTE_SUPPORT_ENABLED=true
REMOTE_SUPPORT_SESSION_MINUTES=30
MESHCENTRAL_URL=https://remote.mbuniehub.com
MESHCENTRAL_ASSISTANT_URL='https://remote.mbuniehub.com/meshagents?id=10006&meshid=<ID ya group Support>&ac=3'
MESHCENTRAL_SIGNER_SECRET=<sawa na /opt/meshcentral/signer/shared.secret>
```

Weka quotes. `MESHCENTRAL_ASSISTANT_URL` lazima iwekwe wazi: MeshCentral haina ukurasa
`/assistant` ambao app ingeutumia kama default. `ac=3` inafungua Assistant kama dirisha
linalounganisha mara moja; mteja akilifunga, muunganiko unaisha. Kisha
`php artisan optimize:clear`.

## Jinsi ya kutumia

1. Super admin anampa admin husika ruhusa **Remote support** (Admin → Team). Admin asiye na
   orodha ya ruhusa ("unrestricted") **haipati** kiotomatiki.
2. **Admin → Messages → chat ya mteja → Request remote support**, mtumie link.
3. Mteja anabonyeza **Allow**, anapakua Assistant na kuiendesha.
4. Admin anabonyeza **Open screen**: MeshCentral inafunguka ndani ya admin bila kuingiza
   username, password wala 2FA. Abofye kompyuta ya mteja → Desktop → Connect. Mteja
   anaulizwa ruhusa tena kwenye kompyuta yake (consent prompt imelazimishwa kwa domain nzima).

> **End session** au muda ukiisha, ukurasa wa screen unaondoa MeshCentral ndani ya sekunde
> chache. Hii **haifuti** session ya MeshCentral iliyo kwenye browser ya admin (inaisha yenyewe
> baada ya dakika 60 bila matumizi) wala haifungi Assistant ya mteja; muunganiko wa kompyuta
> unaisha kabisa mteja akifunga Assistant.

## Screen ndani ya admin (token signer)

- Master key ya MeshCentral (`LoginCookieEncryptionKey`) inabaki VPS. `signer` anatoa token
  inayotumika **mara moja**, kwa **dakika 2**, kwa user `mbunie-support` tu. App inasaini kila
  ombi kwa HMAC (`MESHCENTRAL_SIGNER_SECRET`).
- `mbunie-support`: remote control ya group `Support` tu; hawezi kusimamia server, kutengeneza
  users au groups, wala kubadili account yake. Password na 2FA yake ni random zisizohifadhiwa.
- 2FA ya MeshCentral haitumiki kwa njia hii: ulinzi ni login ya admin ya MbunieHub + ruhusa.
  Kila ufunguaji unarekodiwa (`opened` kwenye `remote_support_events`, `remote_support.opened`).
- MeshCentral inaruhusu kuonyeshwa ndani ya `mbuniehub.com` tu (`allowedFramingOrigins`).
- Account ya super admin wa MeshCentral inabaki kwa usimamizi wa server. Ukifungua screen
  kwenye browser uliyoingia nayo, session ya MeshCentral inabadilika kuwa `mbunie-support`.

### Kuweka signer upya

```sh
mkdir -p /opt/meshcentral/signer && chmod 700 /opt/meshcentral/signer
# signer.cjs ndani ya folda hiyo, kisha (umask 077):
#   login.key     = field "key" ya record LoginCookieEncryptionKey kwenye data/meshcentral.db
#   shared.secret = openssl rand -hex 32 (weka hiyo hiyo kwenye .env ya app)
docker compose up -d
docker exec -i meshcentral sh -c 'cat > /tmp/setup.cjs' < setup-support-user.cjs
docker exec meshcentral node /tmp/setup.cjs
```

Kubadili secret: andika `shared.secret` mpya, `docker compose restart signer`, kisha `.env`.
Ukidhani master key imevuja: futa record yake, restart MeshCentral, andika `login.key` upya.

## Muonekano (branding)

- `siteStyle: 3` (UI ya kisasa ya MeshCentral) na picha za `branding/*.png` ndani ya
  `/opt/meshcentral/data/`.
- `branding/custom.css` → `/opt/meshcentral/web/public/styles/custom.css`. Mabadiliko ya CSS
  yanaonekana bila restart. Rangi ni flat (navy `#21337f`), bila gradient.
- Baada ya kusasisha version ya MeshCentral, hakiki ukurasa wa login: CSS inategemea id za
  elements za version 1.3.2.
- `nightMode: 2` inalazimisha mwonekano mwepesi (mtindo umeandikwa kwa ajili hiyo).
- `assistantCustomization` inaipa app ya mteja jina **MbunieHub Support**.

## Usalama

- 2FA ni lazima (`force2factor`) kwa kuingia MeshCentral moja kwa moja; hifadhi backup codes
  nje ya server.
- Backups ziko kwenye VPS hiyo hiyo na zina private keys za server. Nakili moja mahali pengine
  salama; ukipoteza keys, agents zote lazima zisakinishwe upya.
- Traffic inapita OpenVPN port-share, kwa hiyo MeshCentral inaona IP `127.0.0.1` / ya Docker
  tu: usitegemee kuzuia kwa IP.
- Sasisha: badilisha digest kwenye `docker-compose.yml`, kisha `docker compose up -d`.
