<?php
// Entrar no site (passo 44; e-mail e senha desde o passo 106, 25/12): a mesma conta do app.
//  - ?google=1 (botões "Entrar com o Google"): vai direto ao Google, como antes. Cria a entrada em logins_google com
//    volta "web:/página", guarda o "estado" num cookie deste navegador (google/retorno.php confere) e segue pelo mesmo
//    caminho do app (google/entrar.php).
//  - sem ?google: página com o botão do Google e as abas Entrar / Criar conta / Esqueci a senha (regras em inc/senha.php).
ob_start();   // senha_enviar_agora() fecha a conexão antes de mandar o e-mail
require __DIR__ . '/../inc/google.php';
require_once __DIR__ . '/../inc/conta-web.php';
require_once __DIR__ . '/../inc/senha.php';
require_once __DIR__ . '/../inc/guia.php';
require __DIR__ . '/../inc/pagina.php';
iniciar_sessao();
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
$volta = volta_web($_GET['volta'] ?? $_POST['volta'] ?? '/');
if (usuario_web()) { header('Location: ' . url(ltrim($volta, '/'))); exit; }

if (!empty($_GET['google'])) {
    if (!google_configurado()) { pagina_google('Entrar está desligado', 'O login com o Google ainda não foi ligado no servidor.', $volta); exit; }
    if (login_bloqueado()) { pagina_google('Muitas tentativas', 'Espere 15 minutos e tente de novo.', $volta); exit; }
    q('DELETE FROM logins_google WHERE criado_em < NOW() - INTERVAL 1 HOUR');
    $estado = bin2hex(random_bytes(32));
    q('INSERT INTO logins_google (estado, volta) VALUES (?, ?)', [$estado, 'web:' . $volta]);
    conta_cookie('af_estado', $estado, time() + 900);
    header('Location: ' . url('google/entrar.php?estado=' . $estado));
    exit;
}

$abas = ['entrar' => 'Entrar', 'criar' => 'Criar conta', 'esqueci' => 'Esqueci a senha'];
$aba = isset($abas[$_POST['aba'] ?? $_GET['aba'] ?? '']) ? ($_POST['aba'] ?? $_GET['aba']) : 'entrar';
$erro = null;
$ok = null;
$mandar = false;
$email = mb_substr(trim((string)($_POST['email'] ?? $_GET['email'] ?? '')), 0, 160);
$nome = mb_substr(trim((string)($_POST['nome'] ?? '')), 0, 120);

if (e_post()) {
    exigir_post();
    $senha = mb_substr((string)($_POST['senha'] ?? ''), 0, 210);
    try {
        if ($aba === 'entrar') {
            $u = senha_entrar($email, $senha);
            session_regenerate_id(true);
            entrar_web((int)$u['id']);
            header('Location: ' . url(ltrim($volta, '/')));
            exit;
        }
        if ($aba === 'criar') {
            if ($senha !== (string)($_POST['repete'] ?? '')) throw new SenhaErro('As duas senhas não são iguais.');
            if (empty($_POST['termos'])) throw new SenhaErro('Para criar a conta, marque que concorda com os Termos de uso e a Política de Privacidade.');
            $ok = senha_cadastrar($nome, $email, $senha);
        } else {
            $ok = senha_esqueci($email);
        }
        $mandar = true;
    } catch (SenhaErro $e) {
        $erro = $e->getMessage();
        $mandar = $aba === 'entrar';   // conta ainda não ativada: o link foi para a fila de novo
    }
}

