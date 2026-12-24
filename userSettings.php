<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
require_once 'conexao.php';
require_once 'auth_helpers.php';
$user_id = $_SESSION['user_id'];

// Obtém os dados atuais do usuário
$stmt = $mysqliFinancas->prepare("SELECT nome, email, tema, google_sheets_id, totp_secret, totp_enabled, gemini_api_key, nubank_conta_id, nubank_fechamento_dia FROM usuarios WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$res = $stmt->get_result();
$user_data = $res->fetch_assoc();
$stmt->close();

$current_google_sheets_id = $user_data['google_sheets_id'] ?? '';
$current_tema = !empty($user_data['tema']) ? $user_data['tema'] : 'ESCURO';
$totp_enabled = !empty($user_data['totp_enabled']);
$totp_secret = $user_data['totp_secret'] ?? '';
$current_gemini_key = $user_data['gemini_api_key'] ?? '';
$current_nubank_conta_id = !empty($user_data['nubank_conta_id']) ? (int)$user_data['nubank_conta_id'] : 0;
$current_nubank_fechamento = !empty($user_data['nubank_fechamento_dia']) ? (int)$user_data['nubank_fechamento_dia'] : 3;
$pending_totp_secret = $_SESSION['pending_totp_secret'] ?? '';
$client_ip = $_SERVER['REMOTE_ADDR'] ?? '';
$mensagem = '';
$tipo_mensagem = '';

// Contas ativas para seleção de conta padrão do Nubank
$contas_usuario = [];
$stmt_cu = $mysqliFinancas->prepare("SELECT id, nome FROM contas WHERE id_user = ? AND status = 1 ORDER BY nome ASC");
if ($stmt_cu) {
    $stmt_cu->bind_param("i", $user_id);
    $stmt_cu->execute();
    $contas_usuario = $stmt_cu->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt_cu->close();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && $_POST['action'] === 'update_password') {
        $nova_senha = $_POST['nova_senha'] ?? '';
        $confirmar_senha = $_POST['confirmar_senha'] ?? '';
        
        if (empty($nova_senha) || empty($confirmar_senha)) {
            $mensagem = 'Preencha todos os campos da senha.';
            $tipo_mensagem = 'erro';
        } elseif ($nova_senha !== $confirmar_senha) {
            $mensagem = 'A nova senha e a confirmação não coincidem.';
            $tipo_mensagem = 'erro';
        } else {
            $hash = password_hash($nova_senha, PASSWORD_DEFAULT);
            $stmt = $mysqliFinancas->prepare("UPDATE usuarios SET senha = ? WHERE id = ?");
            $stmt->bind_param("si", $hash, $user_id);
            if ($stmt->execute()) {
                $mensagem = 'Senha atualizada com sucesso!';
                $tipo_mensagem = 'sucesso';
            } else {
                $mensagem = 'Erro ao atualizar a senha.';
                $tipo_mensagem = 'erro';
            }
            $stmt->close();
        }
    } elseif (isset($_POST['action']) && $_POST['action'] === 'update_theme') {
        $novo_tema = $_POST['tema'] ?? 'ESCURO';
        if (in_array($novo_tema, ['CLARO', 'ESCURO'])) {
            $stmt = $mysqliFinancas->prepare("UPDATE usuarios SET tema = ? WHERE id = ?");
            $stmt->bind_param("si", $novo_tema, $user_id);
            if ($stmt->execute()) {
                $_SESSION['tema'] = $novo_tema;
                $current_tema = $novo_tema;
                $mensagem = 'Tema salvo com sucesso!';
                $tipo_mensagem = 'sucesso';
            } else {
                $mensagem = 'Erro ao atualizar a preferência de tema.';
                $tipo_mensagem = 'erro';
            }
            $stmt->close();
        }
    } elseif (isset($_POST['action']) && $_POST['action'] === 'update_sheets') {
        $nova_url = trim($_POST['google_sheets_id'] ?? '');
        $stmt = $mysqliFinancas->prepare("UPDATE usuarios SET google_sheets_id = ? WHERE id = ?");
        $stmt->bind_param("si", $nova_url, $user_id);
        if ($stmt->execute()) {
            $current_google_sheets_id = $nova_url;
            $mensagem = 'URL da planilha salva com sucesso!';
            $tipo_mensagem = 'sucesso';
        } else {
            $mensagem = 'Erro ao salvar a URL da planilha.';
            $tipo_mensagem = 'erro';
        }
        $stmt->close();
    } elseif (isset($_POST['action']) && $_POST['action'] === 'start_2fa') {
        $pending_totp_secret = generateTotpSecret();
        $_SESSION['pending_totp_secret'] = $pending_totp_secret;
    } elseif (isset($_POST['action']) && $_POST['action'] === 'enable_2fa') {
        $code = trim($_POST['totp_code'] ?? '');
        if ($pending_totp_secret && verifyTotpCode($pending_totp_secret, $code)) {
            $stmt = $mysqliFinancas->prepare("UPDATE usuarios SET totp_secret = ?, totp_enabled = 1 WHERE id = ?");
            $stmt->bind_param("si", $pending_totp_secret, $user_id);
            $stmt->execute();
            $stmt->close();
            $totp_enabled = true;
            $totp_secret = $pending_totp_secret;
            $pending_totp_secret = '';
            unset($_SESSION['pending_totp_secret']);
            $mensagem = 'Autenticação em dois fatores (2FA) ativada com sucesso!';
            $tipo_mensagem = 'sucesso';
        } else {
            $mensagem = 'Código 2FA inválido. Verifique o horário do celular e tente novamente.';
            $tipo_mensagem = 'erro';
        }
    } elseif (isset($_POST['action']) && $_POST['action'] === 'disable_2fa') {
        $stmt = $mysqliFinancas->prepare("UPDATE usuarios SET totp_enabled = 0, totp_secret = NULL WHERE id = ?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $stmt->close();
        $totp_enabled = false;
        $totp_secret = '';
        $pending_totp_secret = '';
        unset($_SESSION['pending_totp_secret']);
        $mensagem = 'Autenticação em dois fatores (2FA) desativada.';
        $tipo_mensagem = 'sucesso';
    } elseif (isset($_POST['action']) && $_POST['action'] === 'add_whitelist') {
        $ip_or_cidr = trim($_POST['ip_or_cidr'] ?? '');
        $desc = trim($_POST['descricao'] ?? '');
        if ($ip_or_cidr !== '') {
            $stmt = $mysqliFinancas->prepare("INSERT INTO user_2fa_whitelist (user_id, ip_or_cidr, descricao) VALUES (?, ?, ?)");
            $stmt->bind_param("iss", $user_id, $ip_or_cidr, $desc);
            $stmt->execute();
            $stmt->close();
            $mensagem = 'Exceção de IP/Subrede adicionada.';
            $tipo_mensagem = 'sucesso';
        }
    } elseif (isset($_POST['action']) && $_POST['action'] === 'delete_whitelist') {
        $wid = (int)($_POST['whitelist_id'] ?? 0);
        $stmt = $mysqliFinancas->prepare("DELETE FROM user_2fa_whitelist WHERE id = ? AND user_id = ?");
        $stmt->bind_param("ii", $wid, $user_id);
        $stmt->execute();
        $stmt->close();
        $mensagem = 'Exceção de IP/Subrede removida.';
        $tipo_mensagem = 'sucesso';
    } elseif (isset($_POST['action']) && $_POST['action'] === 'update_ia') {
        $new_key = trim($_POST['gemini_api_key'] ?? '');
        $new_conta = !empty($_POST['nubank_conta_id']) ? (int)$_POST['nubank_conta_id'] : null;
        $new_dia = max(1, min(31, (int)($_POST['nubank_fechamento_dia'] ?? 3)));
        $stmt = $mysqliFinancas->prepare("UPDATE usuarios SET gemini_api_key = ?, nubank_conta_id = ?, nubank_fechamento_dia = ? WHERE id = ?");
        $stmt->bind_param("siii", $new_key, $new_conta, $new_dia, $user_id);
        if ($stmt->execute()) {
            $current_gemini_key = $new_key;
            $current_nubank_conta_id = (int)$new_conta;
            $current_nubank_fechamento = $new_dia;
            $mensagem = 'Configurações de IA (Gemini / Nubank) salvas com sucesso!';
            $tipo_mensagem = 'sucesso';
        } else {
            $mensagem = 'Erro ao salvar configurações de IA.';
            $tipo_mensagem = 'erro';
        }
        $stmt->close();
    }
}

// Busca whitelist de IPs para 2FA
$whitelist_ips = [];
$res_wl = $mysqliFinancas->prepare("SELECT id, ip_or_cidr, descricao, created_at FROM user_2fa_whitelist WHERE user_id = ? ORDER BY created_at DESC");
if ($res_wl) {
    $res_wl->bind_param("i", $user_id);
    $res_wl->execute();
    $whitelist_ips = $res_wl->get_result()->fetch_all(MYSQLI_ASSOC);
    $res_wl->close();
}
?>
<?php 
$page_title = "Preferências - Minhas Finanças";
include 'header.php'; 
?>

    <?php include 'menu.php'; ?>

    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <h1 class="text-3xl font-bold text-slate-800 dark:text-white tracking-wide mb-2">Preferências da Conta</h1>
        <p class="text-slate-500 dark:text-white/60 mb-8 text-sm md:text-base">Gerencie sua segurança e como a aplicação será exibida para você.</p>

        <?php if ($mensagem): ?>
            <div class="mb-6 p-4 rounded-xl backdrop-blur-md border <?php echo $tipo_mensagem == 'sucesso' ? 'bg-green-500/10 border-green-500/30 text-green-400' : 'bg-red-500/10 border-red-500/30 text-red-400'; ?>">
                <?php echo htmlspecialchars($mensagem); ?>
            </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
            <!-- Card Senha -->
            <div class="bg-white/60 dark:bg-white/10 backdrop-blur-xl p-6 rounded-3xl border border-gray-200 dark:border-white/20 shadow-lg flex flex-col">
                <h2 class="text-xl font-medium text-slate-800 dark:text-white mb-6 flex items-center">
                    <svg class="w-6 h-6 mr-2 text-cyan-600 dark:text-cyan-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path></svg>
                    Segurança e Acesso
                </h2>
                <form method="POST" class="flex-1 flex flex-col">
                    <input type="hidden" name="action" value="update_password">
                    
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-slate-600 dark:text-white/70 mb-2">Nova Senha</label>
                        <input type="password" name="nova_senha" required class="w-full bg-white/50 dark:bg-white/5 border border-gray-200 dark:border-white/10 text-slate-800 dark:text-white rounded-xl px-4 py-3 focus:outline-none focus:border-cyan-400 transition-colors placeholder-slate-400 dark:placeholder-white/20" placeholder="••••••••">
                    </div>
                    
                    <div class="mb-8">
                        <label class="block text-sm font-medium text-slate-600 dark:text-white/70 mb-2">Confirmar Nova Senha</label>
                        <input type="password" name="confirmar_senha" required class="w-full bg-white/50 dark:bg-white/5 border border-gray-200 dark:border-white/10 text-slate-800 dark:text-white rounded-xl px-4 py-3 focus:outline-none focus:border-cyan-400 transition-colors placeholder-slate-400 dark:placeholder-white/20" placeholder="••••••••">
                    </div>
                    
                    <div class="mt-auto pt-4">
                        <button type="submit" class="w-full bg-gradient-to-r from-cyan-500 to-blue-600 hover:from-cyan-400 hover:to-blue-500 text-white py-3 rounded-xl font-bold shadow-lg transition-all transform hover:scale-[1.02]">
                            Alterar Senha
                        </button>
                    </div>
                </form>
            </div>

            <!-- Card Tema -->
            <div class="bg-white/60 dark:bg-white/10 backdrop-blur-xl p-6 rounded-3xl border border-gray-200 dark:border-white/20 shadow-lg flex flex-col">
                <h2 class="text-xl font-medium text-slate-800 dark:text-white mb-6 flex items-center">
                    <svg class="w-6 h-6 mr-2 text-purple-600 dark:text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"></path></svg>
                    Aparência Visual
                </h2>
                <form method="POST" class="flex-1 flex flex-col">
                    <input type="hidden" name="action" value="update_theme">
                    
                    <div class="mb-8">
                        <label class="block text-sm font-medium text-slate-600 dark:text-white/70 mb-4">Escolha como o painel será exibido para você</label>
                        
                        <div class="grid grid-cols-2 gap-4">
                            <!-- Option ESCURO -->
                            <label class="relative cursor-pointer group">
                                <input type="radio" name="tema" value="ESCURO" class="peer sr-only" <?php echo $current_tema == 'ESCURO' ? 'checked' : ''; ?>>
                                <div class="p-4 rounded-2xl border-2 border-slate-600 bg-slate-800 text-white text-center transition-all peer-checked:border-cyan-400 peer-checked:shadow-[0_0_15px_rgba(34,211,238,0.3)] group-hover:bg-slate-700">
                                    <svg class="w-8 h-8 mx-auto mb-2 text-indigo-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"></path></svg>
                                    <span class="font-medium text-sm">Escuro</span>
                                </div>
                            </label>

                            <!-- Option CLARO -->
                            <label class="relative cursor-pointer group">
                                <input type="radio" name="tema" value="CLARO" class="peer sr-only" <?php echo $current_tema == 'CLARO' ? 'checked' : ''; ?>>
                                <div class="p-4 rounded-2xl border-2 border-gray-300 bg-gray-50 text-gray-800 text-center transition-all peer-checked:border-cyan-400 peer-checked:shadow-[0_0_15px_rgba(34,211,238,0.3)] group-hover:bg-gray-100">
                                    <svg class="w-8 h-8 mx-auto mb-2 text-yellow-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"></path></svg>
                                    <span class="font-medium text-sm">Claro</span>
                                </div>
                            </label>
                        </div>
                    </div>
                    
                    <div class="mt-auto pt-4">
                        <button type="submit" class="w-full bg-slate-200 hover:bg-slate-300 dark:bg-white/10 dark:hover:bg-white/20 text-slate-800 dark:text-white py-3 rounded-xl font-bold border border-gray-300 dark:border-white/20 shadow-lg transition-all transform hover:scale-[1.02]">
                            Salvar Preferência
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Card Google Sheets -->
        <div class="mt-8 bg-white/60 dark:bg-white/10 backdrop-blur-xl p-6 rounded-3xl border border-gray-200 dark:border-white/20 shadow-lg">
            <h2 class="text-xl font-medium text-slate-800 dark:text-white mb-2 flex items-center">
                <svg class="w-6 h-6 mr-2 text-emerald-600 dark:text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                Integração Google Sheets
            </h2>
            <p class="text-slate-500 dark:text-white/50 text-sm mb-6">Conecte sua conta a uma planilha do Google Sheets para sincronizar automaticamente suas transações.</p>

            <form method="POST">
                <input type="hidden" name="action" value="update_sheets">
                <div class="flex flex-col gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-600 dark:text-white/70 mb-2">URL da Planilha Google Sheets</label>
                        <input
                            type="url"
                            name="google_sheets_id"
                            id="google_sheets_id"
                            value="<?php echo htmlspecialchars($current_google_sheets_id); ?>"
                            class="w-full bg-white/50 dark:bg-white/5 border border-gray-200 dark:border-white/10 text-slate-800 dark:text-white rounded-xl px-4 py-3 focus:outline-none focus:border-emerald-400 transition-colors placeholder-slate-400 dark:placeholder-white/20"
                            placeholder="https://docs.google.com/spreadsheets/d/..."
                        >
                        <p class="text-xs text-slate-600 dark:text-white/40 mt-2">Cole aqui a URL completa da sua planilha.</p>
                        <p class="text-xs text-slate-600 dark:text-white/40 mt-2">E-mail da conta de serviço: <span class="font-mono text-slate-800 dark:text-white">minhas-financas@red-abstraction-488018-i7.iam.gserviceaccount.com</span>. Lembre-se de compartilhá-la com este e-mail.</p>
                    </div>
                    <?php if (!empty($current_google_sheets_id)): ?>
                        <div class="flex items-center gap-2 text-sm text-emerald-600 dark:text-emerald-400">
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                            <span>Planilha vinculada. As sincronizações serão enviadas para esta URL.</span>
                        </div>
                    <?php endif; ?>
                    <div class="flex flex-wrap items-center gap-3">
                        <button type="submit" class="bg-gradient-to-r from-emerald-500 to-teal-600 hover:from-emerald-400 hover:to-teal-500 text-white px-6 py-3 rounded-xl font-bold shadow-lg transition-all transform hover:scale-[1.02]">
                            Salvar Planilha
                        </button>
                        <?php if (!empty($current_google_sheets_id)): ?>
                        <button type="button" onclick="sincronizarAgora()" class="flex items-center gap-2 bg-[#217346]/70 hover:bg-[#217346]/90 backdrop-blur-md border border-[#2ecc71]/40 hover:border-[#2ecc71]/70 text-white px-6 py-3 rounded-xl font-bold shadow-lg transition-all transform hover:scale-[1.02]">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
                            </svg>
                            Sincronizar Agora
                        </button>
                        <?php endif; ?>
                    </div>
                </div>
            </form>
        </div>

        <!-- Segurança Avançada: Face ID / Passkey + 2FA + Exceções de IP -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-8 mt-8">
            <!-- Card Passkey / Face ID -->
            <div class="bg-white/60 dark:bg-white/10 backdrop-blur-xl p-6 rounded-3xl border border-gray-200 dark:border-white/20 shadow-lg flex flex-col">
                <h2 class="text-xl font-medium text-slate-800 dark:text-white mb-2 flex items-center gap-2">
                    <svg class="w-6 h-6 text-cyan-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 11c0 3.517-1.009 6.799-2.753 9.571m-3.44-2.04l.054-.09A13.916 13.916 0 008 11a4 4 0 118 0c0 1.017-.07 2.019-.203 3m-2.118 6.844A21.88 21.88 0 0015.171 17m3.839 1.132c.645-2.266.99-4.659.99-7.132A8 8 0 008 4.07M3 15.364c.64-1.319 1-2.8 1-4.364 0-1.457.39-2.823 1.07-4"></path></svg>
                    Face ID / Passkey
                </h2>
                <p class="text-xs text-slate-500 dark:text-white/60 mb-4">Cadastre este dispositivo (iPhone, Mac ou navegador compatível) para fazer login sem digitar senha.</p>
                <div class="flex gap-2 mb-3">
                    <input type="text" id="passkey-device-name" placeholder="Nome (ex: Meu iPhone)" class="flex-1 bg-white/50 dark:bg-white/5 border border-gray-200 dark:border-white/10 text-slate-800 dark:text-white rounded-xl px-3 py-2 text-sm">
                    <button type="button" onclick="registerPasskey()" class="px-4 py-2 bg-gradient-to-r from-cyan-500 to-blue-600 text-white rounded-xl text-sm font-bold shadow hover:opacity-95 shrink-0">
                        + Cadastrar
                    </button>
                </div>
                <p id="passkey-msg" class="hidden"></p>
                <div id="passkeys-list" class="mt-4 space-y-2">
                    <p class="text-xs text-slate-400">Carregando...</p>
                </div>
            </div>

            <!-- Card 2FA TOTP -->
            <div class="bg-white/60 dark:bg-white/10 backdrop-blur-xl p-6 rounded-3xl border border-gray-200 dark:border-white/20 shadow-lg flex flex-col">
                <h2 class="text-xl font-medium text-slate-800 dark:text-white mb-2 flex items-center gap-2">
                    <svg class="w-6 h-6 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path></svg>
                    Autenticação em 2 Fatores (2FA)
                </h2>
                <?php if ($totp_enabled): ?>
                    <p class="text-xs text-emerald-600 dark:text-emerald-400 font-semibold mb-4">2FA está ATIVADO na sua conta.</p>
                    <form method="POST">
                        <input type="hidden" name="action" value="disable_2fa">
                        <button type="submit" class="px-5 py-2.5 bg-red-500/15 hover:bg-red-500/25 border border-red-500/30 text-red-600 dark:text-red-400 rounded-xl text-sm font-semibold">
                            Desativar 2FA
                        </button>
                    </form>
                <?php elseif (!empty($pending_totp_secret)): ?>
                    <?php
                        $otpauth_uri = 'otpauth://totp/' . rawurlencode('MinhasFinancas:' . ($user_data['email'] ?? 'user')) . '?secret=' . $pending_totp_secret . '&issuer=' . rawurlencode('MinhasFinancas');
                        $qr_url = 'https://api.qrserver.com/v1/create-qr-code/?size=180x180&data=' . rawurlencode($otpauth_uri);
                    ?>
                    <p class="text-xs text-slate-500 dark:text-white/60 mb-3">Escaneie o QR Code no Google Authenticator, Authy ou Senhas da Apple:</p>
                    <div class="flex flex-col items-center gap-2 mb-4">
                        <img src="<?php echo htmlspecialchars($qr_url); ?>" alt="QR Code 2FA" class="rounded-xl border border-gray-200 bg-white p-2">
                        <code class="text-xs font-mono bg-slate-100 dark:bg-white/10 px-2.5 py-1 rounded-lg select-all"><?php echo htmlspecialchars($pending_totp_secret); ?></code>
                    </div>
                    <form method="POST" class="flex gap-2">
                        <input type="hidden" name="action" value="enable_2fa">
                        <input type="text" name="totp_code" inputmode="numeric" maxlength="6" placeholder="000000" required class="flex-1 bg-white/50 dark:bg-white/5 border border-gray-200 dark:border-white/10 text-slate-800 dark:text-white rounded-xl px-3 py-2 text-center font-mono tracking-widest">
                        <button type="submit" class="px-4 py-2 bg-emerald-500 hover:bg-emerald-600 text-white rounded-xl text-sm font-bold">Ativar</button>
                    </form>
                <?php else: ?>
                    <p class="text-xs text-slate-500 dark:text-white/60 mb-4">Proteja o login por senha com um código temporário de 6 dígitos (TOTP).</p>
                    <form method="POST">
                        <input type="hidden" name="action" value="start_2fa">
                        <button type="submit" class="px-5 py-2.5 bg-gradient-to-r from-emerald-500 to-teal-600 text-white rounded-xl text-sm font-bold shadow">
                            Configurar 2FA
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <!-- Card Exceções de IP / Subrede -->
        <div class="mt-8 bg-white/60 dark:bg-white/10 backdrop-blur-xl p-6 rounded-3xl border border-gray-200 dark:border-white/20 shadow-lg">
            <h2 class="text-xl font-medium text-slate-800 dark:text-white mb-1">Exceções de IP / Subrede (sem 2FA)</h2>
            <p class="text-xs text-slate-500 dark:text-white/60 mb-4">
                Seu IP atual: <code class="font-mono bg-slate-100 dark:bg-white/10 px-2 py-0.5 rounded"><?php echo htmlspecialchars($client_ip); ?></code>.
                Endereços listados abaixo não precisarão digitar o código 2FA no login por senha.
            </p>
            <form method="POST" class="flex flex-col sm:flex-row gap-2 mb-4">
                <input type="hidden" name="action" value="add_whitelist">
                <input type="text" name="ip_or_cidr" placeholder="Ex: 192.168.1.10 ou 192.168.1.0/24" required class="flex-1 bg-white/50 dark:bg-white/5 border border-gray-200 dark:border-white/10 text-slate-800 dark:text-white rounded-xl px-3 py-2 text-sm font-mono">
                <input type="text" name="descricao" placeholder="Descrição (ex: Rede de casa)" class="flex-1 bg-white/50 dark:bg-white/5 border border-gray-200 dark:border-white/10 text-slate-800 dark:text-white rounded-xl px-3 py-2 text-sm">
                <button type="submit" class="px-5 py-2 bg-cyan-500 hover:bg-cyan-600 text-white rounded-xl text-sm font-bold shrink-0">Adicionar</button>
            </form>
            <div class="space-y-2">
                <?php if (empty($whitelist_ips)): ?>
                    <p class="text-xs text-slate-400">Nenhuma exceção cadastrada.</p>
                <?php else: foreach ($whitelist_ips as $wl): ?>
                    <div class="flex items-center justify-between px-3 py-2 rounded-xl bg-white/50 dark:bg-white/5 border border-gray-200 dark:border-white/10 text-sm">
                        <div>
                            <code class="font-mono font-semibold text-slate-800 dark:text-white"><?php echo htmlspecialchars($wl['ip_or_cidr']); ?></code>
                            <?php if (!empty($wl['descricao'])): ?>
                                <span class="text-xs text-slate-500 dark:text-white/60 ml-2"><?php echo htmlspecialchars($wl['descricao']); ?></span>
                            <?php endif; ?>
                        </div>
                        <form method="POST">
                            <input type="hidden" name="action" value="delete_whitelist">
                            <input type="hidden" name="whitelist_id" value="<?php echo (int)$wl['id']; ?>">
                            <button type="submit" class="text-xs text-red-500 hover:underline">Remover</button>
                        </form>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        </div>

        <!-- Card Inteligência Artificial (Gemini / Nubank) -->
        <div class="mt-8 bg-white/60 dark:bg-white/10 backdrop-blur-xl p-6 rounded-3xl border border-gray-200 dark:border-white/20 shadow-lg">
            <h2 class="text-xl font-medium text-slate-800 dark:text-white mb-1">Inteligência Artificial (Gemini & Nubank)</h2>
            <p class="text-xs text-slate-500 dark:text-white/60 mb-4">Configure sua chave da API do Google AI Studio (Gemini) e os padrões do cartão Nubank para a tela <a href="revisar_ia.php" class="text-cyan-500 hover:underline font-semibold">Revisão IA</a>.</p>
            <form method="POST" class="grid grid-cols-1 md:grid-cols-3 gap-4 items-end">
                <input type="hidden" name="action" value="update_ia">
                <div class="md:col-span-2">
                    <label class="block text-xs font-medium text-slate-600 dark:text-white/70 mb-1">Chave de API do Gemini</label>
                    <input type="password" name="gemini_api_key" value="<?php echo htmlspecialchars($current_gemini_key); ?>" placeholder="AIza..." class="w-full bg-white/50 dark:bg-white/5 border border-gray-200 dark:border-white/10 text-slate-800 dark:text-white rounded-xl px-3 py-2.5 text-sm font-mono">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-white/70 mb-1">Dia de fechamento da fatura</label>
                    <input type="number" name="nubank_fechamento_dia" min="1" max="31" value="<?php echo (int)$current_nubank_fechamento; ?>" class="w-full bg-white/50 dark:bg-white/5 border border-gray-200 dark:border-white/10 text-slate-800 dark:text-white rounded-xl px-3 py-2.5 text-sm">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-medium text-slate-600 dark:text-white/70 mb-1">Conta padrão do Cartão Nubank</label>
                    <select name="nubank_conta_id" class="w-full bg-white/50 dark:bg-slate-800 border border-gray-200 dark:border-white/10 text-slate-800 dark:text-white rounded-xl px-3 py-2.5 text-sm">
                        <option value="">-- Nenhuma (escolher manualmente) --</option>
                        <?php foreach ($contas_usuario as $cu): ?>
                            <option value="<?php echo (int)$cu['id']; ?>" <?php echo $current_nubank_conta_id === (int)$cu['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($cu['nome']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <button type="submit" class="w-full py-2.5 bg-gradient-to-r from-purple-500 to-cyan-500 text-white rounded-xl text-sm font-bold shadow hover:opacity-95">
                        Salvar IA
                    </button>
                </div>
            </form>
        </div>
    </div>
</body>

<!-- Modal Sincronização Google Sheets -->
<div id="modal-sync" class="hidden fixed inset-0 bg-black/60 backdrop-blur-sm z-[300] flex items-center justify-center p-4">
    <div class="bg-white dark:bg-slate-800 border border-gray-200 dark:border-white/10 rounded-3xl shadow-2xl w-full max-w-lg flex flex-col max-h-[80vh]">
        <!-- Header -->
        <div class="p-5 border-b border-gray-100 dark:border-white/10 flex items-center justify-between shrink-0">
            <h3 class="text-slate-800 dark:text-white font-semibold text-base flex items-center gap-2">
                <svg class="w-5 h-5 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                Sincronizando com Google Sheets
            </h3>
            <button id="btn-fechar-sync" onclick="fecharModalSync()" class="text-slate-400 hover:text-slate-700 dark:text-white/50 dark:hover:text-white transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
        </div>

        <!-- Loading State -->
        <div id="sync-loading" class="flex flex-col items-center justify-center py-12 gap-4">
            <div class="w-12 h-12 border-4 border-emerald-500/30 border-t-emerald-500 rounded-full animate-spin"></div>
            <p class="text-slate-500 dark:text-white/60 text-sm">Sincronizando suas transações...</p>
            <p class="text-slate-400 dark:text-white/40 text-xs">Isso pode levar alguns segundos.</p>
        </div>

        <!-- Output State (oculto até terminar) -->
        <div id="sync-output-area" class="hidden flex-1 overflow-y-auto p-4">
            <pre id="sync-output" class="text-xs font-mono text-slate-700 dark:text-emerald-300 whitespace-pre-wrap leading-relaxed"></pre>
        </div>

        <!-- Footer -->
        <div id="sync-footer" class="hidden p-4 border-t border-gray-100 dark:border-white/10 flex justify-end shrink-0">
            <button onclick="fecharModalSync()" class="px-5 py-2 bg-emerald-500 hover:bg-emerald-400 text-white rounded-xl font-medium transition-colors text-sm">
                Fechar
            </button>
        </div>
    </div>
</div>

<script>
    // Passkey / Face ID (WebAuthn)
    function b64urlToBuf(str) {
        const pad = '='.repeat((4 - str.length % 4) % 4);
        const b64 = (str + pad).replace(/-/g, '+').replace(/_/g, '/');
        const bin = atob(b64);
        const bytes = new Uint8Array(bin.length);
        for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
        return bytes.buffer;
    }
    function bufToB64url(buf) {
        const bytes = new Uint8Array(buf);
        let str = '';
        for (let i = 0; i < bytes.byteLength; i++) str += String.fromCharCode(bytes[i]);
        return btoa(str).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    }

    async function loadPasskeys() {
        const el = document.getElementById('passkeys-list');
        if (!el) return;
        try {
            const r = await fetch('api_webauthn.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'list' })
            });
            const data = await r.json();
            if (!data.passkeys || data.passkeys.length === 0) {
                el.innerHTML = '<p class="text-xs text-slate-400">Nenhuma passkey cadastrada ainda.</p>';
                return;
            }
            el.innerHTML = data.passkeys.map(p => `
                <div class="flex items-center justify-between px-3 py-2 rounded-xl bg-white/50 dark:bg-white/5 border border-gray-200 dark:border-white/10 text-sm">
                    <span class="text-slate-700 dark:text-white/90 font-medium">${p.device_name}</span>
                    <button type="button" onclick="deletePasskey(${p.id})" class="text-xs text-red-500 hover:underline">Remover</button>
                </div>
            `).join('');
        } catch (e) {
            el.innerHTML = '<p class="text-xs text-red-400">Erro ao carregar passkeys.</p>';
        }
    }

    async function registerPasskey() {
        const msg = document.getElementById('passkey-msg');
        const deviceInput = document.getElementById('passkey-device-name');
        msg.classList.add('hidden');
        if (!window.PublicKeyCredential) {
            msg.className = 'mt-3 text-xs text-red-500';
            msg.innerText = 'Este navegador/dispositivo não suporta Passkey / Face ID (ou não está em HTTPS).';
            msg.classList.remove('hidden');
            return;
        }
        try {
            const optsRes = await fetch('api_webauthn.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'register_options' })
            });
            const opts = await optsRes.json();
            opts.challenge = b64urlToBuf(opts.challenge);
            opts.user.id = b64urlToBuf(opts.user.id);

            const cred = await navigator.credentials.create({ publicKey: opts });
            const verifyRes = await fetch('api_webauthn.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'register_verify',
                    id: bufToB64url(cred.rawId),
                    attestationObject: bufToB64url(cred.response.attestationObject),
                    device_name: (deviceInput && deviceInput.value.trim()) ? deviceInput.value.trim() : 'iPhone / Face ID'
                })
            });
            const result = await verifyRes.json();
            if (result.success) {
                msg.className = 'mt-3 text-xs text-emerald-500 font-medium';
                msg.innerText = 'Passkey / Face ID cadastrada com sucesso!';
                msg.classList.remove('hidden');
                loadPasskeys();
            } else {
                msg.className = 'mt-3 text-xs text-red-500';
                msg.innerText = result.error || 'Erro ao salvar Passkey.';
                msg.classList.remove('hidden');
            }
        } catch (e) {
            msg.className = 'mt-3 text-xs text-red-500';
            msg.innerText = 'Cadastro cancelado ou não suportado neste contexto (verifique HTTPS).';
            msg.classList.remove('hidden');
        }
    }

    async function deletePasskey(id) {
        await fetch('api_webauthn.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'delete', id })
        });
        loadPasskeys();
    }

    document.addEventListener('DOMContentLoaded', loadPasskeys);

    function sincronizarAgora() {
        const modal    = document.getElementById('modal-sync');
        const loading  = document.getElementById('sync-loading');
        const outArea  = document.getElementById('sync-output-area');
        const output   = document.getElementById('sync-output');
        const footer   = document.getElementById('sync-footer');
        const btnClose = document.getElementById('btn-fechar-sync');

        // Reset
        output.textContent = '';
        loading.classList.remove('hidden');
        outArea.classList.add('hidden');
        footer.classList.add('hidden');
        btnClose.style.pointerEvents = 'none';
        btnClose.style.opacity = '0.3';
        modal.classList.remove('hidden');

        fetch('sync_google_sheets.php?user_id=<?php echo $user_id; ?>')
            .then(r => r.text())
            .then(text => {
                output.textContent = text;
                loading.classList.add('hidden');
                outArea.classList.remove('hidden');
                footer.classList.remove('hidden');
                btnClose.style.pointerEvents = '';
                btnClose.style.opacity = '';
            })
            .catch(err => {
                output.textContent = 'Erro ao executar a sincronização:\n' + err;
                loading.classList.add('hidden');
                outArea.classList.remove('hidden');
                footer.classList.remove('hidden');
                btnClose.style.pointerEvents = '';
                btnClose.style.opacity = '';
            });
    }

    function fecharModalSync() {
        document.getElementById('modal-sync').classList.add('hidden');
    }
</script>

</html>
