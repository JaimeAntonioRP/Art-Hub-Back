# ArtHub · Despliegue en un VPS de Hostinger con dominio en GoDaddy

> Igual en **Art-Hub-Back** y **Art-Hub-Front**. Los archivos de configuración están en la carpeta `deploy/` de cada repo.

## Cómo queda

```
                GoDaddy (DNS)
   TU_DOMINIO ─┐               ┌─ api.TU_DOMINIO
               ▼               ▼
        ┌──────── VPS Hostinger (Ubuntu 26.04) ────────┐
        │  Nginx + https (Let's Encrypt)                │
        │   ├─ TU_DOMINIO      → Next.js (PM2, :3000)   │  /var/www/arthub-front
        │   └─ api.TU_DOMINIO  → Laravel (PHP-FPM 8.5)  │  /var/www/arthub-back
        │  PostgreSQL 18 · cron de Laravel              │
        └───────────────────────────────────────────────┘
```

- **`TU_DOMINIO`** (por ejemplo `arthub.pe`): el sitio público. `www.` redirige al dominio sin `www`.
- **`api.TU_DOMINIO`**: la API, el panel único `/panel` (admin, artistas y compradores, según los permisos de su rol) y el login único `/ingresar`.
- En toda esta guía, reemplaza **`TU_DOMINIO`** por el dominio real y **`IP_DEL_VPS`** por la IP del servidor.

## 0. Antes de empezar

Ten a mano:

- [ ] **La IP del VPS** y la contraseña de root: hPanel → **VPS** → tu servidor → **Resumen**.
- [ ] **Acceso a GoDaddy** para editar el DNS del dominio.
- [ ] **Un respaldo de la base actual** (Railway o Render), tomado desde tu computadora:
  ```bash
  pg_dump "URL_DE_LA_BASE_ACTUAL" -Fc --no-owner --no-acl -f arthub.dump
  ```
  `pg_dump` debe ser de la misma versión de PostgreSQL que el servidor actual, o más nueva.
- [ ] **El `APP_KEY` del backend actual**, copiado de las variables de Railway o Render. Así siguen funcionando las sesiones y los enlaces firmados.
- [ ] **Las credenciales del correo:** Resend, Amazon SES o el SMTP de tu correo.
- [ ] **El sistema operativo del VPS:** en hPanel → VPS → **Sistema operativo**, elige **Ubuntu 26.04** (o 24.04) limpio, sin panel. **Reinstalar el sistema borra el VPS.**

## 1. DNS en GoDaddy (hazlo primero: tarda en propagarse)

En GoDaddy → **Mis productos** → el dominio → **DNS** → **Administrar DNS**:

| Tipo | Nombre | Valor | TTL |
|---|---|---|---|
| A | `@` | `IP_DEL_VPS` | 600 s |
| A | `api` | `IP_DEL_VPS` | 600 s |
| CNAME | `www` | `@` | 600 s |

- **Edita** el registro `A @` que ya existe; no agregues otro. **Borra** cualquier otro `A @`, por ejemplo el de «Parked» o el de Vercel.
- Si el dominio tiene **Reenvío (Forwarding)** activo, quítalo.
- Para comprobarlo desde tu computadora (debe responder `IP_DEL_VPS`; puede tardar entre minutos y unas horas):
  ```bash
  nslookup api.TU_DOMINIO
  ```

## 2. Preparar el servidor

Entra por SSH como root (`ssh root@IP_DEL_VPS`) y ejecuta:

