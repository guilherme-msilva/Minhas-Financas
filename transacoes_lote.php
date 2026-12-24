<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
require_once 'conexao.php';
$mysqliFinancas->set_charset('utf8mb4');
$user_id = (int)$_SESSION['user_id'];

// Buscar contas ativas com imagem
$stmt_c = $mysqliFinancas->prepare("SELECT id, nome, img FROM contas WHERE id_user = ? AND status = 1 ORDER BY nome ASC");
$stmt_c->bind_param("i", $user_id);
$stmt_c->execute();
$contas = $stmt_c->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt_c->close();

// Buscar categorias com caminho completo, id_pai, cor e icone herdados
$stmt_cat = $mysqliFinancas->prepare("SELECT id, nome, id_pai, cor, icone FROM categorias WHERE id_user = ? ORDER BY nome ASC");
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
    $icone = '';
    $cor = '';
    $guard = 0;
    while ($curr && isset($cats_map[$curr]) && $guard < 20) {
        array_unshift($path, $cats_map[$curr]['nome']);
        if ($icone === '' && !empty($cats_map[$curr]['icone'])) $icone = $cats_map[$curr]['icone'];
        if ($cor === '' && !empty($cats_map[$curr]['cor'])) $cor = $cats_map[$curr]['cor'];
        $curr = $cats_map[$curr]['id_pai'];
        $guard++;
    }
    $categorias[] = [
        'id' => (int)$c['id'],
        'nome' => $c['nome'],
        'id_pai' => $c['id_pai'] ? (int)$c['id_pai'] : null,
        'cor' => $cor ?: '#64748b',
        'icone' => $icone,
        'path' => implode(' > ', $path)
    ];
}
usort($categorias, fn($a, $b) => strcasecmp($a['path'], $b['path']));

