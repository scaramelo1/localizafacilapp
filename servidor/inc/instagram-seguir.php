<?php
// Progresso de seguir os comércios no Instagram (26/11): feito à mão na lista /admin/instagrams.php (e na fila
// /admin/seguir-instagram.php). Sem robô: seguir automático vai contra as regras do Instagram e arrisca a conta.
// Arquivo $DADOS/instagram-seguir.json: {perfil em minúsculas: {s: 'seguido'|'pulado', em: timestamp}}.
declare(strict_types=1);

const SEGUIR_POR_HORA = 15;
/** "Instagram" que não é perfil de loja (link quebrado ou da própria rede, tirado dos sites). */
const INSTAGRAM_LIXO = ['invites', 'p', 'reel', 'reels', 'explore', 'accounts', 'stories', 'tv', 'instagram', 'whatsapp', 'facebook', 'meta'];

function seguir_arquivo(): string { return config()['dados_dir'] . '/instagram-seguir.json'; }

/** Lê (e, com $mudar, grava) o progresso com trava, para dois aparelhos ao mesmo tempo não se atropelarem. */
function seguir_estado(?callable $mudar = null): array {
    $h = @fopen(seguir_arquivo(), 'c+');
    if (!$h) return [];
    flock($h, $mudar ? LOCK_EX : LOCK_SH);
    $d = json_decode((string)stream_get_contents($h), true);
    $d = is_array($d) ? $d : [];
    if ($mudar) {
        $d = $mudar($d);
        ftruncate($h, 0); rewind($h); fwrite($h, json_encode($d, JSON_UNESCAPED_UNICODE));
    }
    flock($h, LOCK_UN); fclose($h);
    return $d;
}
/** Marca 'seguido' ou 'pulado', ou tira a marca ('desfazer'). Devolve o estado novo. */
function seguir_marcar(string $perfil, string $acao): array {
    $perfil = mb_strtolower(trim($perfil, " @\t"));
    if ($perfil === '' || !in_array($acao, ['seguido', 'pulado', 'desfazer'], true)) return seguir_estado();
    return seguir_estado(function (array $d) use ($perfil, $acao) {
        if ($acao === 'desfazer') unset($d[$perfil]); else $d[$perfil] = ['s' => $acao, 'em' => time()];
        return $d;
    });
}
/** Contagem: seguidos na última hora, hoje, total e pulados. */
function seguir_numeros(array $estado): array {
    $r = ['hora' => 0, 'hoje' => 0, 'seguidos' => 0, 'pulados' => 0];
    $h = time() - 3600; $d = strtotime('today');
    foreach ($estado as $e) {
        if ($e['s'] === 'pulado') { $r['pulados']++; continue; }
        $r['seguidos']++;
        if ($e['em'] >= $h) $r['hora']++;
        if ($e['em'] >= $d) $r['hoje']++;
    }
    return $r;
}
