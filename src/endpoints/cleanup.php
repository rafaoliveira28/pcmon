<?php

/**
 * Endpoint para limpeza de dados do banco
 */

// Limpa TODOS os dados (TRUNCATE em todas as tabelas)
function cleanupAll($db) {
    try {
        // Lista de tabelas para limpar
        $tables = [
            'activity_events',
            'activity_periods',
            'daily_activity_summary',
            'last_mouse_activity', 
            'windows_snapshot',
            'user_sessions',
            'user_activity_log'
        ];
        
        // TRUNCATE faz commit implícito, não usa transação
        foreach ($tables as $table) {
            $stmt = $db->prepare("TRUNCATE TABLE `$table`");
            $stmt->execute();
        }
        
        return [
            'success' => true,
            'message' => 'Todos os dados foram removidos com sucesso',
            'tables_cleaned' => $tables
        ];
        
    } catch (PDOException $e) {
        http_response_code(500);
        return [
            'success' => false,
            'error' => 'Erro ao limpar dados: ' . $e->getMessage()
        ];
    }
}

// Apaga em lotes, cada um com commit próprio, para não travar a gravação dos agentes
function deleteInBatches($db, $table, $condition, $batchSize = 5000) {
    $stmt = $db->prepare("DELETE FROM `$table` WHERE $condition LIMIT $batchSize");
    $total = 0;
    
    do {
        $stmt->execute();
        $deleted = $stmt->rowCount();
        $total += $deleted;
    } while ($deleted === $batchSize);
    
    return $total;
}

// Limpa dados mais antigos que 7 dias
function cleanupOldData($db) {
    try {
        // A limpeza pode ser longa: não interromper se o navegador desconectar
        set_time_limit(0);
        ignore_user_abort(true);
        
        $conditions = [
            'activity_events' => 'start_time < CURDATE() - INTERVAL 7 DAY',
            'activity_periods' => 'start_time < CURDATE() - INTERVAL 7 DAY',
            'daily_activity_summary' => 'date < CURDATE() - INTERVAL 7 DAY',
            'last_mouse_activity' => 'last_activity < CURDATE() - INTERVAL 7 DAY',
            'windows_snapshot' => 'timestamp < CURDATE() - INTERVAL 7 DAY'
        ];
        
        $deletedRows = [];
        foreach ($conditions as $table => $condition) {
            $deletedRows[$table] = deleteInBatches($db, $table, $condition);
        }
        
        $totalDeleted = array_sum($deletedRows);
        
        return [
            'success' => true,
            'message' => "Removidos $totalDeleted registros com mais de 7 dias",
            'deleted_by_table' => $deletedRows,
            'total_deleted' => $totalDeleted
        ];
        
    } catch (PDOException $e) {
        http_response_code(500);
        return [
            'success' => false,
            'error' => 'Erro ao limpar dados antigos: ' . $e->getMessage()
        ];
    }
}
