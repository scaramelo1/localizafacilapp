<?php
// Agenda de eventos para o app (passo 33; mesma tabela do site, passo 32).
//   GET eventos.php?cidade=<slug>          próximos eventos da cidade, em ordem de data
//   GET eventos.php?cidade=<slug>&id=<n>   um evento (com descrição, link oficial, Google Agenda e mapa)
// Datas já vão escritas em português (o app só mostra). Sem a mudança 020: lista vazia.
require __DIR__ . '/../../inc/api.php';
require_once __DIR__ . '/../../inc/eventos.php';
$m = metodo('GET', 'POST');

// 26/12 (passo 108): "Me lembrar". POST {id, token, lembrar: true|false} -> aviso no dia, 2 h antes, neste aparelho
// (inc/eventos-avisos.php). GET ?id=&token= devolve também 'lembrar' (se este aparelho já pediu).
if ($m === 'POST') {
    $token = campo('token', 200);
    $e = evento((int)(corpo()['id'] ?? 0));
    if (!preg_match('/^Expo(nent)?PushToken\[[A-Za-z0-9_-]{10,}\]$/', $token)) erro('Ative os avisos do app para receber o lembrete.');
    if (!$e || !$e['visivel'] || evento_terminou($e)) erro('Este evento não está mais na agenda.', 404);
    if (!empty(corpo()['lembrar'])) q('INSERT IGNORE INTO eventos_lembretes (token, evento_id) VALUES (?, ?)', [$token, (int)$e['id']]);
    else q('DELETE FROM eventos_lembretes WHERE token = ? AND evento_id = ?', [$token, (int)$e['id']]);
    responder(['ok' => true, 'lembrar' => !empty(corpo()['lembrar'])]);
}

function evento_app(array $e, bool $completo): array {
    $i = strtotime($e['data_inicio']);
    $f = $e['data_fim'] && $e['data_fim'] !== $e['data_inicio'] ? strtotime($e['data_fim']) : null;
    $acontecendo = $e['data_inicio'] < hoje();
    $r = [
        'id' => (int)$e['id'],
        'titulo' => $e['titulo'],
        'data' => $e['data_inicio'],
        // grupo da lista: "Acontecendo agora", "Novembro", "Fevereiro de 2027"
        'grupo' => $acontecendo ? 'Acontecendo agora' : ucfirst(MESES[(int)date('n', $i)]) . (date('Y', $i) !== date('Y') ? ' de ' . date('Y', $i) : ''),
        // folhinha do calendário
        'semana' => mb_strtoupper(mb_substr(DIAS_SEMANA[(int)date('w', $i)], 0, 3)),
        'dia' => date('j', $i) . ($f ? ' a ' . date('j', $f) : ''),
        'mes' => mb_strtoupper(mb_substr(MESES[(int)date('n', $f ?: $i)], 0, 3)),
        // 26/12: "faltam N dias" vai também dentro do 'quando', para aparecer no app que já está na Play
        'quando' => ucfirst(evento_quando($e)) . (($ft = evento_faltam($e)) ? ' · ' . $ft : ''),
        'faltam' => $ft,
        'horario' => evento_horario($e),
        'local' => $e['local_nome'],
        'endereco' => $e['endereco'],
        'preco' => $e['preco'],
        'imagem' => $e['imagem'] ? foto_url($e['imagem']) : null,
        'terminou' => evento_terminou($e),
    ];
    if ($completo) {
        $nome_cidade = nome_cidade($e['cidade']); $uf = uf_cidade($e['cidade']);
        $onde = implode(', ', array_filter([$e['local_nome'], $e['endereco']]));
        $r += [
            'cidade' => "$nome_cidade - $uf",
            'descricao' => $e['descricao'],
            'linkOficial' => evento_link_oficial($e),
            'agenda' => evento_google_agenda($e),
            'mapa' => $onde !== '' ? 'https://www.google.com/maps/search/?' . http_build_query(['api' => 1, 'query' => "$onde, $nome_cidade - $uf"]) : null,
            'site' => url_publica(ltrim(url_evento($e), '/')),
        ];
    }
    // 27/12 (passo 115): na tela do evento, o cartaz ou a capa automática (na lista continua só o cartaz).
    // Atribuição direta: o += acima não troca a chave 'imagem' que já veio da parte comum.
    if ($completo) $r['imagem'] = evento_capa_url($e);
    return $r;
}

$cidade = (string)($_GET['cidade'] ?? CIDADE_PADRAO);
if (isset($_GET['id'])) {
    $e = evento((int)$_GET['id']);
    if (!$e) erro('Evento não encontrado. Pode ter sido tirado da agenda.', 404);
    $r = evento_app($e, true);
    $tk = (string)($_GET['token'] ?? '');
    $r['lembrar'] = $tk !== '' && (bool)valor('SELECT 1 FROM eventos_lembretes WHERE token = ? AND evento_id = ?', [$tk, (int)$e['id']]);
    responder(['evento' => $r]);
}
if (!isset(CIDADES[$cidade])) erro('Cidade desconhecida.', 404);
responder(['eventos' => array_map(fn($e) => evento_app($e, false), eventos_proximos($cidade))]);
