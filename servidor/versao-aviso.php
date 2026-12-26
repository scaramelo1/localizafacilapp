<?php
// Passo 110 (26/12): notificação de versão nova do app (regras em inc/versao-aviso.php). Cron a cada 10 min, como www-data.
//   php versao-aviso.php --simular [--agora="2026-12-27 10:00"]   mostra o que faria, sem mandar
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/inc/versao-aviso.php';
$op = getopt('', ['simular', 'agora:']);
foreach (versao_aviso_rodar(isset($op['agora']) ? new DateTimeImmutable($op['agora']) : null, isset($op['simular'])) as $l) echo date('d/m H:i') . " $l\n";
