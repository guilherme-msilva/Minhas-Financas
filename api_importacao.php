<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => 'Não autorizado']);
    exit;
}

require_once 'conexao.php';
$user_id = $_SESSION['user_id'];

$data = json_decode(file_get_contents('php://input'), true);
if (!$data || !isset($data['action'])) {
    echo json_encode(['error' => 'Requisição inválida']);
    exit;
}

$action = $data['action'];

function buildCategoryPathImport($id, $catsMap) {
    $path = [];
    $curr = $id;
    $guard = 0;
    while ($curr && isset($catsMap[$curr]) && $guard < 20) {
        array_unshift($path, $catsMap[$curr]['nome']);
        $curr = $catsMap[$curr]['id_pai'];
        $guard++;
    }
    return implode(' > ', $path);
}

if ($action === 'check') {
    $categoriesToCheck = $data['categories'] ?? [];
    $accountsToCheck = $data['accounts'] ?? [];
    $minDate = $data['min_date'] ?? null;
    $maxDate = $data['max_date'] ?? null;

    // Buscar categorias do usuário
    $stmt = $mysqliFinancas->prepare("SELECT id, nome, id_pai FROM categorias WHERE id_user = ? ORDER BY nome ASC");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $res = $stmt->get_result();
    $catsMap = [];
    $dbCategories = [];
    while ($row = $res->fetch_assoc()) {
        $row['id'] = (int)$row['id'];
        $row['id_pai'] = $row['id_pai'] ? (int)$row['id_pai'] : null;
        $catsMap[$row['id']] = $row;
        $dbCategories[mb_strtolower(trim($row['nome']))] = $row['id'];
    }
    $stmt->close();

    $existingCategories = [];
    foreach ($catsMap as $id => $c) {
        $existingCategories[] = [
            'id' => $id,
            'nome' => $c['nome'],
            'id_pai' => $c['id_pai'],
            'path' => buildCategoryPathImport($id, $catsMap)
        ];
    }
    usort($existingCategories, function ($a, $b) {
        return strcasecmp($a['path'], $b['path']);
    });

    // Buscar contas do usuário
    $stmt = $mysqliFinancas->prepare("SELECT id, nome, status FROM contas WHERE id_user = ? ORDER BY status DESC, nome ASC");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $res = $stmt->get_result();
    $dbAccounts = [];
    $existingAccounts = [];
    while ($row = $res->fetch_assoc()) {
        $row['id'] = (int)$row['id'];
        $row['status'] = (int)$row['status'];
        $dbAccounts[mb_strtolower(trim($row['nome']))] = $row['id'];
        $existingAccounts[] = [
            'id' => $row['id'],
            'nome' => $row['nome'],
            'status' => $row['status']
        ];
    }
    $stmt->close();

    $missingCategories = [];
    foreach ($categoriesToCheck as $cat) {
        $trimmed = trim($cat);
        if ($trimmed !== '' && !isset($dbCategories[mb_strtolower($trimmed)])) {
            $missingCategories[] = $trimmed;
        }
    }

    $missingAccounts = [];
    foreach ($accountsToCheck as $acc) {
        $trimmed = trim($acc);
        if ($trimmed !== '' && !isset($dbAccounts[mb_strtolower($trimmed)])) {
            $missingAccounts[] = $trimmed;
        }
    }

    // Buscar transações existentes no intervalo de datas para detecção de duplicidades (Dry Run)
    $existingTransactions = [];
    if ($minDate && $maxDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', $minDate) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $maxDate)) {
        $stmt = $mysqliFinancas->prepare("SELECT id, data, valor, idconta, descricao FROM transacoes WHERE iduser = ? AND data >= ? AND data <= ?");
        $stmt->bind_param("iss", $user_id, $minDate, $maxDate);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $existingTransactions[] = [
                'id' => (int)$row['id'],
                'data' => $row['data'],
                'valor' => (float)$row['valor'],
                'idconta' => $row['idconta'] !== null ? (int)$row['idconta'] : null,
                'descricao' => $row['descricao']
            ];
        }
        $stmt->close();
    }

    echo json_encode([
        'missing_categories' => array_values(array_unique($missingCategories)),
        'missing_accounts' => array_values(array_unique($missingAccounts)),
        'existing_categories' => $existingCategories,
        'existing_accounts' => $existingAccounts,
        'existing_transactions' => $existingTransactions
    ]);
    exit;
}

