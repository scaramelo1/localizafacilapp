<?php
// 12/12/2026 (passo 100): plano "4 semanas para trazer moradores de São João". A consulta de toda segunda numa página só:
// visitas e toques da cidade por semana (seg a dom), com a meta de cada semana, e de onde vieram (Google, QR, vídeo...).
// Visitas = entradas no site (entradas_hora, sem o pré-carregamento do Chrome) com a cidade; quem entrou pela inicial
// ganha a cidade da 1ª página de cidade ou ficha que abriu (entrada_dar_cidade, desde 12/12).
// Toques = WhatsApp, Ligar e Como chegar em fichas da cidade (contatos), separados em site e app.
require __DIR__ . '/../../inc/admin.php';
require_once __DIR__ . '/../../inc/web.php';
$admin = exigir_admin();
exigir_numeros_prontos();

$cidade = isset(TODAS_CIDADES[$_GET['cidade'] ?? '']) ? (string)$_GET['cidade'] : 'sao-joao';
const CAMPANHA_METAS = [   // segunda da semana => [visitas, toques] (PDF do plano)
    '2026-12-14' => [20, 3], '2026-12-21' => [40, 6], '2026-12-28' => [120, 18], '2027-01-04' => [250, 35],
];
const TOQUES = ['whatsapp', 'ligar', 'mapa'];
$in = fn(array $l) => implode(',', array_fill(0, count($l), '?'));

// semanas: da segunda 4 semanas antes do plano até a semana atual
$seg_atual = date('Y-m-d', strtotime('monday this week'));
$semanas = [];
for ($s = '2026-11-16'; $s <= $seg_atual; $s = date('Y-m-d', strtotime("$s +7 days"))) $semanas[$s] = ['vis' => 0, 'toq_site' => 0, 'toq_app' => 0];
$ini = array_key_first($semanas);

