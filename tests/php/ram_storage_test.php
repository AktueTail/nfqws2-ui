<?php
define('API_FILE', __FILE__);
define('ROOT', sys_get_temp_dir() . '/nfqws-ui-ram-test-' . bin2hex(random_bytes(6)));
define('CONF_DIR', ROOT . '/etc/nfqws2');
define('CONF_FILE', CONF_DIR . '/nfqws2.conf');
define('LISTS_DIR', CONF_DIR . '/lists');
define('UI_CONF_DIR', ROOT . '/etc/nfqws-ui');
define('UI_STATE_DIR', ROOT . '/ram');
define('UI_SETTINGS', UI_CONF_DIR . '/settings.json');
define('SNAP_DIR', UI_STATE_DIR . '/snapshots');
define('HIST_DIR', UI_STATE_DIR . '/history');
const REQUEST_BATCH = 'test';
const STORAGE_MODE = 'ram-only';
function ldate(string $fmt): string { return '20261201-120000'; }
require __DIR__ . '/../../src/www/lib/snapshots.php';

mkdir(LISTS_DIR, 0700, true);
try {
  if (storageMode() !== 'ram' || file_exists(UI_CONF_DIR . '/storage-mode')) {
    throw new RuntimeException('An installation without a preference must default to RAM without writing a mode file');
  }
  if (storageSet('persistent') !== null || storageMode() !== 'persistent') {
    throw new RuntimeException('Honor a saved persistent mode');
  }
  file_put_contents(CONF_FILE, "TCP_PORTS=443\n");
  historyScan('auto');
  file_put_contents(CONF_FILE, "TCP_PORTS=80\n");
  if (historyScan('auto') !== 1 || histObjGet(histState()[CONF_FILE]) !== "TCP_PORTS=80\n") {
    throw new RuntimeException('Track changes in RAM');
  }
  $snap = snapshotCreate('тест', false);
  if (!$snap || !is_file(snapFileOf($snap['id'])) || is_dir(CONF_DIR . '/.snapshots')) {
    throw new RuntimeException('Store the archive in RAM');
  }
  file_put_contents(LISTS_DIR . '/large.list', random_bytes(STORAGE_ARCHIVE_LIMIT + 65536));
  if (snapshotCreate('слишком большой', false) !== null || count(snapIndex()) !== 1) {
    throw new RuntimeException('An oversized archive must not replace the previous snapshot');
  }
  $fill = fopen(HIST_DIR . '/filler', 'w');
  ftruncate($fill, STORAGE_HISTORY_LIMIT);
  fclose($fill);
  file_put_contents(CONF_FILE, "TCP_PORTS=8080\n");
  if (historyScan('auto') !== 0 || histObjGet(histState()[CONF_FILE]) !== "TCP_PORTS=80\n") {
    throw new RuntimeException('A full history must keep its last complete state');
  }
} finally {
  exec('rm -rf ' . escapeshellarg(ROOT));
}
echo "ok: keep RAM snapshots and history within their limits\n";
