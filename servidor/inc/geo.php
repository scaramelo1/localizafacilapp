<?php
// 19/12 (pedido do usuário: trazer a página de números do QMO): lugar de quem acessa, pelo IP, na base grátis DB-IP City Lite
// (a mesma do QMO, /var/www/qmo/dados/geo, atualizada lá por tarefas/atualizar-geo.sh; outro caminho: 'geo_mmdb' no config).
// Usado para: (1) não contar quem acessa de fora do Brasil (robô em proxy residencial, 18-19/12) e (2) o mapa de Números.
// O IP nunca é guardado, só o lugar. No 4G a cidade às vezes sai a da operadora; o estado costuma acertar.
// Leitor: maxmind-db/reader (Apache-2.0), copiado em inc/maxmind.

const GEO_UFS = ['acre' => 'AC', 'alagoas' => 'AL', 'amapa' => 'AP', 'amazonas' => 'AM', 'bahia' => 'BA', 'ceara' => 'CE',
    'distrito federal' => 'DF', 'federal district' => 'DF', 'espirito santo' => 'ES', 'goias' => 'GO', 'maranhao' => 'MA', 'mato grosso' => 'MT',
    'mato grosso do sul' => 'MS', 'minas gerais' => 'MG', 'para' => 'PA', 'paraiba' => 'PB', 'parana' => 'PR', 'pernambuco' => 'PE', 'piaui' => 'PI',
    'rio de janeiro' => 'RJ', 'rio grande do norte' => 'RN', 'rio grande do sul' => 'RS', 'rondonia' => 'RO', 'roraima' => 'RR',
    'santa catarina' => 'SC', 'sao paulo' => 'SP', 'sergipe' => 'SE', 'tocantins' => 'TO'];

function geo_arquivo(): string { return (string)(config()['geo_mmdb'] ?? '/var/www/qmo/dados/geo/dbip-city-lite.mmdb'); }

/** ['pais', 'uf', 'cidade', 'lat', 'lon'] (null quando não sabe: IP interno, base ausente). */
function geo_lugar(string $ip): array {
    static $cache = [];
    if (isset($cache[$ip])) return $cache[$ip];
    $nada = ['pais' => null, 'uf' => null, 'cidade' => null, 'lat' => null, 'lon' => null];
    $arq = geo_arquivo();
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) || !is_readable($arq)) return $cache[$ip] = $nada;
    try {
        foreach (['Reader/Util', 'Reader/Decoder', 'Reader/InvalidDatabaseException', 'Reader/Metadata', 'Reader/UnsupportedPlatformException', 'Reader'] as $f)
            require_once __DIR__ . "/maxmind/$f.php";
        $r = new MaxMind\Db\Reader($arq);
        $x = $r->get($ip);
        $r->close();
    } catch (Throwable $e) {
        error_log('Localiza Fácil geo: ' . $e->getMessage());
        return $cache[$ip] = $nada;
    }
    if (!$x) return $cache[$ip] = $nada;
    $pais = isset($x['country']['iso_code']) ? substr((string)$x['country']['iso_code'], 0, 2) : null;
    $uf = null;
    if ($pais === 'BR') {
        $nome = strtolower((string)iconv('UTF-8', 'ASCII//TRANSLIT', (string)($x['subdivisions'][0]['names']['en'] ?? '')));
        $uf = GEO_UFS[trim((string)preg_replace('/[^a-z ]/', '', $nome))] ?? null;
    }
    $lat = $x['location']['latitude'] ?? null;
    $lon = $x['location']['longitude'] ?? null;
    return $cache[$ip] = ['pais' => $pais, 'uf' => $uf, 'cidade' => isset($x['city']['names']['en']) ? mb_substr((string)$x['city']['names']['en'], 0, 80) : null,
        'lat' => $lat !== null ? round((float)$lat, 2) : null, 'lon' => $lon !== null ? round((float)$lon, 2) : null];
}

/** Celular, tablet ou computador, pelo navegador. */
function geo_aparelho(string $ua): string {
    if (preg_match('/iPad|Tablet|(Android(?!.*Mobile))/i', $ua)) return 'tablet';
    if (preg_match('/Mobi|iPhone|Android/i', $ua)) return 'celular';
    return 'computador';
}