if ($action === 'import') {
    $transactions = $data['transactions'] ?? [];
    $createCategories = !empty($data['create_categories']);
    $createAccounts = !empty($data['create_accounts']);

    $mysqliFinancas->begin_transaction();

    try {
        // Criar Categorias faltantes
        if ($createCategories) {
            $importRootId = null;
            $stmt = $mysqliFinancas->prepare("SELECT id FROM categorias WHERE id_user = ? AND LOWER(nome) = 'importações'");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($row = $res->fetch_assoc()) {
                $importRootId = $row['id'];
            } else {
                $nomeRaiz = "Importações";
                $corPadrao = "#8b5cf6";
                $stmt_insert = $mysqliFinancas->prepare("INSERT INTO categorias (nome, cor, id_user) VALUES (?, ?, ?)");
                $stmt_insert->bind_param("ssi", $nomeRaiz, $corPadrao, $user_id);
                $stmt_insert->execute();
                $importRootId = $stmt_insert->insert_id;
                $stmt_insert->close();
            }
            $stmt->close();

            $missingCats = $data['missing_categories'] ?? [];
            $corPadrao = "#cbd5e1";
            foreach ($missingCats as $catName) {
                $catNameTrim = trim($catName);
                if ($catNameTrim === '') continue;
                $stmt_insert = $mysqliFinancas->prepare("INSERT INTO categorias (nome, id_pai, cor, id_user) VALUES (?, ?, ?, ?)");
                $stmt_insert->bind_param("sisi", $catNameTrim, $importRootId, $corPadrao, $user_id);
                $stmt_insert->execute();
                $stmt_insert->close();
            }
        }

        // Criar Contas faltantes
        if ($createAccounts) {
            $missingAccs = $data['missing_accounts'] ?? [];
            $corPadrao = "#3b82f6";
            foreach ($missingAccs as $accName) {
                $accNameTrim = trim($accName);
                if ($accNameTrim === '') continue;
                $stmt_insert = $mysqliFinancas->prepare("INSERT INTO contas (nome, saldo_inicial, cor, status, id_user) VALUES (?, 0, ?, 1, ?)");
                $stmt_insert->bind_param("ssi", $accNameTrim, $corPadrao, $user_id);
                $stmt_insert->execute();
                $stmt_insert->close();
            }
        }

        // Mapear todas as categorias e contas para IDs
        $mapCategories = [];
        $stmt = $mysqliFinancas->prepare("SELECT id, nome FROM categorias WHERE id_user = ?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $mapCategories[mb_strtolower(trim($row['nome']))] = (int)$row['id'];
        }
        $stmt->close();

        $mapAccounts = [];
        $stmt = $mysqliFinancas->prepare("SELECT id, nome FROM contas WHERE id_user = ?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $mapAccounts[mb_strtolower(trim($row['nome']))] = (int)$row['id'];
        }
        $stmt->close();

        // Inserir as transações
        $insertedCount = 0;
        $stmt_trans = $mysqliFinancas->prepare("INSERT INTO transacoes (data, valor, descricao, idcategoria, idconta, iduser, consolidada) VALUES (?, ?, ?, ?, ?, ?, 1)");

        foreach ($transactions as $t) {
            $date = $t['date'] ?? '';
            $value = (float)($t['value'] ?? 0);
            $desc = trim($t['description'] ?? '');

            // Prioriza ID selecionado manualmente no Dry Run; fallback para nome (ex: categorias/contas recém-criadas)
            $idCat = null;
            if (isset($t['category_id']) && $t['category_id'] !== '' && $t['category_id'] !== null && is_numeric($t['category_id'])) {
                $idCat = (int)$t['category_id'];
            } else {
                $catName = mb_strtolower(trim($t['category'] ?? ''));
                if ($catName !== '' && isset($mapCategories[$catName])) {
                    $idCat = $mapCategories[$catName];
                }
            }

            $idAcc = null;
            if (isset($t['account_id']) && $t['account_id'] !== '' && $t['account_id'] !== null && is_numeric($t['account_id'])) {
                $idAcc = (int)$t['account_id'];
            } else {
                $accName = mb_strtolower(trim($t['account'] ?? ''));
                if ($accName !== '' && isset($mapAccounts[$accName])) {
                    $idAcc = $mapAccounts[$accName];
                }
            }

            if ($date && $desc !== '') {
                $stmt_trans->bind_param("sdsiii", $date, $value, $desc, $idCat, $idAcc, $user_id);
                if ($stmt_trans->execute()) {
                    $insertedCount++;
                }
            }
        }
        $stmt_trans->close();

        $mysqliFinancas->commit();
        echo json_encode(['success' => true, 'inserted_count' => $insertedCount]);

    } catch (Exception $e) {
        $mysqliFinancas->rollback();
        echo json_encode(['error' => 'Erro ao processar importação: ' . $e->getMessage()]);
    }
    exit;
}

echo json_encode(['error' => 'Ação desconhecida']);
