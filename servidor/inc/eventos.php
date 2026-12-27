<?php
// Agenda de eventos por cidade (passo 32, mudança 020). Cadastro em /admin/eventos.php; no site:
//   /<cidade>/eventos/              agenda: próximos eventos em ordem de data, agrupados por mês, com "folhinha" do dia
//   /<cidade>/eventos/<nome>-<id>   página do evento (tudo + link da página oficial + Google Agenda)
// Até a mudança 020 ser aplicada, eventos_prontos() é false e nada disso aparece (o site publica direto da pasta).
declare(strict_types=1);
require_once __DIR__ . '/guia.php';

const MESES = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
const DIAS_SEMANA = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];

function eventos_prontos(): bool {
    static $ok = null;
    if ($ok === null) {
        try { $ok = (bool)valor("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'eventos'"); }
        catch (Throwable) { $ok = false; }
    }
    return $ok;
}

/** Eventos que ainda não terminaram (começam hoje ou depois, ou estão acontecendo), em ordem de data. */
function eventos_proximos(string $cidade, int $limite = 300): array {
    if (!eventos_prontos()) return [];
    return linhas("SELECT * FROM eventos WHERE cidade = ? AND visivel = 1 AND COALESCE(data_fim, data_inicio) >= CURDATE()
        ORDER BY data_inicio, hora_inicio IS NULL, hora_inicio, id LIMIT $limite", [$cidade]);
}
// ---------- eventos enviados pelo público (passo 36, mudança 021) ----------
// /incluir-evento.php grava com visivel = 0 e status 'pendente'; os admins recebem aviso no celular e autorizam no
// /admin/eventos.php ou na Administração do app (api/admin.php). Recusado fica 'recusado' (fora do site).
function eventos_envio_pronto(): bool {
    static $ok = null;
    if ($ok === null) {
        try { $ok = eventos_prontos() && (bool)valor("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'eventos' AND column_name = 'status'"); }
        catch (Throwable) { $ok = false; }
    }
    return $ok;
}
function eventos_pendentes(): array {
    return eventos_envio_pronto() ? linhas("SELECT * FROM eventos WHERE status = 'pendente' ORDER BY criado_em") : [];
}
function eventos_pendentes_contar(): int {
    return eventos_envio_pronto() ? (int)valor("SELECT COUNT(*) FROM eventos WHERE status = 'pendente'") : 0;
}
/** Autoriza um evento enviado: aparece no site e no app na hora. Devolve o evento ou null se não estava pendente. */
function autorizar_evento(int $id, int $admin_id): ?array {
    $e = linha("SELECT * FROM eventos WHERE id = ? AND status = 'pendente'", [$id]);
    if (!$e) return null;
    q("UPDATE eventos SET status = 'publicado', visivel = 1, admin_id = ? WHERE id = ?", [$admin_id, $id]);
    web_cache_limpar();
    registrar($admin_id, 'autorizou_evento', null, $e['titulo'] . ' (' . nome_cidade($e['cidade']) . ')');
    return $e;
}
function recusar_evento(int $id, int $admin_id): ?array {
    $e = linha("SELECT * FROM eventos WHERE id = ? AND status = 'pendente'", [$id]);
    if (!$e) return null;
    q("UPDATE eventos SET status = 'recusado', visivel = 0, admin_id = ? WHERE id = ?", [$admin_id, $id]);
    registrar($admin_id, 'recusou_evento', null, $e['titulo'] . ' (' . nome_cidade($e['cidade']) . ')');
    return $e;
}

/** Próximos eventos de todas as cidades ligadas (seção da página inicial). */
function eventos_proximos_todas(int $limite = 6): array {
    if (!eventos_prontos() || !CIDADES) return [];
    $marcas = implode(',', array_fill(0, count(CIDADES), '?'));
    // 27/12 (pedido do usuário: "ordene por ordem cronológica"): pela PRÓXIMA data - o que está acontecendo conta como
    // hoje; no mesmo dia, primeiro o que começa hoje, depois o que já vinha acontecendo; depois pela hora
    return linhas("SELECT * FROM eventos WHERE visivel = 1 AND cidade IN ($marcas) AND COALESCE(data_fim, data_inicio) >= CURDATE()
        ORDER BY GREATEST(data_inicio, CURDATE()), data_inicio < CURDATE(), hora_inicio IS NULL, hora_inicio, COALESCE(data_fim, data_inicio), id
        LIMIT $limite", array_keys(CIDADES));
}
function eventos_contar(string $cidade): int {
    if (!eventos_prontos()) return 0;
    return (int)valor('SELECT COUNT(*) FROM eventos WHERE cidade = ? AND visivel = 1 AND COALESCE(data_fim, data_inicio) >= CURDATE()', [$cidade]);
}
function evento(int $id): ?array {
    if (!eventos_prontos()) return null;
    return linha('SELECT * FROM eventos WHERE id = ? AND visivel = 1', [$id]);
}
function evento_terminou(array $e): bool { return ($e['data_fim'] ?: $e['data_inicio']) < hoje(); }
/** 26/12 (pedido do usuário): quanto falta. "É hoje!", "É amanhã!", "Faltam 5 dias", "Acontecendo agora" ou null (já passou). */
function evento_faltam(array $e): ?string {
    if (evento_terminou($e)) return null;
    if ($e['data_inicio'] < hoje()) return 'Acontecendo agora';
    $dias = (int)(new DateTimeImmutable(hoje()))->diff(new DateTimeImmutable($e['data_inicio']))->days;
    return match ($dias) { 0 => 'É hoje!', 1 => 'É amanhã!', default => "Faltam $dias dias" };
}
/**
 * 27/12 (passo 115): imagem da página do evento (site e app): o cartaz enviado ou, sem cartaz, a capa automática
 * (servidor/evento-capa.py, publico/evento-capa.php). A lista da agenda continua só com o cartaz, como antes.
 */
function evento_capa_dados(array $e): array {
    $i = strtotime($e['data_inicio']);
    $f = $e['data_fim'] && $e['data_fim'] !== $e['data_inicio'] ? strtotime($e['data_fim']) : null;
    $p = trim((string)$e['preco']);
    $selo = $p === '' ? '' : (preg_match('/^(gr[aá]tis|gratuit[oa]|entrada (livre|franca))/iu', $p) ? 'Entrada gratuita' : mb_substr('Entrada: ' . $p, 0, 40));
    [$cima, $dia, $fim, $mes] = evento_folha_partes($e);
    return [
        'titulo' => $e['titulo'],
        'semana' => $cima,
        'dia' => $dia . ($fim ? '–' . $fim : ''),
        'mes' => $mes,
        'quando' => ucfirst(evento_quando($e)) . ($e['hora_inicio'] ? ' · ' . hora_curta($e['hora_inicio']) : ''),
        'local' => (string)($e['local_nome'] ?: $e['endereco']),
        'selo' => $selo,
        'cidade' => nome_cidade($e['cidade']) . ' - ' . uf_cidade($e['cidade']),
    ];
}
function evento_capa_url(array $e): string {
    if ($e['imagem']) return foto_url($e['imagem']);
    $v = substr(md5(json_encode(evento_capa_dados($e), JSON_UNESCAPED_UNICODE)), 0, 10);
    return url_publica('evento-capa.php?id=' . (int)$e['id'] . '&v=' . $v);
}
function evento_faltam_html(array $e): string {
    $f = evento_faltam($e);
    return $f === null ? '' : '<span class="evento-faltam">⏳ ' . h($f) . '</span>';
}

// ---------- endereços ----------
function url_eventos(string $cidade): string { return url(cidade_web($cidade) . '/eventos/'); }
function url_evento(array $e): string {
    return url(cidade_web($e['cidade']) . '/eventos/' . (rtrim(mb_substr(slug_web($e['titulo']), 0, 70), '-') ?: 'evento') . '-' . (int)$e['id']);
}

// ---------- datas em português ----------
function hora_curta(?string $h): ?string {
    if (!$h) return null;
    [$hh, $mm] = explode(':', $h);
    return (int)$hh . 'h' . ($mm !== '00' ? $mm : '');
}
/** "sábado, 15 de novembro" / "15 a 17 de novembro" / "30 de novembro a 2 de dezembro" */
function evento_quando(array $e, bool $com_semana = true): string {
    $i = strtotime($e['data_inicio']);
    $f = $e['data_fim'] && $e['data_fim'] !== $e['data_inicio'] ? strtotime($e['data_fim']) : null;
    $ano = fn($t) => date('Y', $t) !== date('Y') ? ' de ' . date('Y', $t) : '';
    if (!$f) return ($com_semana ? DIAS_SEMANA[(int)date('w', $i)] . ', ' : '') . date('j', $i) . ' de ' . MESES[(int)date('n', $i)] . $ano($i);
    if (date('n Y', $i) === date('n Y', $f)) return date('j', $i) . ' a ' . date('j', $f) . ' de ' . MESES[(int)date('n', $f)] . $ano($f);
    return date('j', $i) . ' de ' . MESES[(int)date('n', $i)] . (date('Y', $i) !== date('Y', $f) ? $ano($i) : '') . ' a ' . date('j', $f) . ' de ' . MESES[(int)date('n', $f)] . $ano($f);
}
/** "20h" / "20h às 23h30" / null */
function evento_horario(array $e): ?string {
    $i = hora_curta($e['hora_inicio']); $f = hora_curta($e['hora_fim']);
    if (!$i) return null;
    return $f ? "$i às $f" : "A partir das $i";
}

/** Link "adicionar ao Google Agenda". */
function evento_google_agenda(array $e): string {
    $fmt = function (?string $d, ?string $h, bool $fim = false) use ($e) {
        if (!$d) return null;
        if (!$e['hora_inicio']) return date('Ymd', strtotime($d . ($fim ? ' +1 day' : '')));   // dia inteiro: fim é o dia seguinte
        return date('Ymd\THis', strtotime("$d " . ($h ?: $e['hora_inicio'])));
    };
    $ini = $fmt($e['data_inicio'], $e['hora_inicio']);
    $fim = $e['hora_inicio']
        ? ($e['hora_fim'] ? $fmt($e['data_fim'] ?: $e['data_inicio'], $e['hora_fim']) : date('Ymd\THis', strtotime(($e['data_fim'] ?: $e['data_inicio']) . ' ' . $e['hora_inicio'] . ' +2 hours')))
        : $fmt($e['data_fim'] ?: $e['data_inicio'], null, true);
    $onde = implode(', ', array_filter([$e['local_nome'], $e['endereco'], nome_cidade($e['cidade']) . ' - ' . uf_cidade($e['cidade'])]));
    return 'https://calendar.google.com/calendar/render?' . http_build_query(['action' => 'TEMPLATE', 'text' => $e['titulo'],
        'dates' => "$ini/$fim", 'ctz' => 'America/Sao_Paulo', 'location' => $onde,
        'details' => trim(mb_substr((string)$e['descricao'], 0, 600) . ($e['link_oficial'] ? "\n\n" . $e['link_oficial'] : ''))]);
}
function evento_link_oficial(array $e): ?string {
    $l = trim((string)$e['link_oficial']);
    return $l === '' ? null : (preg_match('#^https?://#i', $l) ? $l : 'https://' . $l);
}

// ---------- pedaços de página ----------
/** Abas da cidade: Comércios | Eventos (só aparece com a mudança 020 aplicada). */
function web_abas_cidade(string $cidade, string $ativa): string {
    if (!eventos_prontos()) return '';
    $n = eventos_contar($cidade);
    return '<nav class="abas-cidade" aria-label="Seções da cidade">'
        . '<a href="' . h(url_cidade($cidade)) . '"' . ($ativa === 'comercios' ? ' aria-current="page"' : '') . '>🏪 Comércios</a>'
        . '<a href="' . h(url_eventos($cidade)) . '"' . ($ativa === 'eventos' ? ' aria-current="page"' : '') . '>📅 Eventos' . ($n ? ' <small>' . $n . '</small>' : '') . '</a>'
        . '</nav>';
}
/** Chamada "Vai ter um evento? Divulgue de graça" com o botão para /incluir-evento.php. */
function evento_convite_divulgar(?string $cidade = null): string {
    return '<div class="convite-evento"><p><b>Vai ter um evento?</b> Show, festa, feira ou encontro: divulgue de graça no Localiza Fácil.</p>'
        . '<a class="botao amarelo" href="' . h(url('incluir-evento.php' . ($cidade ? '?cidade=' . rawurlencode($cidade) : ''))) . '">Divulgar um evento</a></div>';
}

/**
 * Partes da folhinha: [em cima, dia, fim (dia final ou null), mês]. 27/12: já acontecendo = "ATÉ" + dia e mês do fim;
 * vários dias no mesmo mês = "5–31 JAN"; mês diferente = só o começo ("5 JAN"; o texto ao lado diz até quando).
 * Antes saía "6–6 JAN" para 06/11 a 06/01 (dia do começo com o mês do fim).
 */
function evento_folha_partes(array $e): array {
    $i = strtotime($e['data_inicio']);
    $f = $e['data_fim'] && $e['data_fim'] !== $e['data_inicio'] ? strtotime($e['data_fim']) : null;
    $mes = fn($t) => mb_strtoupper(mb_substr(MESES[(int)date('n', $t)], 0, 3));
    if ($f && $e['data_inicio'] < hoje()) return ['ATÉ', date('j', $f), null, $mes($f)];
    $sem = mb_strtoupper(mb_substr(DIAS_SEMANA[(int)date('w', $i)], 0, 3));
    if ($f && date('n Y', $i) === date('n Y', $f)) return [$sem, date('j', $i), date('j', $f), $mes($i)];
    return [$sem, date('j', $i), null, $mes($i)];
}
/** Folhinha do calendário (dia da semana, número, mês). */
function evento_folhinha(array $e): string {
    [$cima, $dia, $fim, $mes] = evento_folha_partes($e);
    return '<span class="folhinha" aria-hidden="true"><small>' . h($cima) . '</small><b>' . $dia
        . ($fim ? '<i>–' . $fim . '</i>' : '') . '</b><small>' . h($mes) . '</small></span>';
}

/** Página da agenda da cidade. */
function web_pagina_eventos(string $cidade): void {
    [$nome, , $uf] = CIDADES[$cidade];
    $eventos = eventos_proximos($cidade);
    [$trilha, $ld_trilha] = web_trilha([["$nome - $uf", url_cidade($cidade)], ['Eventos', null]]);
    $ld = ['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => "Eventos em $nome - $uf",
        'itemListElement' => array_map(fn($e, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'url' => web_absoluta(url_evento($e)), 'name' => $e['titulo']],
            $eventos, array_keys($eventos))];
    pagina_inicio("Eventos em $nome - $uf: agenda | Localiza Fácil App",
        "Agenda de eventos em $nome ($uf): shows, festas, feiras e programação da cidade, em ordem de data, com local, horário e link oficial.",
        'web', ['canonica' => web_absoluta(url_eventos($cidade)), 'head' => web_json_ld($ld_trilha, $ld), 'anuncios' => true,
            'noindex' => !$eventos || !cidade_no_google($cidade)]);   // Plano D, passo 7: cidade fechada fica fora   // 16/11: agenda vazia fica fora do Google e volta sozinha quando tiver evento
    ?>
<main>
  <section class="web-topo"><div class="conteudo">
    <?= $trilha ?>
    <h1>Eventos em <mark><?= h($nome) ?></mark></h1>
    <p class="lead">A agenda da cidade em ordem de data: toque no evento para ver tudo e o link oficial.</p>
    <?= web_abas_cidade($cidade, 'eventos') ?>
  </div></section>
  <section class="branco"><div class="conteudo">
    <?php if (!$eventos): ?>
      <p class="aviso ok">Nenhum evento marcado em <?= h($nome) ?> por enquanto.</p>
    <?php else: $mes = null; ?>
      <div class="agenda">
      <?php foreach ($eventos as $e):
          $acontecendo = $e['data_inicio'] < hoje();
          $m = $acontecendo ? 'agora' : substr($e['data_inicio'], 0, 7);
          if ($m !== $mes): if ($mes !== null) echo '</ol>'; $mes = $m; ?>
            <h2 class="agenda-mes"><?= $acontecendo ? 'Acontecendo agora' : h(ucfirst(MESES[(int)substr($m, 5, 2)]) . (substr($m, 0, 4) !== date('Y') ? ' de ' . substr($m, 0, 4) : '')) ?></h2>
            <ol class="agenda-lista">
          <?php endif ?>
          <li><a class="evento-cartao" href="<?= h(url_evento($e)) ?>">
            <?= evento_folhinha($e) ?>
            <span class="evento-info">
              <b><?= h($e['titulo']) ?></b>
              <span><?= h(evento_quando($e)) ?><?= ($hr = evento_horario($e)) ? ' · ' . h($hr) : '' ?></span>
              <?php if ($e['local_nome'] || $e['endereco']): ?><span>📍 <?= h($e['local_nome'] ?: $e['endereco']) ?></span><?php endif ?>
              <?php if ($e['preco']): ?><span class="evento-preco"><?= h($e['preco']) ?></span><?php endif ?>
              <?= evento_faltam_html($e) ?>
            </span>
            <?php if ($e['imagem']): ?><img src="<?= h(foto_url($e['imagem'])) ?>" alt="" loading="lazy" class="evento-mini"><?php endif ?>
          </a></li>
      <?php endforeach ?>
      </ol></div>
    <?php endif ?>
    <p><a class="botao contorno" href="<?= h(url('eventos/')) ?>">Eventos de toda a região, com filtros</a></p>
    <?= evento_convite_divulgar($cidade) ?>
  </div></section>
  <?= web_baixe_app($cidade) ?>
</main>
<?php
    pagina_fim();
}

/** Página do evento. */
function web_pagina_evento(array $e): void {
    $cidade = $e['cidade'];
    [$nome_cidade, , $uf] = CIDADES[$cidade];
    [$trilha, $ld_trilha] = web_trilha([["$nome_cidade - $uf", url_cidade($cidade)], ['Eventos', url_eventos($cidade)], [$e['titulo'], null]]);
    $url = web_absoluta(url_evento($e));
    $imagem = $e['imagem'] ? foto_url($e['imagem']) : null;   // na página: só o cartaz enviado (como antes)
    $capa = evento_capa_url($e);   // 27/12 (passo 115): cartaz ou capa automática - só para compartilhar e na prévia do link
    $oficial = evento_link_oficial($e);
    $terminou = evento_terminou($e);
    $quando = evento_quando($e); $hr = evento_horario($e);
    $onde = implode(', ', array_filter([$e['local_nome'], $e['endereco']]));
    $mapa = $onde !== '' ? 'https://www.google.com/maps/search/?' . http_build_query(['api' => 1, 'query' => "$onde, $nome_cidade - $uf"]) : null;

    $ld = ['@context' => 'https://schema.org', '@type' => 'Event', 'name' => $e['titulo'], 'url' => $url,
        'startDate' => $e['data_inicio'] . ($e['hora_inicio'] ? 'T' . substr($e['hora_inicio'], 0, 5) . ':00-03:00' : ''),
        'eventStatus' => 'https://schema.org/EventScheduled', 'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
        'location' => ['@type' => 'Place', 'name' => $e['local_nome'] ?: $nome_cidade,
            'address' => array_filter(['@type' => 'PostalAddress', 'streetAddress' => $e['endereco'], 'addressLocality' => $nome_cidade, 'addressRegion' => $uf, 'addressCountry' => 'BR'])]];
    if ($e['data_fim'] || $e['hora_fim']) $ld['endDate'] = ($e['data_fim'] ?: $e['data_inicio']) . ($e['hora_fim'] ? 'T' . substr($e['hora_fim'], 0, 5) . ':00-03:00' : '');
    if ($e['descricao']) $ld['description'] = mb_substr($e['descricao'], 0, 500);
    $ld['image'] = [$capa];
    if ($oficial) $ld['sameAs'] = $oficial;

    $descricao = $e['titulo'] . ' em ' . $nome_cidade . ' (' . $uf . '): ' . $quando . ($hr ? ", $hr" : '') . ($onde ? ", $onde" : '') . '.'
        . ($e['descricao'] ? ' ' . mb_substr(preg_replace('/\s+/u', ' ', $e['descricao']), 0, 160) : '');
    pagina_inicio($e['titulo'] . " - $nome_cidade | Eventos | Localiza Fácil App", mb_substr($descricao, 0, 300), 'web',
        ['canonica' => $url, 'imagem' => $capa, 'noindex' => $terminou || !cidade_no_google((string)$e['cidade']), 'head' => web_json_ld($ld, $ld_trilha), 'anuncios' => true]);
    ?>
<main class="ficha">
  <div class="conteudo">
    <?= $trilha ?>
    <article class="ficha-caixa evento-pagina">
      <?php if ($imagem): ?><img class="evento-capa" src="<?= h($imagem) ?>" alt="<?= h($e['titulo']) ?>"><?php endif ?>
      <header class="ficha-topo">
        <?= evento_folhinha($e) ?>
        <div>
          <h1><?= h($e['titulo']) ?></h1>
          <p class="ficha-sub"><?= h(ucfirst($quando)) ?><?= $hr ? ' · ' . h($hr) : '' ?></p>
          <?php if ($terminou): ?><p class="ficha-selos"><span class="selo-fechado">Este evento já aconteceu</span></p><?php else: ?><p class="ficha-selos"><?= evento_faltam_html($e) ?></p><?php endif ?>
        </div>
      </header>

      <div class="ficha-botoes">
        <?php if ($oficial): ?><a class="botao amarelo" href="<?= h($oficial) ?>" rel="noopener" target="_blank">Página oficial do evento</a><?php endif ?>
        <?php if (!$terminou): ?><a class="botao contorno" href="<?= h(evento_google_agenda($e)) ?>" rel="nofollow noopener" target="_blank">Salvar na minha agenda</a><?php endif ?>
        <?php if ($mapa): ?><a class="botao contorno" href="<?= h($mapa) ?>" rel="nofollow noopener" target="_blank">Como chegar</a><?php endif ?>
        <button type="button" class="botao contorno" id="ev-compartilhar">Compartilhar</button>
      </div>
      <script>
        // 27/12 (passo 115): compartilhar com a imagem do evento (capa automática ou cartaz) pelo compartilhar do celular;
        // sem suporte a arquivo, manda só o link; no computador, baixa a imagem. A imagem é baixada antes do toque
        // (o celular só deixa abrir o compartilhar logo depois do toque).
        (function () {
          var b = document.getElementById('ev-compartilhar'); if (!b) return;
          var capa = <?= json_encode($capa) ?>, link = <?= json_encode($url) ?>;
          var texto = <?= json_encode($e['titulo'] . ' - ' . ucfirst($quando) . ($hr ? ', ' . $hr : '') . ($onde ? ', ' . $onde : '') . '. Veja no Localiza Fácil:') ?>;
          var arquivo = null;
          setTimeout(function () {
            fetch(capa).then(function (r) { return r.blob(); }).then(function (bl) {
              try { arquivo = new File([bl], 'evento-localiza-facil.jpg', { type: 'image/jpeg' }); } catch (e) {}
            }).catch(function () {});
          }, 1200);
          b.addEventListener('click', function () {
            if (arquivo && navigator.canShare && navigator.canShare({ files: [arquivo] })) {
              navigator.share({ files: [arquivo], text: texto + '\n' + link }).catch(function () {});
            } else if (navigator.share) {
              navigator.share({ title: document.title, text: texto, url: link }).catch(function () {});
            } else {
              var a = document.createElement('a'); a.href = capa; a.download = 'evento-localiza-facil.jpg';
              document.body.appendChild(a); a.click(); a.remove();
            }
          });
        })();
      </script>

      <div class="ficha-colunas">
        <div>
          <?php if ($e['descricao']): ?><h2>Sobre o evento</h2><p><?= nl2br(h($e['descricao'])) ?></p><?php endif ?>
        </div>
        <div>
          <h2>Quando</h2>
          <p><?= h(ucfirst($quando)) ?><?= $hr ? '<br>' . h($hr) : '' ?></p>
          <h2>Onde</h2>
          <p><?= $e['local_nome'] ? '<b>' . h($e['local_nome']) . '</b><br>' : '' ?><?= $e['endereco'] ? h($e['endereco']) . '<br>' : '' ?><?= h("$nome_cidade - $uf") ?></p>
          <?php if ($e['preco']): ?><h2>Entrada</h2><p><?= h($e['preco']) ?></p><?php endif ?>
        </div>
      </div>
      <p class="discreto">Datas e valores podem mudar: confira sempre na página oficial do evento.</p>
    </article>
    <p><a class="botao contorno" href="<?= h(url_eventos($cidade)) ?>">← Todos os eventos de <?= h($nome_cidade) ?></a></p>
  </div>
  <?= web_baixe_app($cidade) ?>
</main>
<?php
    pagina_fim();
}

// ---------- 27/12 (pedido do usuário): página "Eventos na região" (/eventos/) com filtros ----------
const EV_QUANDO = ['' => 'Todos', 'hoje' => 'Hoje', 'fds' => 'Este fim de semana', '7d' => 'Próximos 7 dias', 'mes' => 'Este mês'];

/** Filtros da página (vindos do ?): c (cidade), quando, gratis, q (busca). Valores inválidos viram vazio. */
function eventos_regiao_filtros(array $g): array {
    $c = (string)($g['c'] ?? '');
    $quando = (string)($g['quando'] ?? '');
    return ['c' => isset(CIDADES[$c]) ? $c : '', 'quando' => isset(EV_QUANDO[$quando]) ? $quando : '',
        'gratis' => !empty($g['gratis']) ? '1' : '', 'q' => trim(mb_substr((string)($g['q'] ?? ''), 0, 60))];
}
/** Período do filtro "quando": [primeiro dia, último dia] ou null (todos). */
function eventos_regiao_periodo(string $quando): ?array {
    $hoje = new DateTimeImmutable(hoje());
    return match ($quando) {
        'hoje' => [$hoje, $hoje],
        'fds' => (int)$hoje->format('N') >= 6 ? [$hoje, $hoje->modify('sunday this week')]
            : [$hoje->modify('friday this week'), $hoje->modify('sunday this week')],
        '7d' => [$hoje, $hoje->modify('+6 days')],
        'mes' => [$hoje, $hoje->modify('last day of this month')],
        default => null,
    };
}
/** Eventos que ainda não terminaram, com os filtros, em ordem cronológica (próxima data, como na inicial). */
function eventos_regiao(array $f): array {
    if (!eventos_prontos() || !CIDADES) return [];
    $cidades = $f['c'] !== '' ? [$f['c']] : array_keys(CIDADES);
    $sql = 'visivel = 1 AND cidade IN (' . implode(',', array_fill(0, count($cidades), '?')) . ') AND COALESCE(data_fim, data_inicio) >= CURDATE()';
    $p = $cidades;
    if ($per = eventos_regiao_periodo($f['quando'])) {
        $sql .= ' AND data_inicio <= ? AND COALESCE(data_fim, data_inicio) >= ?';
        array_push($p, $per[1]->format('Y-m-d'), $per[0]->format('Y-m-d'));
    }
    if ($f['gratis']) $sql .= " AND preco REGEXP '^(gr[aá]tis|gratuit|entrada (livre|franca))'";
    if ($f['q'] !== '') {
        $sql .= ' AND (titulo LIKE ? OR descricao LIKE ? OR local_nome LIKE ?)';
        $t = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $f['q']) . '%';
        array_push($p, $t, $t, $t);
    }
    return linhas("SELECT * FROM eventos WHERE $sql ORDER BY GREATEST(data_inicio, CURDATE()), data_inicio < CURDATE(),
        hora_inicio IS NULL, hora_inicio, COALESCE(data_fim, data_inicio), id LIMIT 300", $p);
}
/** Endereço da página com os filtros ($muda troca alguns). */
function url_eventos_regiao(array $f = [], array $muda = []): string {
    $q = array_filter(array_merge($f, $muda), fn($v) => $v !== '' && $v !== null);
    return url('eventos/') . ($q ? '?' . http_build_query($q) : '');
}

function web_pagina_eventos_regiao(array $f): void {
    $eventos = eventos_regiao($f);
    $todos = eventos_regiao(['c' => '', 'quando' => '', 'gratis' => '', 'q' => '']);
    $por_cidade = array_count_values(array_column($todos, 'cidade'));
    $filtrado = $f['c'] !== '' || $f['quando'] !== '' || $f['gratis'] || $f['q'] !== '';
    [$trilha, $ld_trilha] = web_trilha([['Eventos na região', null]]);
    $ld = ['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => 'Eventos na região',
        'itemListElement' => array_map(fn($e, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'url' => web_absoluta(url_evento($e)), 'name' => $e['titulo']],
            $todos, array_keys($todos))];
    $nomes = array_values(array_map(fn($c) => $c[0], CIDADES));
    pagina_inicio('Eventos na região: shows, festas e feiras | Localiza Fácil App',
        'Agenda de eventos de ' . implode(', ', array_slice($nomes, 0, -1)) . ' e ' . end($nomes) . ': shows, festas, feiras, corridas e campeonatos, com data, local e entrada.',
        'web', ['canonica' => web_absoluta(url('eventos/')), 'noindex' => $filtrado || !$todos, 'head' => web_json_ld($ld_trilha, $ld), 'anuncios' => true]);
    $chip = fn(string $txt, array $muda, bool $ativo) => '<a href="' . h(url_eventos_regiao($f, $muda)) . '"' . ($ativo ? ' class="ativo" aria-current="true"' : '') . '>' . h($txt) . '</a>';
    ?>
<main>
  <section class="web-topo"><div class="conteudo">
    <?= $trilha ?>
    <h1>Eventos na <mark>região</mark></h1>
    <p class="lead">Shows, festas, feiras, corridas e campeonatos das cidades do Localiza Fácil, em ordem de data.</p>
  </div></section>
  <section class="branco"><div class="conteudo">
    <form class="ev-filtros" method="get" action="<?= h(url('eventos/')) ?>">
      <label><span>Cidade</span>
        <select name="c" onchange="this.form.submit()">
          <option value="">Todas as cidades (<?= count($todos) ?>)</option>
          <?php foreach (CIDADES as $s => $c): if (empty($por_cidade[$s])) continue; ?>
            <option value="<?= h($s) ?>"<?= $f['c'] === $s ? ' selected' : '' ?>><?= h($c[0]) ?> (<?= (int)$por_cidade[$s] ?>)</option>
          <?php endforeach ?>
        </select></label>
      <label><span>Procurar</span><input type="search" name="q" value="<?= h($f['q']) ?>" placeholder="Ex.: show, futsal, feira"></label>
      <label class="marcar"><input type="checkbox" name="gratis" value="1"<?= $f['gratis'] ? ' checked' : '' ?> onchange="this.form.submit()"> Só gratuitos</label>
      <?php if ($f['quando'] !== ''): ?><input type="hidden" name="quando" value="<?= h($f['quando']) ?>"><?php endif ?>
      <button class="botao">Filtrar</button>
    </form>
    <p class="chips ev-quando"><?php foreach (EV_QUANDO as $k => $txt) echo $chip($txt, ['quando' => $k], $f['quando'] === $k) ?></p>

    <?php if (!$eventos): ?>
      <p class="aviso ok">Nenhum evento com esses filtros. <?php if ($filtrado): ?><a href="<?= h(url('eventos/')) ?>">Ver todos os eventos</a><?php endif ?></p>
    <?php else: ?>
      <p class="discreto"><?= web_qtd(count($eventos), 'evento', 'eventos') ?><?= $filtrado ? ' com esses filtros · <a href="' . h(url('eventos/')) . '">limpar filtros</a>' : '' ?></p>
      <div class="agenda">
      <?php $grupo = null; foreach ($eventos as $e):
          $g = $e['data_inicio'] < hoje() ? 'agora' : ($e['data_inicio'] === hoje() ? 'hoje' : substr($e['data_inicio'], 0, 7));
          if ($g !== $grupo): if ($grupo !== null) echo '</ol>'; $grupo = $g; ?>
            <h2 class="agenda-mes"><?= $g === 'agora' ? 'Acontecendo agora' : ($g === 'hoje' ? 'Hoje' : h(ucfirst(MESES[(int)substr($g, 5, 2)]) . (substr($g, 0, 4) !== date('Y') ? ' de ' . substr($g, 0, 4) : ''))) ?></h2>
            <ol class="agenda-lista agenda-inicio">
          <?php endif ?>
          <li><a class="evento-cartao" href="<?= h(url_evento($e)) ?>">
            <?= evento_folhinha($e) ?>
            <span class="evento-info">
              <b><?= h($e['titulo']) ?></b>
              <span><?= h(evento_quando($e)) ?><?= ($hr = evento_horario($e)) ? ' · ' . h($hr) : '' ?></span>
              <span>📍 <?= h(($e['local_nome'] ? $e['local_nome'] . ', ' : '') . nome_cidade($e['cidade'])) ?></span>
              <?php if ($e['preco']): ?><span class="evento-preco"><?= h($e['preco']) ?></span><?php endif ?>
              <?= evento_faltam_html($e) ?>
            </span>
          </a></li>
      <?php endforeach ?>
      </ol></div>
    <?php endif ?>
    <h2 class="h-pequeno">Agenda de cada cidade</h2>
    <p class="chips"><?php foreach (CIDADES as $s => $c) echo '<a href="' . h(url_eventos($s)) . '">' . h($c[0]) . (!empty($por_cidade[$s]) ? ' <small>' . (int)$por_cidade[$s] . '</small>' : '') . '</a>' ?></p>
    <?= evento_convite_divulgar() ?>
  </div></section>
  <section class="verde baixe"><div class="conteudo"><h2>Leve o Localiza Fácil no bolso</h2>
    <p class="intro">A agenda e o comércio da sua cidade no celular, com aviso dos eventos.</p><div class="lojas"><?= botoes_lojas() ?></div></div></section>
</main>
<?php
    pagina_fim();
}
