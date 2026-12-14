/** Category mapping admin behavior. */
export default function initCategoryMapping(config) {
  (function () {
    var mappingBox = document.getElementById('wkodooconn-mapping-box');
    var rowsList = document.getElementById('wkodooconn-mapping-rows-list');
    var btnMapCategory = document.getElementById('wkodooconn-btn-map-category');
    var btnAddRow = document.getElementById('wkodooconn-btn-add-row');
    var btnSave = document.getElementById('wkodooconn-btn-save-mappings');
    var template = document.getElementById('wkodooconn-row-template');
    var nonce = config.nonce;
    var ajaxUrl = config.ajaxUrl;
    function addRow(wcId, odooId) {
      if (!template || !rowsList || !mappingBox) {
        return null;
      }
      mappingBox.style.display = 'block';
      var count = rowsList.querySelectorAll('.wkodooconn-mapping-row').length + 1;
      var html = template.innerHTML.replace(/__INDEX__/g, count).replace(/__NUM__/g, count);
      var tempDiv = document.createElement('div');
      tempDiv.innerHTML = html.trim();
      var row = tempDiv.firstChild;
      if (wcId) {
        var wcSelect = row.querySelector('.wkodooconn-select-wc');
        if (wcSelect) {
          wcSelect.value = String(wcId);
        }
      }
      if (odooId) {
        var odooSelect = row.querySelector('.wkodooconn-select-odoo');
        if (odooSelect) {
          odooSelect.value = String(odooId);
        }
      }
      row.querySelector('.wkodooconn-remove-row-btn').addEventListener('click', function () {
        row.remove();
        renumberRows();
        if (rowsList.querySelectorAll('.wkodooconn-mapping-row').length === 0) {
          mappingBox.style.display = 'none';
        }
      });
      rowsList.appendChild(row);
      renumberRows();
      return row;
    }
    function renumberRows() {
      var rows = rowsList.querySelectorAll('.wkodooconn-mapping-row');
      rows.forEach(function (r, idx) {
        var num = idx + 1;
        var numSpan = r.querySelector('.wkodooconn-row-index');
        if (numSpan) {
          numSpan.textContent = '#' + num;
        }
      });
      var hint = document.getElementById('wkodooconn-mapping-count-hint');
      if (hint) {
        hint.textContent = rows.length > 0 ? rows.length + ' mapping row(s)' : '';
      }
    }
    if (btnMapCategory) {
      btnMapCategory.addEventListener('click', function (e) {
        e.preventDefault();
        addRow();
      });
    }
    if (btnAddRow) {
      btnAddRow.addEventListener('click', function (e) {
        e.preventDefault();
        addRow();
      });
    }
    if (btnSave) {
      btnSave.addEventListener('click', function (e) {
        e.preventDefault();
        var rows = rowsList.querySelectorAll('.wkodooconn-mapping-row');
        var mappings = [];
        rows.forEach(function (row) {
          var wcSelect = row.querySelector('.wkodooconn-select-wc');
          var odooSelect = row.querySelector('.wkodooconn-select-odoo');
          var wcId = wcSelect ? parseInt(wcSelect.value, 10) : 0;
          var odooId = odooSelect ? parseInt(odooSelect.value, 10) : 0;
          if (wcId > 0 && odooId > 0) {
            mappings.push({
              term_id: wcId,
              odoo_id: odooId
            });
          }
        });
        if (mappings.length === 0) {
          alert(config.selectCategoriesMessage);
          return;
        }
        btnSave.disabled = true;
        btnSave.innerHTML = '<span class="spinner is-active"></span><span>' + config.saving + '</span>';
        var formData = new URLSearchParams();
        formData.append('action', 'wkodooconn_save_category_mappings');
        formData.append('security', nonce);
        formData.append('mappings', JSON.stringify(mappings));
        fetch(ajaxUrl, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
          },
          body: formData.toString()
        }).then(function (res) {
          return res.json();
        }).then(function (data) {
          if (data.success) {
            window.location.href = config.savedUrl;
          } else {
            alert(data.data && data.data.message ? data.data.message : 'Error saving mappings.');
            btnSave.disabled = false;
            btnSave.innerHTML = '<span class="dashicons dashicons-saved" aria-hidden="true"></span><span>' + config.saveMappings + '</span>';
          }
        }).catch(function (err) {
          alert('Network error while saving mappings: ' + err.message);
          btnSave.disabled = false;
          btnSave.innerHTML = '<span class="dashicons dashicons-saved" aria-hidden="true"></span><span>' + config.saveMappings + '</span>';
        });
      });
    }

    // Connect List Table Row Actions
    document.addEventListener('click', function (e) {
      var mapTrigger = e.target.closest('.wkodooconn-trigger-map-category');
      var editTrigger = e.target.closest('.wkodooconn-trigger-edit-mapping');
      if (mapTrigger) {
        e.preventDefault();
        var termId = mapTrigger.getAttribute('data-term-id');
        var row = addRow(termId, null);
        if (row) {
          var mapSec = document.getElementById('wkodooconn-mapping-section');
          if (mapSec) {
            mapSec.scrollIntoView({
              behavior: 'smooth',
              block: 'start'
            });
          }
        }
      } else if (editTrigger) {
        e.preventDefault();
        var editTermId = editTrigger.getAttribute('data-term-id');
        var editOdooId = editTrigger.getAttribute('data-odoo-id');
        var editRow = addRow(editTermId, editOdooId);
        if (editRow) {
          var mapSec = document.getElementById('wkodooconn-mapping-section');
          if (mapSec) {
            mapSec.scrollIntoView({
              behavior: 'smooth',
              block: 'start'
            });
          }
        }
      }
    });
  })();
}
