<?php
// Ошибка чтения старой версии или запуска службы не подтверждает рабочее состояние.
define('API_FILE', __FILE__);
define('UI_CONF_DIR', sys_get_temp_dir() . '/nfqws-ui-rollback-test-' . bin2hex(random_bytes(6)));
define('CONF_DIR', UI_CONF_DIR);
define('LISTS_DIR', CONF_DIR . '/lists');
require __DIR__ . '/../../src/www/lib/fixes.php';

function beforeChange(string $note): void {}
function historyScan(string $source, string $note): void {}
function histObjGet(string $hash): ?string { return $GLOBALS['previous']; }
function serviceRun(string $action): array { return [$GLOBALS['running'] ? 0 : 1, '', null]; }
function findPid(): ?int { return $GLOBALS['running'] ? 123 : null; }
function putSafe(string $path, string $data, bool $preserve = false): bool
{
  $GLOBALS['written'][$path] = $data;
  return true;
}

$beforeBoot = ['state' => 'checking', 'boot' => 'boot-one', 'deadline' => time() + 180];
if (dirname(PENDING_FILE) !== UI_CONF_DIR || pendingDue($beforeBoot, 60, 'boot-one')
  || !pendingDue($beforeBoot, 60, 'boot-two') || pendingDue(['state' => 'confirmed'] + $beforeBoot, 60, 'boot-two')) {
  throw new RuntimeException('Неверный срок отката после перезагрузки');
}

try {
  $conf = CONF_DIR . '/nfqws2.conf';
  $old = "TCP_PORTS=443\n";
  foreach ([[null, true], [$old, false], [$old, true]] as [$previous, $running]) {
    $written = [];
    $pending = ['versions' => [$conf => md5($old)]];
    doRollback($pending, 'тест');
    $ok = $previous !== null && $running;
    if (isset($written[CONFIRM_FILE]) !== $ok || $pending['state'] !== ($ok ? 'rolled_back' : 'rollback_failed')) {
      throw new RuntimeException('Неверный результат отката');
    }
  }
} finally {
  if (is_dir(UI_CONF_DIR)) {
    rmdir(UI_CONF_DIR);
  }
}
echo "ok: verify rollback before confirming\n";
