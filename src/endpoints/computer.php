<?php

// Registrar ou atualizar computador (apenas log, não salva em tabela separada)
function registerComputer($db, $data) {
    $required = ['hostname'];
    $missing = validateRequired($data, $required);
    
    if (!empty($missing)) {
        jsonResponse([
            'success' => false,
            'message' => 'Campos obrigatórios ausentes',
            'missing_fields' => $missing
        ], 400);
    }
    
    // Como não temos tabela de computadores, apenas retornamos sucesso
    jsonResponse([
        'success' => true,
        'message' => 'Computador registrado (via activity_events)',
        'data' => [
            'hostname' => $data['hostname']
        ]
    ], 201);
}

// Listar computadores baseado nas atividades
function getComputers($db, $params) {
    try {
        $where = [];
        $bindings = [];
        
        if (isset($params['hostname'])) {
            $where[] = "hostname LIKE :hostname";
            $bindings[':hostname'] = '%' . $params['hostname'] . '%';
        }
        
        $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';
        
        // Lista de computadores e última atividade saem do índice
        // (hostname, username, start_time); a contagem considera só o dia atual
        $sql = "SELECT 
                    c.hostname,
                    c.username,
                    COALESCE(ma.last_activity, c.last_start) as last_activity,
                    COALESCE(TIMESTAMPDIFF(SECOND, ma.last_activity, NOW()), 999999) as seconds_since_last,
                    CASE 
                        -- Offline: sem snapshot de telas nos últimos 5 minutos
                        WHEN ws.timestamp IS NULL THEN 'offline'
                        -- Ativo: input (mouse/teclado) < 60 segundos
                        WHEN ma.last_activity IS NOT NULL AND TIMESTAMPDIFF(SECOND, ma.last_activity, NOW()) < 60 THEN 'active'
                        -- Inativo: input > 60 segundos mas tem snapshot de telas
                        ELSE 'inactive'
                    END as status,
                    COALESCE(hoje.total, 0) as activities_today
                FROM (
                    SELECT hostname, username, MAX(start_time) as last_start
                    FROM activity_events
                    $whereClause
                    GROUP BY hostname, username
                ) c
                LEFT JOIN (
                    SELECT hostname, username, COUNT(*) as total
                    FROM activity_events
                    WHERE start_time >= CURDATE()
                    GROUP BY hostname, username
                ) hoje ON hoje.hostname = c.hostname AND hoje.username = c.username
                LEFT JOIN last_mouse_activity ma ON ma.hostname = c.hostname AND ma.username = c.username
                LEFT JOIN windows_snapshot ws ON ws.hostname = c.hostname AND ws.username = c.username
                    AND ws.timestamp > DATE_SUB(NOW(), INTERVAL 5 MINUTE)
                ORDER BY last_activity DESC";
        
        $stmt = $db->prepare($sql);
        $stmt->execute($bindings);
        
        $computers = $stmt->fetchAll();
        
        // Adicionar ID fictício para cada computador
        foreach ($computers as $key => $computer) {
            $computers[$key]['id'] = $key + 1;
            $computers[$key]['os_type'] = null;
            $computers[$key]['os_version'] = null;
        }
        
        jsonResponse([
            'success' => true,
            'data' => $computers,
            'total' => count($computers)
        ]);
        
    } catch (PDOException $e) {
        jsonResponse([
            'success' => false,
            'message' => 'Erro ao buscar computadores',
            'error' => $e->getMessage()
        ], 500);
    }
}
// Obter atividade atual/em tempo real de um computador
function getCurrentActivity($db, $hostname, $username) {
    try {
        // Buscar a atividade mais recente (últimos 5 minutos)
        $sql = "SELECT 
                    id,
                    hostname,
                    username,
                    executable,
                    pid,
                    window_title,
                    start_time,
                    end_time,
                    duration_seconds,
                    TIMESTAMPDIFF(SECOND, start_time, COALESCE(end_time, NOW())) as current_duration,
                    CASE 
                        WHEN start_time > DATE_SUB(NOW(), INTERVAL 2 MINUTE) THEN 'active'
                        WHEN start_time > DATE_SUB(NOW(), INTERVAL 5 MINUTE) THEN 'recent'
                        ELSE 'old'
                    END as activity_status
                FROM activity_events 
                WHERE hostname = :hostname 
                AND username = :username
                AND start_time > DATE_SUB(NOW(), INTERVAL 5 MINUTE)
                ORDER BY start_time DESC 
                LIMIT 1";
        
        $stmt = $db->prepare($sql);
        $stmt->execute([
            ':hostname' => $hostname,
            ':username' => $username
        ]);
        
        $activity = $stmt->fetch();
        
        if (!$activity) {
            jsonResponse([
                'success' => false,
                'message' => 'Nenhuma atividade recente encontrada'
            ], 404);
        }
        
        jsonResponse([
            'success' => true,
            'data' => $activity
        ]);
        
    } catch (PDOException $e) {
        jsonResponse([
            'success' => false,
            'message' => 'Erro ao buscar atividade atual',
            'error' => $e->getMessage()
        ], 500);
    }
}
// Obter histórico de atividades recentes de um computador
function getRecentActivities($db, $hostname, $username, $params) {
    try {
        $minutes = isset($params['minutes']) ? (int)$params['minutes'] : 30;
        
        $sql = "SELECT 
                    id,
                    hostname,
                    username,
                    executable,
                    pid,
                    window_title,
                    start_time,
                    end_time,
                    duration_seconds,
                    TIMESTAMPDIFF(SECOND, start_time, COALESCE(end_time, NOW())) as current_duration
                FROM activity_events 
                WHERE hostname = :hostname 
                AND username = :username
                AND start_time > DATE_SUB(NOW(), INTERVAL :minutes MINUTE)
                ORDER BY start_time DESC 
                LIMIT 50";
        
        $stmt = $db->prepare($sql);
        $stmt->execute([
            ':hostname' => $hostname,
            ':username' => $username,
            ':minutes' => $minutes
        ]);
        
        $activities = $stmt->fetchAll();
        
        // Calcular estatísticas
        $totalTime = 0;
        $apps = [];
        foreach ($activities as $activity) {
            $duration = $activity['duration_seconds'] ?? $activity['current_duration'];
            $totalTime += $duration;
            
            $exe = $activity['executable'];
            if (!isset($apps[$exe])) {
                $apps[$exe] = ['count' => 0, 'time' => 0];
            }
            $apps[$exe]['count']++;
            $apps[$exe]['time'] += $duration;
        }
        
        // Top 5 apps
        arsort($apps);
        $topApps = array_slice($apps, 0, 5, true);
        $topAppsList = [];
        foreach ($topApps as $exe => $data) {
            $topAppsList[] = [
                'executable' => $exe,
                'count' => $data['count'],
                'total_time' => $data['time']
            ];
        }
        
        jsonResponse([
            'success' => true,
            'data' => [
                'activities' => $activities,
                'stats' => [
                    'total_activities' => count($activities),
                    'total_time_seconds' => $totalTime,
                    'top_apps' => $topAppsList,
                    'period_minutes' => $minutes
                ]
            ]
        ]);
        
    } catch (PDOException $e) {
        jsonResponse([
            'success' => false,
            'message' => 'Erro ao buscar atividades recentes',
            'error' => $e->getMessage()
        ], 500);
    }
}

