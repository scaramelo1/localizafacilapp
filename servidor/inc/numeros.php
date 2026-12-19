<?php
// Números das fichas (passo 20): visualizações com origem e pessoas diferentes por dia, aparições em listas e toques
// em WhatsApp/ligar/mapa. Vale para TODAS as fichas (com ou sem plano): é o dado da abordagem comercial.
// Tabelas: contatos (mudança 002/017), vistas e aparicoes (mudança 017).
declare(strict_types=1);

/** De onde a pessoa abriu a ficha (o app manda ?origem=; o site manda 'web'). */
const ORIGENS = [
    'busca' => 'Busca', 'categoria' => 'Categoria', 'perto' => 'Perto de você', 'destaque' => 'Destaque da tela inicial',
    'inicio' => 'Recomendados da tela inicial', 'favoritos' => 'Favoritos', 'link' => 'Link ou aviso',
    // site (passo 38, 14/11): de onde a pessoa chegou ao site; antes de 14/11 tudo do site era 'web'
    'google' => 'Site: veio do Google', 'buscadores' => 'Site: outro buscador (Bing...)', 'redes' => 'Site: redes sociais e WhatsApp',
    'acha_facil' => 'Site: veio do Acha Fácil',   // 21/11: aviso "agora é Localiza Fácil" do site antigo (achafacilapp.com.br)
    'outros_sites' => 'Site: link de outro site', 'direto' => 'Site: endereço digitado ou favorito',
    // 12/12 (passo 100): links marcados com ?origem= (adesivo, vídeos, link que o comércio espalha); ver origem_campanha()
    'qr' => 'Site: adesivo com QR code', 'comercio' => 'Site: link que o comércio compartilhou', 'video' => 'Site: vídeo',
    'video1' => 'Site: vídeo 1', 'video2' => 'Site: vídeo 2', 'video3' => 'Site: vídeo 3', 'video4' => 'Site: vídeo 4',
    'video5' => 'Site: vídeo 5', 'video6' => 'Site: vídeo 6', 'anuncio' => 'Site: anúncio pago',
    'web' => 'Site (sem origem, antes de 14/11)',
    'app' => 'App (versão antiga, sem origem)',
];
/** Origens que são do site (para somar "Site" e separar do app). */
/** 12/12 (passo 100): origens que só chegam pelo ?origem= do link (marcadas por nós, valem mais que o Referer). */
const ORIGENS_CAMPANHA = ['qr', 'comercio', 'video', 'video1', 'video2', 'video3', 'video4', 'video5', 'video6', 'anuncio'];
const ORIGENS_SITE = ['google', 'acha_facil', 'buscadores', 'redes', 'outros_sites', 'direto', 'web', ...ORIGENS_CAMPANHA];
/** Tipos de página por onde se entra no site. */
const PAGINAS_ENTRADA = ['inicio' => 'Página inicial', 'cidade' => 'Cidade', 'lista' => 'Área ou tipo', 'ficha' => 'Ficha de comércio',
    'eventos' => 'Agenda de eventos', 'evento' => 'Evento', 'busca' => 'Busca', 'outra' => 'Outra página'];
/** Onde a ficha foi mostrada numa lista. */
const ONDE_APARICAO = ['inicio' => 'Tela inicial', 'categoria' => 'Categoria', 'busca' => 'Busca', 'perto' => 'Perto de você',
    // 25/11 (pedido do usuário): o site também conta quando a ficha aparece numa lista (antes só o app contava)
    'site_cidade' => 'Site: página da cidade', 'site_lista' => 'Site: área ou tipo', 'site_busca' => 'Site: busca',
    'site_ficha' => 'Site: outras opções na ficha'];
/** Lugares do site onde a ficha aparece (o resto de ONDE_APARICAO é do app). */
const ONDE_APARICAO_SITE = ['site_cidade', 'site_lista', 'site_busca', 'site_ficha'];
const TIPOS_CONTATO = ['whatsapp' => 'WhatsApp', 'ligar' => 'Ligar', 'mapa' => 'Mapa', 'instagram' => 'Instagram', 'site' => 'Site', 'email' => 'E-mail', 'ifood' => 'iFood', 'food99' => '99Food', 'facebook' => 'Facebook',
    'compartilhar' => 'Compartilhar no WhatsApp'];   // 19/11 (mudança 032): compartilhar não entra no total de contatos
/** Numa lista longa (área com 700 comércios) só contam as primeiras posições, que a pessoa de fato vê. */
const APARICAO_MAX = 40;

function origem_valida(?string $o, string $padrao = 'app'): string {
    return $o !== null && isset(ORIGENS[$o]) ? $o : $padrao;
}

/** Robôs de busca, prévias de link e ferramentas não contam. */
// Faixas da Microsoft/Azure (AS8075), de onde vêm os robôs que conferem links de e-mail (24/11).
const IPS_MICROSOFT = ['4.0.0.0/8', '13.64.0.0/11', '13.96.0.0/13', '13.104.0.0/14', '20.0.0.0/8', '40.64.0.0/10', '51.104.0.0/15',
    '52.96.0.0/12', '52.112.0.0/14', '52.120.0.0/14', '52.136.0.0/13', '52.145.0.0/16', '52.146.0.0/15', '52.148.0.0/14', '52.152.0.0/13',
    '52.160.0.0/11', '65.52.0.0/14', '70.37.0.0/17', '72.152.0.0/14', '74.234.0.0/15', '74.240.0.0/14', '98.64.0.0/14', '104.40.0.0/13',
    '104.208.0.0/13', '108.140.0.0/14', '131.253.0.0/16', '134.170.0.0/16', '135.220.0.0/14', '135.224.0.0/12', '137.116.0.0/15',
    '137.135.0.0/16', '138.91.0.0/16', '157.54.0.0/15', '157.56.0.0/14', '168.61.0.0/16', '168.62.0.0/15', '172.160.0.0/11',
    '191.232.0.0/13'];
