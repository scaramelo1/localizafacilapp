<?php
// Fila para seguir no Instagram (26/11, pedido do usuário). SEM robô: a página mostra um perfil por vez, a pessoa abre o
// Instagram, toca em Seguir com a própria mão e volta para marcar "Já segui". Automatizar o seguir vai contra as regras do
// Instagram e arrisca a conta @localizafacilapp. Um perfil por Instagram (rede com várias fichas aparece uma vez só).
// Progresso em $DADOS/instagram-seguir.json: {perfil: {s: 'seguido'|'pulado', em: timestamp}}. Ritmo sugerido: 15 por hora.
require __DIR__ . '/../../inc/admin.php';
require_once __DIR__ . '/../../inc/numeros.php';   // num()
$admin = exigir_admin();
const SEGUIR_POR_HORA = 15;
const SEGUIR_LIXO = ['invites', 'p', 'reel', 'reels', 'explore', 'accounts', 'stories', 'tv', 'instagram'];
$arq = config()['dados_dir'] . '/instagram-seguir.json';

/** Lê (e, com $mudar, grava) o progresso com trava, para dois celulares ao mesmo tempo não se atropelarem. */
function seguir_estado(string $arq, ?callable $mudar = null): array {
    $h = fopen($arq, 'c+');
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

$cidade = isset(CIDADES[$_GET['cidade'] ?? $_POST['cidade'] ?? '']) ? (string)($_GET['cidade'] ?? $_POST['cidade']) : '';
$voltar = 'admin/seguir-instagram.php' . ($cidade ? '?cidade=' . rawurlencode($cidade) : '');

if (e_post()) {
    exigir_post();
    $perfil = mb_strtolower(trim((string)($_POST['perfil'] ?? ''), " @\t"));
    $acao = (string)($_POST['acao'] ?? '');
    if ($perfil !== '' && in_array($acao, ['seguido', 'pulado', 'desfazer'], true)) {
        seguir_estado($arq, function (array $d) use ($perfil, $acao) {
            if ($acao === 'desfazer') unset($d[$perfil]); else $d[$perfil] = ['s' => $acao, 'em' => time()];
            return $d;
        });
        if ($acao !== 'desfazer') $_SESSION['seguir_ultimo'] = $perfil; else unset($_SESSION['seguir_ultimo']);
    }
    ir($voltar);
}

// perfis: um por Instagram; ordem = cidades na ordem do guia, Destaque primeiro, depois os mais conhecidos
$fichas = linhas('SELECT p.id, p.nome, p.cidade, p.tipo, c.nome AS area, ' . SQL_DESTAQUE . ' AS destaque, p.popularidade,
    LOWER(TRIM(LEADING "@" FROM TRIM(p.instagram))) AS perfil
    FROM profissionais p JOIN categorias c ON c.id = p.categoria_id
    WHERE ' . visivel() . " AND COALESCE(p.instagram, '') <> '' ORDER BY destaque DESC, p.popularidade + p.total_avaliacoes * 5 DESC, p.id");
$ordem_cid = array_flip(array_keys(CIDADES));
$perfis = [];
foreach ($fichas as $f) {
    if ($f['perfil'] === '' || in_array($f['perfil'], SEGUIR_LIXO, true)) continue;
    $perfis[$f['perfil']]['fichas'][] = $f;
    $perfis[$f['perfil']]['cidade'] ??= $f['cidade'];
}
uksort($perfis, fn($a, $b) => ($ordem_cid[$perfis[$a]['cidade']] ?? 99) <=> ($ordem_cid[$perfis[$b]['cidade']] ?? 99));   // estável no PHP 8

$estado = seguir_estado($arq);
$agora = time();
$feitos = fn(string $tipo, int $desde = 0) => count(array_filter($estado, fn($e) => $e['s'] === $tipo && $e['em'] >= $desde));
$na_hora = $feitos('seguido', $agora - 3600);
$hoje = $feitos('seguido', strtotime('today'));
$por_cidade = [];
foreach ($perfis as $pf => $x) {
    $c = $x['cidade'];
    $por_cidade[$c] ??= ['total' => 0, 'feitos' => 0];
    $por_cidade[$c]['total']++;
    if (isset($estado[$pf])) $por_cidade[$c]['feitos']++;
}
$proximo = null;
foreach ($perfis as $pf => $x) if (!isset($estado[$pf]) && ($cidade === '' || $x['cidade'] === $cidade)) { $proximo = $pf; break; }
$ultimo = $_SESSION['seguir_ultimo'] ?? null;
if ($ultimo !== null && !isset($estado[$ultimo])) $ultimo = null;

admin_inicio('Seguir no Instagram', $admin);
?>
<style>
  .seguir-cartao { background: #fff; border-radius: 22px; padding: 22px; box-shadow: 0 4px 18px rgba(0,0,0,.08); max-width: 560px; margin: 0 0 18px; }
  .seguir-cartao h2 { margin: 0 0 4px; font-size: 1.6rem; }
  .seguir-cartao .botoes { display: grid; gap: 10px; margin-top: 16px; }
  .seguir-cartao .botoes .botao { width: 100%; justify-content: center; font-size: 1.1rem; padding: 14px; }
  .seguir-insta { background: linear-gradient(45deg, #f58529, #dd2a7b, #8134af) !important; color: #fff !important; }
  .seguir-ritmo { font-weight: 800; }
</style>
<h1>📸 Seguir no Instagram</h1>
<p class="discreto">Um perfil por vez: toque em <b>Abrir o Instagram</b>, siga com a sua mão e volte para marcar <b>Já segui</b>.
  Sem robô, para não arriscar a conta. Ritmo seguro: até <?= SEGUIR_POR_HORA ?> por hora.</p>

<p class="seguir-ritmo">Última hora: <?= $na_hora ?>/<?= SEGUIR_POR_HORA ?> · Hoje: <?= $hoje ?> · Total: <?= num($feitos('seguido')) ?> seguidos
  <?= $feitos('pulado') ? ' · ' . $feitos('pulado') . ' pulados' : '' ?> de <?= num(count($perfis)) ?> perfis</p>
<?php if ($na_hora >= SEGUIR_POR_HORA): ?>
  <div class="aviso erro">Você já seguiu <?= $na_hora ?> na última hora. Faça uma pausa: o Instagram desconfia de muitas seguidas em pouco tempo.</div>
<?php endif ?>

<p>Cidade: <a href="?"><?= $cidade === '' ? '<strong>Todas</strong>' : 'Todas' ?></a>
  <?php foreach (CIDADES as $s => $c): $pc = $por_cidade[$s] ?? ['total' => 0, 'feitos' => 0]; ?> · <a href="?cidade=<?= h($s) ?>"><?= $s === $cidade ? '<strong>' . h($c[0]) . '</strong>' : h($c[0]) ?></a>
  <span class="discreto">(<?= $pc['feitos'] ?>/<?= $pc['total'] ?>)</span><?php endforeach ?></p>

<?php if (!$proximo): ?>
  <div class="aviso ok">Pronto! Todos os perfis <?= $cidade ? 'de ' . h(CIDADES[$cidade][0]) . ' ' : '' ?>já foram seguidos ou pulados. 🎉</div>
<?php else: $x = $perfis[$proximo]; $f0 = $x['fichas'][0]; ?>
  <div class="seguir-cartao">
    <p class="discreto" style="margin:0"><?= h(CIDADES[$x['cidade']][0]) ?> · <?= h($f0['tipo'] ?: $f0['area']) ?><?= $f0['destaque'] ? ' · ⭐ Destaque' : '' ?></p>
    <h2><?= h($f0['nome']) ?></h2>
    <p style="margin:0">@<?= h($proximo) ?><?= count($x['fichas']) > 1 ? ' <span class="discreto">· ' . count($x['fichas']) . ' fichas com este perfil</span>' : '' ?></p>
    <div class="botoes">
      <a class="botao seguir-insta" href="https://instagram.com/<?= h(rawurlencode($proximo)) ?>" target="_blank" rel="noopener">1. Abrir o Instagram</a>
      <form method="post"><?= campo_csrf() ?><input type="hidden" name="perfil" value="<?= h($proximo) ?>"><input type="hidden" name="cidade" value="<?= h($cidade) ?>">
        <button class="botao" name="acao" value="seguido" style="width:100%">2. ✅ Já segui, próximo</button></form>
      <form method="post"><?= campo_csrf() ?><input type="hidden" name="perfil" value="<?= h($proximo) ?>"><input type="hidden" name="cidade" value="<?= h($cidade) ?>">
        <button class="botao contorno" name="acao" value="pulado" style="width:100%">Pular (perfil errado ou não existe)</button></form>
    </div>
    <p class="discreto" style="margin:12px 0 0"><a href="<?= h(url_publica(caminho_ficha((int)$f0['id'], $f0['nome'], $f0['cidade']))) ?>" target="_blank" rel="noopener">Ver a ficha no site</a></p>
  </div>
<?php endif ?>

<?php if ($ultimo): ?>
  <form method="post"><?= campo_csrf() ?><input type="hidden" name="perfil" value="<?= h($ultimo) ?>"><input type="hidden" name="cidade" value="<?= h($cidade) ?>">
    <p class="discreto">Marcou errado? Último: @<?= h($ultimo) ?> (<?= $estado[$ultimo]['s'] === 'seguido' ? 'seguido' : 'pulado' ?>)
    <button class="botao contorno pequeno" name="acao" value="desfazer">Desfazer</button></p></form>
<?php endif ?>
<?php admin_fim();
