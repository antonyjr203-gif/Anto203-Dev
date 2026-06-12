/* ZT Deviation System – app.js */

// ── Dynamic material rows ─────────────────────────────────────
function addMaterialRow(tbodyId) {
    const tbody = document.getElementById(tbodyId);
    const rows  = tbody.querySelectorAll('tr');
    const n     = rows.length + 1;
    const tr    = document.createElement('tr');
    const fields = ['curr_mpn','curr_desc','curr_ref','qty_assy','req_qty',
                    'req_mpn','req_desc','req_ref','avail_qty','short_qty','aff_boards','what_dev'];
    let html = `<td class="text-center">${n}</td>`;
    fields.forEach(f => {
        html += `<td><input type="text" class="form-control form-control-sm" name="${f}[]" placeholder="-"></td>`;
    });
    html += `<td><button type="button" class="btn btn-sm btn-outline-danger" onclick="removeRow(this)"><i class="bi bi-trash"></i></button></td>`;
    tr.innerHTML = html;
    tbody.appendChild(tr);
}

function addMethodRow(tbodyId) {
    const tbody = document.getElementById(tbodyId);
    const n     = tbody.querySelectorAll('tr').length + 1;
    const tr    = document.createElement('tr');
    tr.innerHTML = `
        <td class="text-center">${n}</td>
        <td><textarea class="form-control form-control-sm" name="m_current[]" rows="2"></textarea></td>
        <td><textarea class="form-control form-control-sm" name="m_requested[]" rows="2"></textarea></td>
        <td><textarea class="form-control form-control-sm" name="m_reason[]" rows="2"></textarea></td>
        <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="removeRow(this)"><i class="bi bi-trash"></i></button></td>`;
    tbody.appendChild(tr);
}

function addCftRow(tbodyId) {
    const tbody = document.getElementById(tbodyId);
    const n     = tbody.querySelectorAll('tr').length + 1;
    const tr    = document.createElement('tr');
    tr.innerHTML = `
        <td class="text-center">${n}</td>
        <td><textarea class="form-control form-control-sm" name="cft_action[]" rows="2"></textarea></td>
        <td><input type="text" class="form-control form-control-sm" name="cft_resp[]"></td>
        <td><input type="date" class="form-control form-control-sm" name="cft_date[]"></td>
        <td><input type="text" class="form-control form-control-sm" name="cft_status[]"></td>
        <td><input type="text" class="form-control form-control-sm" name="cft_verified[]"></td>
        <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="removeRow(this)"><i class="bi bi-trash"></i></button></td>`;
    tbody.appendChild(tr);
}

function removeRow(btn) {
    btn.closest('tr').remove();
    // Re-number
    const tbody = btn.closest('tbody');
    tbody.querySelectorAll('tr').forEach((tr, i) => {
        const first = tr.querySelector('td:first-child');
        if (first) first.textContent = i + 1;
    });
}

// ── Show/hide category tables ─────────────────────────────────
function onCategoryChange() {
    const cat = document.getElementById('deviation_category');
    if (!cat) return;
    const matBlock = document.getElementById('material_block');
    const methBlock = document.getElementById('method_block');
    const v = cat.value;
    if (matBlock)  matBlock.style.display = (v === 'MATERIAL') ? 'block' : 'none';
    if (methBlock) methBlock.style.display = (v && v !== 'MATERIAL') ? 'block' : 'none';
}

// ── Sidebar toggle (mobile) ───────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
    const tog = document.getElementById('sidebarToggle');
    const sb  = document.getElementById('sidebar');
    if (tog && sb) {
        tog.addEventListener('click', () => sb.classList.toggle('open'));
    }

    // category change
    const cat = document.getElementById('deviation_category');
    if (cat) { cat.addEventListener('change', onCategoryChange); onCategoryChange(); }

    // Auto-dismiss alerts
    document.querySelectorAll('.alert-auto').forEach(el => {
        setTimeout(() => { el.classList.remove('show'); }, 4000);
    });

    // Confirm delete
    document.querySelectorAll('[data-confirm]').forEach(el => {
        el.addEventListener('click', e => {
            if (!confirm(el.dataset.confirm)) e.preventDefault();
        });
    });
});

// ── Form validation helpers ───────────────────────────────────
function confirmSubmit(msg) {
    return confirm(msg || 'Are you sure you want to submit?');
}

// ── Print DV ─────────────────────────────────────────────────
function printDV() { window.print(); }
