# Localiza Fácil (Plano D) — lista de passos

Projeto em /var/www/guia-novo (pasta e banco com o nome provisório "guia-novo"; marca escolhida: Localiza Fácil). Por enquanto em
https://fsadesigners.com.br/guia-novo/ (pedido do usuário, 20/11), TUDO com noindex (config 'sem_google' + X-Robots-Tag).
Banco guia_novo, config /etc/guia-novo/config.php, dados /var/lib/guia-novo. GitHub: github.com/scaramelo1/localizafacilapp (20/11). Histórico do Acha Fácil: docs/historico-acha-facil.md.
Plano criado em 20/11/2026.

Motivo: em 20/11 às 11:52 o Google rebaixou o achafacilapp.com.br inteiro (ver passo 119 do 00-passos.md).
Causa provável: ~111 mil fichas copiadas do Google Maps, entrando de uma vez. O site novo usa o mesmo sistema,
mas nasce pequeno, com dados confirmados e sem levar o problema junto.

Cidades do lançamento: São João da Boa Vista, Poços de Caldas, Vargem Grande do Sul, Aguaí e Santa Rita do Sapucaí.

Status: ⬜ a fazer · 🟡 em andamento · ✅ feito

## Fase 0 — Decisões (usuário)
1. ✅ Nome: **Localiza Fácil** (20/11, escolha do usuário). Descartados: "Achei Fácil" (já existe acheifacil.net,
   rede de negócios do mesmo ramo) e "Acha Fácil" (achafacil.com.br é de terceiros). localizafacil.com.br e .com estão
   registrados por outros, mas parados. Cuidado avisado: "Localiza" (aluguel de carros) é marca forte; pesquisar no INPI.
2. ✅ Domínio **https://localizafacilapp.com.br** no ar (20/11 ~20h40): DNS (A @ e www -> 177.153.68.212) publicado
   depois de o usuário salvar de novo no registro.br (antes caía no site padrão do Apache, o sistema da PM). ativar.sh
   rodado: vhost localizafacilapp.conf + certbot (vence 18/02/2027, renova sozinho), endereco_publico e google_retorno no
   domínio, fsadesigners.com.br/guia-novo -> 301 para o domínio, www e http -> https://localizafacilapp.com.br, aviso do
   Acha Fácil apontando para o domínio. AINDA FORA DO GOOGLE (sem_google + bloco SEM_GOOGLE no .htaccess) até lancar.sh.
   Backup do Apache: /root/apache-sites-available.antes-localiza.*. Lançamento: servidor/dominio/lancar.sh.
3. ✅ E-mail localizafacilapp@gmail.com (contato_email no config e reserva do pagador no Mercado Pago em inc/ofertas.php) e
   Instagram @localizafacilapp ('instagram' no config) (20/11).
3b. ✅ 21/11 (pedido do usuário): o símbolo oficial passou a ser o COM LUPA (assets/localiza/simbolo-lupa.svg, como o
    ícone antigo de que ele gostava, nas cores novas). Usado em tudo: site (logo, favicon.ico da raiz e de assets 16/32/48,
    favicon.png 192, apple-touch-icon 180 com fundo verde, logo-google-120, imagem de compartilhar) e app (icon, ícone
    adaptável, splash, favicon, logo); foto do Instagram em publico/assets/instagram-perfil.png (1080). Endereços dos
    ícones com ?v=2 (cache de 7 dias). Os sem lupa em /var/lib/guia-novo/backups/icones-sem-lupa-*.
    Marca trocada no site novo (20/11): "Acha Fácil(!)" -> "Localiza Fácil" em 69 arquivos de servidor/ (textos, termos,
    privacidade, e-mails do sistema, títulos, CSVs, logs "localiza-facil ...", sessão LOCALIZAFACIL, MP "LOCALIZAFACIL",
    achafacilapp.com.br -> localizafacilapp.com.br). Ficaram DE PROPÓSITO: pacote br.com.fsadesigner.achafacil e o esquema
    achafacil:// do app (mudam só com o app novo, passo 12). Logo nova: assets/localiza/simbolo.svg (pino verde, círculo
    amarelo, loja verde com toldo) e simbolo-contorno.svg (contorno branco, usada no site porque topo/rodapé são verdes);
    PNGs em publico/assets (logo, favicon, apple-touch-icon com fundo creme, logo-google-120); og-imagem.py com o nome novo.
    Backups: /var/lib/guia-novo/backups/servidor-antes-marca.tgz e assets-acha.tgz.
3c. ✅ Login com Google em projeto próprio (20/11): projeto "Localiza Facil" no Google Cloud (nº 1080734033552), tela de
    login "Localiza Fácil", cliente Web com os retornos https://fsadesigners.com.br/guia-novo/google/retorno.php e
    https://localizafacilapp.com.br/google/retorno.php. ID e chave em /etc/guia-novo/config.php (no lugar das do Acha Fácil).
    20/11 ~20h50: no domínio novo deu redirect_uri_mismatch (o retorno https://localizafacilapp.com.br/google/retorno.php
    não estava cadastrado no cliente). PROVISÓRIO: google_retorno voltou para https://fsadesigners.com.br/guia-novo/google/retorno.php
    (cadastrado e funcionando), que redireciona com os parâmetros para o domínio. Quando o usuário cadastrar o do domínio,
    trocar google_retorno no /etc/guia-novo/config.php.
    20/11 ~20h50: teste direto no Google mostrou que o cliente só aceitava https://localizafacilapp.com.br/google/retorno.php/
    (COM barra; o da FSA tinha saído). google_retorno = esse (o Apache roda retorno.php com a barra). Pedido ao usuário:
    deixar no cliente os 3 (FSA, domínio sem barra e com barra) para nenhuma troca quebrar o login.
    COMO TESTAR um retorno sem logar: curl -A Mozilla -o /dev/null -w '%{redirect_url}' 'https://accounts.google.com/o/oauth2/v2/auth?
    client_id=<id>&redirect_uri=<uri codificado>&response_type=code&scope=openid+email+profile&state=t' -> se contiver
    oauth/error = recusado; signin/identifier = aceito. (Só ver o 302 da 1ª resposta não basta.)
## Fase 1 — Preparar o sistema (Claude)
4. ✅ Cópia do projeto em pasta nova e banco novo (20/11): /var/www/guia-novo (git novo), banco guia_novo, instalar.sh
   adaptado (sem cron), base.php lendo /etc/guia-novo/config.php (antes apontava para o do Acha Fácil: corrigido),
   servidor/dominio/ removido, .htaccess com RewriteBase /guia-novo/ e noindex em tudo.
5. ✅ Cidades ligadas (20/11; Santa Rita entrou depois, ver passo 6): cidades, categorias (42) e fichas ativas copiadas do acha_facil:
   São João 4.468, Poços 8.372, Vargem Grande 2.118, Aguaí 1.442 (16.400). Donos, pedidos e pagamentos NÃO copiados (passo 13).
6. ✅ Fichas "a confirmar" x "confirmadas" (20/11): mudança 035 (profissionais.confirmado_em e confirmado_por).
   SQL_CONFIRMADA em inc/guia.php = conferida pela equipe OU com dono (SQL_TEM_DONO, automático); ficha_confirmada(),
   marcar_confirmada(), confirmacao_por_cidade(), META_CONFIRMADAS = 50. Pendências (/admin/) mostra o quadro
   "Fichas confirmadas por cidade" com a barra da meta; /admin/comercio.php tem o aviso ⏳/✅ e o botão "Conferi os
   dados: marcar como confirmada" (e "Voltar para a confirmar"), registro confirmou_ficha/desconfirmou_ficha.
   As 16.400 fichas copiadas entram a confirmar; hoje: São João 2, Poços 1, Vargem 0, Aguaí 0 confirmadas.
   Admins (4) copiados do Acha Fácil, mesmos logins.
   Santa Rita do Sapucaí (20/11, pedido do usuário): 5ª cidade, 1.915 fichas + foto da Rosa Maria Massoterapia. Atenção:
   a lista dela veio quase sem número de avaliações (1.885 com popularidade 0), então só 15 passam na regra do Google.
   Na cópia de fichas use a lista de colunas do acha_facil (o guia_novo tem confirmado_em/confirmado_por a mais).
   Fotos (20/11): copiadas de /var/lib/acha-facil/fotos as dos 3 comércios das 4 cidades que tinham (Agnes Veterinária,
   Studio Movimento Fit, Psicólogo Mário Souza; 10 arquivos).
7. ✅ Quem vai para o Google EM ONDAS (20/11, regra do usuário + ondas sugeridas pelo Claude e aprovadas), inc/guia.php:
   - nada enquanto 'sem_google' estiver no config (domínio da FSA);
   - ficha: telefone/WhatsApp E (confirmada OU 5+ avaliações no Google), sem precisar confirmar ninguém;
   - ondas: 1ª onda = as 100 mais conhecidas de cada cidade (popularidade desc, id asc); +100 por cidade a cada semana
     (GOOGLE_ONDA); confirmadas entram sempre, fora da fila. Começa sozinha quando 'sem_google' sair do config
     ($DADOS/google-ondas.json guarda início, pausa e dias pausados). Pausar/retomar em /admin/google.php ("Ondas do Google").
   - página da cidade sempre; área e tipo com 3+ fichas no Google (web_contar_no_google); busca, bairro e Aberto agora: fora.
   - Fila total: Poços 3.878, São João 2.233, Vargem 865, Aguaí 532 (7.508); tudo no Google em ~39 semanas em Poços,
     ~23 em São João, ~9 em Vargem e ~6 em Aguaí. Pendências mostra Confirmadas / A confirmar / No Google / Na fila.
   Testado em cópia: onda 1 = 100 por cidade (+ as com dono), onda 3 = 300, pausa congela; sitemaps e noindex conferidos.
   Prioridade das áreas (20/11, pedido do usuário, "sempre"): GOOGLE_PRIORIDADE_AREAS = Veículos, Saúde, Alimentação,
   Casa e construção, Mercados e bebidas, Lojas e varejo, depois as outras; em cada área, das mais conhecidas.
   20/11 (opção B, escolhida pelo usuário depois de explicadas A e B): cada onda de 100 é DIVIDIDA entre as áreas com
   GOOGLE_ONDA_PESOS = Veículos 25, Saúde 20, Alimentação 15, Casa 12, Mercados 10, Lojas 10, outras 8; área que esgota
   passa as vagas para as próximas (google_dividir). Cortes por cidade e área guardados 1 h em $DADOS/cache/google-cortes.json.
   Simulado: onda 1 = 25/20/15/12/10/10/8 em Poços e Aguaí; onda 10 em Aguaí = a fila inteira (532).
   Login: volta_web() tirava a pasta /guia-novo em dobro (corrigido) e o Google login foi ligado com as chaves do Acha Fácil;
   falta o usuário cadastrar https://fsadesigners.com.br/guia-novo/google/retorno.php no Google Cloud.
8. ✅ Selo na ficha (20/11, sugestão aprovada; troca o "mostrar pouco", porque com as ondas fichas a confirmar também vão ao Google):
   conferida pela equipe = "✓ Dados conferidos pela equipe em mm/aaaa" na ficha e "✓ Dados conferidos" no cartão; com dono
   continua "✓ Dados confirmados pelo dono"; a confirmar = linha discreta "ℹ️ Informações públicas, ainda não conferidas com
   o comércio. É o dono? Confirme os dados de graça" (link do assumir). confirmado_em entrou no CAMPOS_RESUMO. CSS v=51.
   Santa Rita sem avaliações: o usuário vai rodar o robô no PC (leads_places_api.py) e subir o HTML em /guia-novo/admin/importar.php
   (o importador atualiza a popularidade das fichas que já existem).
9. ✅ Robô não publica sozinho (20/11): robo-enviar.php nunca importa nem liga cidade (nem com importar=1/ligar=1 nem com o
   modo automático); a lista sempre espera "Importar para o app" em /admin/novidades.php, onde o modo automático ficou
   desligado de propósito (o botão só desliga). Novos entram "a confirmar" e só vão ao Google pelas ondas.
   20/11: o teste grátis da API do Google Maps acabou; a importação de Santa Rita (avaliações) ficou para depois (usuário).
10. ✅ Link de confirmação para o dono (20/11): mudança 036 (confirmacao_links: hash do token, aberto/usado/resultado;
    confirmar_fila). inc/confirmacao.php: confirmacao_criar_link() (token 16 bytes, vale 60 dias), mensagem pronta de
    WhatsApp (WhatsApp ou celular do comércio). publico/confirmar.php?c=...: sem conta; "Está tudo certo" confirma na hora
    (confirmado_por = 'dono'); "Corrija aqui" (telefone, WhatsApp, endereço, bairro, horário) vira alteração pendente sem
    acesso de dono ("Link de confirmação" em Pendências) e também confirma; avisa os admins no celular; convite para os planos.
    Fotos e descrição continuam no plano (regra do negócio). Botão "💬 Mandar link de confirmação ao dono" em
    /admin/comercio.php. Selo: "Dados confirmados pelo dono em mm/aaaa" (ficha) e "Confirmado pelo dono" (cartão).
11. ✅ /admin/confirmar.php "✅ Confirmar fichas" (20/11, no menu Comércios): escolhe a cidade, mostra um comércio por vez
    (fila: a confirmar com contato, ordem GOOGLE_PRIORIDADE_AREAS e mais conhecidos), barra da meta (META_CONFIRMADAS 50),
    Ligar/WhatsApp/Mapa/Ver ficha/Editar tudo, roteiro da ligação, correção rápida (telefone, WhatsApp, endereço, bairro,
    horário; campo que não veio não muda) e botões Confirmado / Mandar link (volta em 3 dias) / Não atende (volta amanhã) /
    Pular (1 h) / Fechou (status pausado, sai da fila). Testado com fichas de Aguaí; dados de teste desfeitos.
11b. ✅ Tags que recolhem (21/11, pedido do usuário: no celular a lista de tipos ficava enorme, ex. Saúde em Poços com 61):
    web_chips() em inc/web.php mostra as 8 primeiras (as com mais comércios) e o botãozinho "+ Mais tipos (N restantes)" / "− Menos tipos"
    (details/summary, sem JavaScript; todos os links continuam no HTML). Usado nos tipos da área, no "Veja também" e no
    "Mais procurados" da cidade. CSS v=53 (sem a caixa e o "+" amarelo do details geral do site, pedido do usuário).
