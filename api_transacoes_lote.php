<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => 'Não autorizado']);
    exit;
}

require_once 'conexao.php';
$user_id = (int)$_SESSION['user_id'];

$data = json_decode(file_get_contents('php://input'), true);
$rows = $data['rows'] ?? [];

if (!is_array($rows) || empty($rows)) {
    echo json_encode(['error' => 'Nenhuma transação enviada.']);
    exit;
}

$mysqliFinancas->begin_transaction();

try {
    $stmt = $mysqliFinancas->prepare("INSERT INTO transacoes (data, valor, descricao, idcategoria, idconta, iduser, consolidada) VALUES (?, ?, ?, ?, ?, ?, 1)");
    $inserted = 0;

    foreach ($rows as $idx => $r) {
        $date = trim($r['date'] ?? '');
        $value = (float)($r['value'] ?? 0);
        $desc = trim($r['description'] ?? '');
        $idConta = isset($r['account_id']) && is_numeric($r['account_id']) && (int)$r['account_id'] > 0 ? (int)$r['account_id'] : null;
        $idCat = isset($r['category_id']) && is_numeric($r['category_id']) && (int)$r['category_id'] > 0 ? (int)$r['category_id'] : null;

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            throw new Exception("Linha " . ($idx + 1) . ": data inválida ($date).");
        }
        if ($desc === '') {
            throw new Exception("Linha " . ($idx + 1) . ": descrição obrigatória.");
        }
        if ($value == 0.0) {
            throw new Exception("Linha " . ($idx + 1) . ": valor não pode ser zero.");
        }

        $stmt->bind_param("sdsiii", $date, $value, $desc, $idCat, $idConta, $user_id);
        if (!$stmt->execute()) {
            throw new Exception("Linha " . ($idx + 1) . ": erro ao inserir no banco.");
        }
        $inserted++;
    }

    $stmt->close();
    $mysqliFinancas->commit();
    echo json_encode(['success' => true, 'inserted_count' => $inserted]);
} catch (Exception $e) {
    $mysqliFinancas->rollback();
    echo json_encode(['error' => $e->getMessage()]);
}
