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

/** Lista do FSA Sites: ['fichas' => ids que recebem mensagens, 'ia' => [ficha => slug do site com atendente virtual]]. Cache de 10 min. */
function fsa_lista(): array {
    static $l = null;
    if ($l !== null) return $l;
    $arq = fsa_cache_arq();
    $ler = function () use ($arq): array {
        $j = is_file($arq) ? json_decode((string)file_get_contents($arq), true) : null;
        if (is_array($j) && isset($j['fichas'])) return ['fichas' => array_map('intval', $j['fichas']), 'ia' => (array)($j['ia'] ?? [])];
        return ['fichas' => is_array($j) ? array_map('intval', $j) : [], 'ia' => []];   // formato antigo (só a lista)
    };
    if (is_file($arq) && filemtime($arq) > time() - 600) return $l = $ler();
    $r = fsa_chamar('GET');
    if ($r && ($r['_status'] ?? 0) === 200 && isset($r['fichas'])) {
        $l = ['fichas' => array_map('intval', $r['fichas']), 'ia' => (array)($r['ia'] ?? [])];
        @file_put_contents($arq, json_encode($l), LOCK_EX);
        return $l;
    }
    return $l = $ler();   // FSA fora: usa a última lista
}
/** Fichas que recebem mensagens pelo FSA Sites (ids). */
function fsa_fichas(): array { return fsa_lista()['fichas']; }
function fsa_recebe_contatos(int $id): bool { return in_array($id, fsa_fichas(), true); }
/**
 * 07/12 (pedido do usuário): o que a ficha oferece, pelo plano NO LOCALIZA (e só para comércios ativados no FSA Sites):
 *   'ia'       = Destaque em dia + atendente virtual ligado no FSA Sites → chat com IA
 *   'mensagem' = Básico pago (ou Destaque sem o atendente) → só a mensagem para o dono
 *   null       = Grátis (ou não ativado) → nada
 */
function fsa_modo_ficha(array $p): ?string {
    $id = (int)$p['id'];
    if (!fsa_recebe_contatos($id)) return null;
    $destaque = (bool)valor('SELECT ' . SQL_DESTAQUE . ' FROM profissionais p WHERE p.id = ?', [$id]);
    if ($destaque && fsa_chat_ia($id)) return 'ia';
    if ($destaque || basico_liberado($p + ['destaque_pago' => $destaque])) return 'mensagem';
    return null;
}
/** 07/12: endereço do site no FSA Sites quando o comércio tem o atendente virtual (a ficha usa o chat com IA). */
function fsa_chat_ia(int $id): ?string {
    $s = (string)(fsa_lista()['ia'][(string)$id] ?? '');
    return preg_match('/^[a-z0-9-]{3,40}$/', $s) ? $s : null;
}
/** Chamado pelo FSA Sites ao ativar/suspender: relê a lista e refaz as páginas da cidade da ficha. */
function fsa_atualizar(int $id): void {
    @unlink(fsa_cache_arq());
    if ($id > 0) web_cache_limpar_ficha($id);
}

/**
 * 07/12 (pedido do usuário: o quadro grande poluía a ficha): balão de chat no canto + botão "Mensagem" junto do WhatsApp.
 * Os dois abrem uma janelinha de conversa só deste comércio. O envio passa por api/recado-fsa.php (igual antes).
 */
