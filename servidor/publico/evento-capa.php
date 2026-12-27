<?php
// Capa automática do evento sem cartaz (27/12, passo 115): evento-capa.php?id=<n>&v=<marca>. Gera com
// servidor/evento-capa.py (Pillow) na 1ª vez e de novo quando título, data, hora, local ou entrada mudam (a marca e o
// nome do arquivo vêm desses dados); guarda em <dados_dir>/eventos-capas/. Evento com cartaz: manda para o cartaz.
require __DIR__ . '/../inc/base.php';
require_once __DIR__ . '/../inc/eventos.php';

$e = evento((int)($_GET['id'] ?? 0));
if (!$e || !$e['visivel']) { http_response_code(404); exit; }
if ($e['imagem']) { header('Location: ' . foto_url($e['imagem']), true, 302); exit; }
$d = evento_capa_dados($e);
$dir = rtrim((string)(config()['dados_dir'] ?? '/var/lib/guia-novo'), '/') . '/eventos-capas';
$arq = $dir . '/' . (int)$e['id'] . '-' . substr(md5(json_encode($d, JSON_UNESCAPED_UNICODE)), 0, 10) . '.jpg';
if (!is_file($arq)) {
    @mkdir($dir, 0750, true);
    $trava = @fopen("$dir/.trava", 'c');
    if ($trava && flock($trava, LOCK_EX)) {
        clearstatcache(true, $arq);
        if (!is_file($arq)) {
            foreach (glob($dir . '/' . (int)$e['id'] . '-*.jpg') ?: [] as $velha) @unlink($velha);   // capa de antes da mudança
            exec('python3 ' . escapeshellarg(__DIR__ . '/../evento-capa.py') . ' ' . escapeshellarg($arq) . ' '
                . implode(' ', array_map('escapeshellarg', array_values($d))) . ' 2>&1', $saida, $erro);
            if ($erro) error_log('evento-capa.php: ' . implode(' ', $saida));
        }
        flock($trava, LOCK_UN);
    }
}
if (!is_file($arq)) { header('Location: ' . url_publica('og.php?c=' . rawurlencode($e['cidade'])), true, 302); exit; }
header('Content-Type: image/jpeg');
header('Cache-Control: public, max-age=86400');
header('Content-Length: ' . filesize($arq));
readfile($arq);
