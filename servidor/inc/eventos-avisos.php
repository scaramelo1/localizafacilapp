<?php
/**
 * 26/12/2026 (passo 108, pedido do usuário): avisos automáticos dos eventos no celular (mudança 053).
 *
 * Quando sai cada aviso (pelo tamanho do evento, campo eventos.tamanho):
 *   pequeno  1 aviso:  no dia, 4 horas antes (sem hora: 10h)
 *   medio    2 avisos: 3 dias antes às 10h + no dia às 10h
 *   grande   3 avisos: 7 dias antes às 10h + véspera às 18h + no dia às 10h
 *   Evento cedo (o aviso do dia cairia antes das 9h, ou o de 10h seria depois do começo): o "no dia" vira véspera às 18h.
 *   Sexta às 17h: resumo do fim de semana (eventos de sexta a domingo) na cidade que tiver evento.
 * Regras para não cansar (por cidade): no máximo 1 aviso por dia e 3 em 7 dias (evento grande passa do limite da
 * semana, nunca do dia; o resumo de sexta passa do limite do dia, uma vez por semana); o que venceria mais tarde
 * no mesmo dia vai junto no aviso que sai (27/12: senão a véspera às 18h era pulada pelo aviso das 10h); nada entre 21h e 9h; vários eventos no mesmo horário viram um aviso só. Aviso que perde a
 * vez fica como 'pulado' (com o motivo) e não volta. Só vai para os aparelhos da cidade (avisos_publico.cidade).
 * "Me lembrar" (app): o aparelho recebe o aviso do evento mesmo sendo de outra cidade ou se o da cidade foi pulado,
 * no dia, 2 horas antes; quem já recebeu o aviso da cidade com esse evento não recebe de novo.
 * Envio: cron servidor/eventos-avisos.php a cada 10 min. Teste: botão em /admin/eventos.php (só para quem testa).
 */
declare(strict_types=1);
require_once __DIR__ . '/eventos.php';
require_once __DIR__ . '/avisos.php';

const EV_TAMANHOS = ['pequeno' => 'Pequeno (1 aviso: no dia)', 'medio' => 'Médio (2 avisos: 3 dias antes e no dia)', 'grande' => 'Grande (3 avisos: 7 dias antes, véspera e no dia)'];
const EV_AVISO_HORA_MIN = 9;    // nada antes das 9h
const EV_AVISO_HORA_MAX = 21;   // nem a partir das 21h
const EV_AVISOS_SEMANA = 3;
const EV_MOMENTOS = ['7d' => 'Uma semana antes', '3d' => '3 dias antes', 'vespera' => 'Véspera', 'dia' => 'No dia', 'lembrete' => 'Me lembrar'];

function eventos_avisos_prontos(): bool {
    static $ok = null;
    try { return $ok ??= (bool)valor("SELECT 1 FROM migracoes WHERE nome = '053-eventos-avisos.sql'"); } catch (Throwable) { return $ok = false; }
}

/** Data e hora de começo do evento ($hora_padrao quando não tem hora). */
function ev_comeco(array $e, string $hora_padrao = '10:00'): DateTimeImmutable {
    return new DateTimeImmutable($e['data_inicio'] . ' ' . ($e['hora_inicio'] ? substr($e['hora_inicio'], 0, 5) : $hora_padrao));
}

/**
 * Momentos de aviso do evento: [momento => [quando, prazo]]. Depois do prazo o aviso não sai mais (perdeu a hora).
 * Inclui 'lembrete' (só para quem tocou em "Me lembrar").
 */