$page_title = "Lançamento em Lote - Minhas Finanças";
$extra_head = '<script src="https://unpkg.com/@phosphor-icons/web"></script>';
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
                <button type="button" id="bulk-account-btn" onclick="openAccPicker('bulk')" class="inline-flex items-center gap-2 px-3 py-1.5 text-sm rounded-lg bg-white dark:bg-slate-800 border border-gray-300 dark:border-white/20 text-slate-800 dark:text-white max-w-[220px] truncate text-left">
                    Selecione...
                </button>
                <input type="hidden" id="bulk-account" value="">
                <button type="button" onclick="applyBulk('account_id', 'bulk-account', true)" class="px-3 py-1.5 text-xs font-semibold rounded-lg bg-cyan-500/15 hover:bg-cyan-500/25 text-cyan-700 dark:text-cyan-300 border border-cyan-500/30">Aplicar selecionadas</button>
                <button type="button" onclick="applyBulk('account_id', 'bulk-account', false)" class="px-3 py-1.5 text-xs font-semibold rounded-lg bg-slate-500/10 hover:bg-slate-500/20 text-slate-700 dark:text-white/80 border border-gray-300 dark:border-white/20">Aplicar todas</button>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-white/60">Categoria:</span>
                <button type="button" id="bulk-category-btn" onclick="openCatPicker('bulk')" class="px-3 py-1.5 text-sm rounded-lg bg-white dark:bg-slate-800 border border-gray-300 dark:border-white/20 text-slate-800 dark:text-white max-w-[260px] truncate text-left">
                    Selecione...
                </button>
                <input type="hidden" id="bulk-category" value="">
                <button type="button" onclick="applyBulk('category_id', 'bulk-category', true)" class="px-3 py-1.5 text-xs font-semibold rounded-lg bg-cyan-500/15 hover:bg-cyan-500/25 text-cyan-700 dark:text-cyan-300 border border-cyan-500/30">Aplicar selecionadas</button>
                <button type="button" onclick="applyBulk('category_id', 'bulk-category', false)" class="px-3 py-1.5 text-xs font-semibold rounded-lg bg-slate-500/10 hover:bg-slate-500/20 text-slate-700 dark:text-white/80 border border-gray-300 dark:border-white/20">Aplicar todas</button>
                <button type="button" onclick="invertSelectedSigns()" class="px-3 py-1.5 text-xs font-semibold rounded-lg bg-amber-500/15 hover:bg-amber-500/25 text-amber-700 dark:text-amber-300 border border-amber-500/30" title="Inverter positivo/negativo nas linhas selecionadas">± Inverter sinal</button>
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

    <!-- Modal Seletor Hierárquico de Categorias -->
    <div id="cat-picker-modal" class="hidden fixed inset-0 z-[200] flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
        <div class="w-full max-w-md bg-white dark:bg-slate-800 border border-gray-200 dark:border-white/10 rounded-2xl shadow-2xl overflow-hidden flex flex-col max-h-[80vh]">
            <div class="p-4 border-b border-gray-200 dark:border-white/10 flex items-center justify-between">
                <h3 class="font-bold text-slate-800 dark:text-white">Selecionar Categoria</h3>
                <button type="button" onclick="closeCatPicker()" class="text-slate-400 hover:text-slate-600 dark:hover:text-white text-2xl leading-none">&times;</button>
            </div>
            <div class="p-3 border-b border-gray-100 dark:border-white/5">
                <input type="text" id="cat-picker-search" oninput="renderCatTree()" placeholder="Buscar categoria..." class="w-full px-3 py-2 text-sm rounded-xl bg-slate-50 dark:bg-slate-900/60 border border-gray-200 dark:border-white/10 text-slate-800 dark:text-white focus:outline-none focus:ring-2 focus:ring-cyan-500">
            </div>
            <div id="cat-picker-list" class="p-2 overflow-y-auto flex-1 space-y-0.5"></div>
        </div>
    </div>

    <!-- Modal Seletor de Contas com Imagem -->
    <div id="acc-picker-modal" class="hidden fixed inset-0 z-[200] flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
        <div class="w-full max-w-sm bg-white dark:bg-slate-800 border border-gray-200 dark:border-white/10 rounded-2xl shadow-2xl overflow-hidden flex flex-col max-h-[75vh]">
            <div class="p-4 border-b border-gray-200 dark:border-white/10 flex items-center justify-between">
                <h3 class="font-bold text-slate-800 dark:text-white">Selecionar Conta</h3>
                <button type="button" onclick="closeAccPicker()" class="text-slate-400 hover:text-slate-600 dark:hover:text-white text-2xl leading-none">&times;</button>
            </div>
            <div id="acc-picker-list" class="p-2 overflow-y-auto flex-1 space-y-1"></div>
        </div>
    </div>

    <script>
        const CONTAS = <?= json_encode($contas, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
        const CATEGORIAS = <?= json_encode($categorias, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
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

        function invertRowSign(idx) {
            const v = parseFloat(rows[idx].value);
            if (!isNaN(v) && v !== 0) {
                rows[idx].value = (-v).toFixed(2);
                render();
            }
        }

        function invertSelectedSigns() {
            let count = 0;
            rows.forEach(r => {
                if (r.selected) {
                    const v = parseFloat(r.value);
                    if (!isNaN(v) && v !== 0) {
                        r.value = (-v).toFixed(2);
                        count++;
                    }
                }
            });
            if (count === 0) alert('Marque ao menos uma linha com valor para inverter o sinal.');
            render();
        }

        // Seletor Hierárquico de Categorias
        let catPickerTarget = null;
        let expandedCatIds = new Set();

        function getCategoryLabel(id) {
            if (!id) return '-- Categoria --';
            const found = CATEGORIAS.find(c => String(c.id) === String(id));
            return found ? found.path : '-- Categoria --';
        }

        function openCatPicker(target) {
            catPickerTarget = target;
            document.getElementById('cat-picker-search').value = '';
            document.getElementById('cat-picker-modal').classList.remove('hidden');
            renderCatTree();
            document.getElementById('cat-picker-search').focus();
        }

        function closeCatPicker() {
            document.getElementById('cat-picker-modal').classList.add('hidden');
            catPickerTarget = null;
        }

        function renderCatBadge(cat) {
            if (!cat) return '';
            const color = cat.cor || '#64748b';
            const iconHtml = cat.icone
                ? `<i class="ph-fill ${escapeHtml(cat.icone)} text-sm"></i>`
                : `<span class="w-2 h-2 rounded-full" style="background:${escapeHtml(color)}"></span>`;
            return `<span style="background:${escapeHtml(color)}22; color:${escapeHtml(color)}" class="inline-flex items-center justify-center w-6 h-6 rounded-lg shrink-0 mr-1.5">${iconHtml}</span>`;
        }

        function getCategoryObj(id) {
            if (!id) return null;
            return CATEGORIAS.find(c => String(c.id) === String(id)) || null;
        }

        function getAccountObj(id) {
            if (!id) return null;
            return CONTAS.find(c => String(c.id) === String(id)) || null;
        }

        function renderAccThumb(acc) {
            if (acc && acc.img) {
                const src = acc.img.startsWith('img/') ? acc.img : 'img/' + acc.img;
                return `<img src="${escapeHtml(src)}" alt="" class="w-5 h-5 rounded-full object-cover shrink-0 bg-white">`;
            }
            return `<span class="inline-flex items-center justify-center w-5 h-5 rounded-full bg-slate-200 dark:bg-white/10 text-[10px] shrink-0">🏦</span>`;
        }

        // Autocompletar Descrição (via api_autocomplete.php)
        let acTimer = null;
        let acBox = null;
        function closeAutocomplete() {
            if (acBox) acBox.classList.add('hidden');
        }
        function ensureAcBox() {
            if (!acBox) {
                acBox = document.createElement('div');
                acBox.id = 'lote-ac-dropdown';
                acBox.className = 'hidden fixed z-[250] bg-white dark:bg-slate-800 border border-gray-200 dark:border-white/15 rounded-xl shadow-2xl overflow-hidden text-sm max-w-[360px] w-full';
                document.body.appendChild(acBox);
                document.addEventListener('click', e => {
                    if (!acBox.contains(e.target) && !e.target.dataset.acRow) closeAutocomplete();
                });
            }
            return acBox;
        }
        function triggerAutocomplete(inputEl, rowIdx) {
            clearTimeout(acTimer);
            const q = inputEl.value.trim();
            if (q.length < 3) return closeAutocomplete();
            acTimer = setTimeout(async () => {
                try {
                    const r = await fetch(`api_autocomplete.php?q=${encodeURIComponent(q)}`);
                    const data = await r.json();
                    const list = data.matches || [];
                    if (!Array.isArray(list) || !list.length) return closeAutocomplete();
                    const box = ensureAcBox();
                    const rect = inputEl.getBoundingClientRect();
                    box.style.top = (rect.bottom + 4) + 'px';
                    box.style.left = Math.max(8, Math.min(rect.left, window.innerWidth - 368)) + 'px';
                    box.innerHTML = list.slice(0, 5).map(item => `
                        <button type="button" class="w-full text-left px-3 py-2 hover:bg-cyan-500/10 border-b border-gray-100 dark:border-white/5 last:border-0 transition-colors"
                            onclick='applyAutocomplete(${rowIdx}, ${JSON.stringify(item.descricao || "")}, ${JSON.stringify(item.idcategoria || "")}, ${JSON.stringify(item.idconta || "")})'>
                            <div class="font-medium text-slate-800 dark:text-white truncate">${escapeHtml(item.descricao || '')}</div>
                        </button>
                    `).join('');
                    box.classList.remove('hidden');
                } catch (e) { closeAutocomplete(); }
            }, 220);
        }
        function applyAutocomplete(rowIdx, desc, catId, accId) {
            rows[rowIdx].description = desc;
            if (catId) rows[rowIdx].category_id = String(catId);
            if (accId) rows[rowIdx].account_id = String(accId);
            closeAutocomplete();
            render();
        }

        let accPickerTarget = null;
        function openAccPicker(target) {
            accPickerTarget = target;
            const list = document.getElementById('acc-picker-list');
            list.innerHTML = `<button type="button" onclick="selectAcc('')" class="w-full text-left px-3 py-2 rounded-lg text-xs text-slate-400 hover:bg-slate-100 dark:hover:bg-white/5 mb-1">Limpar conta</button>` +
                CONTAS.map(a => `
                    <button type="button" onclick="selectAcc(${a.id})" class="w-full flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-sm hover:bg-cyan-500/10 text-slate-800 dark:text-white transition-colors">
                        ${renderAccThumb(a)}
                        <span class="truncate font-medium">${escapeHtml(a.nome)}</span>
                    </button>
                `).join('');
            document.getElementById('acc-picker-modal').classList.remove('hidden');
        }

        function closeAccPicker() {
            document.getElementById('acc-picker-modal').classList.add('hidden');
            accPickerTarget = null;
        }

        function selectAcc(id) {
            if (accPickerTarget === 'bulk') {
                document.getElementById('bulk-account').value = id;
                const acc = getAccountObj(id);
                document.getElementById('bulk-account-btn').innerHTML = acc ? `${renderAccThumb(acc)}<span class="truncate">${escapeHtml(acc.nome)}</span>` : 'Selecione...';
            } else if (typeof accPickerTarget === 'number') {
                rows[accPickerTarget].account_id = id ? String(id) : '';
                render();
            }
            closeAccPicker();
        }

        function selectCat(id) {
            if (catPickerTarget === 'bulk') {
                document.getElementById('bulk-category').value = id;
                const cat = getCategoryObj(id);
                document.getElementById('bulk-category-btn').innerHTML = cat ? `<span class="inline-flex items-center">${renderCatBadge(cat)}<span class="truncate">${escapeHtml(cat.path)}</span></span>` : 'Selecione...';
            } else if (typeof catPickerTarget === 'number') {
                rows[catPickerTarget].category_id = id ? String(id) : '';
                render();
            }
            closeCatPicker();
        }

        function toggleCatExpand(id, ev) {
            ev.stopPropagation();
            if (expandedCatIds.has(id)) expandedCatIds.delete(id);
            else expandedCatIds.add(id);
            renderCatTree();
        }

        function renderCatTree() {
            const q = document.getElementById('cat-picker-search').value.trim().toLowerCase();
            const container = document.getElementById('cat-picker-list');
            if (q) {
                const filtered = CATEGORIAS.filter(c => c.path.toLowerCase().includes(q));
                container.innerHTML = filtered.length ? filtered.map(c =>
                    `<button type="button" onclick="selectCat(${c.id})" class="w-full text-left px-3 py-2 rounded-lg text-sm hover:bg-cyan-500/10 text-slate-800 dark:text-white transition-colors">${escapeHtml(c.path)}</button>`
                ).join('') : '<p class="text-sm text-slate-400 text-center py-4">Nenhuma categoria encontrada.</p>';
                return;
            }
            const byParent = {};
            CATEGORIAS.forEach(c => {
                const pid = c.id_pai || 0;
                if (!byParent[pid]) byParent[pid] = [];
                byParent[pid].push(c);
            });
            function renderLevel(pid, depth) {
                const items = byParent[pid] || [];
                return items.map(c => {
                    const hasKids = (byParent[c.id] || []).length > 0;
                    const isExp = expandedCatIds.has(c.id);
                    const pad = depth * 16;
                    const arrow = hasKids
                        ? `<span onclick="toggleCatExpand(${c.id}, event)" class="inline-flex items-center justify-center w-5 h-5 mr-1 rounded hover:bg-slate-200 dark:hover:bg-white/10 text-xs">${isExp ? '▾' : '▸'}</span>`
                        : `<span class="inline-block w-5 mr-1"></span>`;
                    const kidsHtml = (hasKids && isExp) ? renderLevel(c.id, depth + 1) : '';
                    return `<div>
                        <button type="button" onclick="selectCat(${c.id})" style="padding-left:${pad + 8}px" class="w-full flex items-center text-left pr-3 py-2 rounded-lg text-sm hover:bg-cyan-500/10 text-slate-800 dark:text-white transition-colors">
                            ${arrow}${renderCatBadge(c)}<span class="truncate">${escapeHtml(c.nome)}</span>
                        </button>
                        ${kidsHtml}
                    </div>`;
                }).join('');
            }
            container.innerHTML = `<button type="button" onclick="selectCat('')" class="w-full text-left px-3 py-1.5 rounded-lg text-xs text-slate-400 hover:bg-slate-100 dark:hover:bg-white/5 mb-1">Limpar categoria</button>` + renderLevel(0, 0);
        }

        function render() {
            const tbody = document.getElementById('grid-body');
            let html = '';
            rows.forEach((r, i) => {
                const contaOpts = '<option value="">-- Conta --</option>' + CONTAS.map(c =>
                    `<option value="${c.id}" ${String(r.account_id) === String(c.id) ? 'selected' : ''}>${escapeHtml(c.nome)}</option>`).join('');
                const valNum = parseFloat(r.value);
                const valColor = !isNaN(valNum) && valNum > 0
                    ? 'text-emerald-600 dark:text-emerald-400'
                    : (!isNaN(valNum) && valNum < 0 ? 'text-red-600 dark:text-red-400' : 'text-slate-800 dark:text-white');

                html += `
                <tr class="hover:bg-slate-50/70 dark:hover:bg-white/5">
                    <td class="px-3 py-2 text-center">
                        <input type="checkbox" ${r.selected ? 'checked' : ''} onchange="rows[${i}].selected=this.checked" class="w-4 h-4 rounded text-cyan-500">
                    </td>
                    <td class="px-2 py-2">
                        <input type="date" value="${escapeHtml(r.date)}" onchange="rows[${i}].date=this.value" class="w-full px-2 py-1.5 text-xs rounded-lg bg-white dark:bg-slate-800 border border-gray-300 dark:border-white/20 text-slate-800 dark:text-white">
                    </td>
                    <td class="px-2 py-2">
                        <div class="flex items-center gap-1">
                            <input type="number" step="0.01" value="${escapeHtml(r.value)}" onchange="rows[${i}].value=this.value; render();" placeholder="0.00" class="w-full px-2 py-1.5 text-xs rounded-lg bg-white dark:bg-slate-800 border border-gray-300 dark:border-white/20 text-right font-mono font-semibold ${valColor}">
                            <button type="button" onclick="invertRowSign(${i})" title="Inverter receita/despesa (±)" class="shrink-0 px-2 py-1.5 text-xs font-bold rounded-lg bg-slate-200/80 dark:bg-white/10 hover:bg-amber-500/20 text-slate-700 dark:text-white/80 transition-colors">±</button>
                        </div>
                    </td>
                    <td class="px-2 py-2">
                        <input type="text" data-ac-row="${i}" value="${escapeHtml(r.description)}" oninput="rows[${i}].description=this.value; triggerAutocomplete(this, ${i});" onchange="rows[${i}].description=this.value" placeholder="Descrição..." class="w-full px-2 py-1.5 text-xs rounded-lg bg-white dark:bg-slate-800 border border-gray-300 dark:border-white/20 text-slate-800 dark:text-white">
                    </td>
                    <td class="px-2 py-2">
                        <button type="button" onclick="openAccPicker(${i})" class="w-full inline-flex items-center gap-2 px-2 py-1.5 text-xs rounded-lg bg-white dark:bg-slate-800 border border-gray-300 dark:border-white/20 text-left text-slate-800 dark:text-white truncate max-w-[190px]">
                            ${getAccountObj(r.account_id) ? `${renderAccThumb(getAccountObj(r.account_id))}<span class="truncate">${escapeHtml(getAccountObj(r.account_id).nome)}</span>` : '<span class="text-slate-400">-- Conta --</span>'}
                        </button>
                    </td>
                    <td class="px-2 py-2">
                        <button type="button" onclick="openCatPicker(${i})" class="w-full inline-flex items-center px-2 py-1.5 text-xs rounded-lg bg-white dark:bg-slate-800 border border-gray-300 dark:border-white/20 text-left text-slate-800 dark:text-white truncate max-w-[240px]" title="${escapeHtml(getCategoryLabel(r.category_id))}">
                            ${getCategoryObj(r.category_id) ? `${renderCatBadge(getCategoryObj(r.category_id))}<span class="truncate">${escapeHtml(getCategoryLabel(r.category_id))}</span>` : '<span class="text-slate-400">-- Categoria --</span>'}
                        </button>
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
