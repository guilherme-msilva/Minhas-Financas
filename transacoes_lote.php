<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
require_once 'conexao.php';
$user_id = (int)$_SESSION['user_id'];

// Buscar contas ativas
$stmt_c = $mysqliFinancas->prepare("SELECT id, nome FROM contas WHERE id_user = ? AND status = 1 ORDER BY nome ASC");
$stmt_c->bind_param("i", $user_id);
$stmt_c->execute();
$contas = $stmt_c->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt_c->close();

// Buscar categorias com caminho completo
$stmt_cat = $mysqliFinancas->prepare("SELECT id, nome, id_pai FROM categorias WHERE id_user = ? ORDER BY nome ASC");
$stmt_cat->bind_param("i", $user_id);
$stmt_cat->execute();
$all_cats = $stmt_cat->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt_cat->close();

$cats_map = [];
foreach ($all_cats as $c) {
    $cats_map[$c['id']] = $c;
}
$categorias = [];
foreach ($all_cats as $c) {
    $path = [];
    $curr = $c['id'];
    $guard = 0;
    while ($curr && isset($cats_map[$curr]) && $guard < 20) {
        array_unshift($path, $cats_map[$curr]['nome']);
        $curr = $cats_map[$curr]['id_pai'];
        $guard++;
    }
    $categorias[] = [
        'id' => (int)$c['id'],
        'nome' => $c['nome'],
        'path' => implode(' > ', $path)
    ];
}
usort($categorias, fn($a, $b) => strcasecmp($a['path'], $b['path']));

