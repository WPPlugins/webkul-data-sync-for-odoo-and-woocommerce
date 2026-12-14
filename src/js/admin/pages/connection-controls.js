/** Connection admin behavior. */
export default function initConnection(config) {
  (function () {
    var nonce = config.nonce;
    var ajaxUrl = config.ajaxUrl;
    var alertBox = document.getElementById('wkodooconn-conn-alert');
    var alertMsg = document.getElementById('wkodooconn-conn-alert-msg');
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

    // Eye toggle on Info card
    var infoKey = document.getElementById('wkodooconn-info-key-code');
    var infoToggle = document.getElementById('wkodooconn-toggle-info-password');
    if (infoKey && infoToggle) {
      var isInfoShowing = false;
      infoToggle.addEventListener('click', function () {
        isInfoShowing = !isInfoShowing;
        infoKey.textContent = isInfoShowing ? infoKey.getAttribute('data-raw') || config.notSet : infoKey.getAttribute('data-masked');
        var icon = infoToggle.querySelector('.dashicons');
        if (icon) {
          icon.className = 'dashicons dashicons-' + (isInfoShowing ? 'hidden' : 'visibility');
        }
      });
    }

    // Eye toggle on Form input
    var formPwdInput = document.getElementById('odoo_password');
    var formPwdToggle = document.getElementById('wkodooconn-toggle-form-password');
    if (formPwdInput && formPwdToggle) {
      formPwdToggle.addEventListener('click', function () {
        var isPass = formPwdInput.getAttribute('type') === 'password';
        formPwdInput.setAttribute('type', isPass ? 'text' : 'password');
        var icon = formPwdToggle.querySelector('.dashicons');
        if (icon) {
          icon.className = 'dashicons dashicons-' + (isPass ? 'hidden' : 'visibility');
        }
      });
    }

    // Test Connection Handler
    var btnTest = document.getElementById('wkodooconn-btn-test-conn');
    if (btnTest) {
      btnTest.addEventListener('click', function (e) {
        e.preventDefault();
        var url = document.getElementById('odoo_url') ? document.getElementById('odoo_url').value.trim() : config.odooUrl;
        var db = document.getElementById('odoo_db') ? document.getElementById('odoo_db').value.trim() : config.odooDb;
        var user = document.getElementById('odoo_username') ? document.getElementById('odoo_username').value.trim() : config.odooUsername;
        var pwd = document.getElementById('odoo_password') ? document.getElementById('odoo_password').value : config.odooPassword;
        if (!url || !db || !user || !pwd) {
          showAlert('error', config.requiredFieldsMessage);
          return;
        }
        btnTest.disabled = true;
        var originalText = btnTest.innerHTML;
        btnTest.innerHTML = '<span class="spinner is-active"></span><span>' + config.testing + '</span>';
        var params = new URLSearchParams();
        params.append('action', 'wkodooconn_test_connection');
        params.append('security', nonce);
        params.append('odoo_url', url);
        params.append('odoo_db', db);
        params.append('odoo_username', user);
        params.append('odoo_password', pwd);
        fetch(ajaxUrl, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
          },
          body: params.toString()
        }).then(function (res) {
          return res.json();
        }).then(function (data) {
          btnTest.disabled = false;
          btnTest.innerHTML = originalText;
          if (data.success) {
            showAlert('success', data.data && data.data.message ? data.data.message : config.connectionSuccessMessage);
          } else {
            showAlert('error', data.data && data.data.message ? data.data.message : config.connectionErrorMessage);
          }
        }).catch(function (err) {
          btnTest.disabled = false;
          btnTest.innerHTML = originalText;
          showAlert('error', 'Network error: ' + err.message);
        });
      });
    }

    // Save Connection Handler
    var connForm = document.getElementById('wkodooconn-conn-form');
    if (connForm) {
      connForm.addEventListener('submit', function (e) {
        e.preventDefault();
        var url = document.getElementById('odoo_url').value.trim();
        var db = document.getElementById('odoo_db').value.trim();
        var user = document.getElementById('odoo_username').value.trim();
        var pwd = document.getElementById('odoo_password').value;
        var saveBtn = document.getElementById('wkodooconn-btn-save-conn');
        if (saveBtn) {
          saveBtn.disabled = true;
          saveBtn.innerHTML = '<span class="spinner is-active"></span><span>' + config.saving + '</span>';
        }
        var params = new URLSearchParams();
        params.append('action', 'wkodooconn_save_connection');
        params.append('security', nonce);
        params.append('odoo_url', url);
        params.append('odoo_db', db);
        params.append('odoo_username', user);
        params.append('odoo_password', pwd);
        fetch(ajaxUrl, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
          },
          body: params.toString()
        }).then(function (res) {
          return res.json();
        }).then(function (data) {
          if (data.success) {
            window.location.href = config.connectedUrl;
          } else {
            if (saveBtn) {
              saveBtn.disabled = false;
              saveBtn.innerHTML = '<span class="dashicons dashicons-saved" aria-hidden="true"></span><span>' + config.saveConnection + '</span>';
            }
            showAlert('error', data.data && data.data.message ? data.data.message : config.failedToSaveConnection);
          }
        }).catch(function (err) {
          if (saveBtn) {
            saveBtn.disabled = false;
            saveBtn.innerHTML = '<span class="dashicons dashicons-saved" aria-hidden="true"></span><span>' + config.saveConnection + '</span>';
          }
          showAlert('error', 'Network error: ' + err.message);
        });
      });
    }

    // Delete Connection Handler
    var btnDelete = document.getElementById('wkodooconn-btn-delete-conn');
    if (btnDelete) {
      btnDelete.addEventListener('click', function (e) {
        e.preventDefault();
        if (!confirm(config.confirmDeleteMessage)) {
          return;
        }
        btnDelete.disabled = true;
        var params = new URLSearchParams();
        params.append('action', 'wkodooconn_delete_connection');
        params.append('security', nonce);
        fetch(ajaxUrl, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
          },
          body: params.toString()
        }).then(function (res) {
          return res.json();
        }).then(function (data) {
          if (data.success) {
            window.location.href = config.deletedUrl;
          } else {
            btnDelete.disabled = false;
            showAlert('error', data.data && data.data.message ? data.data.message : config.failedToDeleteConnection);
          }
        }).catch(function (err) {
          btnDelete.disabled = false;
          showAlert('error', 'Network error: ' + err.message);
        });
      });
    }

    // Dismiss alert on click
    document.addEventListener('click', function (e) {
      if (e.target.closest('.notice-dismiss')) {
        if (alertBox) {
          alertBox.style.display = 'none';
        }
      }
    });
  })();
}
