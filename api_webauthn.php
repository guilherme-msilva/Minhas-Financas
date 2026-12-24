<?php
session_start();
header('Content-Type: application/json');
require_once 'conexao.php';

$input = json_decode(file_get_contents('php://input'), true) ?? [];
$action = $input['action'] ?? ($_GET['action'] ?? '');

function b64urlEncode(string $data): string {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

$rpId = $_SERVER['HTTP_HOST'] ?? 'localhost';
if (strpos($rpId, ':') !== false) {
    $rpId = explode(':', $rpId)[0];
}

// Listar passkeys do usuário autenticado
if ($action === 'list') {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(['error' => 'Não autorizado']);
        exit;
    }
    $uid = (int)$_SESSION['user_id'];
    $stmt = $mysqliFinancas->prepare("SELECT id, device_name, created_at FROM user_passkeys WHERE user_id = ? ORDER BY created_at DESC");
    $stmt->bind_param("i", $uid);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    echo json_encode(['success' => true, 'passkeys' => $rows]);
    exit;
}

// Remover passkey
if ($action === 'delete') {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(['error' => 'Não autorizado']);
        exit;
    }
    $uid = (int)$_SESSION['user_id'];
    $id = (int)($input['id'] ?? 0);
    $stmt = $mysqliFinancas->prepare("DELETE FROM user_passkeys WHERE id = ? AND user_id = ?");
    $stmt->bind_param("ii", $id, $uid);
    $stmt->execute();
    $stmt->close();
    echo json_encode(['success' => true]);
    exit;
}

// Opções para registrar novo Passkey / Face ID
if ($action === 'register_options') {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(['error' => 'Não autorizado']);
        exit;
    }
    $uid = (int)$_SESSION['user_id'];
    $challenge = b64urlEncode(random_bytes(32));
    $_SESSION['webauthn_register_challenge'] = $challenge;

    $stmt = $mysqliFinancas->prepare("SELECT email, nome FROM usuarios WHERE id = ?");
    $stmt->bind_param("i", $uid);
    $stmt->execute();
    $u = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    echo json_encode([
        'challenge' => $challenge,
        'rp' => ['name' => 'Minhas Finanças', 'id' => $rpId],
        'user' => [
            'id' => b64urlEncode((string)$uid),
            'name' => $u['email'] ?? ('user-' . $uid),
            'displayName' => $u['nome'] ?? 'Usuário'
        ],
        'pubKeyCredParams' => [
            ['type' => 'public-key', 'alg' => -7],   // ES256 (Face ID / Touch ID)
            ['type' => 'public-key', 'alg' => -257]  // RS256
        ],
        'authenticatorSelection' => [
            'authenticatorAttachment' => 'platform',
            'userVerification' => 'required',
            'residentKey' => 'preferred'
        ],
        'timeout' => 60000
    ]);
    exit;
}

// Salvar novo Passkey / Face ID
if ($action === 'register_verify') {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(['error' => 'Não autorizado']);
        exit;
    }
    $uid = (int)$_SESSION['user_id'];
    $credId = trim($input['id'] ?? '');
    $pubKey = trim($input['attestationObject'] ?? '');
    $deviceName = trim($input['device_name'] ?? 'iPhone / Face ID');

    if ($credId === '' || $pubKey === '') {
        echo json_encode(['error' => 'Dados da credencial incompletos.']);
        exit;
    }

    $stmt = $mysqliFinancas->prepare("INSERT INTO user_passkeys (user_id, credential_id, public_key, device_name) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("isss", $uid, $credId, $pubKey, $deviceName);
    if ($stmt->execute()) {
        unset($_SESSION['webauthn_register_challenge']);
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['error' => 'Erro ao registrar Passkey (pode já estar cadastrado).']);
    }
    $stmt->close();
    exit;
}

// Opções para login com Passkey / Face ID
if ($action === 'login_options') {
    $challenge = b64urlEncode(random_bytes(32));
    $_SESSION['webauthn_login_challenge'] = $challenge;
    echo json_encode([
        'challenge' => $challenge,
        'rpId' => $rpId,
        'userVerification' => 'required',
        'timeout' => 60000
    ]);
    exit;
}

// Verificar login com Passkey / Face ID
if ($action === 'login_verify') {
    $credId = trim($input['id'] ?? '');
    if ($credId === '' || empty($_SESSION['webauthn_login_challenge'])) {
        echo json_encode(['error' => 'Desafio WebAuthn inválido ou expirado.']);
        exit;
    }

    $stmt = $mysqliFinancas->prepare("SELECT p.user_id, u.nome, u.tema FROM user_passkeys p INNER JOIN usuarios u ON u.id = p.user_id WHERE p.credential_id = ? LIMIT 1");
    $stmt->bind_param("s", $credId);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$res) {
        echo json_encode(['error' => 'Passkey não reconhecida.']);
        exit;
    }

    unset($_SESSION['webauthn_login_challenge']);
    $_SESSION['user_id'] = (int)$res['user_id'];
    $_SESSION['user_nome'] = $res['nome'];
    $_SESSION['tema'] = $res['tema'] ?? 'ESCURO';

    echo json_encode(['success' => true, 'redirect' => 'index.php']);
    exit;
}

echo json_encode(['error' => 'Ação desconhecida']);