function ip_da_microsoft(string $ip): bool {
    $n = ip2long($ip);
    if ($n === false) return false;
    foreach (IPS_MICROSOFT as $faixa) {
        [$base, $bits] = explode('/', $faixa);
        $mascara = -1 << (32 - (int)$bits);
        if (($n & $mascara) === (ip2long($base) & $mascara)) return true;
    }
    return false;
}
function e_robo(): bool { return e_robo_motivo() !== null; }
/** Por que é robô (null = gente). 'disfarcado' = navegador de verdade rodando o JavaScript (contado em robos_barrados). */
function e_robo_motivo(): ?string {
    static $r = [];
    $chave = ip() . '|' . ($_SERVER['HTTP_USER_AGENT'] ?? '');
    if (!array_key_exists($chave, $r)) $r[$chave] = e_robo_calcular();
    return $r[$chave];
}
function e_robo_calcular(): ?string {
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    // 22/11 (passo 46): o próprio servidor (testes feitos daqui, mesmo fingindo ser celular) nunca conta
    if (in_array(ip(), ['127.0.0.1', '::1', (string)($_SERVER['SERVER_ADDR'] ?? '-')], true)) return 'servidor';
    if ($ua === '' || preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit|whatsapp\/|curl|wget|python|httpclient|headless|lighthouse|'
        . 'mediapartners|adsbot|googleother|google-|playstore-google|privacy preserving prefetch|indexer|meta-externalagent/i', $ua)) return 'nome';
    // 22/11: robô de anúncios/varredura em servidores (OVH) com Chrome 102 de 2022 no Windows, que roda o JavaScript e
    // manda a entrada de outro IP. Navegador de verdade se atualiza sozinho: Chrome/Edge abaixo do 140 = robô (22/11: subiu de 120 para 140 por
    // causa de um robô com Chrome 131 num servidor da Hetzner; as pessoas de verdade chegam com 155 a 158).
    if (preg_match('/(?:Chrome|Edg)\/(\d+)\./', $ua, $m) && (int)$m[1] < 140) return 'disfarcado';
    // 21/11: teste automático da Google Play (pre-launch report): o app de verdade (okhttp) rodando em celulares dos
    // servidores do Google; pesquisava, abria fichas e ligava avisos como se fosse gente
    if (stripos($ua, 'okhttp') !== false && preg_match('/^(108\.177\.|66\.249\.|74\.125\.|64\.233\.|209\.85\.|172\.217\.|142\.25[01]\.|216\.58\.|173\.194\.)/', ip())) return 'google-play';
    // 24/11: antivírus de e-mail da Microsoft (Outlook/Hotmail/Office 365, "Links Seguros") abre todos os links do e-mail em
    // segundos, com Chrome de verdade no Windows, de dentro do Azure (72.153., 135.232. ...). Gente não navega de lá.
    if (ip_da_microsoft(ip())) return 'microsoft';
    // 16/11: robô do AdSense que se passa por Chrome no Windows, vindo dos servidores do Google
    // (rate-limited-proxy-74-125-*.google.com), sem Referer. Contava como "entrou direto" e inflou o dia 15/11.
    if (empty($_SERVER['HTTP_REFERER']) && preg_match('/^(74\.125\.(20[89]|21\d)|66\.249\.(6[4-9]|[7-9]\d))\./', ip()) === 1) return 'adsense';
    // 19/12: robô com Chrome 156 de computador Linux, cada visita de um IP diferente (proxy residencial: EUA, Argentina,
    // Paquistão, Rússia... e alguns do Brasil), sem Referer, uma ficha só, sem baixar imagem nem CSS, de madrugada também.
    // Rodava o JavaScript: inflou 16, 18 e 19/12 (63 e 89 "chegadas", 783 e 1.254 aparições). Gente que procura comércio
    // na região não usa Chrome em Linux de computador (Android e Chromebook não entram aqui).
    if (preg_match('/X11; Linux (x86_64|i686)/', $ua) && !preg_match('/Android|CrOS/', $ua) && preg_match('/Chrome\//', $ua)) return 'disfarcado';
    // 19/12: o site é de cidades de SP e MG: IP de fora do Brasil não conta (o pré-carregamento do Chrome vem dos servidores
    // do Google nos EUA, mas quem abre a página é a pessoa: esse fica de fora da regra).
    if (!e_pre_carregamento()) {
        require_once __DIR__ . '/geo.php';
        $pais = geo_lugar(ip())['pais'];
        if ($pais !== null && $pais !== 'BR') return 'disfarcado';
    }
    return null;
}

/** 19/12: robôs que se passam por navegador e foram barrados, por dia (arquivo robos-barrados.json, guarda 60 dias). */
function robo_barrado_contar(): void {
    $arq = config()['dados_dir'] . '/robos-barrados.json';
    $f = @fopen($arq, 'c+');
    if (!$f) return;
    if (flock($f, LOCK_EX)) {
        $j = json_decode((string)stream_get_contents($f), true) ?: [];
        $j[hoje()] = ($j[hoje()] ?? 0) + 1;
        $j = array_filter($j, fn($d) => $d >= date('Y-m-d', strtotime('-60 days')), ARRAY_FILTER_USE_KEY);
        ftruncate($f, 0); rewind($f); fwrite($f, json_encode($j));
        flock($f, LOCK_UN);
    }
    fclose($f);
}
function robos_barrados(): array {
    $j = json_decode((string)@file_get_contents(config()['dados_dir'] . '/robos-barrados.json'), true);
    return is_array($j) ? $j : [];
}

// ---------- a equipe não entra nos números (21/11, passo 31, pedido do usuário) ----------
// Admin reconhecido por: sessão do /admin aberta, conta de admin no app ou no site, cookie lf_equipe (posto no navegador
// em toda página do /admin, vale 1 ano, mesmo depois de sair) ou IP que abriu o /admin nas últimas 3 horas
// (pega o celular no mesmo Wi-Fi e a aba anônima; o IP do app não é guardado porque a rede do celular é dividida).

