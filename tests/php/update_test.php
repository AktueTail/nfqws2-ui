<?php
// Снимок перед установкой или возвратом пакета обязателен.
define('API_FILE', __FILE__);
define('UI_CONF_DIR', __DIR__);
const ROOT = '';
require __DIR__ . '/../../src/www/lib/update.php';

function snapshotCreate(string $reason, bool $ifChanged, string $note): ?array
{
  if ($ifChanged) {
    throw new RuntimeException('Перед установкой необходим новый снимок');
  }
  return null;
}

foreach ([false, true] as $rollback) {
  if (nfqUpdateBackup(['from' => '1.3.8', 'to' => '1.4.0', 'rollback' => $rollback]) !== null) {
    throw new RuntimeException('Установка не должна продолжаться без снимка');
  }
}
echo "ok: require a backup before changing the package\n";
