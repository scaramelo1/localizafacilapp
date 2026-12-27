<?php
// Versão web com SEO (passo 21): páginas públicas de cidade, área, tipo e ficha, para quem procura no Google
// ("dentista em São João da Boa Vista") cair no Localiza Fácil. Só mostra o que já aparece no app (visivel()).
// Endereços (helpers em inc/guia.php):
//   /<cidade>/                    cidade (nome completo: sao-joao-da-boa-vista)
//   /<cidade>/<area>/             área (slug da categoria)       ?pagina=2  ?bairro=Centro (filtro não indexado)
//   /<cidade>/<area>/<tipo>/      tipo de negócio (indexado só com 3+ comércios)
//   /<cidade>/c/<nome>-<id>       ficha do comércio
//   /<cidade>/buscar?q=           busca (não indexada)
//   /<cidade>/eventos/ e /<cidade>/eventos/<nome>-<id>   agenda de eventos (inc/eventos.php, passo 32)
//   /sitemap.xml, /sitemap-<cidade>-<tipo>.xml, /sitemap-<tipo>.xml e /sitemap-<cidade>.xml (ver "sitemap" abaixo)
// Rotas: publico/.htaccess manda o que não é arquivo para publico/web.php.
declare(strict_types=1);
require_once __DIR__ . '/guia.php';
require_once __DIR__ . '/pagina.php';
require_once __DIR__ . '/ofertas.php';   // 19/11: Oferta da semana na ficha e na página da cidade
require_once __DIR__ . '/web-conteudo.php';
require_once __DIR__ . '/numeros.php';   // 25/11: aparições no site (aparicao_marca)   // 20/11 (passo 119): sobre, mais conhecidos, vizinhas e perguntas

const WEB_POR_PAGINA = 30;
const WEB_TIPO_MINIMO = 3;          // tipo com menos comércios que isso não vai para o Google (página fraca)
const WEB_CACHE_SEGUNDOS = 3600;    // listas guardadas prontas por 1 hora (VPS de 1 GB e robôs de busca)

// ---------- cache em arquivo ----------
/** Devolve o HTML guardado (até 1 h) ou gera com $gerar (que dá echo) e guarda. Sem pasta gravável, só gera. */
function web_cache(string $chave, callable $gerar, int $segundos = WEB_CACHE_SEGUNDOS): string {
    $dir = web_cache_dir();
    // 23/11 (passo 76): o nome do arquivo começa pelo tipo e pela cidade ("cidade-sao-joao-…", "lista-aguai-…"), para
    // aprovar uma ficha apagar só as páginas da cidade dela (web_cache_limpar_cidade) e não o site inteiro
    $pre = implode('-', array_slice(explode('|', preg_replace('/[^a-z0-9|-]+/', '', strtolower($chave))), 0, 2));
    $arq = $dir ? "$dir/" . ($pre !== '' ? "$pre-" : '') . hash('sha256', $chave . '|' . hoje()) . '.html' : null;   // hoje(): a ordem muda todo dia
    if ($arq && is_file($arq) && filemtime($arq) > time() - $segundos) return (string)file_get_contents($arq);
    ob_start();
    $gerar();
    $html = (string)ob_get_clean();
    if ($arq) {
        @file_put_contents("$arq.tmp", $html, LOCK_EX);
        @rename("$arq.tmp", $arq);
        if (random_int(1, 200) === 1) web_cache_limpar(2 * 86400);   // de vez em quando apaga os velhos
    }
    return $html;
}

