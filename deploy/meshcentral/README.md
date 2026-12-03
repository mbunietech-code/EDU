# Remote support (MeshCentral) — MbunieEduHub

Kitufe cha **Remote support** kwenye Support chat kinaomba udhibiti wa kompyuta ya mteja.
Mteja anafungua link ya mara moja, anasoma masharti na kubonyeza **Allow**. Kila hatua
inarekodiwa kwenye `remote_support_events` na `activity_logs`, na kipindi kinaisha muda
kiotomatiki (default dakika 30).

Control yenyewe (screen, mouse, keyboard) inafanywa na **MeshCentral**, si PHP. Kwa hiyo
MbunieEduHub inahitaji server ndogo ya MeshCentral yenye HTTPS.

> Hosting ya sasa (shared, SSH port 65002) **haiwezi** kuendesha MeshCentral — shared
> hosting haiiishi Node.js process ya kudumu au WebSocket. Unahitaji **VPS**.

## 1. VPS na DNS

- VPS: Ubuntu 22.04/24.04, angalau **1 vCPU + 2 GB RAM** (Hostinger KVM 2 inatosha).
- DNS: ongeza `A` record `remote.mbunie.tech` → IP ya VPS.
- Fungua ports **80** na **443** kwenye firewall ya VPS.

## 2. Weka MeshCentral

```bash
# kwenye VPS
sudo apt update && sudo apt install -y docker.io docker-compose-plugin nginx certbot python3-certbot-nginx
sudo mkdir -p /opt/meshcentral && cd /opt/meshcentral
# nakili docker-compose.yml ya folda hii hapa
sudo docker compose up -d
sudo docker compose logs -f --tail=50   # subiri "Server is running"
```

Weka nginx:

```bash
sudo cp nginx.conf /etc/nginx/sites-available/remote.mbunie.tech
sudo ln -s /etc/nginx/sites-available/remote.mbunie.tech /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
sudo certbot --nginx -d remote.mbunie.tech
```

Fungua `https://remote.mbunie.tech` na ufungue akaunti ya kwanza (huyo ndiye **site admin**).
Weka **2FA** mara moja.

## 3. Mipangilio ndani ya MeshCentral

1. Unda device group: **Support**.
2. Kwenye group settings weka **Consent prompt = Prompt user for consent** (mteja aone
   "Allow" kila session — usiweke silent control).
3. Washa **session recording** kama unataka kumbukumbu za video.
4. Pakua **MeshCentral Assistant** kutoka console (Agents → Assistant). Hii ndiyo app
   ndogo ambayo mteja atapakua na kuendesha.
5. Weka installer mahali pa umma, mfano:
   `https://mbuniehub.com/downloads/mbunie-support.exe`
   (au tumia link ya assistant ya server yako).

## 4. Unganisha na MbunieEduHub

Ongeza kwenye `.env` ya app (trial au live):

```env
REMOTE_SUPPORT_ENABLED=true
MESHCENTRAL_URL=https://remote.mbunie.tech
MESHCENTRAL_ASSISTANT_URL=https://mbuniehub.com/downloads/mbunie-support.exe
REMOTE_SUPPORT_SESSION_MINUTES=30
```

Kisha:

```bash
php artisan config:clear
php artisan optimize:clear
```

Sasa kwenye **Admin → Messages → chat ya mteja** utaona kitufe **Request remote support**.
Mteja anaona ombi kwenye chat yake na kwenye link; akikubali, wewe unafungua MeshCentral
na kuunganisha kwenye device yake (kwa consent prompt).

## 5. Usalama (lazima)

- MeshCentral admin: password ndefu + **2FA**; usiruhusu akaunti za nje.
- Weka **consent prompt** kila session; mteja aone nani anaunganisha.
- Tumia **session recording** na uangalie `activity_logs` / `remote_support_events`.
- Kipindi kinaisha baada ya `REMOTE_SUPPORT_SESSION_MINUTES`; mteja anaweza **End session**
  wakati wowote.
- Backup `./data` ya MeshCentral kila siku.
- Sasisha image: `docker compose pull && docker compose up -d`.

## 6. Kama huna VPS bado

Unaweza kutumia **AnyDesk/TeamViewer** kwa muda: mteja anapakua app, anakupa ID na
password, wewe unaunganisha. Lakini hiyo haitakuwa ndani ya chat na haitakuwa na
consent/audit ya MbunieEduHub. MeshCentral ndiyo inatoa uzoefu kamili ulioomba.
