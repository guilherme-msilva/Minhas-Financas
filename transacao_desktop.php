<?php
// Layout Desktop-Native completamente novo para transacao.php
// Reutiliza o mesmo backend POST e variáveis de transacao.php.
$dt_mysqli = $mysqliFinancas;
$dt_mysqli->set_charset('utf8mb4');

$dt_contas = $dt_mysqli->query("SELECT id, nome, img FROM contas WHERE id_user = " . (int)$user_id . " AND status = 1 ORDER BY nome ASC")->fetch_all(MYSQLI_ASSOC);

$dt_cats_raw = $dt_mysqli->query("SELECT id, nome, id_pai, cor, icone FROM categorias WHERE id_user = " . (int)$user_id . " ORDER BY nome ASC")->fetch_all(MYSQLI_ASSOC);
$dt_cats_map = [];
foreach ($dt_cats_raw as $c) $dt_cats_map[$c['id']] = $c;
$dt_categorias = [];
foreach ($dt_cats_raw as $c) {
    $path = [];
    $curr = $c['id'];
    $icone = '';
    $cor = '';
    $g = 0;
    while ($curr && isset($dt_cats_map[$curr]) && $g < 20) {
        array_unshift($path, $dt_cats_map[$curr]['nome']);
        if ($icone === '' && !empty($dt_cats_map[$curr]['icone'])) $icone = $dt_cats_map[$curr]['icone'];
        if ($cor === '' && !empty($dt_cats_map[$curr]['cor'])) $cor = $dt_cats_map[$curr]['cor'];
        $curr = $dt_cats_map[$curr]['id_pai'];
        $g++;
    }
    $dt_categorias[] = [
        'id' => (int)$c['id'],
        'nome' => $c['nome'],
        'id_pai' => $c['id_pai'] ? (int)$c['id_pai'] : null,
        'cor' => $cor ?: '#64748b',
        'icone' => $icone,
        'path' => implode(' > ', $path)
    ];
}
usort($dt_categorias, fn($a, $b) => strcasecmp($a['path'], $b['path']));

