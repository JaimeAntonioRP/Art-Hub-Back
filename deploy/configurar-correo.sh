#!/usr/bin/env bash
# Configura el envío de correos de ArtHub con un buzón de arthub.com.pe (SMTP de GoDaddy)
# y manda un correo de prueba. Pide el buzón y su contraseña: la contraseña no se muestra
# en pantalla ni queda en el historial.
#
# Uso, desde tu computadora:   ssh -t root@IP_DEL_VPS arthub-configurar-correo [correo-de-prueba]
# Si indicas un correo, la prueba se envía ahí (si no, al mismo buzón).
# (instalado en el VPS como /usr/local/bin/arthub-configurar-correo; ver DESPLIEGUE.md)
set -euo pipefail

APP=/var/www/arthub-back
ENV_FILE="$APP/.env"
HOST="${MAIL_HOST_GODADDY:-smtpout.secureserver.net}"

[ "$(id -u)" -eq 0 ] || { echo "Ejecútalo como root (ssh root@…)." >&2; exit 1; }
[ -f "$ENV_FILE" ] || { echo "No encuentro $ENV_FILE." >&2; exit 1; }

actual=$(grep -E '^MAIL_FROM_ADDRESS=' "$ENV_FILE" | cut -d= -f2- | tr -d '"' || true)
echo "Configurar el correo de ArtHub (SMTP de GoDaddy: $HOST)"
echo
read -rp "Buzón que envía los correos [${actual:-no-responder@arthub.com.pe}]: " buzon
buzon="${buzon:-${actual:-no-responder@arthub.com.pe}}"
[[ "$buzon" == *@* ]] || { echo "Eso no parece un correo." >&2; exit 1; }

read -rsp "Contraseña de $buzon (no se muestra): " clave; echo
[ -n "$clave" ] || { echo "La contraseña está vacía." >&2; exit 1; }

destino="${1:-$buzon}"
read -rp "¿A qué correo mando la prueba? [$destino]: " prueba
prueba="${prueba:-$destino}"

cp -p "$ENV_FILE" "$ENV_FILE.antes-del-correo"

# Escribe las variables en el .env. La contraseña viaja por una variable de entorno
# (no por la línea de comandos) y se guarda entre comillas para que no se interprete.
BUZON="$buzon" CLAVE="$clave" HOST="$HOST" php -r '
$file = $argv[1];
$quote = function (string $v): string {
    return strpos($v, "\x27") === false ? "\x27".$v."\x27" : "\"".addcslashes($v, "\\\"\$")."\"";
};
$values = [
    "MAIL_MAILER" => "smtp",
    "MAIL_SCHEME" => "smtps",
    "MAIL_HOST" => getenv("HOST"),
    "MAIL_PORT" => "465",
    "MAIL_USERNAME" => getenv("BUZON"),
    "MAIL_PASSWORD" => $quote(getenv("CLAVE")),
    "MAIL_FROM_ADDRESS" => getenv("BUZON"),
];
$lines = file($file, FILE_IGNORE_NEW_LINES);
foreach ($values as $key => $value) {
    $found = false;
    foreach ($lines as $i => $line) {
        if (preg_match("/^#?\s*".preg_quote($key, "/")."=/", $line)) {
            $lines[$i] = "$key=$value";
            $found = true;
            break;
        }
    }
    if (! $found) {
        $lines[] = "$key=$value";
    }
}
file_put_contents($file, implode(PHP_EOL, $lines).PHP_EOL);
' "$ENV_FILE"
unset clave

echo "→ Guardado. Recargando la configuración…"
cd "$APP"
sudo -u deploy php artisan optimize >/dev/null
systemctl reload "php$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')-fpm"

echo "→ Enviando un correo de prueba a $prueba…"
if PRUEBA="$prueba" sudo -E -u deploy php artisan tinker --execute='
    Illuminate\Support\Facades\Mail::raw(
        "Este es un correo de prueba de ArtHub. Si te llegó, los pedidos ya envían sus correos.",
        fn ($m) => $m->to(getenv("PRUEBA"))->subject("Prueba de correo · ArtHub")
    );
    echo "ok";
' 2>&1 | tail -1 | grep -q '^ok$'; then
    echo "✓ Listo. Revisa la bandeja de $prueba (y la carpeta de spam la primera vez)."
else
    echo "✗ No se pudo enviar. Revisa el buzón y la contraseña y vuelve a ejecutarlo." >&2
    echo "  Detalle: tail -30 $APP/storage/logs/laravel.log" >&2
    echo "  La configuración anterior quedó en $ENV_FILE.antes-del-correo" >&2
    exit 1
fi
