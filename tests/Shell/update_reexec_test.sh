#!/usr/bin/env bash
# Si un pull modifica update.sh, el script se reinicia. El proceso nuevo debe
# recordar el commit de partida y reconstruir las imágenes que cambiaron.
# Usa repositorios temporales y un `docker` simulado: no toca nada real.
set -Eeuo pipefail

ROOT="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd)"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT
fail(){ echo "[FAIL] $*" >&2; exit 1; }

export GIT_AUTHOR_NAME=t GIT_AUTHOR_EMAIL=t@example.com GIT_COMMITTER_NAME=t GIT_COMMITTER_EMAIL=t@example.com
unset CODERED_UPDATE_REEXEC CODERED_UPDATE_OLD_HEAD

# docker simulado: registra cada llamada y corta el despliegue en el build, o al
# levantar servicios si el build se saltó.
mkdir "$TMP/bin"
cat > "$TMP/bin/docker" <<'STUB'
#!/usr/bin/env bash
echo "$*" >> "$DOCKER_LOG"
case "$*" in
    "compose build"*|"compose up"*|"compose restart"*) exit 42 ;;
    "compose exec"*) echo 0 ;;
esac
STUB
chmod +x "$TMP/bin/docker"

run_case(){ # $1 nombre; $2 "legacy" si el script de partida no exporta el commit
    local dir="$TMP/$1" work="$TMP/$1/work" out
    mkdir -p "$dir"
    git init -q -b main "$dir/src"
    mkdir -p "$dir/src/bin" "$dir/src/docker/php"
    cp "$ROOT/bin/version.sh" "$dir/src/bin/"
    cp "$ROOT/update.sh" "$dir/src/update.sh"
    if [[ "${2:-}" == legacy ]]; then
        sed -i '/export CODERED_UPDATE_OLD_HEAD=/d' "$dir/src/update.sh"
    fi
    cp "$ROOT/.env.example" "$dir/src/.env.example"
    echo 'services: {}' > "$dir/src/docker-compose.yml"
    echo '{"extra": {"version": "1.0.0"}}' > "$dir/src/composer.json"
    touch "$dir/src/artisan"
    echo 'FROM a' > "$dir/src/docker/php/Dockerfile"
    git -C "$dir/src" add -A && git -C "$dir/src" commit -qm v1
    git clone -q "$dir/src" "$work"
    cp "$ROOT/.env.example" "$work/.env"

    cp "$ROOT/update.sh" "$dir/src/update.sh"
    echo '# cambio' >> "$dir/src/update.sh"
    echo '{"extra": {"version": "1.0.1"}}' > "$dir/src/composer.json"
    echo 'FROM b' > "$dir/src/docker/php/Dockerfile"
    git -C "$dir/src" commit -qam v2

    export DOCKER_LOG="$dir/docker.log"
    out="$(cd "$work" && PROJECT_DIR="$work" PATH="$TMP/bin:$PATH" ./update.sh 2>&1)" || true
    [[ "$(grep -c 'reiniciando el despliegue' <<<"$out")" == 1 ]] || fail "$1: no se reinició una sola vez: $out"
    grep -q '^compose build app queue queue-ruc-backups scheduler' "$DOCKER_LOG" || fail "$1: no reconstruyó las imágenes: $out"
    grep -q '1.0.0 -> 1.0.1' <<<"$out" || fail "$1: no informó el salto de versión: $out"
}

run_case actual
run_case anterior legacy
printf '[OK] update.sh reexec tests passed.\n'
