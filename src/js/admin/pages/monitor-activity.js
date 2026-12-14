/** Monitor activity admin behavior. */
export default function initMonitorActivity(config) {
  const {
    __
  } = window.wp.i18n;
  (function () {
    var nonce = config.nonce;
    var ajaxUrl = config.ajaxUrl;

    // View details modal
    document.addEventListener('click', function (e) {
      var btn = e.target.closest('.wkodooconn-btn-view-log-details');
      if (!btn) {
        return;
      }
      e.preventDefault();
      var details = btn.getAttribute('data-details');
      try {
        var parsed = JSON.parse(details);
        details = JSON.stringify(parsed, null, 2);
      } catch (err) {}
      var contentBox = document.getElementById('wkodooconn-log-details-content');
      if (contentBox) {
        contentBox.textContent = details;
      }
      var modal = document.getElementById('wkodooconn-log-details-modal');
      if (modal) {
        modal.classList.add('active');
      }
    });

    // Delete single log
    document.addEventListener('click', function (e) {
      var btn = e.target.closest('.wkodooconn-row-delete-sync-log');
      if (!btn) {
        return;
      }
      e.preventDefault();
      var id = btn.getAttribute('data-id');
      if (!confirm(__("Are you sure you want to delete this log entry?", 'webkul-data-sync-for-odoo-and-woocommerce'))) {
        return;
      }
      var row = btn.closest('tr');
      if (row) {
        row.style.opacity = '0.5';
      }
      var params = new URLSearchParams();
      params.append('action', 'wkodooconn_delete_sync_log_entry');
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
      }).then(function (res) {
        if (!res.success) {
          throw new Error(res.data && res.data.message || __("Unable to delete log.", 'webkul-data-sync-for-odoo-and-woocommerce'));
        }
        if (row) {
          row.remove();
        }
      }).catch(function (error) {
        if (row) {
          row.style.opacity = '1';
        }
        alert(error.message);
      });
    });

    // Clear all logs
    var btnClearAll = document.getElementById('wkodooconn-btn-clear-all-logs');
    if (btnClearAll) {
      btnClearAll.addEventListener('click', function (e) {
        e.preventDefault();
        if (!confirm(__("Are you sure you want to permanently clear all activity logs?", 'webkul-data-sync-for-odoo-and-woocommerce'))) {
          return;
        }
        btnClearAll.disabled = true;
        var params = new URLSearchParams();
        params.append('action', 'wkodooconn_clear_sync_logs');
        params.append('security', nonce);
        fetch(ajaxUrl, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
          },
          body: params.toString()
        }).then(function (res) {
          return res.json();
        }).then(function (res) {
          if (!res.success) {
            throw new Error(res.data && res.data.message || __("Unable to clear logs.", 'webkul-data-sync-for-odoo-and-woocommerce'));
          }
          window.location.reload();
        }).catch(function (error) {
          btnClearAll.disabled = false;
          alert(error.message);
        });
      });
    }

    // Modal close handlers
    document.querySelectorAll('.wkodooconn-modal-close, .wkodooconn-modal-cancel').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var modal = btn.closest('.wkodooconn-modal-overlay');
        if (modal) {
          modal.classList.remove('active');
        }
      });
    });
  })();
}
