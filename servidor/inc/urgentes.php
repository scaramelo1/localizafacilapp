<?php
/**
 * 12/12/2026 (passo 100, plano "4 semanas para trazer moradores de São João"): páginas de busca urgente.
 * Endereço /<cidade>/<slug>/ (ex.: /sao-joao-da-boa-vista/gas-e-agua/). Junta vários tipos de comércio numa lista só,
 * com o WhatsApp e o Ligar direto no cartão (contam como toque, igual à ficha). Quem tem WhatsApp vem primeiro
 * (depois do Destaque). Vai para o Google pela mesma regra das listas (WEB_TIPO_MINIMO fichas no Google).
 * Para pôr outra cidade: acrescentar em URGENTES_CIDADES (conferir antes se as listas têm comércio suficiente).
 */

const URGENTES_CIDADES = ['sao-joao'];

/**
 * slug => nome (curto, nos links), titulo (Google, {c} = cidade), h1, lead, texto (parágrafo de baixo),
 * tipos (p.tipo exatos), nomes (REGEXP no nome, só nas áreas de 'areas_nome'), fora (REGEXP no tipo que não entra).
 */
const URGENTES = [
    'gas-e-agua' => [
        'nome' => 'Gás e água', 'icone' => '🔥',
        'titulo' => 'Gás e água em {c}: peça pelo WhatsApp',
        'h1' => 'Gás e água',
        'lead' => 'Acabou o gás ou a água? Chame quem entrega em {c} direto no WhatsApp.',
        'texto' => 'Distribuidoras de gás de cozinha (botijão P13) e de água mineral (galão de 20 litros) de {c}. Toque em WhatsApp para pedir ou em Ligar. Confirme o preço e o horário de entrega com a loja, principalmente em domingos e feriados.',
        'tipos' => ['Companhia de gás', 'Fornecedor de gás butano', 'Fornecedor de água engarrafada', 'Empresa de purificação de água'],
        'nomes' => "(^|[^[:alpha:]])(g[aá]s|[aá]gua mineral)($|[^[:alpha:]])", 'areas_nome' => ['casa', 'mercados', 'servicos', 'lojas'],
        'fora' => 'solar|soldagem|lareira',
    ],
    'farmacias' => [
        'nome' => 'Farmácias', 'icone' => '💊',
        'titulo' => 'Farmácias em {c}: 24 horas, domingo e WhatsApp',
        'h1' => 'Farmácias e drogarias',
        'lead' => 'Precisa de remédio? Veja a farmácia 24 horas e as que abrem no domingo em {c}, e chame no WhatsApp.',
        'texto' => 'Farmácias, drogarias e farmácias de manipulação de {c}. Muitas fazem entrega: pergunte pelo WhatsApp antes de sair de casa. Para a farmácia de plantão no feriado, ligue antes para confirmar.',
        'tipos' => ['Farmácia', 'Drogaria', 'Farmácia de homeopatia', 'Farmácia de manipulação'],
        'topo' => 'urgente_topo_farmacias',   // 25/12: 24 horas e domingo/feriado no topo (pelos horários das fichas)
    ],
    'lanche-e-pizza' => [
        'nome' => 'Lanche e pizza', 'icone' => '🍕',
        'titulo' => 'Lanche e pizza em {c}: peça pelo WhatsApp',
        'h1' => 'Lanche e pizza',
        'lead' => 'Fome agora? Lanchonetes, pizzarias e hamburguerias de {c} para pedir no WhatsApp.',
        'texto' => 'Lanchonetes, pizzarias, hamburguerias e delivery de {c}. Toque em WhatsApp para pedir o cardápio ou fazer o pedido direto com a loja, sem taxa de aplicativo.',
        'tipos' => ['Lanchonete', 'Pizzaria', 'Hamburgueria', 'Hambúrguer', 'Delivery', 'Delivery de Pizza', 'Pizza para levar'],
    ],
    'eletricista-e-chaveiro' => [
        'nome' => 'Eletricista e chaveiro', 'icone' => '🔧',
        'titulo' => 'Eletricista e chaveiro em {c}: chame no WhatsApp',
        'h1' => 'Eletricista e chaveiro',
        'lead' => 'Caiu a energia ou ficou trancado do lado de fora? Chame um profissional de {c} no WhatsApp.',
        'texto' => 'Eletricistas e chaveiros de {c}. Mande uma mensagem com o problema e o bairro e peça o orçamento antes do serviço.',
        'tipos' => ['Eletricista', 'Chaveiro(a)', 'Chaveiro', 'Encanador', 'Desentupidora', 'Serviço de desentupimento'],
    ],
];

