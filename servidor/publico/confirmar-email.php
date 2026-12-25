<?php
// Passo 106 (25/12): link "Ative sua conta" do e-mail (inc/senha.php). Confirma o e-mail e já entra no site.
require __DIR__ . '/../inc/base.php';
require_once __DIR__ . '/../inc/guia.php';
require __DIR__ . '/../inc/pagina.php';
require_once __DIR__ . '/../inc/conta-web.php';
require_once __DIR__ . '/../inc/senha.php';
iniciar_sessao();
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
header('Referrer-Policy: no-referrer');   // o código não vaza para outros sites

$u = senha_codigo((string)($_GET['c'] ?? ''), 'confirmar');
if ($u) {
    senha_confirmar($u);
    session_regenerate_id(true);
    entrar_web((int)$u['id']);
}
pagina_inicio('Ativar conta | Localiza Fácil App', 'Ativar a conta do Localiza Fácil App.', '', ['noindex' => true]);
?>
<main class="documento estreito">
<?php if ($u): ?>
  <h1>Conta ativada!</h1>
  <p class="aviso ok">Pronto, <?= h(primeiro_nome((string)$u['nome'])) ?>. Seu e-mail <?= h($u['email']) ?> foi confirmado e você já entrou no site.</p>
  <p><strong>No app Localiza Fácil:</strong> toque em Entrar e use o seu e-mail e a senha que você escolheu.</p>
  <p><a class="botao" href="<?= h(url('')) ?>">Ir para o site</a> <a class="botao contorno" href="<?= h(url('minha-conta.php')) ?>">Minha conta</a></p>
<?php else: ?>
  <h1>Este link não vale mais</h1>
  <p>O link de ativar a conta vale 2 dias e funciona uma vez só. Se você já ativou, é só entrar com o e-mail e a senha.</p>
  <p>Se ainda não ativou, tente entrar: mandamos um link novo na hora.</p>
  <p><a class="botao" href="<?= h(url('entrar.php')) ?>">Entrar</a></p>
<?php endif ?>
</main>
<?php pagina_fim();
