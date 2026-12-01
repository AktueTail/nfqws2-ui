<?php
define('API_FILE', __FILE__);
define('CACHE_DIR', sys_get_temp_dir() . '/nfqws-ui-refresh-test-' . bin2hex(random_bytes(6)));
define('UI_CONF_DIR', CACHE_DIR);
define('UI_STATE_DIR', UI_CONF_DIR);
require __DIR__ . '/../../src/www/lib/snapshots.php';

mkdir(CACHE_DIR, 0700);
try {
  $f = CACHE_DIR . '/data';
  file_put_contents($f, 'keep');
  touch($f, 1000000000);
  if (!putSafe($f, 'keep') || filemtime($f) !== 1000000000 || !putSafe($f, 'new!') || file_get_contents($f) !== 'new!') {
    throw new RuntimeException('An identical write must leave the file alone');
  }
  $legacy = ['list' => 'user.list', 'url' => 'https://old.example/', 'last' => 100, 'status' => 'ok'];
  if (refreshItems('subs', [$legacy]) !== [$legacy]) {
    throw new RuntimeException('Load the old status until a refresh completes');
  }
  $result = array_replace($legacy, ['last' => 200, 'status' => 'error']);
  refreshItems('subs', [$legacy], [$result]);
  $new = array_replace($legacy, ['url' => 'https://new.example/']);
  if (refreshItems('subs', [$legacy]) != [$result] || refreshItems('subs', [$new]) !== [$new]) {
    throw new RuntimeException('A cached status belongs to its original URL');
  }
  refreshItems('subs', [$new], [$result]);
  if (refreshItems('subs', [$legacy]) !== [$legacy]) {
    throw new RuntimeException('A refresh must not restore a removed subscription');
  }
} finally {
  foreach (glob(CACHE_DIR . '/*') as $f) {
    unlink($f);
  }
  rmdir(CACHE_DIR);
}
echo "ok: unchanged files and legacy refresh status\n";
