-- Passo 106 (25/12): entrar também com e-mail e senha (além do Google), com confirmação do e-mail e "esqueci a senha".
-- email_confirmado = 0 só para quem criou conta com senha e ainda não abriu o link do e-mail (não consegue entrar).
-- As contas do Google já têm o e-mail confirmado pelo Google (padrão 1).
ALTER TABLE usuarios
  ADD COLUMN email_confirmado TINYINT(1) NOT NULL DEFAULT 1 AFTER senha_hash;

-- Links mandados por e-mail: 'confirmar' (ativar a conta nova, vale 2 dias) e 'senha' (criar senha nova, vale 1 hora).
-- O banco só guarda o hash do código; cada link funciona uma vez.
CREATE TABLE IF NOT EXISTS senha_codigos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT NOT NULL,
  tipo ENUM('confirmar','senha') NOT NULL,
  codigo_hash CHAR(64) NOT NULL UNIQUE,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expira_em DATETIME NOT NULL,
  usado_em DATETIME NULL,
  KEY (usuario_id, criado_em),
  CONSTRAINT fk_senhacod_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
