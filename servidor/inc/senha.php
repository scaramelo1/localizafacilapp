<?php
// Passo 106 (25/12): entrar com e-mail e senha, além do Google. Usado pelo site (entrar.php) e pelo app (api/senha.php).
//  - Criar conta: nome, e-mail e senha. A conta só entra depois de abrir o link mandado ao e-mail (confirmar-email.php),
//    porque o administrador e o dono do comércio são reconhecidos pelo e-mail: ninguém pode usar o e-mail de outra pessoa.
//  - E-mail que já tem conta (do Google ou com senha): a resposta é a mesma e o e-mail leva o link de criar senha.
//    Assim ninguém descobre quem tem conta.
//  - Esqueci a senha: link que vale 1 hora (nova-senha.php). Serve também para quem entrou pelo Google criar uma senha.
//  - Entrar pelo Google com o e-mail de uma conta com senha ainda não confirmada: o Google confirma o e-mail e a senha
//    não confirmada é apagada (ver conta_do_google em inc/google.php).
declare(strict_types=1);
require_once __DIR__ . '/base.php';

const SENHA_MINIMO = 6;
const SENHA_MSG_ENVIADO = 'Pronto! Mandamos um e-mail para %s. Abra o link dele para ativar a conta e depois entre com o seu e-mail e a senha. Olhe também o spam e a aba Promoções.';
const SENHA_MSG_ESQUECI = 'Se existir uma conta com esse e-mail, mandamos agora um link para criar uma senha nova. Olhe também o spam e a aba Promoções. O link vale 1 hora.';

/** Erro com texto pronto para mostrar à pessoa. */
final class SenhaErro extends RuntimeException {}

function senha_validar(string $senha): void {
    if (mb_strlen($senha) < SENHA_MINIMO) throw new SenhaErro('A senha precisa ter pelo menos ' . SENHA_MINIMO . ' letras ou números.');
    if (strlen($senha) > 200) throw new SenhaErro('Senha muito comprida.');
}

/** Cria o código do link e põe o e-mail na fila. No máximo 3 links do mesmo tipo por hora para a mesma conta. */
function senha_mandar_link(array $u, string $tipo): bool {
    if ((int)valor('SELECT COUNT(*) FROM senha_codigos WHERE usuario_id = ? AND tipo = ? AND criado_em > NOW() - INTERVAL 1 HOUR', [$u['id'], $tipo]) >= 3) return false;
    $codigo = bin2hex(random_bytes(24));
    q('INSERT INTO senha_codigos (usuario_id, tipo, codigo_hash, expira_em) VALUES (?, ?, ?, NOW() + INTERVAL ' . ($tipo === 'confirmar' ? '2 DAY' : '1 HOUR') . ')',
        [$u['id'], $tipo, hash('sha256', $codigo)]);
    require_once __DIR__ . '/email.php';
    if ($tipo === 'confirmar') {
        $assunto = 'Ative sua conta no Localiza Fácil App';
        $texto = "Olá {nome},

Falta só um passo para usar a sua conta no Localiza Fácil App. Abra este link para ativar:

" . url_publica('confirmar-email.php?c=' . $codigo) . "

Depois é só entrar no site ou no app com o seu e-mail e a senha que você escolheu. O link vale 2 dias.

Não foi você que criou a conta? Pode ignorar este e-mail.";
    } else {
        $assunto = 'Criar uma senha nova no Localiza Fácil App';
        $texto = "Olá {nome},

Alguém (talvez você) pediu para criar uma senha nova para a sua conta no Localiza Fácil App. Abra este link para escolher a senha:

" . url_publica('nova-senha.php?c=' . $codigo) . "

O link vale 1 hora e funciona uma vez só. Depois, entre no site ou no app com o seu e-mail e a senha nova." . ($u['google_id'] ? "

Você também pode continuar entrando com o botão \"Entrar com o Google\"." : '') . "

Não foi você? Pode ignorar este e-mail: nada muda na sua conta.";
    }
    return email_enfileirar((string)$u['email'], (string)$u['nome'], $assunto, $texto, 'aviso') !== null;
}

/** Manda já o que está na fila (o cron manda de minuto em minuto). Chamar depois de responder a pessoa. */
function senha_enviar_agora(): void {
    // a pessoa recebe a página/resposta antes do envio (o Apache usa o mod_php: fecha a conexão com Content-Length;
    // precisa do ob_start() no começo de quem chama)
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    elseif (ob_get_level() > 0 && !headers_sent()) {
        ignore_user_abort(true);
        header('Content-Encoding: none');
        header('Content-Length: ' . ob_get_length());
        header('Connection: close');
        while (ob_get_level() > 0) ob_end_flush();
        flush();
    }
    try {
        require_once __DIR__ . '/email.php';
        email_processar(3);
    } catch (Throwable $e) {
        error_log('localiza-facil senha email: ' . $e->getMessage());
    }
}

