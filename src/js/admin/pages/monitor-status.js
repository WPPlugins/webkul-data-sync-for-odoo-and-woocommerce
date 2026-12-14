/** Monitor status admin behavior. */
export default function initMonitorStatus(config) {
  (function () {
    var status = document.getElementById('wkodooconn-monitor-status');
    var recent = document.getElementById('wkodooconn-monitor-recent');
    function poll() {
      if (document.hidden) {
        setTimeout(poll, 10000);
        return;
      }
      fetch(config.ajaxUrl, {
        method: 'POST',
        body: new URLSearchParams({
          action: 'wkodooconn_get_monitor_status',
          security: config.nonce
        })
      }).then(function (r) {
        if (!r.ok) {
          throw new Error('HTTP ' + r.status);
        }
        return r.json();
      }).then(function (r) {
        if (!r.success) {
          throw new Error(r.data && r.data.message || 'Unable to load monitor.');
        }
        var d = r.data,
          j = d.job;
        if (!d.storage_ready) {
          throw new Error('Activity storage is unavailable. Check database permissions.');
        }
        status.textContent = (j ? [j.title || j.entity, j.status, (j.done || 0) + '/' + (j.total || 0), 'failed: ' + (j.failed || 0), 'skipped: ' + (j.skipped || 0)].join(' · ') : config.noActiveSyncJob) + ' | Queue batches — pending: ' + d.queue.pending + ', running: ' + d.queue['in-progress'] + ', failed: ' + d.queue.failed;
        recent.textContent = (d.recent || []).map(function (row) {
          return [row.created_at, row.entity_type, row.action, '#' + row.object_id, row.status, row.message].join(' | ');
        }).join('\n');
        var values = {
          rate: d.rate === null ? '—' : d.rate + '%',
          success: Number(d.counts.success).toLocaleString(),
          failed: Number(d.counts.failed).toLocaleString(),
          pending: Number(d.queue.pending).toLocaleString()
        };
        document.querySelectorAll('[data-monitor]').forEach(function (el) {
          el.textContent = values[el.getAttribute('data-monitor')];
        });
      }).catch(function (error) {
        status.textContent = error.message;
      }).then(function () {
        setTimeout(poll, 10000);
      });
    }
    poll();
  })();
}
