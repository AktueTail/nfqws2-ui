<?php
// Проверка прав каталога фоновых заданий без запуска nfqws2.
define('API_FILE', __FILE__);
require __DIR__ . '/../../src/www/lib/tests.php';

$dir = sys_get_temp_dir() . '/nfqws-ui-job-test-' . bin2hex(random_bytes(6));
try {
  if (!testDirReady($dir)) {
    throw new RuntimeException('Каталог заданий не создан');
  }
  chmod($dir, 0777);
  if (testDirReady($dir)) {
    throw new RuntimeException('Общедоступный каталог заданий принят');
  }
} finally {
  rmdir($dir);
}
echo "ok: background job directory permissions\n";