const EQUIPE_IP_HORAS = 3;
function equipe_sinal(): string { return substr(hash_hmac('sha256', 'equipe-localiza', sal_visitas()), 0, 32); }
function equipe_ips(): array {
    $arq = config()['dados_dir'] . '/equipe-ips.json';
    $ips = is_file($arq) ? json_decode((string)@file_get_contents($arq), true) : [];
    return is_array($ips) ? $ips : [];
}
/** Chamada nas páginas do /admin (exigir_admin): marca este navegador e este IP como da equipe. */
function marcar_equipe(): void {
    if (!headers_sent() && !hash_equals(equipe_sinal(), (string)($_COOKIE['lf_equipe'] ?? '')))
        setcookie('lf_equipe', equipe_sinal(), ['expires' => time() + 365 * 86400, 'path' => '/', 'samesite' => 'Lax',
            'secure' => !empty(config()['https']), 'httponly' => true]);
    $agora = time();
    $ips = equipe_ips();
    if (($ips[ip()] ?? 0) > $agora - 300) return;   // grava no máximo a cada 5 min
    $ips[ip()] = $agora;
    $ips = array_filter($ips, fn($t) => $t > $agora - EQUIPE_IP_HORAS * 3600);
    @file_put_contents(config()['dados_dir'] . '/equipe-ips.json', json_encode($ips), LOCK_EX);
}
function da_equipe(): bool {
    static $r = null;
    if ($r !== null) return $r;
    if (hash_equals(equipe_sinal(), (string)($_COOKIE['lf_equipe'] ?? ''))) return $r = true;
    if ((equipe_ips()[ip()] ?? 0) > time() - EQUIPE_IP_HORAS * 3600) return $r = true;
    try {
        require_once __DIR__ . '/avisos.php';
        if (function_exists('usuario_app') && admin_do_usuario(usuario_app())) return $r = true;
        if (!empty($_COOKIE['LOCALIZAFACIL']) && !headers_sent()) {
            iniciar_sessao();
            if (!empty($_SESSION['admin_id'])) return $r = true;
        }
        if (!empty($_COOKIE['af_logado'])) {
            require_once __DIR__ . '/conta-web.php';
            if (admin_do_usuario(usuario_web())) return $r = true;
        }
    } catch (Throwable $e) {
        error_log('localiza-facil da_equipe: ' . $e->getMessage());
    }
    return $r = false;
}
/** Robô ou alguém da equipe: não conta em entradas, visualizações, toques, aparições nem buscas. */
function nao_contar(): bool { return e_robo() || da_equipe(); }

// ---------- de onde a pessoa chegou ao site (passo 38) ----------

