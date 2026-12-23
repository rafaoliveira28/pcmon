-- Índices para as consultas do painel em activity_events.
-- ONLINE: não bloqueia a gravação dos agentes durante a criação.
ALTER ONLINE TABLE activity_events
    ADD INDEX IF NOT EXISTS idx_start_time (start_time),
    ADD INDEX IF NOT EXISTS idx_host_user_start (hostname, username, start_time),
    ADD INDEX IF NOT EXISTS idx_user_start (username, start_time);
