<?php
// Comércios com Instagram nas cidades ligadas (26/11, pedido do usuário): link do Instagram e da ficha, por cidade, com CSV.
// O mesmo perfil em várias fichas (rede, franquia) aparece marcado; "invites" (link quebrado tirado de sites) fica de fora.
require __DIR__ . '/../../inc/admin.php';
require_once __DIR__ . '/../../inc/numeros.php';   // num()
$admin = exigir_admin();
const INSTAGRAM_LIXO = ['invites', 'p', 'reel', 'reels', 'explore', 'accounts', 'stories', 'tv', 'instagram'];

$cidade = isset(CIDADES[$_GET['cidade'] ?? '']) ? (string)$_GET['cidade'] : '';
$lista = linhas('SELECT p.id, p.nome, p.cidade, p.tipo, c.nome AS area, TRIM(LEADING "@" FROM TRIM(p.instagram)) AS insta
    FROM profissionais p JOIN categorias c ON c.id = p.categoria_id
    WHERE ' . visivel($cidade !== '' ? $cidade : null) . " AND COALESCE(p.instagram, '') <> '' ORDER BY p.cidade, p.nome");
$lista = array_values(array_filter($lista, fn($l) => $l['insta'] !== '' && !in_array(mb_strtolower($l['insta']), INSTAGRAM_LIXO, true)));
$repetidos = array_filter(array_count_values(array_map(fn($l) => mb_strtolower($l['insta']), $lista)), fn($n) => $n > 1);

if (($_GET['baixar'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="instagram-comercios' . ($cidade ? "-$cidade" : '') . '-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Cidade', 'Comércio', 'Área', 'Tipo', 'Instagram', 'Link do Instagram', 'Ficha no site', 'Mesmo perfil em outras fichas'], ';');
    foreach ($lista as $l) fputcsv($out, [nome_cidade($l['cidade']), $l['nome'], $l['area'], $l['tipo'], '@' . $l['insta'],
        'https://instagram.com/' . $l['insta'], url_publica(caminho_ficha((int)$l['id'], $l['nome'], $l['cidade'])),
        isset($repetidos[mb_strtolower($l['insta'])]) ? 'Sim' : ''], ';');
    exit;
}
$por_cidade = [];
foreach ($lista as $l) $por_cidade[$l['cidade']][] = $l;

admin_inicio('Comércios com Instagram', $admin);
?>
<h1>📸 Comércios com Instagram</h1>
<p class="discreto">Fichas ativas das cidades ligadas que têm Instagram. 🔁 = o mesmo perfil está em mais de uma ficha (rede ou franquia).</p>
<p><a href="?">Todas</a><?php foreach (CIDADES as $s => $c): ?> · <a href="?cidade=<?= h($s) ?>"><?= $s === $cidade ? '<strong>' . h($c[0]) . '</strong>' : h($c[0]) ?></a><?php endforeach ?></p>
<p><strong><?= num(count($lista)) ?></strong> comércios
  <a class="botao pequeno" href="?<?= h(http_build_query(array_filter(['cidade' => $cidade, 'baixar' => 'csv']))) ?>">Baixar planilha (CSV)</a></p>
<?php foreach ($por_cidade as $cid => $itens): ?>
<h2><?= h(nome_cidade($cid)) ?> (<?= num(count($itens)) ?>)</h2>
<div class="tabela"><table>
  <tr><th>Comércio</th><th>Área / tipo</th><th>Instagram</th></tr>
  <?php foreach ($itens as $l): ?>
  <tr><td><a href="<?= h(url_publica(caminho_ficha((int)$l['id'], $l['nome'], $l['cidade']))) ?>" target="_blank" rel="noopener"><?= h($l['nome']) ?></a></td>
    <td class="discreto"><?= h($l['tipo'] ?: $l['area']) ?></td>
    <td><a href="https://instagram.com/<?= h(rawurlencode($l['insta'])) ?>" target="_blank" rel="noopener">@<?= h($l['insta']) ?></a><?= isset($repetidos[mb_strtolower($l['insta'])]) ? ' 🔁' : '' ?></td></tr>
  <?php endforeach ?>
</table></div>
<?php endforeach ?>
<?php admin_fim();