/** Página urgente existe nesta cidade? (devolve a configuração ou null) */
function urgente(string $cidade, string $slug): ?array {
    return in_array($cidade, URGENTES_CIDADES, true) && isset(URGENTES[$slug]) ? URGENTES[$slug] + ['slug' => $slug] : null;
}
function urgentes_da_cidade(string $cidade): array {
    if (!in_array($cidade, URGENTES_CIDADES, true)) return [];
    $r = [];
    foreach (URGENTES as $slug => $u) $r[$slug] = $u + ['slug' => $slug];
    return $r;
}
function url_urgente(string $cidade, string $slug): string { return url(cidade_web($cidade) . "/$slug/"); }
function urgente_texto(string $t, string $cidade): string { return str_replace('{c}', nome_cidade($cidade), $t); }

/** Filtro SQL da página (tipos exatos OU nome parecido nas áreas certas), só fichas com WhatsApp ou telefone. */
function urgente_filtro(string $cidade, array $u): array {
    $par = $u['tipos'];
    $ou = ['p.tipo IN (' . implode(',', array_fill(0, count($u['tipos']), '?')) . ')'];
    if (!empty($u['nomes'])) {
        $ou[] = '(p.nome REGEXP ? AND c.slug IN (' . implode(',', array_fill(0, count($u['areas_nome']), '?')) . '))';
        $par = [...$par, $u['nomes'], ...$u['areas_nome']];
    }
    $sql = visivel($cidade) . ' AND (' . implode(' OR ', $ou) . ') AND ' . SQL_TEM_CONTATO;
    if (!empty($u['fora'])) { $sql .= " AND COALESCE(p.tipo, '') NOT REGEXP ?"; $par[] = $u['fora']; }
    return [$sql, $par];
}
function urgente_lista(string $cidade, array $u): array {
    [$sql, $par] = urgente_filtro($cidade, $u);
    return linhas('SELECT ' . CAMPOS_RESUMO . ", p.endereco FROM profissionais p JOIN categorias c ON c.id = p.categoria_id
        WHERE $sql ORDER BY " . SQL_DESTAQUE . " DESC, (COALESCE(p.whatsapp, '') <> '') DESC, " . SQL_FICHA_PAGA . ' DESC, '
        . SQL_CONFIRMADA . ' DESC, p.total_avaliacoes > 0 DESC, RAND(?) LIMIT 80', [...$par, semente_dia()]);
}
function urgente_no_google(string $cidade, array $u): int {
    if (!cidade_no_google($cidade)) return 0;
    [$sql, $par] = urgente_filtro($cidade, $u);
    return (int)valor("SELECT COUNT(*) FROM profissionais p JOIN categorias c ON c.id = p.categoria_id WHERE $sql AND " . sql_no_google(), $par);
}

/** Cartão com WhatsApp e Ligar embaixo (data-contato + data-id: o script da página conta o toque). */
function urgente_cartao(array $p): string {
    $botoes = '';
    if ($p['whatsapp'] && ($w = link_whatsapp($p['whatsapp'], 'Olá! Encontrei você no Localiza Fácil.')))
        $botoes .= '<a class="botao whats" href="' . h($w) . '" data-contato="whatsapp" data-id="' . (int)$p['id'] . '" rel="nofollow noopener" target="_blank">WhatsApp</a>';
    if ($p['telefone'])
        $botoes .= '<a class="botao" href="tel:' . h(telefone_discar($p['telefone'])) . '" data-contato="ligar" data-id="' . (int)$p['id'] . '" rel="nofollow">Ligar</a>';
    $li = web_cartao($p);
    return $botoes === '' ? $li : substr($li, 0, -5) . '<div class="urg-acoes">' . $botoes . '</div></li>';
}

/** Links para as outras páginas urgentes da cidade (na página da cidade e no fim de cada página urgente). */
function urgentes_links(string $cidade, ?string $menos = null): string {
    $l = [];
    foreach (urgentes_da_cidade($cidade) as $slug => $u)
        if ($slug !== $menos) $l[] = '<a href="' . h(url_urgente($cidade, $slug)) . '">' . $u['icone'] . ' ' . h($u['nome']) . '</a>';
    return $l ? web_chips($l) : '';
}

