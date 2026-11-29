<?php
/**
 * Shared filter query builder for pedidos list and CSV export.
 */

function pedidosConstruirFiltros(PDO $pdo, array $filtros, ?array $servidoresList = null): array
{
    $where = [];
    $params = [];

    if (empty($filtros['todo_periodo'])) {
        $dataInicio = trim((string)($filtros['data_inicio'] ?? ''));
        $dataFim = trim((string)($filtros['data_fim'] ?? ''));
        if ($dataInicio !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataInicio)) {
            $where[] = 'criado_em >= :data_inicio';
            $params[':data_inicio'] = $dataInicio . ' 00:00:00';
        }
        if ($dataFim !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataFim)) {
            $where[] = 'criado_em <= :data_fim';
            $params[':data_fim'] = $dataFim . ' 23:59:59';
        }
    }

    $status = trim((string)($filtros['status'] ?? ''));
    if (!empty($filtros['apenas_aprovados'])) {
        $where[] = "status = 'pago'";
    } elseif ($status !== '') {
        $where[] = 'status = :status';
        $params[':status'] = $status;
    }

    $metodo = trim((string)($filtros['metodo'] ?? ''));
    if ($metodo !== '') {
        $where[] = 'metodo_pagamento = :metodo';
        $params[':metodo'] = $metodo;
    }

    $filtroServidor = trim((string)($filtros['servidor'] ?? ''));
    if ($filtroServidor !== '') {
        $srvInfo = null;
        if ($servidoresList !== null) {
            foreach ($servidoresList as $s) {
                if ((string)$s['id'] === $filtroServidor || strcasecmp($s['servername'], $filtroServidor) === 0 || strcasecmp((string)($s['nome'] ?? ''), $filtroServidor) === 0) {
                    $srvInfo = $s;
                    break;
                }
            }
        } else {
            $stmtSrv = $pdo->prepare('SELECT id, servername, nome FROM servidores WHERE id = :sid OR servername = :sname OR nome = :snome LIMIT 1');
            $stmtSrv->execute([
                ':sid' => is_numeric($filtroServidor) ? (int)$filtroServidor : 0,
                ':sname' => $filtroServidor,
                ':snome' => $filtroServidor,
            ]);
            $srvInfo = $stmtSrv->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        if ($srvInfo) {
            $where[] = '(servidor_id = :srv_id OR servidor = :srv_name OR servidor = :srv_nome OR servidor LIKE :srv_like)';
            $params[':srv_id'] = (int)$srvInfo['id'];
            $params[':srv_name'] = $srvInfo['servername'];
            $params[':srv_nome'] = $srvInfo['nome'];
            $params[':srv_like'] = "%{$srvInfo['servername']}%";
        } else {
            $where[] = '(servidor_id = :srv_id OR servidor LIKE :srv_like)';
            $params[':srv_id'] = is_numeric($filtroServidor) ? (int)$filtroServidor : 0;
            $params[':srv_like'] = "%{$filtroServidor}%";
        }
    }

    $busca = trim((string)($filtros['busca'] ?? ''));
    if ($busca !== '') {
        $where[] = '(nick LIKE :busca OR destinatario LIKE :busca OR txid LIKE :busca OR payer_email LIKE :busca OR payer_cpf LIKE :busca OR servidor LIKE :busca OR vip_nome LIKE :busca)';
        $params[':busca'] = "%{$busca}%";
    }

    return [
        'whereSql' => $where ? 'WHERE ' . implode(' AND ', $where) : '',
        'params' => $params,
    ];
}
