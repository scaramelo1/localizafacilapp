<?php
// Comércios com Instagram nas cidades ligadas (26/11, pedido do usuário), por cidade, com CSV. Em cada linha: "Abrir"
// (o @ do Instagram virou botão), "Já segui" e "Pular", feitos à mão (sem robô: seguir automático vai contra as regras
// do Instagram). A marca é por perfil: rede com várias fichas (🔁) fica marcada em todas. Progresso em inc/instagram-seguir.php.
require __DIR__ . '/../../inc/admin.php';
require_once __DIR__ . '/../../inc/numeros.php';   // num()
require_once __DIR__ . '/../../inc/instagram-seguir.php';
require_once __DIR__ . '/../../inc/apk.php';   // PACOTE_ANDROID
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
// 26/11 (pedido do usuário): seguidos e pulados saem da lista; "?todos=1" mostra também os já feitos (para desfazer)
$so_faltam = ($_GET['todos'] ?? '') !== '1';
// 26/11 (pedido do usuário): os melhores primeiro, igual ao "Quem chamar hoje": vistas dos últimos 30 dias + 3 x pedidos de
// informação, depois contatos; empate (a maioria ainda sem vista) = os mais conhecidos no Google (popularidade e avaliações)
$desde30 = desde_dias(30);
$ped = '0';
try { valor('SELECT 1 FROM pedidos_info LIMIT 1');
    $ped = "COALESCE((SELECT SUM(total) FROM pedidos_info pi WHERE pi.profissional_id = p.id AND pi.dia >= '$desde30'), 0)"; } catch (PDOException) {}
