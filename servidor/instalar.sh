#!/usr/bin/env bash
# Guia novo (Plano D, nome provisório) — instalação/atualização na VPS (rodar como root). Pode rodar de novo sem estragar nada.
#   bash instalar.sh              cria/atualiza banco, config e publicação
set -euo pipefail
cd "$(dirname "$0")"
RAIZ="$(pwd)"
NOME=guia-novo
BANCO=guia_novo
CONF_DIR=/etc/$NOME
CONF=$CONF_DIR/config.php
DADOS=/var/lib/$NOME
APACHE_SSL=/etc/apache2/sites-enabled/fsadesigners-le-ssl.conf
[ "$(id -u)" = 0 ] || { echo "Rode como root: sudo bash $0"; exit 1; }

# 1. banco e configuração (senha sorteada na primeira vez)
if [ ! -f "$CONF" ]; then
  SENHA="$(head -c 24 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | head -c 28)"
  mysql <<SQL
CREATE DATABASE IF NOT EXISTS $BANCO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$BANCO'@'localhost' IDENTIFIED BY '$SENHA';
ALTER USER '$BANCO'@'localhost' IDENTIFIED BY '$SENHA';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES ON $BANCO.* TO '$BANCO'@'localhost';
FLUSH PRIVILEGES;
SQL
  mkdir -p "$CONF_DIR"
  cat > "$CONF" <<PHP
<?php
return [
    'db_host' => 'localhost',
    'db_nome' => '$BANCO',
    'db_usuario' => '$BANCO',
    'db_senha' => '$SENHA',
    'url' => '/$NOME',
    'https' => true,
    'endereco_publico' => 'https://fsadesigners.com.br/guia-novo/',
    'dados_dir' => '$DADOS',
    // Mercado Pago (assinatura recorrente no cartão): 'desligado' | 'sandbox' | 'producao'
    'mp_modo' => 'desligado',
    'sem_google' => true,   // Plano D: enquanto estiver no domínio da FSA, nada vai para o Google
    // Página de divulgação, termos e privacidade (vazio = não aparece / "em breve")
    'contato_email' => '',
    'contato_whatsapp' => '',          // ex.: '19999999999'
    'instagram' => '',                 // ex.: 'localizafacil'
    'link_play' => '',                 // link da Play Store quando publicar
    'link_app_store' => '',            // link da App Store quando publicar
    // Entrar com o Google (console.cloud.google.com > Credenciais > ID do cliente OAuth, tipo Aplicativo da Web;
    // URI de redirecionamento: https://fsadesigners.com.br/guia-novo/google/retorno.php)
    'google_client_id' => '',
    'google_client_secret' => '',
    'mp_access_token' => '',
    'mp_webhook_secret' => '',
];
PHP
  chown root:www-data "$CONF_DIR" "$CONF"; chmod 750 "$CONF_DIR"; chmod 640 "$CONF"
  echo "✔ banco $BANCO e $CONF criados"
else
  echo "• $CONF já existe (mantido)"
fi