function web_pagina_urgente(string $cidade, array $u): void {
    $itens = urgente_lista($cidade, $u);
    [$nome_cidade, , $uf] = CIDADES[$cidade];
    $endereco = url_urgente($cidade, $u['slug']);
    [$trilha, $ld] = web_trilha([["$nome_cidade - $uf", url_cidade($cidade)], [$u['nome'], null]]);
    $com_whats = count(array_filter($itens, fn($p) => !empty($p['whatsapp'])));
    $titulo = urgente_texto($u['titulo'], $cidade) . ' | Localiza Fácil App';
    $descricao = web_qtd(count($itens), 'lugar', 'lugares') . ' em ' . $nome_cidade . ($com_whats ? ", $com_whats com WhatsApp" : '')
        . '. ' . urgente_texto($u['lead'], $cidade);
    $noindex = urgente_no_google($cidade, $u) < WEB_TIPO_MINIMO;
    $lista_ld = ['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => $u['h1'] . " em $nome_cidade",
        'itemListElement' => array_map(fn($p, $i) => ['@type' => 'ListItem', 'position' => $i + 1,
            'url' => web_absoluta(url_ficha($p)), 'name' => $p['nome']], $itens, array_keys($itens))];
    pagina_inicio($titulo, $descricao, 'web', ['canonica' => web_absoluta($endereco), 'noindex' => $noindex,
        'head' => web_json_ld($ld, $lista_ld), 'anuncios' => true]);
    ?>
<main>
  <section class="web-topo"><div class="conteudo">
    <?= $trilha ?>
    <h1><?= h($u['h1']) ?> em <mark><?= h($nome_cidade) ?></mark></h1>
    <p class="lead"><?= h(urgente_texto($u['lead'], $cidade)) ?></p>
    <?= web_form_busca($cidade) ?>
  </div></section>

  <?= !empty($u['topo']) ? ($u['topo'])($cidade) : '' ?>
  <section class="branco lista-web"><div class="conteudo">
    <?php if ($itens): ?>
      <p class="discreto"><?= web_qtd(count($itens), 'lugar', 'lugares') ?><?= $com_whats ? ", $com_whats com WhatsApp" : '' ?>. Destaque e quem tem WhatsApp aparecem primeiro; os outros mudam de lugar todo dia.</p>
      <ul class="cartoes"><?= implode('', array_map('urgente_cartao', $itens)) ?></ul><?= aparicao_marca($itens, 'site_lista') ?>
    <?php else: ?>
      <p class="aviso erro">Nenhum lugar encontrado.</p>
    <?php endif ?>
    <p><?= h(urgente_texto($u['texto'], $cidade)) ?></p>
    <h2 class="h-pequeno">Outras buscas rápidas em <?= h($nome_cidade) ?></h2>
    <?= urgentes_links($cidade, $u['slug']) ?>
    <p class="discreto">Tem um negócio assim em <?= h($nome_cidade) ?> e não está aqui? <a href="<?= h(url('incluir.php')) ?>">Inclua de graça</a>.</p>
  </div></section>
  <?= web_baixe_app($cidade) ?>
</main>
<script>
document.querySelectorAll('.urg-acoes [data-contato]').forEach(function (a) {
  a.addEventListener('click', function () {
    try { fetch(<?= json_encode(url('api/contato.php')) ?>, { method: 'POST', keepalive: true, headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id: +a.dataset.id, tipo: a.dataset.contato, origem: 'web' }) }); } catch (e) {}
  });
});
</script>
<?php
    pagina_fim();
}

/**
 * 25/12/2026 (pedido do usuário: "tem farmácias 24h na cidade, veja nas fichas"): topo da página de farmácias.
 * Pelos horários das fichas (web_farmacias): 24 horas, depois as que abrem no domingo, depois as que abrem no feriado.
 * Sem "aberto agora" aqui porque a página fica em cache; o selo de cada cartão já mostra isso.
 */
function urgente_topo_farmacias(string $cidade): string {
    $nome = CIDADES[$cidade][0];
    $f = web_farmacias($cidade);
    $feriado = array_values(array_filter(web_com_horario($cidade, WEB_TIPOS_FARMACIA),
        fn($p) => !web_e_24h($p['h']) && !web_abre_domingo($p['h']) && in_array($p['h']['fer']['sit'] ?? '', ['aberto', '24h'], true)));
    $html = '';
    if ($f['24h']) $html .= '<h2>🕐 Farmácia 24 horas em ' . h($nome) . '</h2><p class="intro">'
        . (count($f['24h']) > 1 ? 'Informaram' : 'Informou') . ' atendimento 24 horas, todos os dias. Antes de ir, confirme pelo telefone.</p>'
        . web_cartoes($f['24h'], 'site_lista');
    else $html .= '<h2>🕐 Farmácia 24 horas em ' . h($nome) . '</h2><p class="intro">Nenhuma farmácia de ' . h($nome)
        . ' informou atendimento 24 horas no Localiza Fácil até agora. Para a farmácia de plantão, ligue antes.</p>';
    if ($f['domingo']) $html .= '<h2>Abrem no domingo</h2><p class="intro">Pelo horário informado pela farmácia.</p>' . web_cartoes(array_slice($f['domingo'], 0, 8), 'site_lista');
    if ($feriado) $html .= '<p class="intro">Abrem também nos feriados: ' . web_nomes_links($feriado, 8) . '.</p>';
    if (!$f['24h'] && !$f['domingo'] && !$feriado) return '';
    return '<section><div class="conteudo">' . $html . '</div></section>';
}