// ---------- dados ----------
function web_categorias(): array {
    static $c = null;
    if ($c !== null) return $c;
    $c = [];
    foreach (linhas('SELECT id, nome, slug, icone, cor FROM categorias WHERE ativa = 1 ORDER BY ordem, nome') as $l) $c[$l['slug']] = $l;
    return $c;
}
/** Áreas da cidade com o total (só as que têm comércio). */
function web_areas(string $cidade): array {
    return array_filter(categorias_ativas($cidade), fn($a) => $a['total'] > 0);
}
function web_total_cidade(string $cidade): int {
    return (int)valor('SELECT COUNT(*) FROM profissionais p JOIN categorias c ON c.id = p.categoria_id WHERE ' . visivel($cidade));
}
/** Tipos da área com 3+ comércios: [nome, total]. */
function web_tipos(string $cidade, int $categoria_id, int $minimo = WEB_TIPO_MINIMO): array {
    return linhas('SELECT p.tipo AS nome, COUNT(*) AS total FROM profissionais p JOIN categorias c ON c.id = p.categoria_id
        WHERE ' . visivel($cidade) . ' AND p.categoria_id = ? AND p.tipo IS NOT NULL AND p.tipo <> \'\'
        GROUP BY p.tipo HAVING total >= ? ORDER BY total DESC, p.tipo', [$categoria_id, $minimo]);
}
/** Slug do tipo no endereço -> nome do tipo como está no banco (ou null). */
function web_tipo_do_slug(string $cidade, int $categoria_id, string $slug): ?string {
    foreach (linhas('SELECT DISTINCT p.tipo FROM profissionais p JOIN categorias c ON c.id = p.categoria_id
        WHERE ' . visivel($cidade) . ' AND p.categoria_id = ? AND p.tipo IS NOT NULL', [$categoria_id]) as $t)
        if (slug_web($t['tipo']) === $slug) return $t['tipo'];
    return null;
}
/** Filtro da lista (área, tipo e bairro) em SQL + parâmetros. */
function web_filtro(string $cidade, int $categoria_id, ?string $tipo, ?string $bairro): array {
    $sql = visivel($cidade) . ' AND p.categoria_id = ?';
    $par = [$categoria_id];
    if ($tipo !== null) { $sql .= ' AND p.tipo = ?'; $par[] = $tipo; }
    if ($bairro !== null) { $sql .= ' AND p.bairro = ?'; $par[] = $bairro; }
    return [$sql, $par];
}
/** Uma página da lista, na mesma ordem justa do app (Destaque, ficha paga, com avaliação, sorteio do dia). */
function web_contar(string $cidade, int $categoria_id, ?string $tipo, ?string $bairro): int {
    [$sql, $par] = web_filtro($cidade, $categoria_id, $tipo, $bairro);
    return (int)valor("SELECT COUNT(*) FROM profissionais p JOIN categorias c ON c.id = p.categoria_id WHERE $sql", $par);
}
/** Plano D, passo 7: quantas fichas da lista estão no Google (área ou tipo vai para o Google com WEB_TIPO_MINIMO+). */
function web_contar_no_google(string $cidade, int $categoria_id, ?string $tipo): int {
    if (!cidade_no_google($cidade)) return 0;
    [$sql, $par] = web_filtro($cidade, $categoria_id, $tipo, null);
    return (int)valor("SELECT COUNT(*) FROM profissionais p JOIN categorias c ON c.id = p.categoria_id WHERE $sql AND " . sql_no_google(), $par);
}
function web_lista(string $cidade, int $categoria_id, ?string $tipo, ?string $bairro, int $pagina): array {
    [$sql, $par] = web_filtro($cidade, $categoria_id, $tipo, $bairro);
    return linhas('SELECT ' . CAMPOS_RESUMO . ", p.endereco FROM profissionais p JOIN categorias c ON c.id = p.categoria_id
        WHERE $sql ORDER BY " . SQL_DESTAQUE . ' DESC, ' . SQL_FICHA_PAGA . ' DESC, ' . SQL_CONFIRMADA . ' DESC, ' . SQL_COM_HORARIO . ' DESC, p.total_avaliacoes > 0 DESC, RAND(?)
        LIMIT ' . WEB_POR_PAGINA . ' OFFSET ' . (max(1, $pagina) - 1) * WEB_POR_PAGINA, [...$par, semente_dia()]);
}
/**
 * 19/11: "Aberto agora". Só dá para saber de quem informou o horário (painel do dono), então a lista com o filtro mostra
 * só esses, abertos neste minuto, na mesma ordem justa. Não vai para o cache nem para o Google (muda a cada minuto).
 */
function web_abertos(string $cidade, int $categoria_id, ?string $tipo, ?string $bairro): array {
    [$sql, $par] = web_filtro($cidade, $categoria_id, $tipo, $bairro);
    $todos = linhas('SELECT ' . CAMPOS_RESUMO . ", p.endereco, p.horarios FROM profissionais p JOIN categorias c ON c.id = p.categoria_id
        WHERE $sql AND p.horarios IS NOT NULL AND p.horarios NOT IN ('', '[]', '{}') ORDER BY " . SQL_DESTAQUE . ' DESC, ' . SQL_FICHA_PAGA . ' DESC, p.total_avaliacoes > 0 DESC, RAND(?)
        LIMIT 500', [...$par, semente_dia()]);
    return array_values(array_filter($todos, fn($p) => aberto_agora(horarios_ler($p['horarios'])) === true));
}
/** Botão liga/desliga "Aberto agora" (mantém o bairro e o termo da busca). */
function web_botao_aberto(string $base, bool $ligado, array $manter = []): string {
    $q = array_filter($manter, fn($v) => $v !== null && $v !== '');
    if (!$ligado) $q['aberto'] = 1;
    $href = $base . ($q ? '?' . http_build_query($q) : '');
    return '<a class="filtro-aberto' . ($ligado ? ' ligado' : '') . '" href="' . h($href) . '" rel="nofollow">'
        . ($ligado ? '✕ Ver todos (aberto ou não)' : '🟢 Aberto agora') . '</a>';
}
/** Aviso da lista "Aberto agora": poucos informaram o horário, e o dono pode informar o dele. */
function web_aviso_aberto(int $achados): string {
    return '<p class="aviso-aberto">' . ($achados ? '<b>' . web_qtd($achados, 'lugar aberto', 'lugares abertos') . ' agora</b> entre os que informaram o horário.'
            : '<b>Nenhum lugar com horário informado está aberto agora.</b>')
        . ' Muitos comércios ainda não informaram o horário no Localiza Fácil.'
        . ' É dono? <a href="' . h(url('busca.php')) . '" rel="nofollow">Informe o seu horário de graça</a> e apareça aqui.</p>';
}
/** Bairros da lista (sem o filtro de bairro), para o filtro. */
function web_bairros(string $cidade, int $categoria_id, ?string $tipo): array {
    [$sql, $par] = web_filtro($cidade, $categoria_id, $tipo, null);
    return array_column(linhas("SELECT p.bairro FROM profissionais p JOIN categorias c ON c.id = p.categoria_id
        WHERE $sql AND p.bairro IS NOT NULL AND p.bairro <> '' GROUP BY p.bairro ORDER BY p.bairro LIMIT 200", $par), 'bairro');
}
/** Ficha visível pelo número, com a área (slug) e só de cidade ativa. */
/** 22/11 (passo 42): ficha fora do app (pausada, de teste) aberta por alguém da equipe: prévia, sem visivel(). */
function web_ficha_previa(int $id): ?array {
    if ($id <= 0 || !da_equipe()) return null;
    $p = linha('SELECT p.*, ' . SQL_DESTAQUE . ' AS destaque_pago, c.id AS categoria_id, c.nome AS categoria, c.slug AS categoria_slug, c.icone, c.cor
        FROM profissionais p JOIN categorias c ON c.id = p.categoria_id WHERE p.id = ?', [$id]);
    return $p && isset(CIDADES[$p['cidade']]) ? ficha_publica($p) : null;   // 23/11 (passo 72): sem os campos do Básico se não pagou
}

function web_ficha(int $id): ?array {
    if ($id <= 0) return null;
    $p = linha('SELECT p.*, ' . SQL_DESTAQUE . ' AS destaque_pago, c.id AS categoria_id, c.nome AS categoria, c.slug AS categoria_slug, c.icone, c.cor
        FROM profissionais p JOIN categorias c ON c.id = p.categoria_id WHERE p.id = ? AND ' . visivel(), [$id]);
    return $p && isset(CIDADES[$p['cidade']]) ? ficha_publica($p) : null;   // 23/11 (passo 72): sem os campos do Básico se não pagou
}
/** "Outros dentistas em São João": do mesmo tipo (ou da mesma área, se o tipo tiver poucos). Devolve [lista, do mesmo tipo?]. */
function web_parecidos(array $p, int $limite = 6): array {
    $campos = 'SELECT ' . CAMPOS_RESUMO . ' FROM profissionais p JOIN categorias c ON c.id = p.categoria_id WHERE ' . visivel($p['cidade']) . ' AND p.id <> ?';
    $ordem = ' ORDER BY ' . SQL_DESTAQUE . ' DESC, ' . SQL_FICHA_PAGA . ' DESC, ' . SQL_COM_HORARIO . " DESC, RAND(?) LIMIT $limite";
    $r = $p['tipo'] ? linhas("$campos AND p.tipo = ?$ordem", [$p['id'], $p['tipo'], semente_dia() + (int)$p['id']]) : [];
    if (count($r) >= 3) return [$r, true];
    return [linhas("$campos AND p.categoria_id = ?$ordem", [$p['id'], $p['categoria_id'], semente_dia() + (int)$p['id']]), false];
}

// ---------- perto daqui e localização (22/11, passo 55: B e C) ----------
// Ponto do mapa exato só quando veio do Google. 'rua' é UM ponto para a rua inteira (toda a Av. João Pinheiro no mesmo
// lugar), 'endereco' e 'bairro' também se repetem: com eles a distância sairia errada ("a 10 m" de tudo).
const GEO_PRECISOS = ['google'];
function web_geo_preciso(array $p): bool {
    return $p['lat'] !== null && $p['lng'] !== null && in_array((string)($p['geo_origem'] ?? ''), GEO_PRECISOS, true);
}
/** Metros -> "a 150 m" / "a 1,2 km". */
function web_distancia_txt(float $m): string {
    return $m < 1000 ? 'a ' . max(10, (int)(round($m / 10) * 10)) . ' m' : 'a ' . number_format($m / 1000, 1, ',', '') . ' km';
}
/** Distância em metros entre dois pontos (conta plana: serve para poucos km). */
function web_metros(float $lat1, float $lng1, float $lat2, float $lng2): float {
    return 111320 * sqrt(($lat1 - $lat2) ** 2 + (($lng1 - $lng2) * cos(deg2rad($lat1))) ** 2);
}
/** "Av. João Pinheiro, 5638" -> ['Av. João Pinheiro', 5638]; sem número -> null. */
function web_rua_numero(?string $endereco): ?array {
    $e = trim((string)$endereco);
    if (!preg_match('/^(.{4,80}?)[,\s]+(?:n[º°o.]*\s*)?(\d{1,5})(?!\d)/iu', $e, $m)) return null;
    $rua = trim($m[1], " ,.-");
    if (preg_match('/^(km|br|sp|mg|rod)\b/iu', $rua) || mb_strlen($rua) < 4) return null;
    return [$rua, (int)$m[2]];
}
/** Um de cada área (primeiro áreas diferentes da ficha), até $limite, na ordem em que vieram. */
function web_variados(array $p, array $r, int $limite): array {
    $nome = mb_strtolower(nome_curto((string)$p['nome']));
    $r = array_values(array_filter($r, fn($x) => mb_strtolower(nome_curto((string)$x['nome'])) !== $nome));   // a mesma loja cadastrada 2x
    $escolhidos = []; $areas = []; $tipos = [];
    foreach ([true, false] as $outra_area) {   // 1ª volta: áreas diferentes da ficha; 2ª: completa com tipos diferentes
        foreach ($r as $x) {
            if (count($escolhidos) >= $limite) break 2;
            if (isset($escolhidos[$x['id']])) continue;
            $tipo = mb_strtolower((string)($x['tipo'] ?: $x['categoria']));
            if ($outra_area ? ((int)$x['categoria_id'] === (int)$p['categoria_id'] || isset($areas[$x['categoria_id']])) : isset($tipos[$tipo])) continue;
            $escolhidos[$x['id']] = $x; $areas[$x['categoria_id']] = 1; $tipos[$tipo] = 1;
        }
    }
    return array_values($escolhidos);
}
/**
 * Vizinhos da ficha. Com ponto exato: ['modo' => 'perto', 'itens' => [... 'distancia' em metros]] (até 1,5 km, ponto
 * exato também). Sem ponto exato mas com rua e número: ['modo' => 'rua', 'rua' => 'Av. ...', 'itens' => [... 'numero']],
 * os da mesma rua com o número mais perto. Nada: null.
 */
function web_perto(array $p, int $limite = 6, int $raio = 1500): ?array {
    $vis = visivel($p['cidade']);
    if (web_geo_preciso($p)) {
        $lat = (float)$p['lat']; $lng = (float)$p['lng']; $cos = cos(deg2rad($lat));
        $f = fn(float $x) => sprintf('%.7F', $x);
        $dist = '111320 * SQRT(POW(p.lat - ' . $f($lat) . ', 2) + POW((p.lng - ' . $f($lng) . ') * ' . $f($cos) . ', 2))';
        $dlat = $raio / 111320; $dlng = $raio / (111320 * max($cos, 0.1));
        $r = linhas('SELECT ' . CAMPOS_RESUMO . ", $dist AS distancia FROM profissionais p JOIN categorias c ON c.id = p.categoria_id
            WHERE $vis AND p.id <> ? AND p.geo_origem IN ('" . implode("','", GEO_PRECISOS) . "')
              AND p.lat BETWEEN ? AND ? AND p.lng BETWEEN ? AND ?
            HAVING distancia <= $raio ORDER BY distancia LIMIT 120",
            [(int)$p['id'], $lat - $dlat, $lat + $dlat, $lng - $dlng, $lng + $dlng]);
        $itens = web_variados($p, $r, $limite);
        usort($itens, fn($a, $b) => $a['distancia'] <=> $b['distancia']);
        if (count($itens) >= 2) return ['modo' => 'perto', 'itens' => $itens];
    }
    $rn = web_rua_numero($p['endereco'] ?? null);
    if (!$rn) return null;
    [$rua, $num] = $rn;
    $como = strtr($rua, ['\\' => '\\\\', '%' => '\%', '_' => '\_']) . '%';
    $r = [];
    foreach (linhas('SELECT ' . CAMPOS_RESUMO . ", p.endereco FROM profissionais p JOIN categorias c ON c.id = p.categoria_id
        WHERE $vis AND p.id <> ? AND p.endereco LIKE ? LIMIT 400", [(int)$p['id'], $como]) as $x) {
        $o = web_rua_numero($x['endereco']);
        if (!$o || mb_strtolower($o[0]) !== mb_strtolower($rua)) continue;   // "Rua São Paulo" não é "Rua São Paulo Filho"
        $x['numero'] = $o[1]; $x['longe'] = abs($o[1] - $num); $r[] = $x;
    }
    usort($r, fn($a, $b) => $a['longe'] <=> $b['longe'] ?: $a['id'] <=> $b['id']);
    $r = array_values(array_filter($r, fn($x) => $x['longe'] <= 1500));   // numeração: até uns 15 quarteirões
    $itens = web_variados($p, $r, $limite);
    usort($itens, fn($a, $b) => $a['numero'] <=> $b['numero']);
    return count($itens) >= 2 ? ['modo' => 'rua', 'rua' => $rua, 'itens' => $itens] : null;
}
/** Corta o texto em até $max letras sem partir palavra ("... produtos para o corpo…"). */
function web_corte_palavra(string $t, int $max): string {
    if (mb_strlen($t) <= $max) return $t;
    $c = mb_substr($t, 0, $max);
    $c = preg_replace('/\s+\S*$/u', '', $c) ?: $c;
    return rtrim($c, " ,.;:-") . '…';
}
/** Centro da cidade (tabela cidades) ou null. */
function web_centro_cidade(string $cidade): ?array {
    static $c = [];
    if (!array_key_exists($cidade, $c)) {
        $l = linha('SELECT lat, lng FROM cidades WHERE slug = ?', [$cidade]);
        $c[$cidade] = $l && $l['lat'] !== null ? [(float)$l['lat'], (float)$l['lng']] : null;
    }
    return $c[$cidade];
}
/** Quantos comércios do Localiza Fácil há no mesmo bairro (para o texto da localização). */
function web_qtd_bairro(array $p): int {
    if (!$p['bairro']) return 0;
    return (int)valor('SELECT COUNT(*) FROM profissionais p JOIN categorias c ON c.id = p.categoria_id WHERE ' . visivel($p['cidade']) . ' AND p.bairro = ?', [$p['bairro']]);
}
/**
 * Frase da localização: "Fica no bairro Bortolan, a 2,3 km do centro de Poços de Caldas. No bairro, o Localiza Fácil
 * tem 85 comércios e serviços." Só com o que é verdade: sem ponto preciso, sem a distância; sem bairro, sem o bairro.
 */
/**
 * 23/11 (passo 78, avaliação: ficha vazia): um parágrafo próprio em toda ficha, só com fatos que o site tem (nada inventado):
 * onde fica e como aparece; posição entre os do mesmo tipo pelas avaliações do Google Maps (quando está no topo); quantos do
 * mesmo tipo há no bairro; e como falar com o comércio / o horário de hoje. Cada ficha fica com uma frase que só ela tem.
 */
function web_resumo_ficha(array $p, ?string $tipo, string $nome_cidade, string $uf, array $h): string {
    $nome = nome_curto((string)$p['nome']);
    $bairro = trim((string)($p['bairro'] ?? ''));
    $centro = (bool)preg_match('/^centro$/iu', $bairro);
    $onde = $bairro !== '' ? ($centro ? "no Centro de $nome_cidade ($uf)" : "no bairro $bairro, em $nome_cidade ($uf)") : "em $nome_cidade ($uf)";
    $tipo_min = $tipo ? mb_strtolower($tipo) : null;
    $f = [$nome . ' fica ' . $onde . ($tipo ? (str_contains($onde, ',') ? ',' : '') . ' e aparece no Localiza Fácil como ' . $tipo_min : '') . '.'];
    if ($tipo) {
        $vis = visivel((string)$p['cidade']);
        $pop = (int)($p['popularidade'] ?? 0);
        if ($pop > 0) {
            $n = (int)valor("SELECT COUNT(*) FROM profissionais p JOIN categorias c ON c.id = p.categoria_id WHERE $vis AND p.tipo = ?", [$tipo]);
            $pos = 1 + (int)valor("SELECT COUNT(*) FROM profissionais p JOIN categorias c ON c.id = p.categoria_id WHERE $vis AND p.tipo = ? AND p.popularidade > ?", [$tipo, $pop]);
            if ($n >= 5) {
                if ($pos <= 3) $f[] = "É um dos 3 lugares de $tipo_min mais avaliados no Google Maps em $nome_cidade, entre $n da cidade.";
                elseif ($pos <= 10) $f[] = "Está entre os 10 lugares de $tipo_min mais avaliados no Google Maps em $nome_cidade, entre $n da cidade.";
                elseif ($pos <= $n * 0.25) $f[] = "Está entre os 25% de $tipo_min mais avaliados no Google Maps em $nome_cidade.";
            }
        }
        if ($bairro !== '') {
            $k = (int)valor("SELECT COUNT(*) FROM profissionais p JOIN categorias c ON c.id = p.categoria_id WHERE $vis AND p.tipo = ? AND p.bairro = ? AND p.id <> ?", [$tipo, $bairro, (int)$p['id']]);
            $no = $centro ? 'no Centro' : "no bairro $bairro";
            $f[] = $k === 0 ? "É o único lugar de $tipo_min $no no Localiza Fácil."
                : 'O Localiza Fácil tem mais ' . number_format($k, 0, ',', '.') . ' ' . ($k === 1 ? 'lugar' : 'lugares') . " de $tipo_min $no.";
        }
    }
    $meios = array_values(array_filter([!empty($p['whatsapp']) ? 'WhatsApp' : null,
        !empty($p['telefone']) && telefone_discar((string)$p['telefone']) !== telefone_discar((string)$p['whatsapp']) ? 'telefone' : null,
        !empty($p['site']) ? 'site' : null]));
    if ($meios) $f[] = 'Para falar com o comércio: ' . (count($meios) > 1 ? implode(', ', array_slice($meios, 0, -1)) . ' ou ' . end($meios) : $meios[0]) . '.';
    $hoje = $h[campo_de_hoje()] ?? null;
    if ($hoje) $f[] = 'Horário de hoje: ' . horario_campo_texto($hoje) . '.';
    elseif (!$h) $f[] = 'O horário ainda não foi informado.';
    return implode(' ', $f);
}
function web_local_texto(array $p, string $nome_cidade): string {
    $bairro = trim((string)$p['bairro']);
    $centro = web_geo_preciso($p) ? web_centro_cidade((string)$p['cidade']) : null;
    $m = $centro ? web_metros((float)$p['lat'], (float)$p['lng'], $centro[0], $centro[1]) : null;
    if ($m !== null && $m > 25000) $m = null;   // ponto fora da cidade: melhor não dizer
    $e_centro = $bairro !== '' && preg_match('/^centro$/iu', $bairro);
    if ($e_centro || ($m !== null && $m < 600 && $bairro === '')) $frase = "Fica no Centro de $nome_cidade.";
    elseif ($bairro !== '') $frase = "Fica no bairro $bairro" . ($m !== null ? ', ' . web_distancia_txt($m) . " do centro de $nome_cidade" : ", em $nome_cidade") . '.';
    elseif ($m !== null) $frase = 'Fica ' . web_distancia_txt($m) . " do centro de $nome_cidade.";
    else return '';
    $n = web_qtd_bairro($p);
    if ($bairro !== '' && $n >= 5) $frase .= ' No ' . ($e_centro ? 'Centro' : 'bairro') . ', o Localiza Fácil tem ' . web_qtd($n, 'comércio ou serviço', 'comércios e serviços') . '.';
    return $frase;
}

// ---------- horário ----------
// aberto_agora() foi para inc/horarios.php (19/11)
function campo_de_hoje(?int $agora = null): string {
    $dia = (int)date('N', $agora ?? time());
    return $dia === 6 ? 'sab' : ($dia === 7 ? 'dom' : 'semana');
}

// ---------- pedaços de HTML ----------
/**
 * 21/11 (pedido do usuário): lista de tags (chips) que recolhe no celular: mostra as primeiras $mostrar e o resto num
 * "+ Mais tipos (N)" / "− Menos tipos" (details/summary, funciona sem JavaScript; os links continuam no HTML para o Google).
 * $links = HTML de cada <a> já pronto.
 */
function web_chips(array $links, int $mostrar = 8, string $nome = 'tipos'): string {
    if (count($links) <= $mostrar + 2) return '<p class="chips">' . implode('', $links) . '</p>';
    $resto = array_slice($links, $mostrar);
    return '<div class="chips-caixa"><p class="chips">' . implode('', array_slice($links, 0, $mostrar)) . '</p>'
        . '<details class="chips-mais"><summary><span class="mais">+ Mais ' . h($nome) . ' (' . count($resto) . ')</span>'
        . '<span class="menos">− Menos ' . h($nome) . '</span></summary><p class="chips">' . implode('', $resto) . '</p></details></div>';
}
function web_num(int $n): string { return number_format($n, 0, ',', '.'); }
/** "1 dentista" / "97 comércios": plural simples para os textos. */
function web_qtd(int $n, string $um, string $varios): string { return web_num($n) . ' ' . ($n === 1 ? $um : $varios); }

/** Trilha "Início › Cidade › Área" (HTML + dados estruturados BreadcrumbList). $itens: [[nome, url relativa ou null]]. */
function web_trilha(array $itens): array {
    $html = '<nav class="trilha" aria-label="Você está em"><a href="' . h(url()) . '">Início</a>';
    $ld = [['@type' => 'ListItem', 'position' => 1, 'name' => 'Localiza Fácil App', 'item' => url_publica()]];
    foreach ($itens as $i => [$nome, $link]) {
        $html .= ' <span aria-hidden="true">›</span> ' . ($link ? '<a href="' . h($link) . '">' . h($nome) . '</a>' : '<span aria-current="page">' . h($nome) . '</span>');
        $item = ['@type' => 'ListItem', 'position' => $i + 2, 'name' => $nome];
        if ($link) $item['item'] = web_absoluta($link);
        $ld[] = $item;
    }
    return [$html . '</nav>', ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $ld]];
}
/** Endereço relativo do site (url()) -> completo (endereco_publico). */
function web_absoluta(string $relativa): string {
    $base = config()['url'];
    if ($base !== '' && str_starts_with($relativa, $base)) $relativa = substr($relativa, strlen($base));
    return url_publica($relativa);
}
function web_json_ld(array ...$dados): string {
    $html = '';
    foreach ($dados as $d) $html .= '<script type="application/ld+json">' . json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . "</script>\n";
    return $html;
}

/** Logo do comércio, ou o emoji da área no círculo com a cor dela. */
function web_logo(array $p, string $classe = 'cc-logo'): string {
    if ($p['foto']) return '<img class="' . $classe . '" src="' . h(foto_url($p['foto'])) . '" alt=""' . ($classe === 'cc-logo' ? ' loading="lazy"' : '') . ' width="64" height="64">';
    return '<i class="' . $classe . '" style="background:' . h(cor_comercio($p)) . '" aria-hidden="true">' . emoji_area(icone_comercio($p)) . '</i>';
}
/** Estrelas das avaliações do app ("★ 4,5 (3)"), vazio se não tem. */
function web_nota(array $p): string {
    $n = (int)$p['total_avaliacoes'];
    return $n ? '<span class="nota">★ ' . number_format((float)$p['nota_media'], 1, ',', '') . ' <small>(' . $n . ')</small></span>' : '';
}
/** Cartão de um comércio nas listas. */
function web_cartao(array $p): string {
    $sub = array_filter([$p['tipo'] ?: $p['categoria'], $p['bairro']]);
    return '<li class="cc' . ($p['destaque_pago'] ? ' cc-destaque' : '') . '"><a href="' . h(url_ficha($p)) . '">' . web_logo($p)
        . '<span class="cc-texto"><b>' . h($p['nome']) . '</b><small>' . h(implode(' · ', $sub)) . '</small>'
        . ($p['destaque_pago'] ? '<span class="selo-destaque">Destaque</span>'
            : (ficha_paga($p) ? '<span class="selo-completa">✓ Ficha completa</span>'
            : (!empty($p['tem_dono']) ? '<span class="selo-completa">✓ Confirmado pelo dono</span>'
            : (!empty($p['confirmado_em']) ? '<span class="selo-completa">' . (($p['confirmado_por'] ?? '') === 'dono' ? '✓ Confirmado pelo dono' : '✓ Dados conferidos') . '</span>' : ''))))   // passo 78; Plano D passo 8: conferida pela equipe
        . (!$p['destaque_pago'] && web_tem_horario($p) ? '<span class="selo-horario">🕒 Horário informado</span>' : '')   // passo 116
        . (!empty($p['destaque_pago']) && (int)($p['catalogo_itens'] ?? 0) > 0 ? '<span class="selo-catalogo">' . h(catalogo_modelo($p)['aba']) . '</span>' : '')   // passo 45
        . (!empty($p['catalogo_achou']) ? '<span class="cc-achou">' . h(catalogo_modelo($p)['curto']) . ': <b>' . h((string)$p['catalogo_achou']) . '</b></span>' : '')
        . web_nota($p) . '</span></a></li>';
}
function web_tem_horario(array $p): bool {
    $h = (string)($p['horarios'] ?? '');
    return $h !== '' && !in_array($h, ['[]', '{}'], true);
}
/**
 * 19/11 (avaliação do site): tudo o que falta na ficha num bloco só, em vez de um quadro 🔒 por item.
 * Cada linha tem o seu "Pedir" (mesmo data-quero de web_trancado, contado em api/quero.php).
 * $faltam: tipo => rótulo, na ordem em que aparecem.
 */
function web_faltam(array $faltam): string {
    if (!$faltam) return '';
    $itens = '';
    foreach ($faltam as $tipo => $rotulo) {
        $itens .= '<li class="trancado" data-trancado="' . h($tipo) . '"><span class="faltam-item">' . h($rotulo) . '</span>'
            . '<button type="button" class="botao pequeno contorno" data-quero="' . h($tipo) . '"'
            . (web_avisos_ligados() ? ' data-aviso-texto="' . h(AVISO_INFO_TEXTO[$tipo] ?? 'isso') . '"' : '') . '>🙋 Pedir</button></li>';
    }
    $lista = array_map(fn($r) => $r === 'WhatsApp' ? $r : mb_strtolower($r), array_values($faltam));
    $txt = count($lista) > 1 ? implode(', ', array_slice($lista, 0, -1)) . ' e ' . end($lista) : $lista[0];
    // 23/11 (avaliação do site, item 5): uma linha só ("Faltam: ... · Pedir ao comércio"); os botões de cada item
    // abrem ao tocar (antes eram 4 quadros "Pedir" iguais em toda ficha vazia, mais texto repetido que conteúdo)
    return '<details class="faltam"><summary><span class="faltam-titulo"><span aria-hidden="true">🔒</span> Faltam: ' . h($txt) . '</span>'
        . '<span class="faltam-abrir">🙋 Pedir ao comércio</span></summary>'
        . '<p class="faltam-texto">Escolha o que você quer saber e a gente avisa o comércio.</p>'
        . '<ul class="faltam-lista">' . $itens . '</ul></details>';
}
function web_avisos_ligados(): bool {
    static $ok = null;
    if ($ok === null) { require_once __DIR__ . '/avisos-info.php'; $ok = avisos_info_prontos(); }
    return $ok;
}
/** 19/11: cartões das Ofertas da semana na página da cidade (oferta + comércio, leva à ficha). */
function web_cartoes_ofertas(array $lista): string {
    $html = '';
    foreach ($lista as $o) {
        $html .= '<li><a class="oferta-cartao" href="' . h(url_ficha($o)) . '">'
            . ($o['oferta_foto'] ? '<img src="' . h(foto_url($o['oferta_foto'])) . '" alt="" loading="lazy">' : '<span class="oferta-cartao-icone" aria-hidden="true">🏷️</span>')
            . '<span class="oferta-cartao-info"><b>' . h($o['oferta_titulo']) . '</b>'
            . '<span>' . h(nome_curto($o['nome'])) . '</span>'
            . ($o['oferta_por'] ? '<span class="oferta-precos">' . ($o['oferta_de'] ? '<s>' . h(dinheiro($o['oferta_de'])) . '</s> ' : '') . '<b>' . h(dinheiro($o['oferta_por'])) . '</b></span>' : '')
            . '</span></a></li>';   // 19/11: sem a data de fim (pedido do usuário)
    }
    return '<ul class="ofertas-lista">' . $html . '</ul>';
}
function web_cartoes(array $lista, ?string $onde = null): string {
    // 25/11: $onde = lugar do site para contar a aparição (ONDE_APARICAO_SITE)
    return '<ul class="cartoes">' . implode('', array_map('web_cartao', $lista)) . '</ul>' . ($onde !== null ? aparicao_marca($lista, $onde) : '');
}
/** Paginação: ‹ 1 2 3 › com ?pagina= (mantém o bairro). */
function web_paginacao(string $base, int $pagina, int $paginas, ?string $bairro): string {
    if ($paginas <= 1) return '';
    $link = function (int $n) use ($base, $bairro) {
        $q = array_filter(['bairro' => $bairro, 'pagina' => $n > 1 ? $n : null], fn($v) => $v !== null);
        return h($base . ($q ? '?' . http_build_query($q) : ''));
    };
    $html = '<nav class="paginas" aria-label="Páginas">';
    if ($pagina > 1) $html .= '<a href="' . $link($pagina - 1) . '" rel="prev">‹ Anterior</a>';
    $de = max(1, $pagina - 3); $ate = min($paginas, $pagina + 3);
    if ($de > 1) $html .= '<a href="' . $link(1) . '">1</a>' . ($de > 2 ? '<span>…</span>' : '');
    for ($n = $de; $n <= $ate; $n++) $html .= $n === $pagina ? '<span aria-current="page">' . $n . '</span>' : '<a href="' . $link($n) . '">' . $n . '</a>';
    if ($ate < $paginas) $html .= ($ate < $paginas - 1 ? '<span>…</span>' : '') . '<a href="' . $link($paginas) . '">' . $paginas . '</a>';
    if ($pagina < $paginas) $html .= '<a href="' . $link($pagina + 1) . '" rel="next">Próxima ›</a>';
    return $html . '</nav>';
}
/** Caixa de busca da cidade. */
function web_form_busca(string $cidade, string $termo = ''): string {
    return '<form class="procurar busca-cidade" action="' . h(url(cidade_web($cidade) . '/buscar')) . '" method="get" role="search">'
        . '<input name="q" value="' . h($termo) . '" placeholder="O que você procura? Ex.: pizza, dentista, borracharia" aria-label="O que você procura" required minlength="2">'
        . '<button class="botao amarelo">Procurar</button></form>';
}
/** Chamada para baixar o app, no fim das páginas. */
function web_baixe_app(string $cidade): string {
    return '<section class="verde baixe"><div class="conteudo"><h2>Leve o Localiza Fácil no bolso</h2><p class="intro">O comércio de '
        . h(nome_cidade($cidade)) . ' no seu celular: procure, veja quem está aberto e chame no WhatsApp com um toque.</p><div class="lojas">'
        . botoes_lojas() . '</div></div></section>';
}

// ---------- páginas ----------

/** Página da cidade. */
function web_pagina_cidade(string $cidade): void {
    [$nome, , $uf] = CIDADES[$cidade];
    $areas = web_areas($cidade);
    $total = web_total_cidade($cidade);
    $destaques = linhas('SELECT ' . CAMPOS_RESUMO . ' FROM profissionais p JOIN categorias c ON c.id = p.categoria_id
        WHERE ' . visivel($cidade) . ' AND ' . SQL_DESTAQUE . ' ORDER BY RAND(?) LIMIT 12', [semente_dia()]);
    $populares = linhas('SELECT * FROM (SELECT ' . CAMPOS_RESUMO . ', p.popularidade FROM profissionais p JOIN categorias c ON c.id = p.categoria_id
        WHERE ' . visivel($cidade) . ' AND NOT ' . SQL_DESTAQUE . ' ORDER BY p.popularidade + p.total_avaliacoes * 5 DESC LIMIT 60) t
        ORDER BY RAND(?) LIMIT 12', [semente_dia()]);
    [$trilha, $ld] = web_trilha([["$nome - $uf", null]]);
    // 23/11 (avaliação do site, item 8): "Conhecidos na cidade" também em formato de lista para o Google (igual às áreas)
    $lista_ld = $populares ? ['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => "Conhecidos em $nome",
        'itemListElement' => array_map(fn($p, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'url' => web_absoluta(url_ficha($p)), 'name' => $p['nome']],
            $populares, array_keys($populares))] : null;
    pagina_inicio("Comércios e serviços em $nome - $uf | Localiza Fácil App",
        web_num($total) . " comércios e serviços de $nome ($uf): restaurantes, mercados, oficinas, clínicas, lojas e muito mais. Endereço, horário e WhatsApp.",
        'web', ['canonica' => web_absoluta(url_cidade($cidade)), 'head' => $lista_ld ? web_json_ld($ld, $lista_ld) : web_json_ld($ld), 'anuncios' => true,
            'noindex' => !cidade_no_google($cidade)]);   // Plano D, passo 7
    ?>
<main>
  <section class="web-topo"><div class="conteudo">
    <?= $trilha ?>
    <h1>Comércios e serviços em <mark><?= h($nome) ?></mark></h1>
    <p class="lead"><?= web_qtd($total, 'lugar', 'lugares') ?> em <?= h("$nome ($uf)") ?>: endereço, horário e WhatsApp de quem atende na cidade.</p>
    <?= web_form_busca($cidade) ?>
    <?= function_exists('web_abas_cidade') ? web_abas_cidade($cidade, 'comercios') : '' ?>
  </div></section>

  <?php if ($urg = urgentes_links($cidade)): // 12/12 (passo 100): buscas urgentes com WhatsApp direto ?>
  <section class="branco"><div class="conteudo">
    <h2 class="h-pequeno">Precisa agora?</h2>
    <?= $urg ?>
  </div></section>
  <?php endif ?>

  <?php if ($ofertas = ofertas_da_cidade($cidade)): // 19/11: Ofertas da semana (benefício pago do Destaque), antes de tudo ?>
  <section class="secao-ofertas"><div class="conteudo">
    <h2>🏷️ Ofertas da semana em <?= h($nome) ?></h2>
    <?= web_cartoes_ofertas($ofertas) ?>
  </div></section>
  <?php endif ?>

  <?php if ($destaques): // 17/11 (pedido do usuário): Destaque ANTES das áreas, para ficar em destaque de verdade ?>
  <section><div class="conteudo">
    <h2>Em destaque em <?= h($nome) ?></h2>
    <?= web_cartoes($destaques, 'site_cidade') ?>
  </div></section>
  <?php endif ?>

  <section class="branco"><div class="conteudo">
    <h2>Escolha a área</h2>
    <div class="areas">
      <?php foreach ($areas as $a): ?>
        <a class="area" href="<?= h(url_area($cidade, $a['slug'])) ?>"><i style="background:<?= h($a['cor']) ?>"><?= emoji_area($a['icone']) ?></i><span><b><?= h($a['nome']) ?></b><small><?= web_qtd($a['total'], 'lugar', 'lugares') ?></small></span></a>
      <?php endforeach ?>
    </div>
  </div></section>

  <?php if ($populares): ?>
  <section><div class="conteudo">
    <h2>Conhecidos na cidade</h2>
    <p class="intro">Uma seleção, que muda todo dia, dos lugares mais procurados de <?= h($nome) ?>.</p>
    <?= web_cartoes($populares, 'site_cidade') ?>
  </div></section>
  <?php endif ?>

  <?= web_quadro_farmacias($cidade) // 23/11 (item 8, pedido do usuário): farmácias 24 horas ?>

  <?= web_conteudo_cidade($cidade, $areas) ?>

  <?php if (count(CIDADES) > 1): ?>
  <section><div class="conteudo">
    <h2>Outras cidades</h2>
    <p class="chips"><?php foreach (CIDADES as $s => [$n, , $u]) if ($s !== $cidade): ?><a href="<?= h(url_cidade($s)) ?>"><?= h("$n - $u") ?></a><?php endif ?></p>
  </div></section>
  <?php endif ?>
  <?= web_baixe_app($cidade) ?>
</main>
<?php
    pagina_fim();
}

/** Página da área ou do tipo (lista paginada com filtro de bairro). */
function web_pagina_lista(string $cidade, array $area, ?string $tipo, ?string $bairro, int $pagina, int $total, bool $aberto = false): void {
    $itens = $aberto ? web_abertos($cidade, (int)$area['id'], $tipo, $bairro) : web_lista($cidade, (int)$area['id'], $tipo, $bairro, $pagina);
    [$nome_cidade, , $uf] = CIDADES[$cidade];
    $base_url = $tipo !== null ? url_tipo($cidade, $area['slug'], $tipo) : url_area($cidade, $area['slug']);
    $paginas = max(1, (int)ceil($total / WEB_POR_PAGINA));
    $titulo_lista = $tipo ?? $area['nome'];
    $trilha_itens = [["$nome_cidade - $uf", url_cidade($cidade)], [$area['nome'], $tipo !== null ? url_area($cidade, $area['slug']) : null]];
    if ($tipo !== null) $trilha_itens[] = [$tipo, null];
    [$trilha, $ld] = web_trilha($trilha_itens);
    $tipos = $tipo === null ? web_tipos($cidade, (int)$area['id']) : [];
    $bairros = web_bairros($cidade, (int)$area['id'], $tipo);
    $qtd = web_qtd($total, 'lugar', 'lugares');
    $titulo = ($tipo !== null ? "$tipo em $nome_cidade - $uf" : "{$area['nome']} em $nome_cidade - $uf") . ($pagina > 1 ? " (página $pagina)" : '') . ' | Localiza Fácil App';
    $descricao = "$qtd de " . mb_strtolower($titulo_lista) . " em $nome_cidade ($uf): endereço, horário, WhatsApp e avaliações. Veja quem está aberto e chame direto.";
    // não vai para o Google: filtro de bairro e tipo com poucos comércios
    $noindex = $aberto || $bairro !== null || ($tipo !== null && $total < WEB_TIPO_MINIMO)
        || !cidade_no_google($cidade) || web_contar_no_google($cidade, (int)$area['id'], $tipo) < WEB_TIPO_MINIMO;   // Plano D, passo 7
    $canonica = web_absoluta($base_url) . ($pagina > 1 ? '?pagina=' . $pagina : '');
    $lista_ld = ['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => "$titulo_lista em $nome_cidade",
        'itemListElement' => array_map(fn($p, $i) => ['@type' => 'ListItem', 'position' => ($pagina - 1) * WEB_POR_PAGINA + $i + 1,
            'url' => web_absoluta(url_ficha($p)), 'name' => $p['nome']], $itens, array_keys($itens))];
    pagina_inicio($titulo, $descricao, 'web', ['canonica' => $canonica, 'noindex' => $noindex, 'head' => web_json_ld($ld, $lista_ld), 'anuncios' => true]);
    ?>
<main>
  <section class="web-topo"><div class="conteudo">
    <?= $trilha ?>
    <h1><?= h($titulo_lista) ?> em <mark><?= h($nome_cidade) ?></mark></h1>
    <p class="lead"><?= $qtd ?><?= $bairro !== null ? ' no bairro ' . h($bairro) : '' ?>. Destaque e fichas completas aparecem primeiro; os outros mudam de lugar todo dia, para ser justo com todos.</p>
    <?= web_form_busca($cidade) ?>
  </div></section>

  <section class="branco lista-web"><div class="conteudo">
    <?php if ($tipos): ?>
      <h2 class="h-pequeno">Tipos de <?= h(mb_strtolower($area['nome'])) ?></h2>
      <?= web_chips(array_map(fn($t) => '<a href="' . h(url_tipo($cidade, $area['slug'], $t['nome'])) . '">' . h($t['nome']) . ' <small>' . (int)$t['total'] . '</small></a>', $tipos)) ?>
    <?php endif ?>
    <?php if (count($bairros) > 1): ?>
      <form class="filtro-bairro" method="get" action="<?= h($base_url) ?>">
        <label for="bairro">Bairro</label>
        <select id="bairro" name="bairro" onchange="this.form.submit()">
          <option value="">Todos os bairros</option>
          <?php foreach ($bairros as $b): ?><option<?= $b === $bairro ? ' selected' : '' ?>><?= h($b) ?></option><?php endforeach ?>
        </select>
        <?php if ($aberto): ?><input type="hidden" name="aberto" value="1"><?php endif ?>
        <noscript><button class="botao">Filtrar</button></noscript>
      </form>
    <?php endif ?>
    <p class="filtros-linha"><?= web_botao_aberto($base_url, $aberto, ['bairro' => $bairro]) ?></p>
    <?php if ($aberto): ?><?= web_aviso_aberto(count($itens)) ?><?php endif ?>
    <?php if ($itens): ?>
      <?= web_cartoes($itens, 'site_lista') ?>
    <?php elseif (!$aberto): ?>
      <p class="aviso erro">Nenhum lugar encontrado<?= $bairro !== null ? ' neste bairro' : '' ?>.</p>
    <?php endif ?>
    <?= $aberto ? '' : web_paginacao($base_url, $pagina, $paginas, $bairro) ?>
    <p class="discreto">Tem um negócio de <?= h(mb_strtolower($titulo_lista)) ?> em <?= h($nome_cidade) ?> e não está aqui? <a href="<?= h(url('incluir.php')) ?>">Inclua de graça</a>.</p>
  </div></section>
  <?= ($pagina === 1 && $bairro === null && !$aberto) ? web_conteudo_lista($cidade, $area, $tipo) : '' ?>
  <?= web_baixe_app($cidade) ?>
</main>
<?php
    pagina_fim();
}

/** Ficha do comércio. */
function web_pagina_ficha(array $p): void {
    require_once __DIR__ . '/limpeza.php';
    if (endereco_invalido($p['endereco'] ?? null)) $p['endereco'] = null;   // 23/11: "Zap ( 18" não vira endereço nem "Também na Zap ("
    $cidade = $p['cidade'];
    [$nome_cidade, , $uf] = CIDADES[$cidade];
    $c = prof_completo($p, null);
    // conta no site (passo 44): salvar e avaliar com a mesma conta do app
    require_once __DIR__ . '/conta-web.php';
    $eu = usuario_web();
    $salvo = $eu && valor('SELECT 1 FROM favoritos WHERE usuario_id = ? AND profissional_id = ?', [$eu['id'], $p['id']]);
    $minha = $eu ? linha('SELECT estrelas, comentario FROM avaliacoes WHERE profissional_id = ? AND usuario_id = ?', [$p['id'], $eu['id']]) : null;
    if ($eu) header('Cache-Control: private, no-store');
    $h = horarios_ler($p['horarios'] ?? null);
    $aberto = $h ? aberto_agora($h) : null;
    $tipo = $p['tipo'] ?: null;
    $trilha_itens = [["$nome_cidade - $uf", url_cidade($cidade)], [$p['categoria'], url_area($cidade, $p['categoria_slug'])]];
    if ($tipo) $trilha_itens[] = [$tipo, url_tipo($cidade, $p['categoria_slug'], $tipo)];
    $nome = nome_curto($p['nome']);   // 16/11: título, destaque e Google usam o nome curto
    $trilha_itens[] = [$nome, null];
    [$trilha, $ld_trilha] = web_trilha($trilha_itens);
    $url = web_absoluta(url_ficha($p));
    $fotos = $c['fotos'];
    $imagem = $c['foto'] ?? ($fotos[0] ?? null);
    // 10/12 (pedido do usuário): a logo também abre na janela de fotos, como 1ª imagem
    $logo_url = $p['foto'] ? foto_url($p['foto']) : null;
    $galeria = $logo_url ? array_merge([$logo_url], $fotos) : $fotos;
    $desloca = $logo_url ? 1 : 0;

    // dados estruturados LocalBusiness
    $ld = ['@context' => 'https://schema.org', '@type' => 'LocalBusiness', '@id' => $url, 'name' => $nome, 'url' => $url];
    if ($nome !== $p['nome']) $ld['alternateName'] = $p['nome'];
    if ($imagem) $ld['image'] = $imagem;
    if ($p['descricao'] || !empty($p['sobre_site'])) $ld['description'] = mb_substr((string)($p['descricao'] ?: $p['sobre_site']), 0, 300);
    if ($tel = $p['telefone'] ?: $p['whatsapp']) $ld['telephone'] = telefone_discar($tel);
    $ld['address'] = array_filter(['@type' => 'PostalAddress', 'streetAddress' => $p['endereco'], 'addressLocality' => $nome_cidade,
        'addressRegion' => $uf, 'addressCountry' => 'BR']);
    if ($p['lat'] !== null && $p['lng'] !== null) $ld['geo'] = ['@type' => 'GeoCoordinates', 'latitude' => (float)$p['lat'], 'longitude' => (float)$p['lng']];
    if ((int)$p['total_avaliacoes'] > 0) $ld['aggregateRating'] = ['@type' => 'AggregateRating', 'ratingValue' => round((float)$p['nota_media'], 1),
        'reviewCount' => (int)$p['total_avaliacoes'], 'bestRating' => 5, 'worstRating' => 1];
    $dias = ['semana' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'], 'sab' => ['Saturday'], 'dom' => ['Sunday']];
    foreach ($dias as $campo => $nomes) {
        $v = $h[$campo] ?? null;
        if (!$v || $v['sit'] === 'fechado') continue;
        $ld['openingHoursSpecification'][] = ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => $nomes,
            'opens' => $v['sit'] === '24h' ? '00:00' : $v['abre'], 'closes' => $v['sit'] === '24h' ? '23:59' : $v['fecha']];
    }
    $sameAs = array_values(array_filter([$c['instagram'], $c['facebook'] ?? null, $p['site'] ?: null]));
    if ($sameAs) $ld['sameAs'] = $sameAs;

    $sub = array_filter([$tipo ?? $p['categoria'], $p['bairro'], "$nome_cidade - $uf"]);
    // 19/11 (avaliação do site): "Endereço: Atendimento a domicílio" ficava estranho no Google; sem rua de verdade vira "Atende a domicílio"
    $tem_rua = $p['endereco'] && !preg_match('/domic[ií]lio|em casa|delivery|online|sem endere/iu', $p['endereco']);
    // 22/11 (passo 55, D): só o que a ficha tem de verdade (antes prometia "Veja horário" e quase nenhuma tem)
    $contato = array_filter([
        $p['whatsapp'] ? 'WhatsApp ' . telefone_formatado((string)$p['whatsapp']) : null,
        $p['telefone'] && telefone_discar((string)$p['telefone']) !== telefone_discar((string)$p['whatsapp']) ? 'telefone ' . telefone_formatado((string)$p['telefone']) : null,
    ]);
    $tem_hor = $h || $p['horario'];
    $base = $nome . ($tipo ? ', ' . mb_strtolower($tipo) : '') . ($p['bairro'] && !preg_match('/^centro$/iu', (string)$p['bairro']) ? ' no bairro ' . $p['bairro'] . ',' : (preg_match('/^centro$/iu', (string)$p['bairro']) ? ' no Centro de' : ' em'))
        . ' ' . $nome_cidade . ' (' . $uf . '). ';
    $partes = array_filter([
        $tem_rua ? $p['endereco'] . '. ' : ($p['atende_em_casa'] || $p['endereco'] ? 'Atende a domicílio. ' : ''),
        $contato ? ucfirst(implode(' e ', $contato)) . '. ' : '',
        $tem_hor ? 'Veja o horário de hoje. ' : '',
    ]);
    // 23/11 (avaliação do site, item 4): a descrição inteira cabe no Google (~160 letras; antes chegava a 290 com o Sobre).
    // O Sobre ocupa o que sobra; se sobrar pouco (< 60), sai o endereço (já está na página), depois o horário e por fim o telefone.
    $sobre = trim(preg_replace('/\s+/u', ' ', (string)($p['descricao'] ?: ($p['sobre_site'] ?? ''))));
    $max = 158;
    $montar = fn(array $ps) => $base . implode('', $ps);
    if ($sobre !== '') {
        foreach ([[], [0], [0, 2], [0, 2, 1]] as $tirar) {
            $ps = array_diff_key($partes, array_flip($tirar));
            if ($max - mb_strlen($montar($ps)) >= 60 || count($tirar) === 3) break;
        }
        $resto = $max - mb_strlen($montar($ps));
        $descricao = $montar($ps) . ($resto >= 30 ? web_corte_palavra($sobre, $resto - 1) : '');
    } else {
        $descricao = $montar($partes);
    }
    $descricao = trim(mb_strlen(trim($descricao)) > 160 ? web_corte_palavra(trim($descricao), 159) : $descricao);
    pagina_inicio(web_titulo_ficha((string)$nome, (string)$tipo, (string)$nome_cidade), mb_substr($descricao, 0, 300), 'web',
        ['canonica' => $url, 'imagem' => $imagem, 'head' => web_json_ld($ld, $ld_trilha), 'noindex' => !ficha_no_google($p),
            'anuncios' => $p['importado'] && !$p['destaque_pago']]);   // 17/11 (pedido do usuário): anúncio também no Básico; só o Destaque fica sem
    [$parecidos, $mesmo_tipo] = web_parecidos($p);
    $sem_dono = $p['importado'] && !tem_dono($p);
    $link_dono = $sem_dono ? $c['linkAssumir'] : null;
    $tem_horario = $h || $p['horario'];
    $tem_sobre = $p['descricao'] || $c['servicos'] || !empty($p['sobre_site']);
    ?>
<main class="ficha">
  <div class="conteudo">
    <?= $trilha ?>
    <article class="ficha-caixa">
      <?php if (!empty($GLOBALS['ficha_previa'])): // 22/11 (passo 42) ?><p class="aviso-previa">👁️ <b>Prévia:</b> esta ficha está fora do app e do site. Só a equipe consegue abrir este endereço.</p><?php endif ?>
      <header class="ficha-topo">
        <?php if ($logo_url): ?><a class="ficha-logo-link" href="<?= h($logo_url) ?>" data-foto="0" aria-label="Ver a logo de <?= h($p['nome']) ?>"><?= web_logo($p, 'ficha-logo') ?></a><?php else: ?><?= web_logo($p, 'ficha-logo') ?><?php endif ?>
        <div>
          <h1><?= h($nome) ?> <a class="ficha-editar" href="<?= h(url('admin/comercio.php?id=' . (int)$p['id'])) ?>" data-so-admin hidden rel="nofollow" title="Editar este comércio (admin)" aria-label="Editar este comércio"><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path fill="currentColor" d="M3 17.25V21h3.75L17.8 9.94l-3.75-3.75L3 17.25zm17.7-10.2a1 1 0 0 0 0-1.42l-2.33-2.33a1 1 0 0 0-1.42 0l-1.83 1.83 3.75 3.75 1.83-1.83z"/></svg></a></h1>
          <?php if ($nome !== $p['nome']): ?><p class="ficha-nome-completo"><?= h($p['nome']) ?></p><?php endif ?>
          <p class="ficha-sub"><?= h(implode(' · ', $sub)) ?></p>
          <p class="ficha-selos">
            <?php if ($p['destaque_pago']): ?><span class="selo-destaque">Destaque</span><?php endif ?>
            <?php if ($c['verificado']): ?><span class="selo-verificado">✔ Verificado pelo Localiza Fácil</span>
            <?php elseif (!$p['destaque_pago'] && !$sem_dono && $p['importado']): // passo 78: assumiu (grátis ou Básico) ?><span class="selo-verificado">✓ Dados confirmados pelo dono</span>
            <?php elseif (!empty($p['confirmado_em'])): // Plano D, passo 8: a equipe conferiu por telefone/WhatsApp ?><span class="selo-verificado">✓ Dados <?= ($p['confirmado_por'] ?? '') === 'dono' ? 'confirmados pelo dono' : 'conferidos pela equipe' ?> em <?= h(date('m/Y', strtotime($p['confirmado_em']))) ?></span><?php endif ?>
            <?php if ($aberto !== null): ?><span class="selo-<?= $aberto ? 'aberto' : 'fechado' ?>"><?= $aberto ? 'Aberto agora' : 'Fechado agora' ?></span><?php endif ?>
            <?= web_nota($p) ?>
          </p>
          <?php if (!ficha_confirmada($p)): // Plano D, passo 8 ?><p class="ficha-a-confirmar">ℹ️ Informações públicas, ainda não conferidas com o comércio.<?php if ($link_dono): ?> É o dono? <a href="<?= h($link_dono) ?>" rel="nofollow">Confirme os dados de graça</a>.<?php endif ?></p><?php endif ?>
        </div>
      </header>

      <div class="ficha-botoes">
        <?php if ($c['whatsapp']): ?><a class="botao whats" href="<?= h($c['whatsapp']) ?>" data-contato="whatsapp" rel="nofollow noopener" target="_blank">WhatsApp</a><?php endif ?>
        <?php if ($p['telefone']): ?><a class="botao" href="tel:<?= h(telefone_discar($p['telefone'])) ?>" data-contato="ligar" rel="nofollow">Ligar <?= h($c['telefoneFormatado']) ?><?= telefone_central($p['telefone']) ? ' (central)' : '' ?></a><?php endif ?>
        <?php if ($c['mapa']): ?><a class="botao contorno" href="<?= h($c['mapa']) ?>" data-contato="mapa" rel="nofollow noopener" target="_blank">Como chegar</a><?php endif ?>
        <?php require_once __DIR__ . '/fsa-sites.php';   // 07/12: botão "Mensagem" (abre o chat do comércio ativado no FSA Sites)
          if ($fsa_msg = fsa_modo_ficha($p)): // Destaque = chat com IA; Básico = mensagem; Grátis = nada ?><button type="button" class="botao contorno" data-fsa-abrir>💬 Mensagem</button><?php endif ?>
        <?php if ($c['instagram']): ?><a class="botao contorno" href="<?= h($c['instagram']) ?>" data-contato="instagram" rel="nofollow noopener" target="_blank">Instagram</a><?php endif ?>
        <?php if (!empty($c['facebook'])): // 23/11 (passo 70) ?><a class="botao contorno" href="<?= h($c['facebook']) ?>" data-contato="facebook" rel="nofollow noopener" target="_blank">Facebook</a><?php endif ?>
        <?php // 22/11 (passo 41): pedir pelo iFood / 99Food (abre o app se estiver instalado; senão o site) ?>
        <?php if (!empty($c['ifood'])): ?><a class="botao botao-ifood" href="<?= h($c['ifood']) ?>" data-contato="ifood" rel="nofollow noopener" target="_blank">Pedir no iFood</a><?php endif ?>
        <?php if (!empty($c['food99'])): ?><a class="botao botao-99food" href="<?= h($c['food99']) ?>" data-contato="food99" rel="nofollow noopener" target="_blank">Pedir no 99Food</a><?php endif ?>
        <?php if (!empty($c['email'])): // 22/11 (passo 40) ?><a class="botao contorno" href="mailto:<?= h($c['email']) ?>?subject=<?= h(rawurlencode('Contato pelo Localiza Fácil')) ?>" data-contato="email" rel="nofollow">E-mail</a><?php endif ?>
        <?php if ($p['site']): ?><a class="botao contorno" href="<?= h(preg_match('#^https?://#i', $p['site']) ? $p['site'] : 'https://' . $p['site']) ?>" data-contato="site" rel="nofollow noopener" target="_blank">Site</a><?php endif ?>
        <?php if ($eu): ?><button type="button" class="botao contorno botao-salvar<?= $salvo ? ' salvo' : '' ?>" id="botao-salvar" aria-pressed="<?= $salvo ? 'true' : 'false' ?>"><?= $salvo ? '♥ Salvo' : '♡ Salvar' ?></button>
        <?php else: ?><a class="botao contorno botao-salvar" href="<?= h(link_entrar(url_ficha($p))) ?>" rel="nofollow" title="Entre com o Google para salvar">♡ Salvar</a><?php endif ?>
        <?php // 19/11: "Olha esse lugar: ..." com o link da ficha; conta como 'compartilhar'
          // 21/11 (passo 35): um botão "Compartilhar" só. No celular abre o menu do próprio celular com a imagem da ficha
          // no formato Stories (story.php), então aparecem WhatsApp (conversa ou status), Instagram (Direct ou Stories) e
          // os outros apps. No computador (ou se o celular não deixar) abre o menu abaixo.
          $msg = 'Olha esse lugar: ' . $nome . ($tipo ? " ($tipo)" : '') . ", em $nome_cidade\n$url"; ?>
        <div class="compartilhar">
          <button type="button" class="botao contorno botao-compartilhar" id="botao-compartilhar" aria-haspopup="true" aria-expanded="false" aria-controls="compartilhar-menu">
            <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path fill="currentColor" d="M18 16.1c-.8 0-1.5.3-2 .8l-7.1-4.2c.1-.2.1-.5.1-.7s0-.5-.1-.7L16 7.2c.5.5 1.2.8 2 .8 1.7 0 3-1.3 3-3s-1.3-3-3-3-3 1.3-3 3c0 .2 0 .5.1.7L8 9.8C7.5 9.3 6.8 9 6 9c-1.7 0-3 1.3-3 3s1.3 3 3 3c.8 0 1.5-.3 2-.8l7.1 4.2c-.1.2-.1.4-.1.6 0 1.6 1.3 2.9 2.9 2.9s2.9-1.3 2.9-2.9-1.2-2.9-2.8-2.9z"/></svg>
            Compartilhar</button>
          <div class="compartilhar-menu" id="compartilhar-menu" hidden>
            <a href="https://wa.me/?text=<?= h(rawurlencode($msg)) ?>" target="_blank" rel="nofollow noopener" data-comp="whatsapp"><span aria-hidden="true">💬</span> WhatsApp</a>
            <a href="https://www.facebook.com/sharer/sharer.php?u=<?= h(rawurlencode($url)) ?>" target="_blank" rel="nofollow noopener" data-comp="facebook"><span aria-hidden="true">👍</span> Facebook</a>
            <a href="<?= h(url_publica('story.php?id=' . (int)$p['id'])) ?>" download="localiza-facil-<?= (int)$p['id'] ?>.jpg" rel="nofollow" data-comp="imagem"><span aria-hidden="true">🖼️</span> Imagem para Stories e Status</a>
            <button type="button" data-comp="copiar"><span aria-hidden="true">🔗</span> <span>Copiar link</span></button>
          </div>
        </div>
      </div>

      <?php if ($oferta = oferta_no_ar((int)$p['id'])) echo oferta_quadro_ficha($oferta);   // 19/11: Oferta da semana (só Destaque) ?>
      <?php // 06/12: comércio ativado no FSA Sites recebe mensagens pela ficha (vão para o painel do dono lá)
        if ($fsa_msg) echo fsa_form_ficha($p);   // 07/12: virou balão de chat no canto (não ocupa mais a página) ?>


      <?php if ($fotos): ?>
        <div class="ficha-fotos">
          <?php foreach ($fotos as $i => $f): // 17/11: abre na janela de fotos (JS abaixo); o link é reserva sem JS ?><a href="<?= h($f) ?>" data-foto="<?= $i + $desloca ?>"><img src="<?= h($f) ?>" alt="<?= h($p['nome']) ?>, foto <?= $i + 1 ?>" loading="<?= $i ? 'lazy' : 'eager' ?>" height="200"></a><?php endforeach ?>
        </div>
      <?php endif ?>
      <?php if ($galeria): ?>
        <div class="foto-janela" id="foto-janela" role="dialog" aria-modal="true" aria-label="Fotos de <?= h($p['nome']) ?>" hidden>
          <button type="button" class="fj-fechar" aria-label="Fechar">&times;</button>
          <div class="fj-trilho"><?php foreach ($galeria as $i => $f): ?><div class="fj-item"><img data-src="<?= h($f) ?>" alt="<?= h($p['nome']) ?>, <?= $logo_url && !$i ? 'logo' : 'foto ' . ($i + 1 - $desloca) ?>"></div><?php endforeach ?></div>
          <?php if (count($galeria) > 1): ?>
          <button type="button" class="fj-seta fj-ant" aria-label="Foto anterior">&lsaquo;</button>
          <button type="button" class="fj-seta fj-prox" aria-label="Próxima foto">&rsaquo;</button>
          <?php endif ?>
          <div class="fj-conta" aria-live="polite"></div>
        </div>
      <?php endif ?>

      <?php // 22/11 (passo 42): cardápio em aba (Informações | Cardápio); sem JavaScript as duas partes aparecem uma embaixo da outra
        // 22/11 (passo 44): só Destaque em dia tem catálogo; a aba só aparece com pelo menos 1 item (cardapio_ler tira os vazios).
        // Na prévia da equipe aparece mesmo sem Destaque, para conferir.
        $previa = !empty($GLOBALS['ficha_previa']);
        $cardapio = !empty($p['destaque_pago']) || $previa ? cardapio_ler($p['cardapio'] ?? null) : [];
        $mod = catalogo_modelo($p);   // 22/11 (passo 43): Cardápio, Produtos, Ofertas, Peças... conforme o segmento
        $info_cat = cardapio_info($p['cardapio'] ?? null);
        if ($cardapio): ?>
      <div class="abas-ficha" role="tablist" aria-label="Partes da ficha" hidden>
        <button type="button" role="tab" id="aba-info" aria-controls="painel-info" aria-selected="true">Informações</button>
        <button type="button" role="tab" id="aba-cardapio" aria-controls="painel-cardapio" aria-selected="false"><?= h($mod['aba']) ?></button>
      </div>
      <div id="painel-info" role="tabpanel" aria-labelledby="aba-info">
      <?php endif ?>
      <div class="ficha-colunas">
        <div>
          <h2>Resumo</h2><p class="ficha-resumo"><?= h(web_resumo_ficha($p, $tipo, (string)$nome_cidade, (string)$uf, $h)) ?></p>
          <?php if ($p['descricao']): ?><h2>Sobre</h2><p><?= nl2br(h($p['descricao'])) ?></p>
          <?php elseif (!empty($p['sobre_cortado'])): // 23/11 (passo 76): sem o Básico, só o começo do Sobre ?><h2>Sobre</h2><p><?= h($p['sobre_site']) ?></p>
            <p class="sobre-trancado">🔒 O texto completo sobre este comércio aparece com o plano Básico.<?php if (!empty($c['linkAssumir'])): ?> <a href="<?= h($c['linkAssumir']) ?>" rel="nofollow">É o dono? Veja os planos</a><?php endif ?></p>
          <?php elseif (!empty($p['sobre_site'])): // 22/11 (passo 55, E): texto do site do próprio comércio, aprovado no admin ?><h2>Sobre</h2><p><?= h($p['sobre_site']) ?></p>
            <p class="discreto">Do site do comércio<?php if (!empty($p['sobre_site_url'])): ?>: <a href="<?= h($p['sobre_site_url']) ?>" rel="nofollow noopener" target="_blank"><?= h(preg_replace('#^www\.#', '', (string)parse_url($p['sobre_site_url'], PHP_URL_HOST))) ?></a><?php endif ?></p><?php endif ?>
          <?php if ($c['servicos']): ?><h2>O que faz ou vende</h2><p class="chips chips-texto"><?php foreach ($c['servicos'] as $s): ?><span><?= h($s) ?></span><?php endforeach ?></p><?php endif ?>
          <h2>Endereço</h2>
          <p><?= $p['endereco'] ? h($p['endereco']) : 'Endereço não informado.' ?><?= $p['bairro'] && !str_contains((string)$p['endereco'], $p['bairro']) ? '<br>Bairro ' . h($p['bairro']) : '' ?><br><?= h("$nome_cidade - $uf") ?></p>
          <?php if ($p['atende_em_casa']): ?><p class="selo-verificado">🏠 Atende em casa</p><?php endif ?>
        </div>
        <div>
          <?php $local_txt = web_local_texto($p, (string)$nome_cidade); ?>
          <?php if ($tem_horario): // 22/11 (passo 55): sem horário, a coluna mostra a localização (o que falta já está no quadro acima) ?>
          <h2>Horário</h2>
          <?php if ($h): ?>
            <ul class="horarios-web">
              <?php foreach (HORARIO_CAMPOS as $campo => $nome): if (!isset($h[$campo])) continue; ?>
                <li<?= $campo === campo_de_hoje() ? ' class="hoje"' : '' ?>><span><?= h($nome) ?></span><span><?= h(horario_campo_texto($h[$campo])) ?></span></li>
              <?php endforeach ?>
            </ul>
          <?php else: ?>
            <p><?= h($p['horario']) ?></p>
          <?php endif ?>
          <?php endif ?>
          <?php if ($local_txt): ?><h2>Localização</h2><p class="ficha-local"><?= h($local_txt) ?></p><?php endif ?>
        </div>
      </div>

      <?php // 23/11 (passo 78): o que falta vem DEPOIS das informações da ficha (antes vinha logo abaixo dos botões) ?>
      <?= web_faltam(array_filter([   // passo 59 + 19/11: o que falta, num bloco só, cada item com o seu "Pedir"
          'whatsapp' => $c['whatsapp'] ? null : 'WhatsApp',
          'fotos' => $fotos ? null : 'Fotos',
          'horario' => $tem_horario ? null : 'Horário',
          'sobre' => $tem_sobre ? null : 'O que vende ou faz',
          'catalogo' => $c['catalogoTrancado'] ?? null,   // 22/11 (passo 45): Cardápio / Produtos / Ofertas... (só no plano Destaque)
      ])) ?>

      <?php if ($cardapio): ?>
      </div>
      <section id="painel-cardapio" class="cardapio cardapio-<?= h($mod['chave']) ?>" role="tabpanel" aria-labelledby="aba-cardapio">
        <h2><?= h($mod['titulo']) ?></h2>
        <?php if ($previa && empty($p['destaque_pago'])): ?><p class="aviso-previa">👁️ Na ficha de verdade esta aba só aparece para quem tem o plano <b>Destaque</b>.</p><?php endif ?>
        <?php // 22/11 (passo 45): validade das ofertas, data da última atualização ?>
        <?php if ($info_cat['validade_ate'] !== ''): ?><p class="cardapio-validade">📅 Ofertas válidas até <?= h(catalogo_dia($info_cat['validade_ate'])) ?></p>
        <?php elseif ($info_cat['validade'] !== ''): ?><p class="cardapio-validade">📅 <?= h($info_cat['validade']) ?></p><?php endif ?>
        <?php if ($info_cat['atualizado'] !== ''): ?><p class="cardapio-atualizado">Atualizado em <?= h(catalogo_dia($info_cat['atualizado'])) ?></p><?php endif ?>
        <?php if (count($cardapio) > 1): ?><nav class="cardapio-secoes" aria-label="Seções">
          <?php foreach ($cardapio as $i => $s): ?><a href="#cardapio-<?= $i ?>"><?= h($s['nome']) ?></a><?php endforeach ?></nav><?php endif ?>
        <?php $num_whats = $p['whatsapp'] ?: null;
        // 22/11 (passo 47): carrinho (comida, mercado, bebidas): escolhe vários itens e manda o pedido inteiro no WhatsApp.
        // Na prévia da equipe sem WhatsApp, abre o WhatsApp para escolher o contato (dá para testar mandando para si mesmo).
        $carrinho = !empty($mod['carrinho']) && ($num_whats || $previa);
        $whats_base = $num_whats ? (string)link_whatsapp($num_whats) : 'https://wa.me/';
        foreach ($cardapio as $i => $s): ?>
          <h3 id="cardapio-<?= $i ?>"><?= h($s['nome']) ?></h3>
          <ul class="cardapio-itens">
            <?php foreach ($s['itens'] as $it): $esg = !empty($it['esgotado']); $item_id = (string)($it['id'] ?? md5((string)$it['nome'])); ?><li class="<?= $esg ? 'esgotado' : '' ?><?= !empty($it['foto']) ? ' com-foto' : '' ?>">
              <?php if (!empty($it['foto'])): ?><img class="cardapio-foto" src="<?= h(foto_url((string)$it['foto'])) ?>" alt="" loading="lazy" width="72" height="72"><?php endif ?>
              <div class="cardapio-corpo">
              <div class="cardapio-linha"><span class="cardapio-nome"><?= h((string)$it['nome']) ?><?php if (!empty($it['destaque']) && !$esg): ?> <span class="cardapio-selo">⭐ Mais pedido</span><?php endif ?><?php if ($esg): ?> <span class="cardapio-selo esgotado">Esgotado</span><?php endif ?></span>
                <span class="cardapio-pontos" aria-hidden="true"></span><span class="cardapio-preco"><?php
                  // 22/11 (passo 43): "de R$ X por" (oferta), "a partir de" e unidade (/kg, /fardo)
                  if (!empty($it['preco_de'])): ?><s><?= h(cardapio_preco($it['preco_de'])) ?></s> <?php endif;
                  if (!empty($it['a_partir'])): ?><small>a partir de</small> <?php endif ?><?= h(cardapio_preco($it['preco'] ?? null)) ?><?php
                  if (!empty($it['unidade'])): ?><small>/<?= h((string)$it['unidade']) ?></small><?php endif ?></span></div>
              <?php if (!empty($it['desc'])): ?><p class="cardapio-desc"><?= h((string)$it['desc']) ?></p><?php endif ?>
              <?php if (!empty($it['etiquetas'])): ?><p class="cardapio-etiquetas"><?php foreach ((array)$it['etiquetas'] as $e): ?><span><?= h((string)$e) ?></span><?php endforeach ?></p><?php endif ?>
              <?php if (!empty($it['ate'])): ?><p class="cardapio-ate">Até <?= h(catalogo_dia((string)$it['ate'])) ?></p><?php endif ?>
              <?php // "Pedir" deste item: WhatsApp já escrito com o nome e o preço; conta no catálogo e como toque no WhatsApp
              if ($carrinho && !$esg): ?><div class="carrinho-qtd" data-item="<?= h($item_id) ?>" data-nome="<?= h((string)$it['nome']) ?>"
                  data-preco="<?= isset($it['preco']) && empty($it['a_partir']) ? h((string)(float)$it['preco']) : '' ?>" data-unidade="<?= h((string)($it['unidade'] ?? '')) ?>">
                  <button type="button" class="cq-add" data-mais>+ Adicionar</button>
                  <span class="cq-ctrl" hidden><button type="button" data-menos aria-label="Tirar um">−</button><b class="cq-n">0</b><button type="button" data-mais aria-label="Pôr mais um">+</button></span>
                </div>
              <?php elseif ($num_whats && !$esg): ?><a class="cardapio-pedir-item" href="<?= h(link_whatsapp($num_whats, catalogo_msg_item($it, (string)$p['nome']))) ?>" data-item="<?= h($item_id) ?>" rel="nofollow noopener" target="_blank">💬 Pedir</a><?php endif ?>
              </div>
            </li><?php endforeach ?>
          </ul>
        <?php endforeach ?>
        <p class="discreto"><?= h($mod['aviso']) ?></p>
        <?php if ($carrinho): ?>
        <p class="carrinho-outro" id="carrinho-outro" hidden>🛒 Você tem um pedido aberto em <a id="co-link" href="#"></a>. Só dá para pedir de uma loja por vez.</p>
        <div class="carrinho-janela" id="carrinho-conflito" role="alertdialog" aria-modal="true" aria-labelledby="cc-titulo" hidden>
          <div class="cj-caixa cc-caixa">
            <h3 id="cc-titulo">Limpar o pedido?</h3>
            <p>Seu pedido tem itens de <b id="cc-loja"></b>. Para adicionar itens de <b><?= h($p['nome']) ?></b>, é preciso limpar o pedido anterior.</p>
            <button type="button" class="botao amarelo cc-limpar" id="cc-limpar">Limpar pedido e adicionar</button>
            <a class="botao contorno cc-voltar" id="cc-voltar" href="#">Voltar ao pedido de <span id="cc-loja2"></span></a>
            <button type="button" class="cj-limpar cc-cancelar" id="cc-cancelar">Cancelar</button>
          </div>
        </div>
        <div class="carrinho-barra" id="carrinho-barra" hidden>
          <button type="button" class="botao whats" id="carrinho-abrir">🛒 Ver pedido · <span id="cb-qtd">0 itens</span> · <b id="cb-total"></b></button>
        </div>
        <div class="carrinho-janela" id="carrinho-janela" role="dialog" aria-modal="true" aria-labelledby="cj-titulo" hidden>
          <div class="cj-caixa">
            <div class="cj-topo"><h3 id="cj-titulo">Seu pedido</h3><button type="button" class="cj-fechar" id="cj-fechar" aria-label="Fechar">&times;</button></div>
            <p class="discreto cj-de"><?= h($p['nome']) ?></p>
            <ul class="cj-lista" id="cj-lista"></ul>
            <p class="cj-total">Total: <b id="cj-total"></b></p>
            <p class="discreto cj-obs-total" id="cj-obs-total" hidden>Alguns itens não têm preço fixo: o comércio confirma o valor.</p>
            <fieldset class="cj-campos">
              <legend>Como você quer receber?</legend>
              <label class="marcar"><input type="radio" name="cj-receber" value="retirar" checked> Vou buscar no local</label>
              <label class="marcar"><input type="radio" name="cj-receber" value="entrega"> Entregar no meu endereço</label>
              <label id="cj-end-rot" hidden>Endereço de entrega<input id="cj-endereco" maxlength="200" autocomplete="street-address" placeholder="Rua, número, bairro"></label>
              <label>Forma de pagamento<select id="cj-pagamento"><option>Pix</option><option>Dinheiro</option><option>Cartão (na entrega ou no local)</option></select></label>
              <label id="cj-troco-rot" hidden>Troco para quanto? (opcional)<input id="cj-troco" inputmode="decimal" maxlength="10" placeholder="R$ 50,00"></label>
              <label>Seu nome<input id="cj-nome" maxlength="60" autocomplete="given-name"></label>
              <label>Observação (opcional)<textarea id="cj-obs" maxlength="300" rows="2" placeholder="Ex.: sem cebola, ponto da carne..."></textarea></label>
            </fieldset>
            <button type="button" class="botao whats cj-enviar" id="cj-enviar">Enviar pedido pelo WhatsApp</button>
            <p class="discreto">O pedido vai para o WhatsApp <?= $num_whats ? 'de ' . h($p['nome']) : 'que você escolher (prévia: a ficha de teste não tem WhatsApp)' ?>. O comércio confirma o valor, a entrega e o tempo.</p>
            <button type="button" class="cj-limpar" id="cj-limpar">Esvaziar o pedido</button>
          </div>
        </div>
        <script>(function () {   // 22/11 (passo 47): carrinho do catálogo -> pedido inteiro no WhatsApp
          var pid = <?= (int)$p['id'] ?>, base = <?= json_encode($whats_base, JSON_UNESCAPED_SLASHES) ?>, comercio = <?= json_encode((string)$p['nome'], JSON_UNESCAPED_UNICODE) ?>;
          // 22/11 (passo 48): um pedido por vez, de uma loja só. O carrinho é um só no celular (lf_carrinho) e guarda a loja.
          var chave = 'lf_carrinho', itens = {}, outro = null, pendente = null;
          var esta = { pid: pid, nome: comercio, url: <?= json_encode(url_ficha($p) . '#cardapio', JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?> };
          try {
            var salvo = JSON.parse(localStorage.getItem(chave) || 'null');
            if (salvo && salvo.pid === pid) itens = salvo.itens || {};
            else if (salvo && salvo.itens && Object.keys(salvo.itens).length) outro = salvo;   // pedido aberto em outra loja
            localStorage.removeItem('lf_carrinho_' + pid);   // carrinho do formato antigo (passo 47)
          } catch (e) {}
          var $ = function (id) { return document.getElementById(id); };
          var reais = function (v) { return 'R$ ' + v.toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.'); };
          function guardar() {
            try {
              if (Object.keys(itens).length) localStorage.setItem(chave, JSON.stringify({ pid: esta.pid, nome: esta.nome, url: esta.url, itens: itens }));
              else if (!outro) localStorage.removeItem(chave);   // vazio: não apaga o pedido de outra loja
            } catch (e) {}
          }
          function controles() { return document.querySelectorAll('.carrinho-qtd'); }
          function dados(el) { return { id: el.dataset.item, nome: el.dataset.nome, preco: el.dataset.preco === '' ? null : parseFloat(el.dataset.preco), un: el.dataset.unidade }; }
          // tira do carrinho guardado o que não existe mais (item apagado ou esgotado)
          var existe = {}; controles().forEach(function (el) { existe[el.dataset.item] = 1; });
          Object.keys(itens).forEach(function (k) { if (!existe[k]) delete itens[k]; });
          function contas() {
            var q = 0, t = 0, semPreco = false;
            Object.keys(itens).forEach(function (k) { var it = itens[k]; q += it.n; if (it.preco === null) semPreco = true; else t += it.n * it.preco; });
            return { q: q, t: t, semPreco: semPreco };
          }
          function desenhar() {
            controles().forEach(function (el) {
              var n = (itens[el.dataset.item] || {}).n || 0;
              el.querySelector('.cq-add').hidden = n > 0; el.querySelector('.cq-ctrl').hidden = n === 0; el.querySelector('.cq-n').textContent = n;
              el.closest('li').classList.toggle('no-carrinho', n > 0);
            });
            var c = contas();
            $('carrinho-barra').hidden = c.q === 0;
            $('cb-qtd').textContent = c.q + (c.q === 1 ? ' item' : ' itens');
            $('cb-total').textContent = c.t > 0 ? reais(c.t) + (c.semPreco ? '+' : '') : '';
            $('cj-total').textContent = reais(c.t) + (c.semPreco ? ' + itens a confirmar' : '');
            $('cj-obs-total').hidden = !c.semPreco;
            var ul = $('cj-lista'); ul.innerHTML = '';
            Object.keys(itens).forEach(function (k) {
              var it = itens[k], li = document.createElement('li');
              li.innerHTML = '<span class="cj-n"></span><span class="cj-nome"></span><span class="cj-preco"></span>'
                + '<span class="cj-bt"><button type="button" data-menos aria-label="Tirar um">−</button><button type="button" data-mais aria-label="Pôr mais um">+</button></span>';
              li.dataset.item = k;
              li.querySelector('.cj-n').textContent = it.n + 'x';
              li.querySelector('.cj-nome').textContent = it.nome;
              li.querySelector('.cj-preco').textContent = it.preco === null ? 'a confirmar' : reais(it.n * it.preco);
              ul.appendChild(li);
            });
            if (c.q === 0 && !$('carrinho-janela').hidden) fechar();
          }
          function mudar(id, d, el) {
            if (d > 0 && outro && !Object.keys(itens).length) { pendente = [id, d, el]; conflito(); return; }   // pedido de outra loja
            var it = itens[id];
            if (!it && d > 0 && el) { var x = dados(el); it = itens[id] = { nome: x.nome, preco: x.preco, un: x.un, n: 0 }; }
            if (!it) return;
            it.n = Math.max(0, Math.min(99, it.n + d));
            if (it.n === 0) delete itens[id];
            guardar(); desenhar();
          }
          document.getElementById('painel-cardapio').addEventListener('click', function (ev) {
            var b = ev.target.closest('[data-mais],[data-menos]'); if (!b) return;
            var el = b.closest('.carrinho-qtd') || b.closest('#cj-lista li'); if (!el) return;
            var id = el.dataset.item, alvo = document.querySelector('.carrinho-qtd[data-item="' + id + '"]');
            mudar(id, b.hasAttribute('data-mais') ? 1 : -1, alvo);
          });
          function conflito() {
            $('cc-loja').textContent = $('cc-loja2').textContent = outro.nome; $('cc-voltar').href = outro.url;
            $('carrinho-conflito').hidden = false; document.body.classList.add('sem-rolagem');
          }
          function fecharConflito() { $('carrinho-conflito').hidden = true; document.body.classList.remove('sem-rolagem'); pendente = null; }
          $('cc-cancelar').addEventListener('click', fecharConflito);
          $('carrinho-conflito').addEventListener('click', function (ev) { if (ev.target.id === 'carrinho-conflito') fecharConflito(); });
          $('cc-limpar').addEventListener('click', function () {
            var p = pendente; outro = null; $('carrinho-outro').hidden = true; fecharConflito();
            if (p) mudar(p[0], p[1], p[2]);
          });
          if (outro) { $('co-link').textContent = outro.nome; $('co-link').href = outro.url; $('carrinho-outro').hidden = false; }
          function abrir() { $('carrinho-janela').hidden = false; document.body.classList.add('sem-rolagem'); }
          function fechar() { $('carrinho-janela').hidden = true; document.body.classList.remove('sem-rolagem'); }
          $('carrinho-abrir').addEventListener('click', abrir);
          $('cj-fechar').addEventListener('click', fechar);
          $('carrinho-janela').addEventListener('click', function (ev) { if (ev.target.id === 'carrinho-janela') fechar(); });
          document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') { fechar(); fecharConflito(); } });
          $('cj-limpar').addEventListener('click', function () { if (confirm('Esvaziar o pedido?')) { itens = {}; guardar(); desenhar(); } });
          document.querySelectorAll('input[name="cj-receber"]').forEach(function (r) { r.addEventListener('change', function () { $('cj-end-rot').hidden = !document.querySelector('input[name="cj-receber"][value="entrega"]').checked; }); });
          $('cj-pagamento').addEventListener('change', function () { $('cj-troco-rot').hidden = this.value !== 'Dinheiro'; });
          // nome e endereço ficam guardados para o próximo pedido (só neste celular)
          try { var eu = JSON.parse(localStorage.getItem('lf_eu') || '{}'); if (eu.nome) $('cj-nome').value = eu.nome; if (eu.end) $('cj-endereco').value = eu.end; } catch (e) {}
          $('cj-enviar').addEventListener('click', function () {
            var c = contas(); if (!c.q) return;
            var entrega = document.querySelector('input[name="cj-receber"][value="entrega"]').checked;
            var end = $('cj-endereco').value.trim(), nome = $('cj-nome').value.trim();
            if (entrega && !end) { $('cj-endereco').focus(); alert('Coloque o endereço de entrega.'); return; }
            var l = ['Olá! Quero fazer um pedido pelo *Localiza Fácil*:', ''];
            Object.keys(itens).forEach(function (k) { var it = itens[k]; l.push('• ' + it.n + 'x ' + it.nome + (it.preco === null ? ' (preço a confirmar)' : ' - ' + reais(it.n * it.preco))); });
            l.push('', '*Total: ' + reais(c.t) + (c.semPreco ? ' + itens a confirmar' : '') + '*' + (entrega ? ' (sem a taxa de entrega)' : ''));
            l.push(entrega ? '🛵 Entregar em: ' + end : '🏪 Vou buscar no local');
            var pag = $('cj-pagamento').value, troco = $('cj-troco').value.trim();
            l.push('💳 Pagamento: ' + pag + (pag === 'Dinheiro' && troco ? ' (troco para ' + troco + ')' : ''));
            if (nome) l.push('👤 Nome: ' + nome);
            var obs = $('cj-obs').value.trim(); if (obs) l.push('📝 Obs.: ' + obs);
            try { localStorage.setItem('lf_eu', JSON.stringify({ nome: nome, end: end })); } catch (e) {}
            try { fetch(<?= json_encode(url('api/item.php')) ?>, { method: 'POST', keepalive: true, headers: { 'Content-Type': 'application/json' },
              body: JSON.stringify({ id: pid, itens: Object.keys(itens), origem: 'web' }) }); } catch (e) {}
            window.open(base + '?text=' + encodeURIComponent(l.join('\n')), '_blank', 'noopener');
          });
          desenhar();
        })();</script>
        <?php endif ?>
        <div class="cardapio-pedir">
          <?php if ($c['whatsapp']): ?><a class="botao whats" href="<?= h($c['whatsapp']) ?>" data-contato="whatsapp" rel="nofollow noopener" target="_blank"><?= h($mod['botao']) ?></a><?php endif ?>
          <?php if (!empty($c['ifood'])): ?><a class="botao botao-ifood" href="<?= h($c['ifood']) ?>" data-contato="ifood" rel="nofollow noopener" target="_blank">Pedir no iFood</a><?php endif ?>
          <?php if (!empty($c['food99'])): ?><a class="botao botao-99food" href="<?= h($c['food99']) ?>" data-contato="food99" rel="nofollow noopener" target="_blank">Pedir no 99Food</a><?php endif ?>
        </div>
      </section>
      <script>(function () {   // abas Informações | Cardápio (#cardapio abre direto no cardápio)
        var abas = document.querySelector('.abas-ficha'), info = document.getElementById('painel-info'), card = document.getElementById('painel-cardapio');
        var bi = document.getElementById('aba-info'), bc = document.getElementById('aba-cardapio');
        function mostrar(c) { info.hidden = c; card.hidden = !c; bi.setAttribute('aria-selected', c ? 'false' : 'true'); bc.setAttribute('aria-selected', c ? 'true' : 'false'); }
        abas.hidden = false;
        card.addEventListener('click', function (ev) {   // 22/11 (passo 45): "Pedir" de um item
          var a = ev.target.closest('a[data-item]'); if (!a) return;   // só o link "Pedir" (o carrinho conta no envio)
          try { fetch(<?= json_encode(url('api/item.php')) ?>, { method: 'POST', keepalive: true, headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id: <?= (int)$p['id'] ?>, item: a.dataset.item, origem: 'web' }) }); } catch (e) {}
        });
        bi.addEventListener('click', function () { mostrar(false); history.replaceState(null, '', location.pathname); });
        bc.addEventListener('click', function () { mostrar(true); history.replaceState(null, '', '#cardapio'); });
        mostrar(/^#cardapio/.test(location.hash));
        if (/^#cardapio/.test(location.hash)) abas.scrollIntoView({ block: 'start' });
      })();</script>
      <?php endif ?>

      <?php // 19/11: o convite ao dono fica só na caixa "Este comércio é seu?" (antes repetia aqui) ?>

      <?php $perto = web_perto($p); if ($perto): // 22/11 (passo 55, B): vizinhos de áreas diferentes (pelo mapa ou na mesma rua) ?>
      <section class="perto" aria-labelledby="perto-titulo">
        <h2 id="perto-titulo"><?= $perto['modo'] === 'perto' ? 'Perto de ' . h($nome) : 'Também na ' . h($perto['rua']) ?></h2>
        <ul class="perto-lista">
          <?php foreach ($perto['itens'] as $x): ?><li><a href="<?= h(url_ficha($x)) ?>"><span class="perto-emoji" aria-hidden="true"><?= emoji_area(icone_comercio($x)) ?></span><span class="perto-texto"><b><?= h(nome_curto((string)$x['nome'])) ?></b><small><?= h((string)($x['tipo'] ?: $x['categoria'])) ?></small></span><span class="perto-dist"><?= $perto['modo'] === 'perto' ? h(web_distancia_txt((float)$x['distancia'])) : 'nº ' . (int)$x['numero'] ?></span></a></li><?php endforeach ?>
        </ul>
        <?php if ($perto['modo'] === 'perto'): ?><p class="discreto">Distância em linha reta, pelo ponto no mapa.</p><?php endif ?>
      </section>
      <?php endif ?>

      <?php // 23/11 (avaliação do site, item 5): sem avaliações, só o "Avaliar" (sem o título e o "Ainda sem avaliações" repetidos em toda ficha) ?>
      <?php if ($c['comentarios']): ?>
        <h2>Avaliações de quem usa o Localiza Fácil</h2>
        <ul class="avaliacoes">
          <?php foreach ($c['comentarios'] as $a): ?>
            <li><p><b><?= h($a['autor']) ?></b> <span class="estrelas" aria-label="<?= $a['estrelas'] ?> de 5 estrelas"><?= str_repeat('★', $a['estrelas']) . str_repeat('☆', 5 - $a['estrelas']) ?></span> <small><?= h($a['data']) ?></small></p>
              <?php if ($a['comentario']): ?><p><?= nl2br(h($a['comentario'])) ?></p><?php endif ?>
              <?php if ($a['resposta']): ?><p class="resposta"><b>Resposta do comércio:</b> <?= nl2br(h($a['resposta'])) ?></p><?php endif ?></li>
          <?php endforeach ?>
        </ul>
      <?php endif ?>
      <section class="avaliar" id="avaliar">
        <?php $tag_av = $c['comentarios'] ? 'h3' : 'h2'; ?>
        <<?= $tag_av ?>><?= $minha ? 'Sua avaliação' : 'Avaliar este comércio' ?></<?= $tag_av ?>>
        <?php if (!$eu): ?>
          <p><?= $c['comentarios'] ? 'Entre com o Google para dar estrelas e comentar.' : 'Seja o primeiro: entre com o Google e dê suas estrelas.' ?></p>
          <?= botao_google(url_ficha($p) . '#avaliar') ?>
        <?php else: ?>
          <form id="form-avaliar">
            <div class="estrelas-escolher" role="radiogroup" aria-label="Estrelas">
              <?php for ($i = 5; $i >= 1; $i--): // de trás para frente: o CSS (row-reverse + ~) pinta a escolhida e as de antes ?><label><input type="radio" name="estrelas" value="<?= $i ?>"<?= (int)($minha['estrelas'] ?? 0) === $i ? ' checked' : '' ?> required><span aria-hidden="true">★</span><b class="so-leitor"><?= $i ?> estrela<?= $i > 1 ? 's' : '' ?></b></label><?php endfor ?>
            </div>
            <label for="comentario">Comentário (opcional)</label>
            <textarea id="comentario" name="comentario" maxlength="1000" rows="3" placeholder="Conte como foi o atendimento"><?= h((string)($minha['comentario'] ?? '')) ?></textarea>
            <p class="discreto">Aparece com o seu primeiro nome (<?= h(primeiro_nome($eu['nome'])) ?>).</p>
            <p><button class="botao"><?= $minha ? 'Salvar mudança' : 'Enviar avaliação' ?></button>
              <?php if ($minha): ?><button type="button" class="botao contorno" id="apagar-avaliacao">Apagar</button><?php endif ?></p>
            <p class="aviso erro" id="erro-avaliar" hidden></p>
          </form>
        <?php endif ?>
      </section>
    </article>

    <aside class="caixa ficha-dono">
      <?php if ($sem_dono): // sem dono: não pagou plano nem teve o painel liberado ?>
        <h2 class="h-pequeno">Este comércio é seu?</h2>
        <?php // 19/11 (passo 116): números de verdade da própria ficha, para o dono ver que tem gente procurando
        $vistas30 = (int)(valor("SELECT SUM(total) FROM contatos WHERE profissional_id = ? AND tipo = 'perfil' AND dia >= CURDATE() - INTERVAL 29 DAY", [$p['id']]) ?? 0);
        $pedidos30 = 0;
        try { $pedidos30 = (int)(valor('SELECT SUM(total) FROM pedidos_info WHERE profissional_id = ? AND dia >= CURDATE() - INTERVAL 29 DAY', [$p['id']]) ?? 0); } catch (PDOException) {}
        if ($vistas30 >= 3 || $pedidos30): ?>
        <p class="numeros-dono">👀 Esta página foi vista <strong><?= web_num($vistas30) ?> vezes</strong> nos últimos 30 dias<?= $pedidos30 ? ' e <strong>' . web_num($pedidos30) . ($pedidos30 === 1 ? ' pessoa pediu' : ' pessoas pediram') . '</strong> informações que faltam' : '' ?>.</p>
        <?php endif ?>
        <?php // 22/11 (passo 55, A): caixa mais curta (o texto se repetia igual em todas as fichas) ?>
        <p>Corrija os dados de graça<?= !web_tem_horario($p) ? ' e informe o horário' : '' ?>.
          <a class="botao amarelo" href="<?= h(url('perfil.php?acao=assumir&id=' . (int)$p['id'])) ?>" rel="nofollow">Cadastrar grátis</a>
          <a class="botao contorno" href="<?= h($c['linkAssumir']) ?>" rel="nofollow">Ver os planos</a></p>
        <p class="discreto">Dados públicos da internet · <a href="<?= h(url('suporte.php?id=' . (int)$p['id'])) ?>" rel="nofollow">Informação errada?</a> · <a href="<?= h($c['linkRemover']) ?>" rel="nofollow">Tirar meu comércio</a></p>
      <?php else: ?>
        <h2 class="h-pequeno">Informação errada ou algum problema?</h2>
        <p>Mande uma mensagem para a equipe do Localiza Fácil. É preciso <strong>entrar com a conta Google</strong>: assim a
          gente responde e você recebe o aviso no celular.</p>
        <p><a class="botao contorno" href="<?= h(url('suporte.php?id=' . (int)$p['id'])) ?>" rel="nofollow">Enviar mensagem para a equipe</a></p>
      <?php endif ?>
    </aside>

    <?php if ($parecidos): ?>
      <section class="parecidos">
        <h2>Outras opções de <?= h(mb_strtolower($mesmo_tipo ? $tipo : $p['categoria'])) ?> em <?= h($nome_cidade) ?></h2>
        <?= web_cartoes($parecidos, 'site_ficha') ?>
        <p><a href="<?= h($mesmo_tipo ? url_tipo($cidade, $p['categoria_slug'], $tipo) : url_area($cidade, $p['categoria_slug'])) ?>">Ver todos</a></p>
      </section>
    <?php endif ?>
  </div>
  <?php // 22/11 (passo 55, A): sem o "Leve o Localiza Fácil no bolso" na ficha (continua na cidade e nas listas; o topo tem "Baixar o app") ?>
</main>
<script>
// toques em WhatsApp, ligar, mapa... contam nos números do comércio (origem "site")
<?php if ($eu): ?>
// conta no site (passo 44): mesmos endereços do app, com o cookie da conta + X-AF-Web
function contaApi(caminho, metodo, corpo) {
  return fetch(<?= json_encode(url('api/')) ?> + caminho, { method: metodo, credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json', 'X-AF-Web': '1' }, body: corpo ? JSON.stringify(corpo) : undefined })
    .then(function (r) { return r.json().then(function (j) { if (!r.ok) throw new Error(j.erro || 'Não deu certo. Tente de novo.'); return j; }); });
}
var bs = document.getElementById('botao-salvar');
bs.addEventListener('click', function () {
  var salvar = bs.getAttribute('aria-pressed') !== 'true';
  bs.disabled = true;
  contaApi('favoritos.php', 'POST', { id: <?= (int)$p['id'] ?>, salvar: salvar }).then(function () {
    bs.setAttribute('aria-pressed', salvar ? 'true' : 'false'); bs.classList.toggle('salvo', salvar);
    bs.textContent = salvar ? '♥ Salvo' : '♡ Salvar';
  }).catch(function (e) { alert(e.message); }).finally(function () { bs.disabled = false; });
});
var fa = document.getElementById('form-avaliar'), erroA = document.getElementById('erro-avaliar');
function falhaA(e) { erroA.textContent = e.message; erroA.hidden = false; }
fa.addEventListener('submit', function (ev) {
  ev.preventDefault();
  var est = fa.querySelector('input[name=estrelas]:checked');
  if (!est) { falhaA(new Error('Escolha de 1 a 5 estrelas.')); return; }
  fa.querySelector('button').disabled = true;
  contaApi('avaliar.php', 'POST', { id: <?= (int)$p['id'] ?>, estrelas: +est.value, comentario: fa.comentario.value })
    .then(function () { afMarcarAvaliar(true); location.hash = 'avaliar'; location.reload(); })
    .catch(function (e) { falhaA(e); fa.querySelector('button').disabled = false; });
});
var ap = document.getElementById('apagar-avaliacao');
if (ap) ap.addEventListener('click', function () {
  if (!confirm('Apagar a sua avaliação?')) return;
  contaApi('avaliar.php?id=<?= (int)$p['id'] ?>', 'DELETE').then(function () { location.hash = 'avaliar'; location.reload(); }).catch(falhaA);
});
<?php endif ?>
// passo 59: "Quero saber o horário" etc. Lembra neste navegador quem já pediu (a página fica guardada em cache)
// passo 65: depois do pedido, pergunta se quer ser avisado (precisa entrar com o Google; volta para cá com ?avisar=)
var logado = <?= $eu ? 'true' : 'false' ?>, entrarPara = <?= json_encode(link_entrar(url_ficha($p) . '?avisar=TIPO')) ?>;
function lerLocal(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
function gravarLocal(k) { try { localStorage.setItem(k, '1'); } catch (e) {} }
// mensagens que aparecem depois do toque (passo 70: fora do HTML, para as fichas não ficarem iguais para o Google)
document.querySelectorAll('[data-quero]').forEach(function (b) {
  var cx = b.parentNode, p = document.createElement('p'), nota = document.createElement('p'), noBloco = !!cx.closest('.faltam');
  // 17/11 (pedido do usuário): o botão diz "Pedir..." e esta linha deixa claro que a informação ainda não existe
  // 19/11: no bloco "Faltam nesta ficha" essa explicação já está no topo, uma vez só
  nota.className = 'trancado-nota'; nota.textContent = 'Vamos avisar o dono que você quer essa informação.';
  if (!noBloco) b.insertAdjacentElement('afterend', nota);
  p.className = 'quero-ok'; p.hidden = true; p.textContent = noBloco ? '✓ Pedido anotado' : '✓ Pedido anotado! Quando o comércio completar a ficha, a informação aparece aqui.';
  cx.appendChild(p);
  if (!b.dataset.avisoTexto) return;
  var q = document.createElement('div'); q.className = 'quero-avisar'; q.hidden = true;
  // 19/11 (convite mais claro, para acompanhar quantos aceitam): diz a vantagem e que é 1 toque, sem senha
  q.innerHTML = '<p></p><p class="quero-avisar-sub"></p><button type="button" class="botao pequeno" data-avisar></button> '
    + '<button type="button" class="botao pequeno contorno" data-nao-avisar>Agora não</button>';
  q.querySelector('p').textContent = '🔔 Quer saber quando colocarem ' + b.dataset.avisoTexto + '?';
  q.querySelector('.quero-avisar-sub').textContent = logado
    ? 'A gente te avisa no celular e em Minha conta assim que a informação entrar.'
    : 'Entre com o Google e receba o aviso no celular e em Minha conta. É 1 toque, sem senha.';
  q.querySelector('[data-avisar]').textContent = logado ? '🔔 Sim, me avise' : 'Entrar com o Google e me avisar';
  var ok = document.createElement('p'); ok.className = 'avisar-ok'; ok.hidden = true;
  ok.innerHTML = '🔔 Combinado! Você recebe um aviso no celular (app Localiza Fácil) e em <a href="' + <?= json_encode(url('minha-conta.php')) ?> + '">Minha conta</a> quando a informação entrar.';
  cx.appendChild(q); cx.appendChild(ok);
});
function avisoFeito(caixa) { var q = caixa.querySelector('.quero-avisar'), ok = caixa.querySelector('.avisar-ok'); if (q) q.hidden = true; if (ok) ok.hidden = false; }
function pedirAviso(tipo, caixa) {
  if (!logado) { gravarLocal('af_avisar_volta'); location.href = entrarPara.replace('TIPO', encodeURIComponent(tipo)); return; }
  fetch(<?= json_encode(url('api/avisar-info.php')) ?>, { method: 'POST', credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json', 'X-AF-Web': '1' }, body: JSON.stringify({ id: <?= (int)$p['id'] ?>, tipo: tipo }) })
    .then(function (r) { if (!r.ok) throw new Error(); gravarLocal('af_avisar_<?= (int)$p['id'] ?>_' + tipo); avisoFeito(caixa); })
    .catch(function () { alert('Não deu certo agora. Tente de novo.'); });
}
document.querySelectorAll('[data-quero]').forEach(function (b) {
  var chave = 'af_quero_<?= (int)$p['id'] ?>_' + b.dataset.quero, caixa = b.parentNode, ok = caixa.querySelector('.quero-ok'),
      perg = caixa.querySelector('.quero-avisar'), jaAvisa = lerLocal('af_avisar_<?= (int)$p['id'] ?>_' + b.dataset.quero);
  function feito(perguntar) { b.hidden = true; if (b.nextElementSibling && b.nextElementSibling.className === 'trancado-nota') b.nextElementSibling.hidden = true; ok.hidden = false; if (jaAvisa) avisoFeito(caixa); else if (perg && perguntar) perg.hidden = false; }
  if (lerLocal(chave)) feito(false);
  if (perg) {
    perg.querySelector('[data-avisar]').addEventListener('click', function () { pedirAviso(b.dataset.quero, caixa); });
    perg.querySelector('[data-nao-avisar]').addEventListener('click', function () { perg.hidden = true; });
  }
  b.addEventListener('click', function () {
    feito(true);
    try { localStorage.setItem(chave, '1'); } catch (e) {}
    try { fetch(<?= json_encode(url('api/quero.php')) ?>, { method: 'POST', keepalive: true, credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-AF-Web': '1' },
      body: JSON.stringify({ id: <?= (int)$p['id'] ?>, tipo: b.dataset.quero, origem: 'web' }) }); } catch (e) {}
  });
});
// voltou do login do Google com ?avisar=TIPO: grava o pedido de aviso e tira o ?avisar do endereço
(function () {
  var m = location.search.match(/[?&]avisar=(horario|fotos|sobre|whatsapp)/);
  if (!m || !logado) return;
  var b = document.querySelector('[data-quero="' + m[1] + '"]');
  var bloco = b && b.closest('details'); if (bloco) bloco.open = true;   // 23/11: o bloco "Faltam" fica fechado
  if (b) { b.hidden = true; var nt = b.parentNode.querySelector('.trancado-nota'); if (nt) nt.hidden = true; b.parentNode.querySelector('.quero-ok').hidden = false; pedirAviso(m[1], b.parentNode); b.parentNode.scrollIntoView({ block: 'center' }); }
  history.replaceState(null, '', location.pathname + location.hash);
})();
// 17/11 (pedido do usuário): fotos abrem numa janela por cima da página, em carrossel (setas, dedo, teclado)
(function () {
  var j = document.getElementById('foto-janela');
  if (!j) return;
  var trilho = j.querySelector('.fj-trilho'), itens = trilho.children, conta = j.querySelector('.fj-conta'), total = itens.length, voltarFoco = null;
  function carregar(i) { var im = itens[i] && itens[i].querySelector('img'); if (im && !im.src) im.src = im.dataset.src; }
  function atual() { return Math.round(trilho.scrollLeft / (trilho.clientWidth || 1)); }
  function ir(i, suave) {
    i = (i + total) % total;
    carregar(i); carregar((i + 1) % total); carregar((i - 1 + total) % total);
    trilho.scrollTo({ left: i * trilho.clientWidth, behavior: suave ? 'smooth' : 'auto' });
    conta.textContent = total > 1 ? (i + 1) + ' de ' + total : '';
  }
  function abrir(i) {
    voltarFoco = document.activeElement;
    j.hidden = false; document.documentElement.classList.add('fj-aberta');
    ir(i, false); j.querySelector('.fj-fechar').focus();
  }
  function fechar() { j.hidden = true; document.documentElement.classList.remove('fj-aberta'); if (voltarFoco) voltarFoco.focus(); }
  document.querySelectorAll('[data-foto]').forEach(function (a) {
    a.addEventListener('click', function (e) { e.preventDefault(); abrir(+a.dataset.foto); });
  });
  j.querySelector('.fj-fechar').addEventListener('click', fechar);
  var ant = j.querySelector('.fj-ant'), prox = j.querySelector('.fj-prox');
  if (ant) ant.addEventListener('click', function () { ir(atual() - 1, true); });
  if (prox) prox.addEventListener('click', function () { ir(atual() + 1, true); });
  j.addEventListener('click', function (e) { if (e.target === j || e.target.classList.contains('fj-item')) fechar(); });
  var t;
  trilho.addEventListener('scroll', function () { clearTimeout(t); t = setTimeout(function () { var i = atual(); carregar(i); carregar(i + 1 < total ? i + 1 : i); conta.textContent = total > 1 ? (i + 1) + ' de ' + total : ''; }, 80); });
  document.addEventListener('keydown', function (e) {
    if (j.hidden) return;
    if (e.key === 'Escape') fechar();
    else if (e.key === 'ArrowRight') ir(atual() + 1, true);
    else if (e.key === 'ArrowLeft') ir(atual() - 1, true);
  });
  window.addEventListener('resize', function () { if (!j.hidden) ir(atual(), false); });
})();
// 19/11 (passo 107): quem toca em WhatsApp/Ligar recebe depois o convite "Como foi?" (barra em pagina_fim(), inc/pagina.php)
function afMarcarAvaliar(fechar) {
  try {
    var id = <?= (int)$p['id'] ?>, l = JSON.parse(localStorage.getItem('af_avaliar') || '[]').filter(function (c) { return c.id !== id; });
    if (fechar) { var a = JSON.parse(localStorage.getItem('af_avaliar') || '[]'); a.forEach(function (c) { if (c.id === id) c.f = 1; }); localStorage.setItem('af_avaliar', JSON.stringify(a)); return; }
    l.unshift({ id: id, n: <?= json_encode((string)$p['nome'], JSON_UNESCAPED_UNICODE) ?>, u: location.pathname, em: Date.now() });
    localStorage.setItem('af_avaliar', JSON.stringify(l.slice(0, 20)));
  } catch (e) {}
}
<?php if ($minha): ?>afMarcarAvaliar(true);<?php endif ?>
// 21/11 (passo 35): botão Compartilhar (menu do celular com a imagem da ficha; senão, o menu do site)
(function () {
  var b = document.getElementById('botao-compartilhar'), menu = document.getElementById('compartilhar-menu');
  if (!b || !menu) return;
  var url = <?= json_encode($url, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>, texto = <?= json_encode($msg, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
  var titulo = <?= json_encode((string)$p['nome'], JSON_UNESCAPED_UNICODE) ?>, imagem = <?= json_encode(url_publica('story.php?id=' . (int)$p['id']), JSON_UNESCAPED_SLASHES) ?>;
  var buscando = null;
  // menu do sistema só no celular/tablet (toque); no computador o menu do site é mais prático
  var celular = !!navigator.share && !!(window.matchMedia && matchMedia('(pointer: coarse)').matches);
  function contar() {
    try { fetch(<?= json_encode(url('api/contato.php')) ?>, { method: 'POST', keepalive: true, headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id: <?= (int)$p['id'] ?>, tipo: 'compartilhar', origem: 'web' }) }); } catch (e) {}
  }
  function pegarImagem() {
    if (!buscando) buscando = fetch(imagem).then(function (r) { return r.ok ? r.blob() : null; })
      .then(function (bl) { return bl ? new File([bl], 'localiza-facil.jpg', { type: 'image/jpeg' }) : null; })
      .catch(function () { return null; });
    return buscando;
  }
  var podeArquivo = false;
  try { podeArquivo = !!(navigator.canShare && navigator.canShare({ files: [new File([''], 'a.jpg', { type: 'image/jpeg' })] })); } catch (e) {}
  // celular: busca a imagem quando o botão aparece na tela, para o menu abrir na hora do toque
  if (celular && podeArquivo && 'IntersectionObserver' in window) {
    var obs = new IntersectionObserver(function (es) { if (es[0].isIntersecting) { pegarImagem(); obs.disconnect(); } });
    obs.observe(b);
  }
  // 21/11 (passo 36): Instagram e WhatsApp não levam o link junto com a imagem: o link vai copiado e a dica explica
  function copiarComDica() {
    try { if (navigator.clipboard) navigator.clipboard.writeText(url).catch(function () {}); } catch (e) {}
    var t = document.getElementById('dica-compartilhar');
    if (!t) { t = document.createElement('div'); t.id = 'dica-compartilhar'; t.className = 'dica-compartilhar'; t.setAttribute('role', 'status'); document.body.appendChild(t); }
    t.innerHTML = '<strong>🔗 Link copiado!</strong> No Stories do Instagram, toque no adesivo <b>Link</b> e cole. No WhatsApp, cole na legenda ou no status.';
    t.classList.add('visivel');
    clearTimeout(t._fim); t._fim = setTimeout(function () { t.classList.remove('visivel'); }, 9000);
  }
  function abrirMenu(abrir) {
    menu.hidden = !abrir;
    b.setAttribute('aria-expanded', abrir ? 'true' : 'false');
  }
  b.addEventListener('click', function () {
    if (!menu.hidden) { abrirMenu(false); return; }
    if (!celular) { abrirMenu(true); return; }
    if (podeArquivo) copiarComDica();   // ainda dentro do toque (a área de transferência exige)
    (podeArquivo ? pegarImagem() : Promise.resolve(null)).then(function (f) {
      var d = f && navigator.canShare({ files: [f] }) ? { files: [f], title: titulo, text: texto } : { title: titulo, text: texto.replace('\n' + url, ''), url: url };
      return navigator.share(d);
    }).then(contar).catch(function (e) {
      if (!e || e.name !== 'AbortError') abrirMenu(true);   // AbortError = a pessoa fechou o menu
    });
  });
  menu.addEventListener('click', function (ev) {
    var a = ev.target.closest('[data-comp]');
    if (!a) return;
    contar();
    if (a.dataset.comp === 'imagem') copiarComDica();
    if (a.dataset.comp === 'copiar') {
      var rot = a.querySelector('span:last-child');
      (navigator.clipboard ? navigator.clipboard.writeText(url) : Promise.reject()).then(function () { rot.textContent = 'Link copiado!'; },
        function () { window.prompt('Copie o link:', url); });
      setTimeout(function () { rot.textContent = 'Copiar link'; }, 2500);
      return;
    }
    setTimeout(function () { abrirMenu(false); }, 300);
  });
  document.addEventListener('click', function (ev) { if (!menu.hidden && !ev.target.closest('.compartilhar')) abrirMenu(false); });
  document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') abrirMenu(false); });
})();
document.querySelectorAll('[data-contato]').forEach(function (a) {
  a.addEventListener('click', function () {
    if ((a.dataset.contato === 'whatsapp' || a.dataset.contato === 'ligar') && !<?= $minha ? 'true' : 'false' ?>) afMarcarAvaliar(false);
    try { fetch(<?= json_encode(url('api/contato.php')) ?>, { method: 'POST', keepalive: true, headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id: <?= (int)$p['id'] ?>, tipo: a.dataset.contato, origem: 'web' }) }); } catch (e) {}
  });
});
</script>
<?php
    echo visita_adiada_js((int)$p['id'], rawurldecode((string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH)));   // 16/11
    pagina_fim();
}

/**
 * Título da ficha para o Google (19/11, passo 117, avaliação item 4): até ~65 letras, que é o que o Google mostra sem cortar.
 * Tira a cidade do fim do nome ("Spani Atacadista São João da Boa Vista" -> "Spani Atacadista") e vai encurtando:
 *   "Nome - Tipo em Cidade | Localiza Fácil App" -> "Nome - Tipo em Cidade" -> "Nome em Cidade" -> "Nome - Tipo" -> "Nome" (cortado).
 */
function web_titulo_ficha(string $nome, string $tipo, string $cidade, int $max = 65): string {
    $nome = trim($nome);
    $sem = trim((string)preg_replace('/[\s\-–|,]*' . preg_quote($cidade, '/') . '(\s*[-–]?\s*(SP|MG))?\s*$/iu', '', $nome));
    // 21/11: "Auto Visão Vistoria Veicular de Aguaí" sem a cidade sobrava "... de" e o título saía "de em Aguaí"
    $sem = trim((string)preg_replace('/\s+(de|do|da|dos|das|em|na|no|nas|nos)$/iu', '', $sem));
    if (mb_strlen($sem) >= 3) $nome = $sem;
    $tipo = trim($tipo);
    $opcoes = [];
    if ($tipo !== '' && mb_stripos($nome, $tipo) === false) {
        $opcoes[] = "$nome - $tipo em $cidade | Localiza Fácil App";
        $opcoes[] = "$nome - $tipo em $cidade";
    }
    $opcoes[] = "$nome em $cidade | Localiza Fácil App";
    $opcoes[] = "$nome em $cidade";
    if ($tipo !== '' && mb_stripos($nome, $tipo) === false) $opcoes[] = "$nome - $tipo";
    foreach ($opcoes as $o) if (mb_strlen($o) <= $max) return $o;
    return mb_strlen($nome) <= $max ? $nome : rtrim(mb_substr($nome, 0, $max - 1)) . '…';
}

/** Busca dentro da cidade (não vai para o Google): mesma regra da busca do app (inc/busca.php busca_executar()). */
function web_pagina_busca(string $cidade, string $termo, bool $aberto = false): void {
    require_once __DIR__ . '/busca.php';
    [$nome_cidade, , $uf] = CIDADES[$cidade];
    $achados = [];
    $r = ['lista' => [], 'corrigido' => null, 'parcial' => false];
    if (mb_strlen($termo) >= 2) {
        $r = busca_executar($termo, $cidade, 60, $aberto);
        $achados = $r['lista'];
        // 19/11: "Aberto agora" (só quem informou o horário)
        if ($aberto) $achados = array_values(array_filter($achados, fn($p) => aberto_agora(horarios_ler($p['horarios'])) === true));
        registrar_busca($termo, $cidade, count($achados), $r['corrigido'], 'site');   // 19/11 (passo 106): /admin/buscas.php
    }
    $url_busca = url(cidade_web($cidade) . '/buscar');
    [$trilha] = web_trilha([["$nome_cidade - $uf", url_cidade($cidade)], ['Busca', null]]);
    pagina_inicio("Procurar em $nome_cidade | Localiza Fácil App", "Procure comércios e serviços em $nome_cidade ($uf).", 'web',
        ['canonica' => web_absoluta(url_cidade($cidade)), 'noindex' => true, 'anuncios' => true]);
    ?>
<main>
  <section class="web-topo"><div class="conteudo">
    <?= $trilha ?>
    <h1>Procurar em <mark><?= h($nome_cidade) ?></mark></h1>
    <?= web_form_busca($cidade, $termo) ?>
  </div></section>
  <section class="branco"><div class="conteudo">
    <?php if ($termo !== '' && mb_strlen($termo) < 2): ?>
      <p class="aviso erro">Escreva pelo menos 2 letras.</p>
    <?php elseif ($termo !== '' && !$achados && !$aberto): ?>
      <?= web_busca_sem_resultado($cidade, $termo) ?>
    <?php elseif ($termo !== ''): ?>
      <?php if ($r['corrigido'] !== null && !$r['parcial']): ?>
        <p class="aviso-busca">Não achamos “<?= h($termo) ?>”. Mostrando resultados para <b>“<?= h($r['corrigido']) ?>”</b>.</p>
      <?php elseif ($r['parcial']): ?>
        <p class="aviso-busca">Nenhum lugar tem tudo de “<?= h($termo) ?>”. Mostrando os que têm <b>parte das palavras</b>.</p>
      <?php endif ?>
      <p class="filtros-linha"><?= web_botao_aberto($url_busca, $aberto, ['q' => $termo]) ?></p>
      <?php if ($aberto): ?>
        <?= web_aviso_aberto(count($achados)) ?>
      <?php else: ?>
        <p><?= web_qtd(count($achados), 'resultado', 'resultados') ?> para "<?= h($termo) ?>"<?= count($achados) >= 60 ? ' (os 60 primeiros)' : '' ?>.</p>
      <?php endif ?>
      <?= $achados ? web_cartoes($achados, 'site_busca') : '' ?>
    <?php endif ?>
  </div></section>
  <?= web_baixe_app($cidade) ?>
</main>
<?php
    pagina_fim();
}

/**
 * Página da busca sem nenhum resultado (19/11, passo 106): em vez de só "tente outra palavra", mostra o que tem em outras
 * cidades, buscas que deram certo na cidade, as áreas e o convite para incluir o negócio de graça.
 */
function web_busca_sem_resultado(string $cidade, string $termo): string {
    [$nome_cidade] = CIDADES[$cidade];
    $outras = busca_outras_cidades($termo, $cidade);
    $sugestoes = buscas_populares($cidade);
    if (count($sugestoes) < 6) {
        foreach (['pizzaria', 'farmácia', 'mecânica', 'supermercado', 'dentista', 'barbearia', 'padaria', 'pet shop'] as $s)
            if (count($sugestoes) < 8 && !in_array($s, $sugestoes, true)) $sugestoes[] = $s;
    }
    $url_busca = url(cidade_web($cidade) . '/buscar');
    ob_start();
    ?>
<div class="sem-resultado">
  <p class="aviso erro">Nada encontrado com “<?= h($termo) ?>” em <?= h($nome_cidade) ?>.</p>
  <p class="discreto">Dica: escreva só o principal, como <b>pizzaria</b>, <b>mecânica</b> ou <b>farmácia</b>.</p>

  <?php if ($outras): ?>
  <h2>Tem em outras cidades</h2>
  <p class="chips"><?php foreach ($outras as $s => $n): ?><a href="<?= h(url(cidade_web($s) . '/buscar') . '?' . http_build_query(['q' => $termo])) ?>" rel="nofollow"><?= h(nome_cidade($s, true)) ?> · <?= web_num($n) ?></a><?php endforeach ?></p>
  <?php endif ?>

  <h2>O pessoal de <?= h($nome_cidade) ?> procura</h2>
  <p class="chips"><?php foreach ($sugestoes as $s): ?><a href="<?= h($url_busca . '?' . http_build_query(['q' => $s])) ?>" rel="nofollow"><?= h($s) ?></a><?php endforeach ?></p>

  <h2>Ou veja por área</h2>
  <div class="areas">
    <?php foreach (web_areas($cidade) as $a): ?>
      <a class="area" href="<?= h(url_area($cidade, $a['slug'])) ?>"><i style="background:<?= h($a['cor']) ?>"><?= emoji_area($a['icone']) ?></i><span><b><?= h($a['nome']) ?></b><small><?= web_qtd($a['total'], 'lugar', 'lugares') ?></small></span></a>
    <?php endforeach ?>
  </div>

  <div class="convite-incluir">
    <p><b>Conhece um lugar assim em <?= h($nome_cidade) ?>?</b> Inclua o negócio no Localiza Fácil de graça. Pode ser o seu ou de alguém que você indica.</p>
    <a class="botao" href="<?= h(url('incluir.php') . '?' . http_build_query(['cidade' => $cidade])) ?>" rel="nofollow">Incluir um negócio de graça</a>
  </div>
</div>
<?php
    return (string)ob_get_clean();
}

/** Página não encontrada (404 de verdade, sem ir para o Google). */
function web_pagina_404(): void {
    http_response_code(404);
    pagina_inicio('Página não encontrada | Localiza Fácil App', 'Esta página não existe ou o comércio saiu do Localiza Fácil.', 'web', ['noindex' => true, 'canonica' => url_publica()]);
    ?>
<main class="documento">
  <h1>Página não encontrada</h1>
  <p>Esta página não existe, ou o comércio saiu do Localiza Fácil.</p>
  <p class="chips"><?php foreach (CIDADES as $s => [$n, , $u]): ?><a href="<?= h(url_cidade($s)) ?>"><?= h("$n - $u") ?></a><?php endforeach ?></p>
  <p><a class="botao" href="<?= h(url()) ?>">Ir para o início</a></p>
</main>
<?php
    pagina_fim();
}

// ---------- sitemap ----------
// Dividido por cidade e por tipo (pedido do usuário, 16/11) para ver no Search Console qual grupo indexa melhor:
//   /sitemap.xml                       índice com TODOS os arquivos abaixo (o que já está cadastrado no Google)
//   /sitemap-<cidade>-<tipo>.xml       um arquivo por cidade e tipo (cidades, categorias, comercios, eventos)
//   /sitemap-<tipo>.xml                índice de um tipo em todas as cidades (ex.: sitemap-comercios.xml)
//   /sitemap-<cidade>.xml              índice de uma cidade com os tipos dela (endereço antigo continua valendo)
//   /sitemap-paginas.xml               páginas fixas (inicial, planos, termos...)
const WEB_SITEMAP_TIPOS = [
    'cidades' => 'Páginas das cidades',
    'categorias' => 'Áreas e tipos de negócio',
    'comercios' => 'Fichas dos comércios',
    'eventos' => 'Agenda e eventos',
];
/** Tipos que existem hoje (eventos só com a mudança 020 aplicada). */
function web_sitemap_tipos(): array {
    $t = WEB_SITEMAP_TIPOS;
    if (!(function_exists('eventos_prontos') && eventos_prontos())) unset($t['eventos']);
    return $t;
}
function web_sitemap_arquivo(string $cidade, string $tipo): string {
    return url_publica('sitemap-' . cidade_web($cidade) . "-$tipo.xml");
}
function web_sitemap_lista(array $arquivos): string {
    $x = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach ($arquivos as $a) $x .= '<sitemap><loc>' . h($a) . "</loc></sitemap>\n";
    return $x . "</sitemapindex>\n";
}
/** Índice geral: páginas fixas + cada cidade × tipo (um índice não pode apontar para outro índice). */
function web_sitemap_indice(): string {
    $a = empty(config()['sem_google']) ? [url_publica('sitemap-paginas.xml')] : [];   // Plano D: no domínio da FSA, nada
    foreach (cidades_no_google() as $slug) foreach (web_sitemap_tipos() as $tipo => $_n) $a[] = web_sitemap_arquivo($slug, $tipo);   // Plano D, passo 7
    return web_sitemap_lista($a);
}
/** Índice de um tipo em todas as cidades. */
function web_sitemap_indice_tipo(string $tipo): string {
    return web_sitemap_lista(array_map(fn($slug) => web_sitemap_arquivo($slug, $tipo), cidades_no_google()));
}
/** Índice de uma cidade com os tipos dela. */
function web_sitemap_indice_cidade(string $cidade): string {
    return web_sitemap_lista(array_map(fn($tipo) => web_sitemap_arquivo($cidade, $tipo), array_keys(web_sitemap_tipos())));
}
function web_sitemap_urls(array $urls): string {
    $x = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach ($urls as [$loc, $mod]) $x .= '<url><loc>' . h($loc) . '</loc>' . ($mod ? '<lastmod>' . h($mod) . '</lastmod>' : '') . "</url>\n";
    return $x . "</urlset>\n";
}
/** Páginas fixas do site (inicial, planos, incluir, termos, privacidade). */
function web_sitemap_paginas(): string {
    return web_sitemap_urls(array_map(fn($c) => [url_publica($c), null], ['', 'eventos/', 'planos.php', 'incluir.php', 'incluir-evento.php', 'termos.php', 'privacidade.php']));
}
/** Endereços de uma cidade num tipo: cidades = página da cidade; categorias = áreas e tipos com 3+;
 *  comercios = fichas que passam em sql_no_google() (confirmadas, com contato, cidade aberta); eventos = agenda e próximos eventos. */
function web_sitemap_cidade(string $cidade, string $tipo): string {
    $urls = [];
    if (!cidade_no_google($cidade)) return web_sitemap_urls([]);   // Plano D, passo 7: cidade ainda não aberta
    if ($tipo === 'cidades') $urls[] = [web_absoluta(url_cidade($cidade)), null];
    if ($tipo === 'categorias') foreach (web_areas($cidade) as $a) {
        if (web_contar_no_google($cidade, (int)$a['id'], null) >= WEB_TIPO_MINIMO) $urls[] = [web_absoluta(url_area($cidade, $a['slug'])), null];
        foreach (web_tipos($cidade, (int)$a['id']) as $t)
            if (web_contar_no_google($cidade, (int)$a['id'], $t['nome']) >= WEB_TIPO_MINIMO) $urls[] = [web_absoluta(url_tipo($cidade, $a['slug'], $t['nome'])), null];
    }
    if ($tipo === 'categorias') foreach (urgentes_da_cidade($cidade) as $slug => $u)   // 12/12 (passo 100)
        if (urgente_no_google($cidade, $u) >= WEB_TIPO_MINIMO) $urls[] = [web_absoluta(url_urgente($cidade, $slug)), null];
    if ($tipo === 'comercios') foreach (q('SELECT p.id, p.nome, p.cidade, DATE(p.atualizado_em) AS mod_em FROM profissionais p JOIN categorias c ON c.id = p.categoria_id
        WHERE ' . visivel($cidade) . ' AND ' . sql_no_google() . ' ORDER BY p.id') as $p) $urls[] = [web_absoluta(url_ficha($p)), $p['mod_em']];   // Plano D, passo 7 (guia.php)
    if ($tipo === 'eventos' && isset(web_sitemap_tipos()['eventos'])) {
        if (eventos_proximos($cidade)) $urls[] = [web_absoluta(url_eventos($cidade)), null];   // agenda vazia fica fora (noindex)
        foreach (eventos_proximos($cidade) as $e) $urls[] = [web_absoluta(url_evento($e)), substr((string)$e['atualizado_em'], 0, 10)];
    }
    return web_sitemap_urls($urls);
}

require_once __DIR__ . '/urgentes.php';   // 12/12 (passo 100): páginas de busca urgente
