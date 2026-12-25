<?php
// Passo 106 (25/12): entrar com e-mail e senha pelo app. POST JSON {acao, ...}:
//   entrar    {email, senha}        -> {token, usuario}
//   cadastrar {nome, email, senha}  -> {mensagem}   (a conta só entra depois do link do e-mail)
//   esqueci   {email}               -> {mensagem}   (sempre a mesma resposta)
// As regras ficam em inc/senha.php (as mesmas do site, entrar.php).
ob_start();   // senha_enviar_agora() fecha a conexão antes de mandar o e-mail
require __DIR__ . '/../../inc/api.php';
require_once __DIR__ . '/../../inc/senha.php';
metodo('POST');
$acao = campo('acao', 20);
$senha = mb_substr((string)(corpo()['senha'] ?? ''), 0, 210);

/** Responde e continua para mandar o e-mail na hora. */
function responder_e_mandar(array $dados): never {
    http_response_code(200);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    senha_enviar_agora();
    exit;
}

try {
    if ($acao === 'entrar') {
        $u = senha_entrar(campo('email', 160), $senha);
        responder(['token' => criar_sessao((int)$u['id']), 'usuario' => usuario_publico($u)]);
    }
    if ($acao === 'cadastrar') responder_e_mandar(['mensagem' => senha_cadastrar(campo('nome', 120), campo('email', 160), $senha)]);
    if ($acao === 'esqueci') responder_e_mandar(['mensagem' => senha_esqueci(campo('email', 160))]);
} catch (SenhaErro $e) {
    // depois de "entrar" com conta não ativada, o link foi para a fila: manda já
    http_response_code(400);
    echo json_encode(['erro' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    if ($acao === 'entrar') senha_enviar_agora();
    exit;
}
erro('Ação inválida.');
