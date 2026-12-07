<?php
// Quadro "Envie uma mensagem" da ficha (só comércios ativados no FSA Sites): repassa ao FSA Sites, que salva o contato
// no painel do dono e avisa no celular. Robôs: campo escondido e envio em menos de 3 s. Limite por IP: no FSA Sites.
require __DIR__ . '/../../inc/api.php';
require_once __DIR__ . '/../../inc/fsa-sites.php';
metodo('POST');
$c = corpo();
$id = (int)($c['id'] ?? 0);
if (trim((string)($c['site_web'] ?? '')) !== '') responder(['ok' => true]);   // robô: finge que deu certo
if ((int)($c['t'] ?? 0) < 3000) erro('Enviado rápido demais. Confira os dados e tente de novo.');
$p = $id ? linha('SELECT * FROM profissionais WHERE id = ?', [$id]) : null;
if (!$p || !fsa_modo_ficha($p))   // 07/12: Grátis não recebe erro('Este comércio não recebe mensagens por aqui. Use o WhatsApp ou o telefone.');
$r = fsa_chamar('POST', ['ficha' => $id, 'nome' => campo('nome', 120), 'telefone' => campo('telefone', 20), 'email' => campo('email', 190),
    'mensagem' => campo('mensagem', 2000), 'consentimento' => !empty($c['consentimento']), 'ip' => ip(), 'pagina' => 'localizafacilapp.com.br' . url_ficha($p)]);
if (!$r) erro('Não deu para enviar agora. Tente de novo em instantes ou use o WhatsApp.', 503);
if (($r['_status'] ?? 0) !== 200) erro((string)($r['erro'] ?? 'Não deu para enviar.'));
responder(['ok' => true]);
