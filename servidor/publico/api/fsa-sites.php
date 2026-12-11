<?php
// Ponte com o FSA Sites (06/12, pedido do usuário): o admin do FSA Sites importa os dados dos comércios daqui
// para criar o site e o painel de contatos de quem assina o Destaque. SÓ LEITURA: nada aqui muda o banco do Localiza.
// Acesso: cabeçalho X-Chave igual ao arquivo /etc/fsa-sites/chave-interna (criado pelo instalar.sh do FSA Sites).
//   ?acao=destaques          → comércios com Destaque (ou Destaque + Site) em dia
//   ?acao=basicos            → comércios com o Básico pago (e sem Destaque em dia)
//   ?acao=buscar&q=texto     → até 20 comércios pelo nome
//   ?acao=ficha&id=N         → todos os dados de um comércio (com endereços das fotos)
//   ?acao=cliques&ids=1,2,3[&mes=AAAA-MM] → cliques no WhatsApp/ligar/perfil no mês, por comércio (painel e relatório do dono)
//   ?acao=prospeccao         → 11/12: todas as fichas ativas, resumidas, com os sinais para a Prospecção do FSA Sites
//                              (plano, dono, cliques/visitas em 30 dias, convite por e-mail, "Quem chamar hoje")
//   ?acao=atualizar&id=N     → o FSA Sites ativou/suspendeu: relê a lista de fichas com mensagens e refaz as páginas da cidade
require __DIR__ . '/../../inc/api.php';
metodo('GET');
header_remove('Access-Control-Allow-Origin');   // só servidor fala com este endereço

const FSA_CHAVE_ARQ = '/etc/fsa-sites/chave-interna';
$chave = is_readable(FSA_CHAVE_ARQ) ? trim((string)file_get_contents(FSA_CHAVE_ARQ)) : '';
if (strlen($chave) < 32 || !hash_equals($chave, (string)($_SERVER['HTTP_X_CHAVE'] ?? ''))) erro('Acesso negado.', 403);

