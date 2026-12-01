<?php
// Два фоновых задания в одну секунду должны каждый опубликовать свой архив.
define('API_FILE', __FILE__);
define('ROOT', $argv[1] ?? sys_get_temp_dir() . '/nfqws-ui-snapshot-test-' . bin2hex(random_bytes(6)));
define('CONF_DIR', ROOT . '/etc/nfqws2');
define('CONF_FILE', CONF_DIR . '/nfqws2.conf');
define('LISTS_DIR', CONF_DIR . '/lists');
define('UI_CONF_DIR', ROOT . '/etc/nfqws-ui');
define('UI_STATE_DIR', UI_CONF_DIR);
define('UI_SETTINGS', UI_CONF_DIR . '/settings.json');
define('SNAP_DIR', CONF_DIR . '/.snapshots');
function ldate(string $fmt): string { return '20261201-120000'; }
require __DIR__ . '/../../src/www/lib/snapshots.php';

if (isset($argv[1])) {
  exit(snapshotCreate('тест', false) ? 0 : 1);
}

mkdir(LISTS_DIR, 0700, true);
try {
  file_put_contents(CONF_FILE, "TCP_PORTS=443\n");
  file_put_contents(LISTS_DIR . '/user.list', random_bytes(1048576));
  $cmd = [PHP_BINARY, __FILE__, ROOT];
  $a = proc_open($cmd, [], $pipes);
  $b = proc_open($cmd, [], $pipes);
  $rc = [proc_close($a), proc_close($b)];
  $ids = array_column(snapIndex(), 'id');
  sort($ids);
  if ($rc !== [0, 0] || $ids !== ['20261201-120000', '20261201-120000-2']) {
    throw new RuntimeException('Архивы должны иметь разные имена');
  }
  foreach ($ids as $id) {
    exec('tar -tzf ' . escapeshellarg(snapFileOf($id)) . ' >/dev/null', $out, $code);
    if ($code !== 0) {
      throw new RuntimeException('На диск попал неполный архив');
    }
  }
} finally {
  exec('rm -rf ' . escapeshellarg(ROOT));
}
echo "ok: publish concurrent snapshots under distinct names\n";
