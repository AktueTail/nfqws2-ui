<?php
// Проверка чтения черновика без роутера: php tests/php/conf_test.php
define('API_FILE', __FILE__);
const CONF_VARS = ['NFQWS_ARGS_CUSTOM', 'NFQWS_EXTRA_ARGS', 'MODE_LIST', 'TCP_PORTS'];
require __DIR__ . '/../../src/www/lib/conf.php';

$text = <<<'CONF'
# Обычный конфиг с комментариями, кавычками и повторным присваиванием.
MODE_LIST='--hostlist=/etc/nfqws2/lists/user.list'
NFQWS_EXTRA_ARGS="${MODE_LIST}"
NFQWS_ARGS_CUSTOM="--filter-tcp=443
--payload=tls_client_hello"   # профиль
NFQWS_ARGS_CUSTOM="$NFQWS_ARGS_CUSTOM --new --name=example"
CONF;

$values = confParse($text);
if ($values['NFQWS_EXTRA_ARGS'] !== $values['MODE_LIST']
  || $values['NFQWS_ARGS_CUSTOM'] !== "--filter-tcp=443\n--payload=tls_client_hello --new --name=example") {
  throw new RuntimeException('Неверные значения переменных конфига');
}
if (confParse($text . "\nprintf '%s' test\n", $line) !== null || $line !== 7
  || confParse("MODE_LIST=\"незакрытые кавычки\n") !== null) {
  throw new RuntimeException('Разбор должен отклонять команды и незаконченные присваивания');
}
$ports = "TCP_PORTS=80\nTCP_PORTS=443 # https\n";
$changed = confSetVar($ports, 'TCP_PORTS', '8443');
if ($changed !== "TCP_PORTS=80\nTCP_PORTS=8443 # https\n" || confParse($changed)['TCP_PORTS'] !== '8443') {
  throw new RuntimeException('Форма должна изменить последнее присваивание и сохранить комментарий');
}
echo "ok: config assignments\n";
