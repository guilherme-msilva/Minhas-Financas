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

function getMcpConfig(mysqli $db, int $uid): array {
    $stmt = $db->prepare("SELECT nubank_mcp_url, nubank_mcp_token FROM usuarios WHERE id = ?");
    $stmt->bind_param("i", $uid);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc() ?: [];
    $stmt->close();
    return [
        'url' => trim($row['nubank_mcp_url'] ?? '') ?: 'https://nu-mcp.nubank.com.br/',
        'token' => trim($row['nubank_mcp_token'] ?? '')
    ];
}

function callMcpRpc(string $url, string $token, string $method, array $params = [], int $id = 1): array {
    $headers = [
        'Content-Type: application/json',
        'Accept: application/json, text/event-stream'
    ];
    if ($token !== '') {
        $headers[] = 'Authorization: Bearer ' . $token;
    }

    $body = json_encode([
        'jsonrpc' => '2.0',
        'id' => $id,
        'method' => $method,
        'params' => empty($params) ? new stdClass() : $params
    ]);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_TIMEOUT => 30
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($curlErr) {
        return ['error' => 'Erro de rede ao conectar ao MCP: ' . $curlErr, 'http_code' => $httpCode];
    }

    // Suporte a resposta SSE ("data: {...}") ou JSON puro
    $jsonText = $response;
    if (strpos($response, 'data:') !== false && json_decode($response, true) === null) {
        $lines = preg_split('/\r?\n/', $response);
        foreach ($lines as $line) {
            if (str_starts_with(trim($line), 'data:')) {
                $candidate = trim(substr(trim($line), 5));
                if ($candidate !== '' && json_decode($candidate, true) !== null) {
                    $jsonText = $candidate;
                }
            }
        }
    }

    $decoded = json_decode($jsonText, true);
    if ($httpCode === 401 || $httpCode === 403) {
        return [
            'error' => 'Autenticação exigida pelo MCP do Nubank (HTTP ' . $httpCode . '). Verifique ou renove o token Bearer.',
            'http_code' => $httpCode,
            'raw' => substr($response, 0, 500)
        ];
    }
    if ($httpCode >= 400) {
        return [
            'error' => 'MCP retornou HTTP ' . $httpCode,
            'http_code' => $httpCode,
            'raw' => substr($response, 0, 500)
        ];
    }
    if (!is_array($decoded)) {
        return [
            'error' => 'Resposta não reconhecida do servidor MCP.',
            'http_code' => $httpCode,
            'raw' => substr($response, 0, 500)
        ];
    }
    return ['http_code' => $httpCode, 'data' => $decoded];
}

// Salvar URL e Token MCP
if ($action === 'save_config') {
    $url = trim($input['url'] ?? 'https://nu-mcp.nubank.com.br/');
    $token = trim($input['token'] ?? '');
    $stmt = $mysqliFinancas->prepare("UPDATE usuarios SET nubank_mcp_url = ?, nubank_mcp_token = ? WHERE id = ?");
    $stmt->bind_param("ssi", $url, $token, $user_id);
    $ok = $stmt->execute();
    $stmt->close();
    echo json_encode(['success' => $ok]);
    exit;
}

// Testar conexão e listar ferramentas disponíveis no MCP
if ($action === 'list_tools') {
    $cfg = getMcpConfig($mysqliFinancas, $user_id);
    $res = callMcpRpc($cfg['url'], $cfg['token'], 'tools/list');
    if (isset($res['error'])) {
        echo json_encode($res);
        exit;
    }
    echo json_encode(['success' => true, 'result' => $res['data']]);
    exit;
}

// Chamar uma ferramenta específica do MCP (ex: buscar transações do cartão)
if ($action === 'call_tool') {
    $toolName = trim($input['tool_name'] ?? '');
    $args = is_array($input['arguments'] ?? null) ? $input['arguments'] : [];
    if ($toolName === '') {
        echo json_encode(['error' => 'Informe o nome da ferramenta MCP.']);
        exit;
    }
    $cfg = getMcpConfig($mysqliFinancas, $user_id);
    $res = callMcpRpc($cfg['url'], $cfg['token'], 'tools/call', [
        'name' => $toolName,
        'arguments' => empty($args) ? new stdClass() : $args
    ]);
    if (isset($res['error'])) {
        echo json_encode($res);
        exit;
    }
    echo json_encode(['success' => true, 'result' => $res['data']]);
    exit;
}

echo json_encode(['error' => 'Ação desconhecida']);
