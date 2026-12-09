<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
?>
<?php 
$page_title = "Importações - Minhas Finanças";
$extra_head = '
    <script src="https://cdnjs.cloudflare.com/ajax/libs/PapaParse/5.4.1/papaparse.min.js"></script>
    <style>
        .step-inactive { display: none; }
        .step-active { display: block; animation: fadeIn 0.5s ease-out; }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .drop-zone { border: 2px dashed rgba(156, 163, 175, 0.5); transition: all 0.3s ease; }
        .dark .drop-zone { border: 2px dashed rgba(255,255,255,0.2); }
        .drop-zone.dragover { border-color: #06b6d4; background: rgba(6, 182, 212, 0.1); }
    </style>
';
include 'header.php'; 
?>

    <div class="hidden md:block">
        <?php include 'menu.php'; ?>
    </div>

    <div id="wizard-container" class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-8 md:py-12 relative z-10 transition-all duration-300">
        
        <div class="flex items-center space-x-4 mb-8">
            <h1 class="text-3xl font-bold text-slate-800 dark:text-white tracking-wide">Importar Transações</h1>
        </div>

        <div class="bg-white/60 dark:bg-white/10 backdrop-blur-xl border border-gray-200 dark:border-white/20 rounded-3xl shadow-[0_8px_32px_0_rgba(0,0,0,0.1)] dark:shadow-[0_8px_32px_0_rgba(0,0,0,0.37)] p-6 md:p-10 relative overflow-hidden">
            
            <!-- Barra de Progresso Visível apenas se > passo 1 -->
            <div id="progress-container" class="hidden mb-8">
                <div class="w-full bg-slate-200 dark:bg-white/10 rounded-full h-2.5">
                    <div id="progress-bar" class="bg-gradient-to-r from-cyan-400 to-blue-500 h-2.5 rounded-full transition-all duration-500" style="width: 25%"></div>
                </div>
            </div>

            <!-- PASSO 1: Upload do Arquivo -->
            <div id="step-1" class="step-active text-center">
                <div class="mb-6">
                    <div class="w-16 h-16 rounded-2xl bg-gradient-to-br from-blue-500 to-purple-600 flex items-center justify-center mx-auto mb-4 shadow-lg shadow-blue-500/30">
                        <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"></path></svg>
                    </div>
                    <h2 class="text-2xl font-semibold text-slate-800 dark:text-white mb-2">Envie sua planilha CSV</h2>
                    <p class="text-slate-500 dark:text-white/60 text-sm max-w-md mx-auto">
                        O arquivo deve conter as colunas: <br/>
                        <span class="font-mono text-cyan-600 dark:text-cyan-300">Data Ocorrência, Descrição, Valor, Categoria, Conta</span>
                    </p>
                </div>

                <div id="drop-zone" class="drop-zone rounded-3xl p-10 cursor-pointer flex flex-col items-center justify-center relative overflow-hidden group">
                    <input type="file" id="file-input" accept=".csv" class="absolute inset-0 w-full h-full opacity-0 cursor-pointer z-10">
                    <svg class="w-12 h-12 text-slate-300 dark:text-white/30 group-hover:text-cyan-500 dark:group-hover:text-cyan-400 transition-colors mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                    <span class="text-slate-600 dark:text-white font-medium text-lg" id="drop-text">Clique ou arraste o arquivo aqui</span>
                </div>
            </div>

            <!-- PASSO 2: Validar Categorias -->
            <div id="step-2" class="step-inactive text-center">
                <div class="mb-6">
                    <div class="w-16 h-16 rounded-2xl bg-gradient-to-br from-orange-400 to-red-500 flex items-center justify-center mx-auto mb-4 shadow-lg shadow-orange-500/30">
                        <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                    </div>
                    <h2 class="text-2xl font-semibold text-slate-800 dark:text-white mb-2">Categorias Não Encontradas</h2>
                    <p class="text-slate-600 dark:text-white/70">O arquivo contém categorias que ainda não existem no sistema:</p>
                </div>

                <div class="bg-white/50 dark:bg-white/5 rounded-2xl p-4 mb-6 max-h-40 overflow-y-auto border border-gray-200 dark:border-white/10 text-left">
                    <ul id="list-missing-categories" class="list-disc list-inside text-slate-700 dark:text-white/80 space-y-1"></ul>
                </div>

                <p class="text-sm text-cyan-700 dark:text-cyan-300 mb-8 bg-cyan-100 dark:bg-cyan-400/10 p-3 rounded-xl border border-cyan-200 dark:border-cyan-400/20">
                    Deseja criá-las automaticamente dentro da categoria pai <strong>"Importações"</strong> ou pular esta etapa e selecionar a categoria manualmente para cada transação?
                </p>

                <div class="flex flex-col sm:flex-row items-center justify-center gap-3">
                    <button onclick="abortImport()" class="w-full sm:w-auto px-5 py-3 rounded-xl border border-gray-300 dark:border-white/20 text-slate-600 dark:text-white/70 hover:bg-slate-100 dark:hover:bg-white/10 hover:text-slate-800 dark:hover:text-white transition-colors font-medium">
                        Abortar
                    </button>
                    <button onclick="skipCategories()" class="w-full sm:w-auto px-6 py-3 rounded-xl border border-cyan-500/40 bg-cyan-500/10 text-cyan-700 dark:text-cyan-300 hover:bg-cyan-500/20 transition-colors font-semibold">
                        Pular e selecionar manualmente
                    </button>
                    <button onclick="approveCategories()" class="w-full sm:w-auto px-7 py-3 bg-gradient-to-r from-orange-400 to-red-500 hover:from-orange-500 hover:to-red-600 text-white rounded-xl font-bold shadow-lg transition-all transform hover:scale-105">
                        Sim, criar categorias
                    </button>
                </div>
            </div>

            <!-- PASSO 3: Validar Contas -->
            <div id="step-3" class="step-inactive text-center">
                <div class="mb-6">
                    <div class="w-16 h-16 rounded-2xl bg-gradient-to-br from-yellow-400 to-orange-500 flex items-center justify-center mx-auto mb-4 shadow-lg shadow-yellow-500/30">
                        <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"></path></svg>
                    </div>
                    <h2 class="text-2xl font-semibold text-slate-800 dark:text-white mb-2">Contas Não Encontradas</h2>
                    <p class="text-slate-600 dark:text-white/70">As seguintes contas do arquivo não existem no sistema:</p>
                </div>

                <div class="bg-white/50 dark:bg-white/5 rounded-2xl p-4 mb-6 max-h-40 overflow-y-auto border border-gray-200 dark:border-white/10 text-left">
                    <ul id="list-missing-accounts" class="list-disc list-inside text-slate-700 dark:text-white/80 space-y-1"></ul>
                </div>

                <p class="text-sm text-yellow-700 dark:text-yellow-300 mb-8 bg-yellow-100 dark:bg-yellow-400/10 p-3 rounded-xl border border-yellow-200 dark:border-yellow-400/20">
                    Deseja criá-las automaticamente (com saldo inicial R$ 0,00) ou pular e selecionar a conta na tela de revisão?
                </p>

                <div class="flex flex-col sm:flex-row items-center justify-center gap-3">
                    <button onclick="abortImport()" class="w-full sm:w-auto px-5 py-3 rounded-xl border border-gray-300 dark:border-white/20 text-slate-600 dark:text-white/70 hover:bg-slate-100 dark:hover:bg-white/10 hover:text-slate-800 dark:hover:text-white transition-colors font-medium">
                        Abortar
                    </button>
                    <button onclick="skipAccounts()" class="w-full sm:w-auto px-6 py-3 rounded-xl border border-cyan-500/40 bg-cyan-500/10 text-cyan-700 dark:text-cyan-300 hover:bg-cyan-500/20 transition-colors font-semibold">
                        Pular e selecionar manualmente
                    </button>
                    <button onclick="approveAccounts()" class="w-full sm:w-auto px-7 py-3 bg-gradient-to-r from-yellow-400 to-orange-500 hover:from-yellow-500 hover:to-orange-600 text-white rounded-xl font-bold shadow-lg transition-all transform hover:scale-105">
                        Sim, criar contas
                    </button>
                </div>
            </div>

            <!-- PASSO 4: Dry Run / Revisão e Confirmação -->
            <div id="step-4" class="step-inactive">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6">
                    <div>
                        <h2 class="text-2xl font-bold text-slate-800 dark:text-white">Pré-visualização (Dry Run)</h2>
                        <p class="text-slate-500 dark:text-white/60 text-sm">Revise as transações, ajuste categorias/contas e verifique possíveis duplicidades antes de importar.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <label for="global-account-select" class="text-xs font-medium text-slate-600 dark:text-white/70">Conta geral:</label>
                        <select id="global-account-select" class="px-3 py-2 text-sm rounded-xl bg-white dark:bg-slate-800 border border-gray-300 dark:border-white/20 text-slate-800 dark:text-white focus:outline-none focus:ring-2 focus:ring-cyan-500">
                            <option value="">Selecione uma conta...</option>
                        </select>
                        <button type="button" onclick="applyGlobalAccount()" class="px-4 py-2 text-sm font-semibold rounded-xl bg-cyan-500/15 hover:bg-cyan-500/25 text-cyan-700 dark:text-cyan-300 border border-cyan-500/30 transition-colors">
                            Aplicar a todas
                        </button>
                    </div>
                </div>

                <!-- Cards de Resumo -->
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-5">
                    <div class="bg-white/60 dark:bg-white/5 border border-gray-200 dark:border-white/10 rounded-2xl p-4">
                        <p class="text-xs text-slate-500 dark:text-white/60">Selecionadas</p>
                        <p class="text-xl font-bold text-slate-800 dark:text-white"><span id="summary-selected">0</span> <span class="text-sm font-normal text-slate-400">/ <span id="summary-total">0</span></span></p>
                    </div>
                    <div class="bg-white/60 dark:bg-white/5 border border-gray-200 dark:border-white/10 rounded-2xl p-4">
                        <p class="text-xs text-slate-500 dark:text-white/60">Saldo do Lote</p>
                        <p id="summary-balance" class="text-xl font-bold text-slate-800 dark:text-white">R$ 0,00</p>
                    </div>
                    <div class="bg-white/60 dark:bg-white/5 border border-gray-200 dark:border-white/10 rounded-2xl p-4">
                        <p class="text-xs text-slate-500 dark:text-white/60">Sem Categoria</p>
                        <p id="summary-missing-cat" class="text-xl font-bold text-slate-800 dark:text-white">0</p>
                    </div>
                    <div class="bg-white/60 dark:bg-white/5 border border-gray-200 dark:border-white/10 rounded-2xl p-4">
                        <p class="text-xs text-slate-500 dark:text-white/60">Possíveis Duplicidades</p>
                        <p id="summary-duplicates" class="text-xl font-bold text-slate-800 dark:text-white">0</p>
                    </div>
                </div>

                <!-- Banner de Alerta de Duplicidades -->
                <div id="duplicate-alert-banner" class="hidden mb-5 p-4 rounded-2xl bg-amber-50 dark:bg-amber-500/10 border border-amber-300 dark:border-amber-500/30 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="flex items-start gap-3">
                        <svg class="w-6 h-6 text-amber-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                        <div>
                            <p class="font-semibold text-amber-800 dark:text-amber-300 text-sm">Atenção: Possíveis duplicidades detectadas!</p>
                            <p class="text-xs text-amber-700 dark:text-amber-200/80">Foram encontradas transações no banco de dados com a mesma <strong>Data, Valor e Conta</strong>. Revise as linhas destacadas em âmbar.</p>
                        </div>
                    </div>
                    <button type="button" onclick="uncheckDuplicates()" class="shrink-0 px-4 py-2 text-xs font-semibold rounded-xl bg-amber-500 hover:bg-amber-600 text-white transition-colors">
                        Desmarcar duplicadas
                    </button>
                </div>

                <!-- Tabela de Revisão -->
                <div class="overflow-x-auto max-h-[460px] overflow-y-auto rounded-2xl border border-gray-200 dark:border-white/10 mb-6 bg-white/70 dark:bg-slate-900/40">
                    <table class="w-full text-left text-sm">
                        <thead class="sticky top-0 z-10 bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-white/80 text-xs uppercase tracking-wider">
                            <tr>
                                <th class="px-3 py-3 text-center w-10">
                                    <input type="checkbox" id="check-all-rows" checked onchange="toggleAllRows(this.checked)" class="w-4 h-4 rounded text-cyan-500 focus:ring-cyan-500 cursor-pointer">
                                </th>
                                <th class="px-3 py-3 whitespace-nowrap">Data</th>
                                <th class="px-3 py-3">Descrição</th>
                                <th class="px-3 py-3 text-right whitespace-nowrap">Valor</th>
                                <th class="px-3 py-3 min-w-[200px]">Categoria</th>
                                <th class="px-3 py-3 min-w-[160px]">Conta</th>
                                <th class="px-3 py-3 whitespace-nowrap">Status</th>
                            </tr>
                        </thead>
                        <tbody id="dry-run-tbody" class="divide-y divide-gray-200 dark:divide-white/10"></tbody>
                    </table>
                </div>

                <div class="flex flex-col sm:flex-row items-center justify-between gap-3">
                    <button onclick="abortImport()" class="w-full sm:w-auto px-6 py-3 rounded-xl border border-gray-300 dark:border-white/20 text-slate-600 dark:text-white/70 hover:bg-slate-100 dark:hover:bg-white/10 hover:text-slate-800 dark:hover:text-white transition-colors font-medium">
                        Cancelar
                    </button>
                    <button id="btn-final-import" onclick="executeImport()" class="w-full sm:w-auto px-10 py-3.5 bg-gradient-to-r from-cyan-500 to-blue-600 hover:from-cyan-400 hover:to-blue-500 text-white rounded-xl font-bold shadow-[0_0_20px_rgba(6,182,212,0.4)] transition-all transform hover:scale-[1.02]">
                        Confirmar e Importar (<span id="btn-import-count">0</span>)
                    </button>
                </div>
            </div>
            
            <!-- PASSO 5: Sucesso -->
            <div id="step-5" class="step-inactive text-center py-10">
                <h2 class="text-3xl font-bold text-emerald-600 dark:text-emerald-400 mb-4">Importação Concluída!</h2>
                <p class="text-slate-700 dark:text-white/80 mb-8 text-lg">
                    <span id="success-count" class="font-bold">0</span> transações foram importadas com sucesso e já estão disponíveis no sistema.
                </p>
                <div class="flex flex-col sm:flex-row items-center justify-center gap-3">
                    <button onclick="abortImport()" class="px-6 py-3 bg-white/50 dark:bg-white/10 hover:bg-slate-100 dark:hover:bg-white/20 text-slate-800 dark:text-white rounded-xl font-semibold transition-colors border border-gray-300 dark:border-white/20">
                        Importar outro arquivo
                    </button>
                    <a href="transacoes.php" class="px-8 py-3 bg-gradient-to-r from-cyan-500 to-blue-600 hover:from-cyan-400 hover:to-blue-500 text-white rounded-xl font-semibold transition-colors shadow-lg">
                        Ver Transações
                    </a>
                </div>
            </div>

            <!-- Loader (Overlay) -->
            <div id="loader" class="absolute inset-0 bg-slate-900/80 backdrop-blur-sm z-50 hidden flex-col items-center justify-center">
                <div class="w-12 h-12 border-4 border-cyan-400 border-t-transparent rounded-full animate-spin mb-4"></div>
                <p class="text-white font-medium" id="loader-text">Processando...</p>
            </div>

        </div>
    </div>

    <!-- Menu Mobile Toggle fix -->
    <div class="fixed bottom-0 left-0 right-0 p-4 z-40 md:hidden bg-gradient-to-t from-white dark:from-slate-900 to-transparent">
        <a href="transacoes.php" class="w-full block text-center py-3 bg-slate-800 dark:bg-white/10 border border-transparent dark:border-white/20 text-white rounded-xl backdrop-blur-md shadow-lg">
            Voltar
        </a>
    </div>

    <script>
        let parsedTransactions = [];
        let missingCategories = [];
        let missingAccounts = [];
        let approvedMissingCategories = [];
        let approvedMissingAccounts = [];
        let existingCategories = [];
        let existingAccounts = [];
        let existingTransactions = [];
        let willCreateCategories = false;
        let willCreateAccounts = false;
        let skippedCategories = false;
        let skippedAccounts = false;

        const dropZone = document.getElementById('drop-zone');
        const fileInput = document.getElementById('file-input');

        // Eventos de Drag & Drop
        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
            dropZone.addEventListener(eventName, preventDefaults, false);
        });
        function preventDefaults(e) { e.preventDefault(); e.stopPropagation(); }

        ['dragenter', 'dragover'].forEach(eventName => {
            dropZone.addEventListener(eventName, () => dropZone.classList.add('dragover'), false);
        });
        ['dragleave', 'drop'].forEach(eventName => {
            dropZone.addEventListener(eventName, () => dropZone.classList.remove('dragover'), false);
        });

        dropZone.addEventListener('drop', handleDrop, false);
        fileInput.addEventListener('change', function() {
            if (this.files.length) handleFiles(this.files[0]);
        });

        function handleDrop(e) {
            let dt = e.dataTransfer;
            let files = dt.files;
            if (files.length) handleFiles(files[0]);
        }

        function showLoader(text = "Processando...") {
            document.getElementById('loader-text').innerText = text;
            document.getElementById('loader').classList.remove('hidden');
            document.getElementById('loader').classList.add('flex');
        }

        function hideLoader() {
            document.getElementById('loader').classList.add('hidden');
            document.getElementById('loader').classList.remove('flex');
        }

        function escapeHtml(str) {
            return String(str ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function formatBRL(val) {
            return val.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
        }

        function formatDateBR(isoDate) {
            if (!isoDate) return '';
            const parts = isoDate.split('-');
            if (parts.length !== 3) return isoDate;
            return `${parts[2]}/${parts[1]}/${parts[0]}`;
        }

        function setStep(step) {
            for (let i = 1; i <= 5; i++) {
                let el = document.getElementById('step-' + i);
                if (el) {
                    el.classList.remove('step-active');
                    el.classList.add('step-inactive');
                }
            }
            document.getElementById('step-' + step).classList.remove('step-inactive');
            document.getElementById('step-' + step).classList.add('step-active');

            // Expande o container no Passo 4 (Dry Run) para acomodar a tabela confortavelmente
            const container = document.getElementById('wizard-container');
            if (step === 4) {
                container.classList.remove('max-w-3xl');
                container.classList.add('max-w-6xl');
            } else {
                container.classList.remove('max-w-6xl');
                container.classList.add('max-w-3xl');
            }

            const prog = document.getElementById('progress-container');
            const bar = document.getElementById('progress-bar');
            if (step === 1 || step === 5) {
                prog.classList.add('hidden');
            } else {
                prog.classList.remove('hidden');
                let pct = (step / 4) * 100;
                bar.style.width = pct + '%';
            }
        }

        function abortImport() {
            parsedTransactions = [];
            missingCategories = [];
            missingAccounts = [];
            approvedMissingCategories = [];
            approvedMissingAccounts = [];
            existingCategories = [];
            existingAccounts = [];
            existingTransactions = [];
            willCreateCategories = false;
            willCreateAccounts = false;
            skippedCategories = false;
            skippedAccounts = false;
            fileInput.value = '';
            document.getElementById('btn-final-import').disabled = false;
            setStep(1);
        }

        function parseDate(str) {
            if (!str) return null;
            str = str.trim();
            if (/^\d{4}-\d{2}-\d{2}/.test(str)) {
                return str.substring(0, 10);
            }
            let parts = str.split('/');
            if (parts.length === 3) {
                let y = parts[2].substring(0, 4);
                let m = parts[1].padStart(2, '0');
                let d = parts[0].padStart(2, '0');
                return `${y}-${m}-${d}`;
            }
            return null;
        }

        function parseValue(str) {
            if (!str) return 0;
            let sign = str.includes('-') ? -1 : 1;
            let clean = str.replace(/[^\d.,]/g, '');
            if (clean.includes('.') && clean.includes(',')) {
                let firstDot = clean.indexOf('.');
                let firstComma = clean.indexOf(',');
                if (firstDot < firstComma) {
                    clean = clean.replace(/\./g, '').replace(',', '.');
                } else {
                    clean = clean.replace(/,/g, '');
                }
            } else if (clean.includes(',')) {
                clean = clean.replace(',', '.');
            }
            return (parseFloat(clean) || 0) * sign;
        }

        // Leitura com detecção automática de encoding (UTF-8 com fallback para Windows-1252 / ISO-8859-1)
        function handleFiles(file) {
            if (!file.name.toLowerCase().endsWith('.csv')) {
                alert("Por favor, envie um arquivo CSV.");
                return;
            }
            showLoader("Lendo arquivo...");

            const reader = new FileReader();
            reader.onload = function(e) {
                const buffer = e.target.result;
                let csvText = '';
                try {
                    csvText = new TextDecoder('utf-8', { fatal: true }).decode(buffer);
                } catch (err) {
                    csvText = new TextDecoder('windows-1252').decode(buffer);
                }
                // Remove eventual UTF-8 BOM
                csvText = csvText.replace(/^\uFEFF/, '');

                Papa.parse(csvText, {
                    header: true,
                    skipEmptyLines: true,
                    transformHeader: function(h) { return h.trim(); },
                    complete: function(results) {
                        processCSVData(results.data);
                    },
                    error: function() {
                        hideLoader();
                        alert("Erro ao ler o arquivo CSV.");
                    }
                });
            };
            reader.onerror = function() {
                hideLoader();
                alert("Erro ao abrir o arquivo.");
            };
            reader.readAsArrayBuffer(file);
        }

        function processCSVData(data) {
            let transactions = [];
            let uniqueCategories = new Set();
            let uniqueAccounts = new Set();
            let minDate = null;
            let maxDate = null;

            data.forEach(row => {
                let dateStr = row['Data Ocorrência'] || row['Data Ocorrencia'] || row['Data'] || row['data'];
                let desc = row['Descrição'] || row['Descricao'] || row['descricao'];
                let valStr = row['Valor'] || row['valor'];
                let cat = row['Categoria'] || row['categoria'] || '';
                let acc = row['Conta'] || row['conta'] || '';

                if (dateStr && desc && valStr !== undefined && valStr !== '') {
                    let date = parseDate(dateStr);
                    let value = parseValue(String(valStr));
                    if (date) {
                        let catTrim = String(cat).trim();
                        let accTrim = String(acc).trim();
                        transactions.push({
                            date: date,
                            description: String(desc).trim(),
                            value: value,
                            category: catTrim,
                            account: accTrim,
                            category_id: '',
                            account_id: '',
                            selected: true
                        });
                        if (catTrim) uniqueCategories.add(catTrim);
                        if (accTrim) uniqueAccounts.add(accTrim);
                        if (!minDate || date < minDate) minDate = date;
                        if (!maxDate || date > maxDate) maxDate = date;
                    }
                }
            });

            if (transactions.length === 0) {
                hideLoader();
                alert("Nenhuma transação válida encontrada. Verifique os cabeçalhos das colunas do CSV.");
                abortImport();
                return;
            }

            parsedTransactions = transactions;
            checkDataInServer(Array.from(uniqueCategories), Array.from(uniqueAccounts), minDate, maxDate);
        }

        function checkDataInServer(categories, accounts, minDate, maxDate) {
            showLoader("Validando dados e verificando duplicidades...");
            fetch('api_importacao.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'check',
                    categories: categories,
                    accounts: accounts,
                    min_date: minDate,
                    max_date: maxDate
                })
            })
            .then(res => res.json())
            .then(data => {
                hideLoader();
                if (data.error) {
                    alert(data.error);
                    abortImport();
                    return;
                }

                missingCategories = data.missing_categories || [];
                missingAccounts = data.missing_accounts || [];
                existingCategories = data.existing_categories || [];
                existingAccounts = data.existing_accounts || [];
                existingTransactions = data.existing_transactions || [];

                nextWizardStep();
            })
            .catch(() => {
                hideLoader();
                alert("Erro ao comunicar com o servidor.");
                abortImport();
            });
        }

        function nextWizardStep() {
            if (missingCategories.length > 0) {
                document.getElementById('list-missing-categories').innerHTML = missingCategories.map(c => `<li>${escapeHtml(c)}</li>`).join('');
                setStep(2);
                return;
            }

            if (missingAccounts.length > 0) {
                document.getElementById('list-missing-accounts').innerHTML = missingAccounts.map(a => `<li>${escapeHtml(a)}</li>`).join('');
                setStep(3);
                return;
            }

            prepareDryRun();
            setStep(4);
        }

        function approveCategories() {
            willCreateCategories = true;
            skippedCategories = false;
            approvedMissingCategories = [...missingCategories];
            missingCategories = [];
            nextWizardStep();
        }

        function skipCategories() {
            willCreateCategories = false;
            skippedCategories = true;
            approvedMissingCategories = [];
            missingCategories = [];
            nextWizardStep();
        }

        function approveAccounts() {
            willCreateAccounts = true;
            skippedAccounts = false;
            approvedMissingAccounts = [...missingAccounts];
            missingAccounts = [];
            nextWizardStep();
        }

        function skipAccounts() {
            willCreateAccounts = false;
            skippedAccounts = true;
            approvedMissingAccounts = [];
            missingAccounts = [];
            nextWizardStep();
        }

        function findDuplicateInDB(t) {
            if (!t.account_id || String(t.account_id).startsWith('NEW:')) return null;
            const accId = Number(t.account_id);
            if (!accId) return null;
            return existingTransactions.find(ex =>
                ex.data === t.date &&
                Math.abs(ex.valor - t.value) < 0.005 &&
                ex.idconta === accId
            ) || null;
        }

        function buildCategoryOptionsHtml(selectedVal) {
            let html = `<option value="">-- Selecione --</option>`;
            if (willCreateCategories && approvedMissingCategories.length > 0) {
                html += `<optgroup label="Novas (serão criadas)">`;
                approvedMissingCategories.forEach(c => {
                    const val = 'NEW:' + c;
                    const sel = selectedVal === val ? 'selected' : '';
                    html += `<option value="${escapeHtml(val)}" ${sel}>[Nova] ${escapeHtml(c)}</option>`;
                });
                html += `</optgroup>`;
            }
            html += `<optgroup label="Categorias existentes">`;
            existingCategories.forEach(c => {
                const sel = String(selectedVal) === String(c.id) ? 'selected' : '';
                html += `<option value="${c.id}" ${sel}>${escapeHtml(c.path)}</option>`;
            });
            html += `</optgroup>`;
            return html;
        }

        function buildAccountOptionsHtml(selectedVal) {
            let html = `<option value="">-- Selecione --</option>`;
            if (willCreateAccounts && approvedMissingAccounts.length > 0) {
                html += `<optgroup label="Novas (serão criadas)">`;
                approvedMissingAccounts.forEach(a => {
                    const val = 'NEW:' + a;
                    const sel = selectedVal === val ? 'selected' : '';
                    html += `<option value="${escapeHtml(val)}" ${sel}>[Nova] ${escapeHtml(a)}</option>`;
                });
                html += `</optgroup>`;
            }
            html += `<optgroup label="Contas existentes">`;
            existingAccounts.forEach(a => {
                const sel = String(selectedVal) === String(a.id) ? 'selected' : '';
                const suffix = a.status === 0 ? ' (Inativa)' : '';
                html += `<option value="${a.id}" ${sel}>${escapeHtml(a.nome)}${suffix}</option>`;
            });
            html += `</optgroup>`;
            return html;
        }

        function prepareDryRun() {
            // Mapas rápidos por nome em minúsculas
            const catByName = {};
            existingCategories.forEach(c => { catByName[c.nome.trim().toLowerCase()] = String(c.id); });
            const accByName = {};
            existingAccounts.forEach(a => { accByName[a.nome.trim().toLowerCase()] = String(a.id); });

            // Popula select de conta geral
            const globalAccSelect = document.getElementById('global-account-select');
            globalAccSelect.innerHTML = buildAccountOptionsHtml('');

            // Inicializa category_id e account_id em cada transação
            parsedTransactions.forEach(t => {
                const catKey = (t.category || '').trim().toLowerCase();
                if (catKey && catByName[catKey]) {
                    t.category_id = catByName[catKey];
                } else if (willCreateCategories && t.category && approvedMissingCategories.includes(t.category)) {
                    t.category_id = 'NEW:' + t.category;
                } else {
                    t.category_id = '';
                }

                const accKey = (t.account || '').trim().toLowerCase();
                if (accKey && accByName[accKey]) {
                    t.account_id = accByName[accKey];
                } else if (willCreateAccounts && t.account && approvedMissingAccounts.includes(t.account)) {
                    t.account_id = 'NEW:' + t.account;
                } else {
                    t.account_id = '';
                }
                t.selected = true;
            });

            renderDryRunTable();
        }

        function renderDryRunTable() {
            const tbody = document.getElementById('dry-run-tbody');
            let html = '';

            parsedTransactions.forEach((t, idx) => {
                const dup = findDuplicateInDB(t);
                const missingCat = !t.category_id;
                const rowClass = dup
                    ? 'bg-amber-50/80 dark:bg-amber-500/10'
                    : (missingCat && t.selected ? 'bg-red-50/50 dark:bg-red-500/5' : 'hover:bg-slate-50/70 dark:hover:bg-white/5');

                const valColor = t.value >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-600 dark:text-red-400';

                let statusHtml = '';
                if (dup) {
                    statusHtml = `<span title="Já existe no banco: ${escapeHtml(dup.descricao)}" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-100 dark:bg-amber-500/20 text-amber-800 dark:text-amber-300 border border-amber-300 dark:border-amber-500/30 cursor-help">Duplicidade</span>`;
                } else if (missingCat) {
                    statusHtml = `<span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-red-100 dark:bg-red-500/20 text-red-700 dark:text-red-300">Sem categoria</span>`;
                } else {
                    statusHtml = `<span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-100 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300">Pronta</span>`;
                }

                const catBorder = (missingCat && t.selected) ? 'border-red-400 dark:border-red-500' : 'border-gray-300 dark:border-white/20';

                html += `
                    <tr id="dry-row-${idx}" class="${rowClass} transition-colors">
                        <td class="px-3 py-2.5 text-center">
                            <input type="checkbox" ${t.selected ? 'checked' : ''} onchange="onRowCheckChange(${idx}, this.checked)" class="w-4 h-4 rounded text-cyan-500 focus:ring-cyan-500 cursor-pointer">
                        </td>
                        <td class="px-3 py-2.5 whitespace-nowrap text-slate-700 dark:text-white/80 font-mono text-xs">${formatDateBR(t.date)}</td>
                        <td class="px-3 py-2.5 text-slate-800 dark:text-white font-medium max-w-[260px] truncate" title="${escapeHtml(t.description)}">${escapeHtml(t.description)}</td>
                        <td class="px-3 py-2.5 text-right whitespace-nowrap font-mono font-semibold ${valColor}">${formatBRL(t.value)}</td>
                        <td class="px-3 py-2.5">
                            <select onchange="onRowCategoryChange(${idx}, this.value)" class="w-full px-2.5 py-1.5 text-xs rounded-lg bg-white dark:bg-slate-800 border ${catBorder} text-slate-800 dark:text-white focus:outline-none focus:ring-2 focus:ring-cyan-500">
                                ${buildCategoryOptionsHtml(t.category_id)}
                            </select>
                        </td>
                        <td class="px-3 py-2.5">
                            <select onchange="onRowAccountChange(${idx}, this.value)" class="w-full px-2.5 py-1.5 text-xs rounded-lg bg-white dark:bg-slate-800 border border-gray-300 dark:border-white/20 text-slate-800 dark:text-white focus:outline-none focus:ring-2 focus:ring-cyan-500">
                                ${buildAccountOptionsHtml(t.account_id)}
                            </select>
                        </td>
                        <td class="px-3 py-2.5 whitespace-nowrap">${statusHtml}</td>
                    </tr>
                `;
            });

            tbody.innerHTML = html;
            updateDryRunSummary();
        }

        function onRowCheckChange(idx, checked) {
            parsedTransactions[idx].selected = checked;
            renderDryRunTable();
        }

        function onRowCategoryChange(idx, val) {
            parsedTransactions[idx].category_id = val;
            renderDryRunTable();
        }

        function onRowAccountChange(idx, val) {
            parsedTransactions[idx].account_id = val;
            renderDryRunTable();
        }

        function toggleAllRows(checked) {
            parsedTransactions.forEach(t => { t.selected = checked; });
            renderDryRunTable();
        }

        function applyGlobalAccount() {
            const val = document.getElementById('global-account-select').value;
            if (!val) {
                alert("Selecione uma conta geral primeiro.");
                return;
            }
            parsedTransactions.forEach(t => { t.account_id = val; });
            renderDryRunTable();
        }

        function uncheckDuplicates() {
            parsedTransactions.forEach(t => {
                if (findDuplicateInDB(t)) {
                    t.selected = false;
                }
            });
            renderDryRunTable();
        }

        function updateDryRunSummary() {
            let selectedCount = 0;
            let balance = 0;
            let missingCatCount = 0;
            let duplicateCount = 0;

            parsedTransactions.forEach(t => {
                const isDup = !!findDuplicateInDB(t);
                if (isDup && t.selected) duplicateCount++;
                if (t.selected) {
                    selectedCount++;
                    balance += t.value;
                    if (!t.category_id) missingCatCount++;
                }
            });

            document.getElementById('summary-selected').innerText = selectedCount;
            document.getElementById('summary-total').innerText = parsedTransactions.length;
            document.getElementById('btn-import-count').innerText = selectedCount;

            const balEl = document.getElementById('summary-balance');
            balEl.innerText = formatBRL(balance);
            balEl.className = 'text-xl font-bold ' + (balance >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-600 dark:text-red-400');

            const catEl = document.getElementById('summary-missing-cat');
            catEl.innerText = missingCatCount;
            catEl.className = 'text-xl font-bold ' + (missingCatCount > 0 ? 'text-red-600 dark:text-red-400' : 'text-emerald-600 dark:text-emerald-400');

            const dupEl = document.getElementById('summary-duplicates');
            dupEl.innerText = duplicateCount;
            dupEl.className = 'text-xl font-bold ' + (duplicateCount > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-slate-800 dark:text-white');

            const banner = document.getElementById('duplicate-alert-banner');
            if (duplicateCount > 0) {
                banner.classList.remove('hidden');
            } else {
                banner.classList.add('hidden');
            }

            const allChecked = parsedTransactions.length > 0 && selectedCount === parsedTransactions.length;
            document.getElementById('check-all-rows').checked = allChecked;
        }

        function executeImport() {
            const toImport = parsedTransactions.filter(t => t.selected);
            if (toImport.length === 0) {
                alert("Selecione pelo menos uma transação para importar.");
                return;
            }

            // Se o usuário pulou a criação automática de categorias, obriga selecionar categoria em todas as marcadas
            const missingCatsSelected = toImport.filter(t => !t.category_id);
            if (skippedCategories && missingCatsSelected.length > 0) {
                alert(`Existem ${missingCatsSelected.length} transação(ões) sem categoria selecionada. Selecione uma categoria para cada uma antes de importar.`);
                return;
            }

            // Prepara payload final resolvendo IDs vs nomes novos
            const payloadTransactions = toImport.map(t => {
                let category_id = null;
                let category = t.category;
                if (t.category_id && !String(t.category_id).startsWith('NEW:')) {
                    category_id = Number(t.category_id);
                } else if (t.category_id && String(t.category_id).startsWith('NEW:')) {
                    category = String(t.category_id).substring(4);
                }

                let account_id = null;
                let account = t.account;
                if (t.account_id && !String(t.account_id).startsWith('NEW:')) {
                    account_id = Number(t.account_id);
                } else if (t.account_id && String(t.account_id).startsWith('NEW:')) {
                    account = String(t.account_id).substring(4);
                }

                return {
                    date: t.date,
                    description: t.description,
                    value: t.value,
                    category: category,
                    category_id: category_id,
                    account: account,
                    account_id: account_id
                };
            });

            showLoader("Importando dados para o banco...");
            document.getElementById('btn-final-import').disabled = true;

            fetch('api_importacao.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'import',
                    transactions: payloadTransactions,
                    create_categories: willCreateCategories,
                    create_accounts: willCreateAccounts,
                    missing_categories: willCreateCategories ? approvedMissingCategories : [],
                    missing_accounts: willCreateAccounts ? approvedMissingAccounts : []
                })
            })
            .then(res => res.json())
            .then(data => {
                hideLoader();
                if (data.error) {
                    alert(data.error);
                    document.getElementById('btn-final-import').disabled = false;
                    return;
                }
                if (data.success) {
                    document.getElementById('success-count').innerText = data.inserted_count ?? payloadTransactions.length;
                    setStep(5);
                }
            })
            .catch(() => {
                hideLoader();
                alert("Erro ao importar dados.");
                document.getElementById('btn-final-import').disabled = false;
            });
        }
    </script>
</body>
</html>