12. 🟡 App passado para o Localiza Fácil no código (20/11, pedido do usuário): app.json name "Localiza Fácil", versão
    1.14.0, texto da localização; 14 arquivos de src/ ("Acha Fácil(!)" -> "Localiza Fácil", Abertura e Cabecalho com o
    nome novo; Marca 21 px e traço tamanho*5), todos os endereços -> https://localizafacilapp.com.br; ícones novos
    (icon.png fundo verde + símbolo com contorno, android-icon-foreground com margem do ícone adaptável, splash-icon,
    favicon, logo) a partir de assets/localiza/simbolo-contorno.svg; antigos em /var/lib/guia-novo/backups/app-icones-acha.
    MANTIDOS: pacote br.com.fsadesigner.achafacil, slug acha-facil e projectId do EAS (mesmo app na Play, sem perder o
    teste) e o scheme achafacil:// (o servidor aceita). Falta: gerar o build no PC DEPOIS do domínio no ar (o app chama
    https://localizafacilapp.com.br/api) e trocar nome/ícone/descrição na Play Console.
    21/11 (pedido "gerar o apk e aab"): build no PC preparado — .gitignore completo (credentials.json, credentials/,
    saida/, /android, *.jks fora do git; antes só ignorava node_modules), gerar-local.ps1 gera saida\localiza-facil-*.aab/.apk,
    olha os .aab do ..\acha-facil\saida para o versionCode e publica o APK em /var/www/guia-novo/servidor/publicar-apk.sh.
    21/11 (pedido "mude os nomes e as informações" da ficha da Play): imagens novas em assets/loja — destaque-1024x500.png
    (destaque.py, símbolo com lupa), icone-512.png e capturas/ (telas.py com "Localiza Fácil" e "Mais de 18 mil comércios
    em 5 cidades", dados da API de 21/11); textos e links da ficha em docs/lojas.md seções 1 e 2.
13. 🟡 Cadastros trazidos do Acha Fácil (20/11, pedido do usuário: "admin igual ao do Acha Fácil", opção Cadastros):
    contas (16, mesmos números), sessões do app, aparelhos/avisos, cupons, pedidos/pagamentos das 5 cidades (13 de 16),
    eventos_mp, acessos de dono (7), alterações, oferta da Agnes, avaliações, favoritos, suporte e pedidos de informação
    das 5 cidades. NÃO trazidos de propósito: números (contatos, entradas, aparições, vistas, buscas, registro_admin,
    notificações enviadas). A conta de teste localizafacilapp@gmail.com virou o nº 1000; o admin 4 "Acha Fácil"
    virou "Localiza Fácil" com localizafacilapp@gmail.com (entra no admin pelo Google). Backup antes:
    /var/lib/guia-novo/backups/guia_novo-antes-cadastros.sql.gz. Falta: avisar cada dono/cliente na hora do lançamento.

## Fase 2 — Confirmar fichas (usuário + equipe; contínuo, não trava o lançamento: as ondas já levam fichas ao Google)
14. ⬜ Meta: 50 a 100 fichas confirmadas por cidade, começando pelos mais procurados ("Quem chamar"). Confirmadas entram no Google fora da fila.
15. ⬜ Prioridade: comércios com mais visitas no Acha Fácil, mais avaliações no Google, e os que já pediram informação.
16. ⬜ Cada ficha confirmada com algo próprio: horário, foto, descrição, WhatsApp conferido ou oferta.

## Fase 3 — Lançamento
17. ✅ Acha Fácil fechado (20/11, pedido do usuário): noindex em tudo; guia público (inicial, cidades, fichas, sitemaps,
    incluir, APK) virou a página "O Acha Fácil agora é Localiza Fácil → conheça" (acha-facil/servidor/publico/fechado.php,
    link comum, SEM redirecionar; inicial 200, resto 410). Só admins usam o admin; api/, google/, painel/, planos,
    termos e privacidade continuam (o app em teste ainda usa). Passo 120 do docs do acha-facil. O ativar.sh troca o link
    do aviso para https://localizafacilapp.com.br/.
18. ✅ LANÇADO em 20/11/2026 ~21h (lancar.sh, pedido do usuário): sem_google false, bloco SEM_GOOGLE tirado do .htaccess,
    robots.txt com Disallow /confirmar.php. 1ª onda começou 20/11 ($DADOS/google-ondas.json): no sitemap São João 102 fichas
    + 13 categorias, Poços 101 + 15, Vargem 101 + 13, Aguaí 100 + 13, Santa Rita 16 + 3, + 5 páginas de cidade (~490 URLs).
    Conferido: inicial, cidade e fichas da onda sem noindex; ficha fora da onda com noindex; admin e confirmar.php fora.
    Search Console (20/11): propriedade "Prefixo do URL" https://localizafacilapp.com.br/ (conta localizafacilapp@gmail.com),
    verificada pelo ARQUIVO publico/google1e88fb9a9da291bf.html (NÃO remover); sitemap.xml enviado e "Processado"
    (Googlebot leu às 20:48; os das cidades vêm depois).
    Favicon (21/11): o publico/favicon.ico da RAIZ ainda era o do Acha Fácil (o Googlebot-Image pegou em 20/11 21:04);
    trocado pelo novo (16/32/48) e favicon.png 192x192 com sizes (o Google pede múltiplo de 48). Backup do antigo em backups/.
    Cron (20/11): /etc/cron.d/guia-novo roda google-visitas.php de hora em hora (minuto 23) para /admin/google.php
    (antes mostrava "nunca" porque não havia cron). Avisos e relatório mensal continuam no cron do acha-facil.
19. ⬜ Publicar o app nas lojas.
20. ⬜ Instagram por cidade desde o 1º dia; cada comerciante confirmado recebe o link da ficha para divulgar.

## Fase 4 — Crescer sem cair de novo
21. ⬜ Conferência semanal: Search Console + registros do servidor.
22. ⬜ Ondas semanais rodando sozinhas (passo 7); pausar em /admin/google.php se o Search Console mostrar queda; aumentar GOOGLE_ONDA se for bem.
23. ⬜ Cidade nova: no máximo 1 ou 2 por mês, e só com as anteriores indo bem no Google.
24. ⬜ Depois de uns 3 meses no ar, decidir se o achafacilapp.com.br sai do ar de vez.
25. ✅ E-mails pelo site (21/11, pedido do usuário; escolheu Gmail): inc/email.php manda pelo localizafacilapp@gmail.com
    (SMTP smtp.gmail.com:465 com senha de app; config smtp_usuario/smtp_senha, opcional email_limite_dia = 450). Tudo
    entra na fila (mudança 037: emails, emails_lotes, emails_descadastro) e enviar-emails.php (cron de minuto em minuto,
    www-data, log /var/log/guia-novo-emails.log) manda 20 por minuto até 450 em 24 h. /admin/emails.php (Pessoas > E-mails):
    escrever para donos (pedidos com e-mail, por cidade), contas do app ou um e-mail; {nome}; teste para si; histórico.
    Automáticos: plano pago (Básico e 1ª confirmação da assinatura, com o link da assinatura.php?c= = acesso ao painel),
    alteração aprovada/recusada (com motivo), resposta do suporte. /contato.php (Fale conosco no rodapé, sem login, 3 por
    IP por hora, Responder vai para quem escreveu). /descadastrar.php (link e List-Unsubscribe one-click; só para os da
    equipe). Senha de app posta pelo usuário em 21/11 (precisou ligar a verificação em duas etapas antes); 1º teste enviado 21/11 10:08.
    21/11: lista "E-mails cadastrados" no /admin/emails.php (donos + contas do app, um por e-mail, com comércio, desde
    quando e botão Escrever que preenche "Um e-mail só") e ?baixar=csv (planilha com ; e BOM para o Excel).
    21/11: caixinhas na lista (e "marcar todos") ligadas ao formulário (atributo form): público "escolhidos" = só e-mails
    que estão na lista e recebem (endereço inventado no POST é ignorado).
26. ✅ Avisos no celular voltando (21/11, "o site não está mandando notificação"): expo_enviar() mandava "data": [] quando o
    aviso não tinha dados (ex.: admin > Pessoas > avisar) e a Expo recusava o lote inteiro com 400. Agora vai {}.
    Teste para a conta 1: dos 3 aparelhos, 1 recebeu; 2 são de instalações antigas (recibo DeviceNotRegistered do FCM),
    que o código só tira quando o erro vem na hora, não no recibo. Limpeza pelos recibos (cron) ficou para o usuário decidir.
27. ✅ Páginas visitadas pelo Google, uma por uma (21/11, pedido do usuário): google-visitas.php (cron de hora em hora)
    guarda em visitas.json 'paginas' => caminho => primeira/última visita, vezes e código HTTP (só conta visita depois da
    última guardada, porque relê o registro); fim do /admin/google.php com abas Fichas / Cidades e páginas / Mapas / Arquivos.
28. ✅ Origem "Site: veio do Acha Fácil" (21/11, pedido do usuário): origem_do_referer() devolve 'acha_facil' para
    achafacilapp.com.br (antes caía em outros_sites); aparece no filtro de /admin/entradas.php e nos números. As 6
    entradas de 21/11 (todas pelo aviso do Acha Fácil, conferidas no registro do Apache) foram passadas para acha_facil.
29. ✅ Buscas só de gente de fora (21/11, pedido do usuário): as 4 buscas de 21/11 eram 3 do teste automático da Google
    Play (108.177.24.188, okhttp) e 1 de um admin pelo site; apagadas. e_robo() agora pega app (okhttp) vindo de IPs do
    Google (vale para buscas, visitas e toques); busca_da_equipe() (inc/busca.php) não grava busca de admin (conta Google
    de admin no app ou no site, ou sessão do admin aberta).

30. ✅ Robô no Localiza Fácil (21/11, pedido do usuário): a cópia em scripts/robo apontava para achafacilapp.com.br.
    Agora rodar-cidades.ps1 -Existentes roda só as 5 cidades do Localiza (pasta D:\robo-listas-localiza, separada da
    do Acha Fácil); enviar-listas.ps1 e robo-config.exemplo.json usam localizafacilapp.com.br. Lista sobe por
    /admin/importar.php (cai em Novidades, nunca publica sozinha); chave do robô (robo-enviar.php) ainda não gerada.
    Objetivo: melhorar as fichas que já existem, sem cidade nova.
31. ✅ Números sem robôs e sem a equipe (21/11, pedido do usuário: "retirando todas as entradas dos admins"). No registro do
    Apache, das 82 entradas de 21/11, 70 eram robôs (varreduras atrás de .env/wp-includes, servidores Amazon/Hetzner,
    rastreador do Facebook) ou admins. As 17 fichas abertas, os 3 contatos e quase todas as aparições até 9h29 eram do
    teste da Google Play (108.177.24.188), e as visitas "pelo Google" das 10h21 e 18h35 eram de admin.
    - Entrada no site só conta quando a página abre num navegador de verdade: registrar_entrada_site() põe um <script>
      antes de </body> (ob_start) que chama api/entrada.php com os dados assinados (entrada_sinal, vale 2 h). Ficha aberta
      no site também só conta pelo script (visita_adiada_js para toda visita, não só pré-carregamento). Pré-carregamento
      do Chrome só conta quando a pessoa abre a página (pre = 2); pre = 1 não aparece mais.
    - nao_contar() = e_robo() || da_equipe(), usado em entradas, visualizações, toques, aparições e buscas
      (busca_da_equipe() agora chama da_equipe()). Admin = sessão do /admin, conta de admin no app ou no site, cookie
      lf_equipe (posto em toda página do /admin por exigir_admin -> marcar_equipe(), vale 1 ano) ou IP que abriu o /admin
      nas últimas 3 h (dados_dir/equipe-ips.json; o IP do app não é guardado porque a rede do celular é dividida).
    - Limpeza de 21/11 (cópia antes em scratchpad/backup-numeros-21-11.sql): ficaram 10 entradas (4 Acha Fácil, 2 direto,
      4 pré-carregamentos do Google), 1 visualização (Agnes Veterinária, início do app) e aparições do início estimadas
      (4 de 15 aberturas eram de gente). 20/11 não foi mexido.
32. ✅ Números e "De onde vêm" numa página só, mais fácil de ler (21/11, pedido do usuário). /admin/numeros.php refeito:
    filtros em botões (período Hoje/7/30/90, cidade, origem: Tudo/App/Site/Google/outra) que valem para a página toda;
    4 cartões (chegaram ao site, apareceram em listas, fichas abertas, contatos) com seta e % contra o período anterior e
    linha de tendência; "O caminho até o comércio" separado em app (apareceu -> abriu -> chamou) e site (chegou -> abriu
    -> chamou); gráfico dia a dia (cada dia abre entradas-dia.php; "ver em tabela") ou hora a hora em "Hoje" com ontem
    ao lado; de onde vêm as fichas abertas (app x site) e como chegaram ao site, com clique que filtra a página;
    cidades, áreas, 10 comércios mais abertos, tipos de contato, horários de pico, páginas de entrada; no fim a tabela
    de todas as fichas (área, tipo, plano, só abertas, CSV, páginas) e "Como ler estes números". /admin/entradas.php
    redireciona para cá; menu Números > "Números e de onde vêm".
33. ✅ Aviso de avaliação (21/11, pedido do usuário). inc/avaliacao-aviso.php, chamado por api/avaliar.php (app e site usam
    o mesmo endereço): o dono recebe aviso no celular (contas do app dos pedidos do comércio: pago, painel liberado ou
    cadastro aprovado) e e-mail (o do pedido ou o da conta Google), com estrelas, comentário e link da ficha; os admins
    recebem aviso no celular, que abre a ficha no app. Avaliação editada só avisa se mudou nota ou comentário, e a
    mesma pessoa na mesma ficha só avisa de novo depois de 10 min (dados_dir/avaliacoes-avisadas.json). O dono
    avaliando a própria ficha não recebe. Ficha sem dono: o aviso dos admins diz "comércio sem dono cadastrado".
34. ✅ Estrela nova aparecendo nas listas do site na hora (21/11, "avaliação nova não aparece na pesquisa"). O banco e a
    busca (app e site) já estavam certos; as páginas de cidade e área do site ficam prontas por até 1 h (web_cache) e
    a avaliação não refazia. recalcular_nota() agora chama web_cache_limpar(). Achado junto: a Studio Movimento Fit
    está duplicada (4557 com foto e avaliação; 45805 sem foto nem telefone, importada em 11/11), as duas aparecem na busca.
35. ✅ Botão "Compartilhar" no site no lugar de "Compartilhar no WhatsApp" (21/11, pedido do usuário). No celular abre o
    menu do próprio celular com a imagem da ficha no formato Stories (publico/story.php + servidor/story-imagem.py,
    1080x1920 JPG com foto, nome, tipo, cidade, estrelas e o site; guardada em dados_dir/story/ e refeita quando a ficha
    muda), então aparecem WhatsApp (conversa ou status), Instagram (Direct ou Stories) e os outros apps; a legenda leva
    "Olha esse lugar" + link. No computador (ou se o celular recusar) abre um menu: WhatsApp, Facebook, imagem para
    Stories e Status, copiar link. Conta como 'compartilhar' só quando compartilha ou escolhe uma opção.
    App: já abria o menu do celular, mas só com texto (Stories do Instagram precisa de imagem): falta versão nova.
36. ✅ Compartilhar com imagem também no app + link copiado para o Stories (21/11, pedido do usuário).
    - Instagram não deixa nenhum site/app pôr link clicável no Stories sozinho (só o adesivo "Link", que a pessoa põe).
      Então, ao compartilhar com imagem, o link vai para a área de transferência e aparece a dica "toque no adesivo
      Link e cole" (site: aviso verde embaixo; app: aviso na tela). WhatsApp com imagem também perde o texto: cola na legenda.
    - App 1.15.0 (src/compartilhar.ts): o botão Compartilhar pergunta "Com imagem (Stories e Status)" ou "Só o link
      (conversa)". Com imagem baixa story.php e abre o menu do celular (expo-sharing). FALTA no PC:
      npx expo install expo-sharing expo-file-system expo-clipboard, depois gerar e testar o app.
37. ✅ Contagem de entradas: volta do login do Google não conta mais como chegada nova "pelo Google" (accounts.google.com
    era lido como Google e a mesma pessoa contava 2x ao entrar para avaliar); story.php recusa robôs e está no robots.txt
    (o ClaudeBot pedia centenas de imagens, cada uma roda o Python). Limpeza de 21/11: tiradas 2 duplicadas do login e 1
    robô da Amazon (54.70.53.60, navegador automático que roda JavaScript); apagadas as 66 imagens geradas por robô.
38. ✅ "Não achou o seu negócio? Inclua o seu negócio de graça" no topo da página inicial, logo abaixo da busca e de
    "Grátis. Não precisa criar conta" (21/11, pedido do usuário; antes só no fim da página e na busca). Leva a /incluir.php.
39. ✅ Topo do site no celular sem cobrir a marca (21/11, pedido do usuário; com admin logado "Baixar o app" ficava por cima
    de "Localiza Fácil"): até 760 px a marca fica em duas linhas (Localiza / Fácil), "Baixar o app" vira "📲 App" e
    "Administração" vira só ⚙️ (texto inteiro no computador). Tirado "Grátis. Não precisa criar conta para procurar." da inicial.
40. ✅ E-mail do comércio (22/11, pedido do usuário, opções 1 e 2). Nenhuma das 18.315 fichas tinha e-mail (o Google
    Maps não fornece). Campo profissionais.email agora: em "Inclua o seu negócio" (opcional), no painel do dono (também
    no Grátis, passa pela conferência como os outros) e na edição do admin (precisava, senão salvar apagava). Validado
    com email_valido(). Na ficha: botão "E-mail" no site (mailto, assunto "Contato pelo Localiza Fácil") e linha
    "E-mail" no app 1.15.0; o toque conta como contato 'email' (mudança 038 no enum de contatos, já aplicada).
41. ✅ iFood e 99Food nas áreas de comida (22/11, pedido do usuário). Mudança 039 (profissionais.ifood e food99, contatos
    'ifood' e 'food99'), já aplicada. Só Alimentação e Mercados e bebidas (AREAS_COMIDA, e_area_comida()). Campos em
    "Inclua o seu negócio" (aparecem ao escolher área de comida), no painel do dono (também no Grátis, com conferência) e
    no admin. link_delivery() aceita só ifood.com.br / 99app.com / 99food, tira o rastreio (?utm, ?share_media) e recusa
    gestor de pedidos e página inicial. Ficha: botões "Pedir no iFood" (vermelho) e "Pedir no 99Food" (amarelo) no
    site e linhas no app 1.15.0; o link abre o app deles se estiver instalado; o toque conta como contato.
    Os 24 comércios que tinham iFood/99 no "site" (vindo do Google): 22 passaram para o campo novo, 2 tiveram o site
    tirado (gestor de pedidos do iFood; só "99app.com"); 33056 "00 Marmitas" ficou como estava (link é da Mr Pincho
    Espetaria). importar-leads.php faz o mesmo sozinho daqui para frente.
42. 🧪 Cardápio em aba (22/11, TESTE para o usuário aprovar). Mudança 040 (profissionais.cardapio, JSON com seções e itens:
    nome, desc, preco, destaque), já aplicada. Ficha do site: abas "Informações | 🍔 Cardápio (N itens)", seções em
    pílulas, preço com pontilhado, selo "Mais pedido", botões de pedir (WhatsApp, iFood, 99Food); #cardapio abre direto.
    Prévia da equipe: ficha fora do app (pausada) abre só para admin (web_ficha_previa, noindex). Ficha de teste 103616
    "Lanchonete Exemplo (teste do cardápio)", pausada, São João:
    https://localizafacilapp.com.br/sao-joao-da-boa-vista/c/lanchonete-exemplo-teste-do-cardapio-103616#cardapio
    Ainda NÃO tem: tela para o dono/admin montar o cardápio, app, plano. Se o usuário não gostar: apagar a ficha 103616.
43. 🧪 Catálogo por segmento (22/11, TESTE, "como adequar a cada segmento"). O cardápio virou catálogo que muda de cara
    pelo tipo/área (CATALOGO_MODELOS, catalogo_modelo() em inc/web.php): comida 🍔 Cardápio, roupas 👕 Produtos, mercado
    🛒 Ofertas (com validade), bebidas 🍺 Bebidas (aviso +18), autopeças 🔧 Peças (aviso de compatibilidade), farmácia
    💊 Produtos (não anuncia medicamentos: só serviços, higiene e beleza), ótica 👓 Produtos (lentes pela receita).
    Itens ganharam: preco_de (de/por), a_partir, unidade (/kg, /fardo), etiquetas (tamanhos, cores, carros); preço 0 =
    "Grátis". Fichas de teste pausadas (prévia só da equipe), São João: 103616 lanchonete, 103617 moda, 103618
    supermercado, 103619 adega, 103620 autopeças, 103621 farmácia, 103622 ótica. Se não aprovar: apagar 103616–103622.
44. ✅ Ajustes do catálogo (22/11, pedido do usuário): só Destaque em dia tem catálogo; a aba só aparece com pelo menos
    1 item; tirada a contagem de itens da aba. Na prévia da equipe (fichas de teste, sem Destaque) a aba aparece com o
    aviso "na ficha de verdade só para Destaque". Ainda falta a tela para o dono montar o catálogo e o app.
45. ✅ Catálogo completo (22/11, pedido do usuário: "pode executar todos os passos"; lembrete semanal por celular e e-mail).
    inc/catalogo.php (modelos por segmento, ler/salvar/indexar, API, busca, pedidos por item); mudança 041
    (catalogo_busca, catalogo_itens, catalogo_em; tabela catalogo_pedidos), já aplicada.
    1) Busca acha itens do catálogo (só Destaque): BUSCA_CAMPO_CATALOGO; cartão mostra "Tem: X-Tudo" (site "Cardápio: X-Tudo").
    2) "💬 Pedir" em cada item: WhatsApp já escrito "Vi no Localiza Fácil: X (R$ Y). Ainda tem?"; api/item.php conta o
       item (catalogo_pedidos) e um toque no WhatsApp; "Mais pedidos pelo WhatsApp (30 dias)" no editor do dono.
    3) Foto opcional por item (600 px, quadrada). 4) "Atualizado em dd/mm" no topo.
    5) Editor /painel/catalogo.php (dono Destaque; admin por ?id= ou "catálogo" em Comércios > editar): + seção, + item,
       subir/descer, apagar, campos por segmento (tamanhos/cores, serve em carros, unidade, validade). Publica na hora.
    6) Primeira vez começa com as seções sugeridas do segmento. 7) "Esgotado" (fica riscado, sem Pedir).
    8) "Ofertas válidas até" (catálogo) e "Oferta até" (item): vencido some da ficha na hora e da busca no
       catalogo-diario.php (cron 3h17). 9) catalogo-semanal.php (cron segunda 10h23): Destaque com dono recebe aviso no
       celular + e-mail ("Seu cardápio está em dia?" / convite para montar); --teste só lista.
    10) Selo "🍔 Cardápio" no cartão (site e app) e, sem catálogo nos segmentos que costumam ter, "Cardápio 🔒 Pedir"
       (pedidos_info tipo 'catalogo'; o dono vê "X pessoas pediram para ver seus produtos").
    App 1.15.0: abas Informações | Catálogo (src/componentes/Catalogo.tsx), Pedir por item, selo e "Tem:" no cartão,
    trancado do catálogo. Sintaxe conferida com esbuild; falta o typecheck e o teste no celular (PC).