function ev_momentos(array $e): array {
    $dia = new DateTimeImmutable($e['data_inicio']);
    $comeco = ev_comeco($e);
    $fim_do_dia = fn(DateTimeImmutable $d) => $d->setTime(EV_AVISO_HORA_MAX - 1, 59);
    $vespera = $dia->modify('-1 day')->setTime(18, 0);
    $limite = $e['hora_inicio'] ? $comeco : $fim_do_dia($dia);   // até quando o aviso do dia ainda serve
    $m = [];
    $tamanho = $e['tamanho'] ?? 'pequeno';
    // "no dia": pequeno 4 h antes; médio e grande às 10h. Se cair antes das 9h ou depois do começo: véspera às 18h.
    $no_dia = $tamanho === 'pequeno' ? ($e['hora_inicio'] ? $comeco->modify('-4 hours') : $dia->setTime(10, 0)) : $dia->setTime(10, 0);
    $cedo = (int)$no_dia->format('G') < EV_AVISO_HORA_MIN || $no_dia->format('Y-m-d') !== $dia->format('Y-m-d') || $no_dia >= $limite;
    if ($tamanho === 'grande') {
        $m['7d'] = [$dia->modify('-7 days')->setTime(10, 0), $fim_do_dia($dia->modify('-7 days'))];
        $m['vespera'] = [$vespera, $fim_do_dia($vespera)];
        if (!$cedo) $m['dia'] = [$no_dia, min($limite, $fim_do_dia($dia))];
    } else {
        if ($tamanho === 'medio') $m['3d'] = [$dia->modify('-3 days')->setTime(10, 0), $fim_do_dia($dia->modify('-3 days'))];
        if ($cedo) $m['vespera'] = [$vespera, $fim_do_dia($vespera)];
        else $m['dia'] = [$no_dia, min($limite, $fim_do_dia($dia))];
    }
    // "Me lembrar": no dia, 2 h antes (sem hora: 10h); cedo demais: véspera às 18h
    $lem = $e['hora_inicio'] ? $comeco->modify('-2 hours') : $dia->setTime(10, 0);
    if ((int)$lem->format('G') < EV_AVISO_HORA_MIN || $lem->format('Y-m-d') !== $dia->format('Y-m-d')) $lem = $vespera;
    $m['lembrete'] = [$lem, min($limite, $fim_do_dia($lem))];
    return $m;
}

// ---------- textos ----------
function ev_curto(string $t, int $max): string { return mb_strlen($t) <= $max ? $t : rtrim(mb_substr($t, 0, $max - 1)) . '…'; }
function ev_hora_txt(array $e): string { return $e['hora_inicio'] ? 'às ' . hora_curta($e['hora_inicio']) : ''; }
function ev_preco_txt(array $e): string {
    $p = trim((string)$e['preco']);
    return $p === '' ? '' : (preg_match('/^(gr[aá]tis|gratuit[oa]|entrada (livre|franca)|aberto)/iu', $p) ? 'de graça' : $p);
}
/** "amanhã", "hoje", "domingo, 27 de dezembro" */
function ev_dia_txt(array $e, DateTimeImmutable $agora): string {
    $d = (int)(new DateTimeImmutable($agora->format('Y-m-d')))->diff(new DateTimeImmutable($e['data_inicio']))->format('%r%a');
    return match (true) { $d <= 0 => 'hoje', $d === 1 => 'amanhã', default => evento_quando($e) };
}
/** Título e texto de um aviso com um evento só. */
function ev_texto_um(array $e, string $momento, DateTimeImmutable $agora): array {
    $titulo_ev = ev_curto($e['titulo'], 48);
    $titulo = match ($momento) {
        'dia' => "📅 Hoje: $titulo_ev",
        'vespera' => "📅 Amanhã: $titulo_ev",
        '3d' => "📅 Em 3 dias: $titulo_ev",
        '7d' => "📅 Daqui a uma semana: $titulo_ev",
        default => '⏰ ' . ucfirst(ev_dia_txt($e, $agora)) . ": $titulo_ev",
    };
    $quando = ucfirst(trim(ev_dia_txt($e, $agora) . ' ' . ev_hora_txt($e)));
    $partes = array_filter([$quando, $e['local_nome'] ?: $e['endereco'], ev_preco_txt($e)]);
    return [ev_curto($titulo, 60), ev_curto(implode(' · ', $partes) . '. Toque para ver tudo.', 178)];
}
/** Título e texto de um aviso que junta vários eventos. */
function ev_texto_varios(array $itens, string $cidade, DateTimeImmutable $agora, bool $resumo): array {
    $curto = CIDADES[$cidade][1] ?? nome_cidade($cidade);
    $n = count($itens);
    $titulo = $resumo ? "🎉 Fim de semana em $curto: $n evento" . ($n > 1 ? 's' : '') : "📅 $n eventos em $curto";
    $abrev = ['domingo' => 'Dom', 'segunda-feira' => 'Seg', 'terça-feira' => 'Ter', 'quarta-feira' => 'Qua', 'quinta-feira' => 'Qui', 'sexta-feira' => 'Sex', 'sábado' => 'Sáb'];
    $linhas = array_map(function ($i) use ($agora, $abrev, $resumo) {
        $e = $i['evento'];
        $n_dias = (int)(new DateTimeImmutable($agora->format('Y-m-d')))->diff(new DateTimeImmutable($e['data_inicio']))->format('%r%a');
        $dia = $resumo ? $abrev[DIAS_SEMANA[(int)date('w', strtotime(max($e['data_inicio'], $agora->format('Y-m-d'))))]]
            : ($n_dias >= 2 && $n_dias <= 7 ? "Em $n_dias dias" : ucfirst(ev_dia_txt($e, $agora)));   // 27/12: texto curto no aviso que junta
        return "$dia: " . ev_curto($e['titulo'], 34) . ($e['hora_inicio'] ? ' (' . hora_curta($e['hora_inicio']) . ')' : '');
    }, $itens);
    return [ev_curto($titulo, 60), ev_curto(implode(' · ', $linhas), 178)];
}

