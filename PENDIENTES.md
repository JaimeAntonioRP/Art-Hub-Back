# ArtHub · Pendientes

> Igual en **Art-Hub-Back** y **Art-Hub-Front**. Al cerrar un punto, márcalo `[x]` en los dos repos.
> El detalle de cada semana y cómo montar el entorno están en [`CRONOGRAMA.md`](CRONOGRAMA.md).
> Última actualización: 6 de noviembre de 2026 (requisitos nuevos publicados en producción).

## Estado actual

- **Las 8 semanas del plan están programadas** y publicadas en `main` desde el 23/10/2026:
  - Art-Hub-Back: `271d47d`.
  - Art-Hub-Front: `32803ad`.
- `main` despliega en producción:
  - **Vercel** publica el front.
  - **El backend** ejecuta `migrate --force` y `db:seed --force` al arrancar.
- **Tests del backend:** `php vendor/bin/phpunit` → 104 en verde.
- **Para continuar en otra máquina:**

  ```bash
  git clone https://github.com/JaimeAntonioRP/Art-Hub-Back.git
  git clone https://github.com/JaimeAntonioRP/Art-Hub-Front.git
  ```

  Rama `main` en ambos; luego sigue la sección 2 de `CRONOGRAMA.md`.
- **Para trabajar:** crea una rama nueva desde `main` y fusiónala cuando esté probada. No subas `render.yaml`, `start.sh`, `.claude/settings.local.json` ni `next-env.d.ts`.

---

## 1. Producción en el VPS de Hostinger

**En línea desde el 24/10/2026:**
- **https://arthub.com.pe**: el sitio.
- **https://api.arthub.com.pe**: la API, los paneles y el login (`/ingresar`).

Datos del servidor:
- VPS `2.24.212.131`: Ubuntu 26.04, PHP 8.5, PostgreSQL 18, Node 22 y PM2.
- El código está en `/var/www/arthub-back` y `/var/www/arthub-front`, rama `main`, usuario `deploy`.
- La instalación completa está explicada en [`DESPLIEGUE.md`](DESPLIEGUE.md).

### Hecho

- [x] DNS en GoDaddy: `@`, `www` y `api` apuntan al VPS.
- [x] Servidor preparado, con cortafuegos (solo SSH y web).
- [x] Base nueva con el seeder: solo la colección de Augusto (1 artista y 19 obras).
- [x] Backend en `api.arthub.com.pe` y sitio en `arthub.com.pe`. PM2 arranca solo al reiniciar el servidor.
- [x] https con Let's Encrypt en los tres nombres, con renovación automática.
- [x] Cron de Laravel instalado; la comprobación de integridad corre a diario a las 03:00.
- [x] Administrador creado (`jrodriguezphillco@gmail.com`). Su contraseña se quitó del `.env`.
- [x] `despliegue-vps` fusionado en `main`. El servidor actualiza con `./deploy/deploy.sh`.

### Pendiente en el servidor

- [ ] **Activar el correo real.** Hoy `MAIL_MAILER=log`: los avisos de solicitudes, revisión y recuperación de contraseña quedan en el log y no se envían. Con la cuenta de correo de GoDaddy:
  1. Edita `/var/www/arthub-back/.env` con estos valores:
     ```
     MAIL_MAILER=smtp
     MAIL_HOST=smtpout.secureserver.net
     MAIL_PORT=465
     MAIL_SCHEME=smtps
     MAIL_USERNAME=la-cuenta@arthub.com.pe
     MAIL_PASSWORD=la-contraseña-de-esa-cuenta
     MAIL_FROM_ADDRESS=la-cuenta@arthub.com.pe
     ```
  2. Recarga la configuración:
     ```bash
     cd /var/www/arthub-back && sudo -u deploy php artisan optimize && systemctl reload php8.5-fpm
     ```
  3. Envía un correo de prueba (ver «Problemas frecuentes» en `DESPLIEGUE.md`).