46. ✅ Testes feitos do próprio servidor não contam (22/11): as 40 aparições "busca" de 22/11 eram um teste meu
    (curl fingindo celular, 02:08) e a busca "Lanchonete Exemplo"; apagadas. e_robo() agora recusa o IP do próprio
    servidor (SERVER_ADDR, 127.0.0.1): vale para entradas, aberturas, toques, aparições e buscas.
47. 🧪 Pedido de vários itens pelo WhatsApp, "tipo iFood" (22/11, TESTE na ficha 103616). Só no site por enquanto e só
    nos segmentos com 'carrinho' (comida, mercado, bebidas). Cada item: "+ Adicionar" e depois − n +; barra fixa
    "🛒 Ver pedido · N itens · R$ X"; janela com os itens (muda quantidade), total, retirar ou entregar (endereço
    obrigatório), pagamento (Pix, dinheiro com troco, cartão), nome e observação; "Enviar pedido pelo WhatsApp" abre o
    WhatsApp do comércio com a lista, o total (sem a taxa de entrega) e os dados. Carrinho guardado no celular por
    ficha; nome e endereço guardados para o próximo pedido. Item sem preço fixo ("a partir de") vai como "a confirmar".
    api/item.php recebe a lista inteira (cada item conta; 1 toque no WhatsApp). Na prévia sem WhatsApp abre
    wa.me/ para escolher o contato. Testado com jsdom (fluxo completo, mensagem, contagem). Falta: app e aprovação.
48. ✅ Um pedido por loja (22/11, pedido do usuário). O carrinho é um só no celular (lf_carrinho, guarda a loja). Com
    pedido aberto numa loja, a outra mostra "Você tem um pedido aberto em X" e, ao tentar adicionar, a janela
    "Limpar o pedido?" (Limpar pedido e adicionar / Voltar ao pedido de X / Cancelar); o item só entra depois de
    limpar. Ficha de teste 103616 com o WhatsApp do usuário (19992302598) para testar o pedido de verdade.
    Testado com jsdom (duas lojas: aviso, janela, cancelar, limpar e adicionar, 2º item direto).
49. ✅ Pedido de vários itens no app (22/11, pedido do usuário: "ficou perfeito, pode implantar no app"), app 1.15.0.
    src/carrinho.ts (um pedido por vez, de uma loja, guardado no celular; mensagem igual à do site, sem emoji),
    src/componentes/Pedido.tsx (barra "Ver pedido - N itens - R$ X" e janela: itens com - +, total, retirar ou entregar,
    pagamento Pix/Dinheiro com troco/Cartão, nome, observação, "Enviar pedido pelo WhatsApp", esvaziar), Catalogo.tsx
    ("Adicionar" e - n + em cada item; trocar de loja pergunta "Limpar o pedido?": Cancelar / Voltar ao pedido / Limpar e
    adicionar; aviso de pedido aberto em outra loja). API: catalogo.carrinho, catalogo.whatsapp, item.precoNum;
    registrarPedido() conta todos os itens. Prévia da equipe também no app: api/profissional.php abre ficha fora do app
    para conta de admin (catálogo como Destaque). Administração do app: "Abrir ficha pelo número" (ex.: 103616).
    Testes: sintaxe (esbuild), lógica do pedido em node, API como visitante (404) e admin (catálogo com carrinho).
50. ✅ Catálogo/cardápio no plano Destaque (22/11): planos.php e app (planos.tsx) listam cardápio/catálogo com preços e
    fotos, pedido de vários itens no WhatsApp (comida, mercado, bebidas) e itens na busca; termos.php ganhou o item do
    catálogo (venda é do comércio; Destaque vencido = catálogo some, mas fica guardado). E-mail modelo para lanchonetes
    (enviar por Admin > E-mails > Um e-mail só).
    Ficha de teste 103623 "Lanchonete Exemplo 2 (teste de pedidos)": cópia da 103616 (mesmo cardápio), pausada, só
    admin vê, pedidos para o WhatsApp 19992799811. NÃO APAGAR: fica pausada para futuros testes (pedido do usuário).
51. ✅ Aviso de avaliação (22/11): conferido que o aviso da avaliação da Sr Burgers saiu (e-mail ao dono enviado; aviso
    aos admins disparado). 2 aparelhos mortos do admin removidos. Registro de cada aviso no celular em
    /var/lib/guia-novo/avisos-enviados.log (últimos 500).
52. ✅ Robô com Chrome antigo (22/11): 3 entradas de 22/11 (10:58, 11:16, 11:30; servidores OVH, Chrome 102 no Windows,
    entrada mandada de outro IP) apagadas; e_robo() trata Chrome/Edge abaixo do 120 como robô.
53. ✅ Limpeza dos números (22/11, pedido do usuário): 20/11 (lançamento) apagado inteiro (robôs de domínio novo, testes
    e admin; nenhum contato real); 21/11 17:26 (4 pré-carregamentos do Chrome vindos do Google) e 22/11 13:24 (robô Hetzner
    com Chrome 131) apagados; limite subiu para Chrome/Edge < 140. Cópia antes: /var/lib/guia-novo/backup-numeros-20261122-1818.sql.

## Nunca fazer
- Subir milhares de fichas de uma vez para o Google (usar as ondas).
- Redirecionar o domínio antigo para o novo.
- Ter as mesmas páginas abertas para o Google nos dois domínios ao mesmo tempo.
- Publicar dados do Google Maps como se fossem nossos.
- Pedir indexação em massa no Search Console.
54. ✅ Nome da marca "Localiza Fácil App" (22/11, pedido do usuário). Site: títulos das páginas ("... | Localiza Fácil App"),
    título da inicial, WebSite/Organization para o Google (nome "Localiza Fácil App", alternativo "Localiza Fácil"),
    og:site_name e application-name, 1º item da trilha, rodapé e e-mails (remetente e rodapé). O topo continua
    "Localiza Fácil" (cabe no celular) e os textos corridos ("no Localiza Fácil") ficaram como estavam. App: o nome embaixo
    do ícone continua "Localiza Fácil" (app.json; o Android corta nome longo); na Play o nome é "Localiza Fácil App" (docs/lojas.md).
55. ✅ Ficha com mais conteúdo próprio (22/11, pedido do usuário: subir a nota da ficha de 4 para 6–7; itens A, B, C, D, F e E).
    A) Menos texto repetido: caixa "Este comércio é seu?" curta (dados públicos · informação errada · tirar numa linha só),
       "Faltam nesta ficha" mais curto, avaliar sem login em 1 frase, sem o "Leve o Localiza Fácil no bolso" na ficha.
    B) Vizinhos de áreas diferentes (web_perto, inc/web.php): com ponto exato (geo_origem 'google', 3.078 fichas) "Perto de X"
       com a distância (até 1,5 km); senão "Também na Av. X" com os da mesma rua pelo número mais perto (web_rua_numero).
       ATENÇÃO: geo_origem 'rua' é UM ponto para a rua inteira (11.633 fichas em 1.812 pontos): nunca usar para distância.
    C) "Localização": "Fica no bairro X, a 2,5 km do centro de Y. No bairro, o Localiza Fácil tem N comércios" (km só com
       ponto exato; centro = cidades.lat/lng). Sem horário, a coluna Horário some ("Não informado" repetia o quadro Faltam).
    D) Descrição para o Google só com o que a ficha tem (bairro, endereço, WhatsApp/telefone, "Veja o horário" só com horário).
    F) /admin/confirmar.php: fila começa pelas fichas que já estão no Google (selo "🌐 já está no Google").
    E) "Sobre (do site do comércio)": mudança 042 (profissionais.sobre_site/sobre_site_url, tabela sobre_site), já aplicada.
       servidor/sobre-do-site.php lê a página inicial do site próprio (meta description), respeita robots.txt, pula
       Facebook/Instagram/Linktree/iFood/gov.br etc., grava como pendente. Admin > Comércios > "🌐 Sobre pelo site"
       (/admin/sobre-site.php): aprovar (corrige antes), recusar, tirar da ficha; aba "Sites que não abrem" com
       "Tirar o site da ficha". Descrição do dono tem prioridade. 1ª leitura: as 242 fichas no Google com site (22/11).
       Falta: mostrar o sobre_site no app.