// Deletar todos os registros de atividade de um computador (admin)
function deleteComputerRecords($db, $hostname, $username) {
    require_once __DIR__ . '/../middleware/auth.php';
    $admin = requireAdmin($db);
    
    try {
        $deletedRows = [];
        
        $db->beginTransaction();
        
        // Deletar de todas as tabelas de atividade
        $tables = [
            'activity_events',
            'activity_periods',
            'daily_activity_summary',
            'last_mouse_activity',
            'windows_snapshot'
        ];
        
        foreach ($tables as $table) {
            $stmt = $db->prepare("DELETE FROM `$table` WHERE hostname = :hostname AND username = :username");
            $stmt->execute([
                ':hostname' => $hostname,
                ':username' => $username
            ]);
            $deletedRows[$table] = $stmt->rowCount();
        }
        
        $db->commit();
        
        $totalDeleted = array_sum($deletedRows);
        
        // Log da ação
        require_once __DIR__ . '/../middleware/auth.php';
        logUserActivity($db, $admin['id'], 'computer_records_delete', 
            "Deletou $totalDeleted registros de atividade do computador: $hostname ($username)");
        
        jsonResponse([
            'success' => true,
            'message' => "Registros de atividade deletados com sucesso",
            'deleted_by_table' => $deletedRows,
            'total_deleted' => $totalDeleted
        ]);
        
    } catch (PDOException $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        jsonResponse([
            'success' => false,
            'message' => 'Erro ao deletar registros',
            'error' => $e->getMessage()
        ], 500);
    }
}

