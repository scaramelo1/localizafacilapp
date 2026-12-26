-- Passo 110 (26/12): aviso de versão nova no celular.
-- versao: versão do app em cada aparelho (o app manda a partir da 1.20.0; NULL = 1.19 ou mais velho, ou ainda não abriu).
ALTER TABLE avisos_publico
  ADD COLUMN versao VARCHAR(12) NULL AFTER cidade;

-- Cada aviso de versão nova que saiu: 'nova' (quando a versão é informada em /admin/app.php) e 'lembrete' (7 dias depois).
CREATE TABLE IF NOT EXISTS versao_avisos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  versao VARCHAR(12) NOT NULL,
  tipo VARCHAR(10) NOT NULL,
  titulo VARCHAR(80) NOT NULL,
  texto VARCHAR(200) NOT NULL,
  aparelhos INT NOT NULL DEFAULT 0,
  entregues INT NOT NULL DEFAULT 0,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY (versao, tipo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