function fsa_resumo(array $p): array {
    return ['id' => (int)$p['id'], 'nome' => $p['nome'], 'cidade' => nome_cidade((string)$p['cidade']), 'categoria' => $p['categoria'] ?? '',
        'tipo' => $p['tipo'], 'plano' => $p['plano'], 'destaque_em_dia' => (bool)$p['destaque_pago'], 'assinatura' => $p['assinatura'],
        'assinatura_ate' => $p['assinatura_ate'], 'basico_pago' => $p['basico_pago_em'] !== null, 'email' => $p['email'] ?: ($p['email_pedido'] ?: $p['email_contato']), 'whatsapp' => $p['whatsapp'], 'telefone' => $p['telefone'],
        'ficha' => 'https://localizafacilapp.com.br' . url_ficha($p)];
}
$base_sql = 'SELECT p.*, ' . SQL_DESTAQUE . ' AS destaque_pago, c.nome AS categoria,
    (SELECT pe.email FROM pedidos pe WHERE pe.profissional_id = p.id AND pe.email <> \'\' ORDER BY pe.id DESC LIMIT 1) AS email_pedido FROM profissionais p JOIN categorias c ON c.id = p.categoria_id';

switch ((string)($_GET['acao'] ?? '')) {
    case 'destaques':
        responder(['comercios' => array_map('fsa_resumo', linhas("$base_sql WHERE p.status = 'ativo' AND " . SQL_DESTAQUE . ' ORDER BY p.nome'))]);
    case 'basicos':
        responder(['comercios' => array_map('fsa_resumo', linhas("$base_sql WHERE p.status = 'ativo' AND p.basico_pago_em IS NOT NULL AND NOT " . SQL_DESTAQUE . ' ORDER BY p.nome'))]);
    case 'buscar':
        $t = trim((string)($_GET['q'] ?? ''));
        if (mb_strlen($t) < 3) erro('Digite pelo menos 3 letras.');
        $l = ctype_digit($t) ? linhas("$base_sql WHERE p.id = ?", [(int)$t])
            : linhas("$base_sql WHERE p.status = 'ativo' AND p.nome LIKE ? ORDER BY " . SQL_DESTAQUE . ' DESC, p.nome LIMIT 20', ['%' . $t . '%']);
        responder(['comercios' => array_map('fsa_resumo', $l)]);
    case 'ficha':
        $p = linha("$base_sql WHERE p.id = ?", [(int)($_GET['id'] ?? 0)]);
        if (!$p) erro('Comércio não encontrado.', 404);
        $fotos = json_decode((string)$p['fotos'], true);
        responder(['comercio' => fsa_resumo($p) + [
            'responsavel' => $p['responsavel'], 'descricao' => $p['descricao'] ?: $p['sobre_site'], 'servicos' => $p['servicos'],
            'endereco' => $p['endereco'], 'bairro' => $p['bairro'], 'instagram' => $p['instagram'], 'facebook' => $p['facebook'], 'site' => $p['site'],
            'horario' => $p['horario'], 'horarios' => json_decode((string)$p['horarios'], true),
            'logo' => foto_url($p['foto']), 'fotos' => array_values(array_filter(array_map('foto_url', is_array($fotos) ? $fotos : []))),
            'nota' => $p['nota_media'] !== null ? (float)$p['nota_media'] : null, 'avaliacoes' => (int)$p['total_avaliacoes'],
            // 07/12: código do lugar no Google (vem do link do mapa) para o FSA Sites montar o link de avaliação do Google
            'google_place_id' => preg_match('/[?&]query_place_id=([A-Za-z0-9_-]{10,})/', (string)$p['mapa'], $m) ? $m[1] : null,
        ]]);
    case 'cliques':
        $ids = array_slice(array_filter(array_map('intval', explode(',', (string)($_GET['ids'] ?? '')))), 0, 500);
        if (!$ids) responder(['cliques' => []]);
        $r = [];
        // &mes=AAAA-MM (07/12: relatório mensal do FSA Sites); sem mês = mês atual
        $ini = preg_match('/^\d{4}-\d{2}$/', (string)($_GET['mes'] ?? '')) ? $_GET['mes'] . '-01' : date('Y-m-01');
        foreach (linhas("SELECT profissional_id, tipo, SUM(total) n FROM contatos WHERE profissional_id IN (" . implode(',', $ids) . ")
            AND dia >= ? AND dia < ? + INTERVAL 1 MONTH GROUP BY profissional_id, tipo", [$ini, $ini]) as $c) $r[(int)$c['profissional_id']][$c['tipo']] = (int)$c['n'];
        responder(['cliques' => (object)$r]);
    case 'prospeccao':
        set_time_limit(120);
        $cid = [];
        foreach (linhas('SELECT slug, nome, uf FROM cidades') as $c) $cid[$c['slug']] = $c['nome'] . ' - ' . $c['uf'];
        $cli = []; $vis = [];
        foreach (linhas("SELECT profissional_id, tipo, SUM(total) n FROM contatos WHERE dia >= CURDATE() - INTERVAL 30 DAY GROUP BY profissional_id, tipo") as $c) {
            if ($c['tipo'] === 'perfil') $vis[(int)$c['profissional_id']] = (int)$c['n'];
            else $cli[(int)$c['profissional_id']] = ($cli[(int)$c['profissional_id']] ?? 0) + (int)$c['n'];
        }
        $dono = array_flip(array_map('intval', array_column(linhas('SELECT DISTINCT profissional_id FROM acessos_dono WHERE ativo = 1'), 'profissional_id')));
        $conv = [];
        foreach (linhas("SELECT LOWER(para) para, MAX(enviado_em) em FROM emails WHERE tipo = 'equipe' AND status = 'enviado' GROUP BY LOWER(para)") as $e) $conv[$e['para']] = substr((string)$e['em'], 0, 10);
        $chamados = [];
        $arq = config()['dados_dir'] . '/prospeccao-chamados.json';
        foreach ((array)json_decode((string)@file_get_contents($arq), true) as $id => $v) $chamados[(int)$id] = substr((string)($v['em'] ?? ''), 0, 10);
        $out = [];
        foreach (linhas('SELECT p.id, p.nome, p.cidade, p.tipo, p.telefone, p.whatsapp, p.site, p.email, p.email_contato, p.endereco, p.mapa, p.instagram, p.plano, p.basico_pago_em, p.importado, ' . SQL_DESTAQUE . " AS dest, c.nome AS categoria
            FROM profissionais p JOIN categorias c ON c.id = p.categoria_id WHERE p.status = 'ativo'") as $p) {
            $id = (int)$p['id'];
            $em = strtolower(trim((string)($p['email'] ?: $p['email_contato'])));
            $out[] = [$id, $p['nome'], $cid[$p['cidade']] ?? $p['cidade'], $p['categoria'], (string)$p['tipo'], (string)$p['telefone'], (string)$p['whatsapp'],
                (string)$p['site'], $em, (string)$p['endereco'], (string)$p['mapa'], (string)$p['instagram'],
                $p['dest'] ? 'destaque' : ($p['basico_pago_em'] !== null ? 'basico' : (isset($dono[$id]) || !$p['importado'] ? 'dono' : '')),
                $cli[$id] ?? 0, $vis[$id] ?? 0, $em !== '' ? ($conv[$em] ?? null) : null, $chamados[$id] ?? null,
                'https://localizafacilapp.com.br' . url_ficha($p)];
        }
        responder(['campos' => ['id', 'nome', 'cidade', 'categoria', 'tipo', 'telefone', 'whatsapp', 'site', 'email', 'endereco', 'mapa', 'instagram', 'plano', 'cliques30', 'visitas30', 'convite_em', 'chamado_em', 'ficha'], 'fichas' => $out]);
    case 'atualizar':
        require_once __DIR__ . '/../../inc/fsa-sites.php';
        fsa_atualizar((int)($_GET['id'] ?? 0));
        responder(['ok' => true]);
}
erro('Ação desconhecida.');