$dt_is_rec = ($parcela_fim > 1 || $parcela_fim == -1);
$dt_valor_abs = $valor != 0 ? number_format(abs((float)$valor), 2, '.', '') : '';
$dt_dia_venc = !empty($dia_vencimento) ? (int)$dia_vencimento : (int)date('d', strtotime($data));
?>
<div class="max-w-5xl mx-auto px-6 py-6 relative z-10">
    <!-- Cabeçalho limpo -->
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-slate-800 dark:text-white tracking-tight">
                <?= $id > 0 ? 'Editar Transação' : 'Nova Transação' ?>
            </h1>
            <p class="text-sm text-slate-500 dark:text-white/55">
                Preencha rapidamente com o teclado. Pressione <kbd class="px-1.5 py-0.5 text-xs rounded bg-slate-200 dark:bg-white/10 font-mono">Ctrl+Enter</kbd> para salvar.
            </p>
        </div>
        <a href="transacoes.php" class="px-4 py-2 rounded-xl border border-gray-300 dark:border-white/20 text-sm font-medium text-slate-700 dark:text-white/80 hover:bg-slate-100 dark:hover:bg-white/10 transition-colors">
            ← Voltar
        </a>
    </div>

    <?php if (!empty($erro)): ?>
        <div class="mb-5 p-4 rounded-xl bg-red-500/15 border border-red-500/30 text-red-600 dark:text-red-300 text-sm font-medium">
            <?= htmlspecialchars($erro) ?>
        </div>
    <?php endif; ?>

    <form id="dt-transacao-form" method="POST" action="transacao.php<?= $id > 0 ? '?id=' . (int)$id : '' ?>" class="grid grid-cols-12 gap-6 items-start">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="tipo" id="dt-tipo" value="<?= htmlspecialchars($tipo) ?>">
        <input type="hidden" name="id_categoria" id="dt-id-categoria" value="<?= htmlspecialchars((string)$id_categoria) ?>">
        <input type="hidden" name="id_conta" id="dt-id-conta" value="<?= htmlspecialchars((string)$id_conta) ?>">
        <input type="hidden" name="id_conta_destino" id="dt-id-conta-destino" value="<?= htmlspecialchars((string)$id_conta_destino) ?>">
        <input type="hidden" name="id_grupo_recorrencia" value="<?= htmlspecialchars((string)($id_grupo_recorrencia ?? '')) ?>">

        <!-- COLUNA PRINCIPAL (ESQUERDA) -->
        <div class="col-span-7 bg-white/70 dark:bg-white/10 backdrop-blur-xl border border-gray-200 dark:border-white/20 rounded-3xl p-6 shadow-lg space-y-5">
            <!-- Tipo (Segmented Control) -->
            <div class="grid grid-cols-3 gap-2 p-1.5 bg-slate-100 dark:bg-slate-900/50 rounded-2xl">
                <button type="button" data-dt-tipo="despesa" onclick="dtSetTipo('despesa')" class="dt-tipo-btn py-2.5 rounded-xl text-sm font-bold transition-all">Despesa</button>
                <button type="button" data-dt-tipo="receita" onclick="dtSetTipo('receita')" class="dt-tipo-btn py-2.5 rounded-xl text-sm font-bold transition-all">Receita</button>
                <button type="button" data-dt-tipo="transferencia" onclick="dtSetTipo('transferencia')" class="dt-tipo-btn py-2.5 rounded-xl text-sm font-bold transition-all">Transferência</button>
            </div>

            <!-- Valor + Data -->
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-white/60 mb-1.5">Valor (R$)</label>
                    <input type="number" step="0.01" min="0.01" name="valor" id="dt-valor" required value="<?= htmlspecialchars($dt_valor_abs) ?>" placeholder="0,00"
                        class="w-full px-4 py-3 text-2xl font-bold font-mono rounded-2xl bg-white dark:bg-slate-800 border border-gray-300 dark:border-white/20 text-slate-800 dark:text-white focus:outline-none focus:ring-2 focus:ring-cyan-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-white/60 mb-1.5">Data</label>
                    <div class="flex items-center gap-1.5">
                        <input type="date" name="data" id="dt-data" required value="<?= htmlspecialchars($data) ?>"
                            class="flex-1 px-3 py-3.5 text-sm font-mono rounded-2xl bg-white dark:bg-slate-800 border border-gray-300 dark:border-white/20 text-slate-800 dark:text-white focus:outline-none focus:ring-2 focus:ring-cyan-500">
                        <button type="button" onclick="dtShiftDate(-1)" title="Ontem" class="px-2.5 py-3.5 text-xs font-bold rounded-xl bg-slate-200/80 dark:bg-white/10 hover:bg-cyan-500/20">-1d</button>
                        <button type="button" onclick="dtSetToday()" title="Hoje" class="px-2.5 py-3.5 text-xs font-bold rounded-xl bg-slate-200/80 dark:bg-white/10 hover:bg-cyan-500/20">Hoje</button>
                    </div>
                </div>
            </div>

            <!-- Descrição + Autocompletar -->
            <div class="relative">
                <label class="block text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-white/60 mb-1.5">Descrição</label>
                <input type="text" name="descricao" id="dt-descricao" required value="<?= htmlspecialchars($descricao) ?>" placeholder="Ex: Almoço - Restaurante..." autocomplete="off"
                    oninput="dtTriggerAc(this)"
                    class="w-full px-4 py-3 text-sm font-medium rounded-2xl bg-white dark:bg-slate-800 border border-gray-300 dark:border-white/20 text-slate-800 dark:text-white focus:outline-none focus:ring-2 focus:ring-cyan-500">
                <div id="dt-ac-box" class="hidden absolute left-0 right-0 mt-1.5 z-50 bg-white dark:bg-slate-800 border border-gray-200 dark:border-white/15 rounded-2xl shadow-2xl overflow-hidden"></div>
            </div>

            <!-- Categoria + Conta -->
            <div class="grid grid-cols-2 gap-4">
                <div id="dt-cat-wrapper">
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-white/60 mb-1.5">Categoria</label>
                    <button type="button" id="dt-cat-btn" onclick="dtOpenCatModal()"
                        class="w-full flex items-center gap-2 px-4 py-3 text-sm rounded-2xl bg-white dark:bg-slate-800 border border-gray-300 dark:border-white/20 text-left text-slate-800 dark:text-white hover:border-cyan-400 transition-colors">
                        <span class="text-slate-400">Selecionar categoria...</span>
                    </button>
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-white/60 mb-1.5" id="dt-conta-label">Conta</label>
                    <button type="button" id="dt-conta-btn" onclick="dtOpenAccModal('origem')"
                        class="w-full flex items-center gap-2 px-4 py-3 text-sm rounded-2xl bg-white dark:bg-slate-800 border border-gray-300 dark:border-white/20 text-left text-slate-800 dark:text-white hover:border-cyan-400 transition-colors">
                        <span class="text-slate-400">Selecionar conta...</span>
                    </button>
                </div>
            </div>

            <!-- Conta Destino (somente Transferência) -->
            <div id="dt-destino-wrapper" class="hidden">
                <label class="block text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-white/60 mb-1.5">Conta Destino</label>
                <button type="button" id="dt-conta-destino-btn" onclick="dtOpenAccModal('destino')"
                    class="w-full flex items-center gap-2 px-4 py-3 text-sm rounded-2xl bg-white dark:bg-slate-800 border border-gray-300 dark:border-white/20 text-left text-slate-800 dark:text-white hover:border-cyan-400 transition-colors">
                    <span class="text-slate-400">Selecionar conta destino...</span>
                </button>
            </div>

            <!-- Notas -->
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-white/60 mb-1.5">Notas (opcional)</label>
                <textarea name="notas" rows="2" placeholder="Observações adicionais..."
                    class="w-full px-4 py-2.5 text-sm rounded-2xl bg-white dark:bg-slate-800 border border-gray-300 dark:border-white/20 text-slate-800 dark:text-white focus:outline-none focus:ring-2 focus:ring-cyan-500"><?= htmlspecialchars($notas) ?></textarea>
            </div>
        </div>

        <!-- COLUNA LATERAL (DIREITA) -->
        <div class="col-span-5 space-y-5">
            <!-- Status e Recorrência -->
            <div class="bg-white/70 dark:bg-white/10 backdrop-blur-xl border border-gray-200 dark:border-white/20 rounded-3xl p-6 shadow-lg space-y-4">
                <label class="flex items-center justify-between cursor-pointer">
                    <div>
                        <span class="block text-sm font-semibold text-slate-800 dark:text-white">Consolidada</span>
                        <span class="block text-xs text-slate-500 dark:text-white/55">Já realizada / faturada</span>
                    </div>
                    <input type="checkbox" name="consolidada" value="1" <?= $consolidada ? 'checked' : '' ?> class="w-5 h-5 rounded text-emerald-500 focus:ring-emerald-500">
                </label>

                <hr class="border-gray-200 dark:border-white/10">

                <label class="flex items-center justify-between cursor-pointer">
                    <div>
                        <span class="block text-sm font-semibold text-slate-800 dark:text-white">Recorrente / Parcelada</span>
                        <span class="block text-xs text-slate-500 dark:text-white/55">Assinatura fixa ou compra parcelada</span>
                    </div>
                    <input type="checkbox" name="is_recorrente" id="dt-is-rec" value="1" <?= $dt_is_rec ? 'checked' : '' ?> onchange="dtToggleRec()" class="w-5 h-5 rounded text-cyan-500 focus:ring-cyan-500">
                </label>

                <div id="dt-rec-fields" class="<?= $dt_is_rec ? '' : 'hidden' ?> space-y-3 pt-2">
                    <label class="flex items-center gap-2 text-xs font-medium text-slate-700 dark:text-white/80 cursor-pointer">
                        <input type="checkbox" name="indefinidamente" id="dt-indef" value="1" <?= $parcela_fim == -1 ? 'checked' : '' ?> onchange="dtToggleIndef()" class="w-4 h-4 rounded text-cyan-500">
                        Assinatura / conta fixa (indeterminadamente)
                    </label>
                    <div class="grid grid-cols-3 gap-2">
                        <div>
                            <label class="block text-[11px] text-slate-500 dark:text-white/60 mb-1">Parcela atual</label>
                            <input type="number" name="parcela_recorrencia" min="1" value="<?= (int)$parcela_recorrencia ?>" class="w-full px-2.5 py-2 text-sm rounded-xl bg-white dark:bg-slate-800 border border-gray-300 dark:border-white/20">
                        </div>
                        <div id="dt-total-wrap">
                            <label class="block text-[11px] text-slate-500 dark:text-white/60 mb-1">Total</label>
                            <input type="number" name="parcela_fim" min="1" value="<?= $parcela_fim > 0 ? (int)$parcela_fim : 1 ?>" class="w-full px-2.5 py-2 text-sm rounded-xl bg-white dark:bg-slate-800 border border-gray-300 dark:border-white/20">
                        </div>
                        <div>
                            <label class="block text-[11px] text-slate-500 dark:text-white/60 mb-1">Dia venc.</label>
                            <input type="number" name="dia_vencimento" min="1" max="31" value="<?= $dt_dia_venc ?>" class="w-full px-2.5 py-2 text-sm rounded-xl bg-white dark:bg-slate-800 border border-gray-300 dark:border-white/20">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Painel de Ações -->
            <div class="bg-white/70 dark:bg-white/10 backdrop-blur-xl border border-gray-200 dark:border-white/20 rounded-3xl p-6 shadow-lg space-y-3">
                <button type="submit" class="w-full py-3.5 rounded-2xl bg-gradient-to-r from-cyan-500 to-blue-600 hover:from-cyan-400 hover:to-blue-500 text-white font-bold shadow-lg transition-all">
                    <?= $id > 0 ? 'Salvar Alterações' : 'Salvar Transação' ?>
                </button>
                <a href="transacoes.php" class="block w-full text-center py-2.5 rounded-2xl border border-gray-300 dark:border-white/20 text-sm font-medium text-slate-700 dark:text-white/80 hover:bg-slate-100 dark:hover:bg-white/10 transition-colors">
                    Cancelar
                </a>
                <?php if ($id > 0): ?>
                    <button type="submit" name="action" value="delete" onclick="return confirm('Excluir esta transação?')" class="w-full py-2.5 rounded-2xl bg-red-500/10 hover:bg-red-500/20 border border-red-500/30 text-red-600 dark:text-red-400 text-sm font-semibold transition-colors">
                        Excluir Transação
                    </button>
                <?php endif; ?>
            </div>
        </div>
    </form>