/** Origem pelo endereço de onde veio (Referer). null = veio do próprio site ou sem Referer. */
function origem_do_referer(?string $ref = null): ?string {
    $ref ??= (string)($_SERVER['HTTP_REFERER'] ?? '');
    if ($ref === '') return null;
    $host = strtolower((string)parse_url($ref, PHP_URL_HOST));
    if ($host === '') return null;
    $proprio = strtolower((string)preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
    if ($host === $proprio || preg_match('/(^|\.)(localizafacilapp\.com\.br|fsadesigners\.com\.br)$/', $host)) return null;
    // 21/11 (passo 37): voltar do login com o Google (accounts.google.com) é a mesma visita, não uma chegada nova pelo Google
    if (preg_match('/^accounts\.google\.|^accounts\.youtube\.com$/', $host)) return null;
    if (preg_match('/(^|\.)achafacilapp\.com\.br$/', $host)) return 'acha_facil';   // 21/11 (antes contava em outros_sites)
    // o app do Google no Android manda android-app://com.google.android.googlequicksearchbox
    if (preg_match('/(^|\.)google\.|googlequicksearchbox|^com\.google\./', $host)) return 'google';
    if (preg_match('/(^|\.)(bing|yahoo|duckduckgo|yandex|ecosia|baidu|qwant)\.|search\.brave\.com$|(^|\.)msn\.com$/', $host)) return 'buscadores';
    if (preg_match('/(^|\.)(facebook|fb|instagram|whatsapp|wa|t|twitter|x|tiktok|linkedin|youtube|pinterest|kwai|threads|telegram|messenger)\.(com|me|net|co|org)$|^com\.(instagram|facebook|whatsapp|zhiliaoapp|twitter|linkedin|google\.android\.youtube)/', $host)) return 'redes';
    return 'outros_sites';
}

/**
 * Chamada no começo de cada página pública (antes de qualquer saída). Se a pessoa acabou de CHEGAR ao site,
 * guarda a origem num cookie de 30 min (renovado a cada página) e conta 1 entrada no fim, se a página existir (200).
 * Devolve a origem da visita atual: a do Referer de fora, a do cookie ou 'direto'.
 */
/**
 * Pré-carregamento do Chrome (passo 55): o Chrome baixa a página antes do clique, quando o site aparece bem colocado no
 * Google. Vem com o cabeçalho Sec-Purpose/Purpose "prefetch" ou pelo servidor do Google *.fetch.tunnel.googlezip.net
 * (endereços 162.120., 193.186. e 72.14.; o nome só é conferido nesses, para não atrasar ninguém).
 */
function e_pre_carregamento(?string $ip = null, ?string $proposito = null): bool {
    $proposito ??= (string)($_SERVER['HTTP_SEC_PURPOSE'] ?? $_SERVER['HTTP_PURPOSE'] ?? $_SERVER['HTTP_X_PURPOSE'] ?? '');
    if (stripos($proposito, 'prefetch') !== false || stripos($proposito, 'preview') !== false) return true;
    $ip ??= (string)($_SERVER['REMOTE_ADDR'] ?? '');
    if (!preg_match('/^(162\.120\.|193\.186\.|72\.14\.)/', $ip)) return false;
    static $nomes = [];
    return $nomes[$ip] ??= str_ends_with((string)@gethostbyaddr($ip), '.googlezip.net');
}

/** A mudança 027 (marca de pré-carregamento) já foi aplicada? */
function pre_carregamento_pronto(): bool {
    static $ok = null;
    try { return $ok ??= (bool)valor("SELECT 1 FROM migracoes WHERE nome = '027-entradas-pre-carregamento.sql'"); } catch (PDOException) { return $ok = false; }
}

/** 12/12 (passo 100): ?origem=qr / video1 / comercio... no endereço (link que nós marcamos). null = sem marca válida. */
function origem_campanha(): ?string {
    $o = strtolower(trim((string)($_GET['origem'] ?? '')));
    return in_array($o, ORIGENS_CAMPANHA, true) ? $o : null;
}
function registrar_entrada_site(string $pagina, ?string $cidade = null): string {
    static $origem = null;
    if ($origem !== null) return $origem;
    // o vídeo no Instagram chega com Referer do Instagram ('redes'): a marca do link diz qual vídeo foi, então ela vale mais
    $de_fora = origem_campanha() ?? origem_do_referer();
    $cookie = (string)($_COOKIE['af_origem'] ?? '');
    $cookie = isset(ORIGENS[$cookie]) && in_array($cookie, ORIGENS_SITE, true) ? $cookie : '';
    $origem = $de_fora ?? ($cookie ?: 'direto');
    if (nao_contar()) {
        // 19/12: robô disfarçado de navegador chegando (1ª página dele): anota para o admin ver que o filtro está agindo
        if (e_robo_motivo() === 'disfarcado' && ($de_fora !== null ? $de_fora !== $cookie : $cookie === '') && http_response_code() === 200) robo_barrado_contar();
        return $origem;
    }
    if ($cidade !== null && $cidade !== '') entrada_dar_cidade($cidade);
    // entrada nova = veio de fora (e não é recarga da mesma entrada) ou chegou sem Referer e sem cookie
    $entrada = $de_fora !== null ? $de_fora !== $cookie : $cookie === '';
    if (!headers_sent()) setcookie('af_origem', $origem, ['expires' => time() + 1800, 'path' => '/', 'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true]);
    if ($entrada) {
        // 21/11 (passo 31): a entrada só conta quando a página abre num navegador de verdade. A página leva um <script>
        // (posto antes de </body>) que chama api/entrada.php; robôs que só baixam o HTML (a maioria dos "direto") não contam.
        // Pré-carregamento do Chrome: o script só roda quando a pessoa abre a página (fica gravado com pre = 2).
        $d = ['origem' => $origem, 'caminho' => mb_substr(rawurldecode((string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH)), 0, 190),
            'pagina' => $pagina, 'cidade' => $cidade, 'pre' => e_pre_carregamento() ? 1 : 0, 't' => time()];
        $d['sinal'] = entrada_sinal($d);
        ob_start(function (string $html) use ($d): string {
            if (http_response_code() !== 200 || ($p = strripos($html, '</body>')) === false) return $html;   // 404 e redirecionamento não contam
            $js = '<script>(function(){var d=' . json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG)
                . ';function contar(){try{fetch(' . json_encode(url('api/entrada.php')) . ',{method:"POST",keepalive:true,'
                . 'headers:{"Content-Type":"application/json"},body:JSON.stringify(d)});}catch(e){}}'
                . 'if(document.prerendering){document.addEventListener("prerenderingchange",contar,{once:true});}else{contar();}})();</script>';
            return substr_replace($html, $js, $p, 0);
        });
    }
    return $origem;
}

/** Assinatura dos dados da entrada (só o servidor sabe fazer): impede contar entrada inventada. */
function entrada_sinal(array $d): string {
    return substr(hash_hmac('sha256', implode('|', [$d['origem'], $d['caminho'], $d['pagina'], (string)$d['cidade'], (int)$d['pre'], (int)$d['t']]),
        sal_visitas()), 0, 24);
}
/** api/entrada.php: a página abriu no navegador; grava a entrada (sinal conferido antes, vale por 2 horas). */
function gravar_entrada(array $d): void {
    if (nao_contar()) return;
    $cid = $d['cidade'] !== null && $d['cidade'] !== '' ? (string)$d['cidade'] : null;
    try {
        q('INSERT INTO entradas (dia, origem, caminho, pagina, cidade, total) VALUES (CURDATE(), ?, ?, ?, ?, 1)
            ON DUPLICATE KEY UPDATE total = total + 1', [$d['origem'], $d['caminho'], $d['pagina'], $cid]);
    } catch (PDOException) {}   // mudança 022 ainda não aplicada: só não conta
    try {   // data e hora (mudança 023); pre = 2: pré-carregada pelo Chrome e aberta de verdade (027)
        if (entradas_lugar_prontas()) {   // 19/12 (mudança 051): lugar pelo IP e aparelho, para o mapa de Números
            require_once __DIR__ . '/geo.php';
            $g = geo_lugar(ip());
            q('INSERT INTO entradas_hora (quando, origem, caminho, pagina, cidade, pre, pais, uf, cidade_ip, lat, lon, aparelho) VALUES (NOW(), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$d['origem'], $d['caminho'], $d['pagina'], $cid, $d['pre'] ? 2 : 0, $g['pais'], $g['uf'], $g['cidade'], $g['lat'], $g['lon'],
                 geo_aparelho((string)($_SERVER['HTTP_USER_AGENT'] ?? ''))]);
        } elseif (pre_carregamento_pronto()) q('INSERT INTO entradas_hora (quando, origem, caminho, pagina, cidade, pre) VALUES (NOW(), ?, ?, ?, ?, ?)',
            [$d['origem'], $d['caminho'], $d['pagina'], $cid, $d['pre'] ? 2 : 0]);
        else q('INSERT INTO entradas_hora (quando, origem, caminho, pagina, cidade) VALUES (NOW(), ?, ?, ?, ?)',
            [$d['origem'], $d['caminho'], $d['pagina'], $cid]);
        // 12/12 (passo 100): entrou sem cidade (página inicial, planos...): guarda qual entrada foi, e a 1ª página de cidade
        // ou ficha que a pessoa abrir dá a cidade a ela (entrada_dar_cidade). Só em entradas_hora; a tabela entradas fica igual.
        if ($cid === null && ($id = (int)db()->lastInsertId()) > 0 && !headers_sent())
            setcookie('lf_sc', $id . '.' . entrada_sc_sinal($id), ['expires' => time() + 1800, 'path' => '/', 'samesite' => 'Lax',
                'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true]);
    } catch (PDOException) {}
}
function entrada_sc_sinal(int $id): string { return substr(hash_hmac('sha256', "sc|$id", sal_visitas()), 0, 16); }
/** A pessoa que entrou sem cidade abriu uma página de cidade ou ficha: a entrada dela (entradas_hora) ganha essa cidade. */
function entrada_dar_cidade(string $cidade): void {
    $c = (string)($_COOKIE['lf_sc'] ?? '');
    if ($c === '' || !preg_match('/^(\d{1,10})\.([0-9a-f]{16})$/', $c, $m) || !hash_equals(entrada_sc_sinal((int)$m[1]), $m[2])) return;
    try {
        q('UPDATE entradas_hora SET cidade = ? WHERE id = ? AND cidade IS NULL AND quando >= NOW() - INTERVAL 2 HOUR', [$cidade, (int)$m[1]]);
    } catch (PDOException) {}
    if (!headers_sent()) setcookie('lf_sc', '', ['expires' => time() - 3600, 'path' => '/', 'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true]);
    unset($_COOKIE['lf_sc']);
}

/** A mudança 051 (lugar e aparelho das chegadas, 19/12) já foi aplicada? */
function entradas_lugar_prontas(): bool {
    static $ok = null;
    try { return $ok ??= (bool)valor("SELECT 1 FROM migracoes WHERE nome = '051-entradas-lugar.sql'"); } catch (PDOException) { return $ok = false; }
}

/** A mudança 022 (entradas no site) já foi aplicada? */
function entradas_prontas(): bool {
    static $ok = null;
    try { return $ok ??= (bool)valor("SELECT 1 FROM migracoes WHERE nome = '022-entradas-site.sql'"); } catch (PDOException) { return $ok = false; }
}

/** Sal do embaralhamento: 'sal_visitas' no config ou, se não houver, derivado da senha do banco (nunca sai do servidor). */
function sal_visitas(): string {
    $c = config();
    return (string)($c['sal_visitas'] ?? hash('sha256', 'localiza-facil-visitas|' . ($c['db_senha'] ?? '')));
}

/**
 * Quem está vendo, embaralhado (16 bytes). O app manda um código aleatório criado no celular (cabeçalho X-Visitante),
 * sem ligação com a conta; sem ele (app antigo, site) usa IP + navegador do dia. O código em si nunca é guardado.
 */
function visitante(): string {
    $cod = (string)($_SERVER['HTTP_X_VISITANTE'] ?? '');
    $base = preg_match('/^[A-Za-z0-9-]{16,64}$/', $cod) ? "app:$cod" : 'ip:' . ip() . '|' . ($_SERVER['HTTP_USER_AGENT'] ?? '') . '|' . hoje();
    return substr(hash_hmac('sha256', $base, sal_visitas(), true), 0, 16);
}

/**
 * Ficha aberta. Conta 1 visualização, e 1 pessoa se for a 1ª vez dela no dia; quem reabre em menos de 30 min não conta de novo.
 */
function contar_visita(int $profissional_id, string $origem): void {
    if (nao_contar()) return;
    try { contar_visita_017($profissional_id, $origem); }
    catch (PDOException $e) { contar_sem_017($profissional_id, 'perfil', $e); }   // contar nunca derruba a resposta
}
function contar_visita_017(int $profissional_id, string $origem): void {
    $n = q('INSERT INTO vistas (profissional_id, dia, visitante, ultima) VALUES (?, CURDATE(), ?, NOW())
        ON DUPLICATE KEY UPDATE ultima = IF(ultima < NOW() - INTERVAL 30 MINUTE, NOW(), ultima)',
        [$profissional_id, visitante()])->rowCount();   // 1 = 1ª vez hoje, 2 = voltou depois de 30 min, 0 = repetida
    if ($n === 0) return;
    $pessoa = $n === 1 ? 1 : 0;
    q("INSERT INTO contatos (profissional_id, tipo, dia, origem, total, pessoas) VALUES (?, 'perfil', CURDATE(), ?, 1, ?)
        ON DUPLICATE KEY UPDATE total = total + 1, pessoas = pessoas + ?", [$profissional_id, origem_valida($origem), $pessoa, $pessoa]);
    contar_hora($profissional_id, 'perfil', origem_valida($origem), $pessoa);
    // de vez em quando apaga o que não serve mais (só o dia de hoje importa para separar as pessoas)
    if (random_int(1, 300) === 1) q('DELETE FROM vistas WHERE dia < CURDATE() - INTERVAL 1 DAY');
}

/** Toque em WhatsApp, ligar, Instagram, mapa ou site. */
function contar_contato(int $profissional_id, string $tipo, string $origem = 'app'): void {
    if (!isset(TIPOS_CONTATO[$tipo]) || nao_contar()) return;
    try {
        q('INSERT INTO contatos (profissional_id, tipo, dia, origem, total) VALUES (?, ?, CURDATE(), ?, 1) ON DUPLICATE KEY UPDATE total = total + 1',
            [$profissional_id, $tipo, in_array($origem, ORIGENS_SITE, true) ? $origem : 'app']);
        contar_hora($profissional_id, $tipo, in_array($origem, ORIGENS_SITE, true) ? $origem : 'app');
    } catch (PDOException $e) { contar_sem_017($profissional_id, $tipo, $e); }
}

/** 19/11 (passo 112, mudança 034): a hora de cada visualização e toque, para a tabela "Por hora" do relatório do dia. */
function contatos_hora_prontos(): bool {
    static $ok = null;
    if ($ok === null) {
        try { $ok = (bool)valor("SELECT 1 FROM migracoes WHERE nome = '034-contatos-hora.sql'"); }
        catch (PDOException) { $ok = false; }
    }
    return $ok;
}
function contar_hora(int $profissional_id, string $tipo, string $origem, int $pessoa = 0): void {
    if (!contatos_hora_prontos()) return;
    try {
        q('INSERT INTO contatos_hora (profissional_id, tipo, origem, pessoa) VALUES (?, ?, ?, ?)', [$profissional_id, $tipo, $origem, $pessoa]);
    } catch (PDOException $e) { error_log('Localiza Fácil contatos_hora: ' . $e->getMessage()); }
}

/** Banco ainda sem a mudança 017 (ou falha qualquer): conta do jeito antigo, sem origem nem pessoas, e anota no log. */
function contar_sem_017(int $profissional_id, string $tipo, Throwable $e): void {
    error_log('Localiza Fácil números: ' . $e->getMessage());
    try {
        q('INSERT INTO contatos (profissional_id, tipo, dia, total) VALUES (?,?,CURDATE(),1) ON DUPLICATE KEY UPDATE total = total + 1', [$profissional_id, $tipo]);
    } catch (PDOException) {}
}

/** Fichas mostradas numa lista (resumos com 'id'): uma gravação só para a lista toda. */
function contar_aparicoes(array $lista, string $onde): void {
    if (!isset(ONDE_APARICAO[$onde]) || nao_contar()) return;
    $ids = array_values(array_unique(array_map(fn($p) => (int)$p['id'], array_slice($lista, 0, APARICAO_MAX))));
    if (!$ids) return;
    $params = [];
    foreach ($ids as $id) array_push($params, $id, $onde);
    try {
        q('INSERT INTO aparicoes (profissional_id, dia, onde, total) VALUES ' . implode(',', array_fill(0, count($ids), '(?, CURDATE(), ?, 1)'))
            . ' ON DUPLICATE KEY UPDATE total = total + 1', $params);
    } catch (PDOException $e) { error_log('Localiza Fácil aparições: ' . $e->getMessage()); }
}

/**
 * Aparições no site (25/11): a lista vai na página como marca escondida (onde + ids + sinal). O script do rodapé
 * (pagina_fim) junta as marcas e manda para api/aparicao.php quando a página abre num navegador de verdade, então conta
 * mesmo com a página vinda do cache e robôs que só baixam o HTML ficam de fora. O sinal impede inventar ids.
 */
function aparicao_sinal(string $onde, string $ids): string {
    return substr(hash_hmac('sha256', "aparicao|$onde|$ids", sal_visitas()), 0, 20);
}
function aparicao_marca(array $lista, string $onde): string {
    if (!in_array($onde, ONDE_APARICAO_SITE, true)) return '';
    $ids = implode('.', array_values(array_unique(array_map(fn($p) => (int)$p['id'], array_slice($lista, 0, APARICAO_MAX)))));
    if ($ids === '') return '';
    return '<i hidden data-ap="' . $onde . '|' . $ids . '|' . aparicao_sinal($onde, $ids) . '"></i>';
}
/** api/aparicao.php: confere cada marca e grava (uma lista por lugar; ids repetidos entre listas contam uma vez por lugar). */
function gravar_aparicoes_site(array $marcas): void {
    if (nao_contar()) return;
    $por_onde = [];
    foreach (array_slice($marcas, 0, 12) as $m) {
        [$onde, $ids, $sinal] = array_pad(explode('|', (string)$m, 3), 3, '');
        if (!in_array($onde, ONDE_APARICAO_SITE, true) || !preg_match('/^\d+(\.\d+)*$/', $ids)
            || !hash_equals(aparicao_sinal($onde, $ids), $sinal)) continue;
        foreach (explode('.', $ids) as $id) $por_onde[$onde][(int)$id] = ['id' => (int)$id];
    }
    foreach ($por_onde as $onde => $lista) contar_aparicoes(array_values($lista), $onde);
}

// ---------- leitura (admin, relatório e painel do dono) ----------

/** A mudança 017 já foi aplicada? (antes disso as páginas de números não abrem e o painel esconde os números) */
function numeros_prontos(): bool {
    static $ok = null;
    try { return $ok ??= (bool)valor("SELECT 1 FROM migracoes WHERE nome = '017-visualizacoes.sql'"); } catch (PDOException) { return $ok = false; }
}
function exigir_numeros_prontos(): void {
    if (numeros_prontos()) return;
    http_response_code(503);
    exit('Os números ainda não estão ligados: falta aplicar a mudança 017 (bash servidor/instalar.sh, como root).');
}

/** Data inicial de um período de N dias que termina hoje. */
function desde_dias(int $dias): string { return date('Y-m-d', strtotime('-' . max(0, $dias - 1) . ' days')); }

/** Números de uma ficha entre $desde e $ate (inclusive). */
function numeros_ficha(int $id, string $desde, ?string $ate = null): array {
    $ate ??= hoje();
    $r = ['aparicoes' => 0, 'visualizacoes' => 0, 'pessoas' => 0, 'contatos' => 0,
          'por_tipo' => array_fill_keys(array_keys(TIPOS_CONTATO), 0), 'origens' => [], 'onde' => [], 'por_dia' => []];
    foreach (linhas('SELECT tipo, origem, dia, total, pessoas FROM contatos WHERE profissional_id = ? AND dia BETWEEN ? AND ?', [$id, $desde, $ate]) as $l) {
        $dia = &$r['por_dia'][$l['dia']];
        $dia ??= ['aparicoes' => 0, 'visualizacoes' => 0, 'pessoas' => 0, 'contatos' => 0];
        if ($l['tipo'] === 'perfil') {
            $r['visualizacoes'] += (int)$l['total'];
            $r['pessoas'] += (int)$l['pessoas'];
            $r['origens'][$l['origem']] = ($r['origens'][$l['origem']] ?? 0) + (int)$l['total'];
            $dia['visualizacoes'] += (int)$l['total'];
            $dia['pessoas'] += (int)$l['pessoas'];
        } else {
            if ($l['tipo'] !== 'compartilhar') $r['contatos'] += (int)$l['total'];
            $r['por_tipo'][$l['tipo']] = ($r['por_tipo'][$l['tipo']] ?? 0) + (int)$l['total'];
            if ($l['tipo'] !== 'compartilhar') $dia['contatos'] += (int)$l['total'];
        }
        unset($dia);
    }
    foreach (linhas('SELECT onde, dia, total FROM aparicoes WHERE profissional_id = ? AND dia BETWEEN ? AND ?', [$id, $desde, $ate]) as $l) {
        $r['aparicoes'] += (int)$l['total'];
        $r['onde'][$l['onde']] = ($r['onde'][$l['onde']] ?? 0) + (int)$l['total'];
        $r['por_dia'][$l['dia']]['aparicoes'] = ($r['por_dia'][$l['dia']]['aparicoes'] ?? 0) + (int)$l['total'];
    }
    arsort($r['origens']);
    arsort($r['onde']);
    // todos os dias do período, mesmo os sem nada
    $dias = [];
    for ($d = $desde; $d <= $ate; $d = date('Y-m-d', strtotime("$d +1 day")))
        $dias[$d] = ($r['por_dia'][$d] ?? []) + ['aparicoes' => 0, 'visualizacoes' => 0, 'pessoas' => 0, 'contatos' => 0];
    $r['por_dia'] = $dias;
    return $r;
}

/**
 * Posição da ficha em visualizações entre os comércios do mesmo tipo (ou da mesma área, se o tipo tiver menos de 3)
 * na mesma cidade, no período. null quando a ficha não teve visualização.
 */
function posicao_ficha(array $p, string $desde, string $ate): ?array {
    $vis = (int)valor("SELECT COALESCE(SUM(total), 0) FROM contatos WHERE profissional_id = ? AND tipo = 'perfil' AND dia BETWEEN ? AND ?", [$p['id'], $desde, $ate]);
    if ($vis === 0) return null;
    $grupo_sql = 'p.tipo = ?'; $grupo_val = $p['tipo']; $grupo_nome = $p['tipo'];
    $tam = $p['tipo'] ? (int)valor("SELECT COUNT(*) FROM profissionais p WHERE p.status = 'ativo' AND p.cidade = ? AND p.tipo = ?", [$p['cidade'], $p['tipo']]) : 0;
    if ($tam < 3) {
        $grupo_sql = 'p.categoria_id = ?'; $grupo_val = $p['categoria_id']; $grupo_nome = $p['categoria'] ?? 'área';
        $tam = (int)valor("SELECT COUNT(*) FROM profissionais p WHERE p.status = 'ativo' AND p.cidade = ? AND p.categoria_id = ?", [$p['cidade'], $p['categoria_id']]);
    }
    $acima = (int)valor("SELECT COUNT(*) FROM (SELECT k.profissional_id FROM contatos k JOIN profissionais p ON p.id = k.profissional_id
        WHERE k.tipo = 'perfil' AND k.dia BETWEEN ? AND ? AND p.status = 'ativo' AND p.cidade = ? AND $grupo_sql
        GROUP BY k.profissional_id HAVING SUM(k.total) > ?) t", [$desde, $ate, $p['cidade'], $grupo_val, $vis]);
    return ['posicao' => $acima + 1, 'de' => $tam, 'grupo' => $grupo_nome];
}

/** "1.234" */
function num(int|float $n): string { return number_format((float)$n, 0, ',', '.'); }
/** 12,5% (ou — sem base) */
function pct(int $parte, int $total): string { return $total > 0 ? number_format(100 * $parte / $total, 1, ',', '.') . '%' : '—'; }

// ---------- pedidos de informação (passo 59) ----------
// Botões nas fichas incompletas: "Quero saber o horário", "Quero ver fotos"... Cada pessoa conta 1 vez por dia, por tipo.
const TIPOS_PEDIDO_INFO = ['horario' => 'Horário', 'fotos' => 'Fotos', 'sobre' => 'O que faz ou vende', 'whatsapp' => 'WhatsApp', 'catalogo' => 'Cardápio / produtos'];   // catalogo: 22/11 (passo 45)

/** A mudança 028 já foi aplicada? Antes disso os botões aparecem, mas o pedido não é guardado. */
function pedidos_info_prontos(): bool {
    static $ok = null;
    try { return $ok ??= (bool)valor("SELECT 1 FROM migracoes WHERE nome = '028-pedidos-info.sql'"); } catch (PDOException) { return $ok = false; }
}

/** A mudança 030 (quem pediu) já foi aplicada? Antes dela só a contagem é guardada. */
function pedidos_info_pessoas_prontos(): bool {
    static $ok = null;
    try { return $ok ??= (bool)valor("SELECT 1 FROM migracoes WHERE nome = '030-pedidos-info-pessoas.sql'"); } catch (PDOException) { return $ok = false; }
}

/**
 * Guarda o pedido. true = contou (1ª vez da pessoa hoje), false = repetido, robô ou banco sem a 028.
 * $usuario_id: conta de quem pediu (app ou site), ou null = anônimo (passo 68, com a 030).
 */
function pedir_info(int $profissional_id, string $tipo, string $origem, ?int $usuario_id = null): bool {
    if (!isset(TIPOS_PEDIDO_INFO[$tipo]) || e_robo() || !pedidos_info_prontos()) return false;
    try {
        $novo = q('INSERT IGNORE INTO pedidos_info_vistos (profissional_id, tipo, dia, visitante) VALUES (?, ?, CURDATE(), ?)',
            [$profissional_id, $tipo, visitante()])->rowCount() === 1;
        if (!$novo) return false;
        q('INSERT INTO pedidos_info (profissional_id, tipo, dia, origem, total) VALUES (?, ?, CURDATE(), ?, 1)
            ON DUPLICATE KEY UPDATE total = total + 1', [$profissional_id, $tipo, $origem === 'web' ? 'web' : 'app']);
        if (pedidos_info_pessoas_prontos()) q('INSERT INTO pedidos_info_pessoas (profissional_id, tipo, usuario_id, origem) VALUES (?, ?, ?, ?)',
            [$profissional_id, $tipo, $usuario_id, $origem === 'web' ? 'web' : 'app']);
        if (random_int(1, 300) === 1) q('DELETE FROM pedidos_info_vistos WHERE dia < CURDATE() - INTERVAL 1 DAY');
        return true;
    } catch (PDOException $e) {
        error_log('Localiza Fácil pedidos de info: ' . $e->getMessage());
        return false;
    }
}

/** ['horario' => 3, 'fotos' => 1, ...] de uma ficha no período (sem a 028: tudo zero). */
function pedidos_info_ficha(int $id, string $desde, ?string $ate = null): array {
    $r = array_fill_keys(array_keys(TIPOS_PEDIDO_INFO), 0);
    if (!pedidos_info_prontos()) return $r;
    foreach (linhas('SELECT tipo, SUM(total) AS t FROM pedidos_info WHERE profissional_id = ? AND dia BETWEEN ? AND ? GROUP BY tipo',
        [$id, $desde, $ate ?? hoje()]) as $l) $r[$l['tipo']] = (int)$l['t'];
    return $r;
}

/** "3 pessoas pediram o seu horário" (relatório para o comerciante e painel do dono). */
function pedido_info_frase(string $tipo, int $total): string {
    $o = ['horario' => 'o seu horário', 'fotos' => 'para ver fotos', 'sobre' => 'para saber o que você vende', 'whatsapp' => 'o seu WhatsApp',
        'catalogo' => 'para ver seus produtos e preços'][$tipo] ?? $tipo;
    return num($total) . ($total > 1 ? ' pessoas pediram ' : ' pessoa pediu ') . $o;
}

// ---------- pré-carregamento que a pessoa abriu de verdade (16/11) ----------
// O Chrome baixa a ficha antes do clique (pré-carregamento). Nessa hora a visita NÃO conta: a página leva um sinal
// (visita_adiada_js) que só roda quando a pessoa abre a página; aí api/visita.php conta a visita e marca a entrada
// como aberta (entradas_hora.pre = 2: pré-carregada e vista; 1 = só baixada; 0 = clique normal).

function visita_adiada_sinal(int $id, string $origem): string {
    return substr(hash_hmac('sha256', "$id|$origem|" . hoje(), sal_visitas()), 0, 24);
}
/** <script> que avisa o servidor quando a ficha pré-carregada é aberta de verdade (vazio se a visita já contou). */
function visita_adiada_js(int $id, string $caminho): string {
    $origem = $GLOBALS['visita_adiada'] ?? null;
    if ($origem === null) return '';
    $dados = json_encode(['id' => $id, 'origem' => $origem, 'sinal' => visita_adiada_sinal($id, $origem), 'caminho' => $caminho]);
    return '<script>(function(){var d=' . $dados . ';function contar(){try{fetch(' . json_encode(url('api/visita.php'))
        . ',{method:"POST",keepalive:true,headers:{"Content-Type":"application/json"},body:JSON.stringify(d)});}catch(e){}}'
        . 'if(document.prerendering){document.addEventListener("prerenderingchange",contar,{once:true});}else{contar();}})();</script>';
}
/** A pessoa abriu a ficha pré-carregada: conta a visita e marca a entrada mais recente desse endereço como vista. */
function contar_visita_adiada(int $id, string $origem, string $caminho): void {
    contar_visita($id, $origem);
    if (!pre_carregamento_pronto()) return;
    try {
        q('UPDATE entradas_hora SET pre = 2 WHERE pre = 1 AND caminho = ? AND quando >= NOW() - INTERVAL 1 DAY ORDER BY quando DESC LIMIT 1',
            [mb_substr($caminho, 0, 190)]);
    } catch (PDOException) {}
}

/**
 * 19/11 (passo 116): números de verdade dos últimos 30 dias para mostrar aos donos ("Seu negócio" na inicial e planos).
 * Guardados por 1 hora em <dados_dir>/cache/numeros-publicos.json. Pessoas = entradas no site sem o pré-carregamento do Chrome.
 */
function numeros_publicos(): array {
    $arq = config()['dados_dir'] . '/cache/numeros-publicos.json';
    if (is_file($arq) && filemtime($arq) > time() - 3600 && ($j = json_decode((string)file_get_contents($arq), true))) return $j;
    $n = ['pessoas' => 0, 'vistas' => 0, 'contatos' => 0];
    try {
        $entradas = (int)(valor('SELECT SUM(total) FROM entradas WHERE dia >= CURDATE() - INTERVAL 29 DAY') ?? 0);
        $pre = 0;
        try { $pre = (int)valor("SELECT COUNT(*) FROM entradas_hora WHERE quando >= CURDATE() - INTERVAL 29 DAY AND pre = 1"); } catch (PDOException) {}
        $n['pessoas'] = max(0, $entradas - $pre);
        $l = linha("SELECT SUM(IF(tipo = 'perfil', total, 0)) AS v, SUM(IF(tipo IN ('whatsapp','ligar','mapa','site','instagram'), total, 0)) AS c
            FROM contatos WHERE dia >= CURDATE() - INTERVAL 29 DAY");
        $n['vistas'] = (int)($l['v'] ?? 0);
        $n['contatos'] = (int)($l['c'] ?? 0);
    } catch (PDOException) {}
    @mkdir(dirname($arq), 0775, true);
    @file_put_contents($arq, json_encode($n));
    return $n;
}

/** Bloco com os números (só mostra quando já tem movimento). */
function numeros_publicos_html(): string {
    $n = numeros_publicos();
    if ($n['vistas'] < 100) return '';
    $f = fn(int $v) => number_format($v, 0, ',', '.');
    return '<div class="numeros-blocos" aria-label="Números do Localiza Fácil nos últimos 30 dias">'
        . ($n['pessoas'] ? '<div><strong>' . $f($n['pessoas']) . '</strong><span>visitas de pessoas ao site</span></div>' : '')
        . '<div><strong>' . $f($n['vistas']) . '</strong><span>páginas de comércio abertas</span></div>'
        . '<div><strong>' . $f($n['contatos']) . '</strong><span>toques em WhatsApp, ligar e "como chegar"</span></div>'
        . '</div><p class="discreto" style="margin-top:-6px">Números reais dos últimos 30 dias, no site e no app.</p>';
}
