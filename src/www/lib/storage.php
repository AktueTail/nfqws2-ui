<?php
// The mode belongs to this router. Restoring a snapshot must not change it.
defined('API_FILE') || exit;

const STORAGE_TMP = '/tmp/nfqws-ui-storage';
const STORAGE_MODES = ['persistent', 'ram', 'ram-only'];

function storageStrict(): bool
{
  return defined('STORAGE_MODE') && STORAGE_MODE === 'ram-only';
}

function storageMode(): string
{
  $path = UI_CONF_DIR . '/storage-mode';
  return file_exists($path) ? trim((string)@file_get_contents($path)) : 'ram';
}

function storageIsRam(): bool
{
  $tmp = realpath('/tmp');
  if ($tmp === false) {
    return false;
  }
  $best = '';
  $fs = '';
  foreach (@file('/proc/mounts', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
    [, $mount, $type] = explode(' ', $line, 4);
    if (strlen($mount) >= strlen($best) && ($tmp === $mount || str_starts_with($tmp, rtrim($mount, '/') . '/'))) {
      $best = $mount;
      $fs = $type;
    }
  }
  return in_array($fs, ['tmpfs', 'ramfs'], true);
}

function storageDiskSwap(): bool
{
  $lines = @file('/proc/swaps', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
  if ($lines === false) {
    return !preg_match('/^SwapTotal:\s+0 kB$/m', (string)@file_get_contents('/proc/meminfo'));
  }
  foreach (array_slice($lines, 1) as $line) {
    if (!preg_match('~^/dev/zram\\d+\\s~', $line)) {
      return true;
    }
  }
  return false;
}

function storageError(string $mode): ?string
{
  if (!in_array($mode, STORAGE_MODES, true)) {
    return 'Неизвестный режим хранения. Задайте его через nfqws-ui storage.';
  }
  if ($mode !== 'persistent' && !storageIsRam()) {
    return 'Для режима RAM нужен /tmp в оперативной памяти (tmpfs или ramfs). Для хранения на диске выполните nfqws-ui storage persistent.';
  }
  if ($mode === 'ram-only' && storageDiskSwap()) {
    return 'Для режима ram-only отключите swap на диске.';
  }
  return null;
}

function storageReadOnlyText(): string
{
  return 'Режим ram-only: действие отключено. Для постоянных изменений выполните nfqws-ui storage ram.';
}

// CGI and their jobs must finish before the mode changes. Do not pass the lock to background children.
function storageLock(bool $exclusive)
{
  @mkdir(STORAGE_TMP, 0700);
  $st = @lstat(STORAGE_TMP);
  if (!$st || ($st['mode'] & 0170777) !== 0040700 || $st['uid'] !== getmyuid()
    || $st['dev'] !== (@stat('/tmp')['dev'] ?? null)) {
    return false;
  }
  $lock = @fopen(STORAGE_TMP . '/.lock', 'ce');
  return $lock && flock($lock, $exclusive ? LOCK_EX | LOCK_NB : LOCK_SH) ? $lock : false;
}

function storageSet(string $mode): ?string
{
  if (!in_array($mode, STORAGE_MODES, true)) {
    return 'Укажите persistent, ram или ram-only.';
  }
  if (($error = storageError($mode)) !== null) {
    return $error;
  }
  if ($mode === 'ram-only' && $mode !== STORAGE_MODE) {
    $job = nfqUpdData()['job'] ?? [];
    if (in_array(pendingGet()['state'] ?? '', ['checking', 'waiting'], true)
      || in_array(dnsSetData()['state'] ?? '', ['working', 'pending'], true)
      || updateRunning() || nfqRunning()
      || (empty($job['done']) && ($job['started'] ?? 0) > time() - 60)) {
      return 'Дождитесь окончания обновления, перезапуска с проверкой или смены DNS.';
    }
  }
  @mkdir(UI_CONF_DIR, 0755, true);
  return putSafe(UI_CONF_DIR . '/storage-mode', "$mode\n") ? null : 'Не удалось сохранить режим хранения.';
}

const STORAGE_SNAPSHOT_LIMIT = 8 * 1048576;
const STORAGE_ARCHIVE_LIMIT = 2 * 1048576;
const STORAGE_HISTORY_LIMIT = 4 * 1048576;

function storageFits(string $dir, int $more, int $limit): bool
{
  foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $file) {
    $more += $file->isLink() ? 4096 : max(4096, $file->getSize());
    if ($more > $limit) {
      return false;
    }
  }
  return $more <= $limit;
}
