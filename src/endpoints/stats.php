<?php

// Obter estatísticas diárias calculadas em tempo real
function getDailyStats($db, $params) {
    try {
        $where = ['1=1'];
        $bindings = [];
        
        if (isset($params['hostname'])) {
            $where[] = "hostname = :hostname";
            $bindings[':hostname'] = $params['hostname'];
        }
        
        if (isset($params['username'])) {
            $where[] = "username = :username";
            $bindings[':username'] = $params['username'];
        }
        
        if (isset($params['date'])) {
            $where[] = "start_time >= CAST(:date AS DATE) AND start_time < CAST(:date AS DATE) + INTERVAL 1 DAY";
            $bindings[':date'] = $params['date'];
        } else {
            // Por padrão, últimos 7 dias
            $where[] = "start_time >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
        }
        
        $whereClause = 'WHERE ' . implode(' AND ', $where);
        
        // Agrupa primeiro por aplicativo e depois por usuário/dia, para obter o
        // aplicativo mais usado sem reler a tabela a cada linha do resultado
        $sql = "SELECT 
                    date,
                    hostname,
                    username,
                    SUM(app_seconds) as total_active_time_seconds,
                    SUM(app_count) as total_activities,
                    COUNT(executable) as total_applications,
                    SUBSTRING_INDEX(GROUP_CONCAT(executable ORDER BY app_count DESC SEPARATOR '|'), '|', 1) as most_used_app
                FROM (
                    SELECT 
                        DATE(start_time) as date,
                        hostname,
                        username,
                        executable,
                        SUM(duration_seconds) as app_seconds,
                        COUNT(*) as app_count
                    FROM activity_events
                    $whereClause
                    GROUP BY DATE(start_time), hostname, username, executable
                ) por_app
                GROUP BY date, hostname, username
                ORDER BY date DESC";
        
        $stmt = $db->prepare($sql);
        $stmt->execute($bindings);
        
        $stats = $stmt->fetchAll();
        
        jsonResponse([
            'success' => true,
            'data' => $stats,
            'total' => count($stats)
        ]);
        
    } catch (PDOException $e) {
        jsonResponse([
            'success' => false,
            'message' => 'Erro ao buscar estatísticas',
            'error' => $e->getMessage()
        ], 500);
    }
}

// Gerar estatísticas em tempo real (não salva no banco)
function getRealTimeStats($db, $params) {
    try {
        $where = [];
        $bindings = [];
        
        if (isset($params['hostname'])) {
            $where[] = "hostname = :hostname";
            $bindings[':hostname'] = $params['hostname'];
        }
        
        if (isset($params['username'])) {
            $where[] = "username = :username";
            $bindings[':username'] = $params['username'];
        }
        
        if (isset($params['date'])) {
            $where[] = "start_time >= CAST(:date AS DATE) AND start_time < CAST(:date AS DATE) + INTERVAL 1 DAY";
            $bindings[':date'] = $params['date'];
        } else {
            $where[] = "DATE(start_time) = CURDATE()";
        }
        
        $whereClause = 'WHERE ' . implode(' AND ', $where);
        
        // Total de tempo ativo
        $sql = "SELECT 
                    SUM(duration_second) as total_time,
                    COUNT(*) as total_activities,
                    COUNT(DISTINCT executable) as unique_apps,
                    executable as most_used_app,
                    COUNT(*) as app_count
                FROM window_activities 
                $whereClause
                GROUP BY executable
                ORDER BY app_count DESC
                LIMIT 1";
        
        $stmt = $db->prepare($sql);
        $stmt->execute($bindings);
        $result = $stmt->fetch();
        
        jsonResponse([
            'success' => true,
            'data' => $result ?: [
                'total_time' => 0,
                'total_activities' => 0,
                'unique_apps' => 0,
                'most_used_app' => null
            ]
        ]);
        
    } catch (PDOException $e) {
        jsonResponse([
            'success' => false,
            'message' => 'Erro ao calcular estatísticas',
            'error' => $e->getMessage()
        ], 500);
    }
}
