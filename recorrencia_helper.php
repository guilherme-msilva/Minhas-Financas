<?php
// Helper centralizado para Transações Recorrentes e Parceladas

/**
 * Remove eventual sufixo "( X/Y )" no final da descrição e, se for parcelamento
 * ($fim > 1), adiciona automaticamente " ($atual/$fim)".
 * Assinaturas indeterminadas ($fim === -1) ficam sem sufixo.
 */
function formatarDescricaoParcela(string $descricao, int $atual, int $fim): string {
    $limpa = trim(preg_replace('/\s*\(\s*\d+\s*\/\s*\d+\s*\)\s*$/u', '', $descricao));
    if ($fim > 1) {
        return $limpa . " ($atual/$fim)";
    }
    return $limpa;
}

/**
 * Avança exatamente 1 mês a partir de $dataAtual e aplica $diaVencimento
 * respeitando o último dia do mês (ex: 31 em fevereiro vira 28/29).
 */
function calcularProximaData(string $dataAtual, int $diaVencimento): string {
    $dt = new DateTime($dataAtual);
    $dt->modify('first day of next month');
    $lastDay = (int)$dt->format('t');
    $day = max(1, min($diaVencimento, $lastDay));
    $dt->setDate((int)$dt->format('Y'), (int)$dt->format('m'), $day);
    return $dt->format('Y-m-d');
}

/**
 * Garante que a próxima ocorrência de uma transação recorrente/parcelada exista
 * no banco (consolidada = 0). Não duplica se a próxima parcela já existir.
 */
function garantirProximaRecorrencia(mysqli $db, int $userId, array $t): ?int {
    if (empty($t['id_grupo_recorrencia'])) {
        return null;
    }
    $grupo = $t['id_grupo_recorrencia'];
    $parcelaAtual = !empty($t['parcela_recorrencia']) ? (int)$t['parcela_recorrencia'] : 1;
    $parcelaFim = isset($t['parcela_fim']) ? (int)$t['parcela_fim'] : 1;

    if ($parcelaFim !== -1 && $parcelaAtual >= $parcelaFim) {
        return null;
    }

    $proxParcela = $parcelaAtual + 1;

    // Verifica especificamente se a próxima parcela já existe no grupo
    $stmtCheck = $db->prepare("SELECT id FROM transacoes WHERE id_grupo_recorrencia = ? AND parcela_recorrencia = ? AND iduser = ? LIMIT 1");
    $stmtCheck->bind_param("sii", $grupo, $proxParcela, $userId);
    $stmtCheck->execute();
    $jaExiste = $stmtCheck->get_result()->num_rows > 0;
    $stmtCheck->close();
    if ($jaExiste) {
        return null;
    }

    $diaVenc = !empty($t['dia_vencimento']) ? (int)$t['dia_vencimento'] : (int)date('d', strtotime($t['data']));
    $proxData = calcularProximaData($t['data'], $diaVenc);
    $proxDesc = formatarDescricaoParcela($t['descricao'] ?? '', $proxParcela, $parcelaFim);
    $valor = (float)$t['valor'];
    $idCat = isset($t['idcategoria']) && $t['idcategoria'] !== null ? (int)$t['idcategoria'] : null;
    $idConta = isset($t['idconta']) && $t['idconta'] !== null ? (int)$t['idconta'] : null;
    $notas = $t['notas'] ?? '';

    $stmtSpawn = $db->prepare("INSERT INTO transacoes (data, valor, descricao, idcategoria, idconta, iduser, consolidada, notas, parcela_recorrencia, parcela_fim, id_grupo_recorrencia, dia_vencimento) VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, ?)");
    $stmtSpawn->bind_param("sdsiiisiisi", $proxData, $valor, $proxDesc, $idCat, $idConta, $userId, $notas, $proxParcela, $parcelaFim, $grupo, $diaVenc);
    $stmtSpawn->execute();
    $newId = (int)$db->insert_id;
    $stmtSpawn->close();

    // Se for transferência (idcategoria == -1), replica a perna filha vinculada
    if ($idCat === -1 && $newId > 0) {
        $stmtIn = $db->prepare("SELECT * FROM transacoes WHERE idpai = ? AND iduser = ? LIMIT 1");
        $origId = (int)$t['id'];
        $stmtIn->bind_param("ii", $origId, $userId);
        $stmtIn->execute();
        if ($tIn = $stmtIn->get_result()->fetch_assoc()) {
            $inVal = (float)$tIn['valor'];
            $inDesc = formatarDescricaoParcela($tIn['descricao'] ?? '', $proxParcela, $parcelaFim);
            $inCat = (int)$tIn['idcategoria'];
            $inConta = (int)$tIn['idconta'];
            $inNotas = $tIn['notas'] ?? '';
            $stmtSpawnIn = $db->prepare("INSERT INTO transacoes (data, valor, descricao, idcategoria, idconta, iduser, consolidada, idpai, notas) VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?)");
            $stmtSpawnIn->bind_param("sdsiiiis", $proxData, $inVal, $inDesc, $inCat, $inConta, $userId, $newId, $inNotas);
            $stmtSpawnIn->execute();
            $stmtSpawnIn->close();
        }
        $stmtIn->close();
    }

    return $newId;
}