56. ✅ Revisão dos "Sobre pelo site" (22/11, pedido do usuário: aprovar todos e resumir os grandes no tamanho do exemplo
    da Perfumaria Emy, ~180 letras). Dos 201 pendentes: 125 aprovados (resumidos, média 95 letras, máx. 178, só com o que
    o site diz; tirados "Agende agora", "Confira!") e 76 recusados com o motivo: texto da plataforma (MenuDino, Cardápio
    Web, Meu Carrinho, encurtador, software), de outra empresa (CITUR na cachoeira/café/mercado, Partage na Polo Wear,
    Oral Lite na NioClinic, Germânica de Campinas), texto de rede igual em várias fichas (Drogal 7, San Michel 5, Magalu 5,
    Ipiranga 3, modelo "Supermercados Online" em 4 mercados...) e fichas duplicadas (Forte Mix 1478, Art Pel 34962,
    Cervejaria Gonçalves 34479, Pizza na Roça 35132: aprovado só na outra). Registro em registro_admin (admin NULL).
    Cópia antes: /var/lib/guia-novo/backups/antes-sobre-site-20261122.sql. Descrição do Google corta o Sobre em palavra
    inteira (web_corte_palavra, 150 letras).
57. ✅ Recusados podem ser aprovados (22/11, pedido do usuário: "alguns estão certos, vou verificar todos"). Em
    /admin/sobre-site.php, aba Recusados: mostra o motivo, o texto em caixa editável e "✅ Aprovar" (vai para a ficha na
    hora). Todas as abas com páginas de 100 (?pagina=), e aprovar/recusar volta para a mesma página.
58. ✅ Aprovar sem recarregar (22/11, pedido do usuário: "está demorando atualizando toda hora"). /admin/sobre-site.php:
    Aprovar, Recusar, Tirar da ficha e Tirar o site mandam por fetch (ajax=1, resposta JSON em sobre_resposta()); o
    quadro fica verde/cinza com o resultado e some em 1,5 s; o número da aba desce. Ctrl+Enter na caixa = Aprovar.
    Sem JavaScript continua funcionando como antes. Tirado o web_cache_limpar() de cada clique (a ficha não fica em
    cache e as listas não mostram o Sobre).
59. ✅ 2ª revisão dos "Sobre pelo site" (23/11, pedido do usuário: aprovar todos e resumir os grandes no tamanho da Emy).
    O usuário rodou o robô em todas as fichas com site (--todas): 1.214 pendentes. 810 aprovados (783 resumidos, média
    72 letras, máx. 149; 27 mantidos como estavam) e 404 recusados com motivo: plataforma/site de terceiro (MenuDino,
    Brendi, Cardápio Web, encurtadores, Cliquei Achei, Trinks...), texto genérico de rede igual em várias fichas
    (Correios, Drogal, Ipiranga, Pague Menos, Cacau Show, igrejas nacionais...), outra empresa/cidade, sem informação
    (menu, aviso de site novo) e fichas duplicadas. Total no ar: 1.036 fichas com Sobre. Recusados podem ser aprovados
    na aba Recusados (passo 57). Cópia antes: /var/lib/guia-novo/backups/antes-sobre-site-2-20261123.sql.gz.
60. ✅ App 1.16.0 com o conteúdo próprio da ficha (23/11, pedido do usuário; a 1.15.0 já foi testada por ele).
    api/profissional.php manda sobreSite/sobreSiteDe (Sobre do site, só sem descrição do dono), localizacao (web_local_texto)
    e perto {titulo, itens: id, nome, tipo, icone, cor, onde} (web_perto: "a 150 m" ou "nº 1935"). Tela da ficha
    (src/app/profissional/[id].tsx): seção Sobre com "Do site do comércio: x", Localização e a lista de vizinhos (toque
    abre a ficha, origem 'perto'); o "Pedir detalhes" some quando tem Sobre do site. app.json 1.16.0. Apps antigos ignoram.
    Não deu para conferir a sintaxe com esbuild na VPS (download bloqueado): conferir no PC com npx tsc --noEmit.
61. ✅ Robô de horário pelo site (23/11, pedido do usuário: "pode criar o robô que eu já rodo"). Mudança 043 (tabela
    horario_site), já aplicada. inc/site-robo.php (comum aos dois robôs: baixar, robots.txt, limpar; e horario_extrair:
    schema.org openingHoursSpecification/openingHours ou texto "Segunda a sexta, das 8h às 18h", "SEG-SEX 08:00 - 18:00",
    "Domingo fechado", almoço "8h às 12h e 14h às 18h" vira 8h às 18h, dia a dia "Seg: 11h-23h | Ter..." vira o mais comum
    de seg-sex; "07h às 21h - segunda a sábado" só quando o outro jeito não acha). servidor/horario-do-site.php: só fichas
    SEM horário, pula sites que o robô do Sobre viu fora do ar, tenta também a página de contato. Admin > Comércios >
    "🕒 Horário pelo site" (/admin/horario-site.php): trecho do site + campos já preenchidos para corrigir, Aprovar/Recusar
    sem recarregar, "Tirar da ficha"; nunca troca horário que a ficha já tem (só marcando "Trocar"). Teste com 15 sites:
    3 com horário (Big Bom, Pizza na Roça, Ollivia).
62. ✅ Revisão dos horários pelo site (23/11, pedido do usuário: "verifique esses horários e aprove o que achar correto").
    O robô (passo 61) leu 2.450 sites: 547 com horário, 1.888 sem horário escrito, 15 fora do ar. Dos 547: 420 aprovados
    (4 corrigidos: Chaveiro Delta 24 h; "18h 12" e "14h 08" eram 18h e 14h; Tintas MC pelo texto do próprio site) e 127
    recusados: central de rede nacional (Drogal, Farmais, Ipiranga/AmPm, Unimed, Drogaria São Paulo/Pacheco, Sicoob,
    Ultragaz, Cometa, UNINTER...), site com várias lojas misturadas (Big Bom, Via Mondo, Toyota, Campinas Celulares,
    Boulevard), outra cidade, só da manhã ou estranho, "24h" de advogado/imobiliária, visita de hospital, restaurante de
    hotel, e horário dia a dia muito diferente (Estética Nathalia, Physical). Fichas com horário: 5 -> 425 (filtro "Aberto
    agora" e selo nas listas). Cópia antes: /var/lib/guia-novo/backups/antes-horarios-20261123.sql.gz.
63. ✅ "↩️ Dispensar" nos Recusados (23/11, pedido do usuário), em /admin/sobre-site.php e /admin/horario-site.php: apaga
    a linha (sobre_site / horario_site), o item sai dos Recusados e volta para a fila: a próxima leitura do robô
    (sobre-do-site.php --todas / horario-do-site.php --todas) lê o site de novo e, se achar, volta como pendente.
    Sem recarregar a página. A aba Recusados do Horário mostra também o motivo da recusa.
    REGRA (pedido do usuário): toda cidade nova que entrar passa pelos dois robôs (Sobre e Horário) e pela revisão.
64. ✅ Reavaliação do site (23/11, pedido do usuário). Notas: inicial 8; cidade 7,5; categoria 7,5; ficha com Sobre+horário 7,
    ficha vazia 4,5, ficha com endereço quebrado 3; velocidade 8,5; qualidade dos dados 5. Das 421 fichas no Google: 114 com
    Sobre, 51 com horário. Sugestões: 1 endereços quebrados, 2 ondas pelas fichas com Sobre/horário, 3 fichas repetidas,
    4 descrição do Google longa, 5 menos texto repetido na ficha, 6 robôs de novo, 7 AdSense só em ficha com conteúdo,
    8 cidade com ItemList e perguntas, 9 fotos/confirmação pelos donos. Feitos: 1, 3, 4 e 5 (passos 65–68).
65. ✅ Endereços inválidos (item 1). endereco_invalido() em inc/limpeza.php: WhatsApp no lugar da rua ("Zap ( 18", "Zap ( 35"),
    código do Maps ("5369+FV"), pedaço ("R.", "Rua Dr", "Estr."), número solto ("38", "Loja 2", "(19) 3634-4500");
    rodovia/km e "R. B, 45" valem. servidor/limpar-enderecos.php (prévia; --aplicar grava): 130 fichas sem dono limpas
    (13 estavam no Google); desfazer: /var/lib/guia-novo/backups/limpar-enderecos-20261123-055201.sql. A ficha mostra
    "Endereço não informado" + bairro, sem "Também na Zap (" e sem rua para o Google. O importador (importar-leads.php)
    já recusa esses endereços; a ficha também ignora endereço inválido do dono (1 caso).
66. ✅ Descrição para o Google até 160 letras (item 4; antes chegava a 292 com o Sobre). O Sobre ocupa o que sobra; se
    sobram menos de 60 letras, sai o endereço, depois o "Veja o horário" e por fim o telefone (web_pagina_ficha).
67. ✅ Fichas repetidas (item 3). Mudança 044 (tabela fichas_iguais), já aplicada. inc/duplicadas.php acha grupos na mesma
    cidade com mesmo telefone/WhatsApp OU ponto exato do mapa a ~40 m E nome parecido (tira palavras genéricas e o nome da
    cidade). Admin > Comércios > "👯 Fichas repetidas" (/admin/duplicadas.php): abas "Mesmo endereço" (193 grupos, quase
    sempre repetida) e "Endereços diferentes" (172, quase sempre filiais: "Não são a mesma"), filtro por cidade. Juntar:
    a que fica recebe o que só a outra tinha (WhatsApp, site, horário, Sobre, ponto do mapa), favoritos e avaliações passam,
    a outra é pausada (sai do app, do sitemap e do Google) e o link dela leva (301) para a que ficou. Ficha com dono nunca
    sai. Aba Juntadas tem "↩️ Desfazer". Testado com #135/#2298 (juntou, 301, desfez igual ao antes).
68. ✅ Menos texto repetido na ficha (item 5). "Faltam nesta ficha" virou uma linha fechada ("🔒 Faltam: ... · 🙋 Pedir ao
    comércio") que abre os botões de cada item (<details>; abre sozinho ao voltar do login com ?avisar=). Sem avaliações,
    some o título "Avaliações de quem usa" e o "Ainda sem avaliações": fica só "Avaliar este comércio" com 1 frase.
    site.css v=67.
69. ✅ Página da cidade (item 8) + farmácias 24 horas (23/11, pedido do usuário). "Conhecidos na cidade" também vai para
    o Google como ItemList. Quadro "💊 Farmácias 24 horas em X" depois dos Conhecidos (web_quadro_farmacias, inc/web-conteudo.php):
    farmácias/drogarias com 24 h todos os dias; sem nenhuma, "abertas no domingo"; sem nenhuma, "até mais tarde"; sem
    horário nenhum, o quadro não aparece (Santa Rita). Perguntas novas na cidade: "Tem farmácia 24 horas em X?" (resposta
    honesta: "nenhuma informou" + as que abrem domingo + links das farmácias e drogarias) e "Quais mercados abrem no
    domingo?" (só supermercado/mercearia/empório/atacadista; a área Mercados tem bebidas). A pergunta da farmácia vai
    também em Saúde, Farmácia e Drogaria; a dos mercados também na área Mercados. Tudo só com o horário das fichas
    (nunca o horário do Google Maps). Hoje: só a Drogaria São Paulo (Poços) é 24 h; os 9 horários da Drogal são iguais
    (7h–23h, do site geral da rede).
70. ✅ Robô "Dados pelo site" (23/11, pedido do usuário). servidor/dados-do-site.php lê o site próprio do comércio UMA vez
    (inicial + até 2 páginas de contato) e acha tudo menos fotos: WhatsApp (links wa.me), telefone (tel: e schema.org),
    Instagram, Facebook, e-mail de contato (mailto:, schema.org, ou escrito na página com o domínio do site), o que faz ou
    vende (schema.org ou lista debaixo de um título "Serviços"/"Especialidades"...) e endereço (schema.org, só se a ficha
    está sem ou com endereço inválido, e só se a cidade bate). Também faz o Sobre e o horário das fichas que esses robôs
    ainda não leram (vão para sobre_site / horario_site, aprovação nas telas de sempre). Link de quem fez o site
    ("desenvolvido por", "agência") fica de fora. Mudança 045 (já aplicada; backup em /var/backups/guia-novo/):
    profissionais.email_contato (o e-mail do site; profissionais.email é o LOGIN do dono e não é mexido), profissionais.facebook
    (botão "Facebook" na ficha, conta como contato), tabelas dados_site e dados_site_lidos. Aprovação em Admin > Comércios >
    "🧩 Dados pelo site" (/admin/dados-site.php): um quadro por ficha; "preencher" vem marcado, "diferente" (ficha já tem
    outro) vem desmarcado, valor que aparece em outras fichas (rede/agência) ou DDD diferente vem desmarcado com aviso; dá
    para corrigir o texto; desmarcado vai para Recusados (com Dispensar); Aprovados têm Desfazer por linha. Endereço novo
    refaz o ponto do mapa (menos o exato do Google). Teste: 15 fichas -> 34 dados. Falta: o usuário rodar em todas
    (~5.100 fichas com site, várias horas) e revisar. Cidade nova: --cidade=<slug>.
71. ✅ Fichas repetidas juntadas em lote (23/11, pedido do usuário). servidor/juntar-repetidas.php (prévia; --aplicar junta):
    junta sozinho só quando as TRÊS coisas batem: mesmo endereço (rua + número), mesmo telefone/WhatsApp e nome quase idêntico
    (mesmas palavras próprias ou 85%+ iguais), e o tipo no nome não pode ser diferente ("Seixas Contabilidade" x "Seixas
    Advocacia", "Helen Silva Advocacia" x "Corretora", "Pousada Vitória" x "Vitória Restaurante" ficaram separadas). Fica a
    melhor (dup_pontos); a outra passa o que só ela tinha, é pausada e o link dela leva (301) para a que ficou. 70 fichas
    juntadas (quase todas em Poços); fichas ativas 18.279 -> 18.209. Cópia antes:
    /var/lib/guia-novo/backups/antes-juntar-repetidas-20261123-093144.sql.gz; desfazer uma a uma em /admin/duplicadas.php > Juntadas.
72. ✅ Campos do Básico escondidos de quem não pagou (23/11, pedido do usuário). Sobre (do dono e o "Sobre pelo site"),
    "O que faz ou vende", Instagram e "Atende em casa / entrega" só aparecem com o Básico pago ou o Destaque em dia
    (SQL_BASICO_LIBERADO / basico_liberado() / ficha_publica() em inc/guia.php). Os dados continuam no banco: o robô e o admin
    podem preencher e aprovar; aparecem sozinhos quando o dono pagar. Escondido em tudo: ficha do site (texto, botão, JSON-LD,
    descrição para o Google), cartões das listas, app (api/profissional.php e listas via prof_resumo) e números da página da
    cidade ("têm site ou Instagram", "atendem em casa"). O que falta entra no "🔒 Faltam: ...". A busca continua achando pelos
    serviços/descrição. Facebook também trancado (23/11, pedido do usuário); o e-mail de contato (passo 70) continua aberto. No dia: 5 fichas liberadas; escondidos
    1.415 Instagram e 1.062 Sobre pelo site. ATENÇÃO: o Sobre pelo site era o texto próprio que subia a nota das fichas no
    Google (passos 55 e 64); sem ele, as fichas não pagas voltam a ter só os dados do Maps.
73. ✅ Repetidas "Mesmo endereço" revisadas uma a uma (23/11, pedido do usuário): 68 fichas juntadas (inclui as 5 fichas
    de especialidade do AME SJBV na ficha do AME, os "·Link acessado" das imobiliárias e os PSF = Estratégia de Saúde da
    Família) e 13 pares marcados "Não são a mesma" (Pousada x Restaurante Vitória, Seixas, Helen Silva, Sex shop x Sexóloga,
    Ótica Real loja 1 x 2, lava-rápidos, Casa Mascarin...). Ficaram 6 em dúvida para o usuário decidir. Fichas ativas: 18.137.
    Cópia antes: /var/lib/guia-novo/backups/antes-repetidas-lote2-20261123-143720.sql.gz.
74. ✅ Dados do site aprovados em lote (23/11, pedido do usuário: "pode aprovar, depois o dono muda; só vou analisar os
    horários"). O robô do passo 70 leu tudo (2.282 sites com dados, 665 sem nada novo, 908 não abriram).
    servidor/aprovar-dados-site.php (prévia; --aplicar): 4.961 dados aprovados em 2.110 fichas (Instagram 1.637, Facebook
    1.291, e-mail 1.015, WhatsApp 578, o que faz ou vende 432, telefone 7, endereço 1); 393 recusados (central da rede em
    3+ fichas, 0800, DDD diferente, perfil de agência/plataforma repetido em fichas de outros comércios, lixo); 409
    "diferentes" (a ficha já tinha outro número/perfil) ficaram pendentes e depois foram RECUSADOS a pedido do usuário
    (368 fichas, 396 dados: "não dá para afirmar que é isso mesmo"); as fichas ficaram com o que já tinham. Instagram/Facebook/
    serviços só aparecem com o Básico (passo 72). O robô agora descarta facebook.com/people, wix, 1234567890, dpo@/lgpd@.
    Cópia antes: /var/lib/guia-novo/backups/antes-aprovar-dados-site-20261123-145042.sql.gz.
75. ✅ Sobre pelo site revisado um a um (23/11, pedido do usuário): 243 pendentes -> 168 aprovados (os longos resumidos em
    ~180 letras) e 75 recusados (cardápio de plataforma: Brendi, MenuDino, UaiRango, Goomer, Sisfood, PedeDaki; texto de
    rede/franquia: Burger King, Jadlog, Lupo, Chiquinho, Espaçolaser, Óticas Diniz, Magalu, Sebrae, Sest Senat; outra
    cidade: Pouso Alegre, Itajubá, Franco da Rocha, Conceição dos Ouros; texto que não é do comércio). Decisões em
    /var/lib/guia-novo/backups/sobre-decisao-23-11.txt; cópia antes: antes-sobre-lote-20261123-150111.sql.gz. Só aparece
    com o Básico pago (passo 72).
76. ✅ Reavaliação 23/11 (2ª do dia) e correções pedidas pelo usuário. Notas: inicial 8, cidade 8, categoria 7,5, ficha paga 8,
    ficha não paga com site 6 (perdeu o Sobre), ficha vazia 4,5, velocidade 7 (sem cache 1,5–6 s), dados 6, app 7.
    Feito:
    a) Começo do Sobre aberto para todos (sobre_inicio()/ficha_publica() em inc/guia.php): 1ª frase curta ou ~100 letras
       + "🔒 O texto completo... aparece com o plano Básico"; vai também na descrição para o Google e no app
       (api sobreSite + sobreCortado). Instagram, Facebook, serviços e atende em casa continuam trancados.
    b) Cache por cidade: o arquivo do cache leva o tipo e a cidade no nome; aprovar algo de uma ficha (horário, dados,
       repetidas, confirmar, editar, acesso do dono) apaga só as páginas da cidade dela (web_cache_limpar_ficha).
       servidor/aquecer-cache.php de 10 em 10 min (cron) deixa cidade e áreas prontas (64 páginas em ~16 s).
    c) Santa Rita nas ondas: veio sem avaliações do Maps (popularidade 0). SQL_PESO_GOOGLE: lá a fila usa nota pelos
       dados (site 3, horário 3, WhatsApp 2, Sobre 2, e-mail 1, ponto exato 1; 5+). 16 -> 101 fichas no Google, 292 na
       fila. Outras cidades sem mudança. Quando o robô trouxer as avaliações de Santa Rita, tirar a cidade do CASE.
    d) busca.php com noindex (ferramenta do dono, cada cidade + termo virava página repetida).
    Falta: 3) ondas priorizando horário/WhatsApp/e-mail; 6) API categoria em páginas (540 KB em Saúde Poços; precisa app
    novo); 5) gerar e publicar o APK 1.16.0 no PC (site ainda oferece o 1.15.0).