foreach (linhas("SELECT DATE_SUB(DATE(quando), INTERVAL WEEKDAY(quando) DAY) AS seg, COUNT(*) AS t FROM entradas_hora
    WHERE quando >= ? AND cidade = ? AND pre <> 1 GROUP BY seg", ["$ini 00:00:00", $cidade]) as $l)
    if (isset($semanas[$l['seg']])) $semanas[$l['seg']]['vis'] = (int)$l['t'];
foreach (linhas("SELECT DATE_SUB(k.dia, INTERVAL WEEKDAY(k.dia) DAY) AS seg, k.origem IN (" . $in(ORIGENS_SITE) . ") AS site, SUM(k.total) AS t
    FROM contatos k JOIN profissionais p ON p.id = k.profissional_id
    WHERE k.dia >= ? AND p.cidade = ? AND k.tipo IN (" . $in(TOQUES) . ") GROUP BY seg, site", [...ORIGENS_SITE, $ini, $cidade, ...TOQUES]) as $l)
    if (isset($semanas[$l['seg']])) $semanas[$l['seg']][$l['site'] ? 'toq_site' : 'toq_app'] += (int)$l['t'];

// de onde vieram: últimos 28 dias (ou desde a data escolhida)
$desde = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['desde'] ?? '')) ? (string)$_GET['desde'] : date('Y-m-d', strtotime('-27 days'));
$origens = [];
foreach (linhas('SELECT origem, COUNT(*) AS t FROM entradas_hora WHERE quando >= ? AND cidade = ? AND pre <> 1 GROUP BY origem',
    ["$desde 00:00:00", $cidade]) as $l) $origens[$l['origem']]['vis'] = (int)$l['t'];
foreach (linhas('SELECT k.origem, SUM(k.total) AS t FROM contatos k JOIN profissionais p ON p.id = k.profissional_id
    WHERE k.dia >= ? AND p.cidade = ? AND k.tipo IN (' . $in(TOQUES) . ') GROUP BY k.origem', [$desde, $cidade, ...TOQUES]) as $l)
    $origens[$l['origem']]['toq'] = (int)$l['t'];
uasort($origens, fn($a, $b) => (($b['toq'] ?? 0) <=> ($a['toq'] ?? 0)) ?: (($b['vis'] ?? 0) <=> ($a['vis'] ?? 0)));
$sem_cidade = (int)valor('SELECT COUNT(*) FROM entradas_hora WHERE quando >= ? AND cidade IS NULL AND pre <> 1', ["$desde 00:00:00"]);

// páginas urgentes e marcas de origem (para copiar)
$links = [];
foreach (urgentes_da_cidade($cidade) as $slug => $u) $links[] = [$u['nome'], web_absoluta(url_urgente($cidade, $slug))];
$base_cidade = web_absoluta(url_cidade($cidade));

admin_inicio('Campanha ' . nome_cidade($cidade), $admin);
?>
<p><a href="numeros.php?cidade=<?= h($cidade) ?>">&larr; Números</a></p>
<h1>Campanha: moradores de <?= h(nome_cidade($cidade)) ?></h1>
<form method="get" class="filtros-numeros">
  <label>Cidade <select name="cidade" onchange="this.form.submit()">
    <?php foreach (TODAS_CIDADES as $slug => $c): ?><option value="<?= h($slug) ?>"<?= $slug === $cidade ? ' selected' : '' ?>><?= h($c[0]) ?></option><?php endforeach ?>
  </select></label>
</form>
<p class="discreto">Visitas = pessoas que chegaram ao site e abriram uma página da cidade (sem o Chrome pré-carregando). Toques = WhatsApp, Ligar
  e Como chegar em fichas da cidade. A semana vai de segunda a domingo; a semana atual ainda não acabou.</p>

<h2>Semana a semana</h2>
<div class="tabela"><table>
  <tr><th>Semana</th><th>Visitas</th><th>Meta</th><th>Toques no site</th><th>Toques no app</th><th>Meta de toques</th></tr>
  <?php foreach ($semanas as $seg => $l): $meta = $cidade === 'sao-joao' ? (CAMPANHA_METAS[$seg] ?? null) : null;
    $ok = $meta && $l['vis'] >= $meta[0]; ?>
  <tr<?= $seg === $seg_atual ? ' style="font-weight:600"' : '' ?>>
    <td><?= date('d/m', strtotime($seg)) ?> a <?= date('d/m', strtotime("$seg +6 days")) ?><?= $seg === $seg_atual ? ' (agora)' : '' ?></td>
    <td><?= num($l['vis']) ?></td>
    <td><?= $meta ? num($meta[0]) . ($seg < $seg_atual ? ($ok ? ' ✅' : ' ❌') : '') : '—' ?></td>
    <td><?= num($l['toq_site']) ?></td><td><?= num($l['toq_app']) ?></td>
    <td><?= $meta ? num($meta[1]) . ($seg < $seg_atual ? (($l['toq_site'] + $l['toq_app']) >= $meta[1] ? ' ✅' : ' ❌') : '') : '—' ?></td>
  </tr>
  <?php endforeach ?>
</table></div>
<p class="discreto">Antes de 12/12 quem entrava pela página inicial ficava sem cidade; por isso as semanas antigas contam um pouco menos.</p>

<h2>De onde vieram <small class="discreto">desde <?= date('d/m', strtotime($desde)) ?></small></h2>
<div class="tabela"><table>
  <tr><th>Origem</th><th>Visitas</th><th>Toques</th></tr>
  <?php foreach ($origens as $o => $l): ?>
  <tr><td><?= h(ORIGENS[$o] ?? $o) ?><?= in_array($o, ORIGENS_SITE, true) ? '' : ' <span class="discreto">(app)</span>' ?></td>
    <td><?= isset($l['vis']) ? num($l['vis']) : '—' ?></td><td><?= num($l['toq'] ?? 0) ?></td></tr>
  <?php endforeach ?>
  <?php if (!$origens): ?><tr><td colspan="3">Nada ainda.</td></tr><?php endif ?>
</table></div>
<p class="discreto"><?= num($sem_cidade) ?> visitas no período ficaram sem cidade (todas as cidades juntas): a pessoa saiu sem abrir nenhuma página de cidade.</p>

<h2>Links marcados para divulgar</h2>
<p class="discreto">Use o link com a marca certa em cada lugar, para a tabela de cima separar de onde veio. Marcas: qr (adesivo), video1 a video6,
  comercio (link que o comércio põe no status), anuncio. Funciona em qualquer página do site, inclusive na ficha (…/c/nome-123?origem=comercio).</p>
<div class="tabela"><table>
  <tr><th>Página</th><th>Link</th></tr>
  <tr><td>Cidade (adesivo)</td><td><code><?= h($base_cidade) ?>?origem=qr</code></td></tr>
  <?php foreach ($links as $i => [$nome, $url]): ?>
  <tr><td><?= h($nome) ?></td><td><code><?= h($url) ?>?origem=video<?= $i + 1 ?></code></td></tr>
  <?php endforeach ?>
</table></div>
<?php admin_fim();
