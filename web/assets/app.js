(function () {
  'use strict';

  var state = {
    nodes: [],
    logs: [],
    activeTab: 'nodes',
    pendingDeleteId: null,
    lastFocusedEl: null,
    searchTimer: null
  };

  var els = {
    html: document.documentElement,
    themeToggle: document.getElementById('theme-toggle'),
    mobileMenuBtn: document.getElementById('mobile-menu-toggle'),
    primaryNav: document.getElementById('primary-nav'),
    navTabs: document.querySelectorAll('.nav-tab'),
    panels: {
      nodes: document.getElementById('panel-nodes'),
      logs: document.getElementById('panel-logs'),
      monitoring: document.getElementById('panel-monitoring')
    },
    dbStatusBox: document.getElementById('db-status-box'),
    dbStatusText: document.getElementById('db-status-text'),
    feedback: document.getElementById('global-feedback'),
    countTotal: document.getElementById('count-total'),
    countOnline: document.getElementById('count-online'),
    countMaintenance: document.getElementById('count-maintenance'),
    countOffline: document.getElementById('count-offline'),

    searchNode: document.getElementById('search-node'),
    filterStatus: document.getElementById('filter-status'),
    filterEnv: document.getElementById('filter-env'),
    btnRefreshNodes: document.getElementById('btn-refresh-nodes'),
    btnRetryNodes: document.getElementById('btn-retry-nodes'),
    btnAddNode: document.getElementById('btn-add-node'),
    btnEmptyAdd: document.getElementById('btn-empty-add'),
    btnEmptyReset: document.getElementById('btn-empty-reset'),

    nodesLoading: document.getElementById('nodes-state-loading'),
    nodesError: document.getElementById('nodes-state-error'),
    nodesErrorMsg: document.getElementById('nodes-error-message'),
    nodesEmpty: document.getElementById('nodes-state-empty'),
    nodesEmptyTitle: document.getElementById('nodes-empty-title'),
    nodesEmptyDesc: document.getElementById('nodes-empty-desc'),
    nodesTableWrap: document.getElementById('nodes-table-wrap'),
    nodesTbody: document.getElementById('nodes-tbody'),

    logForm: document.getElementById('log-form'),
    logNodeSelect: document.getElementById('log-node-id'),
    logCategory: document.getElementById('log-category'),
    logOperator: document.getElementById('log-operator'),
    logSummary: document.getElementById('log-summary'),
    logFormError: document.getElementById('log-form-error'),
    btnSubmitLog: document.getElementById('btn-submit-log'),
    filterLogCategory: document.getElementById('filter-log-category'),
    btnRefreshLogs: document.getElementById('btn-refresh-logs'),
    btnRetryLogs: document.getElementById('btn-retry-logs'),
    logsLoading: document.getElementById('logs-state-loading'),
    logsError: document.getElementById('logs-state-error'),
    logsErrorMsg: document.getElementById('logs-error-message'),
    logsEmpty: document.getElementById('logs-state-empty'),
    logsList: document.getElementById('logs-list'),

    btnRefreshMetrics: document.getElementById('btn-refresh-metrics'),
    btnRetryMetrics: document.getElementById('btn-retry-metrics'),
    metricsLoading: document.getElementById('metrics-state-loading'),
    metricsError: document.getElementById('metrics-state-error'),
    metricsErrorMsg: document.getElementById('metrics-error-message'),
    metricsOutput: document.getElementById('metrics-output'),

    nodeModal: document.getElementById('node-modal'),
    nodeModalTitle: document.getElementById('node-modal-title'),
    nodeForm: document.getElementById('node-form'),
    nodeId: document.getElementById('node-id'),
    nodeHostname: document.getElementById('node-hostname'),
    nodeIp: document.getElementById('node-ip'),
    nodeRole: document.getElementById('node-role'),
    nodeEnv: document.getElementById('node-env'),
    nodeStatus: document.getElementById('node-status'),
    nodeExporter: document.getElementById('node-exporter'),
    nodeNotes: document.getElementById('node-notes'),
    nodeFormError: document.getElementById('node-form-error'),
    btnSaveNode: document.getElementById('btn-save-node'),
    btnCancelNode: document.getElementById('btn-cancel-node'),
    btnCloseNodeModal: document.getElementById('btn-close-node-modal'),

    deleteModal: document.getElementById('delete-modal'),
    deleteModalDesc: document.getElementById('delete-modal-desc'),
    btnConfirmDelete: document.getElementById('btn-confirm-delete'),
    btnCancelDelete: document.getElementById('btn-cancel-delete'),
    btnCloseDeleteModal: document.getElementById('btn-close-delete-modal')
  };

  function showFeedback(message, isError) {
    els.feedback.textContent = message;
    els.feedback.className = isError ? 'feedback-banner is-error' : 'feedback-banner';
    els.feedback.hidden = false;
  }

  function clearFeedback() {
    els.feedback.hidden = true;
    els.feedback.textContent = '';
  }

  function syncThemeUI() {
    var current = els.html.getAttribute('data-theme') || 'light';
    var isDark = current === 'dark';
    els.themeToggle.textContent = isDark ? 'Mode Terang' : 'Mode Gelap';
    els.themeToggle.setAttribute('aria-pressed', isDark ? 'true' : 'false');
    els.themeToggle.setAttribute('aria-label', isDark ? 'Ubah ke mode terang' : 'Ubah ke mode gelap');
  }

  function toggleTheme() {
    var current = els.html.getAttribute('data-theme') || 'light';
    var next = current === 'dark' ? 'light' : 'dark';
    els.html.setAttribute('data-theme', next);
    try {
      localStorage.setItem('netledger_theme', next);
    } catch (e) {}
    syncThemeUI();
  }

  function switchTab(tabName) {
    if (!els.panels[tabName]) return;
    state.activeTab = tabName;

    els.navTabs.forEach(function (btn) {
      var active = btn.getAttribute('data-tab') === tabName;
      btn.classList.toggle('is-active', active);
      btn.setAttribute('aria-selected', active ? 'true' : 'false');
    });

    Object.keys(els.panels).forEach(function (key) {
      els.panels[key].hidden = key !== tabName;
    });

    if (els.primaryNav.classList.contains('is-open')) {
      els.primaryNav.classList.remove('is-open');
      els.mobileMenuBtn.setAttribute('aria-expanded', 'false');
    }

    if (tabName === 'logs') {
      loadLogs();
    } else if (tabName === 'monitoring') {
      loadMetrics();
    }
  }

  async function apiRequest(url, options) {
    var response = await fetch(url, options || {});
    var text = await response.text();
    var payload = null;
    try {
      payload = JSON.parse(text);
    } catch (e) {
      throw new Error('Respons server bukan JSON yang valid (HTTP ' + response.status + ').');
    }
    if (!response.ok || !payload.ok) {
      throw new Error(payload.error || 'Permintaan gagal dengan kode HTTP ' + response.status);
    }
    return payload;
  }

  async function loadHealth() {
    var dot = els.dbStatusBox.querySelector('.status-dot');
    try {
      var res = await apiRequest('api.php?resource=health');
      dot.className = 'status-dot is-ok';
      els.dbStatusText.textContent = res.driver + ' (' + res.database_name + ' v' + res.db_version + ')';
    } catch (err) {
      dot.className = 'status-dot is-err';
      els.dbStatusText.textContent = 'Database tidak terhubung: ' + err.message;
    }
  }

  function setNodesViewState(view) {
    els.nodesLoading.hidden = view !== 'loading';
    els.nodesError.hidden = view !== 'error';
    els.nodesEmpty.hidden = view !== 'empty';
    els.nodesTableWrap.hidden = view !== 'table';
  }

  function renderSummary(summary) {
    els.countTotal.textContent = String(summary.total ?? 0);
    els.countOnline.textContent = String(summary.online ?? 0);
    els.countMaintenance.textContent = String(summary.maintenance ?? 0);
    els.countOffline.textContent = String(summary.offline ?? 0);
  }

  function populateLogNodeDropdown(nodes) {
    var previous = els.logNodeSelect.value;
    els.logNodeSelect.innerHTML = '';
    var defaultOpt = document.createElement('option');
    defaultOpt.value = '';
    defaultOpt.textContent = nodes.length ? 'Pilih node...' : 'Belum ada node tersedia';
    els.logNodeSelect.appendChild(defaultOpt);

    nodes.forEach(function (node) {
      var opt = document.createElement('option');
      opt.value = String(node.id);
      opt.textContent = node.hostname + ' (' + node.ip_address + ')';
      els.logNodeSelect.appendChild(opt);
    });

    if (previous) {
      els.logNodeSelect.value = previous;
    }
  }

  function createStatusBadge(status) {
    var span = document.createElement('span');
    var normalized = (status || 'offline').toLowerCase();
    span.className = 'status-badge is-' + normalized;
    var dot = document.createElement('span');
    dot.className = 'status-dot ' + (normalized === 'online' ? 'is-ok' : normalized === 'offline' ? 'is-err' : '');
    dot.setAttribute('aria-hidden', 'true');
    if (normalized === 'maintenance') {
      dot.style.backgroundColor = 'var(--warn-text)';
    }
    var label = document.createElement('span');
    label.textContent = normalized === 'online' ? 'Online' : normalized === 'maintenance' ? 'Maintenance' : 'Offline';
    span.appendChild(dot);
    span.appendChild(label);
    return span;
  }

  function renderNodesTable(nodes) {
    els.nodesTbody.innerHTML = '';

    nodes.forEach(function (node) {
      var tr = document.createElement('tr');

      var tdHost = document.createElement('td');
      tdHost.setAttribute('data-label', 'Hostname & Peran');
      var hostStrong = document.createElement('span');
      hostStrong.className = 'node-host';
      hostStrong.textContent = node.hostname;
      var roleSpan = document.createElement('span');
      roleSpan.className = 'node-role';
      roleSpan.textContent = node.service_role;
      tdHost.appendChild(hostStrong);
      tdHost.appendChild(roleSpan);
      if (node.notes) {
        var noteSpan = document.createElement('span');
        noteSpan.className = 'node-notes';
        noteSpan.textContent = node.notes;
        tdHost.appendChild(noteSpan);
      }

      var tdIp = document.createElement('td');
      tdIp.setAttribute('data-label', 'Alamat IP');
      tdIp.className = 'mono-cell';
      tdIp.textContent = node.ip_address;

      var tdEnv = document.createElement('td');
      tdEnv.setAttribute('data-label', 'Lingkungan');
      tdEnv.textContent = node.environment;

      var tdStatus = document.createElement('td');
      tdStatus.setAttribute('data-label', 'Status');
      tdStatus.appendChild(createStatusBadge(node.status));

      var tdExp = document.createElement('td');
      tdExp.setAttribute('data-label', 'Target Exporter');
      tdExp.className = 'mono-cell';
      tdExp.textContent = node.exporter_target;

      var tdActions = document.createElement('td');
      tdActions.setAttribute('data-label', 'Aksi');
      var actionWrap = document.createElement('div');
      actionWrap.className = 'row-actions';

      var editBtn = document.createElement('button');
      editBtn.type = 'button';
      editBtn.className = 'btn btn-secondary btn-sm';
      editBtn.textContent = 'Ubah';
      editBtn.setAttribute('aria-label', 'Ubah node ' + node.hostname);
      editBtn.addEventListener('click', function () {
        openNodeModal(node, editBtn);
      });

      var logBtn = document.createElement('button');
      logBtn.type = 'button';
      logBtn.className = 'btn btn-secondary btn-sm';
      logBtn.textContent = 'Catat Log';
      logBtn.setAttribute('aria-label', 'Catat log untuk node ' + node.hostname);
      logBtn.addEventListener('click', function () {
        switchTab('logs');
        els.logNodeSelect.value = String(node.id);
        els.logOperator.focus();
      });

      var delBtn = document.createElement('button');
      delBtn.type = 'button';
      delBtn.className = 'btn btn-danger btn-sm';
      delBtn.textContent = 'Hapus';
      delBtn.setAttribute('aria-label', 'Hapus node ' + node.hostname);
      delBtn.addEventListener('click', function () {
        openDeleteModal(node, delBtn);
      });

      actionWrap.appendChild(editBtn);
      actionWrap.appendChild(logBtn);
      actionWrap.appendChild(delBtn);
      tdActions.appendChild(actionWrap);

      tr.appendChild(tdHost);
      tr.appendChild(tdIp);
      tr.appendChild(tdEnv);
      tr.appendChild(tdStatus);
      tr.appendChild(tdExp);
      tr.appendChild(tdActions);

      els.nodesTbody.appendChild(tr);
    });
  }

  async function loadNodes() {
    setNodesViewState('loading');
    var q = els.searchNode.value.trim();
    var status = els.filterStatus.value;
    var env = els.filterEnv.value;
    var params = new URLSearchParams({ resource: 'nodes' });
    if (q) params.set('q', q);
    if (status) params.set('status', status);
    if (env) params.set('env', env);

    try {
      var res = await apiRequest('api.php?' + params.toString());
      state.nodes = res.nodes || [];
      renderSummary(res.summary || {});

      if (!q && !status && !env) {
        populateLogNodeDropdown(state.nodes);
      } else {
        apiRequest('api.php?resource=nodes').then(function (allRes) {
          populateLogNodeDropdown(allRes.nodes || []);
        }).catch(function () {});
      }

      if (state.nodes.length === 0) {
        var isFiltered = Boolean(q || status || env);
        els.nodesEmptyTitle.textContent = isFiltered
          ? 'Tidak ada node yang cocok dengan filter'
          : 'Belum ada node terdaftar di database';
        els.nodesEmptyDesc.textContent = isFiltered
          ? 'Ubah kata kunci pencarian atau reset filter untuk melihat seluruh node.'
          : 'Tambahkan node server pertama Anda agar inventaris dan metrik Prometheus terisi.';
        els.btnEmptyReset.hidden = !isFiltered;
        setNodesViewState('empty');
      } else {
        renderNodesTable(state.nodes);
        setNodesViewState('table');
      }
    } catch (err) {
      els.nodesErrorMsg.textContent = err.message;
      setNodesViewState('error');
    }
  }

  function setLogsViewState(view) {
    els.logsLoading.hidden = view !== 'loading';
    els.logsError.hidden = view !== 'error';
    els.logsEmpty.hidden = view !== 'empty';
    els.logsList.hidden = view !== 'list';
  }

  async function loadLogs() {
    setLogsViewState('loading');
    var category = els.filterLogCategory.value;
    var params = new URLSearchParams({ resource: 'logs' });
    if (category) params.set('category', category);

    try {
      var res = await apiRequest('api.php?' + params.toString());
      state.logs = res.logs || [];

      if (state.logs.length === 0) {
        setLogsViewState('empty');
        return;
      }

      els.logsList.innerHTML = '';
      state.logs.forEach(function (item) {
        var li = document.createElement('li');
        li.className = 'log-card';

        var meta = document.createElement('div');
        meta.className = 'log-meta';

        var host = document.createElement('span');
        host.className = 'log-host';
        host.textContent = item.hostname + ' (' + item.ip_address + ')';

        var tag = document.createElement('span');
        tag.className = 'log-tag';
        tag.textContent = item.category;

        meta.appendChild(host);
        meta.appendChild(tag);

        var summary = document.createElement('p');
        summary.className = 'log-summary';
        summary.textContent = item.summary;

        var footer = document.createElement('div');
        footer.className = 'log-footer';
        var op = document.createElement('span');
        op.textContent = 'Operator: ' + item.operator_name;
        var time = document.createElement('span');
        time.textContent = 'Waktu: ' + item.logged_at;
        footer.appendChild(op);
        footer.appendChild(time);

        li.appendChild(meta);
        li.appendChild(summary);
        li.appendChild(footer);
        els.logsList.appendChild(li);
      });

      setLogsViewState('list');
    } catch (err) {
      els.logsErrorMsg.textContent = err.message;
      setLogsViewState('error');
    }
  }

  async function loadMetrics() {
    els.metricsLoading.hidden = false;
    els.metricsError.hidden = true;
    els.metricsOutput.hidden = true;

    try {
      var response = await fetch('metrics.php', { cache: 'no-store' });
      var text = await response.text();
      if (!response.ok) {
        throw new Error('HTTP ' + response.status);
      }
      els.metricsOutput.textContent = text;
      els.metricsLoading.hidden = true;
      els.metricsOutput.hidden = false;
    } catch (err) {
      els.metricsLoading.hidden = true;
      els.metricsErrorMsg.textContent = 'Gagal mengambil endpoint metrics.php: ' + err.message;
      els.metricsError.hidden = false;
    }
  }

  function openNodeModal(node, triggerEl) {
    state.lastFocusedEl = triggerEl || document.activeElement;
    els.nodeFormError.hidden = true;
    els.nodeFormError.textContent = '';

    if (node) {
      els.nodeModalTitle.textContent = 'Ubah Node: ' + node.hostname;
      els.nodeId.value = String(node.id);
      els.nodeHostname.value = node.hostname;
      els.nodeIp.value = node.ip_address;
      els.nodeRole.value = node.service_role;
      els.nodeEnv.value = node.environment;
      els.nodeStatus.value = node.status;
      els.nodeExporter.value = node.exporter_target;
      els.nodeNotes.value = node.notes || '';
      els.btnSaveNode.textContent = 'Perbarui Node';
    } else {
      els.nodeModalTitle.textContent = 'Tambah Node Baru';
      els.nodeForm.reset();
      els.nodeId.value = '';
      els.nodeEnv.value = 'Lab VM';
      els.nodeStatus.value = 'online';
      els.nodeExporter.value = '192.168.56.10:9100';
      els.btnSaveNode.textContent = 'Simpan Node';
    }

    if (typeof els.nodeModal.showModal === 'function') {
      els.nodeModal.showModal();
    } else {
      els.nodeModal.setAttribute('open', 'open');
    }
    els.nodeHostname.focus();
  }

  function closeNodeModal() {
    if (typeof els.nodeModal.close === 'function') {
      els.nodeModal.close();
    } else {
      els.nodeModal.removeAttribute('open');
    }
    if (state.lastFocusedEl && typeof state.lastFocusedEl.focus === 'function') {
      state.lastFocusedEl.focus();
    }
  }

  function openDeleteModal(node, triggerEl) {
    state.lastFocusedEl = triggerEl || document.activeElement;
    state.pendingDeleteId = node.id;
    els.deleteModalDesc.textContent =
      'Anda yakin ingin menghapus node "' + node.hostname + '" (' + node.ip_address + ') beserta log pemeliharaannya?';
    if (typeof els.deleteModal.showModal === 'function') {
      els.deleteModal.showModal();
    } else {
      els.deleteModal.setAttribute('open', 'open');
    }
    els.btnCancelDelete.focus();
  }

  function closeDeleteModal() {
    state.pendingDeleteId = null;
    if (typeof els.deleteModal.close === 'function') {
      els.deleteModal.close();
    } else {
      els.deleteModal.removeAttribute('open');
    }
    if (state.lastFocusedEl && typeof state.lastFocusedEl.focus === 'function') {
      state.lastFocusedEl.focus();
    }
  }

  async function handleNodeSubmit(e) {
    e.preventDefault();
    els.nodeFormError.hidden = true;

    var id = els.nodeId.value ? Number(els.nodeId.value) : 0;
    var payload = {
      id: id,
      hostname: els.nodeHostname.value.trim(),
      ip_address: els.nodeIp.value.trim(),
      service_role: els.nodeRole.value.trim(),
      environment: els.nodeEnv.value,
      status: els.nodeStatus.value,
      exporter_target: els.nodeExporter.value.trim(),
      notes: els.nodeNotes.value.trim()
    };

    els.btnSaveNode.disabled = true;
    try {
      var res = await apiRequest('api.php?resource=nodes', {
        method: id > 0 ? 'PUT' : 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });
      closeNodeModal();
      showFeedback(res.message, false);
      await loadNodes();
      if (state.activeTab === 'monitoring') {
        loadMetrics();
      }
    } catch (err) {
      els.nodeFormError.textContent = err.message;
      els.nodeFormError.hidden = false;
    } finally {
      els.btnSaveNode.disabled = false;
    }
  }

  async function handleConfirmDelete() {
    if (!state.pendingDeleteId) return;
    els.btnConfirmDelete.disabled = true;
    try {
      var res = await apiRequest('api.php?resource=nodes&id=' + encodeURIComponent(state.pendingDeleteId), {
        method: 'DELETE'
      });
      closeDeleteModal();
      showFeedback(res.message, false);
      await loadNodes();
    } catch (err) {
      closeDeleteModal();
      showFeedback(err.message, true);
    } finally {
      els.btnConfirmDelete.disabled = false;
    }
  }

  async function handleLogSubmit(e) {
    e.preventDefault();
    els.logFormError.hidden = true;

    var payload = {
      node_id: Number(els.logNodeSelect.value || 0),
      category: els.logCategory.value,
      operator_name: els.logOperator.value.trim(),
      summary: els.logSummary.value.trim()
    };

    els.btnSubmitLog.disabled = true;
    try {
      var res = await apiRequest('api.php?resource=logs', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });
      els.logSummary.value = '';
      showFeedback(res.message, false);
      await loadLogs();
    } catch (err) {
      els.logFormError.textContent = err.message;
      els.logFormError.hidden = false;
    } finally {
      els.btnSubmitLog.disabled = false;
    }
  }

  function bindEvents() {
    els.themeToggle.addEventListener('click', toggleTheme);

    els.mobileMenuBtn.addEventListener('click', function () {
      var open = els.primaryNav.classList.toggle('is-open');
      els.mobileMenuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });

    els.navTabs.forEach(function (tabBtn) {
      tabBtn.addEventListener('click', function () {
        clearFeedback();
        switchTab(tabBtn.getAttribute('data-tab'));
      });
    });

    document.querySelector('.brand-link').addEventListener('click', function (e) {
      e.preventDefault();
      switchTab('nodes');
    });

    els.searchNode.addEventListener('input', function () {
      clearTimeout(state.searchTimer);
      state.searchTimer = setTimeout(loadNodes, 220);
    });

    els.filterStatus.addEventListener('change', loadNodes);
    els.filterEnv.addEventListener('change', loadNodes);
    els.btnRefreshNodes.addEventListener('click', loadNodes);
    els.btnRetryNodes.addEventListener('click', loadNodes);

    els.btnEmptyReset.addEventListener('click', function () {
      els.searchNode.value = '';
      els.filterStatus.value = '';
      els.filterEnv.value = '';
      loadNodes();
    });

    els.btnAddNode.addEventListener('click', function () { openNodeModal(null, els.btnAddNode); });
    els.btnEmptyAdd.addEventListener('click', function () { openNodeModal(null, els.btnEmptyAdd); });
    els.btnCancelNode.addEventListener('click', closeNodeModal);
    els.btnCloseNodeModal.addEventListener('click', closeNodeModal);
    els.nodeForm.addEventListener('submit', handleNodeSubmit);

    els.nodeModal.addEventListener('click', function (e) {
      if (e.target === els.nodeModal) closeNodeModal();
    });
    els.nodeModal.addEventListener('cancel', function (e) {
      e.preventDefault();
      closeNodeModal();
    });

    els.btnCancelDelete.addEventListener('click', closeDeleteModal);
    els.btnCloseDeleteModal.addEventListener('click', closeDeleteModal);
    els.btnConfirmDelete.addEventListener('click', handleConfirmDelete);
    els.deleteModal.addEventListener('click', function (e) {
      if (e.target === els.deleteModal) closeDeleteModal();
    });
    els.deleteModal.addEventListener('cancel', function (e) {
      e.preventDefault();
      closeDeleteModal();
    });

    els.logForm.addEventListener('submit', handleLogSubmit);
    els.filterLogCategory.addEventListener('change', loadLogs);
    els.btnRefreshLogs.addEventListener('click', loadLogs);
    els.btnRetryLogs.addEventListener('click', loadLogs);

    els.btnRefreshMetrics.addEventListener('click', loadMetrics);
    els.btnRetryMetrics.addEventListener('click', loadMetrics);
  }

  function init() {
    syncThemeUI();
    bindEvents();
    loadHealth();
    loadNodes();
  }

  init();
})();
