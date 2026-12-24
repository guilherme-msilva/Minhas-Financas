<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => 'Não autorizado']);
    exit;
}

require_once 'conexao.php';
$mysqliFinancas->set_charset('utf8mb4');
$user_id = (int)$_SESSION['user_id'];

$input = json_decode(file_get_contents('php://input'), true) ?? [];
$action = $input['action'] ?? '';

function getUserGeminiSettings(mysqli $db, int $uid): array {
    $stmt = $db->prepare("SELECT gemini_api_key, nubank_conta_id, nubank_fechamento_dia FROM usuarios WHERE id = ?");
    $stmt->bind_param("i", $uid);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc() ?: [];
    $stmt->close();
    return [
        'api_key' => trim($row['gemini_api_key'] ?? ''),
        'conta_id' => !empty($row['nubank_conta_id']) ? (int)$row['nubank_conta_id'] : null,
        'fechamento_dia' => !empty($row['nubank_fechamento_dia']) ? (int)$row['nubank_fechamento_dia'] : 3,
    ];
}

function getCategoryPaths(mysqli $db, int $uid): array {
    $stmt = $db->prepare("SELECT id, nome, id_pai FROM categorias WHERE id_user = ?");
    $stmt->bind_param("i", $uid);
    $stmt->execute();
    $all = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    $map = [];
    foreach ($all as $c) $map[$c['id']] = $c;
    $out = [];
    foreach ($all as $c) {
        $path = [];
        $curr = $c['id'];
        $g = 0;
        while ($curr && isset($map[$curr]) && $g < 20) {
            array_unshift($path, $map[$curr]['nome']);
            $curr = $map[$curr]['id_pai'];
            $g++;
        }
        $out[] = ['id' => (int)$c['id'], 'path' => implode(' > ', $path)];
    }
    return $out;
}

// Listar rascunhos pendentes
if ($action === 'list') {
    $stmt = $mysqliFinancas->prepare("SELECT * FROM transacoes_rascunho WHERE user_id = ? ORDER BY data_compra DESC, id DESC");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    echo json_encode(['success' => true, 'rows' => $rows]);
    exit;
}

// Remover um rascunho ou limpar todos
if ($action === 'delete') {
    $id = (int)($input['id'] ?? 0);
    if ($id > 0) {
        $stmt = $mysqliFinancas->prepare("DELETE FROM transacoes_rascunho WHERE id = ? AND user_id = ?");
        $stmt->bind_param("ii", $id, $user_id);
        $stmt->execute();
        $stmt->close();
    } else {
        $stmt = $mysqliFinancas->prepare("DELETE FROM transacoes_rascunho WHERE user_id = ?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $stmt->close();
    }
    echo json_encode(['success' => true]);
    exit;
}

// Atualizar um campo de rascunho inline
if ($action === 'update') {
    $id = (int)($input['id'] ?? 0);
    $data_compra = trim($input['data_compra'] ?? '');
    $desc = trim($input['descricao_sugerida'] ?? '');
    $val = (float)($input['valor'] ?? 0);
    $cat = isset($input['idcategoria_sugerida']) && is_numeric($input['idcategoria_sugerida']) && (int)$input['idcategoria_sugerida'] > 0 ? (int)$input['idcategoria_sugerida'] : null;
    $conta = isset($input['idconta']) && is_numeric($input['idconta']) && (int)$input['idconta'] > 0 ? (int)$input['idconta'] : null;
    $aprovada = !empty($input['aprovada']) ? 1 : 0;

    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $data_compra)) {
        $stmt = $mysqliFinancas->prepare("UPDATE transacoes_rascunho SET data_compra = ?, descricao_sugerida = ?, valor = ?, idcategoria_sugerida = ?, idconta = ?, aprovada = ? WHERE id = ? AND user_id = ?");
        $stmt->bind_param("ssdiiiii", $data_compra, $desc, $val, $cat, $conta, $aprovada, $id, $user_id);
    } else {
        $stmt = $mysqliFinancas->prepare("UPDATE transacoes_rascunho SET descricao_sugerida = ?, valor = ?, idcategoria_sugerida = ?, idconta = ?, aprovada = ? WHERE id = ? AND user_id = ?");
        $stmt->bind_param("sdiiiii", $desc, $val, $cat, $conta, $aprovada, $id, $user_id);
    }
    $stmt->execute();
    $stmt->close();
    echo json_encode(['success' => true]);
    exit;
}

