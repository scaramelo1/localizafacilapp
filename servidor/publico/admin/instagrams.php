<?php
// Comércios com Instagram nas cidades ligadas (26/11, pedido do usuário), por cidade, com CSV. Em cada linha: "Abrir"
// (o @ do Instagram virou botão), "Já segui" e "Pular", feitos à mão (sem robô: seguir automático vai contra as regras
// do Instagram). A marca é por perfil: rede com várias fichas (🔁) fica marcada em todas. Progresso em inc/instagram-seguir.php.
require __DIR__ . '/../../inc/admin.php';
require_once __DIR__ . '/../../inc/numeros.php';   // num()
require_once __DIR__ . '/../../inc/instagram-seguir.php';
$admin = exigir_admin();

// marcar sem recarregar a página (fetch): responde o estado do perfil e os números
if (e_post()) {
    exigir_post();
    $perfil = mb_strtolower(trim((string)($_POST['perfil'] ?? ''), " @\t"));
    $estado = seguir_marcar($perfil, (string)($_POST['acao'] ?? ''));
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['perfil' => $perfil, 's' => $estado[$perfil]['s'] ?? null, 'n' => seguir_numeros($estado)]);
    exit;
}

$cidade = isset(CIDADES[$_GET['cidade'] ?? '']) ? (string)$_GET['cidade'] : '';
$so_faltam = ($_GET['faltam'] ?? '') === '1';
$lista = linhas('SELECT p.id, p.nome, p.cidade, p.tipo, c.nome AS area, TRIM(LEADING "@" FROM TRIM(p.instagram)) AS insta
    FROM profissionais p JOIN categorias c ON c.id = p.categoria_id
    WHERE ' . visivel($cidade !== '' ? $cidade : null) . " AND COALESCE(p.instagram, '') <> '' ORDER BY p.cidade, p.nome");
$lista = array_values(array_filter($lista, fn($l) => $l['insta'] !== '' && !in_array(mb_strtolower($l['insta']), INSTAGRAM_LIXO, true)));
$repetidos = array_filter(array_count_values(array_map(fn($l) => mb_strtolower($l['insta']), $lista)), fn($n) => $n > 1);
$estado = seguir_estado();
$n = seguir_numeros($estado);

if (($_GET['baixar'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="instagram-comercios' . ($cidade ? "-$cidade" : '') . '-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Cidade', 'Comércio', 'Área', 'Tipo', 'Instagram', 'Link do Instagram', 'Ficha no site', 'Mesmo perfil em outras fichas', 'Situação'], ';');
    foreach ($lista as $l) fputcsv($out, [nome_cidade($l['cidade']), $l['nome'], $l['area'], $l['tipo'], '@' . $l['insta'],
        'https://instagram.com/' . $l['insta'], url_publica(caminho_ficha((int)$l['id'], $l['nome'], $l['cidade'])),
        isset($repetidos[mb_strtolower($l['insta'])]) ? 'Sim' : '', ['seguido' => 'Seguido', 'pulado' => 'Pulado'][$estado[mb_strtolower($l['insta'])]['s'] ?? ''] ?? ''], ';');
    exit;
}
$total = count($lista);
if ($so_faltam) $lista = array_values(array_filter($lista, fn($l) => !isset($estado[mb_strtolower($l['insta'])])));
$por_cidade = [];
foreach ($lista as $l) $por_cidade[$l['cidade']][] = $l;
$link = fn(array $m) => '?' . http_build_query(array_filter(array_merge(['cidade' => $cidade, 'faltam' => $so_faltam ? '1' : ''], $m)));

admin_inicio('Comércios com Instagram', $admin);
?>
<style>
  .ig-tabela td { vertical-align: middle; }
  .ig-acoes { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
  .ig-acoes .botao { min-height: 0; padding: 7px 12px; font-size: .9rem; }
  .ig-abrir { background: linear-gradient(45deg, #f58529, #dd2a7b, #8134af) !important; color: #fff !important; }
  .ig-situacao { font-weight: 800; font-size: .9rem; }
  tr.ig-seguido td { background: #e9f6ee; }
  tr.ig-pulado td { background: #f3f3f3; color: #888; }
  tr.ig-seguido .ig-marcar, tr.ig-pulado .ig-marcar { display: none; }
  tr:not(.ig-seguido):not(.ig-pulado) .ig-desfazer { display: none; }
  .ig-ritmo { position: sticky; top: 84px; z-index: 5; background: #fff; border-radius: 14px; padding: 10px 14px; box-shadow: 0 2px 10px rgba(0,0,0,.08); font-weight: 800; }
  .ig-ritmo.passou { background: #fde8e7; color: #b3261e; }
</style>
<h1>📸 Comércios com Instagram</h1>
<p class="discreto">Fichas ativas das cidades ligadas que têm Instagram. 🔁 = o mesmo perfil está em mais de uma ficha (rede ou franquia).
  Toque em <b>Abrir</b>, siga com a sua mão no Instagram e volte para marcar <b>Já segui</b>. Ritmo seguro: até <?= SEGUIR_POR_HORA ?> por hora.</p>
<p><a href="<?= h($link(['cidade' => ''])) ?>"><?= $cidade === '' ? '<strong>Todas</strong>' : 'Todas' ?></a>
  <?php foreach (CIDADES as $s => $c): ?> · <a href="<?= h($link(['cidade' => $s])) ?>"><?= $s === $cidade ? '<strong>' . h($c[0]) . '</strong>' : h($c[0]) ?></a><?php endforeach ?></p>
<p><strong><?= num($total) ?></strong> comércios ·
  <?= $so_faltam ? '<a href="' . h($link(['faltam' => ''])) . '">Mostrar todos</a>' : '<a href="' . h($link(['faltam' => '1'])) . '">Só os que faltam seguir</a>' ?>
  <a class="botao pequeno" href="<?= h($link(['baixar' => 'csv', 'faltam' => ''])) ?>">Baixar planilha (CSV)</a></p>
<p class="ig-ritmo<?= $n['hora'] >= SEGUIR_POR_HORA ? ' passou' : '' ?>" id="ig-ritmo"></p>

<?php foreach ($por_cidade as $cid => $itens): ?>
<h2><?= h(nome_cidade($cid)) ?> (<?= num(count($itens)) ?>)</h2>
<div class="tabela"><table class="ig-tabela">
  <tr><th>Comércio</th><th>Instagram</th></tr>
  <?php foreach ($itens as $l): $pf = mb_strtolower($l['insta']); $st = $estado[$pf]['s'] ?? ''; ?>
  <tr data-perfil="<?= h($pf) ?>" class="<?= $st ? 'ig-' . $st : '' ?>">
    <td><a href="<?= h(url_publica(caminho_ficha((int)$l['id'], $l['nome'], $l['cidade']))) ?>" target="_blank" rel="noopener"><?= h($l['nome']) ?></a><?= isset($repetidos[$pf]) ? ' 🔁' : '' ?></td>
    <td><div class="ig-acoes">
      <a class="botao ig-abrir" href="https://instagram.com/<?= h(rawurlencode($l['insta'])) ?>" target="_blank" rel="noopener">Abrir @<?= h($l['insta']) ?></a>
      <button type="button" class="botao ig-marcar" data-acao="seguido">✅ Já segui</button>
      <button type="button" class="botao contorno ig-marcar" data-acao="pulado">Pular</button>
      <span class="ig-situacao ig-desfazer"><span class="ig-texto"><?= $st === 'seguido' ? '✅ Seguido' : ($st === 'pulado' ? 'Pulado' : '') ?></span>
        <button type="button" class="botao contorno" data-acao="desfazer">Desfazer</button></span>
    </div></td></tr>
  <?php endforeach ?>
</table></div>
<?php endforeach ?>
<script>
(function () {
  var csrf = <?= json_encode(csrf()) ?>, limite = <?= SEGUIR_POR_HORA ?>, ritmo = document.getElementById('ig-ritmo');
  function mostrar(n) {
    ritmo.textContent = 'Última hora: ' + n.hora + '/' + limite + ' · Hoje: ' + n.hoje + ' · Total: ' + n.seguidos + ' seguidos'
      + (n.pulados ? ' · ' + n.pulados + ' pulados' : '') + (n.hora >= limite ? ' · Pausa: o Instagram desconfia de muitas seguidas em pouco tempo' : '');
    ritmo.classList.toggle('passou', n.hora >= limite);
  }
  mostrar(<?= json_encode($n) ?>);
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('button[data-acao]'); if (!b) return;
    var tr = b.closest('tr'), perfil = tr.getAttribute('data-perfil'), corpo = new FormData();
    corpo.append('perfil', perfil); corpo.append('acao', b.getAttribute('data-acao')); corpo.append('csrf', csrf);
    b.disabled = true;
    fetch(location.pathname, { method: 'POST', body: corpo, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
      // a marca é por perfil: atualiza todas as linhas com o mesmo Instagram (rede/franquia)
      document.querySelectorAll('tr[data-perfil="' + CSS.escape(j.perfil) + '"]').forEach(function (l) {
        l.className = j.s ? 'ig-' + j.s : '';
        l.querySelector('.ig-texto').textContent = j.s === 'seguido' ? '✅ Seguido' : (j.s === 'pulado' ? 'Pulado' : '');
      });
      mostrar(j.n);
    }).catch(function () { alert('Não deu para salvar. Confira a internet e tente de novo.'); }).finally(function () { b.disabled = false; });
  });
})();
</script>
<?php admin_fim();