$lista = linhas("SELECT p.id, p.nome, p.cidade, p.tipo, c.nome AS area, TRIM(LEADING '@' FROM TRIM(p.instagram)) AS insta,
        COALESCE(k.vis, 0) AS vis, COALESCE(k.toques, 0) AS toques, $ped AS pedidos
    FROM profissionais p JOIN categorias c ON c.id = p.categoria_id
    LEFT JOIN (SELECT profissional_id, SUM(IF(tipo = 'perfil', total, 0)) AS vis, SUM(IF(tipo IN ('whatsapp','ligar','mapa','site','instagram'), total, 0)) AS toques
        FROM contatos WHERE dia >= ? GROUP BY profissional_id) k ON k.profissional_id = p.id
    WHERE " . visivel($cidade !== '' ? $cidade : null) . " AND COALESCE(p.instagram, '') <> ''
    ORDER BY COALESCE(k.vis, 0) + 3 * $ped DESC, COALESCE(k.toques, 0) DESC, p.popularidade + p.total_avaliacoes * 5 DESC, p.nome", [$desde30]);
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
/** 26/11 (pedido do usuário): mensagem curta para o Direct do Instagram, apresentando o site e o app (sem planos nem preços). */
function instagram_mensagem(array $l): string {
    $nome = nome_curto((string)$l['nome'], 50);
    return "Olá, equipe {$nome}! Tudo bem? 😊\n\n"
        . 'Somos o Localiza Fácil App, o guia dos comércios e serviços de ' . nome_cidade((string)$l['cidade']) . ". O {$nome} já aparece no nosso site e no app, de graça:\n"
        . url_publica(caminho_ficha((int)$l['id'], (string)$l['nome'], (string)$l['cidade'])) . "\n\n"
        . "Por lá, as pessoas da cidade encontram vocês e chamam direto no WhatsApp. Vale conferir se o telefone, o endereço e o horário estão certos: dá para atualizar de graça pelo próprio link.\n\n"
        . "O app já está na Google Play: https://play.google.com/store/apps/details?id=" . PACOTE_ANDROID . "\n\n"
        . 'Se gostarem, compartilhem com os clientes! 💚';
}
$por_cidade = $lista ? ['' => $lista] : [];   // 26/11: uma lista só, na ordem dos melhores (a cidade vai na linha)
$link = fn(array $m) => '?' . http_build_query(array_filter(array_merge(['cidade' => $cidade, 'todos' => $so_faltam ? '' : '1'], $m)));

admin_inicio('Comércios com Instagram', $admin);
?>
<style>
  .ig-tabela td { vertical-align: middle; }
  .ig-acoes { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
  .ig-acoes .botao { min-height: 0; padding: 7px 12px; font-size: .9rem; }
  .ig-abrir { background: linear-gradient(45deg, #f58529, #dd2a7b, #8134af) !important; color: #fff !important; }
  .ig-situacao { font-weight: 800; font-size: .9rem; }
  tr.ig-saindo { opacity: 0; transition: opacity .3s; }
  .ig-aviso { position: fixed; left: 50%; bottom: 18px; transform: translateX(-50%); z-index: 50; background: #12261b; color: #fff;
    padding: 10px 12px 10px 18px; border-radius: 16px; box-shadow: 0 8px 24px rgba(0,0,0,.25); display: flex; gap: 12px; align-items: center; max-width: 92vw; }
  .ig-aviso[hidden] { display: none; }
  .ig-aviso .botao { background: #fff; }
  .ig-abrir.copiada { background: var(--verde) !important; color: #fff !important; }
  .ig-abrir small { opacity: .85; font-weight: 700; }
  tr.ig-seguido td { background: #e9f6ee; }
  tr.ig-pulado td { background: #f3f3f3; color: #888; }
  tr.ig-seguido .ig-marcar, tr.ig-pulado .ig-marcar { display: none; }
  tr:not(.ig-seguido):not(.ig-pulado) .ig-desfazer { display: none; }
  .ig-ritmo { position: sticky; top: 84px; z-index: 5; background: #fff; border-radius: 14px; padding: 10px 14px; box-shadow: 0 2px 10px rgba(0,0,0,.08); font-weight: 800; }
  .ig-ritmo.passou { background: #fde8e7; color: #b3261e; }
</style>
<h1>📸 Comércios com Instagram</h1>
<p class="discreto">Fichas ativas das cidades ligadas que têm Instagram. 🔁 = o mesmo perfil está em mais de uma ficha (rede ou franquia).
  Toque em <b>Abrir</b>: o Instagram abre e a mensagem de apresentação já fica copiada, é só seguir, colar no Direct e voltar para marcar <b>Já segui</b>. Ritmo seguro: até <?= SEGUIR_POR_HORA ?> por hora.</p>
<p><a href="<?= h($link(['cidade' => ''])) ?>"><?= $cidade === '' ? '<strong>Todas</strong>' : 'Todas' ?></a>
  <?php foreach (CIDADES as $s => $c): ?> · <a href="<?= h($link(['cidade' => $s])) ?>"><?= $s === $cidade ? '<strong>' . h($c[0]) . '</strong>' : h($c[0]) ?></a><?php endforeach ?></p>
<p><strong><?= num($total) ?></strong> comércios ·
  <?= $so_faltam ? num(count($lista)) . ' faltam · <a href="' . h($link(['todos' => '1'])) . '">Ver também os já seguidos e pulados</a>'
      : '<a href="' . h($link(['todos' => ''])) . '">Só os que faltam</a>' ?>
  <a class="botao pequeno" href="<?= h($link(['baixar' => 'csv', 'todos' => ''])) ?>">Baixar planilha (CSV)</a></p>
<div class="ig-aviso" id="ig-aviso" hidden><span></span> <button type="button" class="botao contorno pequeno">Desfazer</button></div>
<p class="ig-ritmo<?= $n['hora'] >= SEGUIR_POR_HORA ? ' passou' : '' ?>" id="ig-ritmo"></p>

<?php foreach ($por_cidade as $cid => $itens): ?>
<h2>Melhores primeiro<?= $cidade ? ' · ' . h(nome_cidade($cidade)) : '' ?> (<?= num(count($itens)) ?>)</h2>
<p class="discreto">Mesma ordem do "Quem chamar hoje": mais vistos nos últimos 30 dias (+ 3 x pedidos de informação), depois mais contatos;
  quem ainda não teve visita vem pelos mais conhecidos no Google.</p>
<div class="tabela"><table class="ig-tabela">
  <tr><th>Comércio</th><th>Instagram</th></tr>
  <?php foreach ($itens as $l): $pf = mb_strtolower($l['insta']); $st = $estado[$pf]['s'] ?? ''; ?>
  <tr data-perfil="<?= h($pf) ?>" class="<?= $st ? 'ig-' . $st : '' ?>">
    <td><a href="<?= h(url_publica(caminho_ficha((int)$l['id'], $l['nome'], $l['cidade']))) ?>" target="_blank" rel="noopener"><?= h($l['nome']) ?></a><?= isset($repetidos[$pf]) ? ' 🔁' : '' ?>
      <br><span class="discreto"><?= h(nome_cidade($l['cidade'])) ?><?= (int)$l['vis'] ? ' · 👁 ' . num((int)$l['vis']) . ' vista' . ((int)$l['vis'] === 1 ? '' : 's') : '' ?><?= (int)$l['toques'] ? ' · 📞 ' . num((int)$l['toques']) : '' ?><?= (int)$l['pedidos'] ? ' · 🙋 ' . num((int)$l['pedidos']) . ' pedido' . ((int)$l['pedidos'] === 1 ? '' : 's') : '' ?></span></td>
    <td><div class="ig-acoes">
      <a class="botao ig-abrir" href="https://instagram.com/<?= h(rawurlencode($l['insta'])) ?>" target="_blank" rel="noopener" data-msg="<?= h(instagram_mensagem($l)) ?>"
        title="Abre o Instagram e já copia a mensagem para colar no Direct">Abrir @<?= h($l['insta']) ?> <small>+ copiar</small></a>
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
  var soFaltam = <?= $so_faltam ? 'true' : 'false' ?>, aviso = document.getElementById('ig-aviso'), timer = null;
  function sumir(linhas, j) {
    var guardadas = [];
    linhas.forEach(function (l) { guardadas.push([l, l.parentNode, l.nextSibling]); l.classList.add('ig-saindo'); });
    setTimeout(function () { guardadas.forEach(function (g) { if (g[0].parentNode) g[0].remove(); }); }, 350);
    aviso.querySelector('span').textContent = (j.s === 'seguido' ? '✅ @' + j.perfil + ' seguido' : '@' + j.perfil + ' pulado') + ' e tirado da lista.';
    aviso.hidden = false;
    aviso.querySelector('button').onclick = function () {
      var corpo = new FormData(); corpo.append('perfil', j.perfil); corpo.append('acao', 'desfazer'); corpo.append('csrf', csrf);
      fetch(location.pathname, { method: 'POST', body: corpo, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (k) {
        guardadas.forEach(function (g) { g[0].className = ''; g[0].querySelector('.ig-texto').textContent = ''; g[1].insertBefore(g[0], g[2]); });
        mostrar(k.n); aviso.hidden = true;
      });
    };
    clearTimeout(timer); timer = setTimeout(function () { aviso.hidden = true; }, 8000);
  }
  // 📋 Copiar mensagem: copia o texto pronto da loja para colar no Direct do Instagram
  function copiar(txt) {
    if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(txt);
    var t = document.createElement('textarea'); t.value = txt; t.style.position = 'fixed'; t.style.opacity = '0';
    document.body.appendChild(t); t.select(); try { document.execCommand('copy'); } finally { t.remove(); }
    return Promise.resolve();
  }
  // 26/11 (pedido do usuário): tocar em "Abrir @perfil" abre o Instagram (o link segue normal) e já copia a mensagem
  document.addEventListener('click', function (ev) {
    var c = ev.target.closest('.ig-abrir'); if (!c) return;
    var antes = c.innerHTML;
    copiar(c.getAttribute('data-msg')).then(function () {
      c.innerHTML = '✔ Mensagem copiada'; c.classList.add('copiada');
      setTimeout(function () { c.innerHTML = antes; c.classList.remove('copiada'); }, 3000);
    }).catch(function () {});
  });
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('button[data-acao]'); if (!b) return;
    var tr = b.closest('tr'), perfil = tr.getAttribute('data-perfil'), corpo = new FormData();
    corpo.append('perfil', perfil); corpo.append('acao', b.getAttribute('data-acao')); corpo.append('csrf', csrf);
    b.disabled = true;
    fetch(location.pathname, { method: 'POST', body: corpo, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
      // a marca é por perfil: atualiza todas as linhas com o mesmo Instagram (rede/franquia)
      var linhas = document.querySelectorAll('tr[data-perfil="' + CSS.escape(j.perfil) + '"]');
      linhas.forEach(function (l) {
        l.className = j.s ? 'ig-' + j.s : '';
        l.querySelector('.ig-texto').textContent = j.s === 'seguido' ? '✅ Seguido' : (j.s === 'pulado' ? 'Pulado' : '');
      });
      mostrar(j.n);
      // 26/11: na lista dos que faltam, o feito sai da lista (com "Desfazer" no aviso de baixo por alguns segundos)
      if (soFaltam && j.s) sumir(linhas, j);
    }).catch(function () { alert('Não deu para salvar. Confira a internet e tente de novo.'); }).finally(function () { b.disabled = false; });
  });
})();
</script>
<?php admin_fim();