function fsa_form_ficha(array $p): string {
    $nome = (string)$p['nome'];
    if (fsa_modo_ficha($p) === 'ia' && ($slug = fsa_chat_ia((int)$p['id']))) {
        // comércio com atendente virtual (plano Completo no FSA Sites): o mesmo chat com IA do site dele; o botão "Mensagem" abre o chat
        return '<script src="https://fsadesigners.com.br/s/chat.js?v=1" data-site="' . h($slug) . '" data-cor="#005C38" defer></script>'
            . '<script>document.addEventListener("click",function(e){if(e.target.closest&&e.target.closest("[data-fsa-abrir]")){var b=document.getElementById("fsa-chat-bt");if(b)b.click();}});</script>';
    }
    $acao = url('api/recado-fsa.php');
    ob_start(); ?>
<button type="button" class="fsa-balao" data-fsa-abrir aria-controls="fsa-chat" aria-expanded="false" aria-label="Mandar mensagem para <?= h($nome) ?>">
  <svg viewBox="0 0 24 24" width="26" height="26" aria-hidden="true"><path fill="currentColor" d="M4 3h16a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H8l-4 4v-4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2zm3 6.5a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3zm5 0a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3zm5 0a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3z"/></svg>
  <span>Mensagem</span>
</button>
<section class="fsa-chat" id="fsa-chat" role="dialog" aria-modal="false" aria-labelledby="fsa-chat-titulo" hidden>
  <header><div><b id="fsa-chat-titulo"><?= h($nome) ?></b><small>Responde pelo seu telefone</small></div>
    <button type="button" class="fsa-fechar" aria-label="Fechar">×</button></header>
  <div class="fsa-corpo">
    <p class="fsa-bolha">Olá! 👋 Escreva a sua mensagem. O dono recebe no celular e chama você pelo telefone que deixar aqui.</p>
    <div class="fsa-enviadas"></div>
    <form id="fsa-recado">
      <div style="position:absolute;left:-5000px" aria-hidden="true"><label>Não preencha<input name="site_web" tabindex="-1" autocomplete="off"></label></div>
      <textarea name="mensagem" rows="3" maxlength="2000" required placeholder="Do que você precisa?" aria-label="Mensagem"></textarea>
      <input name="nome" required maxlength="120" autocomplete="name" placeholder="Seu nome" aria-label="Seu nome">
      <input name="telefone" required maxlength="20" inputmode="tel" autocomplete="tel" placeholder="Seu telefone / WhatsApp" aria-label="Seu telefone ou WhatsApp">
      <label class="fsa-aceite"><input type="checkbox" name="consentimento" value="1" required> <span>Concordo em enviar meus dados para <?= h($nome) ?> entrar em contato comigo.</span></label>
      <p class="fsa-msg" role="status" hidden></p>
      <button class="botao amarelo">Enviar</button>
    </form>
  </div>
</section>
<style>
.fsa-balao{position:fixed;right:18px;bottom:18px;z-index:60;display:flex;align-items:center;gap:8px;border:0;border-radius:999px;padding:14px 18px;background:var(--verde);color:#fff;font:700 1rem inherit;font-family:inherit;box-shadow:0 6px 20px rgba(0,0,0,.22);cursor:pointer}
.fsa-balao:hover{filter:brightness(1.08)}.fsa-balao[aria-expanded=true]{display:none}
.fsa-chat{position:fixed;right:18px;bottom:18px;z-index:61;width:360px;max-width:calc(100vw - 24px);max-height:calc(100vh - 36px);display:flex;flex-direction:column;background:var(--branco);border-radius:18px;box-shadow:0 12px 40px rgba(0,0,0,.28);overflow:hidden}
.fsa-chat[hidden]{display:none}
.fsa-chat header{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:14px 16px;background:var(--verde);color:#fff}
.fsa-chat header b{display:block;font-size:1rem;line-height:1.2}.fsa-chat header small{opacity:.85;font-size:.8rem}
.fsa-fechar{background:none;border:0;color:#fff;font-size:1.8rem;line-height:1;cursor:pointer;padding:0 4px}
.fsa-corpo{padding:14px;overflow-y:auto;background:var(--creme)}
.fsa-bolha,.fsa-eu{margin:0 0 10px;padding:10px 12px;border-radius:14px;max-width:88%;font-size:.95rem;line-height:1.4}
.fsa-bolha{background:var(--branco);border:1px solid var(--borda);border-top-left-radius:4px}
.fsa-eu{margin-left:auto;background:var(--verde-claro);border-top-right-radius:4px;white-space:pre-wrap}
.fsa-chat form{display:grid;gap:8px}.fsa-chat form[hidden]{display:none}
.fsa-chat input:not([type=checkbox]),.fsa-chat textarea{width:100%;box-sizing:border-box;padding:10px 12px;border:2px solid var(--borda);border-radius:12px;font:inherit;background:var(--branco)}
.fsa-chat textarea{resize:vertical;min-height:70px}
.fsa-aceite{display:flex;gap:8px;align-items:flex-start;font-size:.82rem;line-height:1.35}.fsa-aceite input{margin-top:2px}
.fsa-chat .botao{width:100%}
.fsa-msg{margin:0;padding:8px 10px;border-radius:10px;font-weight:600;font-size:.9rem}.fsa-msg.erro{background:#fdeaea;color:#9b1c1c}
@media (max-width:560px){.fsa-balao span{display:none}.fsa-balao{padding:15px}.fsa-chat{right:0;left:0;bottom:0;width:auto;max-width:none;max-height:88vh;border-radius:18px 18px 0 0}}
</style>
<script>
(function () {
  var chat = document.getElementById('fsa-chat'), f = document.getElementById('fsa-recado'); if (!chat || !f) return;
  var balao = document.querySelector('.fsa-balao'), t0 = 0, m = f.querySelector('.fsa-msg'), b = f.querySelector('button');
  function abrir() { chat.hidden = false; balao.setAttribute('aria-expanded', 'true'); if (!t0) t0 = Date.now(); var c = f.querySelector('textarea'); if (c && !f.hidden) c.focus(); }
  function fechar() { chat.hidden = true; balao.setAttribute('aria-expanded', 'false'); balao.focus(); }
  document.querySelectorAll('[data-fsa-abrir]').forEach(function (x) { x.addEventListener('click', abrir); });
  chat.querySelector('.fsa-fechar').addEventListener('click', fechar);
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !chat.hidden) fechar(); });
  if (location.hash === '#mensagem') abrir();
  function erro(t) { m.hidden = false; m.textContent = t; m.className = 'fsa-msg erro'; }
  function bolha(t, eu) { var p = document.createElement('p'); p.className = eu ? 'fsa-eu' : 'fsa-bolha'; p.textContent = t; chat.querySelector('.fsa-enviadas').appendChild(p); }
  f.addEventListener('submit', function (e) {
    e.preventDefault(); b.disabled = true; m.hidden = true;
    var d = { id: <?= (int)$p['id'] ?>, t: Date.now() - (t0 || Date.now()) };
    new FormData(f).forEach(function (v, k) { d[k] = v; });
    fetch(<?= json_encode($acao) ?>, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(d) })
      .then(function (r) { return r.json(); })
      .then(function (r) {
        if (!r.ok) return erro(r.erro || 'Não deu para enviar. Tente de novo.');
        bolha(d.mensagem, true);
        bolha('✅ Mensagem enviada! O dono vai chamar você no ' + d.telefone + '.', false);
        f.hidden = true;
      })
      .catch(function () { erro('Sem conexão. Tente de novo ou use o WhatsApp.'); })
      .then(function () { b.disabled = false; });
  });
})();
</script>
<?php
    return (string)ob_get_clean();
}
