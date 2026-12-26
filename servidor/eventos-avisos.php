<?php
// Passo 108 (26/12): avisos automáticos dos eventos (regras em inc/eventos-avisos.php). Cron a cada 10 min, como www-data:
//   */10 * * * * www-data php /var/www/guia-novo/servidor/eventos-avisos.php >> /var/log/guia-novo-eventos-avisos.log 2>&1
// Conferir sem mandar nada:  php eventos-avisos.php --simular --agora="2026-12-27 15:30"
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/inc/eventos-avisos.php';

$op = getopt('', ['simular', 'agora:']);
$agora = isset($op['agora']) ? new DateTimeImmutable($op['agora']) : null;
$trava = fopen(sys_get_temp_dir() . '/guia-novo-eventos-avisos.lock', 'c');
if (!$trava || !flock($trava, LOCK_EX | LOCK_NB)) exit;   // a rodada anterior ainda está mandando
foreach (eventos_avisos_rodar($agora, isset($op['simular'])) as $l)
    if (isset($op['simular']) || !str_starts_with($l, 'fora do horário')) echo date('d/m H:i') . " $l\n";
