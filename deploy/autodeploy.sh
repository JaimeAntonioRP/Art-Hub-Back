#!/usr/bin/env bash
# Despliegue automático: cada minuto (arthub-autodeploy.timer) revisa si hay commits
# nuevos en main de los dos repos y, si los hay, corre su deploy/deploy.sh.
# El backend va primero, como en DESPLIEGUE.md.
#
# Corre como «deploy». Los repos son públicos, así que no hace falta ninguna llave.
# Recuerda el último commit intentado en ~/.arthub-autodeploy/<repo>: si un
# despliegue falla, no se reintenta en bucle; se vuelve a intentar con el próximo push.
#
# Ver lo que hizo:   journalctl -u arthub-autodeploy -n 100 --no-pager
# Forzar un intento: systemctl start arthub-autodeploy
set -uo pipefail

REPOS=(/var/www/arthub-back /var/www/arthub-front)
ESTADO_DIR="$HOME/.arthub-autodeploy"
mkdir -p "$ESTADO_DIR"

# Un solo despliegue a la vez (un build del front puede durar más de un minuto).
exec 9>/tmp/arthub-autodeploy.lock
flock -n 9 || { echo "Ya hay un despliegue en curso; se espera al siguiente minuto."; exit 0; }

for repo in "${REPOS[@]}"; do
  name=$(basename "$repo")
  estado="$ESTADO_DIR/$name"

  if ! git -C "$repo" fetch --quiet origin main; then
    echo "[$name] No se pudo consultar GitHub; se reintenta en un minuto." >&2
    continue
  fi

  remoto=$(git -C "$repo" rev-parse origin/main)
  local_=$(git -C "$repo" rev-parse HEAD)
  ultimo=$(cat "$estado" 2>/dev/null || echo "$local_")

  # Nada nuevo: main ya está desplegado, o ya se intentó este commit y falló.
  [ "$remoto" = "$ultimo" ] && continue

  echo "[$name] Nuevo commit en main: ${remoto:0:7} ($(git -C "$repo" log -1 --format=%s "$remoto"))"
  echo "$remoto" > "$estado"

  if (cd "$repo" && ./deploy/deploy.sh); then
    echo "[$name] ✓ Desplegado ${remoto:0:7}"
  else
    echo "[$name] ✗ Falló el despliegue de ${remoto:0:7}. Revisa el log; se reintenta con el próximo push." >&2
    # Si el backend falla, no se despliega el front con un backend a medias.
    [ "$name" = "arthub-back" ] && exit 1
  fi
done
