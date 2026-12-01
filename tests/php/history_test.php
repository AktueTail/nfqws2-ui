<?php
// Журнал на слабом роутере должен читаться по строкам в обоих направлениях.
ini_set('memory_limit', '24M');
define('API_FILE', __FILE__);
define('HIST_DIR', sys_get_temp_dir() . '/nfqws-ui-history-test-' . bin2hex(random_bytes(6)));
define('UI_CONF_DIR', HIST_DIR);
define('UI_STATE_DIR', UI_CONF_DIR);
require __DIR__ . '/../../src/www/lib/snapshots.php';
require __DIR__ . '/../../src/www/lib/fixes.php';

mkdir(HIST_DIR, 0700, true);
$file = HIST_DIR . '/log.jsonl';
try {
  $f = fopen($file, 'w');
  for ($i = 1; $i <= 40000; $i++) {
    fwrite($f, json_encode(['id' => $i, 'ts' => $i, 'batch' => 'outside', 'file' => 'test.list', 'path' => '/test.list',
      'source' => 'вне интерфейса', 'note' => str_repeat('note ', 20), 'from' => (string)$i]) . "\n");
  }
  $row = ['ts' => 40001, 'file' => 'test.list', 'path' => '/test.list', 'source' => 'интерфейс', 'note' => '', 'from' => 'old'];
  fwrite($f, json_encode(['id' => 40001, 'batch' => 'keep'] + $row) . "\n");
  fwrite($f, json_encode(['id' => 40002, 'batch' => 'undone'] + $row) . "\n");
  fwrite($f, json_encode(['id' => 40003, 'batch' => 'undo', 'undo_of' => 'undone'] + $row));
  fclose($f);
  $expected = 40003;
  foreach (histLog(true) as $entry) {
    if ($entry['id'] !== $expected--) {
      throw new RuntimeException('Обратный порядок журнала нарушен');
    }
  }
  if ($expected !== 0 || lastUndoable()['batch'] !== 'keep' || versionsAt(30000) !== ['/test.list' => '30001']) {
    throw new RuntimeException('Потеряны записи или выбрана неверная версия файла');
  }
} finally {
  unlink($file);
  rmdir(HIST_DIR);
}
echo "ok: stream large history logs and find the rollback version\n";
