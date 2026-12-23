#!/bin/sh
# Apaga os registros com mais de 7 dias, com a mesma rotina do botão em Configurações.
# Roda dentro do contêiner da API, sem precisar de token.
#
# Crontab do servidor (UTC): domingo 06:00 = 03:00 em Brasília
# 0 6 * * 0 /bin/sh /disks/disk1/docker/pcmon/scripts/limpeza-semanal.sh >> /var/log/pcmon-limpeza.log 2>&1

echo "$(date '+%Y-%m-%d %H:%M:%S %Z') início da limpeza"

/usr/bin/docker exec -i pcmon_api php <<'PHP'
<?php
require '/var/www/config/database.php';
require '/var/www/html/endpoints/cleanup.php';

$result = cleanupOldData(getDBConnection());
echo json_encode($result, JSON_UNESCAPED_UNICODE), "\n";
exit($result['success'] ? 0 : 1);
PHP
status=$?

echo "$(date '+%Y-%m-%d %H:%M:%S %Z') fim (código $status)"
exit $status
