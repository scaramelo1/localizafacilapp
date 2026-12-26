<?php
/**
 * 26/12/2026 (passo 110, pedido do usuário): notificação no celular quando sai versão nova do app (mudança 054).
 * Quando a versão da Play é informada em /admin/app.php (versao_play(), inc/apk.php), o cron (versao-aviso.php, 10 em
 * 10 min) manda UMA vez "Nova versão do Localiza Fácil" para os aparelhos desatualizados, entre 9h e 21h, e um
 * lembrete 7 dias depois para quem ainda não atualizou. O texto pode levar "o que tem de novo" (versao-novidades.txt).
 * Desatualizado = avisos_publico.versao mais velha que a da Play, ou NULL (o app só manda a versão a partir da 1.20.0;
 * NULL é 1.19 ou mais velho, ou quem ainda não abriu o app novo).
 * Toque: app até 1.19 abre e mostra o "Atualizar" que já existia (src/versao.ts); 1.20.0 em diante abre a Play direto.
 */
declare(strict_types=1);
require_once __DIR__ . '/apk.php';
require_once __DIR__ . '/avisos.php';

const VERSAO_LEMBRETE_DIAS = 7;

function versao_aviso_pronto(): bool {
    static $ok = null;
    try { return $ok ??= (bool)valor("SELECT 1 FROM migracoes WHERE nome = '054-versao-aparelho.sql'"); } catch (Throwable) { return $ok = false; }
}
function versao_novidades(): string { return trim((string)@file_get_contents(apk_dir() . '/versao-novidades.txt')); }
function salvar_versao_novidades(string $t): bool {
    if (!is_dir(apk_dir())) @mkdir(apk_dir(), 0750, true);
    return @file_put_contents(apk_dir() . '/versao-novidades.txt', mb_substr(trim(preg_replace('/\s+/u', ' ', $t)), 0, 110)) !== false;
}
/** Aparelhos com versão mais velha que $v (ou sem versão conhecida). */
function versao_tokens_desatualizados(string $v): array {
    $r = [];
    foreach (linhas('SELECT token, versao FROM avisos_publico') as $l)
        if ($l['versao'] === null || $l['versao'] === '' || version_compare((string)$l['versao'], $v, '<')) $r[] = $l['token'];
    return array_values(array_unique($r));
}
function versao_texto(string $v, string $tipo): array {
    $nov = versao_novidades();
    if ($tipo === 'lembrete') return ['📲 Seu Localiza Fácil está desatualizado', ($nov !== '' ? "Na versão $v: $nov. " : "A versão $v já está na Play Store. ") . 'Toque para atualizar.'];
    return ['📲 Nova versão do Localiza Fácil', ($nov !== '' ? "Chegou a versão $v: $nov. " : "Chegou a versão $v com novidades. ") . 'Toque para atualizar pela Play Store.'];
}
function versao_dados_toque(): array { return ['tela' => 'atualizar', 'pacote' => PACOTE_ANDROID]; }

/** Roda uma vez (cron). $simular = só diz o que faria. */
function versao_aviso_rodar(?DateTimeImmutable $agora = null, bool $simular = false): array {
    if (!versao_aviso_pronto()) return ['falta a mudança 054'];
    $agora ??= new DateTimeImmutable();
    $v = versao_play();
    if ($v === null) return [];
    $h = (int)$agora->format('G');
    if ($h < 9 || $h >= 21) return [];
    $nova = linha("SELECT * FROM versao_avisos WHERE versao = ? AND tipo = 'nova'", [$v]);
    $tipo = null;
    if (!$nova) $tipo = 'nova';
    elseif (new DateTimeImmutable($nova['criado_em']) <= $agora->modify('-' . VERSAO_LEMBRETE_DIAS . ' days')
        && !valor("SELECT 1 FROM versao_avisos WHERE versao = ? AND tipo = 'lembrete'", [$v])) $tipo = 'lembrete';
    if (!$tipo) return [];
    $tokens = versao_tokens_desatualizados($v);
    [$titulo, $texto] = versao_texto($v, $tipo);
    if ($simular) return ["MANDARIA ($tipo) para " . count($tokens) . " aparelho(s): $titulo · $texto"];
    [$ok, $falhas] = $tokens ? expo_enviar($tokens, $titulo, $texto, versao_dados_toque(), 'novidades') : [0, 0];
    inserir('versao_avisos', ['versao' => $v, 'tipo' => $tipo, 'titulo' => $titulo, 'texto' => mb_substr($texto, 0, 200),
        'aparelhos' => count($tokens), 'entregues' => $ok, 'criado_em' => $agora->format('Y-m-d H:i:s')]);
    return ["versão $v ($tipo): $ok de " . count($tokens) . ($falhas ? " ($falhas falha(s))" : '')];
}

/** Teste só nos aparelhos da conta do admin. */
function versao_aviso_teste(array $admin): int {
    $u = valor('SELECT id FROM usuarios WHERE email = ?', [mb_strtolower((string)$admin['email'])]);
    if (!$u) return 0;
    [$titulo, $texto] = versao_texto(versao_play() ?? '1.20.0', 'nova');
    return avisar_usuario((int)$u, $titulo . ' (teste)', $texto, versao_dados_toque());
}
function versao_avisos_lista(): array { return versao_aviso_pronto() ? linhas('SELECT * FROM versao_avisos ORDER BY id DESC LIMIT 10') : []; }
