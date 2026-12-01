<?php
// Ответивший сокет не означает, что новый DNS разрешает имена.
define('API_FILE', __FILE__);
define('UI_CONF_DIR', __DIR__);
require __DIR__ . '/../../src/www/lib/dnsset.php';

function dnsUdp(string $server, string $host, float $timeout, int $port): array
{
  if ($host !== 'example.com') {
    throw new RuntimeException('Проверка должна спрашивать известное имя');
  }
  return $GLOBALS['reply'];
}

foreach ([
  [['ok' => true, 'rcode' => 2, 'ips' => []], false],
  [['ok' => true, 'rcode' => 5, 'ips' => []], false],
  [['ok' => true, 'rcode' => 0, 'ips' => []], false],
  [['ok' => false, 'ips' => []], false],
  [['ok' => true, 'rcode' => 0, 'ips' => ['192.0.2.1']], true],
] as [$reply, $expected]) {
  if (dnsSetAsk('127.0.0.1') !== $expected) {
    throw new RuntimeException('Неверная оценка ответа DNS');
  }
}
echo "ok: require a successful DNS lookup with an address\n";