77. ✅ Itens 3, 6 e 5 da reavaliação (23/11, pedido do usuário).
    3) Ondas: mudança 046 (profissionais.google_em). Quem entrou no Google fica (as 506 de hoje marcadas); as próximas
       ondas escolhem entre as que faltam por SQL_ORDEM_GOOGLE: horário 4, WhatsApp 2, e-mail 1, site 1 e, no empate,
       a nota de sempre. google_marcar() marca as novas a cada recálculo (1 h). Simulação da próxima onda: São João e
       Poços 100/100 com horário; Santa Rita 100 com WhatsApp.
    6) api/categoria.php em páginas (?pagina=&por=50&tipo=&q=&aberto=1; da_categoria_pagina): 1ª página 26 KB (antes
       540 KB em Saúde Poços); sem "pagina" responde como antes (apps antigos). Tela src/app/categoria/[id].tsx carrega
       de 50 em 50 ao rolar, filtros no servidor, busca espera 400 ms.
    5) App 1.17.0 (app.json): lista em páginas + "texto completo com o plano Básico" no Sobre cortado + tudo da 1.16.0
       (nunca publicada). Gerar no PC e publicar com servidor/publicar-apk.sh.
    Santa Rita: os robôs do site já leram (381 de 489 sites; o resto é Facebook/Instagram); não precisa rodar de novo.
    O robô do Maps no PC é opcional: traria as avaliações (popularidade) e aí dá para tirar a cidade do CASE de
    SQL_PESO_GOOGLE.
78. ✅ Ficha vazia e qualidade dos dados (23/11, pedido do usuário: A, B e D; o C, pausar 1.545 fichas sem contato
    nem avaliação, ficou de fora).
    Notas antes: ficha vazia 4,5 (texto próprio 2, utilidade 5, ordem 4, diferença 3, venda 7); dados 6 (contato 8,
    endereço 8, repetidas 7, tipo 7, bairro 7, site/e-mail/Sobre 6, mortas 5, mapa 3, horário 2, avaliações 1, fotos 1).
    A) "Resumo" em toda ficha (web_resumo_ficha em inc/web.php), só com fatos: onde fica e o tipo; entre os 3/10/25%
       mais avaliados no Google Maps do tipo na cidade; quantos do mesmo tipo no bairro (ou "o único"); como falar com
       o comércio; horário de hoje ou "ainda não informado". O "🔒 Faltam" foi para DEPOIS das informações.
    B) Fila de Admin > Confirmar fichas: dentro das que estão no Google, primeiro as com WhatsApp (ou celular) e sem
       horário (FILA_ORDEM_WHATS em inc/confirmacao.php); a mensagem do link já pede o horário. (A tela "Quem chamar
       hoje" é outra: só lista fichas com visitas.)
    D) Admin > Comércios > "🏷️ Tipos genéricos" (/admin/tipos.php, inc/tipos-genericos.php): 692 fichas com tipo
       genérico; 300 com sugestão pelo nome (só tipos já usados, com a área mais comum), revisão do usuário antes de
       aplicar (tipo/área antigos guardados em /var/lib/guia-novo/backups/tipos-antes-*.json); 33 "não são comércio"
       (nome = endereço ou bairro) só pausam se marcar; 359 sem sugestão.
       APLICADO pelo usuário em 23/11 15h44: 300 tipos trocados (antes em backups/tipos-antes-20261123-154453.json) e as
       33 "não são comércio" pausadas. Genéricos: 692 -> 359. Nota: qualidade dos dados 6 -> 6,5; total 75,5 -> 76.
79. ✅ E-mail para as lojas (23/11, pedido do usuário). Admin > E-mails ganhou o público "Lojas com e-mail no site"
    (profissionais.email_contato das fichas ativas, 1 por e-mail; 957 hoje: SJBV 239, Poços 453, Vargem 97, Aguaí 57,
    Santa Rita 122), com filtro por cidade. No texto: {comercio} (nome da loja), {link} (ficha) e {planos} (planos.php?id=).
    O teste mostra a 1ª loja da lista. Sai pela fila de sempre (Gmail, 20/min, limite 450/24 h) com o rodapé "Não quero
    mais receber". Recomendado: uma cidade por dia, começando pela menor (Aguaí), e olhar respostas/devolvidos antes da
    próxima, para o Gmail não bloquear a conta.
80. ✅ (24/11) "Quem chamar hoje" com e-mail: a coluna Contato mostra o e-mail da ficha (o da conta ou o de contato do
    site), filtro "Contato: com e-mail / com WhatsApp", e o botão **E-mail** manda a mesma mensagem (com os números da
    ficha e o link "Cadastrar grátis") pela fila de e-mails do site, com "Não quero mais receber", e já marca como chamado.
    Fichas só com e-mail (sem telefone) também entram na lista. inc/prospeccao.php: prospeccao_ficha(), prospeccao_assunto().
81. ✅ Avaliação 24/11 (pedido do usuário: site e app com notas). Site 7: inicial 8, cidade 8, categoria 7,5, ficha com
    horário/site (não paga) 6,5, ficha vazia 5, velocidade 8,5 (cache 60–90 ms, ficha ~350 ms), SEO técnico 8, dados 6,5
    (horário 3%, Sobre 7%, fotos 4, confirmadas 2), tráfego 2 (5 entradas pelo Google em 4 dias), receita 3 (2 Básico,
    1 Destaque). App 6,5: telas e recursos 7,5, publicação 4 (site oferece 1.15.0; 1.16/1.17 não publicadas; Play em
    análise de produção). Detalhes vistos: tipo em minúscula no Resumo/descrição ("concessionária nissan"), nome com a
    cidade repetindo a cidade, complemento virando bairro ("Lj A").
82. ✅ Loja/edifício no lugar do bairro (24/11, pedido do usuário: "Lj A" na lista "Outras opções"). limpar_bairro()
    em inc/limpeza.php agora também recusa bairro que começa com Lj, Ed. ou Edif... (vale para as próximas importações).
    13 fichas corrigidas: 8 com o bairro das fichas do mesmo endereço/rua (Jardim Santa Clara, Vila Cruz, Centro, São
    Lázaro, Vila Conrado) e 5 ficaram sem bairro (rua com vários bairros: Serafim José Ferreira 517, João Pinheiro 1029,
    Correa Neto 01). Antes: /var/lib/guia-novo/backups/bairros-loja-antes-20261124-1802.sql. Cache dessas cidades limpo.
    (24/11) App 1.17.0 já está na Play (usuário); o APK do site ainda é o 1.15.0. Horário depende dos donos.
83. ✅ Modelo de e-mail para as lojas (24/11, pedido do usuário). Admin > E-mails > "📨 Convite para as lojas atualizarem a
    ficha" (?modelo=lojas) preenche público "Lojas com e-mail no site", assunto e texto: comércio já está no guia da
    região, link da ficha, app em breve e até lá atualizar a ficha no site (de graça), planos Básico/Destaque (opcionais),
    aviso de e-mail automático e "Não quero mais receber" (o rodapé entra sozinho). Nada enviado: o usuário manda.
    24/11 (pedido do usuário): sem planos nem preços (afasta as pessoas); fica só o link {planos}, com destaque para
    "assumir a ficha e corrigir os dados é de graça".
84. ✅ Robôs de e-mail fora dos números (24/11, "depois que mandei os e-mails as visitas dispararam"). O lote 5 (Aguaí, 57
    e-mails, 19:12–19:14) trouxe 28 entradas em 6 min: 20 entradas + 3 fichas vistas vieram de servidores da Microsoft
    (72.153.x e 135.232.x, Azure = "Links Seguros" do Outlook/Office 365, que abre todos os links do e-mail; abriram
    também /descadastrar.php e /busca.php). As outras 8 (provedores do Brasil: Telefônica, Vero, Giga Mais...) foram 1 a
    1 na página inicial; podem ser pessoas ou o antivírus do provedor de e-mail, sem como ter certeza. Feito:
    ip_da_microsoft() + IPS_MICROSOFT em inc/numeros.php, usado em e_robo(). "Não quero mais receber" é seguro (só
    descadastra com o botão; nenhum descadastro). Apagadas (pedido do usuário) as 20 entradas + 3 fichas vistas da
    Microsoft de 24/11; as 8 do Brasil ficaram. Cópia antes: /var/lib/guia-novo/backup-numeros-20261124-1920.sql.
85. 🟡 LocalizaBot no WhatsApp (25/11, pedido do usuário; detalhes em docs/localizabot-whatsapp.md). Assistente que responde
    os moradores com os dados do guia: procura comércios, diz quem está aberto agora, mostra o cardápio ou catálogo
    (só Destaque) e manda recado ao dono (e-mail, só comércio com dono, 3 por dia). Escolhas do usuário: WhatsApp oficial
    (Meta), Gemini grátis (2.5 Flash, e o Flash-Lite quando a cota acaba). Feito: inc/localizabot.php (4 ferramentas, todas
    passam por busca_executar/ficha_publica/catalogo_api), publico/whatsapp.php (webhook assinado), localizabot-pendentes.php
    (cron de 1 min; apaga conversas com mais de 90 dias), Admin > Pessoas > 🤖 LocalizaBot (situação, liga/desliga,
    conversa de teste, conversas, bloqueio), mudanças 047 e 048 (25/11: nome trocado de Amarilis para LocalizaBot, pedido do usuário), texto na privacidade (item 2, 4 e 5). Campos vazios no
    /etc/guia-novo/config.php (wa_verificar já gerado). As ferramentas foram testadas no banco.
    ✅ a) Chave do Gemini colocada e testada (25/11): conversa real com saudação, pizzaria aberta em Poços, "endereço da
    primeira", chaveiro em Aguaí, recado (loja sem dono → passa o telefone), piada de política e pedido para revelar as
    instruções (os dois recusados). Ordem dos modelos: flash-lite-latest, flash-latest, 3.5-flash-lite (o Google estava
    com 503 no flash). Resposta em 2-4 s; com sobrecarga, até ~40 s.
    Falta (usuário): b) cadastro na Meta (número só do bot, wa_token, wa_numero_id,
    wa_segredo_app, webhook) e Ligar; c) depois, botão "Fale com o LocalizaBot" no site e no app.
