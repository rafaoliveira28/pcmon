-- Aceita emoji e caracteres especiais em window_title. Em latin1 esses títulos
-- (inclusive todos os do Edge, que têm um espaço invisível) davam erro 500.
-- ATENÇÃO: reconstrói a tabela e bloqueia a gravação enquanto roda. Execute
-- depois da limpeza dos dados antigos ou fora do expediente.
ALTER TABLE activity_events
    MODIFY window_title TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL;