- [ ] **Cambiar la contraseña del admin** por una de 12 caracteres o más (hoy tiene 8). Se hace desde el panel: arriba a la derecha → perfil.
- [ ] **Respaldos diarios** de la base y de `storage/app`, con el cron de la sección «Respaldos» de `DESPLIEGUE.md`. Además, activar los **snapshots del VPS** en hPanel.
- [ ] **Apagar lo anterior:**
  - [ ] **Vercel:** quitar el despliegue automático del proyecto, o eliminarlo.
  - [ ] **Railway o Render:** apagar el backend y la base anteriores.
- [ ] **Quitar el acceso SSH de Claude** cuando ya no haga falta. Como root:
  ```bash
  sed -i '/claude-arthub-20261024/d' /root/.ssh/authorized_keys
  ```
- [ ] **Cloudflare R2 (opcional):** en el VPS los archivos no se borran al actualizar; R2 serviría como copia fuera del servidor.

### Cómo actualizar el sitio después de un cambio en `main`

```bash
ssh deploy@2.24.212.131
cd /var/www/arthub-back  && ./deploy/deploy.sh    # primero el backend (migraciones y cachés)
cd /var/www/arthub-front && ./deploy/deploy.sh    # después el sitio (compila y reinicia con PM2)
```

## Requisitos agregados el 06/11/2026

**Publicado en producción el 06/11/2026** (rama `requisitos-noviembre` fusionada en `main`).

### Obras de muestra (dominio público)
- [x] 13 obras cargadas por `SampleArtworksSeeder`: La Gioconda, El nacimiento de Venus, La joven de la perla, La ronda de noche, Las meninas, El tres de mayo de 1808, El caminante sobre el mar de nubes, La gran ola de Kanagawa, Impresión, sol naciente, Noche estrellada, El beso, El grito y Composición con rojo, amarillo y azul.
- [x] Los datos (año, técnica, medidas, autor, nacimiento y muerte) salen de **Wikidata**, y las imágenes de **Wikimedia Commons**, con el enlace a su página y la licencia («Dominio público»). Nada se inventó. Los artistas no llevan biografía.
- [x] La ficha muestra siempre autor, título, año, fuente y licencia. Cuando la fuente solo da la década, el año aparece como «c. 1830».
- [x] Se exhiben **«No a la venta»** con la etiqueta «Obra de muestra»: no reciben solicitudes, no se venden ni se certifican.
- [x] No se usan nombres ni logos de museos como aval. La fuente citada es Wikimedia Commons.
- [x] Detalles de las fuentes:
  - **La gran ola** es la impresión del Met (Wikidata Q28912605).
  - **Mondrian:** se eligió la *Composition with Red, Yellow, and Blue* de 1927 (Q60469855). Hay varias versiones con ese título.
- [x] Cargadas en producción con `php artisan db:seed --class=SampleArtworksSeeder --force`.

### Verificar
- [x] **Crear cuentas de clientes:** registro con «Crear cuenta». Llega el correo de verificación y lleva a «Mis solicitudes» del panel único (`/panel/mis-solicitudes`; antes `/mi-cuenta`), con el estado de sus solicitudes. Probado en local de punta a punta.
- [x] **Crear cuentas de artistas:** registro → login único → panel del artista (cubierto por tests).
- [x] **Subir imágenes de artista:** funciona hasta 4 MB por foto. **Se corrigió el servidor**, que solo aceptaba 2 MB (`deploy/php-arthub.ini`, ya aplicado en el VPS).
- [x] **Botón «Crear cuenta»** en el encabezado (también en el inicio) y en el menú del celular, junto a «Ingresar».
- [x] **Aviso a info@arthub.com.pe** con los datos del cliente y de la obra en cada **solicitud de compra** y cada **venta registrada** en el panel (`SALES_NOTIFY_EMAIL`).
- [ ] **Para que esos correos lleguen** (avisos y verificación de cuentas) hay que **activar el correo real** del servidor; ver la sección 1.
- [ ] **Pasarela de pago:** comparativa en [`PAGOS.md`](PAGOS.md). Hay que elegir una; queda fuera del contrato actual.