// ---------- quem recebe e registro ----------
function ev_tokens_cidade(string $cidade): array {
    return array_column(linhas('SELECT token FROM avisos_publico WHERE cidade = ?', [$cidade]), 'token');
}
/** Avisos enviados para a cidade desde $desde (teste e lembrete não contam). */
function ev_enviados_desde(string $cidade, DateTimeImmutable $desde): int {
    return (int)valor("SELECT COUNT(*) FROM eventos_avisos WHERE cidade = ? AND situacao = 'enviado' AND tipo NOT IN ('teste', 'lembrete') AND criado_em >= ?",
        [$cidade, $desde->format('Y-m-d H:i:s')]);
}
function ev_registrar(string $cidade, string $tipo, string $titulo, string $texto, string $situacao, ?string $motivo, int $aparelhos, int $entregues, array $itens, DateTimeImmutable $agora): int {
    $id = inserir('eventos_avisos', ['cidade' => $cidade, 'tipo' => $tipo, 'titulo' => mb_substr($titulo, 0, 80), 'texto' => mb_substr($texto, 0, 200),
        'situacao' => $situacao, 'motivo' => $motivo, 'aparelhos' => $aparelhos, 'entregues' => $entregues, 'criado_em' => $agora->format('Y-m-d H:i:s')]);
    foreach ($itens as $i) q('INSERT IGNORE INTO eventos_avisos_itens (aviso_id, evento_id, momento) VALUES (?, ?, ?)', [$id, (int)$i['evento']['id'], $i['momento']]);
    return $id;
}
/** Dados do toque: um evento abre a página dele (no app novo, a tela do evento); vários abrem a agenda da cidade. */
function ev_dados_toque(array $itens, string $cidade): array {
    if (count($itens) === 1) {
        $e = $itens[0]['evento'];
        return ['tela' => 'evento', 'id' => (int)$e['id'], 'url' => url_publica(ltrim(url_evento($e), '/'))];
    }
    return ['tela' => 'eventos', 'url' => url_publica(ltrim(url_eventos($cidade), '/'))];
}

/**
 * O que está para sair agora, por cidade: ['cidade' => [ ['evento' => ..., 'momento' => ...], ... ]].
 * Só eventos visíveis e publicados, de cidades no ar, com o momento já chegado e ainda no prazo, que não saíram.
 */
