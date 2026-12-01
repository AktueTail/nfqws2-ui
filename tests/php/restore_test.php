<?php
// Проверка восстановления с ошибкой записи в отдельной временной папке.
define('API_FILE', __FILE__);
define('ROOT', sys_get_temp_dir() . '/nfqws-ui-restore-test-' . bin2hex(random_bytes(6)));
define('CONF_DIR', ROOT . '/etc/nfqws2');
define('CONF_FILE', CONF_DIR . '/nfqws2.conf');
define('LISTS_DIR', CONF_DIR . '/lists');
define('SNAP_DIR', CONF_DIR . '/.snapshots');
define('HIST_DIR', CONF_DIR . '/.history');
define('UI_CONF_DIR', ROOT . '/etc/nfqws-ui');
define('UI_STATE_DIR', UI_CONF_DIR);
define('UI_SETTINGS', UI_CONF_DIR . '/settings.json');
const REQUEST_BATCH = 'test';
function ldate(string $fmt): string { return date($fmt); }
function currentProfiles(): array { return []; }
function normalizeText(string $text): string { return $text; }
function fail(string $msg, int $code = 400): void { throw new RuntimeException($msg, $code); }
require __DIR__ . '/../../src/www/lib/snapshots.php';

mkdir(LISTS_DIR . '/conflict.list', 0700, true);
try {
  file_put_contents(CONF_FILE, "TCP_PORTS=443\n");
  file_put_contents(LISTS_DIR . '/extra.list', "keep.example\n");
  $src = ROOT . '/source';
  mkdir($src . '/etc/nfqws2/lists', 0700, true);
  file_put_contents($src . '/etc/nfqws2/nfqws2.conf', "TCP_PORTS=80,443\n");
  file_put_contents($src . '/etc/nfqws2/lists/conflict.list', "restore.example\n");
  $archive = ROOT . '/backup.tar.gz';
  exec('tar -czf ' . escapeshellarg($archive) . ' -C ' . escapeshellarg($src) . ' etc/nfqws2/nfqws2.conf etc/nfqws2/lists', $out, $rc);
  if ($rc !== 0) {
    throw new RuntimeException('Не удалось собрать тестовый архив');
  }
  try {
    restoreArchive($archive, 'тест', false, [], true);
    throw new LogicException('Восстановление сообщило об успехе после ошибки');
  } catch (RuntimeException $e) {
    if (!str_contains($e->getMessage(), 'conflict.list')) {
      throw $e;
    }
  }
  if (file_get_contents(CONF_FILE) !== "TCP_PORTS=443\n" || !is_file(LISTS_DIR . '/extra.list')) {
    throw new RuntimeException('Неудачное восстановление изменило действующие файлы');
  }
  mkdir(UI_CONF_DIR, 0700, true);
  file_put_contents(UI_SETTINGS, '{"provider":"first"}');
  $large = LISTS_DIR . '/large.list';
  file_put_contents($large, str_repeat("example.org\n", 180000));
  $legacy = ['files' => [substr(CONF_FILE, 1) => md5_file(CONF_FILE)]];
  $cur = snapHashes();
  if (snapDiff($legacy, $cur) !== null || snapDiff($legacy, [substr(CONF_FILE, 1) => 'updated']) !== [substr(CONF_FILE, 1)]) {
    throw new RuntimeException('Старый снимок должен показывать известные отличия');
  }
  $snapshot = snapshotCreate('тест', false);
  file_put_contents(UI_SETTINGS, '{"provider":"second"}');
  $settingsChanged = snapshotCreate('тест');
  file_put_contents($large, "extra.example\n", FILE_APPEND);
  $largeChanged = snapshotCreate('тест');
  if (!$snapshot || !$settingsChanged || !$largeChanged || snapshotCreate('тест') !== null) {
    throw new RuntimeException('Снимки должны учитывать настройки и большие списки');
  }
  $ui = $src . '/etc/nfqws-ui';
  mkdir($ui, 0700, true);
  file_put_contents($ui . '/settings.json', '{"provider":"from-archive"}');
  file_put_contents($ui . '/dnsset.json', '{"state":"pending"}');
  file_put_contents(UI_CONF_DIR . '/dnsset.json', '{"state":"done"}');
  if (in_array(substr(UI_CONF_DIR . '/dnsset.json', 1), snapPaths(), true)) {
    throw new RuntimeException('Архив включает незавершённые операции');
  }
  exec('tar -czf ' . escapeshellarg($archive) . ' -C ' . escapeshellarg($src) . ' etc/nfqws2 etc/nfqws-ui', $out, $rc);
  if ($rc !== 0) {
    throw new RuntimeException('Не удалось собрать архив с данными старой версии');
  }
  rmdir(LISTS_DIR . '/conflict.list');
  restoreArchive($archive, 'тест', false, [], true);
  if (file_get_contents(CONF_FILE) !== "TCP_PORTS=80,443\n" || is_file(LISTS_DIR . '/extra.list')
    || file_get_contents(LISTS_DIR . '/conflict.list') !== "restore.example\n") {
    throw new RuntimeException('Не удалось восстановить содержимое архива');
  }
  if (file_get_contents(UI_SETTINGS) !== '{"provider":"from-archive"}'
    || file_get_contents(UI_CONF_DIR . '/dnsset.json') !== '{"state":"done"}') {
    throw new RuntimeException('Архив должен вернуть настройки и пропустить статус DNS');
  }
  $expected = md5_file(CONF_FILE);
  $fromJob = "TCP_PORTS=1234\n";
  if (!writeWithBackup(CONF_FILE, $fromJob, 'тест', $expected)) {
    throw new RuntimeException('Не удалось записать найденную настройку');
  }
  $manual = "TCP_PORTS=8443\n";
  if (!writeWithBackup(CONF_FILE, $manual, 'тест') || writeWithBackup(CONF_FILE, "TCP_PORTS=443\n", 'откат', md5($fromJob))
    || file_get_contents(CONF_FILE) !== $manual) {
    throw new RuntimeException('Откат затёр правку, сделанную после применения');
  }
  $history = HIST_DIR . '/state.json';
  $mtime = time() - 300;
  touch($history, $mtime);
  historyScan('auto');
  clearstatcache(true, $history);
  if (filemtime($history) !== $mtime) {
    throw new RuntimeException('Чтение неизменившейся истории писало на диск');
  }
  file_put_contents(CONF_FILE, "TCP_PORTS=9443\n");
  if (historyScan('auto') !== 1 || histState()[CONF_FILE] !== md5_file(CONF_FILE)) {
    throw new RuntimeException('Изменение не записано в историю');
  }
  $nas = ['enabled' => true, 'host' => 'nas.example', 'user' => 'backups', 'port' => 22, 'dir' => '/archive', 'keep_local' => 1];
  $oldDest = remoteDest($nas);
  if (!remoteMatches('ok', $nas) || !remoteMatches('ok /archive', $nas)) {
    throw new RuntimeException('После обновления должен работать и старый приёмник NAS');
  }
  $legacyId = '20200101-000000';
  $legacyEntry = ['id' => $legacyId, 'local' => false, 'remote' => true];
  file_put_contents(REMOTE_KEY, 'fixture');
  file_put_contents(UI_SETTINGS, json_encode(['snapshots' => ['remote' => $nas]]));
  snapSaveIndex([...snapIndex(), $legacyEntry]);
  if (!snapAvailable($legacyId) || !snapRememberNas($nas) || !snapAvailable($legacyId)) {
    throw new RuntimeException('Обновление должно оставить старый снимок доступным на его NAS');
  }
  $nas['dir'] = '/new-archive';
  if (remoteMatches('ok', $nas) || !remoteMatches('ok /new-archive', $nas)) {
    throw new RuntimeException('Смена папки требует подтверждения новой папки');
  }
  $newDest = remoteDest($nas);
  file_put_contents(UI_SETTINGS, json_encode(['snapshots' => ['remote' => $nas]]));
  if (snapAvailable($legacyId)) {
    throw new RuntimeException('Старый снимок ошибочно отмечен на новом NAS');
  }
  $idx = [
    ['id' => $snapshot['id'], 'remote_dests' => [$oldDest]],
    ['id' => $settingsChanged['id'], 'remote_dests' => [$newDest]],
    ['id' => $largeChanged['id']],
  ];
  snapPrune($idx);
  if (!is_file(snapFileOf($snapshot['id'])) || is_file(snapFileOf($settingsChanged['id']))
    || !$idx[1]['remote_dests'] || $idx[1]['local'] !== false) {
    throw new RuntimeException('Удалять местный архив можно только после отправки на текущий NAS');
  }
  $receiver = ROOT . '/receiver.sh';
  file_put_contents($receiver, remoteScript());
  exec('SSH_ORIGINAL_COMMAND=ping sh ' . escapeshellarg($receiver) . ' ' . escapeshellarg(ROOT . '/nas'), $ping, $rc);
  if ($rc !== 0 || $ping !== ['ok ' . ROOT . '/nas']) {
    throw new RuntimeException('NAS должен подтвердить свою папку');
  }
} finally {
  exec('rm -rf ' . escapeshellarg(ROOT));
}
echo "ok: restore staging and pruning\n";