/** Criar conta. Devolve a mensagem para mostrar (sempre a mesma, tenha ou não conta com esse e-mail). */
function senha_cadastrar(string $nome, string $email, string $senha): string {
    $nome = mb_substr(trim((string)preg_replace('/\s+/u', ' ', $nome)), 0, 80);
    if (mb_strlen($nome) < 2) throw new SenhaErro('Digite o seu nome.');
    $email = email_valido($email) ?? throw new SenhaErro('Confira o e-mail (ex.: maria@gmail.com).');
    senha_validar($senha);
    if (login_bloqueado()) throw new SenhaErro('Muitas tentativas. Espere 15 minutos e tente de novo.');
    login_falhou();   // conta como tentativa: no máximo 8 pedidos a cada 15 minutos pela mesma internet
    // contas com senha nunca confirmadas há mais de 7 dias saem (o e-mail fica livre de novo)
    q('DELETE FROM usuarios WHERE email_confirmado = 0 AND criado_em < NOW() - INTERVAL 7 DAY');
    $u = linha('SELECT * FROM usuarios WHERE email = ?', [$email]);
    if ($u && (int)$u['ativo'] && (int)$u['email_confirmado']) {
        senha_mandar_link($u, 'senha');   // já tem conta: o e-mail leva o link de criar senha
    } elseif ($u && (int)$u['ativo']) {
        q('UPDATE usuarios SET nome = ?, senha_hash = ? WHERE id = ?', [$nome, password_hash($senha, PASSWORD_DEFAULT), $u['id']]);
        senha_mandar_link(['nome' => $nome] + $u, 'confirmar');
    } elseif (!$u) {
        $id = inserir('usuarios', ['nome' => $nome, 'email' => $email, 'senha_hash' => password_hash($senha, PASSWORD_DEFAULT), 'email_confirmado' => 0]);
        senha_mandar_link(['id' => $id, 'nome' => $nome, 'email' => $email, 'google_id' => null], 'confirmar');
    }
    return sprintf(SENHA_MSG_ENVIADO, $email);
}

/** Entrar com e-mail e senha. Devolve a conta (linha de usuarios). */
function senha_entrar(string $email, string $senha): array {
    if (login_bloqueado()) throw new SenhaErro('Muitas tentativas. Espere 15 minutos e tente de novo.');
    $email = email_valido($email) ?? throw new SenhaErro('Confira o e-mail.');
    $u = linha('SELECT * FROM usuarios WHERE email = ?', [$email]);
    if ($u && $u['senha_hash'] === null && (int)$u['ativo']) {
        throw new SenhaErro('Esta conta entra pelo Google. Toque em "Entrar com o Google" ou, para usar senha, em "Esqueci a senha".');
    }
    if (!$u || !(int)$u['ativo'] || !password_verify($senha, (string)$u['senha_hash'])) {
        login_falhou();
        throw new SenhaErro('E-mail ou senha errados.');
    }
    if (!(int)$u['email_confirmado']) {
        senha_mandar_link($u, 'confirmar');
        throw new SenhaErro('Falta ativar a conta: abra o link que mandamos para ' . $email . ' (mandamos de novo agora; olhe também o spam).');
    }
    if (password_needs_rehash((string)$u['senha_hash'], PASSWORD_DEFAULT)) {
        q('UPDATE usuarios SET senha_hash = ? WHERE id = ?', [password_hash($senha, PASSWORD_DEFAULT), $u['id']]);
    }
    return $u;
}

/** Esqueci a senha. Devolve a mensagem (sempre a mesma). */
function senha_esqueci(string $email): string {
    $email = email_valido($email) ?? throw new SenhaErro('Digite o e-mail da sua conta.');
    if (login_bloqueado()) throw new SenhaErro('Muitas tentativas. Espere 15 minutos e tente de novo.');
    login_falhou();
    $u = linha('SELECT * FROM usuarios WHERE email = ? AND ativo = 1', [$email]);
    if ($u) senha_mandar_link($u, 'senha');
    return SENHA_MSG_ESQUECI;
}

/** Conta do link (código válido, não usado, não vencido), ou null. */
function senha_codigo(string $codigo, string $tipo): ?array {
    if (!preg_match('/^[a-f0-9]{48}$/', $codigo)) return null;
    return linha('SELECT u.*, s.id AS codigo_id FROM senha_codigos s JOIN usuarios u ON u.id = s.usuario_id AND u.ativo = 1
        WHERE s.codigo_hash = ? AND s.tipo = ? AND s.usado_em IS NULL AND s.expira_em > NOW()', [hash('sha256', $codigo), $tipo]);
}

/** Link "ativar a conta": confirma o e-mail. */
function senha_confirmar(array $u): void {
    q('UPDATE usuarios SET email_confirmado = 1 WHERE id = ?', [$u['id']]);
    q("UPDATE senha_codigos SET usado_em = NOW() WHERE usuario_id = ? AND tipo = 'confirmar' AND usado_em IS NULL", [$u['id']]);
}

/** Link "senha nova": grava a senha, confirma o e-mail (o link chegou nele) e tira a conta de todos os aparelhos. */
function senha_trocar(array $u, string $senha): void {
    senha_validar($senha);
    q('UPDATE usuarios SET senha_hash = ?, email_confirmado = 1 WHERE id = ?', [password_hash($senha, PASSWORD_DEFAULT), $u['id']]);
    q('UPDATE senha_codigos SET usado_em = NOW() WHERE usuario_id = ? AND usado_em IS NULL', [$u['id']]);
    q('DELETE FROM sessoes_app WHERE usuario_id = ?', [$u['id']]);
}
