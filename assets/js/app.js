(function () {
  const stateEl = document.getElementById('app-state');
  const state = stateEl ? JSON.parse(stateEl.textContent || '{}') : (window.APP_STATE || {});

  function filterTable() {
    const q = ((document.getElementById('globalSearch')?.value || document.getElementById('searchInput')?.value || '')).toLowerCase();
    const topSearch = document.getElementById('globalSearch');
    const toolbarSearch = document.getElementById('searchInput');
    if (topSearch && toolbarSearch && topSearch !== toolbarSearch) toolbarSearch.value = topSearch.value;
    if (topSearch && toolbarSearch && topSearch !== toolbarSearch && document.activeElement !== toolbarSearch) topSearch.value = toolbarSearch.value;
    const s = document.getElementById('statusFilter')?.value || 'all';
    document.querySelectorAll('#clientTable .client-card').forEach((r) => {
      const mq = !q || ['name', 'domain', 'email'].some((k) => (r.dataset[k] || '').includes(q));
      const ms = s === 'all' || r.dataset.status === s;
      r.style.display = mq && ms ? '' : 'none';
    });
  }

  function fitCanvas(canvas) {
    const ratio = window.devicePixelRatio || 1;
    const rect = canvas.getBoundingClientRect();
    canvas.width = Math.max(1, Math.floor(rect.width * ratio));
    canvas.height = Math.max(1, Math.floor(rect.height * ratio));
    const ctx = canvas.getContext('2d');
    ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
    return ctx;
  }

  function drawNoData(ctx, w, h) {
    ctx.fillStyle = '#94a3b8';
    ctx.font = '600 14px Arial';
    ctx.textAlign = 'center';
    ctx.fillText('No chart data available', w / 2, h / 2);
  }

  function drawExpiryChart(canvas, labels, values) {
    const ctx = fitCanvas(canvas);
    const w = canvas.getBoundingClientRect().width;
    const h = canvas.getBoundingClientRect().height;
    ctx.clearRect(0, 0, w, h);
    const max = Math.max(0, ...values);
    if (!values.length || max <= 0) {
      drawNoData(ctx, w, h);
      return;
    }
    const padL = 42, padR = 16, padT = 20, padB = 42;
    const chartW = w - padL - padR;
    const chartH = h - padT - padB;
    const gridLines = 4;
    ctx.strokeStyle = 'rgba(148,163,184,.18)';
    ctx.fillStyle = '#94a3b8';
    ctx.lineWidth = 1;
    ctx.font = '12px Arial';
    for (let i = 0; i <= gridLines; i++) {
      const y = padT + (chartH / gridLines) * i;
      ctx.beginPath();
      ctx.moveTo(padL, y);
      ctx.lineTo(w - padR, y);
      ctx.stroke();
      ctx.textAlign = 'right';
      ctx.fillText(String(Math.round(max - (max / gridLines) * i)), padL - 8, y + 4);
    }
    const stepX = values.length > 1 ? chartW / (values.length - 1) : 0;
    const points = values.map((v, i) => ({
      x: padL + stepX * i,
      y: padT + chartH - (v / max) * chartH,
      label: labels[i] || '',
    }));
    if (points.length === 1) points[0].x = padL + chartW / 2;
    ctx.beginPath();
    points.forEach((p, i) => (i === 0 ? ctx.moveTo(p.x, p.y) : ctx.lineTo(p.x, p.y)));
    ctx.strokeStyle = '#6366f1';
    ctx.lineWidth = 3;
    ctx.stroke();
    const fill = ctx.createLinearGradient(0, padT, 0, padT + chartH);
    fill.addColorStop(0, 'rgba(99,102,241,.34)');
    fill.addColorStop(1, 'rgba(99,102,241,0)');
    ctx.lineTo(points[points.length - 1].x, padT + chartH);
    ctx.lineTo(points[0].x, padT + chartH);
    ctx.closePath();
    ctx.fillStyle = fill;
    ctx.fill();
    points.forEach((p) => {
      ctx.beginPath();
      ctx.arc(p.x, p.y, 4.5, 0, Math.PI * 2);
      ctx.fillStyle = '#14b8a6';
      ctx.fill();
      ctx.strokeStyle = '#fff';
      ctx.lineWidth = 2;
      ctx.stroke();
      ctx.fillStyle = '#cbd5e1';
      ctx.textAlign = 'center';
      ctx.fillText(p.label, p.x, h - 18);
    });
  }

  function drawStatusChart(canvas, labels, values) {
    const ctx = fitCanvas(canvas);
    const w = canvas.getBoundingClientRect().width;
    const h = canvas.getBoundingClientRect().height;
    ctx.clearRect(0, 0, w, h);
    const total = values.reduce((a, b) => a + b, 0);
    if (!total) {
      drawNoData(ctx, w, h);
      return;
    }
    const colors = ['#16a34a', '#f59e0b', '#fb7185', '#ef4444'];
    const cx = w * 0.34, cy = h * 0.44;
    const radius = Math.min(w, h) * 0.24;
    let start = -Math.PI / 2;
    values.forEach((v, i) => {
      const angle = (v / total) * Math.PI * 2;
      ctx.beginPath();
      ctx.moveTo(cx, cy);
      ctx.arc(cx, cy, radius, start, start + angle);
      ctx.closePath();
      ctx.fillStyle = colors[i % colors.length];
      ctx.fill();
      start += angle;
    });
    ctx.beginPath();
    ctx.arc(cx, cy, radius * 0.62, 0, Math.PI * 2);
    ctx.fillStyle = '#0b1220';
    ctx.fill();
    ctx.fillStyle = '#e2e8f0';
    ctx.textAlign = 'center';
    ctx.font = '700 24px Arial';
    ctx.fillText(String(total), cx, cy - 2);
    ctx.font = '12px Arial';
    ctx.fillStyle = '#94a3b8';
    ctx.fillText('Total statuses', cx, cy + 18);
    const lx = w * 0.62;
    const ly = h * 0.22;
    ctx.textAlign = 'left';
    ctx.font = '13px Arial';
    labels.forEach((label, i) => {
      const y = ly + i * 34;
      ctx.fillStyle = colors[i % colors.length];
      ctx.beginPath();
      ctx.arc(lx, y, 6, 0, Math.PI * 2);
      ctx.fill();
      ctx.fillStyle = '#e2e8f0';
      ctx.fillText(label, lx + 14, y + 4);
      ctx.fillStyle = '#9ca3af';
      ctx.fillText(String(values[i] ?? 0), lx + 14, y + 18);
    });
  }

  function updateClientFieldGroups() {
    const domainEnabled = document.getElementById('f_domain_external')?.checked;
    const emailEnabled = document.getElementById('f_email_free')?.checked;
    const domainGroup = document.getElementById('domainFieldGroup');
    const emailGroup = document.getElementById('emailFieldGroup');
    if (domainGroup) domainGroup.style.display = domainEnabled ? '' : 'none';
    if (emailGroup) emailGroup.style.display = emailEnabled ? '' : 'none';
    ['f_domain_exp', 'f_domain_cost'].forEach((id) => {
      const el = document.getElementById(id);
      if (el) el.disabled = !domainEnabled;
    });
    ['f_client_email', 'f_email_plan', 'f_email_exp', 'f_email_cost'].forEach((id) => {
      const el = document.getElementById(id);
      if (el) el.disabled = !emailEnabled;
    });
  }

  function openClientModal(c = null) {
    document.getElementById('clientModal')?.classList.add('open');
    document.getElementById('clientFormAction').value = c ? 'update' : 'add';
    document.getElementById('clientModalTitle').textContent = c ? 'Edit Client' : 'Add Client';
    if (!c) {
      document.querySelector('#clientModal form')?.reset();
      document.getElementById('clientId').value = '';
      updateClientFieldGroups();
      return;
    }
    document.getElementById('clientId').value = c.id || '';
    ['name','email','phone','domain','server','server_plan','server_exp','server_cost','domain_exp','domain_cost','client_email','email_plan','email_exp','email_cost','notes'].forEach((k) => {
      const el = document.getElementById('f_' + k);
      if (el) el.value = c[k] ?? '';
    });
    document.getElementById('f_domain_external').checked = !!c.domain_external;
    document.getElementById('f_email_free').checked = !!c.email_free;
    updateClientFieldGroups();
  }

  function closeClientModal() {
    document.getElementById('clientModal')?.classList.remove('open');
  }

  function openTaskForm(clientId, taskId = null) {
    document.getElementById('taskModal')?.classList.add('open');
    document.getElementById('taskClientId').value = clientId;
    const form = document.getElementById('taskModal')?.querySelector('form');
    const fields = {
      taskType: document.getElementById('taskType'),
      taskDesc: document.getElementById('taskDesc'),
      taskCost: document.getElementById('taskCost'),
      taskProgress: document.getElementById('taskProgress'),
      taskProgressValue: document.getElementById('taskProgressValue'),
      taskNotes: document.getElementById('taskNotes'),
      taskFormAction: document.getElementById('taskFormAction'),
      taskId: document.getElementById('taskId'),
    };
    const lookup = state.taskLookup || {};
    if (taskId && lookup && lookup[taskId]) {
      const t = lookup[taskId];
      document.getElementById('taskModalTitle').textContent = 'Edit Task';
      fields.taskFormAction.value = 'update_task';
      fields.taskId.value = t.id || '';
      fields.taskType.value = t.type || '';
      fields.taskDesc.value = t.description || '';
      fields.taskCost.value = t.cost ?? '';
      fields.taskProgress.value = t.progress ?? 0;
      fields.taskProgressValue.value = (t.progress ?? 0) + '%';
      fields.taskNotes.value = t.notes || '';
    } else {
      document.getElementById('taskModalTitle').textContent = 'Add Task';
      form?.reset();
      fields.taskFormAction.value = 'add_task';
      fields.taskId.value = '';
      fields.taskClientId.value = clientId;
      fields.taskProgressValue.value = '0%';
    }
  }

  function closeTaskModal() {
    document.getElementById('taskModal')?.classList.remove('open');
  }

  function init() {
    window.filterTable = filterTable;
    window.openClientModal = openClientModal;
    window.closeClientModal = closeClientModal;
    window.updateClientFieldGroups = updateClientFieldGroups;
    window.openTaskForm = openTaskForm;
    window.closeTaskModal = closeTaskModal;

    document.getElementById('f_domain_external')?.addEventListener('change', updateClientFieldGroups);
    document.getElementById('f_email_free')?.addEventListener('change', updateClientFieldGroups);
    document.getElementById('taskProgress')?.addEventListener('input', function () {
      const el = document.getElementById('taskProgressValue');
      if (el) el.value = this.value + '%';
    });

    if (state.page === 'dashboard') {
      const expiryCanvas = document.getElementById('expiryChart');
      const statusCanvas = document.getElementById('statusChart');
      if (expiryCanvas) drawExpiryChart(expiryCanvas, state.expiryChartLabels || [], state.expiryChartValues || []);
      if (statusCanvas) drawStatusChart(statusCanvas, state.statusChartLabels || [], state.statusChartValues || []);
      window.addEventListener('resize', () => {
        if (expiryCanvas) drawExpiryChart(expiryCanvas, state.expiryChartLabels || [], state.expiryChartValues || []);
        if (statusCanvas) drawStatusChart(statusCanvas, state.statusChartLabels || [], state.statusChartValues || []);
      });
    }

    if (state.page === 'detail') {
      // taskLookup is read from app-state JSON
    }
  }

  document.addEventListener('DOMContentLoaded', init);
})();
