/** Products admin behavior. */
export default function initProducts(config) {
  const {
    __,
    sprintf,
    _n
  } = window.wp.i18n;
  (function () {
    var nonce = config.nonce;
    var ajaxUrl = config.ajaxUrl;
    var currentSubtab = config.subtab;
    var initialSyncJob = config.initialSyncJob;
    var alertBox = document.getElementById('wkodooconn-products-alert');
    var alertMsg = document.getElementById('wkodooconn-products-alert-msg');
    function showAlert(type, msg) {
      if (!alertBox || !alertMsg) {
        return;
      }
      var alertType = type === 'error' ? 'error' : type === 'warning' || type === 'warn' ? 'warning' : 'success';
      alertBox.className = 'wkodooconn-alert-inline wkodooconn-alert-' + alertType;
      alertMsg.textContent = msg;
      alertBox.style.display = 'flex';
      alertBox.scrollIntoView({
        behavior: 'smooth',
        block: 'nearest'
      });
    }

    /* Modal handlers */
    function openModal(modalId) {
      var modal = document.getElementById(modalId);
      if (modal) {
        modal.classList.add('active');
      }
    }
    function closeModal(modalId) {
      var modal = document.getElementById(modalId);
      if (modal) {
        modal.classList.remove('active');
      }
    }

    // Export Modal open/close
    var btnOpenExportModal = document.getElementById('wkodooconn-btn-open-export-modal');
    if (btnOpenExportModal) {
      btnOpenExportModal.addEventListener('click', function (e) {
        e.preventDefault();
        openModal('wkodooconn-export-modal');
      });
    }

    // Import Modal open/close
    var btnOpenImportModal = document.getElementById('wkodooconn-btn-open-import-modal');
    if (btnOpenImportModal) {
      btnOpenImportModal.addEventListener('click', function (e) {
        e.preventDefault();
        openModal('wkodooconn-import-modal');
      });
    }

    // Close buttons for modals
    document.querySelectorAll('.wkodooconn-modal-close, .wkodooconn-modal-cancel').forEach(function (btn) {
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        var overlay = btn.closest('.wkodooconn-modal-overlay');
        if (overlay) {
          overlay.classList.remove('active');
        }
      });
    });

    // Close modal on click outside
    document.querySelectorAll('.wkodooconn-modal-overlay').forEach(function (overlay) {
      overlay.addEventListener('click', function (e) {
        if (e.target === overlay) {
          overlay.classList.remove('active');
        }
      });
    });

    // Close modal on Escape
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') {
        document.querySelectorAll('.wkodooconn-modal-overlay.active').forEach(function (modal) {
          modal.classList.remove('active');
        });
      }
    });

    /* ==========================================================
       Comprehensive Real-Time Sync Engine
       Supports: Pause, Resume, Cancel, Retry Failed, Close, Real-time logs
       Powered by Action Scheduler for true background persistence across page reloads/closing tab
       ========================================================== */
    var syncPanel = document.getElementById('wkodooconn-sync-panel');
    var syncSpinner = document.getElementById('wkodooconn-sync-spinner');
    var syncTitle = document.getElementById('wkodooconn-sync-panel-title');
    var syncStatusBadge = document.getElementById('wkodooconn-sync-status-badge');
    var syncBtnTogglePause = document.getElementById('wkodooconn-sync-btn-toggle-pause');
    var syncBtnCancel = document.getElementById('wkodooconn-sync-btn-cancel');
    var syncBtnRetry = document.getElementById('wkodooconn-sync-btn-retry');
    var syncBtnClose = document.getElementById('wkodooconn-sync-btn-close');
    var syncProgressBar = document.getElementById('wkodooconn-sync-progress-bar-fill');
    var syncProgressPct = document.getElementById('wkodooconn-sync-progress-percent');
    var syncProgressDet = document.getElementById('wkodooconn-sync-progress-details');
    var metricTotal = document.getElementById('wkodooconn-metric-total');
    var metricQueue = document.getElementById('wkodooconn-metric-queue');
    var metricSynced = document.getElementById('wkodooconn-metric-synced');
    var metricSyncedLbl = document.getElementById('wkodooconn-metric-synced-label');
    var metricSkipped = document.getElementById('wkodooconn-metric-skipped');
    var metricFailed = document.getElementById('wkodooconn-metric-failed');
    var syncActiveBox = document.getElementById('wkodooconn-sync-active-box');
    var syncActiveIcon = document.getElementById('wkodooconn-sync-active-icon');
    var syncActiveLabel = document.getElementById('wkodooconn-sync-active-label');
    var syncActiveItem = document.getElementById('wkodooconn-sync-current-item');
    var syncFailedBox = document.getElementById('wkodooconn-sync-failed-box');
    var syncFailedList = document.getElementById('wkodooconn-sync-failed-list');
    var syncFailedCount = document.getElementById('wkodooconn-sync-failed-count-title');
    var syncRetryCount = document.getElementById('wkodooconn-sync-retry-count');
    var syncLogStream = document.getElementById('wkodooconn-sync-log-stream');
    var syncLogCounter = document.getElementById('wkodooconn-sync-log-counter');
    var btnDoExport = document.getElementById('wkodooconn-btn-modal-do-export');
    var btnDoImport = document.getElementById('wkodooconn-btn-modal-do-import');
    var btnCreateAllWc = document.getElementById('wkodooconn-btn-create-all-wc');
    var pollTimer = null;
    var currentLogFilter = 'all';
    var syncState = {
      mode: 'export',
      // 'export' | 'import' | 'create_wc'
      isRunning: false,
      isPaused: false,
      total: 0,
      done: 0,
      synced: 0,
      skipped: 0,
      failed: 0,
      step: 0,
      productIds: [],
      failedItems: [],
      logs: [],
      logEventsCount: 0
    };
    function updateActiveCallout(state, labelText, messageText) {
      if (syncActiveBox) {
        syncActiveBox.className = 'wkodooconn-sync-active-box ' + (state === 'completed' ? syncState.failed > 0 ? 'has-errors' : 'is-completed' : state === 'paused' ? 'is-paused' : state === 'cancelled' ? 'is-cancelled' : state === 'failed' ? 'is-failed' : 'is-running');
      }
      if (syncActiveIcon) {
        if (state === 'running') {
          syncActiveIcon.className = 'dashicons dashicons-update wkodooconn-spin-icon';
        } else if (state === 'paused') {
          syncActiveIcon.className = 'dashicons dashicons-controls-pause';
        } else if (state === 'completed') {
          syncActiveIcon.className = 'dashicons ' + (syncState.failed > 0 ? 'dashicons-warning' : 'dashicons-yes-alt');
        } else if (state === 'cancelled') {
          syncActiveIcon.className = 'dashicons dashicons-dismiss';
        } else if (state === 'failed') {
          syncActiveIcon.className = 'dashicons dashicons-warning';
        }
      }
      if (syncActiveLabel && labelText) {
        syncActiveLabel.textContent = labelText;
      }
      if (syncActiveItem && messageText) {
        syncActiveItem.textContent = messageText;
      }
    }
    function refreshTableContent(onDone) {
      var tableWrap = document.querySelector('.wkodooconn-list-table-wrap');
      if (tableWrap) {
        tableWrap.style.transition = 'opacity 0.2s ease';
        tableWrap.style.opacity = '0.4';
      }
      var refreshUrl = new URL(window.location.href);
      refreshUrl.searchParams.set('page', 'wkodooconn');
      refreshUrl.searchParams.set('tab', 'products');
      refreshUrl.searchParams.set('subtab', currentSubtab);
      fetch(refreshUrl.toString(), {
        cache: 'no-cache'
      }).then(function (res) {
        return res.text();
      }).then(function (html) {
        var parser = new DOMParser();
        var doc = parser.parseFromString(html, 'text/html');
        var newTableWrap = doc.querySelector('.wkodooconn-list-table-wrap');
        var curTableWrap = document.querySelector('.wkodooconn-list-table-wrap');
        if (newTableWrap && curTableWrap) {
          curTableWrap.innerHTML = newTableWrap.innerHTML;
          curTableWrap.style.opacity = '1';
        }
        var newCreateAll = doc.getElementById('wkodooconn-btn-create-all-wc');
        var curCreateAll = document.getElementById('wkodooconn-btn-create-all-wc');
        if (newCreateAll && curCreateAll) {
          curCreateAll.outerHTML = newCreateAll.outerHTML;
        } else if (newCreateAll && !curCreateAll) {
          var actionsGroup = document.querySelector('.wkodooconn-header-actions-group');
          if (actionsGroup) {
            actionsGroup.appendChild(newCreateAll);
          }
        } else if (!newCreateAll && curCreateAll) {
          curCreateAll.remove();
        }
        var newViews = doc.querySelector('.subsubsub');
        var curViews = document.querySelector('.subsubsub');
        if (newViews && curViews) {
          curViews.innerHTML = newViews.innerHTML;
        }
        var newNums = doc.querySelectorAll('.displaying-num');
        var curNums = document.querySelectorAll('.displaying-num');
        if (newNums.length && curNums.length) {
          for (var i = 0; i < curNums.length; i++) {
            if (newNums[i]) {
              curNums[i].textContent = newNums[i].textContent;
            }
          }
        }
        if (typeof onDone === 'function') {
          onDone(true);
        }
      }).catch(function () {
        if (tableWrap) {
          tableWrap.style.opacity = '1';
        }
        setTimeout(function () {
          window.location.reload();
        }, 1200);
        if (typeof onDone === 'function') {
          onDone(false);
        }
      });
    }
    function escapeHtml(text) {
      if (!text) {
        return '';
      }
      var div = document.createElement('div');
      div.textContent = text;
      return div.innerHTML;
    }
    function decodeHtml(html) {
      if (!html) {
        return '';
      }
      var txt = document.createElement('textarea');
      txt.innerHTML = html;
      return txt.value;
    }
    function matchesFilter(logType, logText, filter) {
      if (!filter || filter === 'all') {
        return true;
      }
      var t = (logType || '').toLowerCase();
      var m = (logText || '').toLowerCase();
      if (filter === 'synced') {
        return t === 'success' || t === 'synced' || m.indexOf('succeeded') !== -1 || m.indexOf('exported') !== -1 || m.indexOf('imported') !== -1 || m.indexOf('created') !== -1;
      }
      if (filter === 'skipped') {
        return t === 'skipped' || t === 'warn' || m.indexOf('skip') !== -1 || m.indexOf('already created') !== -1;
      }
      if (filter === 'failed') {
        return t === 'failed' || t === 'danger' || t === 'error' || m.indexOf('fail') !== -1;
      }
      if (filter === 'queue') {
        return t === 'queue' || m.indexOf('queue') !== -1 || m.indexOf('started') !== -1 || m.indexOf('preparing') !== -1 || m.indexOf('initializing') !== -1;
      }
      return true;
    }
    function filterLogs(filter) {
      currentLogFilter = filter || 'all';
      var cards = document.querySelectorAll('.wkodooconn-sync-metric-card');
      cards.forEach(function (c) {
        if (c.getAttribute('data-filter') === currentLogFilter) {
          c.classList.add('is-active');
        } else {
          c.classList.remove('is-active');
        }
      });
      if (!syncLogStream) {
        return;
      }
      var entries = syncLogStream.querySelectorAll('.log-entry');
      entries.forEach(function (entry) {
        var logType = entry.getAttribute('data-type') || '';
        var logText = entry.textContent || '';
        if (matchesFilter(logType, logText, currentLogFilter)) {
          entry.style.display = 'flex';
        } else {
          entry.style.display = 'none';
        }
      });
      updateLogCounterAndEmptyState();
    }
    function updateLogCounterAndEmptyState() {
      if (!syncLogStream) {
        return;
      }
      var entries = syncLogStream.querySelectorAll('.log-entry');
      var totalCount = entries.length;
      var visibleCount = 0;
      entries.forEach(function (entry) {
        if (entry.style.display !== 'none') {
          visibleCount++;
        }
      });
      var emptyEl = syncLogStream.querySelector('.wkodooconn-sync-log-empty');
      if (!emptyEl) {
        emptyEl = document.createElement('div');
        emptyEl.className = 'wkodooconn-sync-log-empty';
        syncLogStream.appendChild(emptyEl);
      }
      if (visibleCount === 0) {
        emptyEl.textContent = __("No logs found for this filter.", 'webkul-data-sync-for-odoo-and-woocommerce');
        emptyEl.style.display = 'block';
      } else {
        emptyEl.style.display = 'none';
      }
      if (syncLogCounter) {
        if (currentLogFilter === 'all') {
          syncLogCounter.textContent = sprintf(/* translators: %1$s: Number of log events. */_n('%1$s event', '%1$s events', totalCount, 'webkul-data-sync-for-odoo-and-woocommerce'), totalCount);
        } else {
          // translators: Numbered placeholders contain the values described in the message.
          syncLogCounter.textContent = sprintf(__("%1$s of %2$s events", 'webkul-data-sync-for-odoo-and-woocommerce'), visibleCount, totalCount);
        }
      }
    }

    /**
     * Button visibility rules:
     * 1. Pause & Resume: ONE combined toggle button.
     *    - When running: label is 'Pause', icon is controls-pause.
     *    - When paused: label is 'Resume', icon is controls-play.
     *    - When completed/cancelled/idle: HIDDEN.
     * 2. Cancel:
     *    - When running or paused: VISIBLE.
     *    - When completed/cancelled/idle: HIDDEN.
     * 3. Retry Failed:
     *    - ONLY visible when failed > 0 AND (paused OR completed OR cancelled OR stopped).
     *    - If failed === 0, STRICTLY HIDDEN!
     * 4. Close:
     *    - When running or paused: HIDDEN.
     *    - When completed/cancelled/idle: VISIBLE.
     */
    function updateButtonVisibility() {
      var hasFailures = syncState.failed > 0 || syncState.failedItems && syncState.failedItems.length > 0;
      var failCount = syncState.failedItems && syncState.failedItems.length > 0 ? syncState.failedItems.length : syncState.failed;
      if (syncRetryCount) {
        syncRetryCount.textContent = failCount;
      }
      if (!syncState.isRunning) {
        // Finished (completed, cancelled, or idle)
        if (syncBtnTogglePause) {
          syncBtnTogglePause.style.display = 'none';
          syncBtnTogglePause.classList.add('is-hidden');
        }
        if (syncBtnCancel) {
          syncBtnCancel.style.display = 'none';
          syncBtnCancel.classList.add('is-hidden');
        }
        if (syncBtnRetry) {
          syncBtnRetry.style.display = hasFailures ? 'inline-flex' : 'none';
          if (hasFailures) {
            syncBtnRetry.classList.remove('is-hidden');
          } else {
            syncBtnRetry.classList.add('is-hidden');
          }
        }
        if (syncBtnClose) {
          syncBtnClose.style.display = 'inline-flex';
          syncBtnClose.classList.remove('is-hidden');
        }
      } else if (syncState.isPaused) {
        // In progress, but paused
        if (syncBtnTogglePause) {
          syncBtnTogglePause.style.display = 'inline-flex';
          syncBtnTogglePause.classList.remove('is-hidden');
          syncBtnTogglePause.classList.add('is-paused');
          syncBtnTogglePause.setAttribute('data-action', 'resume');
          var icon = syncBtnTogglePause.querySelector('.dashicons');
          if (icon) {
            icon.className = 'dashicons dashicons-controls-play';
          }
          var lbl = syncBtnTogglePause.querySelector('.wkodooconn-btn-label');
          if (lbl) {
            lbl.textContent = __("Resume", 'webkul-data-sync-for-odoo-and-woocommerce');
          }
        }
        if (syncBtnCancel) {
          syncBtnCancel.style.display = 'inline-flex';
          syncBtnCancel.classList.remove('is-hidden');
        }
        if (syncBtnRetry) {
          syncBtnRetry.style.display = hasFailures ? 'inline-flex' : 'none';
          if (hasFailures) {
            syncBtnRetry.classList.remove('is-hidden');
          } else {
            syncBtnRetry.classList.add('is-hidden');
          }
        }
        if (syncBtnClose) {
          syncBtnClose.style.display = 'none';
          syncBtnClose.classList.add('is-hidden');
        }
      } else {
        // Actively running
        if (syncBtnTogglePause) {
          syncBtnTogglePause.style.display = 'inline-flex';
          syncBtnTogglePause.classList.remove('is-hidden');
          syncBtnTogglePause.classList.remove('is-paused');
          syncBtnTogglePause.setAttribute('data-action', 'pause');
          var icon = syncBtnTogglePause.querySelector('.dashicons');
          if (icon) {
            icon.className = 'dashicons dashicons-controls-pause';
          }
          var lbl = syncBtnTogglePause.querySelector('.wkodooconn-btn-label');
          if (lbl) {
            lbl.textContent = __("Pause", 'webkul-data-sync-for-odoo-and-woocommerce');
          }
        }
        if (syncBtnCancel) {
          syncBtnCancel.style.display = 'inline-flex';
          syncBtnCancel.classList.remove('is-hidden');
        }
        if (syncBtnRetry) {
          syncBtnRetry.style.display = 'none';
          syncBtnRetry.classList.add('is-hidden');
        }
        if (syncBtnClose) {
          syncBtnClose.style.display = 'none';
          syncBtnClose.classList.add('is-hidden');
        }
      }
    }
    function addSyncLog(msg, type) {
      if (!syncLogStream) {
        return;
      }
      syncState.logEventsCount++;
      var logType = type || 'info';
      var cleanMsg = decodeHtml(msg);
      var entry = document.createElement('div');
      // translators: Numbered placeholders contain the values described in the message.
      entry.className = sprintf(__("log-entry log-%1$s", 'webkul-data-sync-for-odoo-and-woocommerce'), logType);
      entry.setAttribute('data-type', logType);
      var d = new Date();
      var timeStr = ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2) + ':' + ('0' + d.getSeconds()).slice(-2);
      var timeSpan = document.createElement('span');
      timeSpan.className = 'log-time';
      timeSpan.textContent = '[' + timeStr + ']';
      var textSpan = document.createElement('span');
      textSpan.textContent = ' ' + cleanMsg;
      entry.appendChild(timeSpan);
      entry.appendChild(textSpan);
      if (matchesFilter(logType, cleanMsg, currentLogFilter)) {
        entry.style.display = 'flex';
      } else {
        entry.style.display = 'none';
      }
      syncLogStream.appendChild(entry);
      syncLogStream.scrollTop = syncLogStream.scrollHeight;
      updateLogCounterAndEmptyState();
      if (!syncState.logs) {
        syncState.logs = [];
      }
      syncState.logs.push({
        time: timeStr,
        msg: cleanMsg,
        type: logType
      });
      if (syncState.logs.length > 50) {
        syncState.logs.shift();
      }
    }
    function addFailedItemRow(id, name, errorMsg) {
      if (!syncState.failedItems) {
        syncState.failedItems = [];
      }
      syncState.failedItems.push({
        id: id,
        name: name,
        error: errorMsg
      });
      if (syncFailedList) {
        var tr = document.createElement('tr');
        tr.innerHTML = '<td><strong>' + escapeHtml(name) + '</strong> <span style="color:#64748b; font-size:11px;">(#' + escapeHtml(String(id)) + ')</span></td>' + '<td class="reason-cell">' + escapeHtml(errorMsg || __("Operation failed", 'webkul-data-sync-for-odoo-and-woocommerce')) + '</td>' + '<td><span class="wkodooconn-sync-badge wkodooconn-sync-badge--danger">Failed</span></td>';
        syncFailedList.appendChild(tr);
      }
      if (syncFailedBox) {
        syncFailedBox.style.display = 'block';
      }
      if (syncFailedCount) {
        syncFailedCount.textContent = syncState.failedItems.length;
      }
      updateButtonVisibility();
    }
    function updateMetricsUI() {
      if (metricTotal) {
        metricTotal.textContent = syncState.total;
      }
      var inQueue = Math.max(0, syncState.total - syncState.done);
      if (metricQueue) {
        metricQueue.textContent = inQueue;
      }
      if (metricSynced) {
        metricSynced.textContent = syncState.synced;
      }
      if (metricSkipped) {
        metricSkipped.textContent = syncState.skipped;
      }
      if (metricFailed) {
        metricFailed.textContent = syncState.failed;
      }
      var pct = syncState.total > 0 ? Math.min(100, Math.round(syncState.done / syncState.total * 100)) : syncState.isRunning ? 0 : 100;
      if (syncProgressBar) {
        syncProgressBar.style.width = pct + '%';
      }
      if (syncProgressPct) {
        syncProgressPct.textContent = pct + '%';
      }
      if (syncProgressDet) {
        // translators: Numbered placeholders contain the values described in the message.
        var det = sprintf(__('%1$s of %2$s processed (%3$s succeeded, %4$s skipped, %5$s failed)', 'webkul-data-sync-for-odoo-and-woocommerce'), syncState.done, syncState.total, syncState.synced, syncState.skipped, syncState.failed);
        syncProgressDet.textContent = det;
      }
    }
    function startSync(title, mode, ids, initialTotal) {
      if (syncState.isRunning && !syncState.isPaused) {
        showAlert('warning', __("A sync task is already in progress.", 'webkul-data-sync-for-odoo-and-woocommerce'));
        return;
      }
      if (pollTimer) {
        clearTimeout(pollTimer);
        pollTimer = null;
      }
      syncState.mode = mode;
      syncState.isRunning = true;
      syncState.isPaused = false;
      syncState.total = initialTotal || (ids && ids.length ? ids.length : 0);
      syncState.done = 0;
      syncState.synced = 0;
      syncState.skipped = 0;
      syncState.failed = 0;
      syncState.step = 0;
      syncState.productIds = ids || [];
      syncState.failedItems = [];
      syncState.logs = [];
      syncState.logEventsCount = 0;
      filterLogs('all');
      if (syncPanel) {
        syncPanel.style.display = 'block';
        syncPanel.scrollIntoView({
          behavior: 'smooth',
          block: 'nearest'
        });
      }
      if (syncTitle) {
        syncTitle.textContent = title;
      }
      if (syncStatusBadge) {
        syncStatusBadge.textContent = __("In Progress", 'webkul-data-sync-for-odoo-and-woocommerce');
        syncStatusBadge.className = 'wkodooconn-sync-badge wkodooconn-sync-badge--running';
      }
      if (syncSpinner) {
        syncSpinner.className = 'wkodooconn-sync-panel-spinner dashicons dashicons-update';
      }
      if (syncProgressBar) {
        syncProgressBar.style.width = '0%';
        syncProgressBar.className = 'wkodooconn-sync-progress-bar-fill';
      }
      if (syncProgressPct) {
        syncProgressPct.textContent = '0%';
      }
      if (syncProgressDet) {
        syncProgressDet.textContent = __("Initializing background sync engine...", 'webkul-data-sync-for-odoo-and-woocommerce');
      }
      updateActiveCallout('running', __("Currently Processing:", 'webkul-data-sync-for-odoo-and-woocommerce'), __("Preparing batch execution...", 'webkul-data-sync-for-odoo-and-woocommerce'));
      if (metricSyncedLbl) {
        metricSyncedLbl.textContent = mode === 'create_wc' ? __("Created", 'webkul-data-sync-for-odoo-and-woocommerce') : mode === 'export' ? __("Exported", 'webkul-data-sync-for-odoo-and-woocommerce') : __("Imported", 'webkul-data-sync-for-odoo-and-woocommerce');
      }
      if (syncFailedBox) {
        syncFailedBox.style.display = 'none';
      }
      if (syncFailedList) {
        syncFailedList.innerHTML = '';
      }
      if (syncFailedCount) {
        syncFailedCount.textContent = '0';
      }
      if (syncRetryCount) {
        syncRetryCount.textContent = '0';
      }
      if (syncLogStream) {
        syncLogStream.innerHTML = '';
      }
      if (syncLogCounter) {
        syncLogCounter.textContent = sprintf(/* translators: %1$s: Number of log events. */_n('%1$s event', '%1$s events', 0, 'webkul-data-sync-for-odoo-and-woocommerce'), 0);
      }
      updateButtonVisibility();
      updateMetricsUI();
      // translators: Numbered placeholders contain the values described in the message.
      addSyncLog(sprintf(__("Started: %1$s", 'webkul-data-sync-for-odoo-and-woocommerce'), title), 'info');
      var params = new URLSearchParams();
      params.append('action', 'wkodooconn_start_sync_job');
      params.append('security', nonce);
      params.append('entity', 'products');
      params.append('mode', mode);
      params.append('subtab', currentSubtab);
      params.append('title', title);
      params.append('total', syncState.total || 0);
      if (ids && ids.length) {
        ids.forEach(function (id) {
          params.append('ids[]', id);
        });
      }
      fetch(ajaxUrl, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
        },
        body: params.toString()
      }).then(function (res) {
        return res.json();
      }).then(function (response) {
        if (response.success && response.data && response.data.job) {
          hydrateFromJob(response.data.job);
          scheduleNextPoll();
        } else {
          var msg = response.data && response.data.message ? response.data.message : __("Failed to start sync.", 'webkul-data-sync-for-odoo-and-woocommerce');
          showAlert('error', msg);
          finishSync(msg, true);
        }
      }).catch(function (err) {
        showAlert('error', err.message);
        finishSync(err.message, true);
      });
    }
    function scheduleNextPoll() {
      if (!syncState.isRunning || syncState.isPaused) {
        return;
      }
      if (pollTimer) {
        clearTimeout(pollTimer);
      }
      pollTimer = setTimeout(pollSync, 1200);
    }
    function pollSync() {
      if (!syncState.isRunning || syncState.isPaused) {
        return;
      }
      var params = new URLSearchParams();
      params.append('action', 'wkodooconn_poll_sync_job');
      params.append('security', nonce);
      fetch(ajaxUrl, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
        },
        body: params.toString()
      }).then(function (res) {
        return res.json();
      }).then(function (response) {
        if (syncState.isPaused) {
          return;
        }
        if (!response.success || !response.data || !response.data.job) {
          return;
        }
        var job = response.data.job;
        if (syncState.isPaused && job.status === 'running') {
          return;
        }
        hydrateFromJob(job);
        if (job.status === 'completed') {
          finishSync(__("All batches finished processing successfully.", 'webkul-data-sync-for-odoo-and-woocommerce'));
        } else if (job.status === 'cancelled') {
          finishSync(__("Sync process was cancelled by user.", 'webkul-data-sync-for-odoo-and-woocommerce'), false, true);
        } else if (job.status === 'paused') {
          syncState.isPaused = true;
          updateButtonVisibility();
        } else if (syncState.isRunning && !syncState.isPaused) {
          scheduleNextPoll();
        }
      }).catch(function () {
        if (syncState.isRunning && !syncState.isPaused) {
          scheduleNextPoll();
        }
      });
    }
    function hydrateFromJob(job) {
      if (!job) {
        return;
      }
      syncState.jobId = job.job_id || '';
      syncState.mode = job.mode || syncState.mode;
      syncState.total = parseInt(job.total, 10) || 0;
      syncState.done = parseInt(job.done, 10) || 0;
      syncState.synced = parseInt(job.synced, 10) || 0;
      syncState.skipped = parseInt(job.skipped, 10) || 0;
      syncState.failed = parseInt(job.failed, 10) || 0;
      syncState.step = parseInt(job.step, 10) || 0;
      syncState.productIds = Array.isArray(job.product_ids) ? job.product_ids : [];
      syncState.failedItems = Array.isArray(job.failed_items) ? job.failed_items : [];
      if (job.status === 'running') {
        if (syncState.isPaused) {
          return;
        }
        syncState.isRunning = true;
        syncState.isPaused = false;
        if (syncStatusBadge) {
          syncStatusBadge.textContent = __("In Progress", 'webkul-data-sync-for-odoo-and-woocommerce');
          syncStatusBadge.className = 'wkodooconn-sync-badge wkodooconn-sync-badge--running';
        }
        if (syncSpinner) {
          syncSpinner.className = 'wkodooconn-sync-panel-spinner dashicons dashicons-update';
        }
      } else if (job.status === 'paused') {
        syncState.isRunning = true;
        syncState.isPaused = true;
        if (syncStatusBadge) {
          syncStatusBadge.textContent = __("Paused", 'webkul-data-sync-for-odoo-and-woocommerce');
          syncStatusBadge.className = 'wkodooconn-sync-badge wkodooconn-sync-badge--paused';
        }
        if (syncSpinner) {
          syncSpinner.classList.add('is-paused');
        }
      } else if (job.status === 'completed') {
        syncState.isRunning = false;
        syncState.isPaused = false;
        if (syncStatusBadge) {
          if (syncState.failed > 0) {
            syncStatusBadge.textContent = __("Finished with errors", 'webkul-data-sync-for-odoo-and-woocommerce');
            syncStatusBadge.className = 'wkodooconn-sync-badge wkodooconn-sync-badge--danger';
          } else {
            syncStatusBadge.textContent = __("Completed", 'webkul-data-sync-for-odoo-and-woocommerce');
            syncStatusBadge.className = 'wkodooconn-sync-badge wkodooconn-sync-badge--completed';
          }
        }
        if (syncSpinner) {
          syncSpinner.className = 'wkodooconn-sync-panel-spinner is-completed dashicons ' + (syncState.failed > 0 ? 'dashicons-warning' : 'dashicons-yes-alt');
        }
      } else if (job.status === 'cancelled') {
        syncState.isRunning = false;
        syncState.isPaused = false;
        if (syncStatusBadge) {
          syncStatusBadge.textContent = __("Cancelled", 'webkul-data-sync-for-odoo-and-woocommerce');
          syncStatusBadge.className = 'wkodooconn-sync-badge wkodooconn-sync-badge--danger';
        }
        if (syncSpinner) {
          syncSpinner.className = 'wkodooconn-sync-panel-spinner is-failed dashicons dashicons-dismiss';
        }
      }
      if (metricSyncedLbl) {
        metricSyncedLbl.textContent = syncState.mode === 'create_wc' ? __("Created", 'webkul-data-sync-for-odoo-and-woocommerce') : syncState.mode === 'export' ? __("Exported", 'webkul-data-sync-for-odoo-and-woocommerce') : __("Imported", 'webkul-data-sync-for-odoo-and-woocommerce');
      }
      if (job.logs && Array.isArray(job.logs) && syncLogStream) {
        syncLogStream.innerHTML = '';
        job.logs.forEach(function (l) {
          var logType = l.type || 'info';
          var cleanMsg = decodeHtml(l.msg || '');
          var entry = document.createElement('div');
          // translators: Numbered placeholders contain the values described in the message.
          entry.className = sprintf(__("log-entry log-%1$s", 'webkul-data-sync-for-odoo-and-woocommerce'), logType);
          entry.setAttribute('data-type', logType);
          var timeSpan = document.createElement('span');
          timeSpan.className = 'log-time';
          timeSpan.textContent = '[' + (l.time || '') + ']';
          var textSpan = document.createElement('span');
          textSpan.textContent = ' ' + cleanMsg;
          entry.appendChild(timeSpan);
          entry.appendChild(textSpan);
          if (matchesFilter(logType, cleanMsg, currentLogFilter)) {
            entry.style.display = 'flex';
          } else {
            entry.style.display = 'none';
          }
          syncLogStream.appendChild(entry);
        });
        syncLogStream.scrollTop = syncLogStream.scrollHeight;
        updateLogCounterAndEmptyState();
      }
      if (syncState.failedItems && syncState.failedItems.length > 0) {
        if (syncFailedList) {
          syncFailedList.innerHTML = '';
          syncState.failedItems.forEach(function (f) {
            var tr = document.createElement('tr');
            tr.innerHTML = '<td><strong>' + escapeHtml(f.name || '') + '</strong> <span style="color:#64748b; font-size:11px;">(#' + escapeHtml(String(f.id || '')) + ')</span></td>' + '<td class="reason-cell">' + escapeHtml(f.error || __("Operation failed", 'webkul-data-sync-for-odoo-and-woocommerce')) + '</td>' + '<td><span class="wkodooconn-sync-badge wkodooconn-sync-badge--danger">Failed</span></td>';
            syncFailedList.appendChild(tr);
          });
        }
        if (syncFailedBox) {
          syncFailedBox.style.display = 'block';
        }
        if (syncFailedCount) {
          syncFailedCount.textContent = syncState.failedItems.length;
        }
      } else {
        if (syncFailedBox) {
          syncFailedBox.style.display = 'none';
        }
        if (syncFailedList) {
          syncFailedList.innerHTML = '';
        }
        if (syncFailedCount) {
          syncFailedCount.textContent = '0';
        }
      }
      if (job.status === 'paused') {
        updateActiveCallout('paused', __("Status:", 'webkul-data-sync-for-odoo-and-woocommerce'), __("Paused by user. Click Resume to continue.", 'webkul-data-sync-for-odoo-and-woocommerce'));
      } else if (job.status === 'cancelled') {
        updateActiveCallout('cancelled', __("Status:", 'webkul-data-sync-for-odoo-and-woocommerce'), __("Sync process cancelled by user.", 'webkul-data-sync-for-odoo-and-woocommerce'));
      } else if (job.status === 'completed') {
        // translators: Numbered placeholders contain the values described in the message.
        var resultMsg = sprintf(__('Process finished: %1$s succeeded, %2$s skipped, %3$s failed.', 'webkul-data-sync-for-odoo-and-woocommerce'), syncState.synced, syncState.skipped, syncState.failed);
        updateActiveCallout('completed', __("Result:", 'webkul-data-sync-for-odoo-and-woocommerce'), resultMsg);
      } else {
        // translators: Numbered placeholders contain the values described in the message.
        updateActiveCallout('running', __("Currently Processing:", 'webkul-data-sync-for-odoo-and-woocommerce'), sprintf(/* translators: 1: Processed record count, 2: Total record count. */__("Processing in background: %1$s of %2$s processed.", 'webkul-data-sync-for-odoo-and-woocommerce'), syncState.done, syncState.total));
      }
      updateMetricsUI();
      updateButtonVisibility();
    }
    function removeImportTableRow(stagingId) {
      var row = document.getElementById('imported-product-' + stagingId);
      if (!row) {
        var btn = document.querySelector('.wkodooconn-row-create-single-wc[data-id="' + stagingId + '"], .wkodooconn-row-delete-imported[data-id="' + stagingId + '"]');
        if (btn) {
          row = btn.closest('tr');
        }
      }
      if (row) {
        row.style.transition = __("all 0.4s ease", 'webkul-data-sync-for-odoo-and-woocommerce');
        row.style.backgroundColor = '#dcfce7';
        setTimeout(function () {
          row.style.opacity = '0';
          setTimeout(function () {
            row.remove();
          }, 300);
        }, 300);
      }
    }
    function updateCreateAllButton(count) {
      var btn = document.getElementById('wkodooconn-btn-create-all-wc');
      var actionsGroup = document.querySelector('.wkodooconn-header-actions-group');
      if (count <= 0) {
        if (btn) {
          btn.remove();
        }
        return;
      }
      if (!btn && actionsGroup) {
        btn = document.createElement('button');
        btn.type = 'button';
        btn.id = 'wkodooconn-btn-create-all-wc';
        btn.className = 'button button-primary wkodooconn-btn-primary wkodooconn-btn-success';
        btn.style.display = 'inline-flex';
        btn.style.alignItems = 'center';
        btn.style.gap = '6px';
        btn.innerHTML = '<span class="dashicons dashicons-plus-alt" aria-hidden="true"></span><span class="wkodooconn-create-btn-text"></span>';
        actionsGroup.appendChild(btn);
      }
      if (btn) {
        btn.setAttribute('data-count', count);
        btn.style.display = 'inline-flex';
        var btnText = btn.querySelector('.wkodooconn-create-btn-text');
        if (btnText) {
          // translators: Numbered placeholders contain the values described in the message.
          btnText.textContent = sprintf(__("Create all imported products in WooCommerce (%1$s)", 'webkul-data-sync-for-odoo-and-woocommerce'), count);
        }
      }
    }
    function togglePauseResume() {
      if (!syncState.isRunning) {
        return;
      }
      if (syncState.isPaused) {
        resumeSync();
      } else {
        pauseSync();
      }
    }
    function pauseSync() {
      if (!syncState.isRunning || syncState.isPaused) {
        return;
      }
      if (pollTimer) {
        clearTimeout(pollTimer);
      }
      syncState.isPaused = true;
      if (syncStatusBadge) {
        syncStatusBadge.textContent = __("Paused", 'webkul-data-sync-for-odoo-and-woocommerce');
        syncStatusBadge.className = 'wkodooconn-sync-badge wkodooconn-sync-badge--paused';
      }
      if (syncSpinner) {
        syncSpinner.classList.add('is-paused');
      }
      if (syncProgressBar) {
        syncProgressBar.classList.add('is-paused');
      }
      updateActiveCallout('paused', __("Status:", 'webkul-data-sync-for-odoo-and-woocommerce'), __("Paused by user. Click Resume to continue.", 'webkul-data-sync-for-odoo-and-woocommerce'));
      updateButtonVisibility();
      var params = new URLSearchParams();
      params.append('action', 'wkodooconn_pause_sync_job');
      params.append('security', nonce);
      fetch(ajaxUrl, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
        },
        body: params.toString()
      }).then(function (res) {
        return res.json();
      }).then(function (response) {
        if (response.success && response.data && response.data.job) {
          hydrateFromJob(response.data.job);
        }
      }).catch(function () {});
    }
    function resumeSync() {
      if (!syncState.isRunning || !syncState.isPaused) {
        return;
      }
      syncState.isPaused = false;
      if (syncStatusBadge) {
        syncStatusBadge.textContent = __("In Progress", 'webkul-data-sync-for-odoo-and-woocommerce');
        syncStatusBadge.className = 'wkodooconn-sync-badge wkodooconn-sync-badge--running';
      }
      if (syncSpinner) {
        syncSpinner.classList.remove('is-paused');
      }
      if (syncProgressBar) {
        syncProgressBar.classList.remove('is-paused');
      }
      updateActiveCallout('running', __("Currently Processing:", 'webkul-data-sync-for-odoo-and-woocommerce'), __("Resuming batch execution...", 'webkul-data-sync-for-odoo-and-woocommerce'));
      updateButtonVisibility();
      var params = new URLSearchParams();
      params.append('action', 'wkodooconn_resume_sync_job');
      params.append('security', nonce);
      fetch(ajaxUrl, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
        },
        body: params.toString()
      }).then(function (res) {
        return res.json();
      }).then(function (response) {
        if (response.success && response.data && response.data.job) {
          hydrateFromJob(response.data.job);
          scheduleNextPoll();
        }
      }).catch(function () {
        scheduleNextPoll();
      });
    }
    function cancelSync() {
      if (!syncState.isRunning && !syncState.isPaused) {
        return;
      }
      if (!confirm(__("Are you sure you want to cancel the current sync process? Queued items will not be processed.", 'webkul-data-sync-for-odoo-and-woocommerce'))) {
        return;
      }
      if (pollTimer) {
        clearTimeout(pollTimer);
      }
      syncState.isRunning = false;
      syncState.isPaused = false;
      var params = new URLSearchParams();
      params.append('action', 'wkodooconn_cancel_sync_job');
      params.append('security', nonce);
      fetch(ajaxUrl, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
        },
        body: params.toString()
      }).then(function (res) {
        return res.json();
      }).then(function (response) {
        if (response.success && response.data && response.data.job) {
          hydrateFromJob(response.data.job);
        }
        finishSync(__("Process cancelled by user.", 'webkul-data-sync-for-odoo-and-woocommerce'), false, true);
      }).catch(function () {
        finishSync(__("Process cancelled by user.", 'webkul-data-sync-for-odoo-and-woocommerce'), false, true);
      });
    }
    function retryFailedItems() {
      var failedList = syncState.failedItems && syncState.failedItems.length > 0 ? syncState.failedItems : [];
      if (failedList.length === 0) {
        return;
      }
      var failedIds = failedList.map(function (item) {
        return item.id;
      });
      var count = failedIds.length;
      // translators: Numbered placeholders contain the values described in the message.
      addSyncLog(sprintf(__("Retrying %1$s failed items...", 'webkul-data-sync-for-odoo-and-woocommerce'), count), 'info');
      syncState.failedItems = [];
      syncState.failed = 0;
      if (syncFailedBox) {
        syncFailedBox.style.display = 'none';
      }
      if (syncFailedList) {
        syncFailedList.innerHTML = '';
      }
      startSync(__("Retrying Failed Products...", 'webkul-data-sync-for-odoo-and-woocommerce'), syncState.mode, failedIds, count);
    }
    function finishSync(msg, hasCriticalError, isCancelled) {
      if (pollTimer) {
        clearTimeout(pollTimer);
        pollTimer = null;
      }
      syncState.isRunning = false;
      syncState.isPaused = false;
      if (syncSpinner) {
        syncSpinner.classList.remove('is-paused');
        if (isCancelled || hasCriticalError || syncState.failed > 0) {
          syncSpinner.className = 'wkodooconn-sync-panel-spinner is-failed dashicons ' + (isCancelled ? 'dashicons-dismiss' : 'dashicons-warning');
        } else {
          syncSpinner.className = 'wkodooconn-sync-panel-spinner is-completed dashicons dashicons-yes-alt';
        }
      }
      if (syncProgressBar) {
        if (!isCancelled) {
          syncProgressBar.style.width = '100%';
        }
        syncProgressBar.classList.remove('is-paused');
        if (!hasCriticalError && !isCancelled && syncState.failed === 0) {
          syncProgressBar.classList.add('is-completed');
        }
      }
      if (!isCancelled && syncProgressPct) {
        syncProgressPct.textContent = '100%';
      }
      if (syncStatusBadge) {
        if (isCancelled) {
          syncStatusBadge.textContent = __("Cancelled", 'webkul-data-sync-for-odoo-and-woocommerce');
          syncStatusBadge.className = 'wkodooconn-sync-badge wkodooconn-sync-badge--danger';
        } else if (hasCriticalError) {
          syncStatusBadge.textContent = __("Stopped", 'webkul-data-sync-for-odoo-and-woocommerce');
          syncStatusBadge.className = 'wkodooconn-sync-badge wkodooconn-sync-badge--danger';
        } else if (syncState.failed > 0) {
          syncStatusBadge.textContent = __("Finished with errors", 'webkul-data-sync-for-odoo-and-woocommerce');
          syncStatusBadge.className = 'wkodooconn-sync-badge wkodooconn-sync-badge--danger';
        } else {
          syncStatusBadge.textContent = __("Completed", 'webkul-data-sync-for-odoo-and-woocommerce');
          syncStatusBadge.className = 'wkodooconn-sync-badge wkodooconn-sync-badge--completed';
        }
      }
      if (isCancelled) {
        updateActiveCallout('cancelled', __("Status:", 'webkul-data-sync-for-odoo-and-woocommerce'), __("Sync process cancelled by user.", 'webkul-data-sync-for-odoo-and-woocommerce'));
      } else if (hasCriticalError) {
        updateActiveCallout('failed', __("Status:", 'webkul-data-sync-for-odoo-and-woocommerce'), __("Process stopped due to an error.", 'webkul-data-sync-for-odoo-and-woocommerce'));
      } else {
        // translators: Numbered placeholders contain the values described in the message.
        var resultMsg = sprintf(__('Process finished: %1$s succeeded, %2$s skipped, %3$s failed.', 'webkul-data-sync-for-odoo-and-woocommerce'), syncState.synced, syncState.skipped, syncState.failed);
        updateActiveCallout('completed', __("Result:", 'webkul-data-sync-for-odoo-and-woocommerce'), resultMsg);
        if (syncState.mode === 'create_wc' && !hasCriticalError && !isCancelled) {
          updateCreateAllButton(0);
        }
        refreshTableContent();
      }
      updateButtonVisibility();
      if (msg) {
        addSyncLog(msg, isCancelled ? 'warn' : hasCriticalError ? 'failed' : syncState.failed > 0 ? 'warn' : 'success');
        showAlert(isCancelled ? 'warning' : hasCriticalError ? 'error' : syncState.failed > 0 ? 'warning' : 'success', msg);
      }
      if (btnDoExport) {
        btnDoExport.disabled = false;
        btnDoExport.innerHTML = '<span class="dashicons dashicons-upload"></span>';
        btnDoExport.appendChild(document.createTextNode(' ' + __('Export', 'webkul-data-sync-for-odoo-and-woocommerce')));
      }
      if (btnDoImport) {
        btnDoImport.disabled = false;
        btnDoImport.innerHTML = '<span class="dashicons dashicons-download"></span>';
        btnDoImport.appendChild(document.createTextNode(' ' + __('Import', 'webkul-data-sync-for-odoo-and-woocommerce')));
      }
      var curCreateBtn = document.getElementById('wkodooconn-btn-create-all-wc');
      if (curCreateBtn) {
        curCreateBtn.disabled = false;
      }
    }
    async function closeSyncPanel() {
      if (syncBtnClose && syncBtnClose.disabled) {
        return;
      }
      if (syncState.isRunning) {
        if (confirm(__('A sync process is currently running. Cancel it before closing this panel?', 'webkul-data-sync-for-odoo-and-woocommerce'))) {
          cancelSync();
        }
        return;
      }
      if (syncBtnClose) {
        syncBtnClose.disabled = true;
      }
      try {
        const params = new URLSearchParams({
          action: 'wkodooconn_clear_sync_job',
          security: nonce,
          job_id: syncState.jobId || ''
        });
        const response = await fetch(ajaxUrl, {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
          body: params.toString()
        });
        const result = await response.json();
        if (!response.ok || !result.success || !result.data?.cleared) {
          throw new Error(result.data?.message || __('Could not close the sync panel. Please try again.', 'webkul-data-sync-for-odoo-and-woocommerce'));
        }
        if (pollTimer) {
          clearTimeout(pollTimer);
          pollTimer = null;
        }
        if (syncPanel) {
          syncPanel.style.display = 'none';
        }
        try {
          localStorage.removeItem('wkodooconn_active_sync_job');
        } catch (error) {
          // The server has already cleared the job; local storage is optional.
        }
      } catch (error) {
        showAlert('error', error.message || __('Could not close the sync panel. Please try again.', 'webkul-data-sync-for-odoo-and-woocommerce'));
      } finally {
        if (syncBtnClose) {
          syncBtnClose.disabled = false;
        }
      }
    }
    if (syncBtnTogglePause) {
      syncBtnTogglePause.addEventListener('click', togglePauseResume);
    }
    if (syncBtnCancel) {
      syncBtnCancel.addEventListener('click', cancelSync);
    }
    if (syncBtnRetry) {
      syncBtnRetry.addEventListener('click', retryFailedItems);
    }
    if (syncBtnClose) {
      syncBtnClose.addEventListener('click', closeSyncPanel);
    }

    // Metric cards click listener to filter activity log
    document.addEventListener('click', function (e) {
      var card = e.target.closest('.wkodooconn-sync-metric-card');
      if (!card) {
        return;
      }
      var filter = card.getAttribute('data-filter') || 'all';
      filterLogs(filter);
    });

    // Trigger export from modal
    if (btnDoExport) {
      btnDoExport.addEventListener('click', function (e) {
        e.preventDefault();
        closeModal('wkodooconn-export-modal');
        btnDoExport.disabled = true;
        startSync(__("Exporting WooCommerce products to Odoo eCommerce...", 'webkul-data-sync-for-odoo-and-woocommerce'), 'export', []);
      });
    }

    // Trigger import from modal
    if (btnDoImport) {
      btnDoImport.addEventListener('click', function (e) {
        e.preventDefault();
        closeModal('wkodooconn-import-modal');
        btnDoImport.disabled = true;
        startSync(__("Importing products from Odoo eCommerce...", 'webkul-data-sync-for-odoo-and-woocommerce'), 'import', []);
      });
    }

    // Trigger create all in WooCommerce (delegated for dynamic refresh)
    document.addEventListener('click', function (e) {
      var btn = e.target.closest('#wkodooconn-btn-create-all-wc');
      if (!btn) {
        return;
      }
      e.preventDefault();
      var count = parseInt(btn.getAttribute('data-count'), 10) || 0;
      btn.disabled = true;
      startSync(__("Creating products in WooCommerce catalog...", 'webkul-data-sync-for-odoo-and-woocommerce'), 'create_wc', [], count);
    });

    // Auto-trigger export or create if redirected from bulk action
    var urlParams = new URLSearchParams(window.location.search);
    // Consume the bulk-action redirect before starting work so reload cannot replay it.
    var bulkParameters = ['do_export', 'export_ids', 'do_create', 'create_ids', 'wkodooconn_bulk_nonce'];
    if (bulkParameters.some(function (key) {
      return urlParams.has(key);
    })) {
      var cleanUrl = new URL(window.location.href);
      bulkParameters.forEach(function (key) {
        cleanUrl.searchParams.delete(key);
      });
      window.history.replaceState(window.history.state, '', cleanUrl.toString());
    }

    var bulkRedirect = config.bulkRedirect;
    if (bulkRedirect && Array.isArray(bulkRedirect.ids) && bulkRedirect.ids.length) {
      if (bulkRedirect.mode === 'export') {
        startSync(__("Exporting selected products to Odoo eCommerce...", 'webkul-data-sync-for-odoo-and-woocommerce'), 'export', bulkRedirect.ids, bulkRedirect.ids.length);
      } else if (bulkRedirect.mode === 'create_wc') {
        startSync(__("Creating selected products in WooCommerce catalog...", 'webkul-data-sync-for-odoo-and-woocommerce'), 'create_wc', bulkRedirect.ids, bulkRedirect.ids.length);
      }
    }

    // Page reload / initial state hydration for large dataset resilience (1M+)
    if (initialSyncJob && initialSyncJob.status) {
      var jobSubtab = initialSyncJob.subtab || initialSyncJob.mode || 'export';
      if (jobSubtab === currentSubtab || currentSubtab === 'import' && initialSyncJob.mode === 'create_wc') {
        hydrateFromJob(initialSyncJob);
        if (syncPanel) {
          syncPanel.style.display = 'block';
        }
        if (initialSyncJob.status === 'running') {
          scheduleNextPoll();
        }
      }
    } else {
      updateButtonVisibility();
    }
    updateLogCounterAndEmptyState();
    var initialCount = parseInt(Number(config.uncreatedCount), 10);
    if (initialCount <= 0) {
      var initialBtn = document.getElementById('wkodooconn-btn-create-all-wc');
      if (initialBtn) {
        initialBtn.remove();
      }
    }

    /* ==========================================================
       Single Row: Create in WooCommerce
       ========================================================== */
    document.addEventListener('click', function (e) {
      var target = e.target.closest('.wkodooconn-row-create-single-wc');
      if (!target) {
        return;
      }
      e.preventDefault();
      var id = target.getAttribute('data-id');
      // translators: Numbered placeholders contain the values described in the message.
      var name = target.getAttribute('data-name') || sprintf(__("Product #%1$s", 'webkul-data-sync-for-odoo-and-woocommerce'), id);
      var originalHtml = target.innerHTML;
      target.innerHTML = '<span class="spinner is-active" style="float:none; margin:0 4px 0 0;"></span>';
      target.appendChild(document.createTextNode(' ' + __('Creating...', 'webkul-data-sync-for-odoo-and-woocommerce')));
      var params = new URLSearchParams();
      params.append('action', 'wkodooconn_create_single_wc_product');
      params.append('security', nonce);
      params.append('id', id);
      fetch(ajaxUrl, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
        },
        body: params.toString()
      }).then(function (res) {
        return res.json();
      }).then(function (response) {
        if (response.success && response.data) {
          showAlert('success', response.data.message);
          removeImportTableRow(id);
          if (response.data.uncreated_count !== undefined) {
            updateCreateAllButton(response.data.uncreated_count);
          }
        } else {
          target.innerHTML = originalHtml;
          showAlert('error', response.data && response.data.message ? response.data.message : __("Failed to create WooCommerce product.", 'webkul-data-sync-for-odoo-and-woocommerce'));
        }
      }).catch(function (err) {
        target.innerHTML = originalHtml;
        // translators: Numbered placeholders contain the values described in the message.
        showAlert('error', sprintf(__("Network error: %1$s", 'webkul-data-sync-for-odoo-and-woocommerce'), err.message));
      });
    });

    /* ==========================================================
       Single Row: Delete WC Product
       ========================================================== */
    document.addEventListener('click', function (e) {
      var target = e.target.closest('.wkodooconn-row-delete-wc');
      if (!target) {
        return;
      }
      e.preventDefault();
      var id = target.getAttribute('data-id');
      var name = target.getAttribute('data-name') || __("this product", 'webkul-data-sync-for-odoo-and-woocommerce');

      // translators: Numbered placeholders contain the values described in the message.
      if (!confirm(sprintf(__("Are you sure you want to delete \"%1$s\"? This will permanently delete the WooCommerce product.", 'webkul-data-sync-for-odoo-and-woocommerce'), name))) {
        return;
      }
      var row = target.closest('tr');
      if (row) {
        row.style.opacity = '0.5';
      }
      var params = new URLSearchParams();
      params.append('action', 'wkodooconn_delete_wc_product');
      params.append('security', nonce);
      params.append('product_id', id);
      fetch(ajaxUrl, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
        },
        body: params.toString()
      }).then(function (res) {
        return res.json();
      }).then(function (response) {
        if (response.success) {
          if (row) {
            row.remove();
          }
          showAlert('success', response.data && response.data.message ? response.data.message : __("Product deleted.", 'webkul-data-sync-for-odoo-and-woocommerce'));
        } else {
          if (row) {
            row.style.opacity = '1';
          }
          showAlert('error', response.data && response.data.message ? response.data.message : __("Failed to delete product.", 'webkul-data-sync-for-odoo-and-woocommerce'));
        }
      }).catch(function (err) {
        if (row) {
          row.style.opacity = '1';
        }
        // translators: Numbered placeholders contain the values described in the message.
        showAlert('error', sprintf(__("Network error: %1$s", 'webkul-data-sync-for-odoo-and-woocommerce'), err.message));
      });
    });

    /* ==========================================================
       Single Row: Delete Imported Product
       ========================================================== */
    document.addEventListener('click', function (e) {
      var target = e.target.closest('.wkodooconn-row-delete-imported');
      if (!target) {
        return;
      }
      e.preventDefault();
      var id = target.getAttribute('data-id');
      var name = target.getAttribute('data-name') || __("this item", 'webkul-data-sync-for-odoo-and-woocommerce');

      // translators: Numbered placeholders contain the values described in the message.
      if (!confirm(sprintf(__("Are you sure you want to delete \"%1$s\" from imported products?", 'webkul-data-sync-for-odoo-and-woocommerce'), name))) {
        return;
      }
      var row = target.closest('tr');
      if (row) {
        row.style.opacity = '0.5';
      }
      var params = new URLSearchParams();
      params.append('action', 'wkodooconn_delete_imported_product');
      params.append('security', nonce);
      params.append('id', id);
      fetch(ajaxUrl, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
        },
        body: params.toString()
      }).then(function (res) {
        return res.json();
      }).then(function (response) {
        if (response.success) {
          if (row) {
            row.remove();
          }
          if (response.data && typeof response.data.uncreated_count !== 'undefined') {
            updateCreateAllButton(response.data.uncreated_count);
          }
          showAlert('success', response.data && response.data.message ? response.data.message : __("Imported product deleted.", 'webkul-data-sync-for-odoo-and-woocommerce'));
        } else {
          if (row) {
            row.style.opacity = '1';
          }
          showAlert('error', response.data && response.data.message ? response.data.message : __("Failed to delete imported product.", 'webkul-data-sync-for-odoo-and-woocommerce'));
        }
      }).catch(function (err) {
        if (row) {
          row.style.opacity = '1';
        }
        // translators: Numbered placeholders contain the values described in the message.
        showAlert('error', sprintf(__("Network error: %1$s", 'webkul-data-sync-for-odoo-and-woocommerce'), err.message));
      });
    });

    // Single row clear mapping click
    document.addEventListener('click', function (e) {
      var target = e.target.closest('.wkodooconn-row-clear-mapping');
      if (!target) {
        return;
      }
      e.preventDefault();
      var id = target.getAttribute('data-id');
      var name = target.getAttribute('data-name') || '';
      // translators: Numbered placeholders contain the values described in the message.
      if (!confirm(sprintf(__("Are you sure you want to clear the Odoo mapping for \"%1$s\"?", 'webkul-data-sync-for-odoo-and-woocommerce'), name))) {
        return;
      }
      var row = target.closest('tr');
      if (row) {
        row.style.opacity = '0.5';
      }
      var params = new URLSearchParams();
      params.append('action', 'wkodooconn_clear_product_mapping');
      params.append('security', nonce);
      params.append('id', id);
      fetch(ajaxUrl, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
        },
        body: params.toString()
      }).then(function (res) {
        return res.json();
      }).then(function (response) {
        if (response.success) {
          showAlert('success', response.data && response.data.message ? response.data.message : __("Mapping cleared successfully.", 'webkul-data-sync-for-odoo-and-woocommerce'));
          setTimeout(function () {
            window.location.reload();
          }, 600);
        } else {
          if (row) {
            row.style.opacity = '1';
          }
          showAlert('error', response.data && response.data.message ? response.data.message : __("Failed to clear mapping.", 'webkul-data-sync-for-odoo-and-woocommerce'));
        }
      }).catch(function (err) {
        if (row) {
          row.style.opacity = '1';
        }
        // translators: Numbered placeholders contain the values described in the message.
        showAlert('error', sprintf(__("Network error: %1$s", 'webkul-data-sync-for-odoo-and-woocommerce'), err.message));
      });
    });

    // Notice dismiss handler
    document.addEventListener('click', function (e) {
      if (e.target.closest('.notice-dismiss') || e.target.closest('.wkodooconn-alert-inline__dismiss')) {
        if (alertBox) {
          alertBox.style.display = 'none';
        }
      }
    });
  })();
}