## 2. Pruebas

- [ ] **«Ver en mi pared» en celulares reales**, con el sitio en https:
  - Un Android con Chrome y ARCore.
  - Un iPhone con iOS 16 o superior en Safari.
  - Verificar que la obra se cuelga a escala aproximada.
- [ ] **Certificado de punta a punta:** emitirlo desde el panel, escanear el QR con el celular y comprobar el PDF en `/verificar`.
- [ ] **Recorrido completo con el cliente:**
  - registro del artista;
  - obra y expediente;
  - revisión y publicación;
  - solicitud y venta;
  - certificado.
- [ ] **Revisión final en móvil y tablet (§17)** de las páginas que aún no se revisaron: `/artistas`, `/registro`, `/recuperar` y `/restablecer`.

## 3. Contenido y datos (los carga el cliente o el admin)

- [ ] **Corregir las medidas de las obras de ejemplo.**
  - En 12 de las 19 están como «lado corto × lado largo», aunque la obra sea vertical.
  - La ficha y el certificado muestran lo cargado. La realidad aumentada no se deforma, porque usa la proporción de la foto.
- [ ] Subir las imágenes de portada en buena resolución (1920 px o más).
- [ ] Revisar en **Sitio web → Páginas** la bio del CTO, que todavía menciona blockchain.
- [ ] Revisar los textos del formulario de solicitud, que prometen el contacto de un asesor.
- [ ] Marcar como **relevantes** los documentos del expediente que deben ir en cada certificado.

## 4. Decisiones del cliente

- [ ] **Redacción del certificado PDF:** hoy dice que acredita el registro y la revisión del expediente, y que *no constituye un peritaje de autenticidad*.
- [ ] **Cuenta del comprador:** hoy entra y vuelve al catálogo sin nada propio. Propuesta: una página «Mis solicitudes» y que el formulario de solicitud se rellene solo con sus datos.
- [ ] **¿Mostrar los propietarios en el portal de verificación?** Hoy no se muestran, porque son datos personales.
- [ ] **Dispositivos de aceptación de la realidad aumentada.** Propuesta: un Android de gama media con Chrome, y un iPhone con iOS 16 o superior.
- [ ] **Condiciones del contrato:** forma de pago por etapa, plazos, rondas de observaciones, garantía y costos de terceros (R2, correo y hosting).

## 5. Mejoras técnicas pendientes

- [ ] **Miniaturas automáticas** de las imágenes (unos 400 px y 1600 px) al subirlas. Hoy se sirve la original.
- [ ] **`/artistas` y `/artistas/[slug]` con el estilo nuevo**, y enlace a `/obras?artist=slug`.
- [ ] **Páginas `/registro`, `/recuperar` y `/restablecer` con el estilo limpio** del sitio. El login `/ingresar` ya lo tiene.
- [ ] **Manual básico de uso** (admin y artista) y **guía de despliegue**.

- [x] **Asistente del sitio (chatbot de reglas)**, publicado en producción el 21/12/2026.
  - Botón «¿Te ayudo?» en todas las páginas públicas (`components/assistant/`). Corre en el navegador del visitante, sin IA externa ni costo.
  - Busca obras disponibles por técnica, artista, categoría o presupuesto («óleo hasta 2000»), y responde dudas frecuentes (compra, certificado, verificar, ver en mi pared, envío, marcos, cuentas).
  - Para hablar con una persona, muestra el correo y el teléfono de los Ajustes del sitio.
  - Carga del VPS: el panel se descarga recién al primer clic. Hace una consulta a `GET /api/artworks` por búsqueda (3 resultados), con caché y una pausa de 2 s entre llamadas. Las técnicas y artistas se piden una vez por visita.
  - Opcional: limitar `GET /api/artworks` con `throttle:60,1` en el backend.

## 6. Cierre

- [ ] Firmar la **aceptación de la Etapa 1** (semanas 0–4).
- [ ] Firmar la **aceptación de la Etapa 2** (semanas 5–8), después de las pruebas de realidad aumentada en los dispositivos acordados.
