#!/bin/sh
# Проверяем возврат предыдущего файла и повторный запуск после отказа нового.
set -eu
cd "$(dirname "$0")/../.."
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
export NFQWS_UI_CONF_DIR="$work/ui" NFQWS_UI_LIGHTTPD="$work/lighttpd"
mkdir -p "$NFQWS_UI_CONF_DIR" "$NFQWS_UI_LIGHTTPD/conf.d"
sed '/^# uid, not the user name/,$d' src/bin/nfqws-ui-setup >"$work/setup-functions"
. "$work/setup-functions"
load
save
printf '%s\nserver.port := 8090\n' "$MARK" >"$LCONF"
cp "$LCONF" "$work/old"
PORT=8091
generate() { printf '%s\nserver.port := %s\n' "$MARK" "$PORT"; }
lighttpd() { return 0; }
restart_lighttpd() {
	if [ "$PORT" = 8091 ]; then
		grep -q 'server.port := 8091' "$LCONF" && touch "$work/new"
		return 1
	fi
	cmp "$work/old" "$LCONF" && touch "$work/restarted"
}
if (apply_web) >"$work/log" 2>&1; then
	echo 'apply_web сообщил об успехе после отказа lighttpd' >&2
	exit 1
fi
test -f "$work/new"
test -f "$work/restarted"
cmp "$work/old" "$LCONF"
echo 'ok: restart lighttpd with the previous configuration'