# 2. tabelas + mudanças numeradas (cada uma uma vez, com backup antes)
mkdir -p /var/backups/$NOME && chmod 700 /var/backups/$NOME
mysql $BANCO < sql/schema.sql
mysql $BANCO -e "CREATE TABLE IF NOT EXISTS migracoes (nome VARCHAR(100) PRIMARY KEY, aplicada_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)"
for f in sql/migracoes/*.sql; do
  [ -e "$f" ] || continue
  n="$(basename "$f")"
  if [ -z "$(mysql -N $BANCO -e "SELECT 1 FROM migracoes WHERE nome = '$n'")" ]; then
    b="/var/backups/$NOME/antes-$n-$(date +%Y%m%d%H%M%S).sql.gz"
    mysqldump --single-transaction $BANCO | gzip > "$b"
    mysql $BANCO < "$f"
    mysql $BANCO -e "INSERT INTO migracoes (nome) VALUES ('$n')"
    echo "✔ mudança $n aplicada (backup em $b)"
  fi
done
mysql $BANCO < sql/categorias.sql   # depois das mudanças: usa colunas novas (cor)
echo "✔ tabelas conferidas"
mkdir -p $DADOS/fotos && chown -R www-data:www-data $DADOS && chmod 750 $DADOS $DADOS/fotos

# 3. arquivos e publicação em https://fsadesigners.com.br/guia-novo/ (sem domínio próprio por enquanto)
find "$RAIZ" -type d -exec chmod 755 {} +
find "$RAIZ" -type f -exec chmod 644 {} +
chmod 755 "$RAIZ/instalar.sh" "$RAIZ/publicar-apk.sh" "$RAIZ/importar-leads.php" "$RAIZ/geocodificar.php"
ln -sfn "$RAIZ/publico" /var/www/fsa-designer/$NOME
echo "✔ /var/www/fsa-designer/$NOME -> $RAIZ/publico"

# 4. Apache: sem marca d'água de protótipo (a API devolve JSON)
# (acrescenta "|localiza-facil/" no fim da lista de exceções da LocationMatch "^/(?!assets/|...)[^/]+/")
if grep -q 'LocationMatch "^/(?!assets/' "$APACHE_SSL" && ! grep -q "|$NOME/" "$APACHE_SSL"; then
  cp "$APACHE_SSL" "/root/fsadesigners-le-ssl.conf.antes-$NOME.$(date +%Y%m%d%H%M%S)"
  sed -i "/LocationMatch \"^\/(?!assets\//s#/)\[^/\]+/\">#/|$NOME/)[^/]+/\">#" "$APACHE_SSL"
  if apache2ctl configtest; then systemctl reload apache2; echo "✔ Apache recarregado"
  else echo "✘ configtest falhou; voltando a cópia"; cp "$(ls -t /root/fsadesigners-le-ssl.conf.antes-$NOME.* | head -1)" "$APACHE_SSL"; exit 1; fi
else
  echo "• Apache já ajustado (ou padrão diferente; confira a LocationMatch em $APACHE_SSL)"
fi
# 20/11 (lançamento): só as visitas do Google, de hora em hora (/admin/google.php). Avisos e relatório mensal continuam
# no cron do acha-facil, que usa o mesmo cadastro de donos; ligar aqui só quando o Acha Fácil sair do ar.
cat > /etc/cron.d/$NOME <<CRON
23 * * * * root php $RAIZ/google-visitas.php >/dev/null 2>&1
# 21/11: fila de e-mails (inc/email.php), de minuto em minuto, como www-data (mesmo dono dos arquivos do admin)
* * * * * www-data php $RAIZ/enviar-emails.php >> /var/log/guia-novo-emails.log 2>&1
# 22/11 (passo 45): catálogo - ofertas vencidas saem da busca (madrugada) e lembrete semanal aos Destaque (segunda, 10h23)
17 3 * * * www-data php $RAIZ/catalogo-diario.php >> /var/log/guia-novo-catalogo.log 2>&1
23 10 * * 1 www-data php $RAIZ/catalogo-semanal.php >> /var/log/guia-novo-catalogo.log 2>&1
# 23/11 (passo 76): páginas de cidade e de área sempre prontas no cache (o Google não pega página lenta)
*/10 * * * * www-data php $RAIZ/aquecer-cache.php >> /var/log/guia-novo-cache.log 2>&1
*/10 * * * * www-data php $RAIZ/eventos-avisos.php >> /var/log/guia-novo-eventos-avisos.log 2>&1
*/10 * * * * www-data php $RAIZ/versao-aviso.php >> /var/log/guia-novo-versao-aviso.log 2>&1
# 25/11 (passo 85): LocalizaBot no WhatsApp - responde o que o webhook deixou sem resposta
* * * * * www-data php $RAIZ/localizabot-pendentes.php >> /var/log/guia-novo-localizabot.log 2>&1
# 25/11 (passo 87): aparições na pesquisa do Google (Search Console), 2x por dia; sem a chave só registra o aviso
41 7,16 * * * www-data php $RAIZ/google-pesquisa.php >> /var/log/guia-novo-google-pesquisa.log 2>&1
CRON
chmod 644 /etc/cron.d/$NOME
for l in /var/log/guia-novo-google-pesquisa.log /var/log/guia-novo-eventos-avisos.log /var/log/guia-novo-versao-aviso.log; do touch $l; chown www-data:www-data $l; done   # 25/11: cron roda como www-data
# chave do Search Console (passo 87): o PHP (www-data) precisa ler
[ -f $CONF_DIR/search-console.json ] && chown root:www-data $CONF_DIR/search-console.json && chmod 640 $CONF_DIR/search-console.json
echo; echo "Pronto: https://fsadesigners.com.br/guia-novo/"
