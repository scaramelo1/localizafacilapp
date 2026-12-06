<?php
// Ponte com o FSA Sites (06/12, pedido do usuário). Comércios com Destaque ativados no FSA Sites ganham, na ficha,
// o quadro "Envie uma mensagem": o contato vai para o painel do dono lá (com aviso no celular), com origem "Localiza Fácil".
// A lista de fichas ativadas vem do FSA Sites (GET interno) e fica guardada 10 min em /var/lib/guia-novo/cache/fsa-fichas.json.
// Chave das duas pontas: arquivo /etc/fsa-sites/chave-interna. Sem a chave ou com o FSA Sites fora, a ficha só não mostra o quadro.
declare(strict_types=1);

const FSA_SITES_INTERNO = 'https://fsadesigners.com.br/sites/interno/localiza.php';
const FSA_SITES_CHAVE = '/etc/fsa-sites/chave-interna';

function fsa_chave(): string { return is_readable(FSA_SITES_CHAVE) ? trim((string)file_get_contents(FSA_SITES_CHAVE)) : ''; }
function fsa_cache_arq(): string { return config()['dados_dir'] . '/cache/fsa-fichas.json'; }

function fsa_chamar(string $metodo, ?array $corpo = null): ?array {
    $k = fsa_chave();
    if (strlen($k) < 32) return null;
    $c = curl_init(FSA_SITES_INTERNO);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_CUSTOMREQUEST => $metodo,
        CURLOPT_HTTPHEADER => ['X-Chave: ' . $k, 'Content-Type: application/json', 'Accept: application/json']]
        + ($corpo !== null ? [CURLOPT_POSTFIELDS => json_encode($corpo, JSON_UNESCAPED_UNICODE)] : []));
    $r = curl_exec($c);
    $st = (int)curl_getinfo($c, CURLINFO_HTTP_CODE);
    curl_close($c);
    $j = is_string($r) ? json_decode($r, true) : null;
    return is_array($j) ? $j + ['_status' => $st] : null;
}

/** Fichas que recebem mensagens pelo FSA Sites (ids). */
function fsa_fichas(): array {
    static $l = null;
    if ($l !== null) return $l;
    $arq = fsa_cache_arq();
    if (is_file($arq) && filemtime($arq) > time() - 600) return $l = (json_decode((string)file_get_contents($arq), true) ?: []);
    $r = fsa_chamar('GET');
    if ($r && ($r['_status'] ?? 0) === 200 && isset($r['fichas'])) {
        $l = array_map('intval', $r['fichas']);
        @file_put_contents($arq, json_encode($l), LOCK_EX);
        return $l;
    }
    return $l = (is_file($arq) ? (json_decode((string)file_get_contents($arq), true) ?: []) : []);   // FSA fora: usa a última lista
}
function fsa_recebe_contatos(int $id): bool { return in_array($id, fsa_fichas(), true); }
/** Chamado pelo FSA Sites ao ativar/suspender: relê a lista e refaz as páginas da cidade da ficha. */
function fsa_atualizar(int $id): void {
    @unlink(fsa_cache_arq());
    if ($id > 0) web_cache_limpar_ficha($id);
}

/** Quadro "Envie uma mensagem" na ficha (site). O envio passa por api/recado-fsa.php. */
function fsa_form_ficha(array $p): string {
    $nome = (string)$p['nome'];
    $acao = url('api/recado-fsa.php');
    ob_start(); ?>
<section class="fsa-recado" id="mensagem">
  <h2>Envie uma mensagem para <?= h($nome) ?></h2>
  <p class="discreto">Chega direto no celular do dono. Ele responde pelo seu telefone.</p>
  <form id="fsa-recado">
    <div style="position:absolute;left:-5000px" aria-hidden="true"><label>Não preencha<input name="site_web" tabindex="-1" autocomplete="off"></label></div>
    <label>Seu nome<input name="nome" required maxlength="120" autocomplete="name"></label>
    <label>Telefone / WhatsApp<input name="telefone" required maxlength="20" inputmode="tel" autocomplete="tel" placeholder="(00) 00000-0000"></label>
    <label>E-mail (opcional)<input name="email" type="email" maxlength="190" autocomplete="email"></label>
    <label>Mensagem<textarea name="mensagem" rows="4" maxlength="2000" placeholder="Conte do que você precisa"></textarea></label>
    <label class="fsa-aceite"><input type="checkbox" name="consentimento" value="1" required> <span>Concordo em enviar meus dados para que <?= h($nome) ?> entre em contato comigo. Posso pedir para apagar meus dados quando quiser.</span></label>
    <p><button class="botao amarelo">Enviar mensagem</button></p>
    <p class="fsa-msg" role="status" hidden></p>
  </form>
</section>
<style>
.fsa-recado{background:var(--branco);border:2px solid var(--borda);border-radius:var(--raio);padding:20px;margin:22px 0;box-shadow:var(--sombra)}
.fsa-recado h2{margin:0 0 4px;font-size:1.2rem}.fsa-recado label{display:block;font-weight:600;margin:10px 0 0}
.fsa-recado input:not([type=checkbox]),.fsa-recado textarea{display:block;width:100%;box-sizing:border-box;margin-top:4px;padding:11px 12px;border:2px solid var(--borda);border-radius:12px;font:inherit}
.fsa-recado .fsa-aceite{display:flex;gap:8px;align-items:flex-start;font-weight:400;font-size:.9rem}.fsa-recado .fsa-aceite input{margin-top:4px}
.fsa-msg{padding:10px 12px;border-radius:12px;font-weight:600}.fsa-msg.ok{background:var(--verde-claro);color:var(--verde)}.fsa-msg.erro{background:#fdeaea;color:#9b1c1c}
</style>
<script>
(function () {
  var f = document.getElementById('fsa-recado'); if (!f) return;
  var t0 = Date.now(), m = f.querySelector('.fsa-msg'), b = f.querySelector('button');
  function msg(t, ok) { m.hidden = false; m.textContent = t; m.className = 'fsa-msg ' + (ok ? 'ok' : 'erro'); }
  f.addEventListener('submit', function (e) {
    e.preventDefault(); b.disabled = true;
    var d = { id: <?= (int)$p['id'] ?>, t: Date.now() - t0 };
    new FormData(f).forEach(function (v, k) { d[k] = v; });
    fetch(<?= json_encode($acao) ?>, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(d) })
      .then(function (r) { return r.json(); })
      .then(function (r) { if (r.ok) { f.reset(); msg('Mensagem enviada! O dono vai entrar em contato pelo seu telefone.', true); } else msg(r.erro || 'Não deu para enviar. Tente de novo.', false); })
      .catch(function () { msg('Sem conexão. Tente de novo ou use o WhatsApp.', false); })
      .then(function () { b.disabled = false; });
  });
})();
</script>
<?php
    return (string)ob_get_clean();
}
