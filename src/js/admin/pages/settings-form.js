/** Settings admin behavior. */
export default function initSettings(config) {
  (function () {
    var nonce = config.nonce;
    var ajaxUrl = config.ajaxUrl;
    var form = document.getElementById('wkodooconn-settings-form');
    var saveBtn = document.getElementById('wkodooconn-btn-save-settings');
    var alertBox = document.getElementById('wkodooconn-settings-alert');
    var alertMsg = document.getElementById('wkodooconn-settings-alert-msg');
    var currentSubtab = config.subtab;
    function showAlert(type, msg) {
      if (!alertBox || !alertMsg) {
        return;
      }
      alertBox.className = 'notice notice-' + type + ' is-dismissible';
      alertMsg.textContent = msg;
      alertBox.style.display = 'block';
      alertBox.scrollIntoView({
        behavior: 'smooth',
        block: 'nearest'
      });
    }
    if (form) {
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (saveBtn) {
          saveBtn.disabled = true;
          saveBtn.innerHTML = '<span class="spinner is-active" style="float:none; margin:0 6px 0 0; vertical-align:middle;"></span><span>' + config.saving + '</span>';
        }
        var formData = new FormData(form);
        formData.append('action', 'wkodooconn_save_settings');
        formData.append('security', nonce);
        formData.append('subtab', currentSubtab);
        var params = new URLSearchParams(formData);
        fetch(ajaxUrl, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
          },
          body: params.toString()
        }).then(function (res) {
          return res.json();
        }).then(function (data) {
          if (saveBtn) {
            saveBtn.disabled = false;
            saveBtn.innerHTML = '<span class="dashicons dashicons-saved" aria-hidden="true"></span><span>' + config.saveSettings + '</span>';
          }
          if (data.success) {
            showAlert('success', data.data && data.data.message ? data.data.message : config.settingsSavedSuccessfully);
          } else {
            showAlert('error', data.data && data.data.message ? data.data.message : config.failedToSaveSettings);
          }
        }).catch(function (err) {
          if (saveBtn) {
            saveBtn.disabled = false;
            saveBtn.innerHTML = '<span class="dashicons dashicons-saved" aria-hidden="true"></span><span>' + config.saveSettings + '</span>';
          }
          showAlert('error', 'Network error: ' + err.message);
        });
      });
    }
    document.addEventListener('click', function (e) {
      if (e.target.closest('.notice-dismiss')) {
        if (alertBox) {
          alertBox.style.display = 'none';
        }
      }
    });
  })();
}