</div>

<!-- Modal Categoria (Desktop) -->
<div id="dt-cat-modal" class="hidden fixed inset-0 z-[220] flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
    <div class="w-full max-w-md bg-white dark:bg-slate-800 border border-gray-200 dark:border-white/10 rounded-2xl shadow-2xl overflow-hidden flex flex-col max-h-[80vh]">
        <div class="p-4 border-b border-gray-200 dark:border-white/10 flex items-center justify-between">
            <h3 class="font-bold text-slate-800 dark:text-white">Selecionar Categoria</h3>
            <button type="button" onclick="document.getElementById('dt-cat-modal').classList.add('hidden')" class="text-2xl text-slate-400 hover:text-white leading-none">&times;</button>
        </div>
        <div class="p-3 border-b border-gray-100 dark:border-white/5">
            <input type="text" id="dt-cat-search" oninput="dtRenderCatTree()" placeholder="Buscar categoria..." class="w-full px-3 py-2 text-sm rounded-xl bg-slate-50 dark:bg-slate-900/60 border border-gray-200 dark:border-white/10 text-slate-800 dark:text-white">
        </div>
        <div id="dt-cat-list" class="p-2 overflow-y-auto flex-1 space-y-0.5"></div>
    </div>
</div>

<!-- Modal Conta (Desktop) -->
<div id="dt-acc-modal" class="hidden fixed inset-0 z-[220] flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
    <div class="w-full max-w-sm bg-white dark:bg-slate-800 border border-gray-200 dark:border-white/10 rounded-2xl shadow-2xl overflow-hidden flex flex-col max-h-[75vh]">
        <div class="p-4 border-b border-gray-200 dark:border-white/10 flex items-center justify-between">
            <h3 class="font-bold text-slate-800 dark:text-white">Selecionar Conta</h3>
            <button type="button" onclick="document.getElementById('dt-acc-modal').classList.add('hidden')" class="text-2xl text-slate-400 hover:text-white leading-none">&times;</button>
        </div>
        <div id="dt-acc-list" class="p-2 overflow-y-auto flex-1 space-y-1"></div>
    </div>