$link_aba = fn(string $a): string => url('entrar.php?aba=' . $a . '&volta=' . rawurlencode($volta));
pagina_inicio('Entrar | Localiza Fácil App', 'Entre na sua conta do Localiza Fácil App: a mesma do site e do app.', '', ['noindex' => true]);
?>
<main class="documento estreito entrar">
  <h1><?= $aba === 'criar' ? 'Criar conta' : ($aba === 'esqueci' ? 'Esqueci a senha' : 'Entrar') ?></h1>
  <p>A mesma conta do site e do app Localiza Fácil. Com ela você salva seus lugares favoritos, avalia os comércios e cuida da página do seu negócio.</p>
  <?php if ($erro): ?><p class="aviso erro" role="alert"><?= h($erro) ?></p><?php endif ?>
  <?php if ($ok): ?><p class="aviso ok" role="status"><?= h($ok) ?></p><?php endif ?>

  <?php if ($aba !== 'esqueci'): ?>
  <p><?= botao_google($volta, $aba === 'criar' ? 'Continuar com o Google' : 'Entrar com o Google') ?></p>
  <p class="entrar-ou"><span>ou com e-mail e senha</span></p>
  <?php endif ?>

  <nav class="entrar-abas" aria-label="Escolha">
    <?php foreach (['entrar', 'criar'] as $a): ?>
      <a href="<?= h($link_aba($a)) ?>"<?= $aba === $a || ($a === 'entrar' && $aba === 'esqueci') ? ' class="ativa" aria-current="page"' : '' ?>><?= h($abas[$a]) ?></a>
    <?php endforeach ?>
  </nav>

  <?php if (!$ok || $aba === 'entrar'): ?>
  <form method="post" action="<?= h(url('entrar.php')) ?>">
    <?= campo_csrf() ?>
    <input type="hidden" name="aba" value="<?= h($aba) ?>">
    <input type="hidden" name="volta" value="<?= h($volta) ?>">
    <?php if ($aba === 'criar'): ?>
      <label for="nome">Seu nome</label>
      <input id="nome" name="nome" value="<?= h($nome) ?>" autocomplete="name" maxlength="80" required>
    <?php endif ?>
    <label for="email">E-mail</label>
    <input id="email" name="email" type="email" value="<?= h($email) ?>" autocomplete="email" maxlength="160" required<?= $aba !== 'criar' ? ' autofocus' : '' ?>>
    <?php if ($aba === 'entrar'): ?>
      <label for="senha">Senha</label>
      <input id="senha" name="senha" type="password" autocomplete="current-password" required>
      <p class="dica"><a href="<?= h(url('entrar.php?aba=esqueci&volta=' . rawurlencode($volta) . ($email !== '' ? '&email=' . rawurlencode($email) : ''))) ?>">Esqueci a senha</a></p>
      <p><button class="botao">Entrar</button></p>
    <?php elseif ($aba === 'criar'): ?>
      <label for="senha">Senha <small>(pelo menos <?= SENHA_MINIMO ?> letras ou números)</small></label>
      <input id="senha" name="senha" type="password" autocomplete="new-password" minlength="<?= SENHA_MINIMO ?>" required>
      <label for="repete">Repita a senha</label>
      <input id="repete" name="repete" type="password" autocomplete="new-password" minlength="<?= SENHA_MINIMO ?>" required>
      <label class="marcar"><input type="checkbox" name="termos" value="1" required>
        <span>Concordo com os <a href="<?= h(url('termos.php')) ?>" target="_blank">Termos de uso</a> e a <a href="<?= h(url('privacidade.php')) ?>" target="_blank">Política de Privacidade</a></span></label>
      <p class="dica">Vamos mandar um link para o seu e-mail. A conta funciona depois que você abrir o link.</p>
      <p><button class="botao">Criar conta</button></p>
    <?php else: ?>
      <p class="dica">Mandamos um link para você criar uma senha nova. Entrou antes pelo Google? Também pode criar uma senha por aqui.</p>
      <p><button class="botao">Mandar o link</button></p>
      <p><a href="<?= h($link_aba('entrar')) ?>">Voltar para Entrar</a></p>
    <?php endif ?>
  </form>
  <?php else: ?>
    <p><a class="botao contorno" href="<?= h(url('entrar.php?aba=entrar&volta=' . rawurlencode($volta) . '&email=' . rawurlencode($email))) ?>">Ir para Entrar</a></p>
  <?php endif ?>
  <p class="discreto">Para procurar comércios, não precisa entrar.</p>
</main>
<?php
pagina_fim();
if ($mandar) senha_enviar_agora();
