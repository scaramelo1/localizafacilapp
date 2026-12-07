<?php
// Ponte com o FSA Sites (06/12, pedido do usuário): o admin do FSA Sites importa os dados dos comércios daqui
// para criar o site e o painel de contatos de quem assina o Destaque. SÓ LEITURA: nada aqui muda o banco do Localiza.
// Acesso: cabeçalho X-Chave igual ao arquivo /etc/fsa-sites/chave-interna (criado pelo instalar.sh do FSA Sites).
//   ?acao=destaques          → comércios com Destaque (ou Destaque + Site) em dia
//   ?acao=basicos            → comércios com o Básico pago (e sem Destaque em dia)
//   ?acao=buscar&q=texto     → até 20 comércios pelo nome
//   ?acao=ficha&id=N         → todos os dados de um comércio (com endereços das fotos)
//   ?acao=cliques&ids=1,2,3  → cliques no WhatsApp/ligar/perfil no mês, por comércio (para o painel do dono)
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
        foreach (linhas("SELECT profissional_id, tipo, SUM(total) n FROM contatos WHERE profissional_id IN (" . implode(',', $ids) . ")
            AND dia >= DATE_FORMAT(CURDATE(), '%Y-%m-01') GROUP BY profissional_id, tipo") as $c) $r[(int)$c['profissional_id']][$c['tipo']] = (int)$c['n'];
        responder(['cliques' => (object)$r]);
    case 'atualizar':
        require_once __DIR__ . '/../../inc/fsa-sites.php';
        fsa_atualizar((int)($_GET['id'] ?? 0));
        responder(['ok' => true]);
}
erro('Ação desconhecida.');
