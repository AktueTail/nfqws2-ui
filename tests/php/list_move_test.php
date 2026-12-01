<?php
// При отказе записи в назначение исходный список остаётся целым.
define('API_FILE', __FILE__);
require __DIR__ . '/../../src/www/lib/lists.php';
function fail(string $msg, int $code = 400): void { throw new RuntimeException($msg, $code); }
function writeWithBackup(string $path, string $content, string $note): bool
{
  return $path !== $GLOBALS['failed'] && file_put_contents($path, $content) !== false;
}

$from = tempnam(sys_get_temp_dir(), 'nfquifrom');
$to = tempnam(sys_get_temp_dir(), 'nfquito');
try {
  $site = 'example.com';
  foreach ([$to, $from, null] as $failed) {
    file_put_contents($from, $site);
    file_put_contents($to, '');
    $ok = false;
    try {
      $ok = listMove($from, $to, [$site], false) === 1;
    } catch (RuntimeException $e) {
      if ($e->getCode() !== 500) {
        throw $e;
      }
    }
    if ($ok !== ($failed === null) || file_get_contents($from) !== ($ok ? '' : $site)
      || file_get_contents($to) !== ($failed === $to ? '' : $site)) {
      throw new RuntimeException('Неверный результат переноса');
    }
  }
} finally {
  unlink($from);
  unlink($to);
}
echo "ok: list move keeps the source on write errors\n";