```bash
apt update && apt upgrade -y
timedatectl set-timezone America/Lima

# Usuario de trabajo (no se usa root para el día a día)
adduser deploy
usermod -aG sudo deploy

# Cortafuegos: SSH ahora; la web se abre después de instalar Nginx
ufw allow OpenSSH && ufw --force enable

# Nginx, PHP, PostgreSQL, Composer, certbot. Ubuntu 26.04 trae PHP 8.5 y PostgreSQL 18
# (en Ubuntu 24.04 es PHP 8.3: cambia «8.5» por «8.3» aquí y en las líneas siguientes).
apt install -y nginx postgresql git unzip composer certbot python3-certbot-nginx \
  php8.5-fpm php8.5-cli php8.5-pgsql php8.5-mbstring php8.5-xml php8.5-curl \
  php8.5-zip php8.5-gd php8.5-intl php8.5-bcmath
ufw allow 'Nginx Full'

# Node.js 22 y PM2 (para el sitio Next.js). Ubuntu 26.04 ya trae Node 22;
# en 24.04, antes: curl -fsSL https://deb.nodesource.com/setup_22.x | bash -
apt install -y nodejs npm
npm install -g pm2

# PHP-FPM corre como «deploy»: así los archivos que crea Laravel y los del despliegue tienen el mismo dueño
sed -i 's/^user = www-data/user = deploy/; s/^group = www-data/group = deploy/' /etc/php/8.5/fpm/pool.d/www.conf
systemctl restart php8.5-fpm

# El script de despliegue puede recargar PHP sin pedir contraseña
echo 'deploy ALL=NOPASSWD: /usr/bin/systemctl reload php8.5-fpm' > /etc/sudoers.d/arthub
chmod 440 /etc/sudoers.d/arthub

mkdir -p /var/www && chown deploy:deploy /var/www

# Límites de subida: los de fábrica (2 MB) no dejan subir fotos de celular ni documentos.
# El archivo está en el repo del backend (deploy/php-arthub.ini); cópialo después del paso 3.
#   cp /var/www/arthub-back/deploy/php-arthub.ini /etc/php/8.5/fpm/conf.d/99-arthub.ini
#   cp /var/www/arthub-back/deploy/php-arthub.ini /etc/php/8.5/cli/conf.d/99-arthub.ini
#   systemctl reload php8.5-fpm
```

## 3. Bajar los repos

Los dos repos son públicos, así que se clonan por https, sin llaves. Como `deploy` (`su - deploy`):

```bash
cd /var/www
git clone https://github.com/JaimeAntonioRP/Art-Hub-Back.git arthub-back
git clone https://github.com/JaimeAntonioRP/Art-Hub-Front.git arthub-front
```

Si algún día se vuelven privados, crea una llave en el servidor (`ssh-keygen -t ed25519`) y agrégala en GitHub, en **Settings → Deploy keys**.

> **Que sean públicos implica una regla:** nunca subas un `.env` ni claves al repositorio.

## 4. Base de datos

Como root:

```bash
sudo -u postgres psql -c "CREATE USER arthub WITH PASSWORD 'CLAVE_SEGURA';"
sudo -u postgres psql -c "CREATE DATABASE arthub OWNER arthub;"
```

Copia el respaldo desde tu computadora y restáuralo en el servidor:

```bash
# En tu computadora
scp arthub.dump deploy@IP_DEL_VPS:/home/deploy/

# En el servidor
pg_restore -h 127.0.0.1 -U arthub -d arthub --no-owner --no-acl /home/deploy/arthub.dump
```

Si `pg_restore` dice **«unsupported version»**, el respaldo viene de un PostgreSQL más nuevo que el 16 de Ubuntu. En ese caso, instala la misma versión desde el repositorio oficial de PostgreSQL (`apt.postgresql.org`) y repite este paso.

## 5. Backend (Laravel) en `api.TU_DOMINIO`

Como `deploy`:

```bash
cd /var/www/arthub-back
cp deploy/env.vps.example .env
nano .env    # completa: APP_KEY, TU_DOMINIO, DB_PASSWORD, MAIL_*, ADMIN_*

# --ignore-platform-req=php: openspout 4.x (de Filament, solo para exportar a Excel, que no usamos)
# aún no declara PHP 8.5. Los 105 tests pasan en PHP 8.5.4.
composer install --no-dev --optimize-autoloader --no-interaction --ignore-platform-req=php
php artisan migrate --force
php artisan storage:link
php artisan optimize && php artisan filament:optimize
crontab deploy/crontab          # tareas programadas (comprobación diaria de integridad)
```

**El seeder, solo la primera vez y solo si hace falta.** Si restauraste la base actual, ya tiene el contenido y el administrador. Si es una base vacía, ejecuta una sola vez:

```bash
php artisan db:seed --force
```

No lo pongas en cada despliegue: vuelve a crear las obras de ejemplo que el admin haya editado o borrado.

Nginx, como root:

```bash
cp /var/www/arthub-back/deploy/nginx-api.conf /etc/nginx/sites-available/arthub-api
sed -i 's/TU_DOMINIO/tudominio.com/g' /etc/nginx/sites-available/arthub-api   # ← tu dominio real
ln -s /etc/nginx/sites-available/arthub-api /etc/nginx/sites-enabled/
```

## 6. Sitio público (Next.js) en `TU_DOMINIO`

Como `deploy`:

```bash
cd /var/www/arthub-front
cp deploy/env.production.local.example .env.production.local
nano .env.production.local      # NEXT_PUBLIC_API_URL=https://api.TU_DOMINIO/api

npm ci
npm run build
pm2 start ecosystem.config.cjs
pm2 save
pm2 startup     # muestra un comando con «sudo …»: cópialo y ejecútalo para que arranque con el servidor
```

Nginx, como root:

```bash
cp /var/www/arthub-front/deploy/nginx-front.conf /etc/nginx/sites-available/arthub-front
sed -i 's/TU_DOMINIO/tudominio.com/g' /etc/nginx/sites-available/arthub-front   # ← tu dominio real
ln -s /etc/nginx/sites-available/arthub-front /etc/nginx/sites-enabled/
rm -f /etc/nginx/sites-enabled/default
nginx -t && systemctl reload nginx
```

## 7. Comprobar por http (antes del certificado)

- `http://api.TU_DOMINIO/ingresar` muestra el login de ArtHub.
- `http://TU_DOMINIO` muestra la portada con las obras.

Si alguno falla, revisa la sección «Problemas frecuentes».

## 8. https con Let's Encrypt

Cuando el DNS ya apunte al VPS (paso 1), como root:

```bash
certbot --nginx -d TU_DOMINIO -d www.TU_DOMINIO -d api.TU_DOMINIO --redirect -m tu-correo@ejemplo.com --agree-tos
```

Certbot agrega el https a los dos sitios, redirige http → https y renueva el certificado solo. Para comprobar la renovación: `certbot renew --dry-run`.

## 9. Verificación final

- [ ] `https://TU_DOMINIO`: la portada, el catálogo `/obras` con filtros y la ficha de una obra.
- [ ] `https://api.TU_DOMINIO/ingresar`: entra con `ADMIN_EMAIL` y `ADMIN_PASSWORD` y llega a `/panel`.
- [ ] Sube una foto de celular (3–5 MB) en el panel: si falla, revisa los límites de PHP del paso 2.
- [ ] Desde la ficha, envía una solicitud de prueba: llega el correo al admin y al interesado.
- [ ] Emite un certificado de prueba: el QR del PDF debe abrir `https://TU_DOMINIO/verificar/…`.
- [ ] En el celular, abre una obra y prueba **«Ver en mi pared»**: ya hay https, así que la cámara en modo AR debería abrir.
- [ ] Mañana, revisa que la tarea diaria corrió: `php artisan schedule:list` y `storage/logs/`.

## 10. Apagar lo anterior

Cuando todo funcione en el VPS:

- [ ] **Vercel:** quita el dominio del proyecto, o desconecta el despliegue automático para que no compita con el VPS.
- [ ] **Railway o Render:** apaga el backend y la base anteriores, después de comprobar que el respaldo se restauró bien.
- [ ] Revisa en GoDaddy que no quede ningún registro apuntando a Vercel.

## Actualizar después de un cambio en `main`

**Es automático:** un push a `main` en cualquiera de los dos repos se publica solo en uno o dos minutos (en el front, más lo que tarde la compilación). Cada minuto el VPS revisa GitHub y, si hay un commit nuevo, corre el `deploy/deploy.sh` de ese repo: primero el backend, luego el front. No hacen falta llaves ni secretos en GitHub, porque los repos son públicos.

Instalación, una sola vez, como root. Los archivos están en `deploy/` del repo del **backend**:

```bash
cd /var/www/arthub-back/deploy
install -m 755 autodeploy.sh /usr/local/bin/arthub-autodeploy
install -m 644 arthub-autodeploy.service arthub-autodeploy.timer /etc/systemd/system/
systemctl daemon-reload
systemctl enable --now arthub-autodeploy.timer
```

