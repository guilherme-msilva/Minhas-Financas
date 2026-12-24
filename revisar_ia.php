<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
require_once 'conexao.php';
$mysqliFinancas->set_charset('utf8mb4');
$user_id = (int)$_SESSION['user_id'];

// Contas ativas com imagem
$stmt_c = $mysqliFinancas->prepare("SELECT id, nome, img FROM contas WHERE id_user = ? AND status = 1 ORDER BY nome ASC");
$stmt_c->bind_param("i", $user_id);
$stmt_c->execute();
$contas = $stmt_c->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt_c->close();

// Categorias com caminho completo, cor e ícone herdados
$stmt_cat = $mysqliFinancas->prepare("SELECT id, nome, id_pai, cor, icone FROM categorias WHERE id_user = ? ORDER BY nome ASC");
$stmt_cat->bind_param("i", $user_id);
$stmt_cat->execute();
$all_cats = $stmt_cat->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt_cat->close();

$cats_map = [];
foreach ($all_cats as $c) $cats_map[$c['id']] = $c;
$categorias = [];
foreach ($all_cats as $c) {
    $path = [];
    $curr = $c['id'];
    $icone = '';
    $cor = '';
    $g = 0;
    while ($curr && isset($cats_map[$curr]) && $g < 20) {
        array_unshift($path, $cats_map[$curr]['nome']);
        if ($icone === '' && !empty($cats_map[$curr]['icone'])) $icone = $cats_map[$curr]['icone'];
        if ($cor === '' && !empty($cats_map[$curr]['cor'])) $cor = $cats_map[$curr]['cor'];
        $curr = $cats_map[$curr]['id_pai'];
        $g++;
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

$page_title = "Revisão IA (Dry Run) - Minhas Finanças";
$extra_head = '<script src="https://unpkg.com/@phosphor-icons/web"></script>';
include 'header.php';
?>
    <?php include 'menu.php'; ?>

    <div class="max-w-[1600px] w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 relative z-10">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6">
            <div>
                <h1 class="text-3xl font-bold text-slate-800 dark:text-white tracking-wide">Revisão IA (Dry Run)</h1>
                <p class="text-sm text-slate-500 dark:text-white/60 mt-1">Cole os lançamentos brutos do Nubank para a IA limpar as descrições, sugerir categorias e detectar duplicidades (±3 dias).</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="userSettings.php" class="px-4 py-2 rounded-xl border border-gray-300 dark:border-white/20 text-slate-700 dark:text-white/80 text-sm font-medium hover:bg-slate-100 dark:hover:bg-white/10">Configurar Gemini</a>
                <button type="button" onclick="clearDrafts()" class="px-4 py-2 rounded-xl bg-red-500/10 border border-red-500/30 text-red-600 dark:text-red-400 text-sm font-semibold hover:bg-red-500/20">Limpar rascunhos</button>
                <button type="button" id="btn-commit" onclick="commitApproved()" class="px-6 py-2 rounded-xl bg-gradient-to-r from-cyan-500 to-blue-600 text-white text-sm font-bold shadow-lg hover:opacity-95">
                    Confirmar e Lançar (<span id="approved-count">0</span>)
                </button>
            </div>
        </div>

        <!-- Entrada para Análise IA -->
        <div class="bg-white/60 dark:bg-white/10 backdrop-blur-xl border border-gray-200 dark:border-white/20 rounded-2xl p-5 mb-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-2">
                <label class="block text-sm font-semibold text-slate-700 dark:text-white">Lançamentos do Nubank (CSV da fatura/conta, texto ou JSON do MCP)</label>
                <label class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl bg-white dark:bg-slate-800 border border-gray-300 dark:border-white/20 text-xs font-semibold text-slate-700 dark:text-white hover:bg-slate-50 dark:hover:bg-slate-700 cursor-pointer transition-colors shrink-0">
                    <svg class="w-4 h-4 text-cyan-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path></svg>
                    Carregar CSV Nubank
                    <input type="file" id="csv-file-input" accept=".csv,text/csv" class="hidden" onchange="loadCsvFile(this)">
                </label>
            </div>
            <textarea id="raw-input" rows="4" placeholder="Cole aqui os lançamentos do cartão (ou clique em 'Carregar CSV Nubank' acima)..." class="w-full rounded-xl bg-white/70 dark:bg-slate-900/50 border border-gray-300 dark:border-white/15 p-3 text-sm text-slate-800 dark:text-white focus:outline-none focus:ring-2 focus:ring-cyan-500"></textarea>
            <div class="mt-3 flex items-center justify-between gap-3">
                <span id="ia-feedback" class="text-sm font-medium"></span>
                <button type="button" id="btn-analyze" onclick="analyzeWithAI()" class="px-6 py-2.5 rounded-xl bg-gradient-to-r from-purple-500 to-cyan-500 hover:opacity-95 text-white text-sm font-bold shadow-lg shrink-0">
                    Analisar com Gemini
                </button>
            </div>
        </div>

        <!-- Tabela de Rascunhos -->
        <div class="bg-white/70 dark:bg-white/10 backdrop-blur-xl border border-gray-200 dark:border-white/20 rounded-2xl shadow-lg overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-100 dark:bg-slate-800/80 text-slate-700 dark:text-white/80 text-xs uppercase tracking-wider">
                        <tr>
                            <th class="px-3 py-3 text-center w-10">Ok</th>
                            <th class="px-3 py-3 w-44">Data da compra</th>
                            <th class="px-3 py-3 w-36 text-right">Valor</th>
                            <th class="px-3 py-3 min-w-[260px]">Descrição (IA / Original)</th>
                            <th class="px-3 py-3 min-w-[210px]">Categoria</th>
                            <th class="px-3 py-3 min-w-[170px]">Conta</th>
                            <th class="px-3 py-3 w-44">Status</th>
                            <th class="px-3 py-3 w-10"></th>
                        </tr>
                    </thead>
                    <tbody id="draft-tbody" class="divide-y divide-gray-200 dark:divide-white/10"></tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modal Categoria Hierárquica -->
    <div id="cat-modal" class="hidden fixed inset-0 z-[200] flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
        <div class="w-full max-w-md bg-white dark:bg-slate-800 border border-gray-200 dark:border-white/10 rounded-2xl shadow-2xl overflow-hidden flex flex-col max-h-[80vh]">
            <div class="p-4 border-b border-gray-200 dark:border-white/10 flex items-center justify-between">
                <h3 class="font-bold text-slate-800 dark:text-white">Selecionar Categoria</h3>
                <button type="button" onclick="closeCatModal()" class="text-slate-400 hover:text-white text-2xl leading-none">&times;</button>
            </div>
            <div class="p-3 border-b border-gray-100 dark:border-white/5">
                <input type="text" id="cat-search" oninput="renderCatTree()" placeholder="Buscar categoria..." class="w-full px-3 py-2 text-sm rounded-xl bg-slate-50 dark:bg-slate-900/60 border border-gray-200 dark:border-white/10 text-slate-800 dark:text-white">
            </div>
            <div id="cat-list" class="p-2 overflow-y-auto flex-1 space-y-0.5"></div>
        </div>
    </div>

    <!-- Modal Conta com Imagem -->
    <div id="acc-modal" class="hidden fixed inset-0 z-[200] flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
        <div class="w-full max-w-sm bg-white dark:bg-slate-800 border border-gray-200 dark:border-white/10 rounded-2xl shadow-2xl overflow-hidden flex flex-col max-h-[75vh]">
            <div class="p-4 border-b border-gray-200 dark:border-white/10 flex items-center justify-between">
                <h3 class="font-bold text-slate-800 dark:text-white">Selecionar Conta</h3>
                <button type="button" onclick="closeAccModal()" class="text-slate-400 hover:text-white text-2xl leading-none">&times;</button>
            </div>
            <div id="acc-list" class="p-2 overflow-y-auto flex-1 space-y-1"></div>
        </div>
    </div>

    <script>
        const CONTAS = <?= json_encode($contas, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
        const CATEGORIAS = <?= json_encode($categorias, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
        let drafts = [];
        let targetIdx = null;
        let expandedCats = new Set();

        const esc = s => String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
        const getCat = id => CATEGORIAS.find(c => String(c.id) === String(id)) || null;
        const getAcc = id => CONTAS.find(a => String(a.id) === String(id)) || null;

        function catBadge(cat) {
            if (!cat) return '';
            const iconHtml = cat.icone
                ? `<i class="ph-fill ${esc(cat.icone)} text-sm"></i>`
                : `<span class="w-2 h-2 rounded-full" style="background:${esc(cat.cor)}"></span>`;
            return `<span style="background:${esc(cat.cor)}22;color:${esc(cat.cor)}" class="inline-flex items-center justify-center w-6 h-6 rounded-lg shrink-0 mr-1.5">${iconHtml}</span>`;
        }
        function accThumb(acc) {
            if (acc && acc.img) {
                const src = acc.img.startsWith('img/') ? acc.img : 'img/' + acc.img;
                return `<img src="${esc(src)}" alt="" class="w-5 h-5 rounded-full object-cover shrink-0 bg-white">`;
            }
            return `<span class="inline-flex items-center justify-center w-5 h-5 rounded-full bg-slate-200 dark:bg-white/10 text-[10px] shrink-0">🏦</span>`;
        }
        function shiftDraftDate(i, deltaDays) {
            const cur = drafts[i].data_compra;
            if (!cur) return;
            const dt = new Date(cur + 'T12:00:00');
            dt.setDate(dt.getDate() + deltaDays);
            drafts[i].data_compra = dt.toISOString().slice(0, 10);
            saveDraftRow(i);
            renderDrafts();
        }

        // Autocompletar Descrição (via api_autocomplete.php)
        let acTimer = null;
        let acBox = null;
        function closeAutocomplete() { if (acBox) acBox.classList.add('hidden'); }
        function ensureAcBox() {
            if (!acBox) {
                acBox = document.createElement('div');
                acBox.id = 'ia-ac-dropdown';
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
                            <div class="font-medium text-slate-800 dark:text-white truncate">${esc(item.descricao || '')}</div>
                        </button>
                    `).join('');
                    box.classList.remove('hidden');
                } catch (e) { closeAutocomplete(); }
            }, 220);
        }
        function applyAutocomplete(rowIdx, desc, catId, accId) {
            drafts[rowIdx].descricao_sugerida = desc;
            if (catId) drafts[rowIdx].idcategoria_sugerida = catId;
            if (accId) drafts[rowIdx].idconta = accId;
            closeAutocomplete();
            saveDraftRow(rowIdx);
            renderDrafts();
        }
        function setFeedback(msg, isErr) {
            const el = document.getElementById('ia-feedback');
            el.className = 'text-sm font-medium ' + (isErr ? 'text-red-500' : 'text-emerald-500');
            el.innerText = msg;
        }

        async function loadDrafts() {
            const r = await fetch('api_ia_analisar.php', { method: 'POST', headers: {'Content-Type':'application/json'}, body: JSON.stringify({action:'list'}) });
            const d = await r.json();
            drafts = d.rows || [];
            renderDrafts();
        }

        async function saveDraftRow(i) {
            const row = drafts[i];
            await fetch('api_ia_analisar.php', {
                method: 'POST',
                headers: {'Content-Type':'application/json'},
                body: JSON.stringify({
                    action: 'update',
                    id: row.id,
                    data_compra: row.data_compra,
                    descricao_sugerida: row.descricao_sugerida,
                    valor: row.valor,
                    idcategoria_sugerida: row.idcategoria_sugerida,
                    idconta: row.idconta,
                    aprovada: row.aprovada ? 1 : 0
                })
            });
            updateCount();
        }

        function updateCount() {
            document.getElementById('approved-count').innerText = drafts.filter(d => Number(d.aprovada) === 1).length;
        }

        function renderDrafts() {
            const tbody = document.getElementById('draft-tbody');
            if (!drafts.length) {
                tbody.innerHTML = '<tr><td colspan="8" class="px-4 py-10 text-center text-slate-400">Nenhum rascunho pendente. Cole os lançamentos acima e clique em <strong>Analisar com Gemini</strong>.</td></tr>';
                updateCount();
                return;
            }
            tbody.innerHTML = drafts.map((r, i) => {
                const cat = getCat(r.idcategoria_sugerida);
                const acc = getAcc(r.idconta);
                const valNum = parseFloat(r.valor);
                const valCls = valNum >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-600 dark:text-red-400';
                const badge = r.status_duplicidade === 'exata'
                    ? `<span title="${esc(r.duplicidade_info)}" class="px-2 py-1 rounded-full text-xs font-semibold bg-red-500/15 text-red-600 dark:text-red-300">Duplicidade exata</span>`
                    : (r.status_duplicidade === 'provavel'
                        ? `<span title="${esc(r.duplicidade_info)}" class="px-2 py-1 rounded-full text-xs font-semibold bg-amber-500/15 text-amber-700 dark:text-amber-300">Possível (±3d)</span>`
                        : `<span class="px-2 py-1 rounded-full text-xs font-semibold bg-emerald-500/15 text-emerald-700 dark:text-emerald-300">Nova</span>`);
                const rowBg = r.status_duplicidade !== 'ok' ? 'bg-amber-50/40 dark:bg-amber-500/5' : '';
                const parc = Number(r.parcela_total) > 1 ? `<span class="ml-1 text-[10px] px-1.5 py-0.5 rounded bg-cyan-500/15 text-cyan-600 dark:text-cyan-300">${r.parcela_atual}/${r.parcela_total}</span>` : '';

                return `<tr class="${rowBg}">
                    <td class="px-3 py-2 text-center">
                        <input type="checkbox" ${Number(r.aprovada) === 1 ? 'checked' : ''} onchange="drafts[${i}].aprovada=this.checked?1:0; saveDraftRow(${i});" class="w-4 h-4 rounded text-cyan-500">
                    </td>
                    <td class="px-2 py-2 whitespace-nowrap">
                        <div class="flex items-center gap-1">
                            <button type="button" onclick="shiftDraftDate(${i}, -1)" title="Voltar 1 dia" class="px-1.5 py-1 text-xs font-bold rounded bg-slate-200 dark:bg-white/10 hover:bg-cyan-500/20">-1</button>
                            <input type="date" value="${esc(r.data_compra)}" onchange="drafts[${i}].data_compra=this.value; saveDraftRow(${i});" class="px-1.5 py-1 text-xs rounded-lg bg-white dark:bg-slate-800 border border-gray-300 dark:border-white/20 text-slate-800 dark:text-white font-mono">
                            <button type="button" onclick="shiftDraftDate(${i}, 1)" title="Avançar 1 dia" class="px-1.5 py-1 text-xs font-bold rounded bg-slate-200 dark:bg-white/10 hover:bg-cyan-500/20">+1</button>
                        </div>
                    </td>
                    <td class="px-2 py-2">
                        <div class="flex items-center gap-1">
                            <input type="number" step="0.01" value="${esc(r.valor)}" onchange="drafts[${i}].valor=this.value; saveDraftRow(${i}); renderDrafts();" class="w-full px-2 py-1 text-xs rounded-lg bg-white dark:bg-slate-800 border border-gray-300 dark:border-white/20 text-right font-mono font-semibold ${valCls}">
                            <button type="button" onclick="drafts[${i}].valor=(-parseFloat(drafts[${i}].valor||0)).toFixed(2); saveDraftRow(${i}); renderDrafts();" class="px-1.5 py-1 text-xs font-bold rounded bg-slate-200 dark:bg-white/10">±</button>
                        </div>
                    </td>
                    <td class="px-2 py-2">
                        <input type="text" data-ac-row="${i}" value="${esc(r.descricao_sugerida)}" oninput="drafts[${i}].descricao_sugerida=this.value; triggerAutocomplete(this, ${i});" onchange="drafts[${i}].descricao_sugerida=this.value; saveDraftRow(${i});" class="w-full px-2 py-1 text-xs rounded-lg bg-white dark:bg-slate-800 border border-gray-300 dark:border-white/20 text-slate-800 dark:text-white font-medium">
                        <div class="text-[11px] text-slate-400 truncate mt-0.5">${esc(r.descricao_original)}${parc}</div>
                    </td>
                    <td class="px-2 py-2">
                        <button type="button" onclick="openCatModal(${i})" class="w-full inline-flex items-center px-2 py-1.5 text-xs rounded-lg bg-white dark:bg-slate-800 border border-gray-300 dark:border-white/20 text-left truncate max-w-[220px]">
                            ${cat ? `${catBadge(cat)}<span class="truncate">${esc(cat.path)}</span>` : '<span class="text-slate-400">-- Categoria --</span>'}
                        </button>
                    </td>
                    <td class="px-2 py-2">
                        <button type="button" onclick="openAccModal(${i})" class="w-full inline-flex items-center gap-2 px-2 py-1.5 text-xs rounded-lg bg-white dark:bg-slate-800 border border-gray-300 dark:border-white/20 text-left truncate max-w-[180px]">
                            ${acc ? `${accThumb(acc)}<span class="truncate">${esc(acc.nome)}</span>` : '<span class="text-slate-400">-- Conta --</span>'}
                        </button>
                    </td>
                    <td class="px-3 py-2 whitespace-nowrap">${badge}</td>
                    <td class="px-2 py-2 text-center">
                        <button type="button" onclick="deleteDraft(${r.id})" class="text-red-500 hover:text-red-700 font-bold text-lg">&times;</button>
                    </td>
                </tr>`;
            }).join('');
            updateCount();
        }

        function openCatModal(i) { targetIdx = i; document.getElementById('cat-search').value = ''; document.getElementById('cat-modal').classList.remove('hidden'); renderCatTree(); }
        function closeCatModal() { document.getElementById('cat-modal').classList.add('hidden'); }
        function selectCat(id) { drafts[targetIdx].idcategoria_sugerida = id || null; saveDraftRow(targetIdx); renderDrafts(); closeCatModal(); }
        function toggleCat(id, ev) { ev.stopPropagation(); expandedCats.has(id) ? expandedCats.delete(id) : expandedCats.add(id); renderCatTree(); }
        function renderCatTree() {
            const q = document.getElementById('cat-search').value.trim().toLowerCase();
            const el = document.getElementById('cat-list');
            if (q) {
                el.innerHTML = CATEGORIAS.filter(c => c.path.toLowerCase().includes(q)).map(c =>
                    `<button type="button" onclick="selectCat(${c.id})" class="w-full flex items-center text-left px-3 py-2 rounded-lg text-sm hover:bg-cyan-500/10">${catBadge(c)}<span class="truncate">${esc(c.path)}</span></button>`
                ).join('') || '<p class="text-xs text-center text-slate-400 py-4">Nada encontrado.</p>';
                return;
            }
            const byP = {};
            CATEGORIAS.forEach(c => { const p = c.id_pai || 0; (byP[p] = byP[p] || []).push(c); });
            const draw = (p, d) => (byP[p] || []).map(c => {
                const kids = (byP[c.id] || []).length > 0;
                const exp = expandedCats.has(c.id);
                const arrow = kids ? `<span onclick="toggleCat(${c.id},event)" class="inline-flex w-5 h-5 mr-1 items-center justify-center rounded hover:bg-slate-200 dark:hover:bg-white/10 text-xs">${exp?'▾':'▸'}</span>` : '<span class="inline-block w-5 mr-1"></span>';
                return `<button type="button" onclick="selectCat(${c.id})" style="padding-left:${d*16+8}px" class="w-full flex items-center text-left pr-3 py-2 rounded-lg text-sm hover:bg-cyan-500/10">${arrow}${catBadge(c)}<span class="truncate">${esc(c.nome)}</span></button>${kids && exp ? draw(c.id, d+1) : ''}`;
            }).join('');
            el.innerHTML = draw(0, 0);
        }

        function openAccModal(i) {
            targetIdx = i;
            document.getElementById('acc-list').innerHTML = CONTAS.map(a =>
                `<button type="button" onclick="selectAcc(${a.id})" class="w-full flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-sm hover:bg-cyan-500/10">${accThumb(a)}<span>${esc(a.nome)}</span></button>`
            ).join('');
            document.getElementById('acc-modal').classList.remove('hidden');
        }
        function closeAccModal() { document.getElementById('acc-modal').classList.add('hidden'); }
        function selectAcc(id) { drafts[targetIdx].idconta = id; saveDraftRow(targetIdx); renderDrafts(); closeAccModal(); }

        function loadCsvFile(input) {
            const file = input.files && input.files[0];
            if (!file) return;
            const reader = new FileReader();
            reader.onload = function(e) {
                const buf = e.target.result;
                let text = '';
                try {
                    text = new TextDecoder('utf-8', { fatal: true }).decode(buf);
                } catch (err) {
                    text = new TextDecoder('windows-1252').decode(buf);
                }
                text = text.replace(/^\uFEFF/, '').trim();
                document.getElementById('raw-input').value = text;
                const lines = text.split(/\r?\n/).filter(l => l.trim() !== '').length;
                setFeedback(`Arquivo "${file.name}" carregado (${Math.max(0, lines - 1)} lançamentos). Clique em "Analisar com Gemini".`, false);
            };
            reader.readAsArrayBuffer(file);
        }

        async function analyzeWithAI() {
            const raw = document.getElementById('raw-input').value.trim();
            if (!raw) return setFeedback('Cole os lançamentos antes de analisar.', true);
            const btn = document.getElementById('btn-analyze');
            btn.disabled = true;
            setFeedback('Analisando com Gemini...', false);
            try {
                const r = await fetch('api_ia_analisar.php', { method: 'POST', headers: {'Content-Type':'application/json'}, body: JSON.stringify({action:'analyze', raw_text: raw}) });
                const d = await r.json();
                if (d.error) setFeedback(d.error, true);
                else {
                    setFeedback(`${d.created} transação(ões) analisada(s) e salva(s) para revisão!`, false);
                    document.getElementById('raw-input').value = '';
                    loadDrafts();
                }
            } catch (e) { setFeedback('Erro de comunicação com o servidor.', true); }
            btn.disabled = false;
        }

        async function deleteDraft(id) {
            await fetch('api_ia_analisar.php', { method: 'POST', headers: {'Content-Type':'application/json'}, body: JSON.stringify({action:'delete', id}) });
            loadDrafts();
        }
        async function clearDrafts() {
            if (!confirm('Remover todos os rascunhos pendentes?')) return;
            await fetch('api_ia_analisar.php', { method: 'POST', headers: {'Content-Type':'application/json'}, body: JSON.stringify({action:'delete', id: 0}) });
            loadDrafts();
        }
        async function commitApproved() {
            const btn = document.getElementById('btn-commit');
            btn.disabled = true;
            const r = await fetch('api_ia_analisar.php', { method: 'POST', headers: {'Content-Type':'application/json'}, body: JSON.stringify({action:'commit'}) });
            const d = await r.json();
            btn.disabled = false;
            if (d.error) return setFeedback(d.error, true);
            setFeedback(`${d.inserted_count} lançamento(s) importado(s) com sucesso!`, false);
            loadDrafts();
        }

        loadDrafts();
    </script>
</body>
</html>