$page_title = "Lançamento em Lote - Minhas Finanças";
include 'header.php';
?>
    <?php include 'menu.php'; ?>

    <div class="max-w-[1600px] w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 relative z-10">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6">
            <div>
                <h1 class="text-3xl font-bold text-slate-800 dark:text-white tracking-wide">Lançamento em Lote</h1>
                <p class="text-sm text-slate-500 dark:text-white/60 mt-1">
                    Copie e cole diretamente do Excel, Google Sheets ou tabelas HTML na ordem:
                    <span class="font-mono text-cyan-600 dark:text-cyan-400 font-semibold">Data | Valor | Descrição | Conta | Categoria</span>
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="transacoes.php" class="px-4 py-2 rounded-xl border border-gray-300 dark:border-white/20 text-slate-700 dark:text-white/80 hover:bg-slate-100 dark:hover:bg-white/10 text-sm font-medium transition-colors">
                    Voltar para Transações
                </a>
                <button type="button" onclick="addEmptyRow()" class="px-4 py-2 rounded-xl bg-white dark:bg-white/10 border border-gray-300 dark:border-white/20 text-slate-800 dark:text-white hover:bg-slate-50 dark:hover:bg-white/20 text-sm font-semibold transition-colors">
                    + Adicionar Linha
                </button>
                <button type="button" onclick="clearAllRows()" class="px-4 py-2 rounded-xl bg-red-500/10 border border-red-500/30 text-red-600 dark:text-red-400 hover:bg-red-500/20 text-sm font-semibold transition-colors">
                    Limpar
                </button>
                <button type="button" id="btn-save-batch" onclick="saveBatch()" class="px-6 py-2 rounded-xl bg-gradient-to-r from-cyan-500 to-blue-600 hover:from-cyan-400 hover:to-blue-500 text-white text-sm font-bold shadow-lg transition-all">
                    Salvar Todas (<span id="row-count">0</span>)
                </button>
            </div>
        </div>

        <!-- Barra de Aplicação em Lote -->
        <div class="bg-white/60 dark:bg-white/10 backdrop-blur-xl border border-gray-200 dark:border-white/20 rounded-2xl p-4 mb-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-white/60">Conta:</span>
                <select id="bulk-account" class="px-3 py-1.5 text-sm rounded-lg bg-white dark:bg-slate-800 border border-gray-300 dark:border-white/20 text-slate-800 dark:text-white">
                    <option value="">Selecione...</option>
                    <?php foreach ($contas as $c): ?>
                        <option value="<?= (int)$c['id'] ?>"><?= htmlspecialchars($c['nome']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="button" onclick="applyBulk('account_id', 'bulk-account', true)" class="px-3 py-1.5 text-xs font-semibold rounded-lg bg-cyan-500/15 hover:bg-cyan-500/25 text-cyan-700 dark:text-cyan-300 border border-cyan-500/30">Aplicar selecionadas</button>
                <button type="button" onclick="applyBulk('account_id', 'bulk-account', false)" class="px-3 py-1.5 text-xs font-semibold rounded-lg bg-slate-500/10 hover:bg-slate-500/20 text-slate-700 dark:text-white/80 border border-gray-300 dark:border-white/20">Aplicar todas</button>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-white/60">Categoria:</span>
                <select id="bulk-category" class="px-3 py-1.5 text-sm rounded-lg bg-white dark:bg-slate-800 border border-gray-300 dark:border-white/20 text-slate-800 dark:text-white max-w-[260px]">
                    <option value="">Selecione...</option>
                    <?php foreach ($categorias as $cat): ?>
                        <option value="<?= (int)$cat['id'] ?>"><?= htmlspecialchars($cat['path']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="button" onclick="applyBulk('category_id', 'bulk-category', true)" class="px-3 py-1.5 text-xs font-semibold rounded-lg bg-cyan-500/15 hover:bg-cyan-500/25 text-cyan-700 dark:text-cyan-300 border border-cyan-500/30">Aplicar selecionadas</button>
                <button type="button" onclick="applyBulk('category_id', 'bulk-category', false)" class="px-3 py-1.5 text-xs font-semibold rounded-lg bg-slate-500/10 hover:bg-slate-500/20 text-slate-700 dark:text-white/80 border border-gray-300 dark:border-white/20">Aplicar todas</button>
            </div>
        </div>

        <!-- Área de Feedback -->
        <div id="batch-feedback" class="hidden mb-4 p-4 rounded-xl text-sm font-medium"></div>

        <!-- Tabela estilo Planilha -->
        <div id="paste-zone" class="bg-white/70 dark:bg-white/10 backdrop-blur-xl border border-gray-200 dark:border-white/20 rounded-2xl shadow-lg overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-100 dark:bg-slate-800/80 text-slate-700 dark:text-white/80 text-xs uppercase tracking-wider">
                        <tr>
                            <th class="px-3 py-3 text-center w-10">
                                <input type="checkbox" id="check-all" onchange="toggleAll(this.checked)" class="w-4 h-4 rounded text-cyan-500">
                            </th>
                            <th class="px-3 py-3 w-36">Data</th>
                            <th class="px-3 py-3 w-36">Valor</th>
                            <th class="px-3 py-3 min-w-[240px]">Descrição</th>
                            <th class="px-3 py-3 min-w-[180px]">Conta</th>
                            <th class="px-3 py-3 min-w-[220px]">Categoria</th>
                            <th class="px-3 py-3 w-12 text-center">#</th>
                        </tr>
                    </thead>
                    <tbody id="grid-body" class="divide-y divide-gray-200 dark:divide-white/10"></tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        const CONTAS = <?= json_encode($contas, JSON_UNESCAPED_UNICODE) ?>;
        const CATEGORIAS = <?= json_encode($categorias, JSON_UNESCAPED_UNICODE) ?>;
        let rows = [];

        function escapeHtml(s) {
            return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
        }

        function parseDateAny(str) {
            if (!str) return '';
            str = String(str).trim();
            if (/^\d{4}-\d{2}-\d{2}/.test(str)) return str.substring(0, 10);
            const m = str.match(/^(\d{1,2})\/(\d{1,2})\/(\d{2,4})/);
            if (m) {
                const y = m[3].length === 2 ? '20' + m[3] : m[3];
                return `${y}-${m[2].padStart(2,'0')}-${m[1].padStart(2,'0')}`;
            }
            return '';
        }

        function parseValueAny(str) {
            if (str === null || str === undefined || str === '') return '';
            const s = String(str).trim();
            const neg = s.includes('-') || (s.startsWith('(') && s.endsWith(')'));
            let clean = s.replace(/[^\d.,]/g, '');
            if (clean.includes('.') && clean.includes(',')) {
                clean = clean.indexOf('.') < clean.indexOf(',')
                    ? clean.replace(/\./g, '').replace(',', '.')
                    : clean.replace(/,/g, '');
            } else if (clean.includes(',')) {
                clean = clean.replace(',', '.');
            }
            const num = parseFloat(clean);
            if (isNaN(num)) return '';
            return (neg ? -Math.abs(num) : num).toFixed(2);
        }

        function matchAccountId(name) {
            if (!name) return '';
            const key = name.trim().toLowerCase();
            const found = CONTAS.find(c => c.nome.trim().toLowerCase() === key);
            return found ? String(found.id) : '';
        }

        function matchCategoryId(name) {
            if (!name) return '';
            const key = name.trim().toLowerCase();
            const found = CATEGORIAS.find(c => c.nome.trim().toLowerCase() === key || c.path.trim().toLowerCase() === key);
            return found ? String(found.id) : '';
        }

        function createEmptyRow() {
            return { selected: false, date: '', value: '', description: '', account_id: '', category_id: '' };
        }

        function addEmptyRow() {
            rows.push(createEmptyRow());
            render();
        }

        function clearAllRows() {
            rows = [createEmptyRow()];
            render();
        }

        function removeRow(idx) {
            rows.splice(idx, 1);
            if (rows.length === 0) rows.push(createEmptyRow());
            render();
        }

        function toggleAll(checked) {
            rows.forEach(r => r.selected = checked);
            render();
        }

        function applyBulk(field, selectId, onlySelected) {
            const val = document.getElementById(selectId).value;
            if (!val) return alert('Selecione um valor antes de aplicar.');
            let count = 0;
            rows.forEach(r => {
                if (!onlySelected || r.selected) {
                    r[field] = val;
                    count++;
                }
            });
            if (onlySelected && count === 0) alert('Marque ao menos uma linha para aplicar.');
            render();
        }

        function showFeedback(msg, isError) {
            const el = document.getElementById('batch-feedback');
            el.className = 'mb-4 p-4 rounded-xl text-sm font-medium ' + (isError
                ? 'bg-red-500/15 border border-red-500/30 text-red-700 dark:text-red-300'
                : 'bg-emerald-500/15 border border-emerald-500/30 text-emerald-700 dark:text-emerald-300');
            el.innerText = msg;
            el.classList.remove('hidden');
        }

        function render() {
            const tbody = document.getElementById('grid-body');
            let html = '';
            rows.forEach((r, i) => {
                const contaOpts = '<option value="">-- Conta --</option>' + CONTAS.map(c =>
                    `<option value="${c.id}" ${String(r.account_id) === String(c.id) ? 'selected' : ''}>${escapeHtml(c.nome)}</option>`).join('');
                const catOpts = '<option value="">-- Categoria --</option>' + CATEGORIAS.map(c =>
                    `<option value="${c.id}" ${String(r.category_id) === String(c.id) ? 'selected' : ''}>${escapeHtml(c.path)}</option>`).join('');

                html += `
                <tr class="hover:bg-slate-50/70 dark:hover:bg-white/5">
                    <td class="px-3 py-2 text-center">
                        <input type="checkbox" ${r.selected ? 'checked' : ''} onchange="rows[${i}].selected=this.checked" class="w-4 h-4 rounded text-cyan-500">
                    </td>
                    <td class="px-2 py-2">
                        <input type="date" value="${escapeHtml(r.date)}" onchange="rows[${i}].date=this.value" class="w-full px-2 py-1.5 text-xs rounded-lg bg-white dark:bg-slate-800 border border-gray-300 dark:border-white/20 text-slate-800 dark:text-white">
                    </td>
                    <td class="px-2 py-2">
                        <input type="number" step="0.01" value="${escapeHtml(r.value)}" onchange="rows[${i}].value=this.value" placeholder="0.00" class="w-full px-2 py-1.5 text-xs rounded-lg bg-white dark:bg-slate-800 border border-gray-300 dark:border-white/20 text-slate-800 dark:text-white text-right font-mono">
                    </td>
                    <td class="px-2 py-2">
                        <input type="text" value="${escapeHtml(r.description)}" onchange="rows[${i}].description=this.value" placeholder="Descrição..." class="w-full px-2 py-1.5 text-xs rounded-lg bg-white dark:bg-slate-800 border border-gray-300 dark:border-white/20 text-slate-800 dark:text-white">
                    </td>
                    <td class="px-2 py-2">
                        <select onchange="rows[${i}].account_id=this.value" class="w-full px-2 py-1.5 text-xs rounded-lg bg-white dark:bg-slate-800 border border-gray-300 dark:border-white/20 text-slate-800 dark:text-white">${contaOpts}</select>
                    </td>
                    <td class="px-2 py-2">
                        <select onchange="rows[${i}].category_id=this.value" class="w-full px-2 py-1.5 text-xs rounded-lg bg-white dark:bg-slate-800 border border-gray-300 dark:border-white/20 text-slate-800 dark:text-white">${catOpts}</select>
                    </td>
                    <td class="px-2 py-2 text-center">
                        <button type="button" onclick="removeRow(${i})" class="text-red-500 hover:text-red-700 font-bold text-lg leading-none" title="Remover">&times;</button>
                    </td>
                </tr>`;
            });
            tbody.innerHTML = html;
            document.getElementById('row-count').innerText = rows.length;
        }

        // Suporte a Colar (Excel / Google Sheets / HTML Table)
        document.addEventListener('paste', function(e) {
            const clipboard = e.clipboardData || window.clipboardData;
            if (!clipboard) return;
            const text = clipboard.getData('text/plain');
            if (!text || (!text.includes('\t') && !text.includes('\n'))) return;

            e.preventDefault();
            const lines = text.split(/\r?\n/).filter(l => l.trim() !== '');
            const newRows = [];
            lines.forEach(line => {
                const cols = line.split('\t');
                if (cols.length < 2) return;
                // Ordem: Data | Valor | Descrição | Conta | Categoria
                newRows.push({
                    selected: false,
                    date: parseDateAny(cols[0]),
                    value: parseValueAny(cols[1]),
                    description: (cols[2] ?? '').trim(),
                    account_id: matchAccountId(cols[3] ?? ''),
                    category_id: matchCategoryId(cols[4] ?? '')
                });
            });

            if (newRows.length > 0) {
                // Remove linhas totalmente vazias antes de anexar
                rows = rows.filter(r => r.date || r.value || r.description);
                rows.push(...newRows);
                render();
                showFeedback(`${newRows.length} linha(s) colada(s) com sucesso! Revise os dados antes de salvar.`, false);
            }
        });

        function saveBatch() {
            const payload = rows.filter(r => r.date || r.value || r.description);
            if (payload.length === 0) return showFeedback('Preencha ou cole ao menos uma transação.', true);

            const btn = document.getElementById('btn-save-batch');
            btn.disabled = true;

            fetch('api_transacoes_lote.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ rows: payload })
            })
            .then(r => r.json())
            .then(data => {
                btn.disabled = false;
                if (data.error) return showFeedback(data.error, true);
                showFeedback(`${data.inserted_count} transação(ões) salva(s) com sucesso!`, false);
                rows = [createEmptyRow()];
                render();
            })
            .catch(() => {
                btn.disabled = false;
                showFeedback('Erro ao comunicar com o servidor.', true);
            });
        }

        // Inicializa com 3 linhas vazias
        rows = [createEmptyRow(), createEmptyRow(), createEmptyRow()];
        render();
    </script>
</body>
</html>
