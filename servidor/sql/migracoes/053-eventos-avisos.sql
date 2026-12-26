-- Passo 108 (26/12): avisos automáticos dos eventos no celular.
-- tamanho: quantos avisos o evento ganha (pequeno = 1 no dia, 4 h antes; médio = 3 dias antes + no dia de manhã;
-- grande = 7 dias antes + véspera às 18h + no dia de manhã). Regras e envio em inc/eventos-avisos.php.
ALTER TABLE eventos
  ADD COLUMN tamanho ENUM('pequeno','medio','grande') NOT NULL DEFAULT 'pequeno' AFTER preco;

-- Cada aviso que saiu (ou foi pulado) para uma cidade. Um evento pode estar em vários (aviso que junta eventos).
-- tipo: 'dia', 'vespera', '3d', '7d', 'resumo' (sexta 17h), 'lembrete' (quem tocou em "Me lembrar"), 'teste'.
CREATE TABLE IF NOT EXISTS eventos_avisos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  cidade VARCHAR(40) NOT NULL,
  tipo VARCHAR(10) NOT NULL,
  titulo VARCHAR(80) NOT NULL,
  texto VARCHAR(200) NOT NULL,
  situacao ENUM('enviado','pulado') NOT NULL DEFAULT 'enviado',
  motivo VARCHAR(120) NULL,
  aparelhos INT NOT NULL DEFAULT 0,
  entregues INT NOT NULL DEFAULT 0,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (cidade, criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Quais eventos entraram em cada aviso, e em que momento (um momento por evento: não repete).
CREATE TABLE IF NOT EXISTS eventos_avisos_itens (
  aviso_id INT NOT NULL,
  evento_id INT NOT NULL,
  momento VARCHAR(10) NOT NULL,
  PRIMARY KEY (evento_id, momento),
  KEY (aviso_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- "Me lembrar" no app: este aparelho quer o aviso deste evento (vale mesmo se o evento for de outra cidade).
CREATE TABLE IF NOT EXISTS eventos_lembretes (
  token VARCHAR(200) NOT NULL,
  evento_id INT NOT NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  avisado_em DATETIME NULL,
  PRIMARY KEY (token, evento_id),
  KEY (evento_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
