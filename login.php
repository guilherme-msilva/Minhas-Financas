<?php
session_start();
require_once 'conexao.php';
require_once 'auth_helpers.php';

$erro = '';
$step_2fa = isset($_SESSION['pending_2fa_user_id']);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Verificação do código 2FA
    if (isset($_POST['totp_code']) && isset($_SESSION['pending_2fa_user_id'])) {
        $pending_uid = (int)$_SESSION['pending_2fa_user_id'];
        $totp_code = trim($_POST['totp_code']);

        $stmt = $mysqliFinancas->prepare("SELECT id, nome, tema, totp_secret FROM usuarios WHERE id = ?");
        $stmt->bind_param("i", $pending_uid);
        $stmt->execute();
        $usuario = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($usuario && !empty($usuario['totp_secret']) && verifyTotpCode($usuario['totp_secret'], $totp_code)) {
            unset($_SESSION['pending_2fa_user_id']);
            $_SESSION['user_id'] = $usuario['id'];
            $_SESSION['user_nome'] = $usuario['nome'];
            $_SESSION['tema'] = $usuario['tema'] ?? 'ESCURO';
            header("Location: index.php");
            exit;
        } else {
            $erro = "Código 2FA inválido ou expirado.";
            $step_2fa = true;
        }
    } elseif (isset($_POST['cancel_2fa'])) {
        unset($_SESSION['pending_2fa_user_id']);
        $step_2fa = false;
    } else {
        $email = $_POST['email'] ?? '';
        $senha = $_POST['senha'] ?? '';

        if ($email && $senha) {
            $stmt = $mysqliFinancas->prepare("SELECT id, nome, senha, tema, totp_enabled, totp_secret FROM usuarios WHERE email = ?");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $resultado = $stmt->get_result();

            if ($usuario = $resultado->fetch_assoc()) {
                if (password_verify($senha, $usuario['senha'])) {
                    $clientIp = $_SERVER['REMOTE_ADDR'] ?? '';
                    $needs2FA = !empty($usuario['totp_enabled']) && !empty($usuario['totp_secret']);
                    if ($needs2FA && isIpWhitelistedFor2FA($mysqliFinancas, (int)$usuario['id'], $clientIp)) {
                        $needs2FA = false;
                    }

                    if ($needs2FA) {
                        $_SESSION['pending_2fa_user_id'] = (int)$usuario['id'];
                        $step_2fa = true;
                    } else {
                        $_SESSION['user_id'] = $usuario['id'];
                        $_SESSION['user_nome'] = $usuario['nome'];
                        $_SESSION['tema'] = $usuario['tema'] ?? 'ESCURO';
                        header("Location: index.php");
                        exit;
                    }
                } else {
                    $erro = "E-mail ou senha incorretos.";
                }
            } else {
                $erro = "E-mail ou senha incorretos.";
            }
            $stmt->close();
        } else {
            $erro = "Por favor, preencha todos os campos.";
        }
    }
}
?>
<?php 
$page_title = "Login - Minhas Finanças";
$body_class = "min-h-screen flex items-center justify-center relative bg-slate-50 text-slate-800 dark:bg-[#0f172a] dark:text-[#f8fafc] transition-colors duration-300";
include 'header.php'; 
?>

    <div class="w-full max-w-md p-8 bg-white/60 dark:bg-white/10 backdrop-blur-xl border border-gray-200 dark:border-white/20 rounded-3xl shadow-[0_8px_32px_0_rgba(0,0,0,0.1)] dark:shadow-[0_8px_32px_0_rgba(0,0,0,0.37)] relative z-10 mx-4">
        <div class="text-center mb-8">
            <h1 class="text-3xl font-bold tracking-wide text-slate-800 dark:text-white mb-2">
                <?php echo $step_2fa ? 'Verificação 2FA' : 'Bem-vindo'; ?>
            </h1>
            <p class="text-slate-600 dark:text-gray-300">
                <?php echo $step_2fa ? 'Digite o código de 6 dígitos do seu autenticador' : 'Acesse sua conta para continuar'; ?>
            </p>
        </div>

        <?php if ($erro): ?>
            <div class="bg-red-50 dark:bg-red-500/20 border border-red-200 dark:border-red-500/50 text-red-600 dark:text-red-200 px-4 py-3 rounded-xl mb-6 text-sm">
                <?php echo htmlspecialchars($erro); ?>
            </div>
        <?php endif; ?>

        <?php if ($step_2fa): ?>
            <form method="POST" action="login.php" class="space-y-6">
                <div>
                    <label for="totp_code" class="block text-sm font-medium text-slate-600 dark:text-gray-300 mb-2">Código de Autenticação</label>
                    <input type="text" id="totp_code" name="totp_code" inputmode="numeric" maxlength="6" autocomplete="one-time-code" required autofocus
                        class="w-full px-4 py-3 rounded-xl bg-white/50 dark:bg-white/5 border border-gray-200 dark:border-white/10 text-slate-800 dark:text-white text-center text-2xl tracking-[0.5em] font-mono focus:outline-none focus:border-cyan-400 focus:ring-1 focus:ring-cyan-400 transition-colors">
                </div>
                <button type="submit" class="w-full py-3 px-4 bg-gradient-to-r from-cyan-500 to-blue-600 hover:from-cyan-400 hover:to-blue-500 text-white rounded-xl font-semibold shadow-lg transition-all transform hover:scale-[1.02] active:scale-95">
                    Verificar e Entrar
                </button>
            </form>
            <form method="POST" action="login.php" class="mt-4">
                <button type="submit" name="cancel_2fa" value="1" class="w-full py-2.5 text-sm text-slate-500 dark:text-gray-400 hover:text-slate-800 dark:hover:text-white transition-colors">
                    Voltar para login com senha
                </button>
            </form>
        <?php else: ?>
            <form method="POST" action="login.php" class="space-y-6">
                <div>
                    <label for="email" class="block text-sm font-medium text-slate-600 dark:text-gray-300 mb-2">E-mail</label>
                    <input type="email" id="email" name="email" required 
                        class="w-full px-4 py-3 rounded-xl bg-white/50 dark:bg-white/5 border border-gray-200 dark:border-white/10 text-slate-800 dark:text-white placeholder-slate-400 dark:placeholder-gray-400 focus:outline-none focus:border-cyan-400 focus:ring-1 focus:ring-cyan-400 transition-colors">
                </div>
                
                <div>
                    <label for="senha" class="block text-sm font-medium text-slate-600 dark:text-gray-300 mb-2">Senha</label>
                    <input type="password" id="senha" name="senha" required 
                        class="w-full px-4 py-3 rounded-xl bg-white/50 dark:bg-white/5 border border-gray-200 dark:border-white/10 text-slate-800 dark:text-white placeholder-slate-400 dark:placeholder-gray-400 focus:outline-none focus:border-cyan-400 focus:ring-1 focus:ring-cyan-400 transition-colors">
                </div>

                <button type="submit" class="w-full py-3 px-4 bg-gradient-to-r from-cyan-500 to-blue-600 hover:from-cyan-400 hover:to-blue-500 text-white rounded-xl font-semibold shadow-lg transition-all transform hover:scale-[1.02] active:scale-95">
                    Entrar
                </button>
            </form>

            <div class="my-5 flex items-center gap-3">
                <div class="h-px flex-1 bg-gray-300 dark:bg-white/15"></div>
                <span class="text-xs text-slate-500 dark:text-gray-400">ou</span>
                <div class="h-px flex-1 bg-gray-300 dark:bg-white/15"></div>
            </div>

            <button type="button" onclick="loginWithPasskey()" class="w-full py-3 px-4 bg-white/70 dark:bg-white/10 hover:bg-white dark:hover:bg-white/20 border border-gray-300 dark:border-white/20 text-slate-800 dark:text-white rounded-xl font-semibold shadow transition-all flex items-center justify-center gap-2">
                <svg class="w-5 h-5 text-cyan-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 11c0 3.517-1.009 6.799-2.753 9.571m-3.44-2.04l.054-.09A13.916 13.916 0 008 11a4 4 0 118 0c0 1.017-.07 2.019-.203 3m-2.118 6.844A21.88 21.88 0 0015.171 17m3.839 1.132c.645-2.266.99-4.659.99-7.132A8 8 0 008 4.07M3 15.364c.64-1.319 1-2.8 1-4.364 0-1.457.39-2.823 1.07-4"></path></svg>
                Entrar com Face ID / Passkey
            </button>
            <p id="passkey-error" class="hidden mt-3 text-center text-xs text-red-500 dark:text-red-300"></p>

            <p class="mt-8 text-center text-sm text-slate-600 dark:text-gray-300">
                Ainda não tem uma conta? 
                <a href="cadastro.php" class="text-cyan-600 dark:text-cyan-400 hover:text-cyan-700 dark:hover:text-cyan-300 font-semibold transition-colors">Cadastre-se</a>
            </p>
        <?php endif; ?>
    </div>

    <script>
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
        async function loginWithPasskey() {
            const errEl = document.getElementById('passkey-error');
            errEl.classList.add('hidden');
            if (!window.PublicKeyCredential) {
                errEl.innerText = 'Este navegador não suporta Face ID / Passkey.';
                errEl.classList.remove('hidden');
                return;
            }
            try {
                const optsRes = await fetch('api_webauthn.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'login_options' })
                });
                const opts = await optsRes.json();
                opts.challenge = b64urlToBuf(opts.challenge);

                const assertion = await navigator.credentials.get({ publicKey: opts });
                const verifyRes = await fetch('api_webauthn.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'login_verify',
                        id: bufToB64url(assertion.rawId)
                    })
                });
                const result = await verifyRes.json();
                if (result.success) {
                    window.location.href = result.redirect || 'index.php';
                } else {
                    errEl.innerText = result.error || 'Falha ao autenticar.';
                    errEl.classList.remove('hidden');
                }
            } catch (e) {
                errEl.innerText = 'Autenticação cancelada ou não disponível.';
                errEl.classList.remove('hidden');
            }
        }
    </script>
</body>
</html>
