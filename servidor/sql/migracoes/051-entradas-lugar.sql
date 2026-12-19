-- 19/12 (pedido do usuário: página de números no formato da do QMO): lugar (pelo IP, base DB-IP; o IP não é guardado)
-- e aparelho de cada chegada ao site, para o mapa e o quadro "Aparelho" de /admin/numeros.php.
ALTER TABLE entradas_hora
  ADD COLUMN pais CHAR(2) NULL AFTER pre,
  ADD COLUMN uf CHAR(2) NULL AFTER pais,
  ADD COLUMN cidade_ip VARCHAR(80) NULL AFTER uf,
  ADD COLUMN lat DECIMAL(6,2) NULL AFTER cidade_ip,
  ADD COLUMN lon DECIMAL(6,2) NULL AFTER lat,
  ADD COLUMN aparelho VARCHAR(10) NULL AFTER lon;