function ev_devidos(DateTimeImmutable $agora, ?DateTimeImmutable $ate = null): array {
    $ate ??= $agora;   // 27/12: com $ate, pega também o que vence mais tarde (até $ate) para ir junto no mesmo aviso
    $r = [];
    $eventos = linhas("SELECT * FROM eventos WHERE visivel = 1 AND status = 'publicado' AND data_inicio BETWEEN ? AND ?",
        [$agora->format('Y-m-d'), $agora->modify('+8 days')->format('Y-m-d')]);
    $feitos = [];
    foreach (linhas('SELECT evento_id, momento FROM eventos_avisos_itens') as $l) $feitos[$l['evento_id'] . '|' . $l['momento']] = true;
    foreach ($eventos as $e) {
        if (!isset(CIDADES[$e['cidade']])) continue;
        foreach (ev_momentos($e) as $momento => [$quando, $prazo]) {
            if ($momento === 'lembrete' || isset($feitos[$e['id'] . '|' . $momento])) continue;
            if ($ate >= $quando && $agora <= $prazo) $r[$e['cidade']][] = ['evento' => $e, 'momento' => $momento];
        }
    }
    // sexta às 17h (até as 21h): resumo do fim de semana
    if ($ate == $agora && $agora->format('N') === '5' && (int)$agora->format('G') >= 17 && (int)$agora->format('G') < EV_AVISO_HORA_MAX) {
        $marca = 'r' . $agora->format('oW');
        $fds = linhas("SELECT * FROM eventos WHERE visivel = 1 AND status = 'publicado' AND data_inicio <= ? AND COALESCE(data_fim, data_inicio) >= ?
            ORDER BY data_inicio, hora_inicio IS NULL, hora_inicio", [$agora->modify('+2 days')->format('Y-m-d'), $agora->format('Y-m-d')]);
        foreach ($fds as $e) {
            if (!isset(CIDADES[$e['cidade']]) || isset($feitos[$e['id'] . '|' . $marca])) continue;
            $r[$e['cidade']][] = ['evento' => $e, 'momento' => $marca];
        }
    }
    return $r;
}

/**
 * Roda uma vez (cron): manda o que estiver na hora. $simular = só diz o que faria. Devolve linhas para o registro.
 */
function eventos_avisos_rodar(?DateTimeImmutable $agora = null, bool $simular = false): array {
    if (!eventos_avisos_prontos()) return ['falta a mudança 053'];
    $agora ??= new DateTimeImmutable();
    $log = [];
    $h = (int)$agora->format('G');
    if ($h < EV_AVISO_HORA_MIN || $h >= EV_AVISO_HORA_MAX) return ['fora do horário (9h às 21h)'];

    // 27/12: o que venceria mais tarde no mesmo dia vai junto (senão o limite de 1 por dia pularia esse aviso)
    $mais_tarde = ev_devidos($agora, $agora->setTime(EV_AVISO_HORA_MAX - 1, 59));
    foreach (ev_devidos($agora) as $cidade => $itens) {
        $ja = array_map(fn($i) => $i['evento']['id'] . '|' . $i['momento'], $itens);
        foreach ($mais_tarde[$cidade] ?? [] as $i)
            if (!in_array($i['evento']['id'] . '|' . $i['momento'], $ja, true) && $i['momento'][0] !== 'r') $itens[] = $i;
        // um resumo por semana: evento cadastrado depois do resumo de sexta não puxa um segundo resumo
        if (valor("SELECT 1 FROM eventos_avisos WHERE cidade = ? AND tipo = 'resumo' AND criado_em >= ?", [$cidade, $agora->setTime(0, 0)->format('Y-m-d H:i:s')]))
            $itens = array_values(array_filter($itens, fn($i) => $i['momento'][0] !== 'r'));
        if (!$itens) continue;
        // um evento entra uma vez só por aviso (ex.: o mesmo evento no resumo e no "véspera")
        $por_evento = [];
        foreach ($itens as $i) $por_evento[$i['evento']['id']][] = $i;
        $resumo = (bool)array_filter($itens, fn($i) => $i['momento'][0] === 'r');
        $unicos = array_map(fn($l) => $l[0], array_values($por_evento));
        $grande = (bool)array_filter($itens, fn($i) => ($i['evento']['tamanho'] ?? '') === 'grande' && $i['momento'][0] !== 'r');
        $tipo = $resumo ? 'resumo' : (count($unicos) === 1 ? $unicos[0]['momento'] : 'varios');
        [$titulo, $texto] = count($unicos) === 1 && !$resumo ? ev_texto_um($unicos[0]['evento'], $unicos[0]['momento'], $agora)
            : ev_texto_varios($unicos, $cidade, $agora, $resumo);
        $motivo = null;
        // o resumo de sexta sai mesmo se a cidade já teve aviso no dia (é o que junta o fim de semana)
        if (!$resumo && ev_enviados_desde($cidade, $agora->setTime(0, 0)) >= 1) $motivo = 'a cidade já teve aviso hoje';
        elseif (!$grande && ev_enviados_desde($cidade, $agora->modify('-7 days')) >= EV_AVISOS_SEMANA) $motivo = 'já foram ' . EV_AVISOS_SEMANA . ' avisos nos últimos 7 dias';
        $tokens = ev_tokens_cidade($cidade);
        if (!$motivo && !$tokens) $motivo = 'nenhum aparelho com avisos nesta cidade';
        $nomes = implode(', ', array_map(fn($i) => $i['evento']['titulo'] . " [{$i['momento']}]", $itens));
        if ($simular) { $log[] = ($motivo ? "PULARIA ($motivo)" : 'MANDARIA para ' . count($tokens) . ' aparelho(s)') . " · $cidade · $titulo · $texto · $nomes"; continue; }
        if ($motivo) {
            ev_registrar($cidade, $tipo, $titulo, $texto, 'pulado', $motivo, 0, 0, $itens, $agora);
            $log[] = "pulado ($motivo): $cidade · $nomes";
            continue;
        }
        [$ok, $falhas] = expo_enviar($tokens, $titulo, $texto, ev_dados_toque($unicos, $cidade), 'novidades');
        ev_registrar($cidade, $tipo, $titulo, $texto, 'enviado', null, count($tokens), $ok, $itens, $agora);
        // quem pediu "Me lembrar" e estava nesta lista já recebeu
        foreach ($unicos as $i) {
            $ph = implode(',', array_fill(0, count($tokens), '?'));
            q("UPDATE eventos_lembretes SET avisado_em = ? WHERE evento_id = ? AND avisado_em IS NULL AND token IN ($ph)",
                [$agora->format('Y-m-d H:i:s'), (int)$i['evento']['id'], ...$tokens]);
        }
        $log[] = "enviado: $cidade · $titulo · $ok de " . count($tokens) . ($falhas ? " ($falhas falha(s))" : '');
    }
    $log = array_merge($log, ev_lembretes_rodar($agora, $simular));
    return $log;
}

/** "Me lembrar": aviso pessoal no momento 'lembrete' para quem ainda não recebeu nada deste evento. */
function ev_lembretes_rodar(DateTimeImmutable $agora, bool $simular): array {
    $log = [];
    $pendentes = linhas("SELECT l.token, e.* FROM eventos_lembretes l JOIN eventos e ON e.id = l.evento_id
        WHERE l.avisado_em IS NULL AND e.visivel = 1 AND e.data_inicio BETWEEN ? AND ?", [$agora->format('Y-m-d'), $agora->modify('+1 day')->format('Y-m-d')]);
    $por_evento = [];
    foreach ($pendentes as $l) {
        [$quando, $prazo] = ev_momentos($l)['lembrete'];
        if ($agora >= $quando && $agora <= $prazo) { $por_evento[$l['id']]['evento'] = $l; $por_evento[$l['id']]['tokens'][] = $l['token']; }
    }
    foreach ($por_evento as $id => $g) {
        [$titulo, $texto] = ev_texto_um($g['evento'], 'lembrete', $agora);
        if ($simular) { $log[] = 'LEMBRARIA ' . count($g['tokens']) . " aparelho(s): $titulo"; continue; }
        [$ok] = expo_enviar($g['tokens'], $titulo, $texto, ev_dados_toque([['evento' => $g['evento']]], $g['evento']['cidade']), 'novidades');
        $ph = implode(',', array_fill(0, count($g['tokens']), '?'));
        q("UPDATE eventos_lembretes SET avisado_em = ? WHERE evento_id = ? AND token IN ($ph)", [$agora->format('Y-m-d H:i:s'), $id, ...$g['tokens']]);
        inserir('eventos_avisos', ['cidade' => $g['evento']['cidade'], 'tipo' => 'lembrete', 'titulo' => $titulo, 'texto' => $texto,
            'aparelhos' => count($g['tokens']), 'entregues' => $ok, 'criado_em' => $agora->format('Y-m-d H:i:s')]);
        $log[] = "lembrete: $titulo · $ok de " . count($g['tokens']);
    }
    return $log;
}

/** Agenda de avisos de um evento, para o admin: [[momento, quando, situação]]. */
function ev_agenda_avisos(array $e): array {
    $feitos = [];
    foreach (linhas('SELECT i.momento, a.situacao, a.motivo, a.criado_em, a.entregues FROM eventos_avisos_itens i JOIN eventos_avisos a ON a.id = i.aviso_id WHERE i.evento_id = ?', [(int)$e['id']]) as $l)
        $feitos[$l['momento']] = $l;
    $r = [];
    $agora = new DateTimeImmutable();
    foreach (ev_momentos($e) as $m => [$quando, $prazo]) {
        if ($m === 'lembrete') continue;
        $f = $feitos[$m] ?? null;
        $sit = $f ? ($f['situacao'] === 'enviado' ? '✅ enviado (' . (int)$f['entregues'] . ')' : '⏭️ pulado: ' . $f['motivo'])
            : ($agora > $prazo ? '— passou da hora' : '🕒 agendado');
        $r[] = [EV_MOMENTOS[$m] ?? $m, $quando, $sit];
    }
    foreach ($feitos as $m => $f) if ($m[0] === 'r')
        $r[] = ['Resumo do fim de semana', new DateTimeImmutable($f['criado_em']), $f['situacao'] === 'enviado' ? '✅ enviado (' . (int)$f['entregues'] . ')' : '⏭️ pulado: ' . $f['motivo']];
    return $r;
}

/** Teste: o aviso "no dia" do evento, só nos aparelhos da conta do admin (pelo e-mail). Devolve quantos receberam. */
function ev_aviso_teste(array $e, array $admin): int {
    $u = valor('SELECT id FROM usuarios WHERE email = ?', [mb_strtolower((string)$admin['email'])]);
    if (!$u) return 0;
    $agora = new DateTimeImmutable();
    $m = isset(ev_momentos($e)['dia']) ? 'dia' : 'vespera';
    $dia = new DateTimeImmutable($e['data_inicio']);
    [$titulo, $texto] = ev_texto_um($e, $m, $m === 'vespera' ? $dia->modify('-1 day') : $dia);
    $n = avisar_usuario((int)$u, ev_curto($titulo . ' (teste)', 70), $texto, ev_dados_toque([['evento' => $e]], $e['cidade']));
    inserir('eventos_avisos', ['cidade' => $e['cidade'], 'tipo' => 'teste', 'titulo' => mb_substr($titulo, 0, 80), 'texto' => $texto,
        'aparelhos' => $n, 'entregues' => $n, 'criado_em' => $agora->format('Y-m-d H:i:s')]);
    return $n;
}

/** Últimos avisos de eventos (para o admin). */
function ev_avisos_ultimos(int $n = 15): array {
    return eventos_avisos_prontos() ? linhas('SELECT * FROM eventos_avisos ORDER BY id DESC LIMIT ' . max(1, $n)) : [];
}