86. ✅ Aparições também no site (25/11, pedido do usuário: "no Acha Fácil mostrava o quanto apareceu em pesquisas, agora
    só aparecem as entradas"). Antes só o app contava aparições; o site é o canal principal e ficava sem. Agora as listas
    do site levam uma marca escondida (aparicao_marca em inc/numeros.php: lugar + ids + sinal) e o script do rodapé
    manda para api/aparicao.php quando a página abre num navegador (conta mesmo vindo do cache; robôs e equipe fora).
    Lugares novos: site_cidade (destaques, conhecidos, farmácias), site_lista (área/tipo), site_busca, site_ficha (outras
    opções). Admin > Números: "Apareceram em listas" volta a aparecer com o filtro Site e mostra app · site; o caminho
    "No site" começa em "apareceram em listas do site". Painel do dono e relatório já somam tudo. Páginas do cache antigo
    (até 1 h) ainda não têm a marca.
87. ⏸️ Aparições na pesquisa do Google no admin (25/11, pedido do usuário: "no Acha Fácil mostrava quantas vezes
    apareceu no Google, chegava a 400"). São as impressões do Search Console, puxadas pela API com conta de serviço:
    inc/google-pesquisa.php, servidor/google-pesquisa.php (cron 7h41 e 16h41), mudança 049 (google_paginas por dia e
    página, com a ficha; google_consultas). Admin > Números: cartão "🔎 Apareceram no Google" (com cliques e comparação),
    "O que pesquisaram no Google" e "Fichas que mais apareceram no Google"; Números da ficha também mostra.
    Falta (usuário): criar a conta de serviço e mandar a chave (docs/search-console-api.md), rodar instalar.sh e
    `sudo -u www-data php servidor/google-pesquisa.php 90`.
88. ✅ App na Play Store (25/11, usuário: 1.19.0 publicada, versionCode 19). Site sem o "Baixar APK": botoes_lojas() usa
    link_play() (https://play.google.com/store/apps/details?id=br.com.fsadesigner.achafacil), a pergunta "Como instalar o
    APK" virou "Onde baixo o app?" e /baixar-apk.php redireciona para a Play (links antigos em e-mails e no app).
    O APK antigo (1.15.0) continua guardado em /var/lib/guia-novo/apk, mas não é mais oferecido.
89. ✅ Google Play bem à vista (25/11, pedido do usuário): botão amarelo do topo (todas as páginas) vai direto para a Play
    ("📲 Baixar no Google Play"; no celular "📲 Baixar app"); selo preto do Google Play no topo da página inicial, logo
    abaixo da busca (2º ajuste: numa linha só dele, centralizado, entre a busca e os números); faixa "Localiza Fácil App · Grátis no Google Play · Baixar" no topo de qualquer página, só em
    celular Android (fora do app), e quem fecha não vê por 15 dias. site.css v70.
90. ✅ "Quero minha Cidade!" com página própria no admin (25/11, pedido do usuário: "só aparece a notificação no celular,
    não tem um campo no site para verificar quem solicitou"). Admin > Comércios > 🙋 Quero minha Cidade!
    (/admin/cidades-pedidas.php): resumo, cidades mais pedidas (com "novos", excluir) e cada pedido com data, cidade, quem
    pediu (conta do app/site com link para a pessoa; sem conta = anônimo) e se veio do app ou do site. Contador no menu
    com os pedidos ainda não vistos (abrir a página zera). Pendências mostra só o resumo e o botão. Robôs não contam mais
    (o único pedido até 25/11, Itajubá, foi o teste automático da Google Play, IP 108.177.6.29). Mudança 050 (usuario_id,
    origem, visto), aplicada em 26/11.
91. ✅ E-mails em partes (26/11, pedido do usuário: "450 por dia; 200 hoje e o resto depois, só para quem não recebeu").
    Admin > E-mails: "Mandar para no máximo" e "Só para quem ainda não recebeu este e-mail" (pula quem já recebeu ou tem na
    fila o mesmo assunto; nas lojas, qualquer convite às lojas já mandado). A contagem mostra quantos vão agora, quantos já
    receberam e quantos ficam para a próxima. Modelo do convite às lojas: em vez de "o app será lançado em breve", avisa
    que já está na Google Play (com o link). Faltam convites em Poços (447), Santa Rita (121) e Vargem (95).
92. ✅ Comércios com Instagram (26/11, pedido do usuário): Admin > Comércios > 📸 Com Instagram (/admin/instagrams.php),
    por cidade, com link da ficha e do Instagram, 🔁 no perfil repetido em várias fichas (rede/franquia), filtro de cidade e
    planilha CSV. Fora o "invites" (link quebrado tirado de sites). Em 26/11: 3.035 fichas, 2.809 perfis diferentes.
93. ✅ Fila para seguir no Instagram (26/11, pedido do usuário; robô de seguir automático recusado: vai contra as regras do
    Instagram e arrisca a conta). Admin > Comércios > ➕ Seguir no Instagram (/admin/seguir-instagram.php): um perfil por
    vez (um por Instagram; rede com várias fichas aparece uma vez), "Abrir o Instagram" → seguir com a mão → "Já segui",
    "Pular", "Desfazer"; filtro por cidade com progresso; aviso ao passar de 15 na última hora. Ordem: cidades na ordem
    do guia, Destaque primeiro, depois os mais conhecidos. Progresso em /var/lib/guia-novo/instagram-seguir.json
    (inc/instagram-seguir.php). Também na lista 📸 Com Instagram (pedido do usuário): sem a coluna de tipo, o @ virou o
    botão "Abrir", e cada linha tem "Já segui", "Pular" e "Desfazer" (sem recarregar; marca todas as fichas do mesmo
    perfil), contador fixo no topo e "Só os que faltam seguir". "whatsapp", "facebook" e "meta" saíram como perfil.
    Lista única, melhores primeiro (ordem do "Quem chamar hoje": vistas 30 dias + 3 x pedidos, contatos; empate pelos mais
    conhecidos no Google), com cidade, 👁 vistas, 📞 contatos e 🙋 pedidos na linha; o filtro de cidade continua.
    "📋 Copiar mensagem" em cada linha: texto curto para o Direct (instagram_mensagem: nome, cidade, link da ficha, app na
    Play, sem planos nem preços). Seguidos e pulados saem da lista (padrão; "Ver também os já seguidos e pulados" = ?todos=1);
    ao marcar, a linha some e um aviso embaixo oferece "Desfazer" por 8 s. "Abrir @perfil + copiar" abre o Instagram e já
    copia a mensagem (o botão "Copiar mensagem" separado saiu).
    (26/11) Pausado: a organização do Google Cloud bloqueia chave de conta de serviço (iam.disableServiceAccountKeyCreation).
    O cartão "🔎 Apareceram no Google" saiu dos Números enquanto não houver ligação (pedido do usuário); o código fica pronto.
    Alternativa se voltar: conectar pelo login Google do admin (OAuth com webmasters.readonly e refresh token), sem chave.
94. ✅ Ondas do Google maiores (26/11, pedido do usuário): da 2ª onda em diante entram 150 fichas por cidade por semana
    (antes 100). inc/guia.php: GOOGLE_ONDA_INICIAL = 100 (1ª onda), GOOGLE_ONDA = 150, google_total_onda(): 100, 250, 400, 550...
    2ª onda na sexta 27/11 à 00:00 (a onda vira com a data; o aquecer-cache das 00:00 já recalcula os cortes, o sitemap e
    as páginas). Pausar em /admin/google.php se o Search Console mostrar queda.
95. ✅ Reserva de e-mails acima do limite (26/11, pedido do usuário: limite de 450 batido e precisava mandar 1 e-mail).
    inc/email.php: com o limite do dia atingido, ainda saem (até limite + EMAIL_RESERVA = 30, abaixo dos ~500 do Gmail)
    testes, avisos automáticos, formulário de contato e e-mails da equipe para uma pessoa só (lote de 1); os envios em
    massa esperam. Admin > Alteração: quem assumiu pelo Plano Grátis aparece como "de graça", não mais "pago por".
    Mandado à Ana Cristina (Vitale, ficha 1009, cristina.tex46@gmail.com): agradecimento + benefícios do Básico.
96. ✅ Mococa (SP) nas ondas (30/11, pedido do usuário): 6ª cidade. Cidade e 2.609 fichas ativas copiadas do acha_facil
    (mesmos ids, sem donos nem fotos; 2.065 com avaliações do Maps, então fica fora do CASE do SQL_PESO_GOOGLE), ordem 7.
    Cidade nova começa na SUA 1ª onda: google_onda_cidade() em inc/guia.php lê "cidades" do google-ondas.json
    ({"mococa": {"inicio": "2026-11-30", "pausados_antes": 0}}) e conta a semana a partir da entrada (pausa geral também
    congela). Mococa: 100 agora, 250 em 07/12, 400 em 14/12...; as outras 5 seguem a onda geral (250 hoje). /admin/google.php
    mostra a onda da cidade nova. Conferido no ar: /mococa/ sem noindex, sitemap-mococa-comercios.xml com 100 fichas.
    limpar-enderecos.php: 10 endereços quebrados tirados ("Rua Dr", plus code, "94"...). "R. da Fé, 93" saía como quebrado
    (Fé tem 2 letras): endereco_invalido() agora aceita "da/de/do + nome" e os 14 voltaram. 13 grupos de fichas repetidas
    em Mococa para olhar em /admin/duplicadas.php. Backup: /var/lib/guia-novo/backups/antes-mococa-2026-11-30.sql.gz.
    Falta (usuário): robô Dados pelo site (--cidade=mococa) e revisão em /admin/dados-site.php.
    (30/11, 2º ajuste, pedido do usuário: "quero que siga as ondas igual as outras") Mococa saiu da onda própria
    (tirada de "cidades" no google-ondas.json): segue a onda geral, 250 hoje, 400 na sexta 04/12. Conferido: 250 fichas no
    sitemap-mococa-comercios.xml e 34 páginas de área/tipo. A função google_onda_cidade() fica, sem uso (sem registro = onda geral).
97. ✅ E-mail de boas-vindas ao dono (02/12, pedido do usuário; texto aprovado por ele, SEM valores: "retirar valores
    para não afastar as pessoas"). inc/email.php: email_boas_vindas_montar()/email_boas_vindas_dono(): sai sozinho
    (tipo aviso) quando o dono ganha acesso à ficha (Plano Grátis, pagamento, equipe liberou, incluiu o negócio;
    boas_vindas_depois_do_acesso() nos 4 inserir('acessos_dono') de inc/moderacao.php). Explica Grátis, Básico
    (pagamento único), Destaque e Destaque + Site, marca "(o seu plano)" / "(o que você já tem)", links da ficha, do
    painel, dos planos da ficha e da Play. Uma vez por e-mail e comércio (mesmo assunto na fila/enviado = não repete).
    Mandado em 02/12 aos 8 donos com acesso ativo (Spani e Arte Tintas com acesso cortado ficaram fora).
98. 🟡 Mensagem para o comércio no estilo chat (07/12, pedido do usuário: o quadro grande poluía a ficha). Só comércios
    ativados no FSA Sites (fsa_recebe_contatos). Site: ✅ balão no canto + botão "💬 Mensagem" na fila do WhatsApp/Ligar,
    janelinha de chat (inc/fsa-sites.php fsa_form_ficha); envio igual (api/recado-fsa.php → painel do dono no FSA Sites).
    App: ✅ código pronto (src/componentes/ChatComercio.tsx, botão "Mandar mensagem" + balão; API profissional.php devolve
    recebeMensagens); versão 1.20.0 no app.json.
    ✅ 07/12 regra por plano no Localiza (fsa_modo_ficha): Destaque + atendente ligado no FSA Sites = chat com IA (site: /s/chat.js
    do site dele; app: src/componentes/ChatIA.tsx → fsadesigners.com.br/s/chat.php); Básico (ou Destaque sem atendente) = mensagem;
    Grátis = nada (também barrado em api/recado-fsa.php). API do app: chatModo/chatSite.
    ⬜ usuário: gerar e enviar a 1.20.0 (versionCode 20) para a Play e testar.
99. 🟡 E-mail "Benefícios dos planos (parceria FSA)" para as lojas com e-mail (07/12, texto aprovado pelo usuário, SEM valores):
    modelo pronto em Admin > E-mails (?modelo=planos). "Pular quem já recebeu" só pula quem já recebeu ESTE e-mail (o convite
    antigo não conta). ⬜ usuário: mandar um teste para si e depois enviar (~450 por dia; 1.136 lojas = 3 dias).
100. 🟡 Plano "4 semanas para trazer moradores de São João" (12/12, PDF do usuário; o 301 do achafacilapp.com.br NÃO foi feito:
    vai contra o Plano D, que nunca redireciona o domínio antigo rebaixado).
    ✅ Páginas de busca urgente (inc/urgentes.php, URGENTES_CIDADES = só São João): /sao-joao-da-boa-vista/gas-e-agua/,
    /farmacias/, /lanche-e-pizza/, /eletricista-e-chaveiro/. Juntam vários tipos, só fichas com WhatsApp ou telefone, botões
    WhatsApp e Ligar no cartão (contam toque), Destaque e quem tem WhatsApp primeiro. Google pela regra das listas (3+ fichas
    no Google) e no sitemap de categorias; chips "Precisa agora?" na página da cidade. Encanador/desentupidora: o robô ainda
    não traz em São João (acrescentar os termos no robô); os tipos já estão na lista da página.
    ✅ Marca de origem: ?origem=qr | video1..video6 | video | comercio | anuncio em qualquer página (ORIGENS_CAMPANHA em
    inc/numeros.php; vale mais que o Referer). Vai para entradas e para os toques (cookie af_origem).
    ✅ Cidade de quem entra sem cidade (inicial, planos): cookie lf_sc com o id da entrada; a 1ª página de cidade/ficha
    grava a cidade em entradas_hora (entrada_dar_cidade). A tabela entradas (totais) não muda.
    ✅ /admin/campanha.php (menu Números > Campanha São João): visitas e toques por semana com as metas do PDF, origens dos
    últimos 28 dias e os links marcados para copiar. É a consulta de toda segunda.
    ⬜ usuário: Search Console (inspecionar as 4 páginas), vídeos 1-3 até 22/12, adesivo com ?origem=qr (semana 3).
101. ✅ Números no formato da página do QMO + robô de 16 a 19/12 (19/12, pedido do usuário: "os acessos de hoje estão bem altos").
    Robô: Chrome 156 de computador Linux, cada visita de um IP diferente (proxy residencial: EUA, Argentina, Paquistão,
    Rússia... e alguns do Brasil), sem Referer, uma ficha por IP, rodando o JavaScript. Contou 160 chegadas, 158 fichas
    abertas e ~2.400 aparições de 15 a 19/12 (19/12 tinha 89 "chegadas"; as de verdade eram 2). e_robo_motivo() em
    inc/numeros.php: Chrome em Linux de computador = robô; IP de fora do Brasil = robô (menos o pré-carregamento do
    Chrome); indexador da Meta (meta-webindexer, sem "bot" no nome) também. Robôs disfarçados barrados por dia em
    /var/lib/guia-novo/robos-barrados.json. Limpeza: /root/limpeza-robo-20261219/limpar.php (pelo log do Apache);
    cópia antes: /root/localiza-numeros-antes-robo-20261219.sql.
    Página /admin/numeros.php: período "12 meses" (gráfico por semana), "nos últimos 30 min" e robôs barrados no topo,
    dica ao passar o mouse nos gráficos, mapa do Brasil das chegadas ao site (botões SP e MG / Brasil; estados e cidades)
    e quadro Aparelho. Lugar pelo IP na base DB-IP do QMO (inc/geo.php, leitor em inc/maxmind; o IP não é guardado);
    mudança 051 (entradas_hora: pais, uf, cidade_ip, lat, lon, aparelho), preenchida de 22/11 a 19/12 pelo log.
    Chegadas antigas de fora do Brasil (EUA 32, Irlanda 11, Holanda 6...) ficaram na história; apagar só se o usuário pedir.
102. ✅ Espírito Santo do Pinhal (SP) e São José do Rio Pardo (SP) nas ondas (23/12, pedido do usuário): 7ª e 8ª cidades,
    vizinhas de São João. Cidade (ordem 8 e 9) e fichas ativas copiadas do acha_facil (mesmos ids, colunas em comum; vieram
    sem donos, fotos nem e-mails): Pinhal 2.000, Rio Pardo 2.293. Seguem a onda geral (sem registro em google-ondas.json):
    entraram já com 700 cada (onda 5), 850 na sexta 25/12. Fila depois disso: Pinhal ~0, Rio Pardo ~266.
    limpar-enderecos.php: 32 endereços quebrados tirados (plus code, "Zap ( 27", "Rua Dr"...). juntar-repetidas.php: 2 juntadas
    (Auto Escola Pinhal, Parada Certa Conveniência). Conferido no ar: páginas das cidades sem noindex, sitemaps com 700
    fichas cada e entrada no sitemap.xml. Backup: /var/lib/guia-novo/backups/antes-pinhal-rio-pardo-2026-12-23.sql.gz.
    Contexto: chegadas do Google paradas em ~35/semana desde 30/11; ver em ~2 semanas se as duas trazem visitas antes de
    pôr outras vizinhas (Casa Branca, Guaxupé, Andradas, Caconde, Águas da Prata, Divinolândia, Santo Antônio do Jardim).
    ⬜ usuário: robô Dados pelo site (--cidade=espirito-santo-do-pinhal e --cidade=sao-jose-do-rio-pardo) e revisão em
    /admin/dados-site.php; Sobre/Horário pelo site; reenviar o sitemap no Search Console.
103. ✅ Farmácia 24 horas em São João (25/12, pedido do usuário: "tem farmácias 24h na cidade, veja nas fichas").
    Só 10 das 55 farmácias/drogarias de São João tinham horário e nenhuma era 24h. Droga Raia da Av. Dona Gertrudes, 99
    (ficha 46412, sem dono) marcada como 24 horas todos os dias, informado pelo usuário (cópia antes:
    /root/localiza-ficha-46412-antes-24h-20261225.sql). A pergunta "Tem farmácia 24 horas em São João?" e o quadro
    "Farmácias 24 horas" da página da cidade passaram a responder "Sim: Droga Raia".
    Página /sao-joao-da-boa-vista/farmacias/: título "Farmácias em {c}: 24 horas, domingo e WhatsApp" e quadro no topo
    (urgente_topo_farmacias em inc/urgentes.php; chave 'topo' em URGENTES): 24 horas, depois as que abrem no domingo, depois
    as que só abrem em feriado. Sem "aberto agora" no quadro (página em cache); o selo do cartão já mostra.
    Atenção: as 7 Drogal têm o mesmo horário (07h-23h todos os dias), provavelmente o horário geral da rede.
    ⬜ usuário: dizer outras 24h que conhecer; robô Horário pelo site nas farmácias (45 sem horário).

104. 🟡 E-mails pelo Brevo com o domínio (25/12, pedido do usuário; ideia C da análise de 25/12: o Gmail barrou a prospecção).
    Código pronto em servidor/inc/email.php (backup inc/email.php.antes-brevo-20261225.bak): com brevo_usuario + brevo_chave
    em /etc/guia-novo/config.php, tudo sai por ssl://smtp-relay.brevo.com:465 (a VPS não sai pela 587, testado), "De"
    email_remetente (padrão contato@localizafacilapp.com.br), "Responder" para o Gmail (email_responder, padrão smtp_usuario;
    o domínio não tem MX), limite 270/dia (grátis do Brevo = 300). Sem as chaves, continua pelo Gmail. Admin > E-mails mostra
    o serviço em uso. DNS do domínio fica no Registro.br (a.sec.dns.br); hoje não há SPF/DKIM/DMARC.
    ✅ 25/12: DNS no Registro.br publicado (brevo-code, DKIM brevo1/brevo2, DMARC p=none); chave SMTP "Localiza Facil VPS"
    (vence 25/12/2027) + login cacc89001@smtp-brevo.com no config (backup config.php.antes-brevo-20261225.bak); login
    testado OK e LIGADO. 1º teste (id 2257) aceito pelo Brevo 18:12 mas não chegou no Gmail na hora: conferir Brevo >
    Transacional > Logs e se o domínio foi Autenticado no Brevo. → era isso: depois de Autenticar o domínio e cadastrar o
    remetente contato@localizafacilapp.com.br (Verificado, DKIM e DMARC ok), o teste 4 (21:24) chegou com o remetente
    certo, na aba Promoções. Os testes 2 e 3 vieram como contato@13290633.brevosend.com (Brevo leva uns minutos).
    Brevo troca os links por rastreio dele (sendibt3.com); funciona, dá para desligar. Prospecção segue PAUSADA.
    ⬜ depois: pôr no config, mandar teste, conferir no Gmail "mostrar original" (SPF/DKIM PASS) e religar a prospecção
    (apagar dados/emails-equipe-pausados), começando devagar (aquecer: ~50/dia na 1ª semana).
    ✅ 25/12 19:37 (pedido do usuário: "religar e ir devagar a partir de hoje"; opção 2 aprovada): os 552 da fila do lote 18
    (texto de 07/12 com os planos) trocados por um lembrete curto SEM planos, aprovado pelo usuário: assunto
    "{comercio}: sua página no Localiza Fácil App" (backup da fila em /root/emails-fila-antes-lembrete-20261225.sql).
    Os 552 já tinham recebido o convite de 27/11 ou 01/12. Nenhum tinha dono. Pausa desligada (arquivo renomeado para
    /var/lib/guia-novo/emails-equipe-pausados.desligado-20261225; para pausar de novo, voltar o nome). Aquecimento
    automático em email_limite_dia(): 50/dia até 31/12, 120/dia de 01/01 a 07/01, 270/dia desde 08/01
    (email_aquecer_desde no config muda a data; email_limite_dia no config fixa um número).
104.1 ✅ Sobre pelo site de Pinhal e Rio Pardo revisados (25/12, pedido do usuário: "aceite todos os que batem com o comércio").
    397 pendentes lidos um a um: 287 aprovados (resumidos em até ~180 letras, sem acrescentar nada), 105 recusados com o
    motivo (texto genérico de rede nacional, plataforma de loja/reserva, outra cidade, modelo de site, sem texto útil) e 5
    deixados pendentes por dúvida (Plural Pinhal, Cave Barthô e as 3 Pinhalense). Gravado como admin 2, igual ao painel.
    Cópias antes: /root/localiza-sobre-site-antes-20261225.sql e /root/localiza-fichas-sobre-antes-20261225.tsv.
    Atenção: entre os 238 aprovados de Mococa em 01/12 há textos errados no ar (Espeto Dois Irmãos = texto de portal de
    notícias; Xicaracheia = café da Mooca; Puket e Conselho de Odontologia = texto da rede). ⬜ revisar se o usuário pedir.
105. ✅ Zoom no mapa de Admin > Números (25/12, pedido do usuário: "as bolas estão ficando uma em cima da outra").
    Botões Região (de Ribeirão Preto a Campinas e Poços), SP e MG, Brasil, + e −; rodinha do mouse aproxima no ponto do
    cursor; arrastar move o mapa; dois dedos no celular. Bolinhas e siglas dos estados ficam do mesmo tamanho na tela,
    então ao aproximar as cidades vizinhas se separam. Só JavaScript na página (publico/admin/numeros.php).
106. ✅ Entrar com e-mail e senha, no site e no app (25/12, pedido do usuário: "igual ao sistema de vagas").
    Regras em servidor/inc/senha.php (as mesmas para os dois): Criar conta (nome, e-mail, senha de 6+) manda o link
    "Ative sua conta" (vale 2 dias, confirmar-email.php); a conta só entra depois do link, porque admin e dono são
    reconhecidos pelo e-mail. E-mail que já tem conta recebe o link de criar senha (a resposta é sempre a mesma; ninguém
    descobre quem tem conta). Esqueci a senha: link de 1 hora (nova-senha.php), serve também para quem entrou pelo Google
    criar uma senha; ao salvar, a conta sai de todos os aparelhos. Entrar pelo Google com o e-mail de uma conta ainda não
    ativada apaga a senha não confirmada (conta_do_google). Limite: 8 tentativas por 15 min por internet; 3 links por hora
    por conta; contas não ativadas somem depois de 7 dias. E-mails pelo Brevo, tipo 'aviso', mandados na hora.
    Banco: mudança 052 (usuarios.email_confirmado + senha_codigos), aplicada em 25/12 com backup em /var/backups/guia-novo.
    Site: entrar.php virou página com Google + abas Entrar / Criar conta / Esqueci a senha (?google=1 vai direto ao Google,
    usado pelos botões do Google). App 1.21.0: tela Entrar com as mesmas abas (api/senha.php); botões "Entrar com o Google"
    das outras telas viraram "Entrar". Privacidade e Termos atualizados (cópias em /root/*.antes-senha-20261225).
    ⬜ PC: gerar o app 1.21.0 e publicar (APK do site e Play). ⬜ usuário: testar criar conta com um e-mail de verdade.
107. ✅ Primeiro evento na agenda + "faltam N dias" (26/12, pedido do usuário: evento da agenda da Prefeitura de São João).
    Evento id 1 (sao-joao): "André Flora: encerramento do ano no Fonteatro", 27/12/2026 19h30, Praça Coronel Joaquim José,
    gratuito, link oficial saojoao.sp.gov.br/eventos/agenda-cultural-1/andre-flora (cadastrado direto no banco, admin 2).
    evento_faltam() em inc/eventos.php: "É hoje!", "É amanhã!", "Faltam N dias", "Acontecendo agora". Site: selo verde
    .evento-faltam na agenda e na página do evento (site.css v75). App: api/eventos.php manda 'faltam' e junta o texto ao
    'quando' ("Domingo, 27 de dezembro · É amanhã!"), por isso aparece no app da Play sem versão nova.
    Agenda da Prefeitura (26/12): só esse evento; Turismo, Esporte, Saúde e Geral vazias; site natalmagicosaojoao.com.br
    (dev/api.php) com o mesmo evento. ⬜ olhar de novo para Réveillon e Esporte nas Férias 2027.
108. ✅ Avisos automáticos dos eventos no celular (26/12, pedido do usuário: "pode fazer tudo isso").
    Mudança 053: eventos.tamanho (pequeno/medio/grande), eventos_avisos (cada aviso enviado ou pulado),
    eventos_avisos_itens (evento + momento, não repete) e eventos_lembretes ("Me lembrar"). Regras em
    inc/eventos-avisos.php: pequeno = no dia, 4 h antes (sem hora: 10h); médio = 3 dias antes 10h + no dia 10h; grande =
    7 dias antes 10h + véspera 18h + no dia 10h; evento cedo = véspera 18h. Sexta 17h: resumo do fim de semana (1 por
    semana, passa do limite do dia). Por cidade: no máximo 1 por dia e 3 em 7 dias (grande passa do da semana); nada entre
    21h e 9h; vários no mesmo horário = um aviso só; pulado fica registrado e não volta. Só aparelhos da cidade
    (avisos_publico). Cron */10 servidor/eventos-avisos.php (log /var/log/guia-novo-eventos-avisos.log; também no
    instalar.sh); simular: php eventos-avisos.php --simular --agora="AAAA-MM-DD HH:MM".
    Admin > Eventos: campo Tamanho, coluna "Avisos no celular" (agendado/enviado/pulado), botão "Mandar teste para mim"
    e "Últimos avisos de eventos". Toque no aviso: url da página do evento (app até 1.19 abre no navegador) +
    tela 'evento'/'eventos' (app 1.20.0 abre a tela do evento). API: POST eventos.php {id, token, lembrar} e
    GET ?id=&token= devolve 'lembrar'. App (vai na 1.20.0): botão "Me lembrar no dia" na tela do evento
    (tokenDoAparelho() em src/avisos.ts), aviso de evento abre a tela do evento (src/app/_layout.tsx).
    Teste mandado ao usuário em 26/12 14:51 (1 aparelho, ok). André Flora (pequeno): aviso agendado 27/12 15:30 para os
    9 aparelhos de São João. ⬜ usuário: gerar a 1.20.0 no PC (.\scripts\tudo.ps1) e enviar para a Play.
109. 🟡 Link do site abre no app de quem tem o app (Android App Links) (26/12, pedido do usuário: "se a pessoa tiver o
    app abre nele, se não abre no site"). Vale para aviso, WhatsApp, Google... a partir da 1.20.0.
    ✅ app.json > android.intentFilters (autoVerify) para https://localizafacilapp.com.br com ".*/eventos/.*" e ".*/c/.*";
    src/app/+native-intent.tsx leva /<cidade>/eventos/<nome>-<id> para a tela do evento, /<cidade>/eventos/ para a aba
    Eventos e /<cidade>/c/<nome>-<id> para a ficha. Outras páginas do site continuam abrindo no navegador.
    ⬜ usuário: no Play Console > Localiza Fácil > Teste e lançamento > Configuração > Integridade do app > Assinatura de
    apps, copiar a "Impressão digital do certificado SHA-256" da chave de assinatura do app e a da chave de upload.
    Com elas: criar servidor/publico/.well-known/assetlinks.json (package br.com.fsadesigner.achafacil,
    delegate_permission/common.handle_all_urls) ANTES de publicar a 1.20.0 (o Android confere o arquivo ao instalar).
    Conferir: https://digitalassetlinks.googleapis.com/v1/statements:list?source.web.site=https://localizafacilapp.com.br&relation=delegate_permission/common.handle_all_urls
110. ✅ Notificação de versão nova do app (26/12, pedido do usuário: "uma notificação avisando que tem versões novas").
    Mudança 054: avisos_publico.versao (o app manda a partir da 1.20.0, cabeçalho X-Versao em toda chamada; api/avisos.php
    guarda) e versao_avisos (o que saiu). inc/versao-aviso.php + cron */10 servidor/versao-aviso.php (também no
    instalar.sh): quando a versão da Play é salva em /admin/app.php, sai UMA notificação "📲 Nova versão do Localiza Fácil"
    para os aparelhos desatualizados (versão mais velha ou NULL = 1.19 ou antes), entre 9h e 21h, e um lembrete 7 dias
    depois. Campo "O que tem de novo" (até 110 letras, versao-novidades.txt na pasta do APK) vai no texto. Toque:
    {tela: 'atualizar'} - app até 1.19 só abre (e mostra o "Atualizar" de src/versao.ts); 1.20.0 abre a Play (abrirLoja()).
    Admin > App: contagem de desatualizados, histórico e "Mandar teste para mim". Teste mandado ao usuário 26/12 15:16 (ok).
    ⬜ usuário: depois que a 1.20.0 estiver liberada na Play, salvar "1.20.0" em Admin > App (com o que tem de novo).
111. ✅ scripts\tudo.ps1 do Localiza (26/12: o usuário rodou .\scripts\tudo.ps1 e ele não existia). Modelo do
    Quilometrando/Empregaí: git pull, Node, npm install só quando o package.json muda, Java 17 e SDK (baixa em
    ..\android-ferramentas se faltar), prebuild + Gradle com memória conforme o PC, .aab da Play em saida\ (padrão) ou
    -Tipo apk (teste, instala pelo cabo). Número da versão = maior entre 19 (1.19.0 na Play) e os .aab em saida\ + 1.
    Avisa se o assetlinks.json (passo 109) ainda não está no ar; -Impressao mostra a SHA-256 da chave de upload.
    Chave: credentials.json + credentials\android\keystore.jks (do EAS). gerar-local.ps1 virou atalho para o tudo.ps1.
112. ✅ Evento 8: 27ª Taça São João de Futebol (Sub-10 a Sub-16), 9 a 16/01/2027, São João, tamanho médio (avisos 06/01
    10h e 09/01 10h), do post do Instagram @localizafacilapp (DhbozJ5k3fH, 26/12). Local e horários dos jogos não estão no
    post nem na internet: a página manda para o Instagram oficial @tacasaojoao (link oficial). ⬜ quando a organização
    divulgar locais/horários/entrada, completar em Admin > Eventos.
113. 🟡 Play recusou a atualização (27/12 00:57): "Política de Privacidade inválida - link inativo". O Play Console ainda
    tinha o link do Acha Fácil (fsadesigners.com.br/acha-facil/privacidade.php -> 301 achafacilapp.com.br, que o robô do
    Google não alcançou). ✅ Na VPS: /var/www/fsa-designer/acha-facil/.htaccess (= acha-facil/servidor/publico/.htaccess;
    cópia antes em /root/acha-facil-htaccess.antes-privacidade-20261227) manda só privacidade.php, pelo endereço da FSA,
    com 302 para https://localizafacilapp.com.br/privacidade.php (achafacilapp.com.br não redireciona: Plano D). Se o
    servidor/dominio/ativar.sh do Acha Fácil rodar de novo, refazer essa regra.
    ✅ usuário (27/12, informou que já fez; falta a resposta do Google): Play Console > Conteúdo do app > Política de Privacidade = https://localizafacilapp.com.br/privacidade.php
    (e, em Segurança dos dados, exclusão de conta = https://localizafacilapp.com.br/privacidade.php#excluir-conta);
    salvar e enviar em Visão geral da publicação.
114. ✅ Evento 9: Brazil135 Ultramarathon 2027, largada em São João (Antiga Estação Ferroviária) 07/01/2027 8h, chegada
    em Paraisópolis/MG; congresso técnico 06/01 8h-15h no CIC (na descrição). Médio. Dados do regulamento 2027 (de
    11/11/2026) informados pelo usuário; o site oficial bloqueia a VPS ("Acesso Restrito 991"); listagens confirmam 07/01.
    Avisos: regra nova em inc/eventos-avisos.php - o que venceria mais tarde no mesmo dia vai junto no aviso que sai
    (06/01 10h: "2 eventos em São João · Em 3 dias: Taça · Amanhã: Brazil135 (8h)"; antes a véspera das 18h seria
    pulada) e, no aviso que junta, "Em N dias" para 2 a 7 dias. (Na criação saiu um evento repetido, id 10, apagado.)
115. ✅ Imagem na página do evento (27/12, pedido do usuário: lista como hoje, imagem ao abrir o evento).
    Sem cartaz, capa automática 1600x1000 (servidor/evento-capa.py, Pillow, mesmo estilo do og-imagem.py: paisagem do app,
    folhinha, título, quando, local e selo "Entrada gratuita"), servida por publico/evento-capa.php?id=&v= e guardada em
    /var/lib/guia-novo/eventos-capas/<id>-<marca>.jpg (marca = dados do evento: muda sozinha ao editar).
    evento_capa_url() em inc/eventos.php: cartaz enviado ou capa. Usada na página do evento (img + og:image do WhatsApp) e
    na API (só na tela do evento; a lista do site e do app continua só com o cartaz). App da Play já mostra (sem versão nova).
    27/12, ajuste pedido pelo usuário ("não gostei, deixe isso somente quando a pessoa clicar em compartilhar"): a capa
    automática saiu da página e da tela do evento (lá só aparece cartaz enviado, como antes). A capa fica para:
    og:image (prévia do link no WhatsApp), botão "Compartilhar" novo na página do site (navigator.share com o arquivo e o
    link; sem suporte a arquivo, só o link; no computador, baixa a imagem) e, no app 1.20.0, "Compartilhar" da tela do
    evento com "Com imagem (Stories e Status)" ou "Só o link" (compartilharEvento() em src/compartilhar.ts; API manda 'capa').
116. ✅ Agenda de Poços de Caldas (27/12, lista de fontes do usuário, tirando os de São João): ids 11 a 15 -
    Natal Poços de Luz (06/11-06/01, 19h-23h), Vila do Artesanato do Natal (26/12-10/01, sex/sáb/dom), Luzes na Montanha
    no Parque do Cristo (até 10/01, R$ 78), FEARPO + Expo-Arte de Rua (sábados e domingos até 31/01, 8h-16h) e
    44ª Volta ao Cristo Unimed (31/01/2027 7h, Ronaldão, grande: avisos 24/01 10h e 30/01 18h). Fontes:
    conhecapocosdecaldas.com.br/agenda (atualizada 27/12) e notícias da Prefeitura. Os que já começaram ficaram com a
    data de início real (no passado): não geram aviso. NÃO entraram: Festival Música nas Montanhas (11-16/01) e Baile de
    Máscaras (23/01) - o site da Rádio Cidade Sul Minas não abre da VPS e a busca não achou outra fonte; Torneio de
    Verão de Futsal e Baile dos Anos Dourados de Águas da Prata - Águas da Prata não é cidade do Localiza.
117. ✅ Águas da Prata (SP) no Localiza (27/12, pedido do usuário): 9ª cidade, ordem 10. Cidade e 295 fichas ativas copiadas
    do acha_facil (41 colunas em comum, mesmos ids; sem donos, fotos, e-mails nem planos). limpar-enderecos: 3 tirados
    (R. B e 2 plus codes); juntar-repetidas: 2 (JLM Construtora, Pioneiro Lava Rápido) -> 293 fichas. Onda geral: 131 no
    Google na hora (todas as elegíveis). Página /aguas-da-prata/ sem noindex, 4 sitemaps, app (api/cidades.php) já lista.
    Backup: /var/lib/guia-novo/backups/antes-aguas-da-prata-2026-12-27.sql.gz.
    Eventos: #16 33º Torneio de Verão de Futsal (05/01-04/02, 19h30, Ginásio Ciro Rodrigues de Lima, médio) e #17 Show
    Baile dos Anos Dourados com André Flora (16/01 21h, Nosso Clube, cartaz do post do Facebook da Destaqueon).
    Robô Dados pelo site rodado (--cidade=aguas-da-prata): 59 com site, 34 com algo novo. Sobre: 12 aprovados (resumidos),
    8 recusados (rede, plataforma, outra cidade, Pousada Rural "encerrou as atividades"). Horário: 3 recusados (cadastro de
    empresas, rede, grupo com várias unidades), 1 pendente (Santos Vet: site com 2 horários). ⬜ 63 dados pendentes
    (WhatsApp 7, Instagram 19, Facebook 17, e-mail 16, serviços 4) em /admin/dados-site.php. ⬜ Pousada Rural Águas da
    Prata (#86550): o site diz que fechou - tirar do app se o usuário confirmar.
118. ✅ Página "Eventos na região" /eventos/ (27/12, pedido do usuário: "botão ver mais manda para outra página com filtro").
    inc/eventos.php: eventos_regiao() + web_pagina_eventos_regiao(); rota em publico/web.php. Filtros por GET: c (cidade,
    com contagem), quando (hoje, fds, 7d, mes), gratis, q (nome/descrição/local). Ordem cronológica pela próxima data
    (igual à inicial); grupos Acontecendo agora / Hoje / mês; cartão com cidade, entrada e "faltam". Sem filtro: cache e
    Google (sitemap-paginas); com filtro: noindex e montada na hora. Inicial: 6 eventos + "Ver todos os eventos (N) e filtrar";
    agenda de cada cidade: botão "Eventos de toda a região". site.css v78.
119. ✅ Eventos de Espírito Santo do Pinhal até fevereiro (30/12, lista do usuário), direto no banco, admin 2: #18 Revei-On
    (31/12), #19 Feira Noturna Gastronômica e #20 Encontro de Violeiros (07/01), #21 NA ESTAÇÃO (16/01, Diário Oficial
    ed. 2236), #22 Bloco do Gorila (06-09/02, médio, blocodogorila.com.br), #23 Carnaval de Rua (06-09/02, grande, edital
    009/2026, ed. 2297), #24 Rota Ciclística Areia Branca (14/02). Backup: backups/antes-eventos-pinhal-2026-12-30.sql.gz.
    ⬜ completar em Admin > Eventos: local do Revei-On; horário/largada da Rota (nenhuma fonte achada, só a lista do
    usuário); tema do NA ESTAÇÃO; programação final do Carnaval de Rua; próximas datas da feira (quintas, quinzenal).
    PDF do pinhal.sp.gov.br só baixa com o cookie docok=1.
120. ✅ "Não achou a sua cidade? Inclua a sua cidade" no topo da inicial (31/12, pedido do usuário), abaixo do botão do negócio.
    Página nova publico/quero-cidade.php (estado + cidade do IBGE), que usa a mesma API do app (api/quero-cidade.php):
    pedido em Admin > Quero minha Cidade! com origem Site e aviso no celular. Cidade já atendida: mostra o link dela.
    "Peça a sua cidade" (busca de cidades sem resultado) também leva para lá, no lugar do e-mail. site.css v80.
121. 🟡 Visual novo da inicial EM TESTE (31/12, o usuário não gosta do visual atual: botões demais, verde/amarelo em tudo,
    emojis, letras grossas, falta de fotos). /inicio-nova.php (noindex, sem anúncios, não conta visita), assets/novo.css
    (preso em body.novo, por cima do site.css), inc/visual-novo.php (ícones MDI).
    2ª versão (31/12): sem foto por cidade (carregaria com mais cidades), paisagem do app no topo, menu verde, seções coloridas, botão preto da Play. A inicial de verdade (index.php) não mudou. O usuário vai pedindo ajustes; aprovado,
    levar para index.php e depois cidade, listas, ficha e eventos.
    3ª versão (31/12): refeita pela imagem que o usuário mandou (desenho da cidade em assets/cidade.jpg, recortado dela, com a
    placa RESTAURANTE corrigida; miniaturas das cidades do Wikimedia com crédito no rodapé; ícones coloridos Fluent Emoji Flat
    em assets/icones/; contagens de verdade; tela real do app; rodapé próprio). Sem App Store (app não está lá).
    Ficha em teste (31/12, o usuário gostou da inicial de teste): /ficha-nova.php?id=N (noindex, sem anúncio, não conta visita;
    toques em WhatsApp/ligar contam). É web_pagina_ficha() de verdade vestida por vestir_visual_novo() (inc/visual-novo.php:
    CSS, menu, rodape_novo()). emoji_area() devolve ícone de traço quando $GLOBALS['visual_novo'] está ligado. Mudou o
    novo.css: subir VISUAL_NOVO_CSS. Exemplos: 103614 (Destaque) e 64122 (grátis). ⬜ aprovação para trocar as páginas de verdade.
122. ✅ Visual novo NO AR no site inteiro e na administração (31/12, usuário: "ficou perfeito, pode trocar o site completo").
    site.css = estrutura; novo.css = visual, por cima (body.novo). Os dois saem de estilos_do_site() em inc/visual-novo.php:
    mudou qualquer um, subir VISUAL_NOVO_CSS. Rodapé em rodape_novo(); emoji_area() agora devolve ícone de traço (icone()).
    index.php refeita (a antiga e tudo o mais em /root/guia-novo-antes-visual-novo-20261231.tar.gz); inicio-nova.php e
    ficha-nova.php só redirecionam. Títulos, endereços, dados do Google, anúncios e contagem de visitas iguais.
    ⬜ o usuário vai pedir melhorias na administração (ainda tem emojis nas telas de dentro). Relatório de impressão, e-mails e
    a imagem de compartilhar (og/story/capa de evento) seguem no visual antigo.
123. ✅ Menu lateral na administração (31/12, pedido do usuário: "igual ao do QMO", tirar o que não usa, unir o parecido).
    De 31 itens para 11, em grupos; o parecido virou abas no alto da página. Tudo em admin_menu() (inc/admin.php); telas
    filhas em ADMIN_FILHAS (Voltar e caminho); fora do menu em ADMIN_OUTRAS (Configurações > Outras telas): confirmar,
    chamar, seguir-instagram e localizabot. Contador amarelo = alguém esperando; cinza = fila dos robôs. Tela nova: pôr em
    admin_menu(). Uso medido nos logs do Apache (até 40 dias). Antes: /root/servidor-antes-menu-lateral-20261231.
124. ✅ Restos do estilo antigo (31/12, print do usuário em Dados): os <style> de dentro das telas do admin e do painel e o
    site.css passaram às medidas novas (cantos, bordas finas, pesos até 700, Figtree); quadros do admin brancos; emojis
    trocados por texto ou ícone (ficam só em mensagens de WhatsApp/Instagram/aviso no celular e no texto dos donos).
    Revisar fichas: explicação fechada em "Como funciona" e, em Dados, rótulo à esquerda e campo à direita.
    Antes: /root/servidor-antes-css-admin-20261231.
125. ✅ Foto no topo da página da cidade (31/12, fotos e pedido do usuário), com o efeito da inicial: São João (pôr do sol) e
    Mococa (Matriz de São Sebastião à noite). Outra cidade: pôr publico/assets/topo/<slug>.jpg e uma linha em FOTOS_TOPO
    (inc/visual-novo.php), subir VISUAL_NOVO_CSS e limpar o cache. Torre na beirada esquerda = regra própria no novo.css.
    A miniatura de São João na inicial também passou a ser a foto nova. ⬜ autor das duas fotos (crédito), se o usuário souber.
126. 🟡 App 1.22.0 com o visual novo do site (31/12, pedido do usuário). src/tema.ts (cores, RAIO 12, RAIO_BOTAO), letras até
    700, cantos menores; Cabecalho.tsx: desenho da cidade (assets/ilustracoes/topo.jpg), logo + "Fácil" amarelo, busca branca
    com lupa amarela; inicial com 8 atalhos e foto da cidade (cidades.php manda 'foto': assets/topo/app-<slug>.jpg, 1000x800,
    já misturada no verde, assunto à direita; cidade nova com foto não precisa de versão nova). Só sintaxe conferida na VPS
    (sem node_modules): tipos com .\scripts\tudo.ps1 -Tipo apk -ComTestes. ⬜ usuário: push, testar o APK, subir o .aab na Play
    e salvar "1.22.0" em Admin > Configurações > Aplicativo depois de liberada.
127. ✅ scripts/tudo.ps1: clang caía no build ("frontend command failed due to signal", 31/12). O ninja abria um compilador por
    núcleo; agora há limite pela memória do PC (CMAKE_JOB_POOLS no começo do android/build.gradle) e até 3 tentativas de
    onde parou. ⬜ confirmar no PC do usuário (não dá para rodar o PowerShell na VPS).
