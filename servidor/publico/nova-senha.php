<?php
// Passo 106 (25/12): link "Criar uma senha nova" do e-mail (inc/senha.php). Vale 1 hora e uma vez só.
// Ao salvar: senha nova, e-mail confirmado, a conta sai de todos os aparelhos (sessões apagadas) e já entra neste navegador.
require __DIR__ . '/../inc/base.php';
require_once __DIR__ . '/../inc/guia.php';
require __DIR__ . '/../inc/pagina.php';
require_once __DIR__ . '/../inc/conta-web.php';
require_once __DIR__ . '/../inc/senha.php';
iniciar_sessao();
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
header('Referrer-Policy: no-referrer');

$codigo = (string)($_GET['c'] ?? $_POST['c'] ?? '');
$u = senha_codigo($codigo, 'senha');
$erro = null;
if ($u && e_post()) {
    exigir_post();
    $nova = mb_substr((string)($_POST['senha'] ?? ''), 0, 210);
    try {
        if ($nova !== (string)($_POST['repete'] ?? '')) throw new SenhaErro('As duas senhas não são iguais.');
        senha_trocar($u, $nova);
        sair_web();
        session_regenerate_id(true);
        entrar_web((int)$u['id']);
        flash('Senha nova salva. No app, entre com o seu e-mail e a senha nova.');
        header('Location: ' . url('minha-conta.php'));
        exit;
    } catch (SenhaErro $e) {
        $erro = $e->getMessage();
    }
}
pagina_inicio('Criar senha nova | Localiza Fácil App', 'Criar uma senha nova no Localiza Fácil App.', '', ['noindex' => true]);
?>
<main class="documento estreito">
  <h1>Criar senha nova</h1>
<?php if (!$u): ?>
  <p>Este link não vale mais. O link de criar senha vale 1 hora e funciona uma vez só.</p>
  <p><a class="botao" href="<?= h(url('entrar.php?aba=esqueci')) ?>">Pedir outro link</a></p>
<?php else: ?>
  <p>Conta: <strong><?= h($u['email']) ?></strong></p>
  <?php if ($erro): ?><p class="aviso erro" role="alert"><?= h($erro) ?></p><?php endif ?>
  <form method="post" action="<?= h(url('nova-senha.php')) ?>">
    <?= campo_csrf() ?><input type="hidden" name="c" value="<?= h($codigo) ?>">
    <label for="senha">Senha nova <small>(pelo menos <?= SENHA_MINIMO ?> letras ou números)</small></label>
    <input id="senha" name="senha" type="password" autocomplete="new-password" minlength="<?= SENHA_MINIMO ?>" required autofocus>
    <label for="repete">Repita a senha nova</label>
    <input id="repete" name="repete" type="password" autocomplete="new-password" minlength="<?= SENHA_MINIMO ?>" required>
    <p class="dica">Por segurança, a conta sai dos outros aparelhos: entre de novo neles com a senha nova.</p>
    <p><button class="botao">Salvar e entrar</button></p>
  </form>
<?php endif ?>
</main>
<?php pagina_fim();