// Analisar extrato/JSON bruto com Gemini e salvar em transacoes_rascunho
if ($action === 'analyze') {
    $rawText = trim($input['raw_text'] ?? '');
    if ($rawText === '') {
        echo json_encode(['error' => 'Cole os lançamentos do Nubank para analisar.']);
        exit;
    }

    $settings = getUserGeminiSettings($mysqliFinancas, $user_id);
    if ($settings['api_key'] === '') {
        echo json_encode(['error' => 'Configure sua chave de API do Gemini em Preferências antes de analisar.']);
        exit;
    }

    // Limitar histórico para manter o prompt rápido
    $stmt_h = $mysqliFinancas->prepare("
        SELECT descricao, idcategoria, COUNT(*) as qtd
        FROM transacoes
        WHERE iduser = ? AND descricao IS NOT NULL AND descricao != ''
        GROUP BY descricao, idcategoria
        ORDER BY qtd DESC
        LIMIT 60
    ");
    $stmt_h->bind_param("i", $user_id);
    $stmt_h->execute();
    $historico = $stmt_h->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt_h->close();

    $categorias = getCategoryPaths($mysqliFinancas, $user_id);

    $prompt = "Você é um assistente financeiro pessoal.\n"
        . "Analise os lançamentos brutos do cartão de crédito Nubank abaixo e devolva APENAS um array JSON válido.\n"
        . "Regras:\n"
        . "1. Mantenha a data REAL da compra no formato YYYY-MM-DD (data_compra).\n"
        . "2. Compras no cartão devem ter valor NEGATIVO (ex: -45.90); estornos/pagamentos positivos.\n"
        . "3. Limpe o nome sujo do estabelecimento em descricao_sugerida, correlacionando com o histórico do usuário (que costuma usar 'contexto - estabelecimento').\n"
        . "4. Escolha idcategoria_sugerida (inteiro ou null) usando apenas os IDs da lista de categorias.\n"
        . "5. Identifique parcelamentos se houver (ex: 1/10 -> parcela_atual: 1, parcela_total: 10).\n"
        . "Formato exato de cada item:\n"
        . "{\"data_compra\":\"YYYY-MM-DD\",\"valor\":-0.00,\"descricao_original\":\"...\",\"descricao_sugerida\":\"...\",\"idcategoria_sugerida\":1,\"parcela_atual\":1,\"parcela_total\":1}\n\n"
        . "CATEGORIAS:\n" . json_encode($categorias, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n\n"
        . "HISTORICO:\n" . json_encode($historico, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n\n"
        . "LANCAMENTOS BRUTOS:\n" . $rawText;

    $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-3.8-flash:generateContent?key=" . urlencode($settings['api_key']);
    $payload = [
        'contents' => [['parts' => [['text' => $prompt]]]],
        'generationConfig' => [
            'temperature' => 0.1,
            'responseMimeType' => 'application/json'
        ]
    ];

    set_time_limit(150);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => 120
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($curlErr) {
        echo json_encode(['error' => 'Erro de conexão com Gemini: ' . $curlErr]);
        exit;
    }
    $decoded = json_decode($response, true);
    if ($httpCode >= 400) {
        $msg = $decoded['error']['message'] ?? ('HTTP ' . $httpCode);
        echo json_encode(['error' => 'Erro da API do Gemini: ' . $msg]);
        exit;
    }

    $jsonText = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? '[]';
    $items = json_decode($jsonText, true);
    if (!is_array($items) || empty($items)) {
        echo json_encode(['error' => 'A IA não retornou transações válidas.']);
        exit;
    }

    // Buscar transações existentes para checar duplicidade (±3 dias)
    $dates = array_filter(array_column($items, 'data_compra'));
    $existing = [];
    if (!empty($dates)) {
        $minD = date('Y-m-d', strtotime(min($dates) . ' -3 days'));
        $maxD = date('Y-m-d', strtotime(max($dates) . ' +3 days'));
        $stmt_ex = $mysqliFinancas->prepare("SELECT id, data, valor, descricao, idconta FROM transacoes WHERE iduser = ? AND data >= ? AND data <= ?");
        $stmt_ex->bind_param("iss", $user_id, $minD, $maxD);
        $stmt_ex->execute();
        $existing = $stmt_ex->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt_ex->close();
    }

    $batchId = 'ia_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3));
    $contaPadrao = $settings['conta_id'];

    $stmt_ins = $mysqliFinancas->prepare("
        INSERT INTO transacoes_rascunho
            (user_id, batch_id, data_compra, valor, descricao_original, descricao_sugerida, idcategoria_sugerida, idconta, parcela_atual, parcela_total, status_duplicidade, duplicidade_info, aprovada)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $count = 0;
    foreach ($items as $it) {
        $dc = $it['data_compra'] ?? '';
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dc)) continue;
        $val = (float)($it['valor'] ?? 0);
        if ($val == 0.0) continue;
        $orig = trim($it['descricao_original'] ?? '');
        $sug = trim($it['descricao_sugerida'] ?? $orig);
        $catId = isset($it['idcategoria_sugerida']) && is_numeric($it['idcategoria_sugerida']) ? (int)$it['idcategoria_sugerida'] : null;
        $pAtual = max(1, (int)($it['parcela_atual'] ?? 1));
        $pTotal = max(1, (int)($it['parcela_total'] ?? 1));

        // Verificar duplicidade exata ou provável (±3 dias)
        $statusDup = 'ok';
        $dupInfo = null;
        $aprovada = 1;
        $dcTs = strtotime($dc);
        foreach ($existing as $ex) {
            if (abs((float)$ex['valor'] - $val) < 0.01) {
                $diffDays = (int)round(abs($dcTs - strtotime($ex['data'])) / 86400);
                if ($diffDays === 0) {
                    $statusDup = 'exata';
                    $dupInfo = "Já existe em {$ex['data']}: {$ex['descricao']}";
                    $aprovada = 0;
                    break;
                } elseif ($diffDays <= 3 && $statusDup !== 'exata') {
                    $statusDup = 'provavel';
                    $dupInfo = "Possível duplicidade ({$diffDays}d) em {$ex['data']}: {$ex['descricao']}";
                    $aprovada = 0;
                }
            }
        }

        $stmt_ins->bind_param("issdssiiiissi", $user_id, $batchId, $dc, $val, $orig, $sug, $catId, $contaPadrao, $pAtual, $pTotal, $statusDup, $dupInfo, $aprovada);
        if ($stmt_ins->execute()) $count++;
    }
    $stmt_ins->close();

    echo json_encode(['success' => true, 'batch_id' => $batchId, 'created' => $count]);
    exit;
}

// Confirmar e lançar rascunhos aprovados (com regra de parcelamento: 1ª na data da compra, demais dia 03)
if ($action === 'commit') {
    $settings = getUserGeminiSettings($mysqliFinancas, $user_id);
    $diaFech = $settings['fechamento_dia'] ?: 3;

    $stmt = $mysqliFinancas->prepare("SELECT * FROM transacoes_rascunho WHERE user_id = ? AND aprovada = 1 ORDER BY data_compra ASC, id ASC");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    if (empty($rows)) {
        echo json_encode(['error' => 'Nenhum rascunho marcado para importação.']);
        exit;
    }

    $mysqliFinancas->begin_transaction();
    try {
        $stmt_ins = $mysqliFinancas->prepare("INSERT INTO transacoes (data, valor, descricao, idcategoria, idconta, iduser, consolidada) VALUES (?, ?, ?, ?, ?, ?, 1)");
        $inserted = 0;
        $idsToDelete = [];

        foreach ($rows as $r) {
            $dataBase = $r['data_compra'];
            $valor = (float)$r['valor'];
            $desc = trim($r['descricao_sugerida']);
            $idCat = $r['idcategoria_sugerida'] ? (int)$r['idcategoria_sugerida'] : null;
            $idConta = $r['idconta'] ? (int)$r['idconta'] : null;
            $pTotal = max(1, (int)$r['parcela_total']);
            $pAtual = max(1, (int)$r['parcela_atual']);

            if ($pTotal > 1 && $pAtual === 1) {
                for ($p = 1; $p <= $pTotal; $p++) {
                    if ($p === 1) {
                        $dataParcela = $dataBase;
                    } else {
                        $dt = new DateTime($dataBase);
                        $dt->modify('first day of next month');
                        $dt->modify('+' . ($p - 2) . ' month');
                        $dataParcela = $dt->format('Y-m-') . str_pad((string)$diaFech, 2, '0', STR_PAD_LEFT);
                    }
                    $descParcela = $desc . " ($p/$pTotal)";
                    $stmt_ins->bind_param("sdsiii", $dataParcela, $valor, $descParcela, $idCat, $idConta, $user_id);
                    $stmt_ins->execute();
                    $inserted++;
                }
            } else {
                $stmt_ins->bind_param("sdsiii", $dataBase, $valor, $desc, $idCat, $idConta, $user_id);
                $stmt_ins->execute();
                $inserted++;
            }
            $idsToDelete[] = (int)$r['id'];
        }
        $stmt_ins->close();

        if (!empty($idsToDelete)) {
            $in = implode(',', $idsToDelete);
            $mysqliFinancas->query("DELETE FROM transacoes_rascunho WHERE user_id = $user_id AND id IN ($in)");
        }

        $mysqliFinancas->commit();
        echo json_encode(['success' => true, 'inserted_count' => $inserted]);
    } catch (Exception $e) {
        $mysqliFinancas->rollback();
        echo json_encode(['error' => 'Erro ao importar: ' . $e->getMessage()]);
    }
    exit;
}

echo json_encode(['error' => 'Ação desconhecida']);