</div>

<script>
const DT_CONTAS = <?= json_encode($dt_contas, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
const DT_CATS = <?= json_encode($dt_categorias, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
let dtAccTarget = 'origem';
let dtExpanded = new Set();
let dtAcTimer = null;

const dtEsc = s => String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
const dtCatBadge = c => c ? `<span style="background:${dtEsc(c.cor)}22;color:${dtEsc(c.cor)}" class="inline-flex items-center justify-center w-6 h-6 rounded-lg shrink-0">${c.icone ? `<i class="ph-fill ${dtEsc(c.icone)} text-sm"></i>` : '●'}</span>` : '';
const dtAccThumb = a => (a && a.img) ? `<img src="img/${dtEsc(a.img)}" class="w-5 h-5 rounded-full object-cover bg-white shrink-0">` : `<span class="inline-flex items-center justify-center w-5 h-5 rounded-full bg-slate-200 dark:bg-white/10 text-[10px]">🏦</span>`;

function dtSetTipo(tipo) {
    document.getElementById('dt-tipo').value = tipo;
    document.querySelectorAll('.dt-tipo-btn').forEach(btn => {
        const active = btn.dataset.dtTipo === tipo;
        btn.className = 'dt-tipo-btn py-2.5 rounded-xl text-sm font-bold transition-all ' + (active
            ? (tipo === 'despesa' ? 'bg-red-500 text-white shadow' : tipo === 'receita' ? 'bg-emerald-500 text-white shadow' : 'bg-cyan-500 text-white shadow')
            : 'text-slate-600 dark:text-white/70 hover:bg-white/60 dark:hover:bg-white/10');
    });
    const isTransf = tipo === 'transferencia';
    document.getElementById('dt-cat-wrapper').classList.toggle('hidden', isTransf);
    document.getElementById('dt-destino-wrapper').classList.toggle('hidden', !isTransf);
    document.getElementById('dt-conta-label').innerText = isTransf ? 'Conta Origem' : 'Conta';
}

function dtShiftDate(days) {
    const el = document.getElementById('dt-data');
    if (!el.value) return;
    const d = new Date(el.value + 'T12:00:00');
    d.setDate(d.getDate() + days);
    el.value = d.toISOString().slice(0, 10);
}
function dtSetToday() {
    document.getElementById('dt-data').value = new Date().toISOString().slice(0, 10);
}
function dtToggleRec() {
    document.getElementById('dt-rec-fields').classList.toggle('hidden', !document.getElementById('dt-is-rec').checked);
}
function dtToggleIndef() {
    document.getElementById('dt-total-wrap').classList.toggle('hidden', document.getElementById('dt-indef').checked);
}

function dtSyncButtons() {
    const catId = document.getElementById('dt-id-categoria').value;
    const cat = DT_CATS.find(c => String(c.id) === String(catId));
    document.getElementById('dt-cat-btn').innerHTML = cat ? `${dtCatBadge(cat)}<span class="truncate">${dtEsc(cat.path)}</span>` : '<span class="text-slate-400">Selecionar categoria...</span>';

    const accId = document.getElementById('dt-id-conta').value;
    const acc = DT_CONTAS.find(a => String(a.id) === String(accId));
    document.getElementById('dt-conta-btn').innerHTML = acc ? `${dtAccThumb(acc)}<span class="truncate">${dtEsc(acc.nome)}</span>` : '<span class="text-slate-400">Selecionar conta...</span>';

    const destId = document.getElementById('dt-id-conta-destino').value;
    const dest = DT_CONTAS.find(a => String(a.id) === String(destId));
    document.getElementById('dt-conta-destino-btn').innerHTML = dest ? `${dtAccThumb(dest)}<span class="truncate">${dtEsc(dest.nome)}</span>` : '<span class="text-slate-400">Selecionar conta destino...</span>';
}

function dtOpenCatModal() {
    document.getElementById('dt-cat-search').value = '';
    document.getElementById('dt-cat-modal').classList.remove('hidden');
    dtRenderCatTree();
    setTimeout(() => document.getElementById('dt-cat-search').focus(), 50);
}
function dtSelectCat(id) {
    document.getElementById('dt-id-categoria').value = id;
    dtSyncButtons();
    document.getElementById('dt-cat-modal').classList.add('hidden');
}
function dtToggleCat(id, ev) {
    ev.stopPropagation();
    dtExpanded.has(id) ? dtExpanded.delete(id) : dtExpanded.add(id);
    dtRenderCatTree();
}
function dtRenderCatTree() {
    const q = document.getElementById('dt-cat-search').value.trim().toLowerCase();
    const el = document.getElementById('dt-cat-list');
    if (q) {
        el.innerHTML = DT_CATS.filter(c => c.path.toLowerCase().includes(q)).map(c =>
            `<button type="button" onclick="dtSelectCat(${c.id})" class="w-full flex items-center gap-2 text-left px-3 py-2 rounded-lg text-sm hover:bg-cyan-500/10">${dtCatBadge(c)}<span class="truncate">${dtEsc(c.path)}</span></button>`
        ).join('') || '<p class="text-xs text-center text-slate-400 py-4">Nada encontrado.</p>';
        return;
    }
    const byP = {};
    DT_CATS.forEach(c => { const p = c.id_pai || 0; (byP[p] = byP[p] || []).push(c); });
    const draw = (p, d) => (byP[p] || []).map(c => {
        const kids = (byP[c.id] || []).length > 0;
        const exp = dtExpanded.has(c.id);
        const arrow = kids ? `<span onclick="dtToggleCat(${c.id},event)" class="inline-flex w-5 h-5 mr-1 items-center justify-center rounded hover:bg-slate-200 dark:hover:bg-white/10 text-xs">${exp?'▾':'▸'}</span>` : '<span class="inline-block w-5 mr-1"></span>';
        return `<button type="button" onclick="dtSelectCat(${c.id})" style="padding-left:${d*16+8}px" class="w-full flex items-center gap-2 text-left pr-3 py-2 rounded-lg text-sm hover:bg-cyan-500/10">${arrow}${dtCatBadge(c)}<span class="truncate">${dtEsc(c.nome)}</span></button>${kids && exp ? draw(c.id, d+1) : ''}`;
    }).join('');
    el.innerHTML = draw(0, 0);
}

function dtOpenAccModal(target) {
    dtAccTarget = target;
    document.getElementById('dt-acc-list').innerHTML = DT_CONTAS.map(a =>
        `<button type="button" onclick="dtSelectAcc(${a.id})" class="w-full flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-sm hover:bg-cyan-500/10">${dtAccThumb(a)}<span>${dtEsc(a.nome)}</span></button>`
    ).join('');
    document.getElementById('dt-acc-modal').classList.remove('hidden');
}
function dtSelectAcc(id) {
    document.getElementById(dtAccTarget === 'destino' ? 'dt-id-conta-destino' : 'dt-id-conta').value = id;
    dtSyncButtons();
    document.getElementById('dt-acc-modal').classList.add('hidden');
}

function dtTriggerAc(inputEl) {
    clearTimeout(dtAcTimer);
    const box = document.getElementById('dt-ac-box');
    const q = inputEl.value.trim();
    if (q.length < 3) return box.classList.add('hidden');
    dtAcTimer = setTimeout(async () => {
        try {
            const r = await fetch(`api_autocomplete.php?q=${encodeURIComponent(q)}`);
            const data = await r.json();
            const list = data.matches || [];
            if (!list.length) return box.classList.add('hidden');
            box.innerHTML = list.slice(0, 5).map(it =>
                `<button type="button" onclick='dtApplyAc(${JSON.stringify(it.descricao||"")},${JSON.stringify(it.idcategoria||"")},${JSON.stringify(it.idconta||"")})' class="w-full text-left px-4 py-2.5 hover:bg-cyan-500/10 border-b border-gray-100 dark:border-white/5 last:border-0 text-sm text-slate-800 dark:text-white">${dtEsc(it.descricao||'')}</button>`
            ).join('');
            box.classList.remove('hidden');
        } catch (e) { box.classList.add('hidden'); }
    }, 220);
}
function dtApplyAc(desc, catId, accId) {
    document.getElementById('dt-descricao').value = desc;
    if (catId) document.getElementById('dt-id-categoria').value = catId;
    if (accId) document.getElementById('dt-id-conta').value = accId;
    dtSyncButtons();
    document.getElementById('dt-ac-box').classList.add('hidden');
}

dtSetTipo(<?= json_encode($tipo) ?>);
dtToggleIndef();
dtSyncButtons();
if (window.innerWidth >= 1024 && !document.getElementById('dt-valor').value) {
    setTimeout(() => document.getElementById('dt-valor').focus(), 100);
}
</script>