Si cambias `autodeploy.sh` o las unidades en el repo, repite esas líneas: el servidor usa la copia instalada, no la del repo.

| Para | Comando (como root) |
|---|---|
| Ver qué desplegó y si falló | `journalctl -u arthub-autodeploy -n 100 --no-pager` |
| Revisar ahora sin esperar el minuto | `systemctl start arthub-autodeploy` |
| Pausar el despliegue automático | `systemctl stop arthub-autodeploy.timer` (`start` para reanudarlo) |

- **Si un despliegue falla,** no se reintenta en bucle: se vuelve a intentar con el siguiente push. Si falla el backend, el front de ese mismo minuto no se despliega. Si el fallo fue en las migraciones, el backend queda en mantenimiento: corrige y vuelve a hacer push, o sácalo con `php artisan up`.
- **El último commit intentado** de cada repo se guarda en `/home/deploy/.arthub-autodeploy/`.

A mano, como antes (si hay cambios en los dos repos, primero el backend):

```bash
ssh deploy@IP_DEL_VPS
cd /var/www/arthub-back  && ./deploy/deploy.sh    # migraciones y cachés, sin seeder
cd /var/www/arthub-front && ./deploy/deploy.sh    # compila y reinicia con PM2
```

## Correo (pedidos, avisos y recuperación de contraseña)

El dominio tiene el correo en GoDaddy (su SPF solo autoriza a GoDaddy), así que se envía con el SMTP de GoDaddy desde un buzón de `@arthub.com.pe`. Con `MAIL_MAILER=log` los correos solo se escriben en el log: no le llegan a nadie.

Instalación del asistente, una vez, como root:

```bash
install -m 755 /var/www/arthub-back/deploy/configurar-correo.sh /usr/local/bin/arthub-configurar-correo
```

Para configurarlo o cambiar el buzón, desde tu computadora:

```bash
ssh -t root@IP_DEL_VPS arthub-configurar-correo
```

Pide el buzón (por ejemplo `no-responder@arthub.com.pe`, que debe existir en GoDaddy) y su contraseña, que no se muestra. Escribe `MAIL_*` en el `.env` (`smtpout.secureserver.net`, puerto 465), recarga la configuración y manda un correo de prueba. La configuración anterior queda en `.env.antes-del-correo`.

## Respaldos (recomendado)

Diario, como `deploy` (`crontab -e`), con 14 días de historia:

```
30 2 * * * pg_dump -h 127.0.0.1 -U arthub -Fc arthub > /home/deploy/respaldos/db-$(date +\%F).dump && find /home/deploy/respaldos -mtime +14 -delete
45 2 * * * tar -czf /home/deploy/respaldos/archivos-$(date +\%F).tgz -C /var/www/arthub-back storage/app
```

- Crea antes la carpeta con `mkdir -p ~/respaldos`, y un archivo `~/.pgpass` con `127.0.0.1:5432:arthub:arthub:CLAVE_SEGURA` (`chmod 600 ~/.pgpass`).
- Descarga los respaldos a otro lugar de vez en cuando. Además, Hostinger ofrece **copias del VPS completo** (snapshots) en hPanel.

## Problemas frecuentes

| Síntoma | Causa probable | Qué hacer |
|---|---|---|
| **502 Bad Gateway** en el sitio | Next no está corriendo | `pm2 status` y `pm2 logs arthub-front` |
| **500** en la API o los paneles | Error de Laravel | `tail -50 /var/www/arthub-back/storage/logs/laravel-*.log` |
| El sitio carga pero sin obras | `NEXT_PUBLIC_API_URL` mal puesta, o el CORS | Revisa `.env.production.local` y vuelve a compilar; `FRONTEND_URL` del backend debe ser exactamente `https://TU_DOMINIO` |
| No llegan correos | `MAIL_*` | `php artisan tinker` → `Mail::raw('prueba', fn($m) => $m->to('tu@correo.com')->subject('Prueba'));` |
| «Page Expired» en `/ingresar` | Cookies de sesión | `SESSION_SECURE_COOKIE=true` solo con https; después de cambiar el `.env`, `php artisan optimize` |
| Certbot falla | El DNS aún no apunta al VPS | Espera, y comprueba con `nslookup` (paso 1) |
